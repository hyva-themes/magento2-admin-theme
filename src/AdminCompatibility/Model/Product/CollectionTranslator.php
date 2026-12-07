<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Fieldset;

class CollectionTranslator implements SectionTranslatorInterface
{
    public function __construct(
        private readonly DownloadableFileStage $downloadableFiles,
        private readonly array $linkModes = []
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if ($section === null) {
            return null;
        }
        return match ($section->getName()) {
            'custom_options' => $this->customOptions($section, $source['product'], $product),
            'related', 'grouped' => $this->links($section, $source, $product),
            'downloadable' => $this->downloadable($section, $source, $product),
            default => isset($this->linkModes[$section->getName()]) ? $this->links($section, $source, $product) : null,
        };
    }

    private function customOptions(UiComponentInterface $section, array $record, Product $product): ?array
    {
        $component = $section->getChildComponents()['options'] ?? null;
        if ($component === null || ($this->config($component)['componentType'] ?? '') !== 'dynamicRows') {
            return null;
        }
        $readonly = $product->getOptionsReadonly();
        $collection = $this->collection($component, (array) ($record['options'] ?? []), 'product[options]');
        $collection['readonly'] = $readonly;
        $config = $this->config($section->getChildComponents()['container_header'] ?? $section);
        $collection['description'] = (string) ($config['content'] ?? '');
        $message = $section->getComponent('message');
        if ($product->getTypeId() === 'bundle' && $message !== null) {
            $collection['disabledWhenChecked'] = 'product[price_type]';
            $collection['disabledMessage'] = (string) ($this->config($message)['content'] ?? '');
        }
        if (!$readonly) {
            $collection['picker'] = [
                'url' => $section->getContext()->getUrl('mui/index/render'),
                'namespace' => 'product_custom_options_listing',
                'label' => (string) __('Import Options'),
                'importOptions' => true,
                'product' => (int) $product->getId(),
                'store' => (int) $product->getStoreId(),
            ];
        }

        return $this->section([$collection], [], $readonly ? [] : ['product[affect_product_custom_options]' => 1], [
            'product[options]', 'product[affect_product_custom_options]',
        ]);
    }

