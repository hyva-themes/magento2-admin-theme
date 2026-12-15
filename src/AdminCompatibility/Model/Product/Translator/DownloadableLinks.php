<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Hyva\AdminCompatibility\Model\Product\DownloadableFileStage;
use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Model\Product\Type;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;

/**
 * Downloadable links and samples (the product form's "downloadable" section) as product collections, with Magento's
 * "downloadable product" switch and the fields beside the lists. CollectionTranslator hands the section here; the
 * page draws it with the downloadable kind (product/collection/downloadable.phtml).
 */
class DownloadableLinks implements SectionTranslatorInterface
{
    /** Magento's store settings the downloadable section falls back to. */
    private const CONFIG_SHAREABLE = 'catalog/downloadable/shareable';
    private const CONFIG_LINKS_TITLE = 'catalog/downloadable/links_title';
    private const CONFIG_SAMPLES_TITLE = 'catalog/downloadable/samples_title';
    private const CONFIG_BASE_CURRENCY = 'currency/options/base';

    public function __construct(
        private readonly CollectionTranslator $collections,
        private readonly DownloadableFileStage $downloadableFiles,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if ($section === null) {
            return null;
        }
        $collections = $fields = [];
        $switch = $section->getChildComponents()['is_downloadable'] ?? null;
        if ($switch === null || ($control = $this->collections->control($switch)) === null) {
            return null;
        }
        foreach ($section->getChildComponents() as $group) {
            $component = $this->collections->findComponent($group, 'dynamicRows');
            if ($component === null) {
                continue;
            }
            $key = $component->getName();
            if (!in_array($key, ['link', 'sample'], true)) {
                continue;
            }

            $rows = (array) ($source['downloadable'][$key] ?? []);
            $collection = $this->collections->collection($component, $rows, "downloadable[$key]");
            $collection['label'] = (string) ($this->config($group)['label'] ?? '');
            if ($key === 'sample') {
                $collection['add'] = (string) __('Add Sample');
            }
            foreach ($group->getChildComponents() as $node) {
                $field = $this->collections->control($node);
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
        $spec = $this->collections->section($collections, $fields, [], []);
        $spec['data']['downloadable'] = [
            'control' => $control,
            'fileDraft' => $this->downloadableFiles->prepare($product),
            'hasWeight' => (string) ($source['product']['product_has_weight'] ?? (int) ($product->getWeight() > 0)) === '1',
            'weightMessage' => $message === null ? '' : (string) ($this->config($message)['content'] ?? ''),
        ] + $this->presentation($product);
        if ((string) $control['value'] === '1') {
            $spec['data']['preserved'][$control['name']] = '1';
        } else {
            $spec['data']['preserved'] = $spec['data']['downloadable']['hasWeight'] ? [] : [$control['name'] => '0'];
        }
        $spec['inputCount'] = count($spec['data']['preserved']);
        return $spec;
    }

    /**
     * What the files and previews show besides the rows: whether the product type already says it is downloadable,
     * the store settings a blank title or "Store setting" sharing falls back to, and the currency of link prices.
     */
    private function presentation(Product $product): array
    {
        return [
            'typed' => $product->getTypeId() === Type::TYPE_DOWNLOADABLE,
            'shareable' => $this->scopeConfig->isSetFlag(self::CONFIG_SHAREABLE),
            'shareableUrl' => $this->authorization->isAllowed('Magento_Catalog::config_catalog')
                ? $this->url->getUrl('adminhtml/system_config/edit', ['section' => 'catalog']) : '',
            'linksTitle' => (string) $this->scopeConfig->getValue(self::CONFIG_LINKS_TITLE),
            'samplesTitle' => (string) $this->scopeConfig->getValue(self::CONFIG_SAMPLES_TITLE),
            'currency' => (string) $this->scopeConfig->getValue(self::CONFIG_BASE_CURRENCY),
        ];
    }

    private function config(UiComponentInterface $node): array
    {
        return (array) $node->getData('config');
    }
}
