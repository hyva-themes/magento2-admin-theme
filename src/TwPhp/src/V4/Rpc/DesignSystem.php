<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\Candidate;
use Hyva\TwPhp\V4\CandidateModifier;
use Hyva\TwPhp\V4\UtilityValue;
use Hyva\TwPhp\V4\Intellisense;
use Hyva\TwPhp\V4\Variant;

/** Method-forwarding adapter for a PHP design system seen from JavaScript (`__unstable__loadDesignSystem`). */
final class DesignSystem
{
    /**
     * @param list<mixed> $args
     * @return mixed
     */
    public static function call(int $id, string $method, array $args)
    {
        $ds = Index::designSystem($id);
        switch ($method) {
            case 'parseCandidate':
                return array_map(static function (Candidate $c): array {
                    return $c->toArray();
                }, $ds->parseCandidate((string) $args[0]));
            case 'parseVariant':
                $v = $ds->parseVariant((string) $args[0]);
                return $v === null ? null : $v->toArray();
            case 'candidatesToAst':
                return array_map(static function (array $nodes): array {
                    return \Hyva\TwPhp\V4\Ast\Node::listToArray($nodes);
                }, $ds->candidatesToAst(array_map('strval', (array) $args[0])));
            case 'candidatesToCss':
            case 'resolveThemeValue':
            case 'getClassList':
            case 'canonicalizeCandidates':
                return $ds->{$method}(...$args);
            case 'getVariants':
                // the `selectors` function cannot travel as JSON: the shim calls `variantSelectors` for it
                return array_map(static function (array $entry): array {
                    unset($entry['selectors']);
                    return $entry;
                }, $ds->getVariants());
            case 'variantSelectors':
                $name = (string) $args[0];
                return Intellisense::variantSelectors($ds, $name, $name !== '@', (array) ($args[1] ?? []));
            case 'printCandidate':
                return $ds->printCandidate(self::candidateFromArray((array) $args[0]));
            case 'printVariant':
                return $ds->printVariant(self::variantFromArray((array) $args[0]));
            case 'getClassOrder':
                // the order is a BigInt in TS: decimal strings here, converted back to BigInt by the shim
                return array_map(static function (array $e): array {
                    return [$e[0], $e[1] === null ? null : (string) $e[1]];
                }, $ds->getClassOrder(array_map('strval', $args[0])));
            case 'setInvalidCandidates':
                $ds->invalidCandidates = array_fill_keys(array_map('strval', (array) $args[0]), true);
                return null;
            case 'themeClearNamespace':
                $ds->theme->clearNamespace((string) $args[0], (int) $args[1]);
                return null;
            default:
                throw new \BadMethodCallException("DesignSystem::$method is not available over RPC");
        }
    }

    private static function valueFromArray(?array $a, bool $forCandidate): ?UtilityValue
    {
        if ($a === null) {
            return null;
        }
        return new UtilityValue((string) $a['kind'], (string) $a['value'], $a['fraction'] ?? null, $a['dataType'] ?? null, $forCandidate);
    }

    private static function modifierFromArray(?array $a): ?CandidateModifier
    {
        return $a === null ? null : new CandidateModifier((string) $a['kind'], (string) $a['value']);
    }

    /** @param array<string,mixed> $a */
    public static function variantFromArray(array $a): Variant
    {
        $v = new Variant((string) $a['kind']);
        switch ($a['kind']) {
            case 'arbitrary':
                $v->selector = (string) $a['selector'];
                $v->relative = !empty($a['relative']);
                break;
            case 'static':
                $v->root = (string) $a['root'];
                break;
            case 'functional':
                $v->root = (string) $a['root'];
                $v->value = self::valueFromArray($a['value'] ?? null, false);
                $v->modifier = self::modifierFromArray($a['modifier'] ?? null);
                break;
            default:
                $v->root = (string) $a['root'];
                $v->modifier = self::modifierFromArray($a['modifier'] ?? null);
                $v->variant = self::variantFromArray((array) $a['variant']);
        }
        return $v;
    }

    /** @param array<string,mixed> $a */
    public static function candidateFromArray(array $a): Candidate
    {
        $c = new Candidate((string) $a['kind']);
        $c->variants = array_map([self::class, 'variantFromArray'], (array) ($a['variants'] ?? []));
        $c->important = !empty($a['important']);
        $c->raw = (string) ($a['raw'] ?? '');
        switch ($a['kind']) {
            case 'arbitrary':
                $c->property = (string) $a['property'];
                $c->value = (string) $a['value'];
                $c->modifier = self::modifierFromArray($a['modifier'] ?? null);
                break;
            case 'static':
                $c->root = (string) $a['root'];
                break;
            default:
                $c->root = (string) $a['root'];
                $c->value = self::valueFromArray($a['value'] ?? null, true);
                $c->modifier = self::modifierFromArray($a['modifier'] ?? null);
        }
        return $c;
    }
}
