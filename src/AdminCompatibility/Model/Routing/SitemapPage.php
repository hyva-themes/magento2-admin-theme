<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\SitemapDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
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
use Magento\Sitemap\Block\Adminhtml\Edit;
use Magento\Sitemap\Block\Adminhtml\Edit\Form as StockForm;
use Magento\Sitemap\Controller\Adminhtml\Sitemap as Action;
use Magento\Sitemap\Model\Sitemap;
use Psr\Log\LoggerInterface;

class SitemapPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const EDIT = 'adminhtml_sitemap_edit';
    private const MODEL = 'sitemap_sitemap';
    private const NATIVE = 'hyva.admin.sitemap.form';

    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly SitemapDraft $draft,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        $action = $this->request->getFullActionName();
        if ($action === 'adminhtml_sitemap_index'
            || ($action === self::EDIT && $this->registry->registry(self::MODEL) instanceof Sitemap)
        ) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $sitemap = $this->registry->registry(self::MODEL);
        if (!$request instanceof Http || !$request->isGet() || $request->getParam('ajax')
            || $request->getFullActionName() !== self::EDIT || !$sitemap instanceof Sitemap
            || !$this->authorization->isAllowed(Action::ADMIN_RESOURCE)
        ) {
            return false;
        }
        $id = $request->getParam('sitemap_id');
        if ($id === null ? $sitemap->getId() : ((!is_int($id) && !is_string($id))
            || !ctype_digit((string) $id) || (int) $id < 1 || (int) $sitemap->getId() !== (int) $id)
        ) {
            return false;
        }
        if ($this->prepared === null) {
            try {
                $this->prepared = $this->prepareEditor($theme, (int) $id);
            } catch (\Throwable $error) {
                $this->logger->debug('Cannot translate the Magento sitemap editor.', ['exception' => $error]);
            }
        }

        return $this->prepared !== null;
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if ($this->request->getFullActionName() !== self::EDIT || $this->prepared === null
            || !$response instanceof HttpInterface
        ) {
            return $proceed($response);
        }
        $layout = $page->getLayout();
        $native = $layout->getBlock(self::NATIVE);
        if (!$native || $native->getData('view_model') !== $this) {
            return $proceed($response);
        }
        $children = array_values(array_diff($layout->getChildNames('content'), [self::NATIVE]));
        $editor = count($children) === 1 ? $layout->getBlock($children[0]) : false;
        $script = $this->stockScript($layout);
        if (!$editor || !$this->stockForm($layout, $editor) || !$script) {
            $response->setRedirect($this->original->getUrl());

            return $page;
        }
        foreach ($this->toolbar($layout, $editor) as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        $layout->unsetElement($editor->getNameInLayout());
        $layout->unsetElement($script->getNameInLayout());

        return $proceed($response);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareEditor(ThemeInterface $theme, int $id): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_sitemap']);
        $update->load(['admin-1column', 'default', self::EDIT]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        if ($layout->getChildNames('content')) {
            return null;
        }
        $editor = $layout->createBlock(Edit::class);
        $block = $this->stockForm($layout, $editor);
        if (!$block) {
            return null;
        }
        $action = $editor->getSaveUrl();
        $block->setData('action', $action)->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post' || $form->getAction() !== $action
            || ($data = $this->fields->translate($form)) === null
        ) {
            return null;
        }

        return $this->draft->prepare($this->request, $id, $data + [
            'deletePost' => $id ? [
                'url' => $editor->getDeleteUrl(),
                'label' => __('Delete Sitemap'),
                'prompt' => __('Delete this sitemap and its file?'),
            ] : null,
        ]);
    }

    private function stockForm(LayoutInterface $layout, AbstractBlock $editor): ?StockForm
    {
        if (!$editor instanceof Edit || !in_array($editor::class, [Edit::class, Edit::class . '\\Interceptor'], true)
            || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
        ) {
            return null;
        }
        $form = $editor->getChildBlock('form');
        $expected = ['back_button', 'reset_button', 'save_button', 'generate_button'];
        if ($this->request->getParam('sitemap_id')) {
            $expected[] = 'delete_button';
        }
        $buttons = array_map(
            static fn (ToolbarButton $button): ?string => $button->getButtonItem()?->getButtonKey(),
            $this->toolbar($layout, $editor)
        );
        if (!$form instanceof StockForm
            || !in_array($form::class, [StockForm::class, StockForm::class . '\\Interceptor'], true)
            || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames($editor->getNameInLayout()) !== [$form->getNameInLayout()]
            || $layout->getChildNames($form->getNameInLayout())
            || count($buttons) !== count($expected) || array_diff($expected, $buttons)
        ) {
            return null;
        }

        return $form;
    }

    private function toolbar(LayoutInterface $layout, AbstractBlock $editor): array
    {
        return array_filter($layout->getAllBlocks(), static fn (AbstractBlock $block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $editor);
    }

    private function stockScript(LayoutInterface $layout): ?Template
    {
        foreach ($layout->getChildNames('js') as $name) {
            $block = $layout->getBlock($name);
            if ($block instanceof Template && $block->getTemplate() === 'Magento_Sitemap::js.phtml') {
                return $block;
            }
        }

        return null;
    }
}
