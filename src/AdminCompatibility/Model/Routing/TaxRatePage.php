<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\TaxRateDraft;
use Hyva\AdminCompatibility\Model\Form\TaxRateFields;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\Result\Page;
use Magento\Tax\Block\Adminhtml\Rate\Form as RateForm;
use Magento\Tax\Block\Adminhtml\Rate\Toolbar\Save as RateToolbar;
use Magento\Tax\Controller\Adminhtml\Rate;
use Magento\Tax\Controller\Adminhtml\Rate\Add;
use Magento\Tax\Controller\Adminhtml\Rate\Edit;
use Magento\Tax\Controller\RegistryConstants;
use Psr\Log\LoggerInterface;

class TaxRatePage implements RouteCapabilityInterface, ArgumentInterface
{
    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly LayoutFactory $layouts,
        private readonly TaxRateFields $fields,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly LoggerInterface $logger,
        private readonly TaxRateDraft $drafts
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$request instanceof Http || !$this->authorization->isAllowed(Rate::ADMIN_RESOURCE) || $request->getParam('isAjax')) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $id = $request->getParam('rate');
        $editing = $request->getActionName() === 'edit';
        if ($editing ? ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id <= 0) : $id !== null) {
            return false;
        }
        $registered = [];
        try {
            $draft = $this->drafts->prepare($request, (int) $id);
            $values = $draft['values'];
            unset($draft['values']);
            $context = $values ? $this->drafts->formContext($values) : [];
            // Values of a refused save: the form starts with unsaved changes.
            $draft['draft'] = (bool) $values;
            if (!$values && !$editing) {
                $legacy = $this->session->getFormData();
                if (is_array($legacy) && !isset($legacy['tax_calculation_rate_id'])
                    && isset($legacy['code'], $legacy['tax_country_id'], $legacy['rate'])
                ) {
                    $context = $legacy;
                    $draft['draft'] = true;
                }
            }
            foreach ([
                RegistryConstants::CURRENT_TAX_RATE_ID => (int) $id,
                RegistryConstants::CURRENT_TAX_RATE_FORM_DATA => $context,
            ] as $key => $value) {
                if ($this->registry->registry($key) === null) {
                    $this->registry->register($key, $value);
                    $registered[] = $key;
                }
            }
            $layout = $this->layouts->create();
            $block = $layout->createBlock(RateForm::class, 'tax_rate_form')->setShowLegend(true);
            $data = $this->fields->prepare($block, 'Magento_Tax::rate/form.phtml', $editing ? (int) $id : null, $values);
            if ($data === null) {
                return false;
            }

            $params = $editing ? ['rate' => (int) $id] : [];
            $this->prepared = $draft + $data + [
                'delete' => $editing ? $block->getUrl('tax/rate/delete', $params) : null,
            ];
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the tax rate form.', ['exception' => $error]);
        } finally {
            foreach ($registered as $key) {
                $this->registry->unregister($key);
            }
        }

        return $this->prepared !== null;
    }

    public function afterExecute(Add|Edit $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $toolbars = array_filter($layout->getChildBlocks('content'), static fn ($block): bool => $block instanceof RateToolbar);
            foreach ($layout->getAllBlocks() as $block) {
                if (in_array($block, $toolbars, true)
                    || ($block instanceof ToolbarButton && in_array($block->getContext(), $toolbars, true))
                ) {
                    $layout->unsetElement($block->getNameInLayout());
                }
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
