<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\Util\V8Sort;
use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Comment;
use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Utils\Dimensions;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\LocaleCompare;
use Hyva\TwPhp\V4\Utils\Segment;
use Hyva\TwPhp\V4\Utils\ToKeyPath;

/**
 * Port of canonicalize-candidates.ts. One instance per design system (it holds what the TS code keeps in
 * `designSystem.storage[...]`, see {@see CanonicalizeCandidates::forDesignSystem()}).
 *
 * Differences from the TS code (all invisible to the tests):
 *  - the signature of an invalid utility/variant is a unique `\stdClass` instead of a `Symbol()` (compared with `===`);
 *  - the pre computed variants are built lazily instead of eagerly;
 *  - `temporarilyDisableThemeInline` strips the INLINE option from every theme entry (via reflection) instead of
 *    monkey-patching `theme.values.get`;
 *  - `collapse` treats a candidate without any property as an empty set (the TS code throws a TypeError there).
 */
final class CanonicalizeCandidates
{
    // Convert flags
    private const CONVERT_ALL = 0;
    private const CONVERT_MIGRATE_MODIFIER = 1;
    private const CONVERT_MIGRATE_THEME_ONLY = 2;

    // Features
    private const FEATURE_COLLAPSE_UTILITIES = 1;

    // SignatureFeatures
    public const SIGNATURE_NONE = 0;
    public const SIGNATURE_EXPAND_PROPERTIES = 1;
    public const SIGNATURE_LOGICAL_TO_PHYSICAL = 2;

    /** Largest group of linked candidates `collapse` tries all combinations of (deviation from the TypeScript, see collapseGroup). */
    public const MAX_COLLAPSE_GROUP = 12;

    private const DIRECTIONS = ['t', 'tr', 'r', 'br', 'b', 'bl', 'l', 'tl'];

    private const DEPRECATION_MAP = [
        'order-none' => 'order-0',
        'break-words' => 'wrap-break-word',
        'overflow-ellipsis' => 'text-ellipsis',
    ];

    /** @var list<array{0:string,1:string}> regex => replacement (the `start-*` and `end-*` insets became `inset-s-*` and `inset-e-*`) */
    private const DEPRECATION_TRANSFORMATION_MAP = [
        ['/^(-)?start-(.*?)$/', '$1inset-s-$2'],
        ['/^(-)?end-(.*?)$/', '$1inset-e-$2'],
    ];

    private const VARIANT_CANONICALIZATIONS = [
        'themeToVarVariant',
        'arbitraryValueToBareValueVariant',
        'modernizeArbitraryValuesVariant',
        'arbitraryVariants',
    ];

    private const UTILITY_CANONICALIZATIONS = [
        'bgGradientToLinear',
        'themeToVarUtility',
        'calcToSpacingFunction',
        'optimizeArbitraryValueExpressions',
        'arbitraryUtilities',
        'bareValueUtilities',
        'deprecatedUtilities',
        'dropUnnecessaryDataTypes',
        'arbitraryValueToBareValueUtility',
        'optimizeModifier',
    ];

    /** @var DesignSystem */
    private $ds;
    /** @var array<string,CanonicalizeSignatureOptions> */
    private $signatureOptionsCache = [];
    /** @var array<string,CanonicalizeInternalOptions> */
    private $internalOptionsCache = [];
    /** @var array<string,string|object> variant => signature */
    private $variantSignatures = [];
    /** @var array<string,list<string>>|null signature => static variant roots */
    private $preComputedVariants = null;
    /** @var array<string,float|null>|null `--spacing` multiplier cache (null = no usable `--spacing`) */
    private $spacing;
    /** @var bool */
    private $spacingAvailable = false;
    /** @var \ReflectionProperty|null */
    private static $themeValues;

    /** @var float|null `rem` of the options the spacing cache was created with (the first call wins, like `??=` in TS) */
    private $spacingRem = null;

    /** @param array{rem?:int|float|null,collapse?:bool,logicalToPhysical?:bool} $options */
    private function __construct(DesignSystem $ds, array $options = [])
    {
        $this->ds = $ds;

        // createSpacingCache
        $spacingMultiplier = $ds->resolveThemeValue('--spacing');
        if ($spacingMultiplier !== null) {
            $this->spacingRem = isset($options['rem']) ? (float) $options['rem'] : null;
            $spacingMultiplier = ConstantFoldDeclaration::constantFoldDeclaration($spacingMultiplier, $this->spacingRem);
            $parsed = Dimensions::get($spacingMultiplier);
            if ($parsed !== null) {
                $this->spacingAvailable = true;
                $this->spacing = [];
                $this->spacingBase = $parsed;
            }
        }
    }

    /** @var array{0:float,1:?string}|null */
    private $spacingBase = null;

    /**
     * `prepareDesignSystemStorage`
     *
     * @param array{rem?:int|float|null,collapse?:bool,logicalToPhysical?:bool} $options
     */
    public static function forDesignSystem(DesignSystem $ds, array $options = []): self
    {
        if (!isset($ds->storage['canonicalizeCandidates'])) {
            $ds->storage['canonicalizeCandidates'] = new self($ds, $options);
        }
        return $ds->storage['canonicalizeCandidates'];
    }

    /**
     * @param array{rem?:int|float|null,collapse?:bool,logicalToPhysical?:bool} $options
     */
    private function signatureOptionsFor(array $options): CanonicalizeSignatureOptions
    {
        $features = self::SIGNATURE_NONE;
        if (!empty($options['collapse'])) {
            $features |= self::SIGNATURE_EXPAND_PROPERTIES;
        }
        if (!empty($options['logicalToPhysical'])) {
            $features |= self::SIGNATURE_LOGICAL_TO_PHYSICAL;
        }
        $rem = isset($options['rem']) ? (float) $options['rem'] : null;
        $key = ($rem === null ? 'null' : JsNumber::toString($rem)) . '|' . $features;
        if (!isset($this->signatureOptionsCache[$key])) {
            $this->signatureOptionsCache[$key] = new CanonicalizeSignatureOptions($rem, $features);
        }
        return $this->signatureOptionsCache[$key];
    }

    private function internalOptionsFor(CanonicalizeSignatureOptions $signatureOptions, array $options): CanonicalizeInternalOptions
    {
        $features = 0;
        if (!empty($options['collapse'])) {
            $features |= self::FEATURE_COLLAPSE_UTILITIES;
        }
        $key = spl_object_id($signatureOptions) . '|' . $features;
        if (!isset($this->internalOptionsCache[$key])) {
            $this->internalOptionsCache[$key] = new CanonicalizeInternalOptions($features, $signatureOptions);
        }
        return $this->internalOptionsCache[$key];
    }

