<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\DecodeArbitraryValue;
use Hyva\TwPhp\V4\Utils\IsValidArbitrary;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Port of the functions of `candidate.ts` (the data types live in Candidate, Variant, UtilityValue and
 * CandidateModifier).
 *
 * `parseCandidate` is a generator in TS; here it returns the list of everything the generator would yield.
 */
final class CandidateParser
{
    private const COLON = 0x3a;
    private const DASH = 0x2d;
    private const LOWER_A = 0x61;
    private const LOWER_Z = 0x7a;

    /** @var array<string,string> */
    private static $printArbitraryValueCache = [];
    /** @var array<string,string> */
    private static $simplifyArbitraryVariantCache = [];
    /** @var array<string,bool> */
    private static $isVarCache = [];

    public static function cloneCandidate(Candidate $candidate): Candidate
    {
        return clone $candidate;
    }

    public static function cloneVariant(Variant $variant): Variant
    {
        return clone $variant;
    }

    /** @return list<Candidate> */
    public static function parseCandidate(string $input, DesignSystem $designSystem): array
    {
        $out = [];

        // hover:focus:underline
        // ^^^^^ ^^^^^^           -> Variants
        //             ^^^^^^^^^  -> Base
        $rawVariants = Segment::segment($input, ':');

        // A prefix is a special variant used to prefix all utilities. When present,
        // all utilities must start with that variant which we will then remove from
        // the variant list so no other part of the codebase has to know about it.
        $prefix = $designSystem->theme->prefix;
        if ($prefix !== null && $prefix !== '') {
            if (count($rawVariants) === 1) {
                return $out;
            }
            if ($rawVariants[0] !== $prefix) {
                return $out;
            }

            array_shift($rawVariants);
        }

        $base = array_pop($rawVariants);

        /** @var list<Variant> $parsedCandidateVariants */
        $parsedCandidateVariants = [];

        for ($i = count($rawVariants) - 1; $i >= 0; --$i) {
            $parsedVariant = $designSystem->parseVariant($rawVariants[$i]);
            if ($parsedVariant === null) {
                return $out;
            }

            $parsedCandidateVariants[] = $parsedVariant;
        }

        $important = false;

        // Candidates that end with an exclamation mark are the important version with
        // higher specificity of the non-important candidate, e.g. `mx-4!`.
        if ($base !== '' && $base[strlen($base) - 1] === '!') {
            $important = true;
            $base = (string) substr($base, 0, -1);
        }

        // Legacy syntax with leading `!`, e.g. `!mx-4`.
        elseif ($base !== '' && $base[0] === '!') {
            $important = true;
            $base = (string) substr($base, 1);
        }

        // Check for an exact match of a static utility first as long as it does not
        // look like an arbitrary value.
        if ($designSystem->utilities->has($base, 'static') && strpos($base, '[') === false) {
            $c = new Candidate('static');
            $c->root = $base;
            $c->variants = $parsedCandidateVariants;
            $c->important = $important;
            $c->raw = $input;
            $out[] = $c;
        }

        // Figure out the new base and the modifier segment if present.
        //
        // bg-red-500/50
        // ^^^^^^^^^^    -> Base without modifier
        //            ^^ -> Modifier segment
        $segments = Segment::segment($base, '/');
        $baseWithoutModifier = $segments[0];
        $modifierSegment = $segments[1] ?? null;
        $additionalModifier = $segments[2] ?? null;

        // If there's more than one modifier, the utility is invalid.
        //
        // E.g.: `bg-red-500/50/50`
        if ($additionalModifier !== null && $additionalModifier !== '') {
            return $out;
        }

        $parsedModifier = $modifierSegment === null ? null : self::parseModifier($modifierSegment);

        // Empty arbitrary values are invalid. E.g.: `[color:red]/[]` or `[color:red]/()`.
        if ($modifierSegment !== null && $parsedModifier === null) {
            return $out;
        }

        // Arbitrary properties
        if ($baseWithoutModifier !== '' && $baseWithoutModifier[0] === '[') {
            // Arbitrary properties should end with a `]`.
            if ($baseWithoutModifier[strlen($baseWithoutModifier) - 1] !== ']') {
                return $out;
            }

            // The property part of the arbitrary property can only start with a-z
            // lowercase or a dash `-` in case of vendor prefixes such as `-webkit-`
            // or `-moz-`.
            //
            // Otherwise, it is an invalid candidate, and skip continue parsing.
            $charCode = strlen($baseWithoutModifier) > 1 ? ord($baseWithoutModifier[1]) : -1;
            if ($charCode !== self::DASH && !($charCode >= self::LOWER_A && $charCode <= self::LOWER_Z)) {
                return $out;
            }

            $baseWithoutModifier = (string) substr($baseWithoutModifier, 1, -1);

            // Arbitrary properties consist of a property and a value separated by a
            // `:`. If the `:` cannot be found, then it is an invalid candidate, and we
            // can skip continue parsing.
            //
            // Since the property and the value should be separated by a `:`, we can
            // also verify that the colon is not the first or last character in the
            // candidate, because that would make it invalid as well.
            $idx = strpos($baseWithoutModifier, ':');
            if ($idx === false || $idx === 0 || $idx === strlen($baseWithoutModifier) - 1) {
                return $out;
            }

            $property = (string) substr($baseWithoutModifier, 0, $idx);
            $value = DecodeArbitraryValue::decodeArbitraryValue((string) substr($baseWithoutModifier, $idx + 1));

            // Values can't contain `;` or `}` characters at the top-level.
            if (!IsValidArbitrary::isValidArbitrary($value)) {
                return $out;
            }

            $c = new Candidate('arbitrary');
            $c->property = $property;
            $c->value = $value;
            $c->modifier = $parsedModifier;
            $c->variants = $parsedCandidateVariants;
            $c->important = $important;
            $c->raw = $input;
            $out[] = $c;

            return $out;
        }

        // The different "versions" of a candidate that are utilities
        // e.g. `['bg', 'red-500']` and `['bg-red', '500']`
        $baseLen = strlen($baseWithoutModifier);
        $lastChar = $baseLen > 0 ? $baseWithoutModifier[$baseLen - 1] : '';

        // If the base of the utility ends with a `]`, then we know it's an arbitrary
        // value. This also means that everything before the `[…]` part should be the
        // root of the utility.
        //
        // bg-[#0088cc]
        // ^^           -> Root
        //    ^^^^^^^^^ -> Arbitrary value
        if ($lastChar === ']') {
            $idx = strpos($baseWithoutModifier, '-[');
            if ($idx === false) {
                return $out;
            }

            $root = (string) substr($baseWithoutModifier, 0, $idx);

            // The root of the utility should exist as-is in the utilities map. If not,
            // it's an invalid utility and we can skip continue parsing.
            if (!$designSystem->utilities->has($root, 'functional')) {
                return $out;
            }

            $value = (string) substr($baseWithoutModifier, $idx + 1);

            $roots = [[$root, $value]];
        }

        // If the base of the utility ends with a `)`, then we know it's an arbitrary
        // value that encapsulates a CSS variable. This also means that everything
        // before the `(…)` part should be the root of the utility.
        //
        // bg-(--my-var)
        // ^^            -> Root
        //    ^^^^^^^^^^ -> Arbitrary value
        elseif ($lastChar === ')') {
            $idx = strpos($baseWithoutModifier, '-(');
            if ($idx === false) {
                return $out;
            }

            $root = (string) substr($baseWithoutModifier, 0, $idx);

            // The root of the utility should exist as-is in the utilities map. If not,
            // it's an invalid utility and we can skip continue parsing.
            if (!$designSystem->utilities->has($root, 'functional')) {
                return $out;
            }

            $value = (string) substr($baseWithoutModifier, $idx + 2, -1);

            $parts = Segment::segment($value, ':');

            $dataType = null;
            if (count($parts) === 2) {
                $dataType = $parts[0];
                $value = $parts[1];
            }

            // An arbitrary value with `(…)` should always start with `--` since it
            // represents a CSS variable.
            if (strlen($value) < 2 || $value[0] !== '-' || $value[1] !== '-') {
                return $out;
            }

            // Values can't contain `;` or `}` characters at the top-level.
            if (!IsValidArbitrary::isValidArbitrary($value)) {
                return $out;
            }

            $roots = [[$root, $dataType === null ? "[var({$value})]" : "[{$dataType}:var({$value})]"]];
        }

        // Not an arbitrary value
        else {
            $roots = self::findRoots($baseWithoutModifier, static function (string $root) use ($designSystem): bool {
                return $designSystem->utilities->has($root, 'functional');
            });
        }

        foreach ($roots as [$root, $value]) {
            $candidate = new Candidate('functional');
            $candidate->root = $root;
            $candidate->modifier = $parsedModifier;
            $candidate->value = null;
            $candidate->variants = $parsedCandidateVariants;
            $candidate->important = $important;
            $candidate->raw = $input;

            if ($value === null) {
                $out[] = $candidate;
                continue;
            }

            $startArbitraryIdx = strpos($value, '[');
            $valueIsArbitrary = $startArbitraryIdx !== false;

            if ($valueIsArbitrary) {
                // Arbitrary values must end with a `]`.
                if ($value[strlen($value) - 1] !== ']') {
                    return $out;
                }

                $arbitraryValue = DecodeArbitraryValue::decodeArbitraryValue((string) substr($value, $startArbitraryIdx + 1, -1));

                // Values can't contain `;` or `}` characters at the top-level.
                if (!IsValidArbitrary::isValidArbitrary($arbitraryValue)) {
                    continue;
                }

                // Extract an explicit typehint if present, e.g. `bg-[color:var(--my-var)])`
                $typehint = null;
                for ($i = 0, $n = strlen($arbitraryValue); $i < $n; $i++) {
                    $code = ord($arbitraryValue[$i]);

                    // If we hit a ":", we're at the end of a typehint.
                    if ($code === self::COLON) {
                        $typehint = (string) substr($arbitraryValue, 0, $i);
                        $arbitraryValue = (string) substr($arbitraryValue, $i + 1);
                        break;
                    }

                    // Keep iterating as long as we've only seen valid typehint characters.
                    if ($code === self::DASH || ($code >= self::LOWER_A && $code <= self::LOWER_Z)) {
                        continue;
                    }

                    // If we see any other character, there's no typehint so break early.
                    break;
                }

                // Empty arbitrary values are invalid. E.g.: `p-[]`
                if ($arbitraryValue === '' || JsString::trim($arbitraryValue) === '') {
                    continue;
                }

                if ($typehint === '') {
                    continue;
                }

                $candidate->value = UtilityValue::arbitrary($arbitraryValue, $typehint === null || $typehint === '' ? null : $typehint);
            } else {
                // Some utilities support fractions as values, e.g. `w-1/2`. Since it's
                // ambiguous whether the slash signals a modifier or not, we store the
                // fraction separately in case the utility matcher is interested in it.
                $fraction = $modifierSegment === null || ($candidate->modifier !== null && $candidate->modifier->kind === 'arbitrary')
                    ? null
                    : "{$value}/{$modifierSegment}";

                if (!self::isValidNamedValue($value)) {
                    continue;
                }

                $candidate->value = UtilityValue::named($value, $fraction);
            }

            $out[] = $candidate;
        }

        return $out;
    }

