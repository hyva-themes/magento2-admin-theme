<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use SplObjectStorage;

/**
 * Port of design-system.ts: the theme, the utilities and the variants plus the per-design-system caches.
 * Build one with {@see DesignSystem::build()}.
 */
final class DesignSystem
{
    /** @var Theme */
    public $theme;
    /** @var Utilities */
    public $utilities;
    /** @var Variants */
    public $variants;
    /** @var array<string,true> */
    public $invalidCandidates = [];
    /** @var bool whether to mark utility declarations as !important */
    public $important = false;
    /** @var array{0:mixed,1:int,2:int}|null source location of the `@tailwind utilities` node (nodes of IntelliSense output carry it) */
    public $utilitiesSrc = null;
    /** @var array<string,mixed> general purpose storage (symbol keys in TS) */
    public $storage = [];

    /** @var array<string,list<Candidate>> */
    private $parsedCandidates = [];
    /** @var array<string,Variant|null> */
    private $parsedVariants = [];
    /** @var array<int,SplObjectStorage> flags => (Candidate => compiled nodes) */
    private $compiledAstNodes = [];
    /** @var array<string,true> */
    private $trackedVariables = [];

    public function __construct(Theme $theme)
    {
        $this->theme = $theme;
        $this->utilities = new Utilities();
        $this->variants = new Variants();
    }

    public static function build(Theme $theme): self
    {
        $ds = new self($theme);
        $ds->utilities = CreateUtilities::createUtilities($theme);
        $ds->variants = CreateVariants::createVariants($theme);
        return $ds;
    }

    /** @return list<Candidate> */
    public function parseCandidate(string $candidate): array
    {
        if (!isset($this->parsedCandidates[$candidate])) {
            $this->parsedCandidates[$candidate] = CandidateParser::parseCandidate($candidate, $this);
        }
        return $this->parsedCandidates[$candidate];
    }

    public function parseVariant(string $variant): ?Variant
    {
        if (!array_key_exists($variant, $this->parsedVariants)) {
            $this->parsedVariants[$variant] = CandidateParser::parseVariant($variant, $this);
        }
        return $this->parsedVariants[$variant];
    }

    /**
     * @return list<array{node:\Hyva\TwPhp\V4\Ast\Node,propertySort:array{order:list<int>,count:int}}>
     */
    public function compileAstNodes(Candidate $candidate, int $flags = CompileAstFlags::RESPECT_IMPORTANT): array
    {
        $byCandidate = $this->compiledAstNodes[$flags] ?? null;
        if ($byCandidate === null) {
            $byCandidate = $this->compiledAstNodes[$flags] = new SplObjectStorage();
        }
        if (isset($byCandidate[$candidate])) {
            return $byCandidate[$candidate];
        }
        $ast = Compile::compileAstNodes($candidate, $this, $flags);
        try {
            // Arbitrary values (`text-[theme(--color-red-500)]`) and arbitrary properties
            // (`[--my-var:theme(--color-red-500)]`) can contain function calls that were not in the source CSS.
            $nodes = array_map(static function (array $e) {
                return $e['node'];
            }, $ast);
            CssFunctions::substituteFunctions($nodes, $this);
            // JS plugins might contain an `@variant` inside a generated utility
            CreateVariants::substituteAtVariant($nodes, $this);
        } catch (\Throwable $e) {
            // an invalid `theme()` call (bad usage, arguments, or a missing theme key)
            $ast = [];
        }
        $byCandidate[$candidate] = $ast;
        return $ast;
    }

    public function printCandidate(Candidate $candidate): string
    {
        return CandidateParser::printCandidate($this, $candidate);
    }

    public function printVariant(Variant $variant): string
    {
        return CandidateParser::printVariant($variant);
    }

    /** @return SplObjectStorage<Variant,int> */
    public function getVariantOrder(): SplObjectStorage
    {
        $variants = [];
        foreach ($this->parsedVariants as $v) {
            $variants[] = $v;
        }
        $variants = \Hyva\TwPhp\Util\V8Sort::sort($variants, function ($a, $z) {
            return $this->variants->compare($a, $z);
        });

        $order = new SplObjectStorage();
        $prev = null;
        $index = 0;
        foreach ($variants as $variant) {
            if ($variant === null) {
                continue;
            }
            // this variant is not the same order as the previous one: it goes into a new group
            if ($prev !== null && $this->variants->compare($prev, $variant) !== 0) {
                $index++;
            }
            $order[$variant] = $index;
            $prev = $variant;
        }
        return $order;
    }