    private function links(UiComponentInterface $section, array $source, Product $product): ?array
    {
        $collections = $replaces = $markers = $fieldsets = [];
        if (!empty($this->linkModes[$section->getName()]['existingOnly']) && !$product->getId()) {
            // Leave the section out of a new product's form; it appears once the product is saved.
            return [];
        }
        $grouped = $section->getName() === 'grouped';
        $groups = $grouped ? [$section] : $section->getChildComponents();
        foreach ($groups as $group) {
            $component = $grouped
                ? ($group->getChildComponents()['associated'] ?? null)
                : $this->findComponent($group, 'dynamicRows');
            if ($component === null) {
                // A plain fieldset beside the rows is left to Magento's configuration and the stock field translator.
                if (isset($this->linkModes[$section->getName()]) && $group instanceof Fieldset) {
                    $fieldsets[] = (string) $group->getName();
                }
                continue;
            }
            $config = $this->config($component);
            if (($config['componentType'] ?? '') !== 'dynamicRows' || ($config['dataScope'] ?? '') !== 'data.links') {
                continue;
            }
            $key = $component->getName();
            if (!preg_match('/\A[a-z0-9_]+\z/', $key)) {
                continue;
            }
            $prefix = "links[$key]";
            $rows = array_values((array) ($source['links'][$key] ?? []));
            $selector = $this->findComponent($group, 'insertListing');
            $readonly = !$selector || (bool) $product->getData(($grouped ? 'grouped' : $key) . '_readonly');
            $collection = $this->collection($component, $rows, $prefix);
            $collection['label'] = $grouped ? '' : (string) ($this->config($group)['label'] ?? '');
            $collection['readonly'] = $readonly;
            $collection['linkRows'] = true;
            $mode = $this->linkModes[$key] ?? [];
            $collection['post'] = !isset($mode['editableOnly']) || !$mode['editableOnly'] || !$readonly;
            $collection['orderKey'] = !empty($mode['unordered']) ? null : 'position';
            $collection['reorder'] = (bool) ($config['dndConfig']['enabled'] ?? true);
            $editable = $grouped ? ['qty'] : [];
            $summary = ['id', 'thumbnail', 'name', 'sku', 'position', 'positionCalculated', ...$editable];
            $collection['summary'] = array_values(array_filter(
                $collection['fields'],
                static fn (array $field) => !in_array($field['path'], $summary, true)
            ));
            $collection['fields'] = array_values(array_filter(
                $collection['fields'],
                static fn (array $field) => in_array($field['path'], $editable, true)
            ));
            $collection['delete'] = null;
            if ($grouped) {
                if (!$collection['fields']) {
                    return null;
                }
                $collection['orderStart'] = 0;
            }
            if (!$readonly) {
                $picker = $this->config($selector);
                $collection['picker'] = [
                    'url' => $picker['update_url'] ?? $picker['render_url'],
                    'namespace' => $picker['ns'],
                    'label' => (string) ($this->config($this->findAction($group) ?? $group)['title'] ?? __('Add Products')),
                    'submitLabel' => (string) __('Add Selected Products'),
                    'product' => (int) $product->getId(),
                    'store' => (int) $product->getStoreId(),
                    'map' => $config['map'] ?? [],
                ];
                $collection['picker'] += $mode['picker'] ?? [];
                $markers += $mode['markers'] ?? [];
            }
            if ($mode) {
                // A registered link section takes its texts and reachability source from Magento's own configuration.
                $collection = array_filter((array) ($mode['options'] ?? []), 'is_string') + $collection;
                $content = $this->config($group->getChildComponents()['button_set'] ?? $group)['content'] ?? '';
                if (is_scalar($content) || $content instanceof \Stringable) {
                    $collection['description'] = (string) $content;
                }
                if (!empty($config['reachabilityUrl'])) {
                    $collection['reachability'] = [
                        'inputs' => array_intersect_key(
                            (array) ($config['reachabilityInputs'] ?? []),
                            array_fill_keys(array_column($collection['rows'], 'id'), true) + ["\0edited-product\0" => true]
                        ),
                        'url' => (string) $config['reachabilityUrl'],
                        'product' => (int) $product->getId(),
                        'store' => (int) $product->getStoreId(),
                        'websites' => array_map('intval', (array) $product->getWebsiteIds()),
                        'status' => (int) $product->getStatus(),
                        'visibility' => (int) $product->getVisibility(),
                    ];
                }
            }
            $collections[] = $collection;
            if ($collection['post']) {
                $replaces[] = $prefix;
            }
        }
        return $collections ? $this->section($collections, [], $markers, $replaces) + ['fieldsets' => $fieldsets] : null;
    }

    private function downloadable(UiComponentInterface $section, array $source, Product $product): ?array
    {
        $collections = $fields = [];
        $switch = $section->getChildComponents()['is_downloadable'] ?? null;
        if ($switch === null || ($control = $this->control($switch)) === null) {
            return null;
        }
        foreach ($section->getChildComponents() as $group) {
            $component = $this->findComponent($group, 'dynamicRows');
            if ($component === null) {
                continue;
            }
            $key = $component->getName();
            if (!in_array($key, ['link', 'sample'], true)) {
                continue;
            }

            $collection = $this->collection($component, (array) ($source['downloadable'][$key] ?? []), "downloadable[$key]");
            $collection['label'] = (string) ($this->config($group)['label'] ?? '');
            if ($key === 'sample') {
                $collection['add'] = (string) __('Add Sample');
            }
            foreach ($group->getChildComponents() as $node) {
                $field = $this->control($node);
                if ($field !== null && str_starts_with($field['path'], 'product.')) {
                    $attribute = substr($field['path'], 8);
                    $field['name'] = "product[$attribute]";
                    $field['value'] = $source['product'][$attribute] ?? $field['default'];
                    $fields[] = $field;
                }
            }
            foreach ($collection['fields'] as &$field) {
                $path = $field['path'];
                if (in_array($path, ['file', 'link_url', 'sample_url', 'sample.file', 'sample.url'], true)) {
                    $field['showWhen'] = [
                        'path' => str_starts_with($path, 'sample.') ? 'sample.type' : 'type',
                        'values' => [$field['type'] === 'fileUploader' ? 'file' : 'url'],
                    ];
                } elseif ($path === 'number_of_downloads') {
                    $field['showWhen'] = ['path' => 'is_unlimited', 'values' => ['0']];
                } elseif ($path === 'price' && $key === 'link') {
                    $field['enableWhen'] = ['name' => 'product[links_purchased_separately]', 'value' => '1'];
                }
            }
            unset($field);
            $collections[] = $collection;
        }
        if (!$collections) {
            return null;
        }

        $control['name'] = $control['path'];
        $control['value'] = $source['is_downloadable'] ?? '0';
        $message = $section->getChildComponents()['downloadable_message'] ?? null;
        $spec = $this->section($collections, $fields, [], []);
        $spec['data']['downloadable'] = [
            'control' => $control,
            'fileDraft' => $this->downloadableFiles->prepare($product),
            'hasWeight' => (string) ($source['product']['product_has_weight'] ?? (int) ($product->getWeight() > 0)) === '1',
            'weightMessage' => $message === null ? '' : (string) ($this->config($message)['content'] ?? ''),
        ];
        if ((string) $control['value'] === '1') {
            $spec['data']['preserved'][$control['name']] = '1';
        } else {
            $spec['data']['preserved'] = $spec['data']['downloadable']['hasWeight'] ? [] : [$control['name'] => '0'];
        }
        $spec['inputCount'] = count($spec['data']['preserved']);
        return $spec;
    }