    public static function parseModifier(string $modifier): ?CandidateModifier
    {
        $len = strlen($modifier);
        $first = $len > 0 ? $modifier[0] : '';
        $last = $len > 0 ? $modifier[$len - 1] : '';

        if ($first === '[' && $last === ']') {
            $arbitraryValue = DecodeArbitraryValue::decodeArbitraryValue((string) substr($modifier, 1, -1));

            // Values can't contain `;` or `}` characters at the top-level.
            if (!IsValidArbitrary::isValidArbitrary($arbitraryValue)) {
                return null;
            }

            // Empty arbitrary values are invalid. E.g.: `data-[]:`
            if ($arbitraryValue === '' || JsString::trim($arbitraryValue) === '') {
                return null;
            }

            return new CandidateModifier('arbitrary', $arbitraryValue);
        }

        if ($first === '(' && $last === ')') {
            // Drop the `(` and `)` characters
            $modifier = (string) substr($modifier, 1, -1);

            // A modifier with `(…)` should always start with `--` since it
            // represents a CSS variable.
            if (strlen($modifier) < 2 || $modifier[0] !== '-' || $modifier[1] !== '-') {
                return null;
            }

            // Values can't contain `;` or `}` characters at the top-level.
            if (!IsValidArbitrary::isValidArbitrary($modifier)) {
                return null;
            }

            // Wrap the value in `var(…)` to ensure that it is a valid CSS variable.
            $modifier = "var({$modifier})";

            $arbitraryValue = DecodeArbitraryValue::decodeArbitraryValue($modifier);

            return new CandidateModifier('arbitrary', $arbitraryValue);
        }

        if (!self::isValidNamedValue($modifier)) {
            return null;
        }

        return new CandidateModifier('named', $modifier);
    }

