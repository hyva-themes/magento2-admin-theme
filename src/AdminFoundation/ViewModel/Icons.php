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
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\State;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;
use WeakMap;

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

    /** @var array<string, true> Icon paths that resolved to no file in this request. */
    private array $missing = [];

    /** @var WeakMap<object, array<string, string>> Static view context path per design theme, area and locale. */
    private WeakMap $contextPaths;

    private readonly DesignInterface $design;
    private readonly State $appState;
    private readonly LoggerInterface $logger;
    private readonly FileDriver $files;

    public function __construct(
        private readonly Repository $assets,
        ?DesignInterface $design = null,
        ?State $appState = null,
        ?LoggerInterface $logger = null,
        ?FileDriver $files = null
    ) {
        $objectManager = $design && $appState && $logger && $files ? null : ObjectManager::getInstance();
        $this->design = $design ?? $objectManager->get(DesignInterface::class);
        $this->appState = $appState ?? $objectManager->get(State::class);
        $this->logger = $logger ?? $objectManager->get(LoggerInterface::class);
        $this->files = $files ?? $objectManager->get(FileDriver::class);
        $this->contextPaths = new WeakMap();
    }

    /**
     * Render an icon by name: `shell/clock` is AdminFoundation's `svg/shell/clock.svg`; a module-qualified name such
     * as `Vendor_Module::orders/total` is that module's `view/adminhtml/web/svg/orders/total.svg`.
     *
     * An icon name with no file renders nothing and logs a warning (once per request); in developer mode it throws.
     *
     * @param array<string, string|int|float|bool|null> $attributes Null removes the asset attribute.
     * @throws NotFoundException In developer mode, when no file exists for the icon.
     */
    public function renderHtml(string $icon, string $classNames = '', array $attributes = []): string
    {
        $path = $this->contextPath() . '/' . $icon;
        if (isset($this->missing[$path])) {
            return '';
        }
        if (!isset($this->icons[$path])) {
            $loaded = $this->load($this->assets->createAsset($this->assetId($icon)), $icon);
            if ($loaded === null) {
                $this->missing[$path] = true;

                return '';
            }
            $this->icons[$path] = $loaded;
        }
        [$original, $hasInternalIds] = $this->icons[$path];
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
        $this->missing = [];
        $this->contextPaths = new WeakMap();
    }

    /**
     * The current static view context path (area/theme/locale), without re-resolving the design on every icon.
     *
     * Keyed on the design theme object, area and locale so emulation or a theme switch mid-process gets its own path.
     */
    private function contextPath(): string
    {
        $theme = $this->design->getDesignTheme();
        $key = $this->design->getArea() . '|' . $this->design->getLocale();
        $paths = $this->contextPaths[$theme] ?? [];
        if (!isset($paths[$key])) {
            $paths[$key] = $this->assets->getStaticViewFileContext()->getPath();
            $this->contextPaths[$theme] = $paths;
        }

        return $paths[$key];
    }

    /**
     * Resolve the file first: File::getContent() retries a missing file with sleeps before it throws.
     *
     * @return array{DOMElement, bool}|null Null when no file exists for the icon (outside developer mode).
     */
    private function load(File $asset, string $icon): ?array
    {
        try {
            $file = $asset->getSourceFile();
        } catch (NotFoundException) {
            $message = sprintf('Admin icon "%s" not found: no file resolves for "%s".', $icon, $asset->getPath());
            if ($this->appState->getMode() === State::MODE_DEVELOPER) {
                throw new NotFoundException($message);
            }
            $this->logger->warning($message . ' The icon renders nothing.');

            return null;
        }

        try {
            $content = (string) $this->files->fileGetContents($file);
        } catch (FileSystemException) {
            $content = '';
        }
        if (trim($content) === '') {
            // The file exists, so an empty read is the shared-storage case the framework's retrying read is for.
            $content = $asset->getContent();
        }

        $document = new DOMDocument();
        // Drop the indentation between elements, except where text layout or xml:space could depend on it.
        $document->preserveWhiteSpace = (bool) preg_match('~<(?:[\w-]+:)?text[\s/>]|xml:space~', $content);
        if (!$document->loadXML($content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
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
