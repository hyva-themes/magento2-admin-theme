<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Which presentation a translated product collection gets (Hyva_AdminCompatibility::product/collection.phtml).
 *
 * Every collection section renders through one pipeline; its kind picks the partial that restyles it
 * (product/collection/<kind>.phtml) and, through that partial, the script that draws it. A section's data may name
 * its kind ('kind'); otherwise it is read from the collections it holds. Unknown collections are a 'list', the
 * generic rendering. See docs/form-extensions.md "Add or restyle a product collection kind".
 */
class ProductCollectionKinds implements ArgumentInterface
{
    public const LIST = 'list';

    private const TEMPLATES = [
        self::LIST => 'Hyva_AdminCompatibility::product/collection/list.phtml',
        'options' => 'Hyva_AdminCompatibility::product/collection/options.phtml',
        'grouped' => 'Hyva_AdminCompatibility::product/collection/grouped.phtml',
        'related' => 'Hyva_AdminCompatibility::product/collection/related.phtml',
        'bundle' => 'Hyva_AdminCompatibility::product/collection/bundle.phtml',
        'downloadable' => 'Hyva_AdminCompatibility::product/collection/downloadable.phtml',
    ];

    /** @var array<string, true> */
    private array $claimed = [];

    /**
     * @param array<string, string> $templates kind => template, to add a kind or restyle one
     */
    public function __construct(
        private readonly array $templates = []
    ) {
    }

    /** The section's kind: its own 'kind', or the kind of the collections it holds. */
    public function kind(array $data): string
    {
        $kind = $data['kind'] ?? null;
        if (is_string($kind) && isset($this->templates()[$kind])) {
            return $kind;
        }
        if (isset($data['downloadable'])) {
            return 'downloadable';
        }
        $collections = array_values(array_filter((array) ($data['collections'] ?? []), 'is_array'));
        $names = array_map(static fn (array $collection): string => (string) ($collection['name'] ?? ''), $collections);
        return match (true) {
            $names === ['bundle_options[bundle_options]'] => 'bundle',
            $names === ['links[associated]'] => 'grouped',
            $names === ['product[options]'] => 'options',
            $collections !== [] && !array_filter($collections, [$this, 'isNotProductLinkList']) => 'related',
            default => self::LIST,
        };
    }

    /**
     * Related, up-sell and cross-sell lists, and any other product link list registered as a link mode (Linked
     * Products, a module's own link type), share one look: product rows without settings of their own.
     */
    private function isNotProductLinkList(array $collection): bool
    {
        return !preg_match('/\Alinks\[[a-z0-9_]+\]\z/', (string) ($collection['name'] ?? ''))
            || ($collection['name'] ?? '') === 'links[associated]'
            || empty($collection['linkRows']) || !empty($collection['fields']) || !empty($collection['postFields']);
    }

    public function template(string $kind): string
    {
        return $this->templates()[$kind] ?? self::TEMPLATES[self::LIST];
    }

    /** True the first time a page asks for this key, so a kind's script is printed once however many sections use it. */
    public function claim(string $key): bool
    {
        if (isset($this->claimed[$key])) {
            return false;
        }

        return $this->claimed[$key] = true;
    }

    /** @return array<string, string> */
    private function templates(): array
    {
        return array_filter($this->templates, 'is_string') + self::TEMPLATES;
    }
}