    /** `IS_VALID_NAMED_VALUE` (`/^[a-zA-Z0-9_.%-]+$/`): characters a named utility value, modifier or variant value may have. */
    private static function isValidNamedValue(string $value): bool
    {
        return preg_match('/^[a-zA-Z0-9_.%-]+$/D', $value) === 1;
    }

    public static function parseVariant(string $variant, DesignSystem $designSystem): ?Variant
    {
        $vlen = strlen($variant);

        // Arbitrary variants
        if ($vlen > 0 && $variant[0] === '[' && $variant[$vlen - 1] === ']') {
            // Arbitrary variants containing at-rules with other selectors are deprecated.
            if ($vlen > 1 && $variant[1] === '@' && strpos($variant, '&') !== false) {
                return null;
            }

            $selector = DecodeArbitraryValue::decodeArbitraryValue((string) substr($variant, 1, -1));

            // Values can't contain `;` or `}` characters at the top-level.
            if (!IsValidArbitrary::isValidArbitrary($selector)) {
                return null;
            }

            // Empty arbitrary values are invalid. E.g.: `[]:`
            if ($selector === '' || JsString::trim($selector) === '') {
                return null;
            }

            $s0 = $selector[0];
            $relative = $s0 === '>' || $s0 === '+' || $s0 === '~';

            // Ensure `&` is always present by wrapping the selector in `&:is(…)`,
            // unless it's a relative selector like `> img`.
            if (!$relative && $s0 !== '@' && strpos($selector, '&') === false) {
                $selector = "&:is({$selector})";
            }

            return Variant::arbitrary($selector, $relative);
        }

        // Static, functional and compound variants

        // group-hover/group-name
        // ^^^^^^^^^^^            -> Variant without modifier
        //             ^^^^^^^^^^ -> Modifier
        $segments = Segment::segment($variant, '/');
        $variantWithoutModifier = $segments[0];
        $modifier = $segments[1] ?? null;
        $additionalModifier = $segments[2] ?? null;

        // If there's more than one modifier, the variant is invalid.
        //
        // E.g.: `group-hover/foo/bar`
        if ($additionalModifier !== null && $additionalModifier !== '') {
            return null;
        }

        $roots = self::findRoots($variantWithoutModifier, static function (string $root) use ($designSystem): bool {
            return $designSystem->variants->has($root);
        });

        foreach ($roots as [$root, $value]) {
            switch ($designSystem->variants->kind($root)) {
                case 'static':
                    // Static variants do not have a value
                    if ($value !== null) {
                        return null;
                    }

                    // Static variants do not have a modifier
                    if ($modifier !== null) {
                        return null;
                    }

                    return Variant::static($root);

                case 'functional':
                    $parsedModifier = $modifier === null ? null : self::parseModifier($modifier);
                    // Empty arbitrary values are invalid. E.g.: `@max-md/[]:` or `@max-md/():`
                    if ($modifier !== null && $parsedModifier === null) {
                        return null;
                    }

                    if ($value === null) {
                        return Variant::functional($root, null, $parsedModifier);
                    }

                    $valueLast = $value !== '' ? $value[strlen($value) - 1] : '';

                    if ($valueLast === ']') {
                        // Discard values like `foo-[#bar]`
                        if ($value[0] !== '[') {
                            continue 2;
                        }

                        $arbitraryValue = DecodeArbitraryValue::decodeArbitraryValue((string) substr($value, 1, -1));

                        // Values can't contain `;` or `}` characters at the top-level.
                        if (!IsValidArbitrary::isValidArbitrary($arbitraryValue)) {
                            return null;
                        }

                        // Empty arbitrary values are invalid. E.g.: `data-[]:`
                        if ($arbitraryValue === '' || JsString::trim($arbitraryValue) === '') {
                            return null;
                        }

                        return Variant::functional($root, UtilityValue::variantArbitrary($arbitraryValue), $parsedModifier);
                    }

                    if ($valueLast === ')') {
                        // Discard values like `foo-(--bar)`
                        if ($value[0] !== '(') {
                            continue 2;
                        }

                        $arbitraryValue = DecodeArbitraryValue::decodeArbitraryValue((string) substr($value, 1, -1));

                        // Values can't contain `;` or `}` characters at the top-level.
                        if (!IsValidArbitrary::isValidArbitrary($arbitraryValue)) {
                            return null;
                        }

                        // Empty arbitrary values are invalid. E.g.: `data-():`
                        if ($arbitraryValue === '' || JsString::trim($arbitraryValue) === '') {
                            return null;
                        }

                        // Arbitrary values must start with `--` since it represents a CSS variable.
                        if (strlen($arbitraryValue) < 2 || $arbitraryValue[0] !== '-' || $arbitraryValue[1] !== '-') {
                            return null;
                        }

                        return Variant::functional($root, UtilityValue::variantArbitrary("var({$arbitraryValue})"), $parsedModifier);
                    }

                    if (!self::isValidNamedValue($value)) {
                        continue 2;
                    }

                    return Variant::functional($root, UtilityValue::variantNamed($value), $parsedModifier);

                case 'compound':
                    if ($value === null) {
                        return null;
                    }

                    // Forward the modifier of the compound variants to its subVariant.
                    // This allows for `not-group-hover/name:flex` to work.
                    if ($modifier !== null && $modifier !== '' && ($root === 'not' || $root === 'has' || $root === 'in')) {
                        $value = "{$value}/{$modifier}";
                        $modifier = null;
                    }

                    $subVariant = $designSystem->parseVariant($value);
                    if ($subVariant === null) {
                        return null;
                    }

                    // These two variants must be compatible when compounded
                    if (!$designSystem->variants->compoundsWith($root, $subVariant)) {
                        return null;
                    }

                    $parsedModifier = $modifier === null ? null : self::parseModifier($modifier);
                    // Empty arbitrary values are invalid. E.g.: `group-focus/[]:` or `group-focus/():`
                    if ($modifier !== null && $parsedModifier === null) {
                        return null;
                    }

                    return Variant::compound($root, $parsedModifier, $subVariant);
            }
        }

        return null;
    }

