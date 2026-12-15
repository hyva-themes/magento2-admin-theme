<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CatalogPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\ProductConditionTree;
use Hyva\AdminCompatibility\Model\RuleForm\PromoSkuChoices;
use Hyva\AdminCompatibility\Model\RuleForm\RelatedBanners;
use Magento\Backend\Model\UrlInterface;
use Magento\CatalogRule\Api\CatalogRuleRepositoryInterface;
use Magento\CatalogRule\Block\Adminhtml\Promo\Catalog\Edit\Tab\Conditions as ConditionsBlock;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Widget\Chooser;
use Magento\CatalogRule\Model\Rule;
use Magento\CatalogRule\Model\Rule\DataProvider;
use Magento\CatalogRule\Model\RuleFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\Control\DummyButton;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\Form as UiForm;
use Magento\Ui\Config\DataFactory;

class Form
{
    private const FORM_NAMESPACE = 'catalog_rule_form';
    private const ROUTE = 'catalog_rule/promo_catalog/';
    private const CONDITIONS = 'block_promo_catalog_edit_tab_conditions';
    private const PREFIX = 'ha-catalog-price-rule-';
    private const BUTTONS = [
        'delete' => 'DeleteButton',
        'save_and_apply' => 'SaveAndApplyButton',
        'save_and_continue' => 'SaveAndContinueButton',
        'reset' => 'ResetButton',
        'save' => 'SaveButton',
    ];

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly CatalogRuleRepositoryInterface $rules,
        private readonly RuleFactory $ruleFactory,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly ResolverInterface $locale,
        private readonly FormFields $fields,
        private readonly ProductConditionTree $conditions,
        private readonly RelatedBanners $banners
    ) {
    }

    public function prepare(int $id, array $draft = [], bool $scopedDraft = false): ?array
    {
        $postedConditions = $draft['rule']['conditions'] ?? $draft['conditions'] ?? [];
        if (!is_array($postedConditions)) {
            return null;
        }
        $declaration = $this->uiConfig->create(['componentName' => self::FORM_NAMESPACE])->get(self::FORM_NAMESPACE);
        $buttons = $declaration['arguments']['data']['buttons'] ?? [];
        $conditions = $declaration['children'][self::CONDITIONS] ?? [];
        $conditionLabel = $this->conditionLabel($conditions);
        $banners = $this->banners->find($declaration['children'] ?? []);
        if ($conditionLabel === null || $banners === false || !$this->supportsButtons($buttons)) {
            return null;
        }

        $context = $this->contexts->create(['namespace' => self::FORM_NAMESPACE, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create(self::FORM_NAMESPACE, null, [
            'context' => $context,
            'structure' => $this->structures->create(),
        ]);
        if (!$form instanceof UiForm) {
            return null;
        }
        $this->prepareComponent($form, $banners ? [$banners['name']] : []);
        $provider = $context->getDataProvider();
        $saveUrl = $this->url->getUrl(self::ROUTE . 'save');
        if (!$provider instanceof DataProvider || $provider->getPrimaryFieldName() !== 'rule_id'
            || $provider->getRequestFieldName() !== 'id' || ($provider->getConfigData()['submit_url'] ?? '') !== $saveUrl
        ) {
            return null;
        }

        $record = $form->getDataSourceData()['data'] ?? [];
        if ($scopedDraft) {
            $record = array_replace($record, $draft);
        }
        if ((int) ($record['rule_id'] ?? 0) !== $id) {
            return null;
        }
        $rule = $this->registry->registry('current_promo_catalog_rule');
        if ($postedConditions) {
            $rule = $this->ruleFactory->create();
        } elseif (!$rule instanceof Rule || (int) $rule->getRuleId() !== $id) {
            $rule = $id ? $this->rules->get($id) : $this->ruleFactory->create();
        }

        $sections = [];
        if ($banners) {
            $sections[$banners['name']] = $this->banners->group($banners, $id, self::PREFIX, $scopedDraft ? $draft[RelatedBanners::FIELD] ?? null : null);
            if ($sections[$banners['name']] === null) {
                return null;
            }
        }
        $translated = $this->fields->prepare($form, $record, [
            'label' => $conditionLabel,
            'order' => (int) ($conditions['attributes']['sortOrder'] ?? 20),
            'fields' => [['type' => 'catalog_rule_conditions']],
        ], $sections);
        if ($translated === null || ($tree = $this->conditions->prepare($rule, $postedConditions)) === null) {
            return null;
        }
        $limit = (int) ini_get('max_input_vars');
        $conditionBudget = $limit > 0 ? $limit - $translated['inputCount'] : PHP_INT_MAX;
        if ($tree['inputCount'] > $conditionBudget) {
            return null;
        }

        return [
            'id' => $id,
            'action' => $saveUrl,
            'backUrl' => $buttons['back']['url'],
            'reset' => isset($buttons['reset']) ? $this->url->getUrl(self::ROUTE . 'edit', $id ? ['id' => $id] : []) : '',
            'deletePost' => $id && isset($buttons['delete']) ? [
                'url' => $this->url->getUrl(self::ROUTE . 'delete', ['id' => $id]),
                'label' => __('Delete Rule'),
                'prompt' => __('Delete this catalog price rule?'),
            ] : null,
            'continueUrl' => isset($buttons['save_and_continue'])
                ? $this->url->getUrl(self::ROUTE . 'save', ['back' => 'edit']) : '',
            'apply' => isset($buttons['save_and_apply']) && $buttons['save_and_apply'] !== DummyButton::class,
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'conditions' => $tree + ['budget' => $conditionBudget],
            'skuSearch' => $this->authorization->isAllowed(Chooser::ADMIN_RESOURCE)
                ? $this->url->getUrl('catalog_rule/promo_widget/chooser', [
                    'attribute' => 'sku', '_query' => [PromoSkuChoices::REQUEST_PARAM => '1'],
                ]) : '',
        ] + $translated;
    }

    private function supportsButtons(array $buttons): bool
    {
        $back = $buttons['back'] ?? [];
        if (!is_array($back) || ($back['url'] ?? '') !== $this->url->getUrl(self::ROUTE . 'index')) {
            return false;
        }
        unset($buttons['back']);
        foreach ($buttons as $name => $class) {
            // Magento_CatalogRuleStaging removes "Save and Apply" by declaring it a DummyButton, which renders nothing.
            if ($class === DummyButton::class && $name !== 'save') {
                continue;
            }
            if (!isset(self::BUTTONS[$name]) || $class !== 'Magento\CatalogRule\Block\Adminhtml\Edit\\' . self::BUTTONS[$name]) {
                return false;
            }
        }
        return isset($buttons['save']);
    }

    private function conditionLabel(array $declaration): ?string
    {
        $arguments = $declaration['arguments'] ?? [];
        $layout = simplexml_load_string($arguments['block']['layout'] ?? '<layout/>', \SimpleXMLElement::class, LIBXML_NONET);
        $wrapper = $arguments['data']['wrapper'] ?? [];
        if (!$layout || count($layout->children()) !== 1 || (string) $layout->block['class'] !== ConditionsBlock::class
            || count($layout->block->children()) || !empty($declaration['children'])
            || ($wrapper['componentType'] ?? null) !== 'fieldset' || ($wrapper['canShow'] ?? null) !== true
            || ($arguments['data']['config']['component'] ?? '') !== 'Magento_Ui/js/form/components/html'
        ) {
            return null;
        }
        return (string) ($wrapper['label'] ?? __('Conditions'));
    }

    private function prepareComponent(UiComponentInterface $component, array $skip = []): void
    {
        $skip[] = self::CONDITIONS;
        foreach ($component->getChildComponents() as $name => $child) {
            if (!in_array($name, $skip, true)) {
                $this->prepareComponent($child);
            }
        }
        $component->prepare();
    }
}