    public function collection(UiComponentInterface $component, array $rows, string $name, array $nested = []): array
    {
        $config = $this->config($component);
        $record = $component->getChildComponents()[$config['recordTemplate'] ?? 'record'] ?? $component;
        $descendants = $this->rowControls($record, $nested);
        $type = array_values(array_filter($descendants, static fn (array $field) => !empty($field['groups'])));
        if ($type) {
            $groups = $type[0]['groups'];
            foreach ($descendants as &$field) {
                $values = [];
                foreach ($groups as $group) {
                    if (in_array($field['id'], $group['indexes'] ?? [], true)) {
                        array_push($values, ...$group['values']);
                    }
                }
                if ($values) {
                    $field['showWhen'] = ['path' => $type[0]['path'], 'values' => $values];
                }
            }
            unset($field);
        }
        return [
            'name' => $name,
            'label' => (string) ($config['label'] ?? ''),
            'add' => (string) ($config['addButtonLabel'] ?? __('Add')),
            'remove' => (string) ($config['deleteButtonLabel'] ?? __('Remove')),
            'rows' => array_values($rows),
            'fields' => $descendants,
            'delete' => $config['deleteProperty'] ?? null,
            'deleteValue' => (string) ($config['deleteValue'] ?? '1'),
            'orderKey' => 'sort_order',
        ];
    }

    private function rowControls(UiComponentInterface $node, array $nested = []): array
    {
        $controls = [];
        $children = $node->getChildComponents();
        uasort($children, fn ($first, $second) => ($this->config($first)['sortOrder'] ?? 0)
            <=> ($this->config($second)['sortOrder'] ?? 0));
        foreach ($children as $child) {
            $config = $this->config($child);
            $definition = $nested[$child->getName()] ?? null;
            if ($definition !== null || ($config['componentType'] ?? '') === 'dynamicRows') {
                $controls[] = [
                    'id' => $child->getName(),
                    'path' => (string) (($config['dataScope'] ?? '') ?: $child->getName()),
                    'type' => 'collection',
                    'collection' => $definition ?? $this->collection($child, [], ''),
                ];
                continue;
            }
            $control = $this->control($child);
            if ($control !== null) {
                $controls[] = $control;
            } elseif ($child->getChildComponents()) {
                array_push($controls, ...$this->rowControls($child, $nested));
            }
        }

        return $controls;
    }

    public function control(UiComponentInterface $node, bool $includeHidden = false): ?array
    {
        $config = $this->config($node);
        $scope = (string) ($config['dataScope'] ?? '');
        $type = (string) ($config['formElement'] ?? '');
        if (!preg_match('/\A[a-z0-9_]+(?:\.[a-z0-9_]+)*\z/i', $scope)
            || !in_array($type, ['input', 'textarea', 'select', 'checkbox', 'hidden', 'fileUploader'], true)
            || (!$includeHidden && ($config['visible'] ?? true) === false) || $type === 'hidden'
        ) {
            return null;
        }
        $rules = (array) ($config['validation'] ?? []);
        $label = trim((string) ($config['label'] ?? ''));
        $options = (array) ($config['options'] ?? []);
        $caption = (string) ($config['caption'] ?? $config['selectedPlaceholders']['defaultPlaceholder'] ?? '');
        $default = $config['value'] ?? $config['default'] ?? null;
        if ($type === 'select' && $default === null && $caption === '') {
            $default = $this->firstOption($options);
        }
        return [
            'id' => $node->getName(),
            'path' => $scope,
            'type' => $type,
            'label' => $label ?: (string) ($config['description'] ?? __(ucwords(str_replace('_', ' ', $node->getName())))),
            'notice' => (string) ($config['notice'] ?? ''),
            'options' => $options,
            'caption' => $caption,
            'groups' => $config['groupsConfig'] ?? [],
            'required' => !empty($rules['required-entry']) || !empty($config['required']),
            'numeric' => ($config['dataType'] ?? '') === 'number' || !empty($rules['validate-number']),
            'minimum' => !empty($rules['validate-zero-or-greater']) ? 0 : null,
            'integer' => !empty($rules['validate-integer']) || !empty($rules['validate-digits']),
            'maxLength' => $rules['max_text_length'] ?? null,
            'isUrl' => !empty($rules['validate-url']),
            'default' => $default,
            'values' => $config['valueMap'] ?? ['true' => '1', 'false' => '0'],
            'uploadUrl' => $config['uploaderConfig']['url'] ?? '',
            'uploadField' => $config['fileInputName'] ?? 'file',
            'disabled' => !empty($config['disabled']),
        ];
    }

