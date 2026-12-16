<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\ObjectManager;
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
     * Product collection kinds, with module kinds and restyles from di.xml.
     *
     * @param array<string,string> $templates kind => template, to add a kind or restyle one
     * @param DeclarationCheck|null $check reports a template that is not a Module_Name::path.phtml file, or a
     *     section asking for a kind nothing registered
     */
    public function __construct(
        private readonly array $templates = [],
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * The section's kind: its own 'kind', or the kind of the collections it holds.
     *
     * @param array $data
     * @return string
     */
    public function kind(array $data): string
    {
        $kind = $data['kind'] ?? null;
        if (is_string($kind) && isset($this->templates()[$kind])) {
            return $kind;
        }
        if ($kind !== null) {
            $this->check()->report(sprintf(
                'A product collection section asks for kind "%s", which no module registered in %s\'s templates.%s',
                is_scalar($kind) ? (string) $kind : get_debug_type($kind),
                self::class,
                $this->check()->suggestion(is_scalar($kind) ? (string) $kind : '', array_keys($this->templates()))
            ));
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
     * Whether the collection is not a plain product link list, the ones that share the 'related' look.
     *
     * Related, up-sell and cross-sell lists, and any other product link list registered as a link mode (Linked
     * Products, a module's own link type), share one look: product rows without settings of their own.
     *
     * @param array $collection
     * @return bool
     */
    private function isNotProductLinkList(array $collection): bool
    {
        return !preg_match('/\Alinks\[[a-z0-9_]+\]\z/', (string) ($collection['name'] ?? ''))
            || ($collection['name'] ?? '') === 'links[associated]'
            || empty($collection['linkRows']) || !empty($collection['fields']) || !empty($collection['postFields']);
    }

    /**
     * The template of a kind, or the generic list template for one nothing registered.
     *
     * @param string $kind
     * @return string
     */
    public function template(string $kind): string
    {
        return $this->templates()[$kind] ?? self::TEMPLATES[self::LIST];
    }

    /**
     * True the first time a page asks for this key, so a kind's script is printed once however many sections use it.
     *
     * @param string $key
     * @return bool
     */
    public function claim(string $key): bool
    {
        if (isset($this->claimed[$key])) {
            return false;
        }

        return $this->claimed[$key] = true;
    }

    /**
     * Templates by kind, module ones over the defaults, reporting any that is not a template file.
     *
     * @return array<string, string>
     */
    private function templates(): array
    {
        foreach ($this->templates as $kind => $template) {
            $file = '/\A[A-Z][A-Za-z0-9]*_[A-Z][A-Za-z0-9]*::[^\s]+\.phtml\z/';
            if (!is_string($template) || !preg_match($file, $template)) {
                $this->check()->report(sprintf(
                    'The template of product collection kind "%s" in %s\'s templates must be a template file such as'
                    . ' Vendor_Module::product/collection/kind.phtml.',
                    $kind,
                    self::class
                ));
            }
        }

        return array_filter($this->templates, 'is_string') + self::TEMPLATES;
    }

    /**
     * The declaration check, created on first use.
     *
     * @return DeclarationCheck
     */
    private function check(): DeclarationCheck
    {
        return $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
    }
}
