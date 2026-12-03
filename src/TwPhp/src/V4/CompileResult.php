<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Node;

/** The object `compile()` of index.ts returns: like {@see CompileAstResult} but `build()` yields CSS text. */
final class CompileResult
{
    /** @var CompileAstResult */
    private $api;
    /** @var string */
    private $compiledCss;
    /** @var int */
    private $compiledVersion = 0;
    /** @var array<string,mixed> */
    private $opts;
    /** @var list<Node> */
    private $compiledAst;

    /**
     * @param list<Node> $ast
     * @param array<string,mixed> $opts
     */
    public function __construct(CompileAstResult $api, array $ast, string $css, array $opts)
    {
        $this->api = $api;
        $this->compiledCss = $css;
        $this->compiledAst = $ast;
        $this->opts = $opts;
    }

    public function sources(): array
    {
        return $this->api->sources;
    }

    /** @return mixed */
    public function root()
    {
        return $this->api->root;
    }

    public function features(): int
    {
        return $this->api->features;
    }

    public function designSystem(): DesignSystem
    {
        return $this->api->designSystem;
    }

    /** @param list<string> $newCandidates */
    public function build(array $newCandidates): string
    {
        $newAst = $this->api->build($newCandidates);

        if ($this->api->version === $this->compiledVersion) {
            return $this->compiledCss;
        }

        $this->compiledCss = AstUtil::toCss($newAst, isset($this->opts['from']));
        $this->compiledAst = $newAst;
        $this->compiledVersion = $this->api->version;

        return $this->compiledCss;
    }

    /**
     * Port of `buildSourceMap()`: the decoded source map of the last build (see {@see SourceMaps\SourceMap}).
     *
     * @return array{file:?string,sources:list<array<string,mixed>>,mappings:list<array<string,mixed>>}
     */
    public function buildSourceMap(): array
    {
        return SourceMaps\SourceMap::createSourceMap($this->compiledAst);
    }

    /** The v3 source map JSON (VLQ `mappings`) of the last build. */
    public function buildSourceMapJson(?string $file = null): string
    {
        return SourceMaps\RawSourceMap::toJson($this->buildSourceMap(), $file);
    }

    /** @return list<Node> the AST of the last build */
    public function ast(): array
    {
        return $this->compiledAst;
    }
}