    public function optionValues(array $options): iterable
    {
        foreach ($options as $option) {
            if (!is_array($option) || !empty($option['disabled'])) {
                continue;
            }
            $value = $option['value'] ?? null;
            $group = $option['optgroup'] ?? $value;
            if (is_array($group)) {
                yield from $this->optionValues($group);
            } elseif (is_scalar($value)) {
                yield $value;
            }
        }
    }

    private function firstOption(array $options): mixed
    {
        foreach ($this->optionValues($options) as $value) {
            return $value;
        }
        return null;
    }

    private function findComponent(UiComponentInterface $node, string $type): ?UiComponentInterface
    {
        if (($this->config($node)['componentType'] ?? '') === $type) {
            return $node;
        }
        foreach ($node->getChildComponents() as $child) {
            if ($found = $this->findComponent($child, $type)) {
                return $found;
            }
        }
        return null;
    }

    private function findAction(UiComponentInterface $node): ?UiComponentInterface
    {
        if (($this->config($node)['component'] ?? '') === 'Magento_Ui/js/form/components/button') {
            return $node;
        }
        foreach ($node->getChildComponents() as $child) {
            if ($found = $this->findAction($child)) {
                return $found;
            }
        }
        return null;
    }

    private function config(UiComponentInterface $node): array
    {
        return (array) $node->getData('config');
    }

    public function section(array $collections, array $fields, array $markers, array $replaces): array
    {
        $preserved = $markers;
        foreach ($collections as $collection) {
            if (($collection['post'] ?? true) === false) {
                continue;
            }
            foreach ($collection['rows'] as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $this->addHidden($preserved, $collection['name'] . "[$index]", $this->rowData($collection, $row));
            }
        }
        foreach ($fields as $field) {
            $this->addHidden($preserved, $field['name'], $field['value']);
        }

        return [
            'template' => 'Hyva_AdminCompatibility::product/collection.phtml',
            'data' => [
                'collections' => $collections,
                'fields' => $fields,
                'markers' => $markers,
                'preserved' => $preserved,
            ],
            'inputCount' => count($preserved),
            'replaces' => $replaces,
        ];
    }

    private function rowData(array $collection, array $row): array
    {
        $keys = $collection['postFields'] ?? null;
        if ($keys === null && !empty($collection['linkRows'])) {
            $keys = ['id', ...array_column($collection['fields'], 'path')];
            if ($collection['orderKey']) {
                $keys[] = $collection['orderKey'];
            }
        }
        if ($keys !== null) {
            $row = array_intersect_key($row, array_fill_keys($keys, true));
        }
        foreach ($collection['fields'] as $field) {
            $path = $field['path'];
            if ($field['type'] === 'collection' && isset($row[$path]) && is_array($row[$path])) {
                foreach ($row[$path] as &$child) {
                    if (is_array($child)) {
                        $child = $this->rowData($field['collection'], $child);
                    }
                }
                unset($child);
            }
        }
        return $row;
    }

    private function addHidden(array &$inputs, string $name, mixed $value): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (preg_match('/\A[a-z0-9_]+\z/i', (string) $key)) {
                    $this->addHidden($inputs, $name . "[$key]", $item);
                }
            }
        } elseif (is_scalar($value) || $value === null) {
            $inputs[$name] = is_bool($value) ? (string) (int) $value : (string) $value;
        }
    }
}
