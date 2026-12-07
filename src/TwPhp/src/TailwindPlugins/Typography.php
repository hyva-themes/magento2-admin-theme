<?php

declare(strict_types=1);

namespace Hyva\TwPhp\TailwindPlugins;

use InvalidArgumentException;
use Hyva\TwPhp\V3\Css\SelNode;
use Hyva\TwPhp\V3\Css\Selector;
use Hyva\TwPhp\V3\Css\SelSelector;
use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;

/**
 * Port of `@tailwindcss/typography`: the `prose` classes (`prose-lg`, `prose-slate`, `prose-invert`, …) and the
 * element modifiers (`prose-a:`, `prose-headings:`, …).
 *
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\Typography(['className' => 'prose', 'target' => 'modern'])],
 *   'theme' => ['extend' => ['typography' => ['DEFAULT' => ['css' => ['a' => ['color' => 'red']]]]]],
 */
final class Typography implements PluginInterface
{
    private const ELEMENTS = [
        ['headings', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th'],
        ['h1'], ['h2'], ['h3'], ['h4'], ['h5'], ['h6'], ['p'], ['a'], ['blockquote'], ['figure'], ['figcaption'], ['strong'],
        ['em'], ['kbd'], ['code'], ['pre'], ['ol'], ['ul'], ['li'], ['dl'], ['dt'], ['dd'], ['table'], ['thead'], ['tr'],
        ['th'], ['td'], ['img'], ['picture'], ['video'], ['hr'], ['lead', '[class~="lead"]'],
    ];

    private string $className;
    private string $target;

    /** @param array{className?:string,target?:string} $options `target` is `modern` (default) or `legacy` */
    public function __construct(array $options = [])
    {
        $this->className = (string)($options['className'] ?? 'prose');
        $this->target = (string)($options['target'] ?? 'modern');
    }

    public function config(): array
    {
        $styles = json_decode((string)file_get_contents(__DIR__ . '/../../resources/plugins/typography-styles.json'), true);
        return ['theme' => ['typography' => $styles]];
    }

    public function register(PluginApi $api): void
    {
        $modifiers = (array)$api->theme('typography');
        $className = $this->className;
        $prefix = static fn(string $sel): string => $api->prefix($sel);
        $opts = ['className' => $className, 'prefix' => $prefix];

        foreach (self::ELEMENTS as $entry) {
            $name = array_shift($entry);
            $selectors = $entry === [] ? [$name] : $entry;
            $selector = $this->target === 'legacy'
                ? implode(', ', array_map(static fn($s) => "& $s", $selectors))
                : implode(', ', $selectors);
            $api->addVariant(
                "$className-$name",
                $this->target === 'legacy' ? $selector : '& :is(' . self::inWhere($selector, $opts + ['modifier' => 'DEFAULT']) . ')',
            );
        }

        $components = [];
        foreach ($modifiers as $modifier => $config) {
            $modifier = (string)$modifier;
            $key = $modifier === 'DEFAULT' ? ".$className" : ".$className-$modifier";
            $components[] = [$key => $this->configToCss((array)$config, $opts + ['modifier' => $modifier])];
        }
        $api->addComponents($components);
    }

    /**
     * @param array{className:string,prefix:callable,modifier:string} $o
     */
    private static function inWhere(string $selector, array $o): string
    {
        $className = $o['className'];
        $prefixedNot = substr(($o['prefix'])(".not-$className"), 1);
        $selectorPrefix = strncmp($selector, '>', 1) === 0
            ? ($o['modifier'] === 'DEFAULT' ? ".$className" : ".$className-{$o['modifier']}") . ' '
            : '';
        [$trailing, $rebuilt] = self::commonTrailingPseudos($selector);
        $not = ":not(:where([class~=\"$prefixedNot\"],[class~=\"$prefixedNot\"] *))";
        if ($trailing !== null) {
            return ":where($selectorPrefix$rebuilt)$not$trailing";
        }
        return ":where($selectorPrefix$selector)$not";
    }

    /**
     * @param array<string,mixed> $config
     * @param array{className:string,prefix:callable,modifier:string} $o
     * @return array<string,mixed>
     */
    private function configToCss(array $config, array $o): array
    {
        $css = $config['css'] ?? [];
        $sources = ($css === [] || !array_is_list($css)) ? [$css] : $css;
        $merged = [];
        foreach ($sources as $source) {
            $merged = self::merge($merged, (array)$source);
        }
        $legacy = $this->target === 'legacy';
        $out = [];
        foreach ($merged as $k => $v) {
            $k = (string)$k;
            if ($legacy || !is_array($v) || array_is_list($v)) {
                $out[$k] = $v;
                continue;
            }
            // an object value is a nested selector
            $out[self::inWhere($k, $o)] = $v;
        }
        return $out;
    }

    /**
     * Port of the plugin's merge(): objects merge deeply, arrays merge index by index.
     *
     * @param array<mixed> $target
     * @param array<mixed> $source
     * @return array<mixed>
     */
    private static function merge(array $target, array $source): array
    {
        foreach ($source as $key => $value) {
            if (is_array($value) && $value !== [] && array_is_list($value)) {
                $existing = isset($target[$key]) && is_array($target[$key]) ? $target[$key] : [];
                foreach ($value as $i => $item) {
                    if (self::isPlain($item) && isset($existing[$i]) && self::isPlain($existing[$i])) {
                        $existing[$i] = self::merge($existing[$i], $item);
                    } else {
                        $existing[$i] = $item;
                    }
                }
                $target[$key] = $existing;
            } elseif (self::isPlain($value)) {
                $target[$key] = self::merge(isset($target[$key]) && is_array($target[$key]) ? $target[$key] : [], $value);
            } else {
                $target[$key] = $value;
            }
        }
        return $target;
    }

    /** @param mixed $v */
    private static function isPlain($v): bool
    {
        return is_array($v) && ($v === [] || !array_is_list($v));
    }

    /**
     * Pseudo-elements all selectors of the list end with are moved to the end: `a::before, b::before` => `::before`.
     *
     * @return array{0:?string,1:string} [trailing pseudo, the selector without it]
     */
    private static function commonTrailingPseudos(string $selector): array
    {
        try {
            $list = Selector::parse($selector);
        } catch (InvalidArgumentException $e) {
            return [null, $selector];
        }
        /** @var array<int,array<int,array{0:SelNode,1:SelSelector}>> $matrix column-major, sparse */
        $matrix = [];
        foreach ($list as $i => $sel) {
            $j = 0;
            foreach (array_reverse($sel->nodes) as $child) {
                if ($child->type !== 'pseudo' || strncmp($child->value, '::', 2) !== 0) {
                    break;
                }
                $matrix[$j][$i] = [$child, $sel];
                $j++;
            }
        }
        $trailing = [];
        foreach ($matrix as $pseudos) {
            $values = [];
            foreach ($pseudos as [$p]) {
                $values[$p->value] = true;
            }
            if (count($values) > 1) {
                break;
            }
            foreach ($pseudos as [$p, $owner]) {
                $pos = array_search($p, $owner->nodes, true);
                if ($pos !== false) {
                    array_splice($owner->nodes, (int)$pos, 1);
                }
            }
            $first = reset($pseudos);
            array_unshift($trailing, $first[0]);
        }
        if ($trailing !== []) {
            return [implode('', array_map(static fn(SelNode $n) => $n->toString(), $trailing)), Selector::stringify($list)];
        }
        return [null, $selector];
    }
}