    /**
     * @param list<string> $candidates
     * @param array{rem?:int|float|null,collapse?:bool,logicalToPhysical?:bool} $options
     * @return list<string>
     */
    public static function canonicalizeCandidates(DesignSystem $baseDesignSystem, array $candidates, array $options = []): array
    {
        return self::forDesignSystem($baseDesignSystem, $options)->run($candidates, $options);
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    private function run(array $candidates, array $options): array
    {
        $signatureOptions = $this->signatureOptionsFor($options);
        $canonicalizeOptions = $this->internalOptionsFor($signatureOptions, $options);

        $result = [];
        foreach ($candidates as $candidate) {
            $result[$this->canonicalizeCandidate($canonicalizeOptions, (string) $candidate)] = true;
        }
        $result = array_map('strval', array_keys($result));

        return count($result) <= 1 || !($canonicalizeOptions->features & self::FEATURE_COLLAPSE_UTILITIES)
            ? $result
            : $this->collapseCandidates($canonicalizeOptions, $result);
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    private function collapseCandidates(CanonicalizeInternalOptions $options, array $candidates): array
    {
        if (count($candidates) <= 1) {
            return $candidates;
        }

        // To keep things simple, we group candidates such that we only collapse
        // candidates with the same variants and important modifier together.
        /** @var array<string,array<string,array<string,true>>> $groups */
        $groups = [];

        $prefixName = $this->ds->theme->prefix;
        $prefix = $prefixName !== null && $prefixName !== '' ? "{$prefixName}:" : '';

        foreach ($candidates as $candidate) {
            $variants = Segment::segment($candidate, ':');
            $utility = array_pop($variants);

            $important = substr($utility, -1) === '!';
            if ($important) {
                $utility = (string) substr($utility, 0, -1);
            }

            $before = count($variants) > 0 ? implode(':', $variants) . ':' : '';
            $after = $important ? '!' : '';

            // Group by variants and important flag
            $groups[$before][$after]["{$prefix}{$utility}"] = true;
        }

        $result = [];
        foreach ($groups as $before => $group) {
            $before = (string) $before;
            foreach ($group as $after => $set) {
                $after = (string) $after;
                foreach ($this->collapseGroup($options, array_map('strval', array_keys($set))) as $candidate) {
                    // Drop the prefix if we had one, because the prefix is already there as
                    // part of the variants.
                    if ($prefix !== '' && strncmp($candidate, $prefix, strlen($prefix)) === 0) {
                        $candidate = (string) substr($candidate, strlen($prefix));
                    }

                    $result["{$before}{$candidate}{$after}"] = true;
                }
            }
        }

        return array_map('strval', array_keys($result));
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    private function collapseGroup(CanonicalizeInternalOptions $options, array $candidates): array
    {
        $signatureOptions = $options->signatureOptions;

        // For each candidate, compute the used properties and values. E.g.: `mt-1` → `margin-top` → `0.25rem`
        $candidatePropertiesValues = [];
        foreach ($candidates as $candidate) {
            $candidatePropertiesValues[] = $this->utilityProperties($signatureOptions, $candidate);
        }

        // Hard-coded optimization: if any candidate sets `line-height` and another candidate sets `font-size`, we
        // pre-compute the `text-*` utilities with this line-height to try and collapse to those combined values.
        $hasLineHeight = false;
        foreach ($candidatePropertiesValues as $x) {
            if (isset($x['line-height'])) {
                $hasLineHeight = true;
                break;
            }
        }
        if ($hasLineHeight) {
            $fontSizeNames = $this->ds->theme->keysInNamespaces(['--text']);
            if (count($fontSizeNames) > 0) {
                /** @var array<string,float|string> $interestingLineHeights set of `string|number` (keys tell them apart) */
                $interestingLineHeights = [];
                $seenLineHeights = [];
                foreach ($candidatePropertiesValues as $pairs) {
                    if (!isset($pairs['line-height'])) {
                        continue;
                    }

                    foreach (array_keys($pairs['line-height']) as $lineHeight) {
                        $lineHeight = (string) $lineHeight;
                        if (isset($seenLineHeights[$lineHeight])) {
                            continue;
                        }
                        $seenLineHeights[$lineHeight] = true;

                        $bareValue = $this->spacingMultiplier($lineHeight);
                        if ($bareValue !== null) {
                            if (InferDataType::isValidSpacingMultiplier($bareValue)) {
                                $interestingLineHeights['n:' . JsNumber::toString($bareValue)] = $bareValue;

                                foreach ($fontSizeNames as $name) {
                                    $this->utilityProperties($signatureOptions, 'text-' . $name . '/' . JsNumber::toString($bareValue));
                                }
                            } else {
                                $interestingLineHeights['s:' . $lineHeight] = $lineHeight;

                                foreach ($fontSizeNames as $name) {
                                    $this->utilityProperties($signatureOptions, 'text-' . $name . '/[' . $lineHeight . ']');
                                }
                            }
                        }
                    }
                }

                $seenFontSizes = [];
                foreach ($candidatePropertiesValues as $pairs) {
                    if (!isset($pairs['font-size'])) {
                        continue;
                    }

                    foreach (array_keys($pairs['font-size']) as $fontSize) {
                        $fontSize = (string) $fontSize;
                        if (isset($seenFontSizes[$fontSize])) {
                            continue;
                        }
                        $seenFontSizes[$fontSize] = true;

                        foreach ($interestingLineHeights as $lineHeight) {
                            $lh = is_float($lineHeight) ? JsNumber::toString($lineHeight) : $lineHeight;
                            if (InferDataType::isValidSpacingMultiplier($lineHeight)) {
                                $this->utilityProperties($signatureOptions, 'text-[' . $fontSize . ']/' . $lh);
                            } else {
                                $this->utilityProperties($signatureOptions, 'text-[' . $fontSize . ']/[' . $lh . ']');
                            }
                        }
                    }
                }
            }
        }

        // Utilities of other roots that set the same property to the same value, per candidate (computed on demand):
        // candidate => property => value => replacement => true
        /** @var array<int,array<string,array<string,array<string,true>>>> $dynamicUtilities */
        $dynamicUtilities = [];
        $dynamicFor = function (int $idx) use (&$dynamicUtilities, $candidates, $signatureOptions): array {
            if (isset($dynamicUtilities[$idx])) {
                return $dynamicUtilities[$idx];
            }
            $result = [];

            $relevantProperties = $this->utilityProperties($signatureOptions, $candidates[$idx]);
            if ($relevantProperties === []) {
                return $dynamicUtilities[$idx] = $result;
            }

            foreach ($this->parseCandidate($candidates[$idx]) as $parsedCandidate) {
                if ($parsedCandidate->kind !== 'functional' || $parsedCandidate->value === null) {
                    continue;
                }

                foreach ($this->ds->utilities->keys('functional') as $root) {
                    if ($root === $parsedCandidate->root) {
                        continue; // Skip self
                    }

                    $copy = clone $parsedCandidate;
                    $copy->root = $root;
                    $replacement = $this->printUnprefixedCandidate($copy);

                    foreach ($this->utilityProperties($signatureOptions, $replacement) as $property => $values) {
                        if (!isset($relevantProperties[$property])) {
                            continue; // Skip properties that are not relevant for the current candidate
                        }

                        foreach (array_keys($values) as $value) {
                            $result[(string) $property][(string) $value][$replacement] = true;
                        }
                    }
                }

                return $dynamicUtilities[$idx] = $result;
            }

            return $dynamicUtilities[$idx] = $result;
        };

        // For each property, lookup other utilities that also set this property (and, with dynamic utilities, this exact
        // value). If multiple properties are used, use the intersection of each property.
        //
        // E.g.: `margin-top` → `mt-1`, `my-1`, `m-1`
        /** @var list<array<string,true>> $otherUtilities */
        $otherUtilities = [];
        foreach ($candidatePropertiesValues as $idx => $propertyValues) {
            $result = null;
            foreach (array_keys($propertyValues) as $property) {
                $property = (string) $property;
                $others = [];
                foreach ($signatureOptions->staticUtilities[$property] ?? [] as $group) {
                    foreach ($group as $name => $_) {
                        $others[$name] = true;
                    }
                }

                foreach (array_keys($propertyValues[$property]) as $value) {
                    foreach ($dynamicFor($idx)[$property][(string) $value] ?? [] as $name => $_) {
                        $others[$name] = true;
                    }
                }

                $result = $result === null ? $others : self::intersection($result, $others);

                // The moment no other utilities match, we can stop searching because all intersections with an empty
                // set will remain empty.
                if (count($result) === 0) {
                    break;
                }
            }
            $otherUtilities[] = $result ?? [];
        }

        // Link each candidate that could be linked via another utility
        // (intersection). This way we can reduce the amount of required combinations.
        //
        // E.g.: `mt-1` and `mb-1` can be linked via `my-1`.
        //
        // Candidates that cannot be linked won't be able to be collapsed.
        // E.g.: `mt-1` and `text-red-500` cannot be collapsed because there is no 3rd
        // utility with overlapping property/value combinations.
        /** @var array<int,array<int,true>> $linked */
        $linked = [];
        $count = count($otherUtilities);
        for ($i = 0; $i < $count; $i++) {
            $current = $otherUtilities[$i];
            for ($j = $i + 1; $j < $count; $j++) {
                $other = $otherUtilities[$j];

                foreach ($current as $property => $_) {
                    if (isset($other[$property])) {
                        if (!isset($linked[$i])) {
                            $linked[$i] = [$i => true];
                        }
                        if (!isset($linked[$j])) {
                            $linked[$j] = [$j => true];
                        }
                        $linked[$i][$j] = true;
                        $linked[$j][$i] = true;

                        // The moment we find a link, we can stop comparing and move on to the
                        // next candidate. This will safe us some time
                        break;
                    }
                }
            }
        }

        // Not a single candidate can be linked to another one, nothing left to do
        if (count($linked) === 0) {
            return $candidates;
        }

        // Each candidate index will now have a set of other candidate indexes as
        // its value. Let's make the lists unique combinations so that we can
        // iterate over them.
        /** @var array<string,list<int>> $uniqueCombinations */
        $uniqueCombinations = [];
        foreach ($linked as $group) {
            $sorted = array_keys($group);
            sort($sorted);
            $key = implode(',', $sorted);
            if (!isset($uniqueCombinations[$key])) {
                $uniqueCombinations[$key] = array_map('intval', $sorted);
            }
        }

        // Let's try to actually collapse them now.
        $result = [];
        foreach ($candidates as $c) {
            $result[$c] = true;
        }
        $drop = [];

        foreach ($uniqueCombinations as $idxs) {
            // SECURITY (CWE-400): every combination of the linked candidates is tried (2^n signatures). Since 4.3 any two
            // utilities that set the same property are linked, so a long list of related utilities does not finish in the
            // real engine either. Past MAX_COLLAPSE_GROUP linked candidates the group is left as it is.
            if (count($idxs) > self::MAX_COLLAPSE_GROUP) {
                continue;
            }

            foreach (self::combinations($idxs) as $combo) {
                foreach ($combo as $idx) {
                    if (isset($drop[$candidates[$idx]])) {
                        continue 2; // Skip already dropped items
                    }
                }

                $potentialReplacements = null;
                foreach ($combo as $idx) {
                    $potentialReplacements = $potentialReplacements === null
                        ? $otherUtilities[$idx]
                        : self::intersection($potentialReplacements, $otherUtilities[$idx]);
                }

                $names = [];
                foreach ($combo as $idx) {
                    $names[] = $candidates[$idx];
                }
                // Sort to increase cache hits
                $names = V8Sort::sort($names, static function (string $a, string $z): int {
                    return LocaleCompare::compare($a, $z);
                });
                $collapsedSignature = $this->utilitySignature($signatureOptions, implode(' ', $names));

                foreach (array_keys($potentialReplacements ?? []) as $replacement) {
                    $replacement = (string) $replacement;
                    $signature = $this->utilitySignature($signatureOptions, $replacement);
                    if ($signature !== $collapsedSignature) {
                        continue; // Not a safe replacement
                    }

                    // Use the replacement
                    $result[$replacement] = true;

                    // We can replace all items in the combo with the replacement. If the replacement is already part
                    // of the combo, keep that one around.
                    foreach ($combo as $item) {
                        if ($candidates[$item] !== $replacement) {
                            $drop[$candidates[$item]] = true;
                        }
                    }

                    break;
                }
            }
        }

        foreach ($drop as $item => $_) {
            unset($result[$item]);
        }

        return array_map('strval', array_keys($result));
    }

    /** createCanonicalizeCandidateCache */
    private function canonicalizeCandidate(CanonicalizeInternalOptions $options, string $rawCandidate): string
    {
        if (array_key_exists($rawCandidate, $options->candidateCache)) {
            return $options->candidateCache[$rawCandidate];
        }
        $ds = $this->ds;
        $prefixName = $ds->theme->prefix;
        $prefix = $prefixName !== null && $prefixName !== '' ? "{$prefixName}:" : '';

        $final = $rawCandidate;
        foreach ($ds->parseCandidate($rawCandidate) as $candidate) {
            $variants = [];
            foreach (array_reverse($candidate->variants) as $variant) {
                foreach ($this->canonicalizeVariantCached($options, $variant) as $v) {
                    $variants[] = $v;
                }
            }
            $important = $candidate->important;

            // Canonicalize the base candidate (utility), and re-attach the variants
            // and important flag afterwards. This way we can maximize cache hits for
            // the base candidate and each individual variant.
            if ($important || count($variants) > 0) {
                $base = clone $candidate;
                $base->variants = [];
                $base->important = false;
                $canonicalizedUtility = $this->canonicalizeCandidate($options, $ds->printCandidate($base));

                // Rebuild the final candidate
                $result = $canonicalizedUtility;

                // Remove the prefix if there are variants, because the variants exist
                // between the prefix and the base candidate.
                if ($ds->theme->prefix !== null && count($variants) > 0) {
                    $result = (string) substr($result, strlen($prefix));
                }

                // Re-attach the variants
                if (count($variants) > 0) {
                    $printed = [];
                    foreach ($variants as $v) {
                        $printed[] = $ds->printVariant($v);
                    }
                    $result = implode(':', $printed) . ':' . $result;
                }

                // Re-attach the important flag
                if ($important) {
                    $result .= '!';
                }

                // Re-attach the prefix if there were variants
                if ($ds->theme->prefix !== null && count($variants) > 0) {
                    $result = "{$prefix}{$result}";
                }

                $final = $result;
                $options->candidateCache[$rawCandidate] = $final;
                return $final;
            }

            // We are guaranteed to have no variants and no important flag, just the
            // base candidate left to canonicalize.
            $result = $this->canonicalizeUtilityCached($options, $rawCandidate);
            if ($result !== $rawCandidate) {
                $options->candidateCache[$rawCandidate] = $result;
                return $result;
            }
        }

        $options->candidateCache[$rawCandidate] = $final;
        return $final;
    }

    /**
     * createCanonicalizeVariantCache
     *
     * @return list<Variant>
     */
    private function canonicalizeVariantCached(CanonicalizeInternalOptions $options, Variant $variant): array
    {
        $id = spl_object_id($variant);
        if (isset($options->variantCache[$id])) {
            return $options->variantCache[$id][1];
        }

        $replacement = [$variant];
        foreach (self::VARIANT_CANONICALIZATIONS as $fn) {
            $current = $replacement;
            $replacement = [];
            foreach ($current as $c) {
                // A single variant can result in multiple variants, e.g.:
                // `[&>[data-selected]]:flex` → `*:data-selected:flex`
                $result = $this->{$fn}(CandidateParser::cloneVariant($c), $options);
                if (is_array($result)) {
                    foreach ($result as $r) {
                        $replacement[] = $r;
                    }
                } else {
                    $replacement[] = $result;
                }
            }
        }

        // keep the variant alive so its object id is not reused
        $options->variantCache[$id] = [$variant, $replacement];
        return $replacement;
    }

    /** createCanonicalizeUtilityCache */
    private function canonicalizeUtilityCached(CanonicalizeInternalOptions $options, string $rawCandidate): string
    {
        if (array_key_exists($rawCandidate, $options->utilityCache)) {
            return $options->utilityCache[$rawCandidate];
        }
        $designSystem = $this->ds;
        $final = $rawCandidate;
        foreach ($designSystem->parseCandidate($rawCandidate) as $readonlyCandidate) {
            $replacement = CandidateParser::cloneCandidate($readonlyCandidate);

            foreach (self::UTILITY_CANONICALIZATIONS as $fn) {
                $replacement = $this->{$fn}($replacement, $options);
            }

            $canonicalizedCandidate = $designSystem->printCandidate($replacement);
            if ($rawCandidate !== $canonicalizedCandidate) {
                $final = $canonicalizedCandidate;
                break;
            }
        }

        $options->utilityCache[$rawCandidate] = $final;
        return $final;
    }

    // ----

    private function bgGradientToLinear(Candidate $candidate): Candidate
    {
        if ($candidate->kind === 'static' && strncmp((string) $candidate->root, 'bg-gradient-to-', 15) === 0) {
            $direction = (string) substr((string) $candidate->root, 15);

            if (!in_array($direction, self::DIRECTIONS, true)) {
                return $candidate;
            }

            $candidate->root = "bg-linear-to-{$direction}";
            return $candidate;
        }

        return $candidate;
    }

    // ----

    private function themeToVarUtility(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        if ($candidate->kind === 'arbitrary') {
            [$newValue, $modifier] = $this->convert(
                (string) $candidate->value,
                $candidate->modifier === null ? self::CONVERT_MIGRATE_MODIFIER : self::CONVERT_ALL
            );
            if ($newValue !== $candidate->value) {
                $candidate->value = $newValue;

                if ($modifier !== null) {
                    $candidate->modifier = $modifier;
                }
            }
        } elseif ($candidate->kind === 'functional' && $candidate->value !== null && $candidate->value->kind === 'arbitrary') {
            [$newValue, $modifier] = $this->convert(
                $candidate->value->value,
                $candidate->modifier === null ? self::CONVERT_MIGRATE_MODIFIER : self::CONVERT_ALL
            );
            if ($newValue !== $candidate->value->value) {
                $candidate->value->value = $newValue;

                if ($modifier !== null) {
                    $candidate->modifier = $modifier;
                }
            }
        }

        return $candidate;
    }

    // ----

    private function calcToSpacingFunction(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        if ($candidate->kind === 'arbitrary') {
            $candidate->value = $this->spacingCalcToSpacingFunction((string) $candidate->value);
        } elseif ($candidate->kind === 'functional' && $candidate->value !== null && $candidate->value->kind === 'arbitrary') {
            $candidate->value->value = $this->spacingCalcToSpacingFunction($candidate->value->value);
        }

        return $candidate;
    }

    private function spacingCalcToSpacingFunction(string $input): string
    {
        $prefix = $this->ds->theme->prefix;
        $spacingVariable = $prefix !== null && $prefix !== '' ? "--{$prefix}-spacing" : '--spacing';

        $ast = ValueParser::parse($input);
        self::replaceSpacingCalc($ast, $spacingVariable);

        return ValueParser::toCss($ast);
    }

    /**
     * `calc(var(--spacing) * 2)` → `--spacing(2)`
     *
     * @param list<array<string,mixed>> $nodes
     */
    private static function replaceSpacingCalc(array &$nodes, string $spacingVariable): void
    {
        for ($i = 0; $i < count($nodes);) {
            $node = $nodes[$i];

            // calc(…)
            if ($node['kind'] === 'function' && $node['value'] === 'calc') {
                // calc(var(--spacing) * 2)
                //      --------------       1. function        (var)
                //                    -      2. separator       ( )
                //                     -     3. word            (*)
                //                      -    4. separator       ( )
                //                       -   5. any value, word (2)
                $args = $node['nodes'];
                if (
                    count($args) === 5
                    && $args[2]['kind'] === 'word'
                    && $args[2]['value'] === '*'
                    && $args[0]['kind'] === 'function'
                    && $args[0]['value'] === 'var'
                    && count($args[0]['nodes']) === 1
                    && $args[0]['nodes'][0]['kind'] === 'word'
                    && $args[0]['nodes'][0]['value'] === $spacingVariable
                ) {
                    array_splice($nodes, $i, 1, ValueParser::parse('--spacing(' . ValueParser::toCss([$args[4]]) . ')'));
                    continue; // `WalkAction.Replace`: the replacement is visited as well
                }
            }

            if ($node['kind'] === 'function') {
                self::replaceSpacingCalc($nodes[$i]['nodes'], $spacingVariable);
            }
            $i++;
        }
    }

    // ----

    private function optimizeArbitraryValueExpressions(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        if ($candidate->kind !== 'functional' || $candidate->value === null || $candidate->value->kind !== 'arbitrary') {
            return $candidate;
        }

        $so = $options->signatureOptions;

        $valueAst = ValueParser::parse($candidate->value->value);

        // Start by constant folding the value expression, when dealing with `calc(…)`
        if (count($valueAst) === 1 && $valueAst[0]['kind'] === 'function' && $valueAst[0]['value'] === 'calc') {
            // (the fold mutates `$valueAst` in place, like the TS walk does)
            $folded = ConstantFoldDeclaration::constantFoldDeclarationAst($valueAst, null, false);
            if ($folded) {
                $replacement = CandidateParser::cloneCandidate($candidate);
                $replacement->value->value = ValueParser::toCss($valueAst);

                if ($this->hasSameSignature($so, $candidate, $replacement)) {
                    $candidate = $replacement;
                }
            }
        }

        // Move `-` sign into the arbitrary value itself
        if ($candidate->root !== null && $candidate->root !== '' && $candidate->root[0] === '-') {
            // We're dealing with a `var(…)`, keep as-is
            if (count($valueAst) === 1 && $valueAst[0]['kind'] === 'function' && $valueAst[0]['value'] === 'var') {
                return $candidate;
            }

            // Move `* -1` inside, and try to constant fold to see if it's even worth updating the candidate or not.
            $expressionAst = ValueParser::parse('calc(' . $candidate->value->value . ' * -1)');
            $folded = ConstantFoldDeclaration::constantFoldDeclarationAst($expressionAst, null, false);
            if ($folded) {
                $replacement = CandidateParser::cloneCandidate($candidate);

                $replacement->root = (string) substr((string) $replacement->root, 1); // Drop the leading `-`
                $replacement->value->value = ValueParser::toCss($expressionAst);

                if ($this->hasSameSignature($so, $candidate, $replacement)) {
                    $candidate = $replacement;
                    $valueAst = $expressionAst;
                }
            }
        }

        // Move `-` sign out of the arbitrary value
        if (count($valueAst) === 1 && $valueAst[0]['kind'] === 'function' && $valueAst[0]['value'] === 'calc') {
            $calcArgs = $valueAst[0]['nodes'];

            // `calc(arg * -1)` or `calc(-1  * arg)`
            if (
                count($calcArgs) === 5
                && $calcArgs[1]['kind'] === 'separator'
                && $calcArgs[1]['value'] === ' '
                && $calcArgs[2]['kind'] === 'word'
                && $calcArgs[2]['value'] === '*'
                && $calcArgs[3]['kind'] === 'separator'
                && $calcArgs[3]['value'] === ' '
            ) {
                $arg = $calcArgs[4]['kind'] === 'word' && $calcArgs[4]['value'] === '-1'
                    ? $calcArgs[0]
                    : ($calcArgs[0]['kind'] === 'word' && $calcArgs[0]['value'] === '-1' ? $calcArgs[4] : null);

                if ($arg !== null) {
                    $replacement = CandidateParser::cloneCandidate($candidate);
                    $replacement->root = '-' . $candidate->root;
                    $replacement->value->value = ValueParser::toCss([$arg]);

                    if ($this->hasSameSignature($so, $candidate, $replacement)) {
                        $candidate = $replacement;
                    }
                }
            }
        }

        return $candidate;
    }

    /** @return Variant */
    private function themeToVarVariant(Variant $variant, CanonicalizeInternalOptions $options)
    {
        foreach (self::walkVariants($variant) as [$v]) {
            if ($v->kind === 'arbitrary') {
                [$newValue] = $this->convert((string) $v->selector, self::CONVERT_MIGRATE_THEME_ONLY);
                if ($newValue !== $v->selector) {
                    $v->selector = $newValue;
                }
            } elseif ($v->kind === 'functional' && $v->value !== null && $v->value->kind === 'arbitrary') {
                [$newValue] = $this->convert($v->value->value, self::CONVERT_MIGRATE_THEME_ONLY);
                if ($newValue !== $v->value->value) {
                    $v->value->value = $newValue;
                }
            }
        }

        return $variant;
    }

    /**
     * The converter of `createConverterCache`.
     *
     * @return array{0:string,1:CandidateModifier|null}
     */
    private function convert(string $input, int $options = self::CONVERT_ALL): array
    {
        $ast = ValueParser::parse($input);

        // In some scenarios (e.g.: variants), we can't migrate to `var(…)` if it
        // ends up in the `@media (…)` part. In this case we only have to migrate to
        // the new `theme(…)` notation.
        if ($options & self::CONVERT_MIGRATE_THEME_ONLY) {
            return [$this->substituteFunctionsInValue($ast, function (string $path, ?string $fallback = null) {
                return $this->toTheme($path, $fallback);
            }), null];
        }

        $themeUsageCount = 0;
        $themeModifierCount = 0;

        // Analyze AST
        Walk::walk($ast, static function ($node) use (&$themeUsageCount, &$themeModifierCount) {
            if ($node['kind'] !== 'function') {
                return null;
            }
            if ($node['value'] !== 'theme') {
                return null;
            }

            // We are only interested in the `theme` function
            $themeUsageCount += 1;

            // Figure out if a modifier is used
            $children = $node['nodes'];
            Walk::walk($children, static function ($child) use (&$themeModifierCount) {
                // If we see a `,`, it means that we have a fallback value
                if ($child['kind'] === 'separator' && strpos($child['value'], ',') !== false) {
                    return WalkAction::stop();
                }

                // If we see a `/`, we have a modifier
                if ($child['kind'] === 'word' && $child['value'] === '/') {
                    $themeModifierCount += 1;
                    return WalkAction::stop();
                }

                return WalkAction::skip();
            });

            return null;
        });

        // No `theme(…)` calls, nothing to do
        if ($themeUsageCount === 0) {
            return [$input, null];
        }

        // No `theme(…)` with modifiers, we can migrate to `var(…)`
        if ($themeModifierCount === 0) {
            return [$this->substituteFunctionsInValue($ast, function (string $path, ?string $fallback = null) {
                return $this->toVar($path, $fallback);
            }), null];
        }

        // Multiple modifiers which means that there are multiple `theme(…/…)`
        // values. In this case, we can't convert the modifier to a candidate
        // modifier.
        //
        // We also can't migrate to `var(…)` because that would lose the modifier.
        //
        // Try to convert each `theme(…)` call to the modern syntax.
        if ($themeModifierCount > 1) {
            return [$this->substituteFunctionsInValue($ast, function (string $path, ?string $fallback = null) {
                return $this->toTheme($path, $fallback);
            }), null];
        }

        // Only a single `theme(…)` with a modifier left, that modifier will be
        // migrated to a candidate modifier.
        $modifier = null;
        $result = $this->substituteFunctionsInValue($ast, function (string $path, ?string $fallback = null) use (&$modifier, &$ast, $options) {
            $parts = [];
            foreach (Segment::segment($path, '/') as $part) {
                $parts[] = JsString::trim($part);
            }

            // Multiple `/` separators, which makes this an invalid path
            if (count($parts) > 2) {
                return null;
            }

            // The path contains a `/`, which means that there is a modifier such as
            // `theme(colors.red.500/50%)`.
            //
            // Currently, we are assuming that this is only being used for colors,
            // which means that we can typically convert them to a modifier on the
            // candidate itself.
            //
            // If there is more than one node in the AST though, `theme(…)` must not
            // be the whole value so it's not safe to use a modifier instead.
            //
            // E.g.: `inset 0px 1px theme(colors.red.500/50%)` is a shadow, not a color.
            if (count($ast) === 1 && count($parts) === 2 && ($options & self::CONVERT_MIGRATE_MODIFIER)) {
                [$pathPart, $modifierPart] = $parts;

                // 50% -> /50
                if (preg_match('/^\d+%$/D', $modifierPart) === 1) {
                    $modifier = new CandidateModifier('named', (string) substr($modifierPart, 0, -1));
                }

                // .12 -> /12
                // .12345 -> /[12.345]
                elseif (preg_match('/^0?\.\d+$/D', $modifierPart) === 1) {
                    $value = (float) $modifierPart * 100;
                    $modifier = new CandidateModifier(
                        is_finite($value) && floor($value) === $value ? 'named' : 'arbitrary',
                        JsNumber::toString($value)
                    );
                }

                // Anything else becomes arbitrary
                else {
                    $modifier = new CandidateModifier('arbitrary', $modifierPart);
                }

                // Update path to be the first part
                $path = $pathPart;
            }

            $var = $this->toVar($path, $fallback);
            if ($var !== null && $var !== '') {
                return $var;
            }
            return $this->toTheme($path, $fallback);
        });

        return [$result, $modifier];
    }

    private function pathToVariableName(string $path, bool $shouldPrefix = true): ?string
    {
        $prop = self::keyPathToCssProperty(ToKeyPath::toKeyPath($path));
        $variable = '--' . ($prop === null ? 'null' : $prop);
        $value = $this->ds->theme->get([$variable]);
        if ($value === null || $value === '') {
            return null;
        }

        $prefix = $this->ds->theme->prefix;
        if ($shouldPrefix && $prefix !== null && $prefix !== '') {
            return '--' . $prefix . '-' . substr($variable, 2);
        }

        return $variable;
    }

    private function toVar(string $path, ?string $fallback = null): ?string
    {
        $variable = $this->pathToVariableName($path);
        if ($variable !== null && $variable !== '') {
            return $fallback !== null && $fallback !== '' ? "var({$variable}, {$fallback})" : "var({$variable})";
        }

        $keyPath = ToKeyPath::toKeyPath($path);
        $spacing = $this->ds->theme->get(['--spacing']);
        if (($keyPath[0] ?? null) === 'spacing' && $spacing !== null && $spacing !== '') {
            $multiplier = $keyPath[1] ?? null;
            if ($multiplier === null || !InferDataType::isValidSpacingMultiplier($multiplier)) {
                return null;
            }

            return "--spacing({$multiplier})";
        }

        return null;
    }

    private function toTheme(string $path, ?string $fallback = null): ?string
    {
        $parts = [];
        foreach (Segment::segment($path, '/') as $part) {
            $parts[] = JsString::trim($part);
        }
        $path = array_shift($parts);

        $variable = $this->pathToVariableName((string) $path, false);
        if ($variable === null || $variable === '') {
            return null;
        }

        $modifier = count($parts) > 0 ? '/' . implode('/', $parts) : '';
        return $fallback !== null && $fallback !== ''
            ? "--theme({$variable}{$modifier}, {$fallback})"
            : "--theme({$variable}{$modifier})";
    }

    /**
     * `keyPathToCssProperty` of compat/apply-config-to-theme.ts.
     *
     * @param list<string> $path
     */
    public static function keyPathToCssProperty(array $path): ?string
    {
        // The legacy container component config should not be included in the Theme
        if (($path[0] ?? null) === 'container') {
            return null;
        }

        static $rename = [
            'animation' => 'animate',
            'aspectRatio' => 'aspect',
            'borderRadius' => 'radius',
            'boxShadow' => 'shadow',
            'colors' => 'color',
            'containers' => 'container',
            'fontFamily' => 'font',
            'fontSize' => 'text',
            'letterSpacing' => 'tracking',
            'lineHeight' => 'leading',
            'maxWidth' => 'container',
            'screens' => 'breakpoint',
            'transitionTimingFunction' => 'ease',
        ];
        if (isset($path[0], $rename[$path[0]])) {
            $path[0] = $rename[$path[0]];
        }

        foreach ($path as $part) {
            if (preg_match('/^[a-zA-Z0-9\-_%\/.]+$/D', $part) !== 1) {
                return null;
            }
        }

        $last = count($path) - 1;
        $out = [];
        foreach ($path as $idx => $part) {
            // [1] should move into the nested object tuple. To create the CSS variable
            // name for this, we replace it with an empty string that will result in two
            // subsequent dashes when joined.
            if ($part === '1' && $idx !== $last) {
                $part = '';
            }

            // Resolve the key path to a CSS variable segment
            $part = str_replace('.', '_', $part);
            $part = (string) preg_replace_callback('/([a-z])([A-Z])/', static function (array $m): string {
                return $m[1] . '-' . strtolower($m[2]);
            }, $part);

            // Remove the `DEFAULT` key at the end of a path
            // We're reading from CSS anyway so it'll be a string
            if ($part === 'DEFAULT' && $idx === $last) {
                continue;
            }
            $out[] = $part;
        }

        return implode('-', $out);
    }

    /**
     * @param list<array<string,mixed>> $ast modified in place
     * @param callable(string,?string=):?string $handle
     */
    private function substituteFunctionsInValue(array &$ast, callable $handle): string
    {
        $this->substituteFunctionsInList($ast, $handle, false);

        return ValueParser::toCss($ast);
    }

    /**
     * The `walk` of `substituteFunctionsInValue` (the replacement is visited again, like `WalkAction.Replace`; the
     * previous sibling is accessible directly, so there is no `indexOf`).
     *
     * @param list<array<string,mixed>> $nodes
     */
    private function substituteFunctionsInList(array &$nodes, callable $handle, bool $hasParent): void
    {
        $i = 0;
        while ($i < count($nodes)) {
            if ($nodes[$i]['kind'] === 'function' && $nodes[$i]['value'] === 'theme' && count($nodes[$i]['nodes']) >= 1) {
                // Ignore whitespace before the first argument
                if ($nodes[$i]['nodes'][0]['kind'] === 'separator' && JsString::trim($nodes[$i]['nodes'][0]['value']) === '') {
                    array_shift($nodes[$i]['nodes']);
                }

                if (isset($nodes[$i]['nodes'][0]) && $nodes[$i]['nodes'][0]['kind'] === 'word') {
                    $fnNodes = $nodes[$i]['nodes'];
                    $path = $fnNodes[0]['value'];

                    // For the theme function arguments, we require all separators to contain
                    // comma (`,`), spaces alone should be merged into the previous word to
                    // avoid splitting in this case:
                    //
                    // theme(--color-red-500 / 75%) theme(--color-red-500 / 75%, foo, bar)
                    //
                    // We only need to do this for the first node, as the fallback values are
                    // passed through as-is.
                    $skipUntilIndex = 1;
                    $n = count($fnNodes);
                    for ($k = $skipUntilIndex; $k < $n; $k++) {
                        if (strpos($fnNodes[$k]['value'], ',') !== false) {
                            break;
                        }
                        $path .= ValueParser::toCss([$fnNodes[$k]]);
                        $skipUntilIndex = $k + 1;
                    }

                    $path = self::eventuallyUnquote($path);
                    $fallbackValues = array_slice($fnNodes, $skipUntilIndex + 1);

                    $replacement = count($fallbackValues) > 0
                        ? $handle($path, ValueParser::toCss($fallbackValues))
                        : $handle($path);

                    if ($replacement !== null) {
                        if ($hasParent) {
                            $idx = $i - 1;
                            while ($idx !== -1) {
                                $previous = $nodes[$idx];
                                // Skip the space separator
                                if ($previous['kind'] === 'separator' && JsString::trim($previous['value']) === '') {
                                    $idx -= 1;
                                    continue;
                                }

                                // If the previous node is a word and contains an operator, we need to
                                // wrap the replacement in parentheses to make the output less
                                // ambiguous.
                                //
                                // Input:
                                // - `calc(100dvh-theme(spacing.2))`
                                //
                                // Output:
                                // - `calc(100dvh-(--spacing(2)))`
                                //
                                // Not:
                                // -`calc(100dvh---spacing(2))`
                                //
                                if (preg_match('/^[-+*\/]$/D', JsString::trim($previous['value'])) === 1) {
                                    $replacement = "({$replacement})";
                                }

                                break;
                            }
                        }

                        array_splice($nodes, $i, 1, ValueParser::parse($replacement));
                        continue;
                    }
                }
            }

            if ($nodes[$i]['kind'] === 'function' && !empty($nodes[$i]['nodes'])) {
                $this->substituteFunctionsInList($nodes[$i]['nodes'], $handle, true);
            }
            $i++;
        }
    }

    private static function eventuallyUnquote(string $value): string
    {
        if ($value === '' || ($value[0] !== "'" && $value[0] !== '"')) {
            return $value;
        }

        $unquoted = '';
        $quoteChar = $value[0];
        $len = strlen($value);
        for ($i = 1; $i < $len - 1; $i++) {
            $currentChar = $value[$i];
            $nextChar = $value[$i + 1];

            if ($currentChar === '\\' && ($nextChar === $quoteChar || $nextChar === '\\')) {
                $unquoted .= $nextChar;
                $i++;
            } else {
                $unquoted .= $currentChar;
            }
        }

        return $unquoted;
    }

    // ----

    /**
     * @return \Generator<int,array{0:Variant,1:Variant|null}>
     */
    private static function walkVariants(Variant $variant): \Generator
    {
        $parent = null;
        $current = $variant;
        while (true) {
            yield [$current, $parent];

            if ($current->kind === 'compound') {
                $parent = $current;
                $current = $current->variant;
            } else {
                break;
            }
        }
    }

    /** @return list<Candidate> */
    private function parseCandidate(string $input): array
    {
        $prefix = $this->ds->theme->prefix;
        return $this->ds->parseCandidate(
            $prefix !== null && $prefix !== '' && strncmp($input, "{$prefix}:", strlen($prefix) + 1) !== 0
                ? "{$prefix}:{$input}"
                : $input
        );
    }

    private function printUnprefixedCandidate(Candidate $candidate): string
    {
        $candidateString = $this->ds->printCandidate($candidate);
        $prefix = $this->ds->theme->prefix;

        return $prefix !== null && $prefix !== '' && strncmp($candidateString, "{$prefix}:", strlen($prefix) + 1) === 0
            ? (string) substr($candidateString, strlen($prefix) + 1)
            : $candidateString;
    }

    // ----

    /** The `DefaultMap<string, number|null>` of `createSpacingCache` (null result = not a multiple). */
    private function spacingMultiplier(string $input): ?float
    {
        if (!$this->spacingAvailable) {
            return null;
        }
        if (array_key_exists($input, $this->spacing)) {
            return $this->spacing[$input];
        }

        [$value, $unit] = $this->spacingBase;

        // If we already know that the spacing multiplier is 0, all spacing multipliers will also be 0. No need to even
        // try and parse/canonicalize the input value.
        if ($value == 0.0) {
            return $this->spacing[$input] = null;
        }

        $parsed = Dimensions::get(ConstantFoldDeclaration::constantFoldDeclaration($input, $this->spacingRem));
        if ($parsed === null) {
            return $this->spacing[$input] = null;
        }

        [$myValue, $myUnit] = $parsed;
        if ($myUnit !== $unit) {
            return $this->spacing[$input] = null;
        }

        return $this->spacing[$input] = $myValue / $value;
    }

    /**
     * `COMPARE_CANDIDATES_KEY`: whether two candidates (or candidate strings) have the same, valid, signature.
     *
     * @param Candidate|string $a
     * @param Candidate|string $b
     */
    private function hasSameSignature(CanonicalizeSignatureOptions $so, $a, $b): bool
    {
        $aSignature = $this->utilitySignature($so, is_string($a) ? $a : $this->ds->printCandidate($a));
        if (!is_string($aSignature)) {
            return false;
        }

        $bSignature = $this->utilitySignature($so, is_string($b) ? $b : $this->ds->printCandidate($b));
        if (!is_string($bSignature)) {
            return false;
        }

        return $aSignature === $bSignature;
    }

    // We prefer bare values over arbitrary values such as `left-[6px]` → `left-1.5`.
    //
    // There are situations where this doesn't always make sense. E.g.: `left-[99999px]` → `left-24999.75`. We limit the
    // bare values for large values and keep them low. The largest rem value we have is for the 2xl breakpoint, which is
    // 96rem, which is 1536px.
    private const MAX_BARE_VALUE_IN_PX = 1536;
    private const MAX_BARE_VALUE_IN_REM = 96;

    private function isReasonableBareValue(float $value, ?float $rem): bool
    {
        $spacingMultiplier = $this->ds->resolveThemeValue('--spacing');
        if ($spacingMultiplier === null) {
            return false;
        }

        $parsed = Dimensions::get(ConstantFoldDeclaration::constantFoldDeclaration($spacingMultiplier, $rem));
        if ($parsed === null) {
            return false;
        }

        [$spacingValue, $spacingUnit] = $parsed;
        $bareValueInPixels = $value * $spacingValue;

        if ($spacingUnit === 'px') {
            return $bareValueInPixels <= self::MAX_BARE_VALUE_IN_PX;
        }
        if ($spacingUnit === 'rem') {
            return $bareValueInPixels <= self::MAX_BARE_VALUE_IN_REM;
        }

        return false;
    }

    private function arbitraryUtilities(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        // We are only interested in arbitrary properties and arbitrary values
        if (
            // Arbitrary property
            $candidate->kind !== 'arbitrary'
            // Arbitrary value
            && !($candidate->kind === 'functional' && $candidate->value !== null && $candidate->value->kind === 'arbitrary')
        ) {
            return $candidate;
        }

        $designSystem = $this->ds;
        $so = $options->signatureOptions;
        $utilities = $this->preComputedUtilities($so);

        $targetCandidateString = $designSystem->printCandidate($candidate);

        // Compute the signature for the target candidate
        $targetSignature = $this->utilitySignature($so, $targetCandidateString);
        if (!is_string($targetSignature)) {
            return $candidate;
        }

        // Try a few options to find a suitable replacement utility
        foreach ($this->arbitraryTryReplacements($so, $utilities, $targetSignature, $candidate) as $replacementCandidate) {
            if (!$this->hasSameSignature($so, $candidate, $replacementCandidate)) {
                continue;
            }

            // Ensure that if CSS variables were used, that they are still used
            if (!$this->allVariablesAreUsed($candidate, $replacementCandidate)) {
                continue;
            }

            return $replacementCandidate;
        }

        return $candidate;
    }

    /**
     * @param array<string,list<string>> $utilities
     * @return \Generator<int,Candidate>
     */
    private function arbitraryTryReplacements(CanonicalizeSignatureOptions $so, array $utilities, string $targetSignature, Candidate $candidate): \Generator
    {
        $designSystem = $this->ds;

        // Find a corresponding utility for the same signature
        $replacements = $utilities[$targetSignature] ?? [];

        // Multiple utilities can map to the same signature.
        if (count($replacements) > 1) {
            // Prefer positive values over negative values
            $maybeReplacement = null;
            foreach ($replacements as $replacement) {
                if ($replacement !== '' && $replacement[0] === '-') {
                    continue; // Skip negative values
                }

                // If multiple non-negative replacements exists then we are unsure what to do, so let's bail.
                if ($maybeReplacement !== null) {
                    return;
                }

                // Consider this replacement
                $maybeReplacement = $replacement;
            }

            if ($maybeReplacement !== null) {
                foreach ($this->parseCandidate($maybeReplacement) as $replacementCandidate) {
                    yield $replacementCandidate;
                }
            }

            return;
        }

        // If we didn't find any replacement utilities, let's try to strip the
        // modifier and find a replacement then. If we do, we can try to re-add the
        // modifier later and verify if we have a valid migration.
        //
        // This is necessary because `text-red-500/50` will not be pre-computed,
        // only `text-red-500` will.
        if (count($replacements) === 0 && $candidate->modifier !== null) {
            $candidateWithoutModifier = clone $candidate;
            $candidateWithoutModifier->modifier = null;
            $targetSignatureWithoutModifier = $this->utilitySignature($so, $designSystem->printCandidate($candidateWithoutModifier));
            if (is_string($targetSignatureWithoutModifier)) {
                foreach ($this->arbitraryTryReplacements($so, $utilities, $targetSignatureWithoutModifier, $candidateWithoutModifier) as $replacementCandidate) {
                    $copy = clone $replacementCandidate;
                    $copy->modifier = $candidate->modifier;
                    yield $copy;
                }
            }
        }

        // If only a single utility maps to the signature, we can use that as the
        // replacement.
        if (count($replacements) === 1) {
            foreach ($this->parseCandidate($replacements[0]) as $replacementCandidate) {
                yield $replacementCandidate;
            }
        }

        // Find a corresponding functional utility for the same signature
        elseif (count($replacements) === 0) {
            // An arbitrary property will only set a single property, we can use that
            // to find functional utilities that also set this property.
            if ($candidate->kind === 'arbitrary') {
                $value = (string) $candidate->value;
            } else {
                $value = $candidate->value !== null ? $candidate->value->value : null;
            }
            if ($value === null) {
                return;
            }

            // Try to canonicalize any incoming arbitrary value. Canonicalization of `rem` and `px` values will be
            // converted to `px`, so we have to canonicalize the spacing multiplier as well.
            if (
                $so->rem !== null
                && $candidate->kind === 'functional'
                && $candidate->value !== null
                && $candidate->value->kind === 'arbitrary'
            ) {
                $bareValue = $this->spacingMultiplier($value);
                if ($bareValue !== null && !is_nan($bareValue)) {
                    if (InferDataType::isValidSpacingMultiplier($bareValue) && $this->isReasonableBareValue($bareValue, $so->rem)) {
                        $copy = clone $candidate;
                        $copy->value = UtilityValue::named(JsNumber::toString($bareValue), null);
                        yield $copy;
                    }
                }
            }

            $spacingMultiplier = $this->spacingMultiplier($value);
            $rootPrefix = '';
            if ($spacingMultiplier !== null && $spacingMultiplier < 0) {
                $rootPrefix = '-';
                $spacingMultiplier = abs($spacingMultiplier);
            }
            $spacingString = $spacingMultiplier === null ? null : JsNumber::toString($spacingMultiplier);

            // Sort negative roots after positive roots so that we can try
            // `mt-*` before `-mt-*`. This is especially useful in situations where
            // `-mt-[0px]` can be translated to `mt-[0px]`.
            $positive = [];
            $negative = [];
            foreach ($designSystem->utilities->keys('functional') as $r) {
                if ($r !== '' && $r[0] === '-') {
                    $negative[] = $r;
                } else {
                    $positive[] = $r;
                }
            }

            foreach (array_merge($positive, $negative) as $root) {
                if ($rootPrefix !== '') {
                    $root = "{$rootPrefix}{$root}";
                }

                // Try as bare value
                foreach ($this->parseCandidate("{$root}-{$value}") as $replacementCandidate) {
                    yield $replacementCandidate;
                }

                // Try as bare value with modifier
                if ($candidate->modifier !== null) {
                    // NOTE: the TS code interpolates the modifier *object* here (`[object Object]`)
                    foreach ($this->parseCandidate("{$root}-{$value}[object Object]") as $replacementCandidate) {
                        yield $replacementCandidate;
                    }
                }

                // Try bare value based on the `--spacing` value. E.g.:
                //
                // - `w-[64rem]` → `w-256`
                if (
                    $spacingMultiplier !== null
                    && InferDataType::isValidSpacingMultiplier($spacingMultiplier)
                    && $this->isReasonableBareValue($spacingMultiplier, $so->rem)
                ) {
                    foreach ($this->parseCandidate("{$root}-{$spacingString}") as $replacementCandidate) {
                        yield $replacementCandidate;
                    }

                    // Try bare value based on the `--spacing` value, but with a modifier
                    if ($candidate->modifier !== null) {
                        foreach ($this->parseCandidate("{$root}-{$spacingString}" . CandidateParser::printModifier($candidate->modifier)) as $replacementCandidate) {
                            yield $replacementCandidate;
                        }
                    }
                }

                // Try as arbitrary value
                foreach ($this->parseCandidate("{$root}-[{$value}]") as $replacementCandidate) {
                    yield $replacementCandidate;
                }

                // Try as arbitrary value with modifier
                if ($candidate->modifier !== null) {
                    foreach ($this->parseCandidate("{$root}-[{$value}]" . CandidateParser::printModifier($candidate->modifier)) as $replacementCandidate) {
                        yield $replacementCandidate;
                    }
                }
            }
        }
    }

    // Let's make sure that all variables used in the value are also all used in the
    // found replacement. If not, then we are dealing with a different namespace or
    // we could lose functionality in case the variable was changed higher up in the
    // DOM tree.
    private function allVariablesAreUsed(Candidate $candidate, Candidate $replacement): bool
    {
        $value = null;

        // Functional utility with arbitrary value and variables
        if (
            $candidate->kind === 'functional'
            && $candidate->value !== null
            && $candidate->value->kind === 'arbitrary'
            && strpos($candidate->value->value, 'var(--') !== false
        ) {
            $value = $candidate->value->value;
        }

        // Arbitrary property with variables
        elseif ($candidate->kind === 'arbitrary' && strpos((string) $candidate->value, 'var(--') !== false) {
            $value = (string) $candidate->value;
        }

        // No variables in the value, so this is a safe migration
        if ($value === null) {
            return true;
        }

        $css = $this->ds->candidatesToCss([$this->ds->printCandidate($replacement)]);
        $replacementAsCss = implode("\n", array_map('strval', $css));

        $isSafeMigration = true;
        $ast = ValueParser::parse($value);
        Walk::walk($ast, static function ($node) use (&$isSafeMigration, $replacementAsCss) {
            if ($node['kind'] === 'function' && $node['value'] === 'var') {
                $variable = $node['nodes'][0]['value'] ?? '';
                $re = '/var\(' . str_replace('/', '\/', $variable) . '[,)]\s*/';
                if (
                    // We need to check if the variable is used in the replacement
                    @preg_match($re, $replacementAsCss) !== 1
                    // The value cannot be set to a different value in the
                    // replacement because that would make it an unsafe migration
                    || strpos($replacementAsCss, "{$variable}:") !== false
                ) {
                    $isSafeMigration = false;
                    return WalkAction::stop();
                }
            }
            return null;
        });

        return $isSafeMigration;
    }

    // ----

    private function bareValueUtilities(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        // We are only interested in bare value utilities
        if ($candidate->kind !== 'functional' || $candidate->value === null || $candidate->value->kind !== 'named') {
            return $candidate;
        }

        $designSystem = $this->ds;
        $so = $options->signatureOptions;
        $utilities = $this->preComputedUtilities($so);

        $targetCandidateString = $designSystem->printCandidate($candidate);

        // Compute the signature for the target candidate
        $targetSignature = $this->utilitySignature($so, $targetCandidateString);
        if (!is_string($targetSignature)) {
            return $candidate;
        }

        // Try a few options to find a suitable replacement utility
        foreach ($this->bareTryReplacements($so, $utilities, $targetSignature, $candidate) as $replacementCandidate) {
            if (!$this->hasSameSignature($so, $candidate, $replacementCandidate)) {
                continue;
            }

            return $replacementCandidate;
        }

        return $candidate;
    }

    /**
     * @param array<string,list<string>> $utilities
     * @return \Generator<int,Candidate>
     */
    private function bareTryReplacements(CanonicalizeSignatureOptions $so, array $utilities, string $targetSignature, Candidate $candidate): \Generator
    {
        $designSystem = $this->ds;

        // Find a corresponding utility for the same signature
        $replacements = $utilities[$targetSignature] ?? [];

        // Multiple utilities can map to the same signature.
        if (count($replacements) > 1) {
            // Prefer positive values over negative values
            $maybeReplacement = null;
            foreach ($replacements as $replacement) {
                if ($replacement !== '' && $replacement[0] === '-') {
                    continue; // Skip negative values
                }

                // If multiple non-negative replacements exists then we are unsure what to do, so let's bail.
                if ($maybeReplacement !== null) {
                    return;
                }

                // Consider this replacement
                $maybeReplacement = $replacement;
            }

            if ($maybeReplacement !== null) {
                foreach ($this->parseCandidate($maybeReplacement) as $replacementCandidate) {
                    yield $replacementCandidate;
                }
            }

            return;
        }

        // If we didn't find any replacement utilities, let's try to strip the
        // modifier and find a replacement then. If we do, we can try to re-add the
        // modifier later and verify if we have a valid migration.
        //
        // This is necessary because `text-red-500/50` will not be pre-computed,
        // only `text-red-500` will.
        if (count($replacements) === 0 && $candidate->modifier !== null) {
            $candidateWithoutModifier = clone $candidate;
            $candidateWithoutModifier->modifier = null;
            $targetSignatureWithoutModifier = $this->utilitySignature($so, $designSystem->printCandidate($candidateWithoutModifier));
            if (is_string($targetSignatureWithoutModifier)) {
                foreach ($this->bareTryReplacements($so, $utilities, $targetSignatureWithoutModifier, $candidateWithoutModifier) as $replacementCandidate) {
                    $copy = clone $replacementCandidate;
                    $copy->modifier = $candidate->modifier;
                    yield $copy;
                }
            }
        }

        // If only a single utility maps to the signature, we can use that as the
        // replacement.
        if (count($replacements) === 1) {
            foreach ($this->parseCandidate($replacements[0]) as $replacementCandidate) {
                yield $replacementCandidate;
            }
        }
    }

    // ----

    /** `tryDeprecatedUtilities`: the static replacement (if any) followed by the dynamic replacements. */
    private static function tryDeprecatedUtilities(string $candidate): \Generator
    {
        // Try static replacements
        if (isset(self::DEPRECATION_MAP[$candidate])) {
            yield self::DEPRECATION_MAP[$candidate];
        }

        // Try dynamic replacements
        foreach (self::DEPRECATION_TRANSFORMATION_MAP as [$searchValue, $replaceValue]) {
            $replacement = (string) preg_replace($searchValue, $replaceValue, $candidate, 1);
            if ($replacement === $candidate) {
                continue;
            }

            yield $replacement;
        }
    }

    private function deprecatedUtilities(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        $so = $options->signatureOptions;

        $targetCandidateString = $this->printUnprefixedCandidate($candidate);

        foreach (self::tryDeprecatedUtilities($targetCandidateString) as $replacementString) {
            if (!$this->hasSameSignature($so, $candidate, $replacementString)) {
                continue;
            }

            $parsed = $this->parseCandidate($replacementString);
            // (the TS code would continue with `undefined` here)
            return $parsed[0] ?? $candidate;
        }

        return $candidate;
    }

    // ----

    /** @return Variant|list<Variant> */
    private function arbitraryVariants(Variant $variant, CanonicalizeInternalOptions $options)
    {
        $designSystem = $this->ds;
        $variants = $this->preComputedVariants();

        foreach (self::walkVariants($variant) as [$v]) {
            if ($v->kind === 'compound') {
                continue;
            }

            $targetString = $designSystem->printVariant($v);
            $targetSignature = $this->variantSignature($targetString);
            if (!is_string($targetSignature)) {
                continue;
            }

            $foundVariants = $variants[$targetSignature] ?? [];
            if (count($foundVariants) !== 1) {
                continue;
            }

            $foundVariant = $foundVariants[0];
            $parsedVariant = $designSystem->parseVariant($foundVariant);
            if ($parsedVariant === null) {
                continue;
            }

            self::replaceVariant($v, $parsedVariant);
        }

        return $variant;
    }

    /** `replaceObject(target, source)` for variants: all fields are taken from `$source` (nested objects are shared). */
    private static function replaceVariant(Variant $target, Variant $source): void
    {
        $target->kind = $source->kind;
        $target->root = $source->root;
        $target->selector = $source->selector;
        $target->relative = $source->relative;
        $target->value = $source->value;
        $target->modifier = $source->modifier;
        $target->variant = $source->variant;
    }

    // ----

    private function dropUnnecessaryDataTypes(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        $designSystem = $this->ds;
        $so = $options->signatureOptions;

        if (
            $candidate->kind === 'functional'
            && $candidate->value !== null
            && $candidate->value->kind === 'arbitrary'
            && $candidate->value->dataType !== null
        ) {
            $copy = clone $candidate;
            $copy->value->dataType = null;
            $replacement = $designSystem->printCandidate($copy);

            if ($this->utilitySignature($so, $designSystem->printCandidate($candidate)) === $this->utilitySignature($so, $replacement)) {
                $candidate->value->dataType = null;
            }
        }

        return $candidate;
    }

    // ----

    private function arbitraryValueToBareValueUtility(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        // We are only interested in functional utilities with arbitrary values
        if ($candidate->kind !== 'functional' || $candidate->value === null || $candidate->value->kind !== 'arbitrary') {
            return $candidate;
        }

        $designSystem = $this->ds;
        $so = $options->signatureOptions;

        $expectedSignature = $this->utilitySignature($so, $designSystem->printCandidate($candidate));

        $seen = [];
        foreach ($this->tryValueReplacements($candidate, $candidate->value->value, $seen) as $value) {
            $copy = clone $candidate;
            $copy->value = $value;
            $newSignature = $this->utilitySignature($so, $designSystem->printCandidate($copy));
            if ($newSignature === $expectedSignature) {
                $candidate->value = $value;
                return $candidate;
            }
        }

        return $candidate;
    }

    /** @return Variant */
    private function arbitraryValueToBareValueVariant(Variant $variant)
    {
        foreach (self::walkVariants($variant) as [$v]) {
            // Convert `data-[selected]` to `data-selected`
            if (
                $v->kind === 'functional'
                && $v->root === 'data'
                && $v->value !== null
                && $v->value->kind === 'arbitrary'
                && strpos($v->value->value, '=') === false
            ) {
                $v->value = UtilityValue::variantNamed($v->value->value);
            }

            // Convert `aria-[selected="true"]` to `aria-selected`
            elseif (
                $v->kind === 'functional'
                && $v->root === 'aria'
                && $v->value !== null
                && $v->value->kind === 'arbitrary'
                && (self::endsWith($v->value->value, '=true')
                    || self::endsWith($v->value->value, '="true"')
                    || self::endsWith($v->value->value, "='true'"))
            ) {
                $key = Segment::segment($v->value->value, '=')[0];
                $lastChar = $key === '' ? '' : $key[strlen($key) - 1];
                if (
                    // aria-[foo~="true"]
                    $lastChar === '~'
                    // aria-[foo|="true"]
                    || $lastChar === '|'
                    // aria-[foo^="true"]
                    || $lastChar === '^'
                    // aria-[foo$="true"]
                    || $lastChar === '$'
                    // aria-[foo*="true"]
                    || $lastChar === '*'
                ) {
                    continue;
                }

                $v->value = UtilityValue::variantNamed((string) substr($v->value->value, 0, (int) strpos($v->value->value, '=')));
            }

            // Convert `supports-[gap]` to `supports-gap`
            elseif (
                $v->kind === 'functional'
                && $v->root === 'supports'
                && $v->value !== null
                && $v->value->kind === 'arbitrary'
                && preg_match('/^[a-z-][a-z0-9-]*$/iD', $v->value->value) === 1
            ) {
                $v->value = UtilityValue::variantNamed($v->value->value);
            }
        }

        return $variant;
    }

    private static function endsWith(string $s, string $suffix): bool
    {
        $n = strlen($suffix);
        return strlen($s) >= $n && substr($s, -$n) === $suffix;
    }

    // Convert functional utilities with arbitrary values to bare values if we can.
    // We know that bare values can only be:
    //
    // 1. A number (with increments of .25)
    // 2. A percentage (with increments of .25 followed by a `%`)
    // 3. A ratio with whole numbers
    //
    // Not a bare value per se, but if we are dealing with a keyword, that could
    // potentially also look like a bare value (aka no `[` or `]`). E.g.:
    // ```diff
    // grid-cols-[subgrid]
    // grid-cols-subgrid
    // ```
    /**
     * @param array<string,true> $seen
     * @return \Generator<int,UtilityValue>
     */
    private function tryValueReplacements(Candidate $candidate, string $value, array &$seen): \Generator
    {
        if (isset($seen[$value])) {
            return;
        }
        $seen[$value] = true;

        // 0. Just try to drop the square brackets and see if it works
        // 1. A number (with increments of .25)
        yield UtilityValue::named($value, null);

        // 2. A percentage (with increments of .25 followed by a `%`)
        //    Try to drop the `%` and see if it works
        if (self::endsWith($value, '%') && InferDataType::isValidSpacingMultiplier((string) substr($value, 0, -1))) {
            yield UtilityValue::named((string) substr($value, 0, -1), null);
        }

        // 3. A ratio with whole numbers
        if (strpos($value, '/') !== false) {
            $split = explode('/', $value);
            $numerator = $split[0];
            $denominator = $split[1];
            if (InferDataType::isPositiveInteger($numerator) && InferDataType::isPositiveInteger($denominator)) {
                yield UtilityValue::named($numerator, "{$numerator}/{$denominator}");
            }
        }

        // It could also be that we have `20px`, we can try just `20` and see if it
        // results in the same signature.
        $allNumbersAndFractions = [];

        // Figure out all numbers and fractions in the value
        if (preg_match_all('/(\d+\/\d+)|(\d+\.?\d+)/', $value, $matches) > 0) {
            foreach ($matches[0] as $m) {
                $allNumbersAndFractions[JsString::trim($m)] = true;
            }
        }

        // Sort the numbers and fractions where the smallest length comes first. This
        // will result in the smallest replacement.
        $options = V8Sort::sort(array_map('strval', array_keys($allNumbersAndFractions)), static function (string $a, string $z): int {
            return strlen($a) - strlen($z);
        });

        // Try all the options
        foreach ($options as $option) {
            foreach ($this->tryValueReplacements($candidate, $option, $seen) as $v) {
                yield $v;
            }
        }
    }

    // ----

    /** @param list<array<string,mixed>> $ast */
    private static function isSingleSelector(array $ast): bool
    {
        if (count($ast) === 1 && $ast[0]['kind'] === 'list') {
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $node */
    private static function isAttributeSelector(array $node): bool
    {
        $value = (string) $node['value'];
        return $value !== '' && $value[0] === '[' && $value[strlen($value) - 1] === ']';
    }

    /**
     * Filters out `&` (`&[data-foo]` => `[data-foo]`) and unwraps compounds that are left with a single node (functions
     * are not entered).
     *
     * @param array<mixed> $nodes
     */
    private static function stripNestingSelectors(array &$nodes): void
    {
        for ($i = 0; $i < count($nodes);) {
            $n = $nodes[$i];

            if ($n['kind'] === 'selector' && $n['value'] === '&') {
                array_splice($nodes, $i, 1);
                continue;
            }

            if ($n['kind'] === 'function') {
                $i++;
                continue;
            }

            if (isset($n['nodes'])) {
                self::stripNestingSelectors($nodes[$i]['nodes']);
                $n = $nodes[$i];
            }

            if ($n['kind'] === 'compound' && count($n['nodes']) === 1) {
                array_splice($nodes, $i, 1, $n['nodes']);
                $i++; // `ReplaceSkip`
                continue;
            }

            $i++;
        }
    }

    /**
     * @return Variant|list<Variant>
     */
    private function modernizeArbitraryValuesVariant(Variant $variant, CanonicalizeInternalOptions $options)
    {
        $result = [$variant];
        $designSystem = $this->ds;

        foreach (self::walkVariants($variant) as [$variant, $parent]) {
            // Forward modifier from the root to the compound variant
            if (
                $variant->kind === 'compound'
                && ($variant->root === 'has' || $variant->root === 'not' || $variant->root === 'in')
            ) {
                if ($variant->modifier !== null) {
                    if ($variant->variant->kind === 'functional' || $variant->variant->kind === 'compound') {
                        $variant->variant->modifier = $variant->modifier;
                        $variant->modifier = null;
                    }
                }
            }

            // Expecting an arbitrary variant
            if ($variant->kind === 'arbitrary') {
                // Expecting a non-relative arbitrary variant
                if ($variant->relative) {
                    continue;
                }

                $ast = SelectorParser::parse((string) $variant->selector);

                // Expecting a single selector node
                if (!self::isSingleSelector($ast)) {
                    continue;
                }

                // Keep the existing arbitrary variant modernizations working on a flat selector sequence while the
                // parser exposes complex selectors as a node.
                if (count($ast) === 1 && $ast[0]['kind'] === 'complex') {
                    $ast = $ast[0]['nodes'];
                }

                // `[&>*]` can be replaced with `*`
                if (
                    // Only top-level, so `has-[&>*]` is not supported
                    $parent === null
                    // [&_>_*]:flex
                    //  ^ ^ ^
                    && count($ast) === 3
                    && $ast[0]['kind'] === 'selector'
                    && $ast[0]['value'] === '&'
                    && $ast[1]['kind'] === 'combinator'
                    && $ast[1]['value'] === '>'
                    && $ast[2]['kind'] === 'selector'
                    && $ast[2]['value'] === '*'
                ) {
                    self::replaceVariant($variant, $designSystem->parseVariant('*'));
                    continue;
                }

                // `[&_*]` can be replaced with `**`
                if (
                    // Only top-level, so `has-[&_*]` is not supported
                    $parent === null
                    // [&_*]:flex
                    //  ^ ^
                    && count($ast) === 3
                    && $ast[0]['kind'] === 'selector'
                    && $ast[0]['value'] === '&'
                    && $ast[1]['kind'] === 'combinator'
                    && $ast[1]['value'] === ' '
                    && $ast[2]['kind'] === 'selector'
                    && $ast[2]['value'] === '*'
                ) {
                    self::replaceVariant($variant, $designSystem->parseVariant('**'));
                    continue;
                }

                // `[&:has(…)]` can be replaced with `has-[…]`
                if (
                    // Only top-level, so `group-[&:has(…)]` is not covered
                    $parent === null
                    // [&:has(…)]:flex
                    //  ^ ^^^^^^
                    && count($ast) === 1
                    && $ast[0]['kind'] === 'compound'
                    && count($ast[0]['nodes']) === 2
                    && $ast[0]['nodes'][0]['kind'] === 'selector'
                    && $ast[0]['nodes'][0]['value'] === '&'
                    && $ast[0]['nodes'][1]['kind'] === 'function'
                    && $ast[0]['nodes'][1]['value'] === ':has'
                    && count($ast[0]['nodes'][1]['nodes']) === 1
                    && $ast[0]['nodes'][1]['nodes'][0]['kind'] === 'selector'
                ) {
                    $parsedHas = $designSystem->parseVariant('has-[' . SelectorParser::toCss($ast[0]['nodes'][1]['nodes'], true) . ']');
                    if ($parsedHas !== null) {
                        self::replaceVariant($variant, $parsedHas);
                    }
                    continue;
                }

                // `in-*` variant. If the selector ends with ` &`, we can convert it to an
                // `in-*` variant.
                //
                // E.g.: `[[data-visible]_&]` => `in-data-visible`
                if (
                    // Only top-level, so `in-[&_[data-visible]]` is not supported
                    $parent === null
                    // [[data-visible]___&]:flex
                    //  ^^^^^^^^^^^^^^ ^ ^
                    && count($ast) === 3
                    && $ast[0]['kind'] === 'selector'
                    && $ast[1]['kind'] === 'combinator'
                    && $ast[1]['value'] === ' '
                    && $ast[2]['kind'] === 'selector'
                    && $ast[2]['value'] === '&'
                ) {
                    array_pop($ast); // Remove the nesting node
                    array_pop($ast); // Remove the combinator

                    // When handling a compound like `in-[[data-visible]]`, we will first
                    // handle `[[data-visible]]`, then the parent `in-*` part. This means
                    // that we can convert `[[data-visible]_&]` to `in-[[data-visible]]`.
                    //
                    // Later this gets converted to `in-data-visible`.
                    $parsedIn = $designSystem->parseVariant('in-[' . SelectorParser::toCss($ast, true) . ']');
                    if ($parsedIn !== null) {
                        self::replaceVariant($variant, $parsedIn);
                    }
                    continue;
                }

                // Hoist `not` modifier for `@media` or `@supports` variants
                //
                // E.g.: `[@media_not_(scripting:none)]:` -> `not-[@media_(scripting:none)]:`
                if (
                    // Only top-level, so something like `in-[@media(scripting:none)]`
                    // (which is not valid anyway) is not supported
                    $parent === null
                    // [@media_not(scripting:none)]:flex
                    //  ^^^^^^^^^^^^^^^^^^^^^^^^^^^
                    && isset($ast[0])
                    && $ast[0]['kind'] === 'selector'
                    && ($ast[0]['value'] === '@media' || $ast[0]['value'] === '@supports')
                ) {
                    $targetSignature = $this->variantSignature($designSystem->printVariant($variant));

                    $parsed = ValueParser::parse(SelectorParser::toCss($ast, true));
                    $containsNot = false;
                    Walk::walk($parsed, static function ($node) use (&$containsNot) {
                        if ($node['kind'] === 'word' && $node['value'] === 'not') {
                            $containsNot = true;
                            return WalkAction::replace([]);
                        }
                        return null;
                    });

                    // Remove unnecessary whitespace
                    $parsed = ValueParser::parse(ValueParser::toCss($parsed));
                    Walk::walk($parsed, static function (&$node) {
                        if ($node['kind'] === 'separator' && $node['value'] !== ' ' && JsString::trim($node['value']) === '') {
                            // node.value contains at least 2 spaces. Normalize it to a single
                            // space.
                            $node['value'] = ' ';
                        }
                        return null;
                    });

                    if ($containsNot) {
                        $hoistedNot = $designSystem->parseVariant('not-[' . ValueParser::toCss($parsed) . ']');
                        if ($hoistedNot === null) {
                            continue;
                        }
                        $hoistedNotSignature = $this->variantSignature($designSystem->printVariant($hoistedNot));
                        if ($targetSignature === $hoistedNotSignature) {
                            self::replaceVariant($variant, $hoistedNot);
                            continue;
                        }
                    }
                }

                $prefixedVariant = null;

                // Handling a child combinator. E.g.: `[&>[data-visible]]` => `*:data-visible`
                if (
                    // Only top-level, so `has-[&>[data-visible]]` is not supported
                    $parent === null
                    // [&_>_[data-visible]]:flex
                    //  ^ ^ ^^^^^^^^^^^^^^
                    && count($ast) === 3
                    && $ast[0]['kind'] === 'selector'
                    && $ast[0]['value'] === '&'
                    && $ast[1]['kind'] === 'combinator'
                    && $ast[1]['value'] === '>'
                    && $ast[2]['kind'] === 'selector'
                    && (($ast[2]['value'] !== '' && $ast[2]['value'][0] === ':') || self::isAttributeSelector($ast[2]))
                ) {
                    $ast = [$ast[2]];
                    $prefixedVariant = $designSystem->parseVariant('*');
                }

                // Handling a grand child combinator. E.g.: `[&_[data-visible]]` => `**:data-visible`
                if (
                    // Only top-level, so `has-[&_[data-visible]]` is not supported
                    $parent === null
                    // [&_[data-visible]]:flex
                    //  ^ ^^^^^^^^^^^^^^
                    && count($ast) === 3
                    && $ast[0]['kind'] === 'selector'
                    && $ast[0]['value'] === '&'
                    && $ast[1]['kind'] === 'combinator'
                    && $ast[1]['value'] === ' '
                    && $ast[2]['kind'] === 'selector'
                    && (($ast[2]['value'] !== '' && $ast[2]['value'][0] === ':') || self::isAttributeSelector($ast[2]))
                ) {
                    $ast = [$ast[2]];
                    $prefixedVariant = $designSystem->parseVariant('**');
                }

                // Filter out `&`. E.g.: `&[data-foo]` => `[data-foo]`
                $selectorNodes = $ast;
                self::stripNestingSelectors($selectorNodes);

                // Expecting a single selector (normal selector or attribute selector)
                if (count($selectorNodes) !== 1) {
                    continue;
                }

                $target = $selectorNodes[0];
                if ($target['kind'] === 'function' && $target['value'] === ':is') {
                    // Expecting a single selector node
                    if (
                        !self::isSingleSelector($target['nodes'])
                        // [foo][bar] is considered a single selector but has multiple nodes
                        || count($target['nodes']) !== 1
                    ) {
                        continue;
                    }

                    // Expecting a single attribute selector
                    if ($target['nodes'][0]['kind'] === 'selector' && !self::isAttributeSelector($target['nodes'][0])) {
                        continue;
                    }

                    // Unwrap the selector from inside `&:is(…)`
                    $target = $target['nodes'][0];
                }

                // Expecting a pseudo selector (or function)
                if (
                    ($target['kind'] === 'function' && $target['value'] !== '' && $target['value'][0] === ':')
                    || ($target['kind'] === 'selector' && $target['value'] !== '' && $target['value'][0] === ':')
                ) {
                    $targetNode = $target;
                    $compoundNot = false;
                    if ($targetNode['kind'] === 'function' && $targetNode['value'] === ':not') {
                        $compoundNot = true;
                        if (count($targetNode['nodes']) !== 1) {
                            continue;
                        }
                        if ($targetNode['nodes'][0]['kind'] !== 'selector' && $targetNode['nodes'][0]['kind'] !== 'function') {
                            continue;
                        }
                        if ($targetNode['nodes'][0]['value'] === '' || $targetNode['nodes'][0]['value'][0] !== ':') {
                            continue;
                        }

                        $targetNode = $targetNode['nodes'][0];
                    }

                    $newVariant = $this->modernizeNewVariant($targetNode, $compoundNot, $variant);

                    if ($newVariant === null) {
                        if ($prefixedVariant) {
                            self::replaceVariant($variant, Variant::arbitrary($target['value'], false));

                            return [$prefixedVariant, $variant];
                        }

                        continue;
                    }

                    // Add `not-` prefix
                    if ($compoundNot) {
                        $newVariant = "not-{$newVariant}";
                    }

                    $parsed = $designSystem->parseVariant($newVariant);
                    if ($parsed === null) {
                        continue;
                    }

                    // Update original variant
                    self::replaceVariant($variant, $parsed);
                }

                // Expecting an attribute selector
                elseif ($target['kind'] === 'selector' && self::isAttributeSelector($target)) {
                    $attributeSelector = AttributeSelectorParser::parse($target['value']);
                    if ($attributeSelector === null) {
                        continue; // Invalid attribute selector
                    }

                    $attribute = $attributeSelector['attribute'];
                    $quote = $attributeSelector['quote'] ?? '';
                    $sensitivity = $attributeSelector['sensitivity'];
                    $tail = ($attributeSelector['operator'] ?? '') . $quote . ($attributeSelector['value'] ?? '') . $quote
                        . ($sensitivity !== null && $sensitivity !== '' ? " {$sensitivity}" : '');

                    // Migrate `data-*`
                    if (strncmp($attribute, 'data-', 5) === 0) {
                        $name = (string) substr($attribute, 5); // Remove `data-`

                        self::replaceVariant($variant, Variant::functional(
                            'data',
                            $attributeSelector['value'] === null
                                ? UtilityValue::variantNamed($name)
                                : UtilityValue::variantArbitrary($name . $tail),
                            null
                        ));
                    }

                    // Migrate `aria-*`
                    elseif (strncmp($attribute, 'aria-', 5) === 0) {
                        $name = (string) substr($attribute, 5); // Remove `aria-`
                        if ($attributeSelector['value'] === null) {
                            $value = UtilityValue::variantArbitrary($name); // aria-[foo]
                        } elseif (
                            $attributeSelector['operator'] === '='
                            && $attributeSelector['value'] === 'true'
                            && $sensitivity === null
                        ) {
                            $value = UtilityValue::variantNamed($name); // aria-[foo="true"] or aria-[foo='true'] or aria-[foo=true]
                        } else {
                            $value = UtilityValue::variantArbitrary($attribute . $tail); // aria-[foo~="true"], aria-[foo|="true"], …
                        }
                        self::replaceVariant($variant, Variant::functional('aria', $value, null));
                    }

                    // Arbitrary attributes
                    else {
                        self::replaceVariant($variant, Variant::arbitrary($target['value'], false));
                    }
                }

                if ($prefixedVariant) {
                    return [$prefixedVariant, $variant];
                }
            }
        }

        return $result;
    }

    /**
     * The IIFE of `modernizeArbitraryValuesVariant` that maps a pseudo selector to a variant name.
     *
     * @param array<string,mixed> $targetNode
     */
    private function modernizeNewVariant(array $targetNode, bool &$compoundNot, Variant $variant): ?string
    {
        $value = $targetNode['value'];
        $isFn = $targetNode['kind'] === 'function';

        if (
            $value === ':nth-child'
            && $isFn
            && count($targetNode['nodes']) === 1
            && $targetNode['nodes'][0]['kind'] === 'value'
            && $targetNode['nodes'][0]['value'] === 'odd'
        ) {
            if ($compoundNot) {
                $compoundNot = false;
                return 'even';
            }
            return 'odd';
        }

        if (
            $value === ':nth-child'
            && $isFn
            && count($targetNode['nodes']) === 1
            && $targetNode['nodes'][0]['kind'] === 'value'
            && $targetNode['nodes'][0]['value'] === 'even'
        ) {
            if ($compoundNot) {
                $compoundNot = false;
                return 'odd';
            }
            return 'even';
        }

        foreach ([
            [':nth-child', 'nth'],
            [':nth-last-child', 'nth-last'],
            [':nth-of-type', 'nth-of-type'],
            [':nth-last-of-type', 'nth-of-last-type'],
        ] as [$selector, $variantName]) {
            if ($value === $selector && $isFn && count($targetNode['nodes']) === 1) {
                if (
                    count($targetNode['nodes']) === 1
                    && $targetNode['nodes'][0]['kind'] === 'value'
                    && InferDataType::isPositiveInteger($targetNode['nodes'][0]['value'])
                ) {
                    return "{$variantName}-{$targetNode['nodes'][0]['value']}";
                }

                return "{$variantName}-[" . SelectorParser::toCss($targetNode['nodes'], true) . ']';
            }
        }

        // Hoist `not` modifier
        if ($compoundNot) {
            $targetSignature = $this->variantSignature($this->ds->printVariant($variant));
            $replacementSignature = $this->variantSignature("not-[{$value}]");
            if ($targetSignature === $replacementSignature) {
                return "[&{$value}]";
            }
        }

        return null;
    }

    // ----

    // Optimize the modifier
    //
    // E.g.:
    //
    // - `/[25%]`   → `/25`
    // - `/[100%]`  → `/100`    → <empty>
    // - `/100`     → <empty>
    //
    private function optimizeModifier(Candidate $candidate, CanonicalizeInternalOptions $options): Candidate
    {
        // We are only interested in functional or arbitrary utilities with a modifier
        if (($candidate->kind !== 'functional' && $candidate->kind !== 'arbitrary') || $candidate->modifier === null) {
            return $candidate;
        }

        $designSystem = $this->ds;
        $so = $options->signatureOptions;

        $targetSignature = $this->utilitySignature($so, $designSystem->printCandidate($candidate));
        $modifier = $candidate->modifier;

        // 1. Try to drop the modifier entirely
        $copy = clone $candidate;
        $copy->modifier = null;
        if ($targetSignature === $this->utilitySignature($so, $designSystem->printCandidate($copy))) {
            $candidate->modifier = null;
            return $candidate;
        }

        // 2. Try to remove the square brackets and the `%` sign
        {
            $newModifier = new CandidateModifier('named', self::endsWith($modifier->value, '%')
                ? (strpos($modifier->value, '.') !== false
                    ? self::jsNumberToString(JsNumber::parse((string) substr($modifier->value, 0, -1)))
                    : (string) substr($modifier->value, 0, -1))
                : $modifier->value);

            $copy = clone $candidate;
            $copy->modifier = $newModifier;
            if ($targetSignature === $this->utilitySignature($so, $designSystem->printCandidate($copy))) {
                $candidate->modifier = $newModifier;
                return $candidate;
            }
        }

        // 3. Try to remove the square brackets, but multiply by 100. E.g.: `[0.16]` -> `16`
        {
            $newModifier = new CandidateModifier('named', self::jsNumberToString(self::parseFloatJs($modifier->value) * 100));

            $copy = clone $candidate;
            $copy->modifier = $newModifier;
            if ($targetSignature === $this->utilitySignature($so, $designSystem->printCandidate($copy))) {
                $candidate->modifier = $newModifier;
                return $candidate;
            }
        }

        return $candidate;
    }

    /** @param float|null $n null = NaN */
    private static function jsNumberToString(?float $n): string
    {
        return $n === null ? 'NaN' : JsNumber::toString($n);
    }

    /** JavaScript `parseFloat` (NaN when there is no number prefix). */
    private static function parseFloatJs(string $s): float
    {
        if (preg_match('/^[ \t\n\r\x0B\x0C]*([+-]?(?:Infinity|(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?))/', $s, $m) !== 1) {
            return NAN;
        }
        $t = $m[1];
        if ($t === 'Infinity' || $t === '+Infinity') {
            return INF;
        }
        if ($t === '-Infinity') {
            return -INF;
        }
        return (float) $t;
    }

    // ----

    /**
     * createUtilitySignatureCache
     *
     * Given a utility, compute a signature that represents the utility. The signature will be a normalised form of the
     * generated CSS for the utility, or a unique object if the utility is not valid. The class in the selector will be
     * replaced with the `.x` selector.
     *
     * @return string|object
     */
    private function utilitySignature(CanonicalizeSignatureOptions $options, string $key)
    {
        if (array_key_exists($key, $options->signatures)) {
            return $options->signatures[$key];
        }
        $designSystem = $this->ds;
        try {
            $utility = $key;
            // Ensure the prefix is added to the utility if it is not already present.
            $prefix = $designSystem->theme->prefix;
            if ($prefix !== null && $prefix !== '' && strncmp($utility, $prefix, strlen($prefix)) !== 0) {
                $utility = "{$prefix}:{$utility}";
            }

            // Use `@apply` to normalize the selector to `.x`
            $ast = [AstUtil::styleRule('.x', [AstUtil::atRule('@apply', $utility)])];

            $this->temporarilyDisableThemeInline(function () use ($designSystem, $utility, &$ast): void {
                // There's separate utility caches for respect important vs not
                // so we want to compile them both with `@theme inline` disabled
                foreach ($designSystem->parseCandidate($utility) as $candidate) {
                    $designSystem->compileAstNodes($candidate, CompileAstFlags::RESPECT_IMPORTANT);
                }

                Apply::substituteAtApply($ast, $designSystem);
            });

            // Optimize the AST. This is needed such that any internal intermediate
            // nodes are gone. This will also cleanup declaration nodes with undefined
            // values or `--tw-sort` declarations.
            $ast = $this->canonicalizeAst($ast, $options);

            // Compute the final signature, by generating the CSS for the utility
            $signature = AstUtil::toCss($ast);
        } catch (\Throwable $e) {
            // A unique object is returned to ensure that 2 signatures resulting in
            // an error are not considered equal.
            $signature = new \stdClass();
        }

        return $options->signatures[$key] = $signature;
    }

    /**
     * Optimize the CSS AST to make it suitable for signature comparison. We want to expand declarations, ignore
     * comments, sort declarations etc...
     *
     * @param list<Node> $ast
     * @return list<Node>
     */
    private function canonicalizeAst(array $ast, CanonicalizeSignatureOptions $options): array
    {
        $rem = $options->rem;
        $designSystem = $this->ds;

        Walk::walk($ast, [
            'enter' => function ($node, $ctx) use ($options, $rem, $designSystem) {
                // Optimize declarations
                if ($node instanceof Declaration) {
                    if ($node->value === null || $node->property === '--tw-sort') {
                        return WalkAction::replace([]);
                    }

                    // Ignore `--tw-{property}` if `{property}` exists with the same value
                    if (strncmp($node->property, '--tw-', 5) === 0) {
                        foreach ($ctx->siblings() as $sibling) {
                            if (
                                $sibling instanceof Declaration
                                && $node->value === $sibling->value
                                && $node->important === $sibling->important
                                && strncmp($sibling->property, '--tw-', 5) !== 0
                            ) {
                                return WalkAction::replace([]);
                            }
                        }
                    }

                    if ($options->features & self::SIGNATURE_EXPAND_PROPERTIES) {
                        $replacement = ExpandDeclaration::expandDeclaration($node, $options->features);
                        if ($replacement) {
                            return WalkAction::replace($replacement);
                        }
                    }

                    // Resolve theme values to their inlined value.
                    if (strpos($node->value, 'var(') !== false) {
                        $node->value = $this->resolveVariablesInValue($node->value, $designSystem);
                    }

                    // Very basic `calc(…)` constant folding to handle the spacing scale
                    // multiplier:
                    //
                    // Input:  `--spacing(4)`
                    //       → `calc(var(--spacing, 0.25rem) * 4)`
                    //       → `calc(0.25rem * 4)`       ← this is the case we will see
                    //                                     after inlining the variable
                    //       → `1rem`
                    $valueAst = ValueParser::parse($node->value);
                    $folded = ConstantFoldDeclaration::constantFoldDeclarationAst($valueAst, $rem);

                    // Normalize `calc(…)` expressions such that arguments that are associatively equivalent are
                    // rendered in the same way.
                    //
                    // `calc(var(--foo) * -1)` === `calc(-1 * var(--foo))`
                    $normalized = CanonicalizeCalcExpressions::canonicalizeCalcExpressionsAst($valueAst);

                    if ($folded || $normalized) {
                        $node->value = ValueParser::toCss($valueAst);
                    }

                    // We will normalize the `node.value`, this is the same kind of logic
                    // we use when printing arbitrary values. It will remove unnecessary
                    // whitespace.
                    //
                    // Essentially normalizing the `node.value` to a canonical form.
                    $node->value = CandidateParser::printArbitraryValue($node->value);

                    return null;
                }

                // Replace special nodes with its children
                if ($node instanceof Context || $node instanceof AtRoot) {
                    return WalkAction::replace($node->nodes);
                }

                // Remove comments
                if ($node instanceof Comment) {
                    return WalkAction::replace([]);
                }

                // Remove at-rules that are not needed for the signature
                if ($node instanceof AtRule && $node->name === '@property') {
                    return WalkAction::replace([]);
                }

                return null;
            },
            'exit' => static function ($node) {
                if ($node->kind() === 'rule' || $node->kind() === 'at-rule') {
                    // Remove declarations that are re-defined again later.
                    //
                    // This could maybe result in unwanted behavior (because similar properties typically exist for
                    // backwards compatibility), but for signature purposes we can assume that the last declaration wins.
                    if (count($node->nodes) > 1) {
                        $seen = [];
                        for ($i = count($node->nodes) - 1; $i >= 0; $i--) {
                            $child = $node->nodes[$i];
                            if (!($child instanceof Declaration)) {
                                continue;
                            }
                            if ($child->value === null) {
                                continue;
                            }

                            if (isset($seen[$child->property])) {
                                array_splice($node->nodes, $i, 1);
                            }
                            $seen[$child->property] = true;
                        }
                    }

                    // Sort declarations alphabetically by property name
                    $node->nodes = V8Sort::sort($node->nodes, static function ($a, $b): int {
                        if (!($a instanceof Declaration)) {
                            return 0;
                        }
                        if (!($b instanceof Declaration)) {
                            return 0;
                        }
                        return LocaleCompare::compare($a->property, $b->property);
                    });
                } elseif ($node instanceof Declaration && $node->value !== null && $node->value !== '') {
                    // Leave CSS variables alone
                    if (strncmp($node->property, '--', 2) === 0) {
                        return null;
                    }

                    // Ensure hex colors are always lowercased
                    $node->value = (string) preg_replace_callback(
                        '/#(?:[a-f0-9]{8}|[a-f0-9]{6}|[a-f0-9]{4}|[a-f0-9]{3})/i',
                        static function (array $m): string {
                            return strtolower($m[0]);
                        },
                        $node->value
                    );
                }
                return null;
            },
        ]);

        return $ast;
    }

    /**
     * Resolve theme values to their inlined value.
     *
     * E.g.:
     *
     * `[color:var(--color-red-500)]` → `[color:oklch(63.7%_0.237_25.331)]`
     * `[color:oklch(63.7%_0.237_25.331)]` → `[color:oklch(63.7%_0.237_25.331)]`
     *
     * (see the long comment in canonicalize-candidates.ts)
     */
    private function resolveVariablesInValue(string $value, DesignSystem $designSystem): string
    {
        $changed = false;
        $valueAst = ValueParser::parse($value);

        $seen = [];
        Walk::walk($valueAst, static function (&$valueNode) use (&$changed, &$seen, $designSystem) {
            if ($valueNode['kind'] !== 'function') {
                return null;
            }
            if ($valueNode['value'] !== 'var') {
                return null;
            }

            // Resolve the underlying value of the variable
            if (count($valueNode['nodes']) !== 1 && count($valueNode['nodes']) < 3) {
                return null;
            }

            $variable = $valueNode['nodes'][0]['value'];

            // Drop the prefix from the variable name if it is present. The
            // internal variable doesn't have the prefix.
            $prefix = $designSystem->theme->prefix;
            if ($prefix !== null && $prefix !== '' && strncmp($variable, "--{$prefix}-", strlen($prefix) + 3) === 0) {
                $variable = (string) substr($variable, strlen($prefix) + 3);
            }
            $variableValue = $designSystem->resolveThemeValue($variable);
            // Prevent infinite recursion when the variable value contains the
            // variable itself.
            if (isset($seen[$variable])) {
                return null;
            }
            $seen[$variable] = true;
            if ($variableValue === null) {
                return null; // Couldn't resolve the variable
            }

            // Inject variable fallbacks when no fallback is present yet.
            //
            // A fallback could consist of multiple values.
            //
            // E.g.:
            //
            // ```
            // var(--font-sans, ui-sans-serif, system-ui, sans-serif, …)
            // ```
            // More than 1 argument means that a fallback is already present
            if (count($valueNode['nodes']) === 1) {
                // Inject the fallback value into the variable lookup
                $changed = true;
                foreach (ValueParser::parse(",{$variableValue}") as $n) {
                    $valueNode['nodes'][] = $n;
                }
            }

            // Replace known variable + inlined fallback value with the value
            // itself again
            // We need at least 3 arguments. The variable, the separator and a fallback value.
            if (count($valueNode['nodes']) >= 3) {
                $nodeAsString = ValueParser::toCss($valueNode['nodes']); // This could include more than just the variable
                $constructedValue = "{$valueNode['nodes'][0]['value']},{$variableValue}";
                if ($nodeAsString === $constructedValue) {
                    $changed = true;
                    return WalkAction::replace(ValueParser::parse($variableValue));
                }
            }

            return null;
        });

        // Replace the value with the new value
        if ($changed) {
            return ValueParser::toCss($valueAst);
        }
        return $value;
    }

    /**
     * createUtilityPropertiesCache: property => [value => true] for the utility (also fills the static utilities index).
     *
     * @return array<string,array<string,true>>
     */
    private function utilityProperties(CanonicalizeSignatureOptions $options, string $key): array
    {
        if (isset($options->utilityProperties[$key])) {
            return $options->utilityProperties[$key];
        }
        $designSystem = $this->ds;
        $local = [];
        $className = $key;

        $prefix = $designSystem->theme->prefix;
        if ($prefix !== null && $prefix !== '' && strncmp($className, $prefix, strlen($prefix)) !== 0) {
            $className = "{$prefix}:{$className}";
        }
        $parsed = $designSystem->parseCandidate($className);
        if (count($parsed) === 0) {
            return $options->utilityProperties[$key] = $local;
        }

        try {
            $nodes = [];
            foreach ($designSystem->compileAstNodes($parsed[0]) as $x) {
                $nodes[] = AstUtil::cloneAstNode($x['node']);
            }
            $nodes = $this->canonicalizeAst($nodes, $options);

            Walk::walk($nodes, static function ($node) use (&$local, $options, $className) {
                if ($node instanceof Declaration) {
                    $local[$node->property][(string) $node->value] = true;
                    $options->staticUtilities[$node->property][(string) $node->value][$className] = true;
                }
                return null;
            });
        } catch (\Throwable $e) {
            // Ignore errors, this could happen when we call a plugin with a value it didn't expect. But since plugins
            // are functions, we can't know ahead of time what it expects.
        }

        return $options->utilityProperties[$key] = $local;
    }

    /**
     * createPreComputedUtilitiesCache
     *
     * For all static utilities in the system, compute a lookup table that maps the utility signature to the utility
     * name. For all functional utilities, we can compute static-like utilities by essentially pre-computing the values
     * and modifiers. This is a bit slow, but also only has to happen once per design system.
     *
     * @return array<string,list<string>>
     */
    private function preComputedUtilities(CanonicalizeSignatureOptions $options): array
    {
        if ($options->preComputed !== null) {
            return $options->preComputed;
        }
        $lookup = [];

        // Right now all plugins are implemented using functions so they are a black
        // box. Let's use the `getClassList` and consider every known suggestion as a
        // static utility for now.
        foreach ($this->ds->getClassList() as [$className, $meta]) {
            $signature = $this->utilitySignature($options, $className);
            if (!is_string($signature)) {
                continue;
            }

            // Skip the utility if `-{utility}-0` has the same signature as
            // `{utility}-0` (its positive version). This will prefer positive values
            // over negative values.
            if ($className !== '' && $className[0] === '-' && self::endsWith($className, '-0')) {
                $positiveSignature = $this->utilitySignature($options, (string) substr($className, 1));
                if (is_string($positiveSignature) && $signature === $positiveSignature) {
                    continue;
                }
            }

            $lookup[$signature][] = $className;
            $this->utilityProperties($options, $className);

            foreach ($meta['modifiers'] as $modifier) {
                // Modifiers representing numbers can be computed and don't need to be
                // pre-computed. Doing the math and at the time of writing this, this
                // would save you 250k additionally pre-computed utilities...
                if (InferDataType::isValidSpacingMultiplier($modifier)) {
                    continue;
                }

                $classNameWithModifier = "{$className}/{$modifier}";
                $signature = $this->utilitySignature($options, $classNameWithModifier);
                if (!is_string($signature)) {
                    continue;
                }
                $lookup[$signature][] = $classNameWithModifier;
                $this->utilityProperties($options, $classNameWithModifier);
            }
        }

        return $options->preComputed = $lookup;
    }

    /**
     * createVariantSignatureCache
     *
     * Given a variant, compute a signature that represents the variant. The signature will be a normalised form of the
     * generated CSS for the variant, or a unique object if the variant is not valid. The class in the selector will be
     * replaced with `.x`.
     *
     * @return string|object
     */
    private function variantSignature(string $key)
    {
        if (array_key_exists($key, $this->variantSignatures)) {
            return $this->variantSignatures[$key];
        }
        $designSystem = $this->ds;
        try {
            $variant = $key;
            // Ensure the prefix is added to the utility if it is not already present.
            $prefix = $designSystem->theme->prefix;
            if ($prefix !== null && $prefix !== '' && strncmp($variant, $prefix, strlen($prefix)) !== 0) {
                $variant = "{$prefix}:{$variant}";
            }

            // Use `@apply` to normalize the selector to `.x`
            $ast = [AstUtil::styleRule('.x', [AstUtil::atRule('@apply', "{$variant}:flex")])];
            Apply::substituteAtApply($ast, $designSystem);

            // Canonicalize selectors to their minimal form
            Walk::walk($ast, static function ($node) {
                // At-rules
                if ($node instanceof AtRule && strpos($node->params, ' ') !== false) {
                    $node->params = str_replace(' ', '', $node->params);
                }

                // Style rules
                elseif ($node->kind() === 'rule') {
                    $selectorAst = SelectorParser::parse($node->selector);
                    $changed = false;
                    Walk::walk($selectorAst, static function (&$n) use (&$changed) {
                        // Assumption: when we have a list of selectors: `.foo, .bar` we want to mark this as changed because
                        // this will be re-printed as `.foo,.bar`.
                        //
                        // Similarly, when we receive a combinator like `.foo + .bar`, this will be printed as `.foo+.bar`.
                        //
                        // It could be that this was already optimal, but then this would be a no-op situation.
                        if ($n['kind'] === 'list' || $n['kind'] === 'combinator') {
                            $changed = true;
                        }

                        // Remove unnecessary `:is(…)` selectors
                        elseif ($n['kind'] === 'function' && $n['value'] === ':is') {
                            // A single selector inside of `:is(…)` can be replaced with the
                            // selector itself.
                            //
                            // E.g.: `:is(.foo)` → `.foo`
                            if (count($n['nodes']) === 1) {
                                $changed = true;
                                return WalkAction::replace($n['nodes']);
                            }

                            // A selector with the universal selector `*` followed by a pseudo
                            // class, can be replaced with the pseudo class itself.
                            elseif (
                                count($n['nodes']) === 2
                                && $n['nodes'][0]['kind'] === 'selector'
                                && $n['nodes'][0]['value'] === '*'
                                && $n['nodes'][1]['kind'] === 'selector'
                                && $n['nodes'][1]['value'] !== '' && $n['nodes'][1]['value'][0] === ':'
                            ) {
                                $changed = true;
                                return WalkAction::replace([$n['nodes'][1]]);
                            }
                        }

                        // Ensure `*` exists before pseudo selectors inside of `:not(…)`,
                        // `:where(…)`, …
                        //
                        // E.g.:
                        //
                        // `:not(:first-child)` → `:not(*:first-child)`
                        //
                        elseif (
                            $n['kind'] === 'function'
                            && $n['value'] !== '' && $n['value'][0] === ':'
                            && isset($n['nodes'][0])
                            && $n['nodes'][0]['kind'] === 'selector'
                            && $n['nodes'][0]['value'] !== '' && $n['nodes'][0]['value'][0] === ':'
                        ) {
                            $changed = true;
                            array_unshift($n['nodes'], ['kind' => 'selector', 'value' => '*']);
                        }

                        return null;
                    });

                    if ($changed) {
                        $node->selector = SelectorParser::toCss($selectorAst, true);
                    }
                }

                return null;
            });

            // Compute the final signature, by generating the CSS for the variant
            $signature = AstUtil::toCss($ast);
        } catch (\Throwable $e) {
            // A unique object is returned to ensure that 2 signatures resulting in
            // an error are not considered equal.
            $signature = new \stdClass();
        }

        return $this->variantSignatures[$key] = $signature;
    }

    /**
     * createPreComputedVariantsCache (built lazily here)
     *
     * @return array<string,list<string>>
     */
    private function preComputedVariants(): array
    {
        if ($this->preComputedVariants !== null) {
            return $this->preComputedVariants;
        }
        $lookup = [];

        // Actual static variants
        foreach ($this->ds->variants->entries() as $root => $variant) {
            if ($variant->kind === 'static') {
                $signature = $this->variantSignature((string) $root);
                if (!is_string($signature)) {
                    continue;
                }
                $lookup[$signature][] = (string) $root;
            }
        }

        return $this->preComputedVariants = $lookup;
    }

    /**
     * Turn off `@theme inline` such that `@theme` and `@theme inline` are considered the same (see the long comment
     * in canonicalize-candidates.ts): the INLINE option is stripped from every theme entry while `$cb` runs.
     *
     * @return mixed
     */
    private function temporarilyDisableThemeInline(callable $cb)
    {
        if (self::$themeValues === null) {
            self::$themeValues = new \ReflectionProperty(Theme::class, 'values');
        }
        /** @var array<string,ThemeEntry> $values */
        $values = self::$themeValues->getValue($this->ds->theme);

        // Track all values with the inline option set, so we can restore them later.
        $restorable = [];
        foreach ($values as $entry) {
            if ($entry->options & ThemeOptions::INLINE) {
                $restorable[] = $entry;
                $entry->options &= ~ThemeOptions::INLINE;
            }
        }

        try {
            // Run the callback with the `@theme inline` feature disabled
            return $cb();
        } finally {
            // Re-add the `inline` option, in case future lookups are done
            foreach ($restorable as $entry) {
                $entry->options |= ThemeOptions::INLINE;
            }
        }
    }

    /**
     * Generator that generates all combinations of the given list. Using a generator so we can stop early when we
     * found a suitable combination.
     *
     * NOTE:
     *
     * 1. Yield biggest combinations first
     * 2. Sets of size 1 and 0 are not yielded
     *
     * @param list<int> $arr
     * @return \Generator<int,list<int>>
     */
    private static function combinations(array $arr): \Generator
    {
        $n = count($arr);
        $limit = 1 << $n;

        for ($k = $n; $k >= 2; $k--) {
            $mask = (1 << $k) - 1;

            while ($mask < $limit) {
                $out = [];
                for ($i = 0; $i < $n; $i++) {
                    if (($mask >> $i) & 1) {
                        $out[] = $arr[$i];
                    }
                }
                yield $out;

                // Gosper's hack:
                // - https://programmingforinsomniacs.blogspot.com/2018/03/gospers-hack-explained.html
                // - https://rosettacode.org/wiki/Gosper%27s_hack
                //
                // We need to generate the next mask in lexicographical order.
                $carry = $mask & -$mask;
                $ripple = $mask + $carry;
                $mask = intdiv(($ripple ^ $mask) >> 2, $carry) | $ripple;
            }
        }
    }

    /**
     * `Set.prototype.intersection`: iterates the smaller set (`$a` when the sizes are equal), so the order of the
     * result matches.
     *
     * @param array<string,true> $a
     * @param array<string,true> $b
     * @return array<string,true>
     */
    private static function intersection(array $a, array $b): array
    {
        $result = [];
        if (count($a) <= count($b)) {
            foreach ($a as $k => $_) {
                if (isset($b[$k])) {
                    $result[$k] = true;
                }
            }
        } else {
            foreach ($b as $k => $_) {
                if (isset($a[$k])) {
                    $result[$k] = true;
                }
            }
        }
        return $result;
    }
}