    /**
     * Replaces {@see resolveThemeValue()} (the compat layer overrides it with a dot-notation and JS-config aware
     * version, like `designSystem.resolveThemeValue = …` in apply-compat-hooks.ts).
     *
     * @var callable(string,bool):?string|null
     */
    public $resolveThemeValueHook = null;

    public function resolveThemeValue(string $path, bool $forceInline = true): ?string
    {
        if ($this->resolveThemeValueHook !== null) {
            return ($this->resolveThemeValueHook)($path, $forceInline);
        }
        return $this->resolveThemeVariableValue($path, $forceInline);
    }

    /** The built-in `resolveThemeValue`: resolves theme variables (`--color-red-500`) only. */
    public function resolveThemeVariableValue(string $path, bool $forceInline = true): ?string
    {
        // extract an eventual modifier from the path: "--color-red-500 / 50%" -> "50%"
        $lastSlash = strrpos($path, '/');
        $modifier = null;
        if ($lastSlash !== false) {
            $modifier = trim(substr($path, $lastSlash + 1));
            $path = trim(substr($path, 0, $lastSlash));
        }

        $themeValue = $this->theme->resolve(null, [$path], $forceInline ? ThemeOptions::INLINE : ThemeOptions::NONE);

        if ($modifier !== null && $modifier !== '' && $themeValue !== null) {
            return UtilityHelpers::withAlpha($themeValue, $modifier);
        }
        return $themeValue;
    }

    public function trackUsedVariables(string $raw): void
    {
        if (isset($this->trackedVariables[$raw])) {
            return;
        }
        $this->trackedVariables[$raw] = true;
        foreach (Utils\Variables::extractUsedVariables($raw) as $variable) {
            $this->theme->markUsedVariable($variable);
        }
    }

    /** @return list<array<string,mixed>> */
    public function getClassOrder(array $classes): array
    {
        return Sort::getClassOrder($this, $classes);
    }

    public function getClassList(): array
    {
        return Intellisense::getClassList($this);
    }

    public function getVariants(): array
    {
        return Intellisense::getVariants($this);
    }

    /**
     * `candidatesToAst`: the optimized AST of each class (an empty list for an invalid class).
     *
     * @param list<string> $classes
     * @return list<list<\Hyva\TwPhp\V4\Ast\Node>>
     */
    public function candidatesToAst(array $classes): array
    {
        $result = [];
        foreach ($classes as $className) {
            $wasValid = true;
            $compiled = Compile::compileCandidates([$className], $this, [
                'onInvalidCandidate' => static function () use (&$wasValid): void {
                    $wasValid = false;
                },
            ]);
            $astNodes = $compiled['astNodes'];

            if ($this->utilitiesSrc !== null) {
                $src = $this->utilitiesSrc;
                Walk::walk($astNodes, static function ($node) use ($src) {
                    // We do this conditionally to preserve source locations from both `@utility` and
                    // `@custom-variant`.
                    if ($node->src === null) {
                        $node->src = $src;
                    }

                    return null;
                });
            }

            // disable all polyfills to not unnecessarily pollute IntelliSense output
            $astNodes = AstUtil::optimizeAst($astNodes, $this, Polyfills::NONE);

            $result[] = $wasValid ? $astNodes : [];
        }
        return $result;
    }

    /** @param list<string> $classes @return list<string|null> */
    public function candidatesToCss(array $classes): array
    {
        $result = [];
        foreach ($this->candidatesToAst($classes) as $nodes) {
            $result[] = $nodes === [] ? null : AstUtil::toCss($nodes);
        }
        return $result;
    }

    /** @param list<string> $candidates @return list<string> */
    public function canonicalizeCandidates(array $candidates, array $options = []): array
    {
        return CanonicalizeCandidates::canonicalizeCandidates($this, $candidates, $options);
    }
}
