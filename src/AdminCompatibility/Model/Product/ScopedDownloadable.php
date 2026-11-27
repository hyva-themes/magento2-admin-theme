<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Downloadable\Model\Product\Type;
use Magento\Downloadable\Ui\DataProvider\Product\Form\Modifier\Composite;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;

class ScopedDownloadable
{
    public const TOKEN = 'hyva_admin_scoped_downloads';
    public const TITLES = 'hyva_admin_download_titles';
    public const TITLE_TOKEN = 'hyva_admin_download_title_draft';
    private const MAX_LENGTH = 255;
    private const COMPONENTS = ['link' => Composite::CONTAINER_LINKS, 'sample' => Composite::CONTAINER_SAMPLES];

    private ?array $pending = null;

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly ResourceConnection $resource,
        private readonly Escaper $escaper,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function appliesTo(Product $product): bool
    {
        return $product->getId() && (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID
            && $product->getTypeId() === Type::TYPE_DOWNLOADABLE;
    }

    public function prepare(Product $product, array $source): ?string
    {
        if ((string) ($source['is_downloadable'] ?? '') !== '1'
            || (empty($source['downloadable']['link']) && empty($source['downloadable']['sample']))
        ) {
            return null;
        }
        return $this->tokens->issue($product, self::TOKEN);
    }

    public function matches(Product $product, string $token): bool
    {
        return $this->tokens->matches($product, self::TOKEN, $token);
    }

    public function prepareFields(Product $product, UiComponentInterface $form, array $source): ?array
    {
        $section = $form->getComponent('downloadable');
        if (!$section || !($section->getData('config/visible') ?? true) || $product->isReadonly()) {
            return null;
        }
        $rows = $this->titles($product);
        if ($rows === null) {
            return null;
        }

        $fields = [];
        foreach (self::COMPONENTS as $kind => $component) {
            $panel = $section->getComponent($component);
            $title = $this->titleControl($panel, $kind);
            $prepared = $source['downloadable'][$kind] ?? [];
            if (!is_array($prepared) || count($prepared) !== count($rows[$kind])
                || ($prepared && ($title === null || !($panel->getData('config/visible') ?? true)))
            ) {
                return null;
            }
            $seen = [];
            foreach ($prepared as $row) {
                $id = (int) ($row[$kind . '_id'] ?? 0);
                $data = $rows[$kind][$id] ?? null;
                if (!$data || isset($seen[$id]) || ($row['title'] ?? null) !== $this->escaper->escapeHtml($data['title'])
                    || (string) ($row['use_default_title'] ?? '') !== ($data['store'] === null ? '1' : '0')
                ) {
                    return null;
                }
                $seen[$id] = true;
                $label = $kind === 'link' ? __('Link title (%1)', $data['default']) : __('Sample title (%1)', $data['default']);
                $fields[] = $this->field(
                    'download_' . $kind . '_' . $id . '_title',
                    self::TITLES . "[$kind][$id]",
                    'title',
                    $data['title'],
                    (string) $label,
                    $title,
                    $data['store'] === null
                ) + [
                    'scopeLabel' => '', 'notice' => '', 'required' => true,
                    'validation' => ['required-entry' => true, 'max_text_length' => self::MAX_LENGTH],
                ];
            }
        }
        if (!$fields) {
            return null;
        }
        $price = $this->preparePrices($section, $source, $product, $rows['link']);
        if ($price !== null) {
            $fields = array_merge($fields, $price['fields']);
        }

        return [
            'id' => 'downloadable',
            'label' => (string) $section->getData('config/label'),
            'sortOrder' => (int) $section->getData('config/sortOrder'),
            'fields' => $fields,
            'marker' => $this->tokens->issue($product, $this->fieldPurpose($product, $rows, $price['rows'] ?? [])),
        ];
    }

    public function restoreDraft(array &$group, array &$posted): bool
    {
        foreach ($group['fields'] as &$field) {
            $name = $field['name'];
            $inherit = &$field['inherit'];
            $flag = $posted[$inherit['name']] ?? null;
            if ($flag === null && !array_key_exists($name, $posted)
                && (!$inherit['checked'] || isset($inherit['defaultValue']))
            ) {
                continue;
            }

            $value = $posted[$name] ?? null;
            $valid = isset($field['validation']['validate-zero-or-greater'])
                ? $this->priceValue($value) !== null
                : $this->titleText($value) && ($flag === '1' || $this->validTitle($value));
            if (!in_array($flag, ['0', '1'], true) || !$valid) {
                return false;
            }
            $inherit['originalValue'] = $field['value'];
            $inherit['originalChecked'] = $inherit['checked'];
            $inherit['checked'] = $flag === '1';
            $field['value'] = $value;
            unset($posted[$name], $posted[$inherit['name']]);
        }
        unset($field, $inherit);

        return true;
    }

    public function stageFields(Product $product, mixed $token, mixed $fields): void
    {
        if ($token === null && $fields === null) {
            return;
        }
        if (!is_string($token) || ($fields !== null && !is_array($fields))) {
            throw $this->changed();
        }
        $this->pending = ['product' => $product, 'token' => $token, 'fields' => $fields ?? []];
    }

    public function saveFields(Product $product): void
    {
        if (($this->pending['product'] ?? null) !== $product) {
            return;
        }
        ['token' => $token, 'fields' => $posted] = $this->pending;
        $this->pending = null;

        $fresh = clone $product;
        $fresh->unsetData('downloadable_links')->unsetData('downloadable_samples');
        $rows = $this->titles($fresh);
        if ($rows === null) {
            throw $this->changed();
        }
        if (!$this->tokens->matches($product, $this->fieldPurpose($product, $rows), $token)) {
            $prices = $this->prices($fresh, $fresh->getOrigData('links_purchased_separately'));
            if (!$prices || !$this->tokens->matches($product, $this->fieldPurpose($product, $rows, $prices), $token)) {
                throw $this->changed();
            }
            if (array_key_exists('price', $posted)) {
                $this->savePrices($fresh, $prices, $posted['price']);
                unset($posted['price']);
            }
        }
        if (array_diff_key($posted, $rows)) {
            throw $this->changed();
        }
        $updates = [];
        foreach ($posted as $kind => $titles) {
            if (!is_array($titles) || !$titles) {
                throw $this->changed();
            }
            foreach ($titles as $id => $data) {
                $useDefault = $data['use_default_title'] ?? null;
                $title = $data['title'] ?? null;
                if (!isset($rows[$kind][$id]) || !is_array($data) || count($data) !== 2
                    || !in_array($useDefault, ['0', '1'], true) || !is_string($title)
                    || ($useDefault === '0' && !$this->validTitle($title))
                ) {
                    throw $this->changed();
                }
                $value = $useDefault === '1' ? null : $title;
                if ($rows[$kind][$id]['store'] !== $value) {
                    $updates[$kind][] = [
                        $kind . '_id' => $id, 'store_id' => (int) $product->getStoreId(), 'title' => $value,
                    ];
                }
            }
        }
        // The core link resource saves website prices together with titles.
        foreach ($updates as $kind => $titles) {
            $this->resource->getConnection()->insertOnDuplicate(
                $this->resource->getTableName('downloadable_' . $kind . '_title'),
                $titles,
                ['title']
            );
        }
    }

    private function preparePrices(UiComponentInterface $section, array $source, Product $product, array $links): ?array
    {
        $rows = $this->prices($product, $source['product']['links_purchased_separately'] ?? null);
        $panel = $section->getComponent(self::COMPONENTS['link']);
        $grid = $panel?->getComponent('link');
        $container = $grid?->getComponent('record')?->getComponent('container_link_price');
        $price = (array) $container?->getComponent('link_price')?->getData('config');
        $inherit = (array) $container?->getComponent('use_default_price')?->getData('config');
        $sourceImport = ['linksPurchasedSeparately' => '${$.provider}:data.product.links_purchased_separately'];
        if (!$rows || !($panel->getData('config/visible') ?? true) || $grid?->getData('config/dataScope') !== 'downloadable'
            || ($price['dataScope'] ?? null) !== 'price' || ($price['formElement'] ?? null) !== 'input'
            || ($price['component'] ?? null) !== 'Magento_Downloadable/js/components/price-handler'
            || ($price['validation'] ?? null) !== ['validate-zero-or-greater' => true] || empty($container?->getData('config/label'))
            || ($price['imports'] ?? null) !== $sourceImport + ['useDefaultPrice' => '${$.parentName}.use_default_price:checked',
                '__disableTmpl' => ['linksPurchasedSeparately' => false, 'useDefaultPrice' => false]]
            || ($inherit['dataScope'] ?? null) !== 'use_default_price' || ($inherit['componentType'] ?? null) !== 'checkbox'
            || ($inherit['component'] ?? null) !== 'Magento_Downloadable/js/components/use-price-default-handler'
            || ($inherit['valueMap'] ?? null) !== ['false' => '0', 'true' => '1'] || empty($inherit['description'])
            || ($inherit['imports'] ?? null) !== $sourceImport + ['__disableTmpl' => ['linksPurchasedSeparately' => false]]
        ) {
            return null;
        }
        foreach ([$price, $inherit] as $config) {
            if (!($config['visible'] ?? true) || !empty($config['disabled']) || !empty($config['componentDisabled'])
                || array_filter(array_intersect_key($config, array_flip(['exports', 'listens', 'links', 'switcherConfig'])))
            ) {
                return null;
            }
        }
        $fields = [];
        foreach ($source['downloadable']['link'] as $prepared) {
            $id = (int) ($prepared['link_id'] ?? 0);
            $row = $rows[$id] ?? null;
            $checked = $row !== null && !$row['website'];
            if ($row === null || ($prepared['price'] ?? null) !== $row['value']
                || (string) ($prepared['use_default_price'] ?? '') !== ($checked ? '1' : '0')
            ) {
                return null;
            }
            $scope = 'download_link_' . $id . '_price';
            $name = self::TITLES . "[price][$id]";
            $field = $this->field(
                $scope,
                $name,
                'price',
                $row['value'],
                (string) __('Link price (%1)', $links[$id]['title']),
                $inherit,
                $checked
            );
            $field['inherit']['defaultValue'] = $row['default'];
            $fields[] = $field + [
                'scopeLabel' => (string) __('[WEBSITE]'),
                'notice' => (string) __('Price in %1 for this website.', $product->getStore()->getBaseCurrencyCode()),
                'required' => false,
                'validation' => $price['validation'],
            ];
        }

        return $fields ? ['rows' => $rows, 'fields' => $fields] : null;
    }

    private function prices(Product $product, mixed $purchasedSeparately): array
    {
        $type = $product->getTypeInstance();
        if ((string) $purchasedSeparately !== '1' || !$type instanceof Type || !(int) $product->getStore()->getWebsiteId()
            || (int) $this->config->getValue(Store::XML_PATH_PRICE_SCOPE, ScopeInterface::SCOPE_STORE, $product->getStoreId())
                !== Store::PRICE_SCOPE_WEBSITE
        ) {
            return [];
        }
        $rows = [];
        foreach ($type->getLinks($product) as $link) {
            $id = (int) $link->getId();
            $website = $link->getData('website_price');
            $default = $link->getData('default_price');
            if ($id <= 0 || isset($rows[$id]) || ($website !== null && $this->priceValue((string) $website) === null)
                || ($default !== null && $this->priceValue((string) $default) === null)
            ) {
                return [];
            }
            $rows[$id] = [
                'website' => $website,
                'default' => number_format((float) $default, 2, '.', ''),
                'rawDefault' => $default,
                'value' => number_format((float) $link->getPrice(), 2, '.', ''),
            ];
        }
        ksort($rows);
        return $rows;
    }

    private function savePrices(Product $product, array $rows, mixed $posted): void
    {
        if (!is_array($posted) || !$posted || array_diff_key($posted, $rows)) {
            throw $this->changed();
        }
        $website = (int) $product->getStore()->getWebsiteId();
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('downloadable_link_price');
        foreach ($posted as $id => $data) {
            $useDefault = $data['use_default_price'] ?? null;
            $value = $this->priceValue($data['price'] ?? null);
            if (!is_array($data) || count($data) !== 2 || !in_array($useDefault, ['0', '1'], true) || $value === null) {
                throw $this->changed();
            }
            $previous = $rows[$id]['website'];
            $value = $useDefault === '1' ? null : $value;
            if ($previous === $value) {
                continue;
            }
            if ($previous === null) {
                $connection->insert($table, ['link_id' => $id, 'website_id' => $website, 'price' => $value]);
                continue;
            }
            $where = ['link_id = ?' => $id, 'website_id = ?' => $website, 'price = ?' => $previous];
            if ($value === null) {
                // Magento's product link builder drops the use_default_price flag.
                if (!$connection->delete($table, $where)) {
                    throw $this->changed();
                }
                continue;
            }
            if (!$connection->update($table, ['price' => $value], $where)) {
                $current = $connection->select()->from($table, 'price')
                    ->where('link_id = ?', $id)->where('website_id = ?', $website)->forUpdate();
                if ($connection->fetchOne($current) !== $previous) {
                    throw $this->changed();
                }
            }
        }
    }

    private function priceValue(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 44 || ($value !== '' && !is_numeric($value))) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return '0';
        }
        return preg_match('/\A\+?0*[0-9]{0,14}(?:\.[0-9]*)?\z/', $value)
            || ((float) $value >= 0.0 && (float) $value < 1e14) ? $value : null;
    }

    private function titles(Product $product): ?array
    {
        $type = $product->getTypeInstance();
        if (!$type instanceof Type) {
            return null;
        }
        $rows = ['link' => [], 'sample' => []];
        foreach (['link' => $type->getLinks($product), 'sample' => $type->getSamples($product)] as $kind => $items) {
            foreach ($items as $item) {
                $id = (int) $item->getId();
                $default = $item->getData('default_title');
                $title = $item->getData('title');
                $store = $item->getData('store_title');
                if ($id <= 0 || isset($rows[$kind][$id]) || !$this->validTitle($default) || !$this->validTitle($title)
                    || ($store !== null && !$this->validTitle($store))
                ) {
                    return null;
                }
                $rows[$kind][$id] = ['default' => $default, 'store' => $store, 'title' => $title];
            }
            ksort($rows[$kind]);
        }
        return $rows;
    }

    private function validTitle(mixed $title): bool
    {
        return $this->titleText($title) && trim($title) !== '' && $title !== '0';
    }

    private function titleText(mixed $title): bool
    {
        return is_string($title) && mb_check_encoding($title, 'UTF-8') && !str_contains($title, "\0")
            && mb_strlen($title, 'UTF-8') <= self::MAX_LENGTH;
    }

    private function titleControl(?UiComponentInterface $panel, string $kind): ?array
    {
        $name = $kind . '_title';
        $grid = $panel?->getComponent($kind);
        $container = $grid?->getComponent('record')?->getComponent('container_' . $name);
        $title = (array) $container?->getComponent($name)?->getData('config');
        $inherit = (array) $container?->getComponent('use_default_title')?->getData('config');
        if ($grid?->getData('config/dataScope') !== 'downloadable' || !$container
            || ($title['dataScope'] ?? null) !== 'title' || ($title['formElement'] ?? null) !== 'input'
            || ($title['validation'] ?? []) !== ['required-entry' => true]
            || !in_array($title['component'] ?? '', ['', 'Magento_Ui/js/form/element/abstract'], true)
            || array_filter(array_intersect_key($title, array_flip(['imports', 'exports', 'links', 'listens', 'switcherConfig'])))
            || !($title['visible'] ?? true) || !empty($title['disabled']) || !empty($title['componentDisabled'])
            || ($inherit['dataScope'] ?? null) !== 'use_default_title' || ($inherit['componentType'] ?? null) !== 'checkbox'
            || ($inherit['valueMap'] ?? []) !== ['false' => '0', 'true' => '1']
            || (string) ($inherit['exports']['checked'] ?? '') !== '${$.parentName}.' . $name . ':disabled'
            || !($inherit['visible'] ?? true) || !empty($inherit['disabled']) || empty($inherit['description'])
        ) {
            return null;
        }
        return $inherit;
    }

    private function field(
        string $scope,
        string $name,
        string $column,
        string $value,
        string $label,
        array $inherit,
        bool $checked
    ): array {
        return [
            'id' => 'product_' . $scope,
            'scope' => $scope,
            'name' => $name . "[$column]",
            'label' => $label,
            'type' => 'input',
            'value' => $value,
            'omitUntouched' => false,
            'disabled' => false,
            'inherit' => [
                'name' => $name . "[use_default_$column]",
                'value' => '1',
                'checked' => $checked,
                'label' => (string) $inherit['description'],
            ],
        ];
    }

    private function fieldPurpose(Product $product, array $rows, array $prices = []): string
    {
        if ($prices) {
            $rows['website'] = (int) $product->getStore()->getWebsiteId();
            $rows['price'] = $prices;
        }
        return self::TITLE_TOKEN . ':' . hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function changed(): LocalizedException
    {
        return new LocalizedException(__('The downloadable information changed. Reload the product before saving.'));
    }
}