    /**
     * Port of the `findRoots` generator: yields `[root, value|null]` pairs.
     *
     * @param callable(string):bool $exists
     * @return \Generator<int,array{0:string,1:string|null}>
     */
    public static function findRoots(string $input, callable $exists): \Generator
    {
        // If there is an exact match, then that's the root.
        if ($exists($input)) {
            yield [$input, null];
        }

        // Otherwise test every permutation of the input by iteratively removing
        // everything after the last dash.
        $idx = strrpos($input, '-');
        $idx = $idx === false ? -1 : $idx;

        // `bg-red-500` -> No match
        // `bg-red`     -> No match
        // `bg`         -> Match
        while ($idx > 0) {
            $maybeRoot = (string) substr($input, 0, $idx);

            if ($exists($maybeRoot)) {
                $root = [$maybeRoot, (string) substr($input, $idx + 1)];

                // If the leftover value is an empty string, it means that the value is an
                // invalid named value, e.g.: `bg-`. This makes the candidate invalid and we
                // can skip any further parsing.
                if ($root[1] === '') {
                    break;
                }

                // Edge case: `@-…` is not valid as a variant or a utility so we want to
                // skip if an `@` is followed by a `-`. Otherwise `@-2xl:flex` and
                // `@-2xl:flex` would be considered the same.
                if ($root[0] === '@' && $exists('@') && $input[$idx] === '-') {
                    break;
                }

                yield $root;
            }

            // lastIndexOf('-', idx - 1): search backwards from idx - 1
            $idx = $idx - 1 < 0 ? -1 : self::lastIndexOfFrom($input, '-', $idx - 1);
        }

        // Try '@' variant after permutations. This allows things like `@max` of `@max-foo-bar`
        // to match before looking for `@`.
        if ($input !== '' && $input[0] === '@' && $exists('@')) {
            yield ['@', (string) substr($input, 1)];
        }
    }

