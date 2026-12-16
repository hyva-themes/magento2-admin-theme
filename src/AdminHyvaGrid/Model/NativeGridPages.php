<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Model;

use Hyva\Admin\Block\Adminhtml\HyvaGrid;
use Hyva\AdminCompatibility\Model\Routing\ReplacementPageInterface;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use SimpleXMLElement;

/**
 * Renders a page of upstream Hyvä Admin grids natively without a hand-written `hyva_<action>` layout.
 *
 * The route's own action layout must declare the `hyva_admin_grid` handle and hold only `HyvaGrid` blocks in
 * `content`, beside head assets and the shared page directives grid discovery accepts. The native page then gets the
 * same layout a hand-written replacement would declare: those blocks in `hyva.admin.content`, with
 * `hyva_admin_grid` and the head assets, supplied as the layout update of the page handle this class names.
 */
class NativeGridPages implements ReplacementPageInterface
{
    public const LISTING_HANDLE = 'hyva_admin_upstream_listing';
    public const GRID_HANDLE = 'hyva_admin_grid';
    public const GRID_BLOCK = HyvaGrid::class;
    public const PAGE_HANDLE_PREFIX = 'hyva_admin_upstream_grid_page_';
    private const CACHE_KEY = 'HYVA_ADMIN_UPSTREAM_GRID_PAGE_V2_';
    private const BLOCK_ATTRIBUTES = ['name', 'class', 'template', 'as', 'before', 'after', 'ifconfig', 'aclResource'];

    private array $pages = [];

    public function __construct(
        private readonly UpstreamVersion $version,
        private readonly ProcessorFactory $updates,
        private readonly Layout $cache,
        private readonly ScopeResolverInterface $scopes,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LayoutPresentation $presentation
    ) {
    }

    public function handles(string $action, ThemeInterface $theme, SimpleXMLElement $layout): ?array
    {
        if ($this->version->major() !== 2 || !preg_match('/\A[a-z0-9_]+\z/', $action)
            || !$layout->xpath('./update[@handle="' . self::GRID_HANDLE . '"]')
        ) {
            return null;
        }
        if ($layout->xpath('./update[@handle="hyva_admin_replacement_content"]')) {
            $blocks = $layout->xpath('.//referenceContainer[@name="hyva.admin.content"]/block') ?: [];
            $grids = array_filter($blocks, fn ($block) => $this->isGrid($block));
            return count($grids) === 1 ? [self::LISTING_HANDLE] : null;
        }
        $page = $this->page($action, $theme);
        if ($page === null) {
            return null;
        }
        if (isset($page['reason'])) {
            $reason = $page['reason'];
            $this->diagnostics->record((string) $reason['code'], array_diff_key($reason, ['code' => true]));
            return [];
        }
        $handles = [self::PAGE_HANDLE_PREFIX . $action];
        if (($page['single'] ?? false)) {
            $handles[] = self::LISTING_HANDLE;
        }
        return $handles;
    }

    /**
     * The layout update of a page handle from handles(), or null for any other handle.
     */
    public function layout(string $handle, ThemeInterface $theme): ?string
    {
        if (!str_starts_with($handle, self::PAGE_HANDLE_PREFIX) || $this->version->major() !== 2) {
            return null;
        }
        $action = substr($handle, strlen(self::PAGE_HANDLE_PREFIX));
        return preg_match('/\A[a-z0-9_]+\z/', $action) ? ($this->page($action, $theme)['layout'] ?? null) : null;
    }

    private function page(string $action, ThemeInterface $theme): ?array
    {
        $key = self::CACHE_KEY . $theme->getId() . '_' . $this->scopes->getScope()->getId() . '_' . $action;
        if (!array_key_exists($key, $this->pages)) {
            $cached = $this->cache->load($key);
            $page = is_string($cached) ? json_decode($cached, true) : null;
            if (!is_array($page)) {
                $page = $this->read($action, $this->updates->create(['theme' => $theme])->getFileLayoutUpdatesXml());
                $this->cache->save(json_encode($page, JSON_THROW_ON_ERROR), $key);
            }
            $this->pages[$key] = $page ?: null;
        }
        return $this->pages[$key];
    }

