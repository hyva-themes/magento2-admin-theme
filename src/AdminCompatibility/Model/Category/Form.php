<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\Form\OriginalToolbarActions;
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
    private const NAMESPACE = 'category_form';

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
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(Category $category, ?CategoryInterface $parent = null, array $draft = []): ?array
    {
        if ($category->isReadonly() || (!$category->getId() && !$parent)
            || ($draft && !$this->drafts->matches($category, $parent, $draft))
        ) {
            $this->diagnostics->record('category-editor-unsupported-context', ['component' => self::NAMESPACE]);
            return null;
        }
        $namespace = self::NAMESPACE;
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

        if ($prepared['assignments'] !== null
            && (!$this->assignments->supports($declaration['children']['assign_products'] ?? [])
                || (!$category->getProductsReadonly() && !$this->assignments->canRender()))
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

        $inputLimit = (int) ini_get('max_input_vars');
        if ($inputLimit > 0 && count($hidden) + $prepared['inputCount'] + ($image ? 5 : 0) + 5 > $inputLimit) {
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

        $result = [
            'id' => (int) $category->getId(),
            'store' => (int) $category->getStoreId(),
            'name' => (string) $category->getName(),
            'path' => (string) $category->getPath(),
            'parent' => $parent ? ['id' => (int) $parent->getId(), 'name' => (string) $parent->getName()] : null,
            'deleteUrl' => $deleteUrl,
            'assignments' => $prepared['assignments'],
            'assignmentsReadonly' => (bool) $category->getProductsReadonly(),
            'groups' => $prepared['groups'],
            'imageField' => $image,
            'hidden' => $hidden,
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
        if (array_key_exists('category_products', $draft)) {
            if ($result['assignments'] === null
                || ($assignmentsDraft = $this->assignments->restore($category, $draft['category_products'])) === null
            ) {
                return null;
            }
            $result['assignmentsDraft'] = $assignmentsDraft;
            unset($draft['category_products']);
        }
        $restored = $this->drafts->restore($category, $draft, $result['groups'], $image, $hidden);
        return $restored === null ? null : $restored + $result;
    }

    private function preserveImages(Category $category): ?array
    {
        $fields = [];
        $store = (int) $category->getStoreId();
        foreach ($category->getAttributes() as $attribute) {
            if (!$attribute->getBackend() instanceof Image) {
                continue;
            }
            $name = $attribute->getAttributeCode();
            $value = $category->getData($name);
            if ($value !== null && !is_string($value)) {
                return null;
            }
            // Magento clears category image attributes when omitted from the POST.
            $fields[$name] = $value ?? '';
            if ($store && !$attribute->isScopeGlobal()
                && !$this->overriddenValues->containsValue(CategoryInterface::class, $category, $name, $store)
            ) {
                $fields['use_default[' . $name . ']'] = '1';
            }
        }

        return $fields;
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