    /** `input.lastIndexOf(needle, from)` for a single byte needle and `from >= 0`; -1 when not found. */
    private static function lastIndexOfFrom(string $input, string $needle, int $from): int
    {
        // strrpos with a negative offset stops the search that many bytes from the end: the match may start at `from`
        $r = strrpos($input, $needle, $from - strlen($input));
        return $r === false ? -1 : $r;
    }

    public static function printCandidate(DesignSystem $designSystem, Candidate $candidate): string
    {
        $parts = [];

        foreach ($candidate->variants as $variant) {
            array_unshift($parts, self::printVariant($variant));
        }

        // Handle prefix
        $prefix = $designSystem->theme->prefix;
        if ($prefix !== null && $prefix !== '') {
            array_unshift($parts, $prefix);
        }

        $base = '';

        // Handle static
        if ($candidate->kind === 'static') {
            $base .= $candidate->root;
        }

        // Handle functional
        if ($candidate->kind === 'functional') {
            $base .= $candidate->root;

            $v = $candidate->value;
            if ($v !== null) {
                if ($v->kind === 'arbitrary') {
                    $isVarValue = self::isVar($v->value);
                    $value = $isVarValue ? (string) substr($v->value, 4, -1) : $v->value;
                    [$open, $close] = $isVarValue ? ['(', ')'] : ['[', ']'];

                    if ($v->dataType !== null && $v->dataType !== '') {
                        $base .= "-{$open}{$v->dataType}:" . self::printArbitraryValue($value) . $close;
                    } else {
                        $base .= "-{$open}" . self::printArbitraryValue($value) . $close;
                    }
                } elseif ($v->kind === 'named') {
                    $base .= "-{$v->value}";
                }
            }
        }

        // Handle arbitrary
        if ($candidate->kind === 'arbitrary') {
            $base .= "[{$candidate->property}:" . self::printArbitraryValue((string) $candidate->value) . ']';
        }

        // Handle modifier
        if ($candidate->kind === 'arbitrary' || $candidate->kind === 'functional') {
            $base .= self::printModifier($candidate->modifier);
        }

        // Handle important
        if ($candidate->important) {
            $base .= '!';
        }

        $parts[] = $base;

        return implode(':', $parts);
    }