    /**
     * Reads every declaration of the action handle. Empty when they do not declare the upstream grid handle and
     * place an upstream grid in `content`: a page that only embeds one elsewhere (in a tab) is not of this kind.
     */
    private function read(string $action, SimpleXMLElement $files): array
    {
        $declarations = $files->xpath('handle[@id="' . $action . '"]') ?: [];
        $hasGrid = false;
        foreach ($files->xpath('handle[@id="' . $action . '"]/body/referenceContainer[@name="content"]/block') ?: [] as $block) {
            $hasGrid = $hasGrid || $this->isGridClass((string) $block['class']);
        }
        if (!$hasGrid || !$files->xpath('handle[@id="' . $action . '"]/update[@handle="' . self::GRID_HANDLE . '"]')) {
            return [];
        }

        $head = '';
        $shared = '';
        $grids = '';
        $names = [];
        foreach ($declarations as $declaration) {
            $pageLayout = (string) $declaration['layout'];
            if ($pageLayout !== '' && $pageLayout !== 'admin-1column') {
                return $this->reject('grid.upstream.layout', $action, $declaration, ['layout' => $pageLayout]);
            }
            foreach ($declaration->children() as $region) {
                $tag = $region->getName();
                if ($tag === 'update' && $region->count() === 0 && count($region->attributes()) === 1
                    && (string) $region['handle'] === self::GRID_HANDLE
                ) {
                    continue;
                }
                if ($tag === 'head' && count($region->attributes()) === 0) {
                    foreach ($region->children() as $asset) {
                        if (!$this->isHeadAsset($asset)) {
                            return $this->reject('grid.upstream.layout', $action, $asset, ['container' => 'head']);
                        }
                        $head .= $asset->asXML();
                    }
                    continue;
                }
                if ($tag !== 'body' || count($region->attributes()) !== 0) {
                    return $this->reject('grid.upstream.layout', $action, $region);
                }
                foreach ($region->children() as $element) {
                    if ($this->presentation->isSharedElement($element)) {
                        $shared .= $element->asXML();
                        continue;
                    }
                    $name = (string) $element['name'];
                    if ($element->getName() !== 'referenceContainer' || $name === ''
                        || count($element->attributes()) !== 1
                    ) {
                        return $this->reject('grid.upstream.layout', $action, $element);
                    }
                    foreach ($element->children() as $block) {
                        if ($name !== 'content' || !$this->isGrid($block)) {
                            return $this->reject('grid.upstream.block', $action, $block, ['container' => $name]);
                        }
                        $blockName = (string) $block['name'];
                        if (!preg_match('/\A[a-zA-Z0-9_.-]+\z/', $blockName) || isset($names[$blockName])) {
                            return $this->reject('grid.layout.element_name', $action, $block, ['container' => $name]);
                        }
                        $names[$blockName] = true;
                        $grids .= $block->asXML();
                    }
                }
            }
        }
        return ['single' => count($names) === 1, 'layout' => '<update handle="' . self::GRID_HANDLE . '"/>'
            . ($head !== '' ? '<head>' . $head . '</head>' : '')
            . '<body>' . $shared . '<referenceContainer name="hyva.admin.content">' . $grids . '</referenceContainer></body>'];
    }

    /**
     * An upstream grid block, its class or a subclass, configured by arguments, actions and child renderer blocks.
     */
    private function isGrid(SimpleXMLElement $block): bool
    {
        if ($block->getName() !== 'block' || !$this->isGridClass((string) $block['class'])
            || array_diff(array_keys(iterator_to_array($block->attributes())), self::BLOCK_ATTRIBUTES)
        ) {
            return false;
        }
        foreach ($block->children() as $child) {
            if (!in_array($child->getName(), ['arguments', 'action', 'block'], true)) {
                return false;
            }
        }
        return true;
    }

    private function isGridClass(string $class): bool
    {
        $class = ltrim($class, '\\');
        return $class === self::GRID_BLOCK || ($class !== '' && class_exists($class) && is_a($class, self::GRID_BLOCK, true));
    }

    /**
     * A head directive grid discovery accepts, except a link that loads a script.
     */
    private function isHeadAsset(SimpleXMLElement $asset): bool
    {
        if (!in_array($asset->getName(), LayoutPresentation::HEAD_DIRECTIVES, true)) {
            return false;
        }
        return $asset->getName() !== 'link' || ($this->presentation->plainFormHeadAsset($asset)
            && !preg_match('/\.js(?:[?#]|$)/i', (string) ($asset['src'] ?: $asset['href'])));
    }

    private function reject(string $code, string $action, SimpleXMLElement $node, array $context = []): array
    {
        return ['reason' => array_filter([
            'code' => $code,
            'handle' => $action,
            'node' => $node->getName(),
            'block' => (string) $node['name'],
            'class' => ltrim((string) $node['class'], '\\'),
            'template' => (string) $node['template'],
            'asset' => (string) ($node['src'] ?: $node['href']),
            'update' => (string) $node['handle'],
            'element' => (string) $node['element'],
        ] + $context, fn (string $value): bool => $value !== '')];
    }
}
