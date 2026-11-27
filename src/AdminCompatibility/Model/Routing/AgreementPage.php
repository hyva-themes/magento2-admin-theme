<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\AgreementDraft;
use Hyva\AdminCompatibility\Model\Form\AgreementFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement as Listing;
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement\Edit as Editor;
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement\Edit\Form as StockForm;
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement\Grid as StockGrid;
use Magento\CheckoutAgreements\Controller\Adminhtml\Agreement as AgreementAction;
use Magento\CheckoutAgreements\Model\Agreement;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

class AgreementPage implements SourceInterface, ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const INDEX = 'checkout_agreement_index';
    private const EDIT = 'checkout_agreement_edit';

    private ?array $prepared = null;
    private array $grid = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly AgreementFields $fields,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger,
        private readonly AgreementDraft $drafts
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        $action = $this->request->getFullActionName();
        if ($action === self::INDEX || ($action === self::EDIT && $this->registry->registry('checkout_agreement'))) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->getParam('ajax')
            || !$this->authorization->isAllowed(AgreementAction::ADMIN_RESOURCE)
        ) {
            return false;
        }
        $action = $request->getFullActionName();
        if (!in_array($action, [self::INDEX, self::EDIT], true)) {
            return false;
        }
        if ($this->grid || $this->prepared !== null) {
            return true;
        }
        $agreement = $this->registry->registry('checkout_agreement');
        if ($action === self::EDIT && !$agreement instanceof Agreement) {
            return false;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_checkout_agreement']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content')) {
                return false;
            }
            if ($action === self::INDEX) {
                $listing = $layout->createBlock(Listing::class);
                $grid = $this->stockChild($layout, $listing, false);
                $this->grid = $grid instanceof StockGrid ? ($this->translator->prepare($grid, $request) ?? []) : [];
            } else {
                $this->prepared = $this->prepareForm($layout, $agreement);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Checkout Agreements page.', ['exception' => $error]);
        }

        return $this->grid !== [] || $this->prepared !== null;
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $action = $this->request->getFullActionName();
        $editing = $action === self::EDIT && $this->prepared !== null;
        if ((!$editing && !($action === self::INDEX && $this->grid)) || !$response instanceof HttpInterface) {
            return $proceed($response);
        }
        $layout = $page->getLayout();
        $native = $editing ? 'hyva.admin.agreement.form' : 'hyva.admin.grid';
        $translated = $layout->getBlock($native);
        if (!$translated || $translated->getData('view_model') !== $this) {
            return $proceed($response);
        }
        $children = array_values(array_diff($layout->getChildNames('content'), [$native]));
        $legacy = count($children) === 1 ? $layout->getBlock($children[0]) : false;
        if (!$legacy || $this->stockChild($layout, $legacy, $editing) === null) {
            $response->setRedirect($this->original->getUrl());
            return $page;
        }
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $legacy) {
                $layout->unsetElement($block->getNameInLayout());
            }
        }
        $layout->unsetElement($legacy->getNameInLayout());

        return $proceed($response);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function prepareForm(LegacyLayout $layout, Agreement $agreement): ?array
    {
        $id = $this->request->getParam('id');
        if (($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id <= 0))
            || ($id === null ? $agreement->getId() : (int) $agreement->getId() !== (int) $id)
        ) {
            return null;
        }
        $editor = $layout->createBlock(Editor::class);
        $block = $this->stockChild($layout, $editor, true);
        if (!$block instanceof StockForm || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames($block->getNameInLayout())
        ) {
            return null;
        }
        $action = $editor->getUrl('checkout/agreement/save');
        $block->setData('action', $action)->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post' || $form->getAction() !== $action
            || ($data = $this->fields->translate($form)) === null
        ) {
            return null;
        }

        return $this->drafts->apply($this->request, (int) $id, $data + [
            'deletePost' => $id ? [
                'url' => $editor->getDeleteUrl(),
                'label' => __('Delete Condition'),
                'prompt' => __('Delete this condition?'),
            ] : null,
        ]);
    }

    private function stockChild(LayoutInterface $layout, AbstractBlock $block, bool $editing): ?AbstractBlock
    {
        [$class, $template, $alias, $childClass] = $editing
            ? [Editor::class, 'form', 'form', StockForm::class]
            : [Listing::class, 'grid', 'grid', StockGrid::class];
        if (!in_array($block::class, [$class, $class . '\\Interceptor'], true)
            || $block->getTemplate() !== "Magento_Backend::widget/$template/container.phtml"
        ) {
            return null;
        }
        $child = $block->getChildBlock($alias);
        if (!$child || !in_array($child::class, [$childClass, $childClass . '\\Interceptor'], true)
            || $layout->getChildNames($block->getNameInLayout()) !== [$child->getNameInLayout()]
        ) {
            return null;
        }
        $expectedButtons = $editing ? ['back_button', 'reset_button', 'save_button'] : ['add_button'];
        if ($editing && $this->request->getParam('id')) {
            $expectedButtons[] = 'delete_button';
        }
        $buttons = [];
        foreach ($layout->getAllBlocks() as $button) {
            if ($button instanceof ToolbarButton && $button->getContext() === $block) {
                $buttons[] = $button->getButtonItem()?->getButtonKey();
            }
        }

        return count($buttons) === count($expectedButtons) && !array_diff($expectedButtons, $buttons) ? $child : null;
    }
}