    public static function printModifier(?CandidateModifier $modifier): string
    {
        if ($modifier === null) {
            return '';
        }

        $isVarValue = self::isVar($modifier->value);
        $value = $isVarValue ? (string) substr($modifier->value, 4, -1) : $modifier->value;
        [$open, $close] = $isVarValue ? ['(', ')'] : ['[', ']'];

        if ($modifier->kind === 'arbitrary') {
            return "/{$open}" . self::printArbitraryValue($value) . $close;
        }
        return "/{$modifier->value}";
    }

    public static function printVariant(Variant $variant): string
    {
        // Handle static variants
        if ($variant->kind === 'static') {
            return (string) $variant->root;
        }

        // Handle arbitrary variants
        if ($variant->kind === 'arbitrary') {
            return '[' . self::printArbitraryValue(self::simplifyArbitraryVariant((string) $variant->selector)) . ']';
        }

        $base = '';

        // Handle functional variants
        if ($variant->kind === 'functional') {
            $base .= $variant->root;
            // `@` is a special case for functional variants. We want to print: `@lg`
            // instead of `@-lg`
            $hasDash = $variant->root !== '@';
            $v = $variant->value;
            if ($v !== null) {
                if ($v->kind === 'arbitrary') {
                    $isVarValue = self::isVar($v->value);
                    $value = $isVarValue ? (string) substr($v->value, 4, -1) : $v->value;
                    [$open, $close] = $isVarValue ? ['(', ')'] : ['[', ']'];

                    $base .= ($hasDash ? '-' : '') . $open . self::printArbitraryValue($value) . $close;
                } elseif ($v->kind === 'named') {
                    $base .= ($hasDash ? '-' : '') . $v->value;
                }
            }
        }

        // Handle compound variants
        if ($variant->kind === 'compound') {
            $base .= $variant->root;
            $base .= '-';
            $base .= self::printVariant($variant->variant);
        }

        // Handle modifiers
        if ($variant->kind === 'functional' || $variant->kind === 'compound') {
            $base .= self::printModifier($variant->modifier);
        }

        return $base;
    }

