<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\TaxRateFields;
use Hyva\AdminCompatibility\Model\Form\TaxRuleDraft;
use Hyva\AdminCompatibility\Model\Form\TaxRuleFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Tax\Block\Adminhtml\Rate\Form as RateForm;
use Magento\Tax\Block\Adminhtml\Rule\Edit\Form as RuleForm;
use Magento\Tax\Controller\Adminhtml\Rate;
use Magento\Tax\Controller\Adminhtml\Rule;
use Magento\TaxImportExport\Block\Adminhtml\Rate\ImportExport;
use Psr\Log\LoggerInterface;

class TaxRulePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'tax_rule_edit';

    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly TaxRuleFields $fields,
        private readonly LoggerInterface $logger,
        private readonly TaxRateFields $rateFields,
        private readonly TaxRuleDraft $drafts
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $id = $request->getParam('rule');
        if (!$request instanceof Http || !$this->authorization->isAllowed(Rule::ADMIN_RESOURCE) || $request->getParam('isAjax')
            || ($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1))
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $legacyData = (array) $this->session->getRuleData();
        if (filter_var($legacyData['tax_calculation_rule_id'] ?? 0, FILTER_VALIDATE_INT) !== (int) $id) {
            $legacyData = [];
        }
        $registered = [];
        foreach (['tax_rule_id' => (int) $id, 'tax_rule_form_data' => $legacyData] as $key => $value) {
            if ($this->registry->registry($key) === null) {
                $this->registry->register($key, $value);
                $registered[] = $key;
            }
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_tax_rule']);
            $update->load(['admin-1column', 'default', self::ACTION, 'hyva_admin_tax_rule_assets']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $block = $layout->getBlock('tax-rule-edit');
            if (!$block instanceof RuleForm || !in_array($block::class, [RuleForm::class, RuleForm::class . '\\Interceptor'], true)
                || $block->getTemplate() !== 'Magento_Tax::rule/edit.phtml'
                || $layout->getChildNames($block->getNameInLayout())
            ) {
                return false;
            }
            $import = $layout->getBlock('tax-rate-importExport');
            if ($import && (!in_array($import::class, [ImportExport::class, ImportExport::class . '\\Interceptor'], true)
                || $import->getTemplate() !== 'Magento_TaxImportExport::importExport.phtml'
                || $layout->getChildNames($import->getNameInLayout())
            )) {
                return false;
            }
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof Form || $form->getMethod() !== 'post'
                || (int) $form->getElement('tax_calculation_rule_id')?->getValue() !== (int) $id
                || $form->getAction() !== $block->getUrl('tax/rule/save')
            ) {
                return false;
            }
            $draft = $this->drafts->prepare($request, (int) $id);
            $data = $this->fields->translate($form, $block, $draft['values']);
            if ($data === null) {
                return false;
            }
            unset($draft['values']);

            $rateEditor = null;
            if ($data['ratesEditable'] && $this->authorization->isAllowed(Rate::ADMIN_RESOURCE)) {
                $rateBlock = $layout->getBlock('tax-rate-form');
                $rateEditor = $rateBlock instanceof RateForm
                    ? $this->rateFields->prepare($rateBlock, 'Magento_Tax::rule/rate/form.phtml') : null;
                if ($rateEditor === null) {
                    return false;
                }
                $rateEditor['load'] = $block->getTaxRateLoadUrl();
                $rateEditor['save'] = $block->getTaxRateSaveUrl();
                $rateEditor['delete'] = $block->getTaxRateDeleteUrl();
            }

            $this->prepared = $data + $draft + [
                'rateEditor' => $rateEditor,
                'importExport' => $import && $this->authorization->isAllowed('Magento_TaxImportExport::import_export')
                    ? $block->getUrl('tax/rate/importExport') : null,
                'deletePost' => $id !== null ? [
                    'url' => $block->getUrl('tax/rule/delete', ['rule' => (int) $id]),
                    'label' => __('Delete Rule'),
                    'prompt' => __('Are you sure you want to delete this tax rule?'),
                ] : null,
            ];
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the tax rule form.', ['exception' => $error]);
        } finally {
            foreach ($registered as $key) {
                $this->registry->unregister($key);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
