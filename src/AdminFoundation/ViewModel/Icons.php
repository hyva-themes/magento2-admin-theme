<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\ViewModel;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use UnexpectedValueException;

class Icons implements ArgumentInterface, ResetAfterRequestInterface
{
    private const ASSET_PREFIX = 'Hyva_AdminFoundation::svg/';

    /** @var array<string, DOMElement> */
    private array $icons = [];

    public function __construct(private readonly Repository $assets)
    {
    }

    /** @param array<string, string|int|float|bool|null> $attributes Null removes the asset attribute. */
    public function renderHtml(string $icon, string $classNames = '', array $attributes = []): string
    {
        if (!preg_match('~\A[a-z0-9]+(?:[-/][a-z0-9]+)*\z~', $icon)) {
            throw new InvalidArgumentException('Invalid admin icon name.');
        }

        $asset = $this->assets->createAsset(self::ASSET_PREFIX . $icon . '.svg');
        $original = $this->icons[$asset->getPath()] ??= $this->load($asset);
        $svg = $original->cloneNode(true);
        if ($classNames !== '') {
            $svg->setAttribute('class', trim($svg->getAttribute('class') . ' ' . $classNames));
        }
        foreach ($attributes as $name => $value) {
            if ($value === null) {
                $svg->removeAttribute($name);
            } else {
                $svg->setAttribute($name, is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
            }
        }
        $this->scopeIds($svg);

        return $svg->ownerDocument->saveXML($svg);
    }

    public function _resetState(): void
    {
        $this->icons = [];
    }

    private function load(File $asset): DOMElement
    {
        $document = new DOMDocument();
        if (!$document->loadXML($asset->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null || $document->documentElement?->localName !== 'svg'
        ) {
            throw new UnexpectedValueException('Invalid SVG asset: ' . $asset->getFilePath());
        }

        return $document->documentElement;
    }

    private function scopeIds(DOMElement $svg): void
    {
        $urls = $fragments = [];
        $elements = $svg->getElementsByTagName('*');
        foreach ($elements as $element) {
            $id = $element->getAttribute('id');
            if ($id !== '') {
                $suffix ??= bin2hex(random_bytes(4));
                $uniqueId = $id . '-' . $suffix;
                $element->setAttribute('id', $uniqueId);
                $fragments['#' . $id] = '#' . $uniqueId;
                $urls['url(#' . $id . ')'] = 'url(#' . $uniqueId . ')';
            }
        }

        if (!$urls) {
            return;
        }

        foreach ($elements as $element) {
            foreach ($element->attributes as $attribute) {
                $value = $attribute->value;
                $scoped = $attribute->localName === 'href' ? ($fragments[$value] ?? $value) : strtr($value, $urls);
                if ($scoped !== $value) {
                    $attribute->value = $scoped;
                }
            }
        }
    }
}
