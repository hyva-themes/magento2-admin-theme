<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Controller\Adminhtml\Index;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Label;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement\View as AgreementView;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement\View\Tab\Info;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement\View\Tab\Orders;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement\View\Tabs;
use Magento\Paypal\Block\Adminhtml\Settlement\Details;
use Magento\Paypal\Block\Adminhtml\Settlement\Details\Form as SettlementForm;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\Cancel;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\Delete;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\View as AgreementAction;
use Magento\Paypal\Controller\Adminhtml\Paypal\Reports\Details as SettlementAction;
use Magento\Paypal\Model\Billing\Agreement;
use Magento\Paypal\Model\Report\Settlement\Row;
use Psr\Log\LoggerInterface;

class PaypalDetailPage implements ThemeRouteCapabilityInterface, SourceInterface, ArgumentInterface, PageHooksInterface
{
    private const AGREEMENT = 'paypal_billing_agreement_view';
    private const SETTLEMENT = 'paypal_paypal_reports_details';

    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly Response $response,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $grids,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger,
        private readonly BillingAgreementActions $agreementConfirmations
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if (in_array($this->request->getFullActionName(), [self::AGREEMENT, self::SETTLEMENT], true)) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->getParam('ajax')) {
            return false;
        }
        $action = $request->getFullActionName();
        $isAgreement = $action === self::AGREEMENT;
        if ((!$isAgreement && $action !== self::SETTLEMENT)
            || !$this->authorization->isAllowed($isAgreement ? AgreementAction::ADMIN_RESOURCE : SettlementAction::ADMIN_RESOURCE)
        ) {
            return false;
        }

        $model = $this->registry->registry($isAgreement ? 'current_billing_agreement' : 'current_transaction');
        $id = $request->getParam($isAgreement ? 'agreement' : 'id');
        if (!($isAgreement ? $model instanceof Agreement : $model instanceof Row)
            || (!is_int($id) && !is_string($id)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $id)
            || (int) $model->getId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $layout = $this->salesLayout->prepare(
                $this->updates,
                $this->layouts,
                $theme,
                $action,
                $isAgreement ? 'admin-2columns-left' : 'admin-1column'
            );
            if ($layout) {
                $this->prepared = $isAgreement
                    ? $this->agreement($layout, $model, $request)
                    : $this->settlement($layout, $model);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento PayPal detail.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function aroundRenderLayout(View $view, callable $proceed, $output = '')
    {
        if ($this->request->getFullActionName() !== self::SETTLEMENT || $this->prepared === null) {
            return $proceed($output);
        }
        $layout = $view->getLayout();
        $native = $layout->getBlock('hyva.admin.paypal.detail');
        if (!$native || $native->getData('view_model') !== $this) {
            return $proceed($output);
        }
        $legacy = $layout->getBlock('settlementDetails');
        if (!$legacy instanceof Details || !$this->settlementForm($layout, $legacy)) {
            $this->response->setRedirect($this->original->getUrl());
            return $view;
        }
        foreach ($this->toolbar($layout, $legacy) as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        $layout->unsetElement($legacy->getNameInLayout());

        return $proceed($output);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->prepared['orders'] ?? [];
    }

    private function agreement(LegacyLayout $layout, Agreement $agreement, Http $request): ?array
    {
        $view = $layout->getBlock('paypal.billing.agreement.view');
        $tabs = $layout->getBlock('paypal.billing.agreement.tabs');
        $orders = $layout->getBlock('sales_order.grid.container');
        $info = $layout->getBlock('paypal.billing.agreement.tabs_tab_billing_agreement_info');
        if (!$view instanceof AgreementView || $this->baseClass($view) !== AgreementView::class
            || $view->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || !$tabs instanceof Tabs || $this->baseClass($tabs) !== Tabs::class
            || $tabs->getTabsIds() !== ['billing_agreement_info', 'billing_agreement_orders']
            || !$info instanceof Info || $this->baseClass($info) !== Info::class
            || $info->getTemplate() !== 'Magento_Paypal::billing/agreement/view/tab/info.phtml'
            || !$orders instanceof Orders || $this->baseClass($orders) !== Orders::class
            || $layout->getChildNames('content') !== [$view->getNameInLayout()]
            || $layout->getChildNames('left') !== [$tabs->getNameInLayout()]
        ) {
            return null;
        }
        $links = $this->agreementActions($view, $layout, $agreement);
        if ($links === null) {
            return null;
        }

        $orders->setUseAjax(false);
        $grid = $this->grids->prepare($orders, $request);
        if ($grid === null) {
            return null;
        }
        $info->setTemplate('')->toHtml();
        $customerUrl = $this->authorization->isAllowed(Index::ADMIN_RESOURCE) ? $info->getCustomerUrl() : '';

        return [
            'title' => $view->getHeaderText(),
            'status' => [
                'label' => $info->getStatus(),
                'tone' => $agreement->getStatus() === Agreement::STATUS_ACTIVE ? 'success' : 'neutral',
            ],
            'back' => $view->getBackUrl(),
            'confirm' => $links,
            'sections' => [
                [
                    'label' => $info->getTabLabel(),
                    'fields' => [
                        ['label' => __('Reference ID'), 'value' => $info->getReferenceId()],
                        ['label' => __('Customer'), 'value' => $info->getCustomerEmail(), 'url' => $customerUrl],
                        ['label' => __('Created At'), 'value' => $info->getCreatedAt()],
                        ['label' => __('Updated At'), 'value' => $info->getUpdatedAt()],
                    ],
                ],
            ],
            'orders' => ['routeParams' => ['agreement' => $agreement->getId()]] + $grid,
        ];
    }

    private function agreementActions(AgreementView $view, LayoutInterface $layout, Agreement $agreement): ?array
    {
        $actions = [];
        $params = ['agreement' => $agreement->getId()];
        $message = $view->escapeJs($view->escapeHtml(__('Are you sure you want to do this?')));
        foreach ($this->toolbar($layout, $view) as $button) {
            $item = $button->getButtonItem();
            $onclick = rtrim((string) $item?->getOnclick(), ';');
            switch ($item?->getButtonKey()) {
                case 'back_button':
                    if ($onclick !== "setLocation('{$view->getBackUrl()}')") {
                        return null;
                    }
                    break;
                case 'cancel_button':
                    $url = $this->urls->getUrl('paypal/billing_agreement/cancel', $params);
                    if (!$this->authorization->isAllowed(Cancel::ADMIN_RESOURCE) || !$agreement->canCancel()
                        || $onclick !== "confirmSetLocation('{$message}', '{$url}')") {
                        return null;
                    }
                    $actions[] = [
                        'url' => $this->agreementConfirmations->confirmationUrl($agreement, 'cancel'),
                        'label' => __('Cancel Agreement'), 'message' => __('Cancel this billing agreement?'), 'post' => true,
                    ];
                    break;
                case 'delete_button':
                    $url = $this->urls->getUrl('paypal/billing_agreement/delete', $params);
                    if (!$this->authorization->isAllowed(Delete::ADMIN_RESOURCE)
                        || $onclick !== "deleteConfirm('{$message}', '{$url}', {data: {}})") {
                        return null;
                    }
                    $actions[] = [
                        'url' => $this->agreementConfirmations->confirmationUrl($agreement, 'delete'),
                        'label' => __('Delete Agreement'), 'message' => __('Delete this billing agreement?'), 'post' => true,
                    ];
                    break;
                default:
                    return null;
            }
        }

        return $actions;
    }

    private function settlement(LegacyLayout $layout, Row $row): ?array
    {
        if ($layout->getChildNames('content')) {
            return null;
        }
        $details = $layout->createBlock(Details::class, 'settlementDetails');
        $block = $this->settlementForm($layout, $details);
        if (!$block) {
            return null;
        }
        $block->setTemplate('')->toHtml();
        if (!$block->getForm()) {
            return null;
        }
        $sections = [];
        foreach ($block->getForm()->getElements() as $fieldset) {
            if (!$fieldset instanceof Fieldset) {
                return null;
            }
            $fields = [];
            foreach ($fieldset->getElements() as $field) {
                $value = $field->getValue();
                if (!$field instanceof Label || ($value !== null && !is_scalar($value) && !$value instanceof Phrase)) {
                    return null;
                }
                $fields[] = ['label' => $field->getLabel(), 'value' => $value];
            }
            $sections[] = ['label' => $fieldset->getLegend(), 'fields' => $fields];
        }

        return [
            'title' => __('Transaction %1', $row->getTransactionId()),
            'back' => $details->getBackUrl(),
            'confirm' => [],
            'sections' => $sections,
        ];
    }

    private function settlementForm(LayoutInterface $layout, Details $details): ?SettlementForm
    {
        $form = $details->getChildBlock('form');
        if ($this->baseClass($details) !== Details::class || $details->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || !$form instanceof SettlementForm || $this->baseClass($form) !== SettlementForm::class
            || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames($details->getNameInLayout()) !== [$form->getNameInLayout()]
            || $layout->getChildNames($form->getNameInLayout())
        ) {
            return null;
        }
        // The page shows only Back: another button, even one the toolbar translation reads, keeps Magento's page.
        $actions = $this->salesLayout->navigationActions($details, $layout, [], ['back' => [$details->getBackUrl()]]);
        if ($actions === null || array_diff(array_column($actions, 'key'), ['back'])) {
            return null;
        }

        return $form;
    }

    private function toolbar(LayoutInterface $layout, Container $container): array
    {
        return array_filter($layout->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $container);
    }

    private function baseClass(object $block): string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
    }
}
