<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\ViewModel;

use BadMethodCallException;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use UnexpectedValueException;

/**
 * @method string arrowLeftHtml(string $classNames = '', array $attributes = [])
 * @method string chartBarsHtml(string $classNames = '', array $attributes = [])
 * @method string chevronDownHtml(string $classNames = '', array $attributes = [])
 * @method string chevronUpHtml(string $classNames = '', array $attributes = [])
 * @method string ellipsisHtml(string $classNames = '', array $attributes = [])
 * @method string fileTextHtml(string $classNames = '', array $attributes = [])
 * @method string gridHtml(string $classNames = '', array $attributes = [])
 * @method string layoutDashboardHtml(string $classNames = '', array $attributes = [])
 * @method string megaphoneHtml(string $classNames = '', array $attributes = [])
 * @method string packageHtml(string $classNames = '', array $attributes = [])
 * @method string pinHtml(string $classNames = '', array $attributes = [])
 * @method string plusHtml(string $classNames = '', array $attributes = [])
 * @method string railChevronHtml(string $classNames = '', array $attributes = [])
 * @method string receiptHtml(string $classNames = '', array $attributes = [])
 * @method string settingsHtml(string $classNames = '', array $attributes = [])
 * @method string storeHtml(string $classNames = '', array $attributes = [])
 * @method string usersHtml(string $classNames = '', array $attributes = [])
 * @method string xHtml(string $classNames = '', array $attributes = [])
 */
class Icons implements ArgumentInterface, ResetAfterRequestInterface
{
    private const ASSET_PREFIX = 'Hyva_AdminFoundation::svg/';
    // An optional module (Vendor_Module::) and a path of lower-case words; only files under that module's svg/ folder.
    private const NAME_PATTERN = '~\A(?:([A-Z][A-Za-z0-9]*_[A-Z][A-Za-z0-9]*)::)?([a-z0-9]+(?:[-/][a-z0-9]+)*)\z~';

    /** @var array<string, array{DOMElement, bool}> */
    private array $icons = [];

    /** @var array<string, array<string, string>> */
    private array $rendered = [];

    public function __construct(private readonly Repository $assets)
    {
    }

    /**
     * Render an icon by name: `shell/clock` is AdminFoundation's `svg/shell/clock.svg`; a module-qualified name such
     * as `Vendor_Module::orders/total` is that module's `view/adminhtml/web/svg/orders/total.svg`.
     *
     * @param array<string, string|int|float|bool|null> $attributes Null removes the asset attribute.
     */
    public function renderHtml(string $icon, string $classNames = '', array $attributes = []): string
    {
        $path = $this->assets->getStaticViewFileContext()->getPath() . '/' . $icon;
        [$original, $hasInternalIds] = $this->icons[$path] ??= $this->load(
            $this->assets->createAsset($this->assetId($icon))
        );
        $signature = $hasInternalIds ? false : json_encode([$classNames, $attributes]);
        if ($signature !== false && isset($this->rendered[$path][$signature])) {
            return $this->rendered[$path][$signature];
        }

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
        if ($hasInternalIds) {
            $this->scopeIds($svg);
        }

        $html = $svg->ownerDocument->saveXML($svg);
        if ($signature !== false) {
            $this->rendered[$path][$signature] = $html;
        }

        return $html;
    }

    public function __call(string $method, array $arguments): string
    {
        if (!preg_match('/\A([a-z][a-zA-Z0-9]*)Html\z/', $method, $matches)) {
            throw new BadMethodCallException('Invalid admin icon method: ' . $method);
        }

        $icon = strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $matches[1]));

        return $this->renderHtml($icon, ...$arguments);
    }

    /**
     * Whether an icon name is well formed (not whether its file exists).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared icon-name validation.
    public static function isValidName(string $icon): bool
    {
        return (bool) preg_match(self::NAME_PATTERN, $icon);
    }

    private function assetId(string $icon): string
    {
        if (!preg_match(self::NAME_PATTERN, $icon, $matches)) {
            throw new InvalidArgumentException('Invalid admin icon name.');
        }

        return ($matches[1] !== '' ? $matches[1] . '::svg/' : self::ASSET_PREFIX) . $matches[2] . '.svg';
    }

    public function _resetState(): void
    {
        $this->icons = [];
        $this->rendered = [];
    }

    /** @return array{DOMElement, bool} */
    private function load(File $asset): array
    {
        $document = new DOMDocument();
        if (!$document->loadXML($asset->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null || $document->documentElement?->localName !== 'svg'
        ) {
            throw new UnexpectedValueException('Invalid SVG asset: ' . $asset->getFilePath());
        }

        $svg = $document->documentElement;

        return [$svg, (new DOMXPath($document))->evaluate('boolean(.//*[@id])', $svg)];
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

        foreach ([$svg, ...$elements] as $element) {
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
