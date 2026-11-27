<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Form\OrderAddressFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\Url\Helper\Data as UrlHelper;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Block\Adminhtml\Order\Address as AddressContainer;
use Magento\Sales\Block\Adminhtml\Order\Address\Form as AddressForm;
use Magento\Sales\Controller\Adminhtml\Order\Address as AddressAction;
use Magento\Sales\Model\Order\Address;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderAddressPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'sales_order_address';
    private const STOCK = 'sales_order_address.form.container';
    private const TOOLBAR = 'page.actions.toolbar';

    private ?array $prepared = null;
    private array $retryErrors = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ResetTheme $themes,
        private readonly AuthorizationInterface $authorization,
        private readonly StoreManagerInterface $stores,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly OrderAddressFields $fields,
        private readonly LoggerInterface $logger,
        private readonly OrderAddressDraft $draft,
        private readonly UrlHelper $urls,
        private readonly ManagerInterface $messages
    ) {
    }

    public function beforeExecute(AddressAction $action): void
    {
        $this->draft->reset();
        if ($this->draft->retryToken()) {
            $this->retryErrors = $this->messages->getMessages()->getErrors();
        }
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if (!$isView && $this->request->getFullActionName() === self::ACTION
            && $this->registry->registry('order_address') instanceof Address
        ) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(AddressAction::ADMIN_RESOURCE)) {
            return false;
        }
        $address = $this->registry->registry('order_address');
        $id = $request->getParam('address_id');
        if (!$address instanceof Address || (!is_string($id) && !is_int($id)) || !ctype_digit((string) $id)
            || (int) $id < 1 || (int) $address->getId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $previousStore = $this->stores->getStore()->getId();
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_address']);
            $update->load(['admin-2columns-left', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $editor = $layout->getBlock(self::STOCK);
            if (!$this->matches($editor, AddressContainer::class, 'Magento_Backend::widget/form/container.phtml')
                || $layout->getChildNames('content') !== [self::STOCK] || $layout->getChildNames('left')
                || array_diff($layout->getChildNames(self::TOOLBAR), $this->buttons())
            ) {
                return false;
            }
            $formBlock = $editor->getChildBlock('form');
            if (!$this->matches($formBlock, AddressForm::class, 'Magento_Sales::order/address/form.phtml')
                || $layout->getChildNames(self::STOCK) !== [$formBlock->getNameInLayout()]
                || $layout->getChildNames($formBlock->getNameInLayout()) || !$address->getOrder()->getId()
            ) {
                return false;
            }

            $form = $formBlock->setDisplayVatValidationButton(false)->getForm();
            $fields = $this->fields->translate($form);
            if ($fields !== null) {
                $token = $this->draft->retryToken();
                $reset = ['address_id' => $id];
                if ($token) {
                    $reset['_query'] = [OrderAddressDraft::RESET => $token];
                }
                $this->prepared = $fields + [
                    'action' => $this->urls->addRequestParam($form->getAction(), [OrderAddressDraft::SUBMISSION => '1']),
                    'backUrl' => $editor->getBackUrl(),
                    'reset' => $editor->getUrl('sales/order/address', $reset),
                    'title' => $editor->getHeaderText(),
                ];
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento order address form.', ['exception' => $error]);
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }

        return $this->prepared !== null;
    }

    public function afterExecute(AddressAction $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->themes->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            foreach ([self::STOCK, ...$this->buttons()] as $name) {
                $layout->unsetElement($name);
            }
            if ($this->retryErrors && $layout->getBlock('hyva.admin.order.address')) {
                $layout->initMessages();
                $block = $layout->getMessagesBlock();
                foreach ($this->retryErrors as $message) {
                    if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                        $block->addMessage($message);
                    }
                }
            }
            $result->getConfig()->getTitle()->prepend($this->prepared['title']);
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === $template;
    }

    private function buttons(): array
    {
        return [self::STOCK . '-back_button', self::STOCK . '-reset_button', self::STOCK . '-save_button'];
    }
}
