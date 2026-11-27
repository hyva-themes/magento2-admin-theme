<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\OrderStatusDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Block\Adminhtml\Order\Status\Assign;
use Magento\Sales\Block\Adminhtml\Order\Status\Edit;
use Magento\Sales\Block\Adminhtml\Order\Status\NewStatus;
use Magento\Sales\Controller\Adminhtml\Order\Status as StatusController;
use Magento\Sales\Controller\Adminhtml\Order\Status\Edit as EditAction;
use Magento\Sales\Model\Order\Status;
use Psr\Log\LoggerInterface;

class OrderStatusFormPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const FORMS = [
        'sales_order_status_new' => ['new', NewStatus::class, NewStatus\Form::class, 'save'],
        'sales_order_status_edit' => ['edit', Edit::class, Edit\Form::class, 'save'],
        'sales_order_status_assign' => ['assign', Assign::class, Assign\Form::class, 'assignPost'],
    ];

    private ?array $prepared = null;
    private bool $controllerReady = false;
    private array $pendingErrors = [];

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly LoggerInterface $logger,
        private readonly OrderStatusDraft $draft,
        private readonly ManagerInterface $messages
    ) {
    }

    public function beforeExecute(EditAction $action): void
    {
        $this->pendingErrors = $this->messages->getMessages()->getErrors();
    }

    public function afterExecute(EditAction $action, ResultInterface $result): ResultInterface
    {
        if ($this->pendingErrors && $this->prepared !== null && $result instanceof Page) {
            $layout = $result->getLayout();
            if ($layout->getBlock('hyva.admin.order.status.form')) {
                $layout->initMessages();
                $messages = $layout->getMessagesBlock();
                foreach ($this->pendingErrors as $error) {
                    if (!in_array($error, $messages->getMessageCollection()->getItems(), true)) {
                        $messages->addMessage($error);
                    }
                }
            }
        }

        return $result;
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if (!isset(self::FORMS[$this->request->getFullActionName()])) {
            return null;
        }
        $this->controllerReady = true;
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet() || $request->isAjax()
            || !$this->authorization->isAllowed(StatusController::ADMIN_RESOURCE)
            || !isset(self::FORMS[$request->getFullActionName()])
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        [$action, $containerClass, $formClass, $save] = self::FORMS[$request->getFullActionName()];
        $model = $this->registry->registry('current_status');
        $status = $request->getParam('status');
        if ($action === 'edit' && (!is_string($status) || !$model instanceof Status || $model->getStatus() !== $status)) {
            return false;
        }

        try {
            $params = $action === 'edit' ? ['status' => $status] : [];
            $this->prepared = $this->prepareForm($theme, $action, $containerClass, $formClass, $save, $params);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento order status form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareForm(
        ThemeInterface $theme,
        string $action,
        string $containerClass,
        string $formClass,
        string $save,
        array $params
    ): ?array {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_status_form']);
        $update->load(['admin-1column', 'default', $this->request->getFullActionName()]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $containerName = 'sales_order_status.' . $action . '.container';
        $container = $layout->getBlock($containerName);
        $block = $container ? $container->getChildBlock('form') : null;
        if ($layout->getChildNames('content') !== [$containerName]
            || $this->baseClass($container) !== $containerClass || $this->baseClass($block) !== $formClass
            || $container->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || $layout->getChildNames($containerName) !== [$block->getNameInLayout()]
            || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames($block->getNameInLayout())
        ) {
            return null;
        }
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post'
            || $form->getAction() !== $block->getUrl('sales/order_status/' . $save, $params)
            || ($data = $this->fields->translate($form)) === null
        ) {
            return null;
        }

        return $this->draft->restore($this->request, $action, $save, $params, $data + [
            'saveLabel' => $action === 'assign' ? __('Save Status Assignment') : __('Save Status'),
        ]);
    }

    private function baseClass(mixed $block): ?string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : (is_object($block) ? $block::class : null);
    }
}
