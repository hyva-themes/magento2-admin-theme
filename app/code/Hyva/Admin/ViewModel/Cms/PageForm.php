<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\Admin\ViewModel\Cms;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page\Source\PageLayout as PageLayoutSource;
use Magento\Cms\Model\Page\Source\Theme as ThemeSource;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Ui\Component\Listing\Column\Cms\Options as StoreViewOptions;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;

class PageForm implements ArgumentInterface
{
    private const TEMPLATE_FORM_FIELD = 'Magento_Cms::page/form/field.phtml';

    private RequestInterface $request;
    private UrlInterface $urlBuilder;
    private FormKey $formKey;
    private PageRepositoryInterface $pageRepository;
    private PageFactory $pageFactory;
    private PageLayoutSource $pageLayoutSource;
    private ThemeSource $themeSource;
    private StoreViewOptions $storeViewOptions;

    private ?PageInterface $currentPage = null;
    /** @var array<string, array<int, array{value:string,label:string}>> */
    private array $optionsCache = [];

    public function __construct(
        RequestInterface $request,
        UrlInterface $urlBuilder,
        FormKey $formKey,
        PageRepositoryInterface $pageRepository,
        PageFactory $pageFactory,
        PageLayoutSource $pageLayoutSource,
        ThemeSource $themeSource,
        StoreViewOptions $storeViewOptions
    ) {
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->formKey = $formKey;
        $this->pageRepository = $pageRepository;
        $this->pageFactory = $pageFactory;
        $this->pageLayoutSource = $pageLayoutSource;
        $this->themeSource = $themeSource;
        $this->storeViewOptions = $storeViewOptions;
    }

    public function getCurrentPage(): PageInterface
    {
        if ($this->currentPage === null) {
            $pageId = (int) $this->request->getParam('page_id', 0);
            if ($pageId > 0) {
                try {
                    $this->currentPage = $this->pageRepository->getById($pageId);
                } catch (\Throwable $e) {
                    $this->currentPage = $this->pageFactory->create();
                }
            } else {
                $this->currentPage = $this->pageFactory->create();
            }
        }

        return $this->currentPage;
    }

    public function getPageId(): int
    {
        return (int) ($this->getCurrentPage()->getId() ?? 0);
    }

    public function isNew(): bool
    {
        return $this->getPageId() === 0;
    }

    public function getPageTitle(): string
    {
        $title = $this->getFieldValue('title');
        return $title !== '' ? $title : (string) __('New Page');
    }

    public function getSaveUrl(): string
    {
        return $this->urlBuilder->getUrl('cms/page/save');
    }

    public function getDeleteUrl(): string
    {
        return $this->urlBuilder->getUrl(
            'cms/page/delete',
            ['page_id' => $this->getPageId(), 'form_key' => $this->formKey->getFormKey()]
        );
    }

    public function getBackUrl(): string
    {
        return $this->urlBuilder->getUrl('cms/page');
    }

