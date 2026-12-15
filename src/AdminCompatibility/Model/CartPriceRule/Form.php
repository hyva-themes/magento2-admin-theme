<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CartPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\PromoSkuChoices;
use Hyva\AdminCompatibility\Model\RuleForm\RelatedBanners;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\SalesRule\Block\Adminhtml\Promo\Quote\Edit\Tab;
use Magento\SalesRule\Controller\Adminhtml\Promo\Widget\Chooser;
use Magento\SalesRule\Model\RegistryConstants;
use Magento\SalesRule\Model\ResourceModel\Rule as RuleResource;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\DataProvider;
use Magento\SalesRule\Model\RuleFactory;
use Magento\Ui\Component\Form as UiForm;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Config\DataFactory;

class Form
{
    private const FORM_NAMESPACE = 'sales_rule_form';
    private const ROUTE = 'sales_rule/promo_quote/';
    private const BLOCKS = [
        'conditions' => ['conditions_apply_to', Tab\Conditions::class],
        'actions' => ['actions_apply_to', Tab\Actions::class],
        'labels' => ['store_view_labels', Tab\Labels::class],
        'manage_coupon_codes' => [null, Tab\Coupons::class],
    ];
    private const BUTTONS = [
        'delete' => 'DeleteButton',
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
        private readonly RuleFactory $rules,
        private readonly RuleResource $ruleResource,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly ResolverInterface $locale,
        private readonly FormFields $fields,
        private readonly ConditionTrees $conditions,
        private readonly RelatedBanners $banners
    ) {
    }

    public function prepare(int $id, array $draft = [], bool $restoreFields = false): ?array
    {
        $posted = $draft ? ($draft['rule'] ?? $draft) : [];
        if (!is_array($posted) || ($draft && (!isset($posted['conditions'], $posted['actions'])))) {
            return null;
        }
        $rule = $this->registry->registry(RegistryConstants::CURRENT_SALES_RULE);
        $register = !$rule instanceof Rule;
        if ($register) {
            $rule = $this->rules->create();
            if ($id) {
                $this->ruleResource->load($rule, $id);
                if (!$rule->getId()) {
                    throw NoSuchEntityException::singleField('id', $id);
                }
            }
            $this->registry->register(RegistryConstants::CURRENT_SALES_RULE, $rule);
        }
        try {
            $declaration = $this->uiConfig->create(['componentName' => self::FORM_NAMESPACE])->get(self::FORM_NAMESPACE);
            $buttons = $declaration['arguments']['data']['buttons'] ?? [];
            $banners = $this->banners->find($declaration['children'] ?? []);
            if ($banners === false || !$this->supportsButtons($buttons) || !$this->supportsBlocks($declaration['children'] ?? [])) {
                return null;
            }
            $sections = [];
            if ($banners) {
                $postedBanners = $restoreFields ? $draft[RelatedBanners::FIELD] ?? null : null;
                $sections[$banners['name']] = $this->banners->group($banners, $id, 'ha-cart-price-rule-', $postedBanners);
                if ($sections[$banners['name']] === null) {
                    return null;
                }
            }
            $translated = $this->prepareForm($rule, $id, $posted, $restoreFields ? $draft : [], $sections);
        } finally {
            if ($register) {
                $this->registry->unregister(RegistryConstants::CURRENT_SALES_RULE);
            }
        }
        if ($translated === null) {
            return null;
        }
        $couponPanel = $declaration['children']['manage_coupon_codes']['arguments']['data']['config']['label'] ?? '';
        return [
            'id' => $id,
            'backUrl' => $buttons['back']['url'],
            'reset' => isset($buttons['reset']) ? $this->url->getUrl(self::ROUTE . 'edit', $id ? ['id' => $id] : []) : '',
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'continueUrl' => isset($buttons['save_and_continue']) ? $this->url->getUrl(self::ROUTE . 'save', ['back' => 'edit']) : '',
            'apply' => false,
            'deletePost' => $id && isset($buttons['delete']) ? [
                'url' => $this->url->getUrl(self::ROUTE . 'delete', ['id' => $id]),
                'label' => __('Delete Rule'),
                'prompt' => __('Delete this cart price rule?'),
            ] : null,
            'rule' => $rule,
            'couponPanel' => (string) $couponPanel,
            'skuSearch' => $this->authorization->isAllowed(Chooser::ADMIN_RESOURCE)
                ? $this->url->getUrl('sales_rule/promo_widget/chooser', [
                    'attribute' => 'sku', '_query' => [PromoSkuChoices::REQUEST_PARAM => '1'],
                ]) : '',
        ] + $translated;
    }

