<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\FormSectionDraftInterface;
use Hyva\AdminCompatibility\Model\Form\NativeSection;
use Hyva\AdminCompatibility\Model\Form\OriginalToolbarActions;
use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Form\UiFormSubmission;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Block\Adminhtml\Category\Edit\DeleteButton;
use Magento\Catalog\Block\Adminhtml\Category\Edit\SaveButton;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\Attribute\Backend\Image;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Config\DataFactory;

class Form
{
    private const FORM_NAMESPACE = 'category_form';

    /**
     * Category form data the editor posts in its own way: the record's ids, the inheritance flags (the fields post
     * theirs; see UiFormSubmission for the others), the products in the category, and Adobe Commerce's staging ids.
     * Everything else of the form data is posted as Magento's form posts it.
     */
    private const MAGENTO_DATA = [
        'entity_id', 'store_id', 'use_default', 'category_products', 'row_id', 'created_in', 'updated_in',
    ];

    /**
     * Wire the category_form UI component, its field translators and the draft restorer.
     *
     * @param LayoutFactory $layouts
     * @param StructureFactory $structures
     * @param ContextFactory $contexts
     * @param UiComponentFactory $components
     * @param DataFactory $uiConfig
     * @param ScopeOverriddenValue $overriddenValues
     * @param FormFields $fields
     * @param ButtonProviderFactory $buttons
     * @param OriginalToolbarActions $originalToolbar
     * @param AuthorizationInterface $authorization
     * @param Assignments $assignments
     * @param ImageField $imageField
     * @param FormDraft $drafts
     * @param FallbackDiagnostics $diagnostics
     * @param Compatibility $compatibility
     * @param FieldExtensions $extensions
     * @param PreparedAdminAction $actions
     * @param ProviderRemainder $providerRemainder
     * @param UiFormSubmission $submission
     */
    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly ScopeOverriddenValue $overriddenValues,
        private readonly FormFields $fields,
        private readonly ButtonProviderFactory $buttons,
        private readonly OriginalToolbarActions $originalToolbar,
        private readonly AuthorizationInterface $authorization,
        private readonly Assignments $assignments,
        private readonly ImageField $imageField,
        private readonly FormDraft $drafts,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly Compatibility $compatibility,
        private readonly FieldExtensions $extensions,
        private readonly PreparedAdminAction $actions,
        private readonly ProviderRemainder $providerRemainder,
        private readonly UiFormSubmission $submission
    ) {
    }

    /**
     * The native category editor read from category_form, or null when it holds something the editor cannot show.
     *
     * @param Category $category
     * @param CategoryInterface|null $parent The parent of a new subcategory.
     * @param array $draft The posted values of a rejected save, restored into the form.
     * @return array|null
     */
    public function prepare(Category $category, ?CategoryInterface $parent = null, array $draft = []): ?array
    {
        if ($category->isReadonly() || (!$category->getId() && !$parent)
            || ($draft && !$this->drafts->matches($category, $parent, $draft))
        ) {
            $this->diagnostics->record('category-editor-unsupported-context', ['component' => self::FORM_NAMESPACE]);
            return null;
        }
        $namespace = self::FORM_NAMESPACE;
        $declaration = $this->uiConfig->create(['componentName' => $namespace])->get($namespace);
        $declaredButtons = $declaration['arguments']['data']['buttons'] ?? [];
        $knownButtons = [
            'save' => SaveButton::class,
            'delete' => DeleteButton::class,
        ];
        $originalActions = $this->originalToolbar->prepare($declaredButtons, $knownButtons, $namespace);
        if ($originalActions === null || !isset($declaredButtons['save'])) {
            return null;
        }

        $form = $this->components->create($namespace, null, [
            'context' => $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]),
            'structure' => $this->structures->create(),
        ]);
        $this->prepareComponent($form);
        $record = $form->getDataSourceData()['data'] ?? [];
        if ((int) ($record['entity_id'] ?? 0) !== (int) $category->getId()
            || (int) ($record['store_id'] ?? -1) !== (int) $category->getStoreId()
        ) {
            return null;
        }

        $prepared = $this->fields->prepare($form, $record, $category);
        if ($prepared === null) {
            return null;
        }
        $image = $this->imageField->prepare($form, $record, $category);
        if ($image === null) {
            $this->diagnostics->record('form-field-unsupported', [
                'component' => $namespace, 'group' => 'content', 'field' => 'image',
            ]);
            return null;
        }
        if ($image && !in_array('content', array_column($prepared['groups'], 'id'), true)) {
            $prepared['groups'][] = ['id' => 'content', 'label' => (string) __('Content'), 'fields' => []];
        }

        $sections = [];
        if ($prepared['assignments'] !== null
            && !$this->assignments->supports($declaration['children']['assign_products'] ?? [])
        ) {
            // A module that replaces Products in Category registers a section for the fieldset.
            $section = $this->section($form, 'assign_products', $record, $prepared['names']);
            if ($section === null) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => $namespace, 'group' => 'assign_products',
                ]);
                return null;
            }
            $sections['assign_products'] = $section;
            $prepared['names'] += array_fill_keys($section->recordKeys, true);
            $prepared['assignments'] = null;
        }
        // A fieldset listed as opening on Magento's page becomes a native section when a module registers one for it
        // (Adobe Commerce's Category Permissions); when that section declines, the fieldset stays a link.
        foreach ($prepared['legacySections'] as $key => $legacy) {
            $id = (string) ($legacy['id'] ?? '');
            if ($id === '' || isset($sections[$id]) || !$this->compatibility->section($namespace, $id)) {
                continue;
            }
            $section = $this->section($form, $id, $record, $prepared['names']);
            if ($section !== null) {
                $sections[$id] = $section;
                $prepared['names'] += array_fill_keys($section->recordKeys, true);
                unset($prepared['legacySections'][$key]);
            }
        }
        $prepared['legacySections'] = array_values($prepared['legacySections']);
        if ($prepared['assignments'] !== null && !$category->getProductsReadonly()
            && !$this->assignments->canRender()
        ) {
            $this->diagnostics->record('form-group-unsupported', [
                'component' => $namespace, 'group' => 'assign_products',
            ]);
            return null;
        }

        $hidden = $this->preserveImages($category);
        if ($image && $hidden !== null) {
            unset($hidden['image'], $hidden['use_default[image]']);
        }
        if ($hidden === null || array_intersect_key($hidden, $prepared['names'])) {
            return null;
        }
        $hidden += ['store_id' => $record['store_id']];
        $hidden += $parent ? ['parent' => (int) $parent->getId()] : ['entity_id' => $record['entity_id']];

        // Magento's form posts its whole data source with every save: the record, with each field's starting value
        // and, on a store view, each field's "Use Default Value" flag. The editor posts the fields it shows; the rest
        // goes as it is, so a field the editor does not show keeps its value and its inheritance.
        $submission = $this->submission->record($form, $record);
        $data = array_diff_key($submission['record'], array_flip(self::MAGENTO_DATA));
        if ((int) $category->getStoreId()) {
            $data['use_default'] = $submission['useDefault'];
        }
        $handled = $hidden + $prepared['names'] + ($image ? [$image['name'] => true] : []);
        if (!$parent) {
            // An existing category posts the form's parent field as Magento's page does (0: not a new subcategory).
            unset($handled['parent']);
        }
        $providerValues = $this->providerRemainder->inputs($data, $handled, ['use_default']);
        if ($providerValues === null) {
            $this->diagnostics->record('form-provider-data-unsupported', ['component' => $namespace]);
            return null;
        }

        $inputLimit = (int) ini_get('max_input_vars');
        if ($inputLimit > 0
            && count($hidden) + count($providerValues) + $prepared['inputCount'] + ($image ? 5 : 0) + 5 > $inputLimit
        ) {
            $this->diagnostics->record('form-input-limit-exceeded', ['component' => $namespace]);
            return null;
        }

        $deleteUrl = null;
        if (!$parent && isset($declaredButtons['delete'])) {
            $button = $this->buttons->create(DeleteButton::class);
            $buttonData = $button->getButtonData();
            if ($button instanceof DeleteButton && $buttonData
                && (!isset($buttonData['aclResource']) || $this->authorization->isAllowed($buttonData['aclResource']))
            ) {
                $deleteUrl = $button->getDeleteUrl(['id' => $category->getId(), 'store' => $category->getStoreId()]);
            }
        }

        $links = [];
        foreach (array_keys($originalActions) as $button) {
            $link = $this->navigationLink((string) $declaredButtons[$button]);
            if ($link !== null) {
                $links[] = $link;
                unset($originalActions[$button]);
            }
        }

        $result = [
            'id' => (int) $category->getId(),
            'store' => (int) $category->getStoreId(),
            'name' => (string) $category->getName(),
            'path' => (string) $category->getPath(),
            'childrenCount' => (int) $category->getChildrenCount(),
            'parent' => $parent ? [
                'id' => (int) $parent->getId(), 'name' => (string) $parent->getName(),
                'path' => (string) $parent->getPath(),
                // Its direct subcategories (children_count counts every level below).
                'children' => $parent instanceof Category
                    ? count(array_filter(explode(',', (string) $parent->getChildren()))) : 0,
            ] : null,
            'deleteUrl' => $deleteUrl,
            'assignments' => $prepared['assignments'],
            'assignmentsReadonly' => (bool) $category->getProductsReadonly(),
            'sections' => $this->sectionData($sections),
            'links' => $links,
            'groups' => $prepared['groups'],
            'imageField' => $image,
            'hidden' => $hidden,
            'providerValues' => $providerValues,
            'legacySections' => [
                ...$prepared['legacySections'],
                ...array_map(static fn (string $label): array => ['label' => $label], array_values($originalActions)),
            ],
            'draft' => (bool) $draft,
            'contentDraft' => false,
            'stylesCleared' => false,
            'originalUrlKey' => (string) $category->getOrigData('url_key'),
        ];
        if (!$draft) {
            return $result;
        }
        foreach ($sections as $id => $section) {
            $owner = $this->compatibility->section($namespace, $id);
            $values = array_intersect_key($draft, array_flip($section->recordKeys));
            $restored = $owner instanceof FormSectionDraftInterface ? $owner->restore($section, $values) : null;
            if ($restored === null && ($values || $owner instanceof FormSectionDraftInterface)) {
                return null;
            }
            $sections[$id] = $restored ?? $section;
            $draft = array_diff_key($draft, $values);
        }
        $result['sections'] = $this->sectionData($sections);
        if (array_key_exists('category_products', $draft)) {
            if ($result['assignments'] === null
                || ($assignmentsDraft = $this->assignments->restore($category, $draft['category_products'])) === null
            ) {
                return null;
            }
            $result['assignmentsDraft'] = $assignmentsDraft;
            unset($draft['category_products']);
        }
        $restored = $this->drafts->restore($category, $draft, $result['groups'], $image, $hidden, $providerValues);
        return $restored === null ? null : $restored + $result;
    }

    /**
     * A module's native section for a fieldset, or null when it posts an input the form already posts.
     *
     * @param UiComponentInterface $form
     * @param string $name The fieldset name.
     * @param array $record The category's form data.
     * @param array<string,true> $names inputs the form already posts
     * @return NativeSection|null
     */
    private function section(UiComponentInterface $form, string $name, array $record, array $names): ?NativeSection
    {
        $owner = $this->compatibility->section(self::FORM_NAMESPACE, $name);
        $fieldset = $form->getComponent($name);
        $section = $owner && $fieldset ? $owner->translate($fieldset, $record, self::FORM_NAMESPACE) : null;
        if ($section === null || $this->extensions->resolveTemplate($section->template, null) === null
            || array_filter(
                $section->recordKeys,
                static fn (mixed $key): bool => !is_string($key) || isset($names[$key])
            )
        ) {
            return null;
        }

        return $section;
    }

    /**
     * The template data of each native section, in order.
     *
     * @param array<string,NativeSection> $sections
     * @return array
     */
    private function sectionData(array $sections): array
    {
        $data = [];
        foreach ($sections as $id => $section) {
            $data[] = [
                'id' => $id, 'label' => $section->label, 'template' => $section->template, 'data' => $section->data
            ];
        }

        return $data;
    }

    /**
     * A toolbar button that only opens another admin page, such as Catalog Events' Add Event, becomes a link.
     *
     * @param string $provider The button provider class.
     * @return array{label:string,url:string,sortOrder:int}|null
     */
    private function navigationLink(string $provider): ?array
    {
        $button = $this->buttons->create($provider)->getButtonData();
        if (!is_array($button)
            || array_diff(array_keys($button), ['id', 'label', 'on_click', 'class', 'sort_order', 'aclResource'])
        ) {
            return null;
        }
        $url = $this->actions->getNavigationUrl($button['on_click'] ?? null);
        $resource = $button['aclResource'] ?? null;
        $link = $url !== null ? $this->actions->toolbarLink($url, is_string($resource) ? $resource : null) : null;
        if ($link === null || ($link['resource'] !== null && !$this->authorization->isAllowed($link['resource']))) {
            return null;
        }

        return [
            'label' => (string) $button['label'],
            'url' => $link['url'],
            'sortOrder' => (int) ($button['sort_order'] ?? 0)
        ];
    }

    /**
     * Check the category's image attributes: each holds a file name or nothing.
     *
     * Magento's form posts a stored image with the rest of the record (the provider's image rows) and nothing for an
     * empty one, which the save then clears; the editor's provider values do the same.
     *
     * @param Category $category
     * @return array<string,string>|null Empty, or null when an image attribute holds a value other than a file name.
     */
    private function preserveImages(Category $category): ?array
    {
        foreach ($category->getAttributes() as $attribute) {
            $value = $attribute->getBackend() instanceof Image ? $category->getData($attribute->getAttributeCode()) : null;
            if ($value !== null && !is_string($value)) {
                return null;
            }
        }

        return [];
    }

    /**
     * Prepare a UI component and all of its children, children first.
     *
     * @param UiComponentInterface $component
     * @return void
     */
    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
