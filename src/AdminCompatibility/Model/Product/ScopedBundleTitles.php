<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Bundle\Model\Product\Type;
use Magento\Bundle\Model\ResourceModel\Option as OptionResource;
use Magento\Bundle\Ui\DataProvider\Product\Form\Modifier\BundlePanel;
use Magento\Catalog\Model\Product;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\Store;
use Magento\Ui\Component\Form\Field;

class ScopedBundleTitles
{
    public const FIELD = 'hyva_admin_bundle_option_titles';
    public const PROOF = 'hyva_admin_bundle_option_titles_proof';
    private const SCOPES = ['default_title' => 'title', 'title' => 'store_title'];
    private const MAX_LENGTH = 255;

    private ?Product $product = null;
    private string $proof;
    private array $titles = [];

    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly ScopedSaveToken $tokens,
        private readonly Serialize $serializer
    ) {
    }

    public function prepare(UiComponentInterface $form, array $source, Product $product): ?array
    {
        if (!class_exists(BundlePanel::class)) {
            return null;
        }
        $section = $form->getComponent(BundlePanel::CODE_BUNDLE_DATA);
        $code = BundlePanel::CODE_BUNDLE_OPTIONS;
        $info = $section?->getComponent($code)?->getComponent('record')?->getComponent('product_bundle_container')
            ?->getComponent('option_info');
        $options = $source[$code][$code] ?? null;
        if (!$info || !is_array($options)) {
            return null;
        }

        $labels = [];
        foreach (self::SCOPES as $scope => $name) {
            $field = $info->getComponent($name);
            $config = (array) $field?->getData('config');
            if (!$field instanceof Field || ($config['dataScope'] ?? '') !== $scope
                || ($config['formElement'] ?? '') !== 'input' || empty($config['label'])
                || ($config['validation'] ?? []) !== ['required-entry' => true]
                || !in_array($config['component'] ?? '', ['', 'Magento_Ui/js/form/element/abstract'], true)
                || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens'])))
                || !($config['visible'] ?? true) || !empty($config['disabled']) || !empty($config['componentDisabled'])
            ) {
                return null;
            }
            $labels[$scope] = $config['label'];
        }

        $rows = [];
        foreach ($options as $option) {
            $id = is_array($option) ? (int) ($option['option_id'] ?? 0) : 0;
            if ($id <= 0 || isset($rows[$id]) || !is_string($option['default_title'] ?? null)
                || !is_string($option['title'] ?? null)
            ) {
                return null;
            }
            $rows[$id] = array_intersect_key($option, self::SCOPES);
        }
        if (!$rows || $product->getCompositeReadonly()) {
            return [];
        }

        $current = $this->snapshot($product);
        if (count($current) !== count($rows)) {
            return null;
        }
        foreach ($rows as $id => $row) {
            if (!isset($current[$id]) || $row['default_title'] !== $current[$id]['default_title']
                || $row['title'] !== ($current[$id]['store_title'] ?? $current[$id]['default_title'])
            ) {
                return null;
            }
        }

        return [
            'proof' => $this->tokens->issue($product, $this->purpose($current)),
            'id' => BundlePanel::CODE_BUNDLE_DATA,
            'label' => (string) ($section->getData('config/label') ?? __('Bundle Items')),
            'sortOrder' => (int) $section->getData('config/sortOrder'),
            'fields' => [],
            'template' => 'Hyva_AdminCompatibility::product/scoped-bundle-titles.phtml',
            'rows' => $rows,
            'labels' => $labels,
            'inputCount' => count($rows) * count($labels),
            'maxLength' => self::MAX_LENGTH,
        ];
    }

    public function restoreDraft(array &$section, mixed $titles, bool $current): bool
    {
        if (!$this->validTitles($titles)) {
            return false;
        }
        if (!$current) {
            $section['titlesChanged'] = true;
            return true;
        }

        $section['initialRows'] = $section['rows'];
        foreach ($titles as $id => $fields) {
            if (!isset($section['rows'][$id])) {
                return false;
            }
            $section['rows'][$id] = array_replace($section['rows'][$id], $fields);
        }
        return true;
    }

    public function stage(Product $product, mixed $titles, mixed $proof): void
    {
        if ($product->getTypeId() !== ScopedComposite::BUNDLE || $product->getCompositeReadonly() || !is_string($proof)
            || !$this->tokens->matches($product, $this->purpose($this->snapshot($product)), $proof)
        ) {
            throw $this->staleTitles();
        }
        if (!$this->validTitles($titles)) {
            throw new LocalizedException(__('Enter a bundle option title of up to %1 characters.', self::MAX_LENGTH));
        }

        $this->product = $product;
        $this->titles = $titles;
        $this->proof = $proof;
    }

    private function validTitles(mixed $titles): bool
    {
        if (!is_array($titles) || !$titles) {
            return false;
        }
        foreach ($titles as $id => $fields) {
            if (!is_int($id) || $id <= 0 || !is_array($fields) || !$fields || array_diff_key($fields, self::SCOPES)) {
                return false;
            }
            foreach ($fields as $title) {
                if (!is_string($title) || trim($title) === '' || !mb_check_encoding($title, 'UTF-8')
                    || mb_strlen($title, 'UTF-8') > self::MAX_LENGTH
                ) {
                    return false;
                }
            }
        }
        return true;
    }

    public function save(mixed $product): void
    {
        if (!$this->product || $product !== $this->product) {
            return;
        }
        $optionResource = $this->objects->get(OptionResource::class);
        $connection = $optionResource->getConnection();
        if ($connection->getTransactionLevel() < 1) {
            throw $this->staleTitles();
        }
        $current = $this->snapshot($product, true);
        if (!$this->tokens->matches($product, $this->purpose($current), $this->proof)) {
            throw $this->staleTitles();
        }

        $options = $this->objects->get(Type::class)->getOptionsCollection($product);
        $updates = [];
        foreach ($this->titles as $id => $titles) {
            $option = $options->getItemById($id);
            if (!isset($current[$id]) || !$option || !$option->getId()) {
                throw $this->staleTitles();
            }
            $update = clone $option;
            $default = $titles['default_title'] ?? $current[$id]['default_title'];
            $row = $current[$id];
            unset($row['store_title']);
            $update->setData([
                'store_id' => isset($titles['title']) ? $product->getStoreId() : Store::DEFAULT_STORE_ID,
                'title' => $titles['title'] ?? $default,
                'default_title' => $default,
            ] + $row);
            $updates[] = $update;
        }

        // Preserve the existing product transaction and save only the changed options.
        foreach ($updates as $update) {
            $optionResource->save($update);
        }
        $this->product = null;
        $this->titles = [];
    }

    private function snapshot(Product $product, bool $lock = false): array
    {
        $select = clone $this->objects->get(Type::class)->getOptionsCollection($product)->getSelect();
        $select->reset(Select::COLUMNS)->columns('*', 'main_table')->columns([
            'default_title' => 'option_value_default.title',
            'store_title' => 'option_value.title',
        ])->forUpdate($lock);
        $rows = array_column($this->objects->get(OptionResource::class)->getConnection()->fetchAll($select), null, 'option_id');
        ksort($rows);
        return $rows;
    }

    private function purpose(array $rows): string
    {
        return self::PROOF . ':' . hash('sha256', $this->serializer->serialize($rows));
    }

    private function staleTitles(): LocalizedException
    {
        return new LocalizedException(__('The bundle option titles changed. Review the current titles before saving again.'));
    }
}