    private function prepareForm(Rule $rule, int $id, array $posted, array $draftFields, array $sections): ?array
    {
        $context = $this->contexts->create(['namespace' => self::FORM_NAMESPACE, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create(self::FORM_NAMESPACE, null, [
            'context' => $context,
            'structure' => $this->structures->create(),
        ]);
        if (!$form instanceof UiForm || (int) $rule->getId() !== $id) {
            return null;
        }
        $this->prepareComponent($form);
        $provider = $context->getDataProvider();
        $saveUrl = $this->url->getUrl(self::ROUTE . 'save');
        if (!$provider instanceof DataProvider || $provider->getPrimaryFieldName() !== 'rule_id'
            || $provider->getRequestFieldName() !== 'id' || ($provider->getConfigData()['submit_url'] ?? '') !== $saveUrl
        ) {
            return null;
        }
        $record = array_replace($form->getDataSourceData()['data'] ?? [], $draftFields);
        if ((int) ($record['rule_id'] ?? 0) !== $id) {
            return null;
        }
        $fields = $this->fields->prepare($form, $record, $sections);
        $conditions = $this->conditions->prepare($posted ? $this->rules->create() : $rule, $posted);
        if ($fields === null || $conditions === null) {
            return null;
        }
        $limit = (int) ini_get('max_input_vars');
        $budget = $limit > 0 ? $limit - $fields['inputCount'] : PHP_INT_MAX;
        if (array_sum(array_column($conditions['trees'], 'inputCount')) > $budget) {
            return null;
        }
        $hidden = array_values(array_filter(array_column($sections, 'hidden')));
        return [
            'action' => $saveUrl,
            'hidden' => [...($id ? [[
                'type' => 'hidden', 'name' => 'rule_id', 'id' => 'ha-cart-price-rule-id', 'value' => $id,
                'notice' => '', 'validation' => [], 'disabled' => false, 'required' => false,
                'omitUntouched' => false,
            ]] : []), ...$hidden],
            'conditionFields' => $conditions['fields'],
            'conditionGroups' => $conditions['groups'],
            'conditionTrees' => $conditions['trees'],
            'conditionBudget' => $budget,
        ] + $fields;
    }

    private function supportsButtons(array $buttons): bool
    {
        $back = $buttons['back'] ?? [];
        if (!is_array($back) || ($back['url'] ?? '') !== $this->url->getUrl(self::ROUTE . 'index')) {
            return false;
        }
        unset($buttons['back']);
        foreach ($buttons as $name => $class) {
            if (!isset(self::BUTTONS[$name]) || $class !== 'Magento\SalesRule\Block\Adminhtml\Promo\Quote\Edit\\' . self::BUTTONS[$name]) {
                return false;
            }
        }
        return isset($buttons['save']);
    }

    private function supportsBlocks(array $groups): bool
    {
        $translated = [];
        foreach ($groups as $name => $group) {
            [$container, $class] = self::BLOCKS[$name] ?? [null, null];
            foreach ($group['children'] ?? [] as $childName => $child) {
                if ($class === null || $childName !== ($container ?? 'html_content')) {
                    if (($child['attributes']['class'] ?? '') !== \Magento\Ui\Component\Form\Field::class) {
                        return false;
                    }
                    continue;
                }
                if ($container !== null) {
                    if (array_keys($child['children'] ?? []) !== ['html_content']) {
                        return false;
                    }
                    $child = $child['children']['html_content'];
                }
                $layout = simplexml_load_string($child['arguments']['block']['layout'] ?? '<layout/>', \SimpleXMLElement::class, LIBXML_NONET);
                if (($child['attributes']['class'] ?? '') !== HtmlContent::class || !$layout
                    || count($layout->children()) !== 1 || (string) $layout->block['class'] !== $class
                    || !empty($child['children'])
                ) {
                    return false;
                }
                if ($class === Tab\Coupons::class) {
                    $names = $layout->xpath('/layout/block/block/@class');
                    if (array_map('strval', $names ?: []) !== [Tab\Coupons\Form::class, Tab\Coupons\Grid::class]) {
                        return false;
                    }
                }
                $translated[$name] = true;
            }
        }
        return !array_diff_key(self::BLOCKS, $translated);
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        if ($component instanceof HtmlContent) {
            return;
        }
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
