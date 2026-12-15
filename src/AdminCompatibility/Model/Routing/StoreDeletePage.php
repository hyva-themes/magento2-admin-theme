<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\StockClass;
use Hyva\AdminFoundation\Model\Value;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\System\Store\Delete;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Controller\Adminhtml\System\Store as StoreController;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\Website;
use Psr\Log\LoggerInterface;

class StoreDeletePage implements RouteCapabilityInterface, PageHooksInterface
{
    private const NATIVE = 'hyva.admin.store.delete';
    private const CONFIRM = 'adminhtml_admin_delete_confirm';
    private const ROUTES = [
        'adminhtml_system_store_deletewebsite' => [Website::class, 'deleteWebsitePost', 'editWebsite', 'website_id'],
        'adminhtml_system_store_deletegroup' => [Group::class, 'deleteGroupPost', 'editGroup', 'group_id'],
        'adminhtml_system_store_deletestore' => [Store::class, 'deleteStorePost', 'editStore', 'store_id'],
    ];

    private bool $controllerReady = false;
    private bool $admitted = false;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly LegacyFields $fields,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if (!isset(self::ROUTES[strtolower($this->request->getFullActionName())])) {
            return null;
        }

        $this->controllerReady = true;
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->admitted ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepare(RequestInterface $request): bool
    {
        $id = $request->getParam('item_id');
        $this->admitted = $this->controllerReady && $request instanceof Http && $request->isGet() && !$request->isAjax()
            && isset(self::ROUTES[strtolower($request->getFullActionName())])
            && $this->authorization->isAllowed(StoreController::ADMIN_RESOURCE)
            && Value::id($id) !== null;

        return $this->admitted;
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if (!$this->admitted || !$response instanceof HttpInterface) {
            return $proceed($response);
        }

        $layout = $page->getLayout();
        $native = $layout->getBlock(self::NATIVE);
        if (!$native) {
            return $proceed($response);
        }
        $children = array_values(array_diff($layout->getChildNames('content'), [self::NATIVE, self::CONFIRM]));
        $editor = count($children) === 1 ? $layout->getBlock($children[0]) : null;
        $confirmation = $layout->getBlock(self::CONFIRM);
        $toolbar = array_filter($layout->getAllBlocks(), static fn (AbstractBlock $block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $editor);
        $buttons = [];
        foreach ($toolbar as $button) {
            $item = $button->getButtonItem();
            $buttons[$item->getButtonKey()] = $item->getLabel();
        }

        try {
            $data = $this->stock($editor, Delete::class, 'Magento_Backend::widget/form/container.phtml')
                && (!$confirmation || ($this->stock($confirmation, Container::class, 'Magento_Backend::admin/delete_confirm.phtml')
                    && !$layout->getChildNames(self::CONFIRM)))
                && count($buttons) === count($toolbar)
                && array_diff(['back_button', 'cancel_button', 'delete_button'], array_keys($buttons)) === []
                && count($buttons) === 3
                ? $this->translate($editor, (bool) $confirmation, $buttons) : null;
        } catch (\Throwable $exception) {
            $this->logger->debug('Cannot translate the Magento store deletion confirmation.', ['exception' => $exception]);
            $data = null;
        }
        if ($data === null) {
            $response->setRedirect($this->original->getUrl());

            return $page;
        }

        foreach ($toolbar as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        if ($confirmation) {
            $layout->unsetElement(self::CONFIRM);
        }
        $layout->unsetElement($editor->getNameInLayout());
        $native->setData('deletion', $data);

        return $proceed($response);
    }

    private function translate(Delete $editor, bool $confirmation, array $buttons): ?array
    {
        [$class, $save, $edit, $idField] = self::ROUTES[strtolower($this->request->getFullActionName())];
        $id = (int) $this->request->getParam('item_id');
        $model = $editor->getDataObject();
        $formBlock = $editor->getChildBlock('form');
        $layout = $editor->getLayout();
        $action = $editor->getSaveUrl();
        $back = $editor->getData('back_url');
        if (!$model instanceof $class || (int) $model->getId() !== $id || !$model->isCanDelete()
            || !$this->stock($formBlock, Delete\Form::class, 'Magento_Backend::widget/form.phtml')
            || $formBlock->getDataObject() !== $model
            || $layout->getChildNames($editor->getNameInLayout()) !== [$formBlock->getNameInLayout()]
            || $layout->getChildNames($formBlock->getNameInLayout())
            || $action !== $editor->getUrl('adminhtml/system_store/' . $save)
            || $back !== $editor->getUrl('adminhtml/system_store/' . $edit, [$idField => $id])
        ) {
            return null;
        }

        $formBlock->setData('action', $action)->setTemplate('')->toHtml();
        $form = $formBlock->getForm();
        $fields = $form instanceof Form && $form->getMethod() === 'post' && $form->getAction() === $action
            ? $this->fields->translate($form) : null;
        $group = $fields['groups'][0] ?? null;
        if (!$group || $fields['hidden'] || count($fields['groups']) !== 1
            || array_column($group['fields'], 'name') !== ['item_id', 'create_backup']
            || array_column($group['fields'], 'type') !== ['hidden', 'select']
            || (int) $group['fields'][0]['value'] !== $id || array_filter(array_column($group['fields'], 'disabled'))
        ) {
            return null;
        }

        return [
            'group' => $group,
            'action' => $action,
            'back' => $back,
            'cancel' => $buttons['cancel_button'],
            'submit' => $buttons['delete_button'],
            'title' => __('Delete %1 "%2"', $editor->getStoreTypeTitle(), $model->getName()),
            'confirmation' => $confirmation,
        ];
    }

    private function stock(mixed $block, string $class, string $template): bool
    {
        return StockClass::is($block, $class)
            && $block->getTemplate() === $template;
    }
}
