<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Block\System\Config\Form\Field\Image as ImageElement;
use Magento\Config\Model\Config\Backend\File as FileBackend;
use Magento\Config\Model\Config\BackendFactory;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Image implements FieldRendererInterface
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly BackendFactory $backends
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $base = $element->getFieldConfig()['base_url'] ?? [];
        $value = $field['value'];
        if (!$element instanceof ImageElement || $field['validation']
            || ($value !== null && !is_scalar($value)) || !isset($base['value'])
        ) {
            return null;
        }

        $field['controlBlock'] = 'image';
        $field['imageUrl'] = (string) $value === '' ? ''
            : $this->url->getBaseUrl(['_type' => ($base['type'] ?? '') ?: UrlInterface::URL_TYPE_LINK])
                . $base['value'] . '/' . $value;
        $field['accept'] = implode(',', array_map(
            static fn (string $extension): string => '.' . $extension,
            $this->extensions((string) ($field['backendModel'] ?? ''))
        ));

        return $field;
    }

    /**
     * The extensions the field's backend model saves, so the chooser, the drop zone and the Media Gallery offer only
     * those. Magento keeps the list in a protected method of the file backend; none means any file.
     *
     * @return string[]
     */
    private function extensions(string $backendModel): array
    {
        if ($backendModel === '' || !is_a($backendModel, FileBackend::class, true)) {
            return [];
        }
        $backend = $this->backends->create($backendModel);
        $extensions = (fn (): mixed => $this->_getAllowedExtensions())->call($backend);

        return is_array($extensions) ? array_values(array_filter(
            array_map(static fn ($extension): string => strtolower((string) $extension), $extensions),
            static fn (string $extension): bool => $extension !== '' && ctype_alnum($extension)
        )) : [];
    }
}