    public function getEditorUrl(string $fieldCode): string
    {
        return $this->urlBuilder->getUrl('hyva_admin/editor/index', ['field' => $fieldCode]);
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    public function getFieldValue(string $field, string $default = ''): string
    {
        $value = $this->getCurrentPage()->getData($field);

        if (is_array($value) || is_object($value)) {
            return $default;
        }

        if ($value === null) {
            return $default;
        }

        return (string) $value;
    }

    public function getYesNoValue(string $field, bool $default = true): string
    {
        $fallback = $default ? '1' : '0';
        $value = $this->getFieldValue($field, $fallback);
        return $value === '0' ? '0' : '1';
    }

    /**
     * @return string[]
     */
    public function getFieldArrayValue(string $field): array
    {
        $value = $this->getCurrentPage()->getData($field);

        if (is_array($value)) {
            return array_values(array_filter(
                array_map(static fn ($item): string => (string) $item, $value),
                static fn (string $item): bool => $item !== ''
            ));
        }

        if (is_string($value) && $value !== '') {
            $parts = array_map('trim', explode(',', $value));
            return array_values(array_filter($parts, static fn (string $item): bool => $item !== ''));
        }

        return [];
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     column:string,
     *     fields:array<int, array{
     *         code:string,
     *         label:string,
     *         type:string,
     *         required?:bool,
     *         span?:string,
     *         rows?:int,
     *         size?:int,
     *         options_source?:string,
     *         default_bool?:bool
     *     }>
     * }>
     */
    public function getFormSections(): array
    {
        return [
            [
                'title' => (string) __('General'),
                'column' => 'main',
                'fields' => [
                    ['code' => 'is_active', 'label' => (string) __('Enable Page'), 'type' => 'boolean', 'default_bool' => true],
                    ['code' => 'title', 'label' => (string) __('Page Title'), 'type' => 'text', 'required' => true],
                    ['code' => 'identifier', 'label' => (string) __('URL Key'), 'type' => 'text'],
                    ['code' => 'content_heading', 'label' => (string) __('Content Heading'), 'type' => 'text'],
                ],
            ],
            [
                'title' => (string) __('Content'),
                'column' => 'main',
                'fields' => [
                    ['code' => 'content', 'label' => (string) __('Content'), 'type' => 'wysiwyg', 'rows' => 12, 'span' => 'full'],
                ],
            ],
            [
                'title' => (string) __('Search Engine Optimization'),
                'column' => 'side',
                'fields' => [
                    ['code' => 'meta_title', 'label' => (string) __('Meta Title'), 'type' => 'text', 'span' => 'full'],
                    ['code' => 'meta_keywords', 'label' => (string) __('Meta Keywords'), 'type' => 'textarea', 'rows' => 3, 'span' => 'full'],
                    ['code' => 'meta_description', 'label' => (string) __('Meta Description'), 'type' => 'textarea', 'rows' => 4, 'span' => 'full'],
                ],
            ],
            [
                'title' => (string) __('Design'),
                'column' => 'side',
                'fields' => [
                    ['code' => 'page_layout', 'label' => (string) __('Layout'), 'type' => 'select', 'options_source' => 'page_layout'],
                    ['code' => 'custom_theme', 'label' => (string) __('New Theme'), 'type' => 'select', 'options_source' => 'theme'],
                    ['code' => 'custom_root_template', 'label' => (string) __('New Layout'), 'type' => 'select', 'options_source' => 'page_layout'],
                    ['code' => 'custom_theme_from', 'label' => (string) __('Active From'), 'type' => 'date'],
                    ['code' => 'custom_theme_to', 'label' => (string) __('Active To'), 'type' => 'date'],
                ],
            ],
            [
                'title' => (string) __('Page in Websites'),
                'column' => 'side',
                'fields' => [
                    ['code' => 'store_id', 'label' => (string) __('Store View'), 'type' => 'multiselect', 'required' => true, 'size' => 5, 'options_source' => 'store_id'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, string|string[]>
     */
    public function getFormInitialState(): array
    {
        $state = [];
        foreach ($this->getFormSections() as $section) {
            $fields = is_array($section['fields'] ?? null) ? $section['fields'] : [];
            foreach ($fields as $field) {
                if (!is_array($field)) {
                    continue;
                }
                $code = (string) ($field['code'] ?? '');
                if ($code === '' || array_key_exists($code, $state)) {
                    continue;
                }
                if (($field['type'] ?? '') === 'multiselect') {
                    $state[$code] = $this->getFieldMultiValue($field);
                } else {
                    $state[$code] = $this->getFieldScalarValue($field);
                }
            }
        }

        return $state;
    }

    /**
     * @param array<string, mixed> $field
     * @return array<int, array{value:string,label:string}>
     */
    public function getFieldOptions(array $field): array
    {
        $optionsSource = (string) ($field['options_source'] ?? '');

        if (isset($this->optionsCache[$optionsSource])) {
            return $this->optionsCache[$optionsSource];
        }

        $options = match ($optionsSource) {
            'page_layout' => $this->flattenOptionArray($this->pageLayoutSource->toOptionArray()),
            'theme'       => $this->flattenOptionArray($this->themeSource->toOptionArray()),
            'store_id'    => $this->flattenOptionArray($this->storeViewOptions->toOptionArray()),
            default       => [],
        };

        $this->optionsCache[$optionsSource] = $options;

        return $options;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldInputName(array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $type = (string) ($field['type'] ?? 'text');

        return $type === 'multiselect' ? $code . '[]' : $code;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getHtmlInputType(array $field): string
    {
        return match ((string) ($field['type'] ?? 'text')) {
            'date'   => 'date',
            'number' => 'number',
            default  => 'text',
        };
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldScalarValue(array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $type = (string) ($field['type'] ?? 'text');

        if ($code === '') {
            return '';
        }

        if ($type === 'boolean') {
            return $this->getYesNoValue($code, (bool) ($field['default_bool'] ?? false));
        }

        return $this->getFieldValue($code);
    }

    /**
     * @param array<string, mixed> $field
     * @return string[]
     */
    public function getFieldMultiValue(array $field): array
    {
        $code = (string) ($field['code'] ?? '');
        return $code !== '' ? $this->getFieldArrayValue($code) : [];
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldVisibilityExpression(array $field): string
    {
        $depends = $field['depends'] ?? null;
        if (!is_array($depends) || $depends === []) {
            return '';
        }

        $conditions = [];
        foreach ($depends as $condition) {
            if (!is_array($condition)) {
                continue;
            }
            $expression = $this->buildConditionExpression($condition);
            if ($expression !== '') {
                $conditions[] = '(' . $expression . ')';
            }
        }

        return $conditions !== [] ? implode(' && ', $conditions) : '';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldDisabledExpression(array $field): string
    {
        $expr = $this->getFieldVisibilityExpression($field);
        return $expr !== '' ? '!(' . $expr . ')' : '';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function renderFormField(AbstractBlock $parentBlock, array $field): string
    {
        return (string) $parentBlock->getLayout()
            ->createBlock(Template::class)
            ->setTemplate(self::TEMPLATE_FORM_FIELD)
            ->setData('view_model', $this)
            ->setData('field', $field)
            ->toHtml();
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function buildConditionExpression(array $condition): string
    {
        $field = (string) ($condition['field'] ?? '');
        $operator = (string) ($condition['operator'] ?? 'equals');
        $value = isset($condition['value']) ? (string) $condition['value'] : '';

        if ($field === '') {
            return '';
        }

        $fieldExpr = "formState['" . addslashes($field) . "']";
        $scalarExpr = 'String(' . $fieldExpr . " || '')";

        return match ($operator) {
            'not_empty'  => $scalarExpr . " !== ''",
            'empty'      => $scalarExpr . " === ''",
            'not_equals' => $scalarExpr . " !== '" . addslashes($value) . "'",
            default      => $scalarExpr . " === '" . addslashes($value) . "'",
        };
    }

    /**
     * Flatten a nested toOptionArray() result (e.g. website > store group > store view)
     * into a flat list, using non-breaking spaces for indentation.
     *
     * @param array<mixed> $options
     * @return array<int, array{value:string,label:string}>
     */
    private function flattenOptionArray(array $options, int $indent = 0): array
    {
        $flat = [];
        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }
            $value = $option['value'] ?? null;
            $label = (string) ($option['label'] ?? '');
            if (is_array($value)) {
                // Group node — recurse, adding one level of indentation
                $flat = array_merge($flat, $this->flattenOptionArray($value, $indent + 1));
            } else {
                $prefix = $indent > 0 ? str_repeat("\xc2\xa0\xc2\xa0", $indent) : '';
                $flat[] = ['value' => (string) ($value ?? ''), 'label' => $prefix . $label];
            }
        }

        return $flat;
    }
}