    public static function printArbitraryValue(string $input): string
    {
        if (isset(self::$printArbitraryValueCache[$input])) {
            return self::$printArbitraryValueCache[$input];
        }

        $ast = ValueParser::parse($input);

        // Equivalent of the two `walk`s in TS (collect the nodes to drop, then drop them): nodes are plain arrays here
        self::normalizeWhitespace($ast);

        self::recursivelyEscapeUnderscores($ast);

        return self::$printArbitraryValueCache[$input] = ValueParser::toCss($ast);
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     */
    private static function normalizeWhitespace(array &$nodes): void
    {
        static $symbols = ['~' => true, '>' => true, '+' => true, '-' => true, '*' => true, '/' => true];

        $count = count($nodes);
        $drop = [];

        foreach ($nodes as $idx => $node) {
            $kind = $node['kind'];
            $value = $node['value'];

            // Handle operators (e.g.: inside of `calc(…)`)
            if ($kind === 'word' && isset($symbols[$value])) {
                // a + b: previous (whitespace) and next (whitespace) must be single spaces
                $previous = $idx > 0 ? $nodes[$idx - 1] : null;
                if ($previous === null || $previous['kind'] !== 'separator' || $previous['value'] !== ' ') {
                    continue;
                }

                $next = $idx + 1 < $count ? $nodes[$idx + 1] : null;
                if ($next === null || $next['kind'] !== 'separator' || $next['value'] !== ' ') {
                    continue;
                }

                // Keep the spaces when another symbol sits next to this one
                $previousPrevious = $idx > 1 ? $nodes[$idx - 2] : null;
                if ($previousPrevious !== null && isset($symbols[$previousPrevious['value']])) {
                    continue;
                }

                $nextNext = $idx + 2 < $count ? $nodes[$idx + 2] : null;
                if ($nextNext !== null && isset($symbols[$nextNext['value']])) {
                    continue;
                }

                $drop[$idx - 1] = true;
                $drop[$idx + 1] = true;
            }

            // Leading and trailing whitespace
            elseif ($kind === 'separator' && $value !== '' && JsString::trim($value) === '') {
                if ($idx === 0 || $idx === $count - 1) {
                    $drop[$idx] = true;
                }
            }

            // Whitespace around `,` separators can be removed.
            // E.g.: `min(1px , 2px)` -> `min(1px,2px)`
            elseif ($kind === 'separator' && JsString::trim($value) === ',') {
                $nodes[$idx]['value'] = ',';
            }

            // Wrap custom functions starting with `--` in parentheses if preceded by a symbol.
            // E.g.: `calc(100%---spacing(2))` → `calc(100%-(--spacing(2)))`
            elseif ($kind === 'function' && strncmp($value, '--', 2) === 0) {
                // The first argument needs no wrapping: `--spacing(…)`
                if ($idx > 0) {
                    $previous = $nodes[$idx - 1];

                    // Separated by a `,` it is readable enough: `min(100%,--spacing(2))`
                    if (!($previous['kind'] === 'separator' && $previous['value'] === ',')) {
                        // Part of a bigger list, no special symbols used: `inset_0px_1px_--theme(…)`
                        $previousPrevious = $idx > 1 ? $nodes[$idx - 2] : null;
                        if ($previousPrevious === null || isset($symbols[$previousPrevious['value']])) {
                            // `ReplaceSkip`: the wrapped function's arguments are not visited
                            $nodes[$idx] = ['kind' => 'function', 'value' => '', 'nodes' => [$node]];
                            continue;
                        }
                    }
                }
            }

            if ($kind === 'function') {
                self::normalizeWhitespace($nodes[$idx]['nodes']);
            }
        }

        if ($drop !== []) {
            $kept = [];
            foreach ($nodes as $idx => $node) {
                if (!isset($drop[$idx])) {
                    $kept[] = $node;
                }
            }
            $nodes = $kept;
        }
    }

    private static function simplifyArbitraryVariant(string $input): string
    {
        if (isset(self::$simplifyArbitraryVariantCache[$input])) {
            return self::$simplifyArbitraryVariantCache[$input];
        }

        $ast = ValueParser::parse($input);

        // &:is(…)
        if (
            count($ast) === 3
            // &
            && $ast[0]['kind'] === 'word'
            && $ast[0]['value'] === '&'
            // :
            && $ast[1]['kind'] === 'separator'
            && $ast[1]['value'] === ':'
            // is(…)
            && $ast[2]['kind'] === 'function'
            && $ast[2]['value'] === 'is'
        ) {
            return self::$simplifyArbitraryVariantCache[$input] = ValueParser::toCss($ast[2]['nodes']);
        }

        return self::$simplifyArbitraryVariantCache[$input] = $input;
    }

    /** @param array<int,array<string,mixed>> $ast */
    private static function recursivelyEscapeUnderscores(array &$ast): void
    {
        foreach ($ast as $i => $node) {
            switch ($node['kind']) {
                case 'function':
                    $value = $node['value'];
                    if ($value === 'url' || self::endsWith($value, '_url')) {
                        // Don't decode underscores in url() but do decode the function name
                        $ast[$i]['value'] = self::escapeUnderscore($value);
                        break;
                    }

                    if ($value === 'var' || self::endsWith($value, '_var') || $value === 'theme' || self::endsWith($value, '_theme')) {
                        $ast[$i]['value'] = self::escapeUnderscore($value);
                        self::recursivelyEscapeUnderscores($ast[$i]['nodes']);
                        break;
                    }

                    $ast[$i]['value'] = self::escapeUnderscore($value);
                    self::recursivelyEscapeUnderscores($ast[$i]['nodes']);
                    break;

                case 'separator':
                    $ast[$i]['value'] = self::escapeUnderscore($node['value']);
                    break;

                case 'word':
                    // Dashed idents and variables `var(--my-var)` and `--my-var` should not
                    // have underscores escaped
                    $v = $node['value'];
                    if (strlen($v) < 2 || $v[0] !== '-' || $v[1] !== '-') {
                        $ast[$i]['value'] = self::escapeUnderscore($v);
                    }
                    break;

                default:
                    throw new \Exception('Unexpected value: ' . json_encode($node));
            }
        }
    }

    private static function endsWith(string $s, string $suffix): bool
    {
        return substr($s, -strlen($suffix)) === $suffix;
    }

    private static function escapeUnderscore(string $value): string
    {
        // Escape underscores to keep them as-is, then replace spaces with underscores
        return str_replace(' ', '_', str_replace('_', '\\_', $value));
    }

    private static function isVar(string $value): bool
    {
        if (isset(self::$isVarCache[$value])) {
            return self::$isVarCache[$value];
        }
        $ast = ValueParser::parse($value);
        return self::$isVarCache[$value] = count($ast) === 1 && $ast[0]['kind'] === 'function' && $ast[0]['value'] === 'var';
    }
}
