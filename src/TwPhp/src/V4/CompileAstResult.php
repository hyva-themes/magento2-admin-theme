<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Node;

/** The object `compileAst()` of index.ts returns: `sources`, `root`, `features` and an incremental `build()`. */
final class CompileAstResult
{
    /** @var list<array{base:string,pattern:string,negated:bool}> */
    public $sources;
    /** @var mixed null | 'none' | array{base:string,pattern:string} */
    public $root;
    /** @var int */
    public $features;
    /** @var DesignSystem */
    public $designSystem;
    /** @var int incremented whenever a different AST than the previous one is returned (0 = the input) */
    public $version = 0;

    /** @var list<Node> */
    private $input;
    /** @var list<Node> */
    private $ast;
    /** @var Context|null */
    private $utilitiesContext;
    /** @var \Hyva\TwPhp\V4\Ast\AtRule|null */
    private $utilitiesNode;
    /** @var array<string,mixed> */
    private $opts;
    /** @var list<Node>|null */
    private $compiled = null;
    /** @var array<string,true> */
    private $allValidCandidates = [];
    /** @var int */
    private $previousAstNodeCount = 0;
    /** @var bool */
    private $defaultDidChange = false;

    /**
     * @param array<string,mixed> $parsed result of {@see Engine::parseCss()}
     * @param list<Node> $input
     * @param array<string,mixed> $opts
     */
    public function __construct(array $parsed, array $input, array $opts)
    {
        $this->designSystem = $parsed['designSystem'];
        $this->ast = $parsed['ast'];
        $this->sources = $parsed['sources'];
        $this->root = $parsed['root'];
        $this->utilitiesNode = $parsed['utilitiesNode'];
        $this->utilitiesContext = $parsed['utilitiesContext'] ?? null;
        $this->features = $parsed['features'];
        $this->input = $input;
        $this->opts = $opts;

        if (getenv('NODE_ENV') !== 'test' && !defined('TWPHP_V4_TEST')) {
            array_unshift($this->ast, AstUtil::comment('! tailwindcss v' . Version::VERSION . ' | MIT License | https://tailwindcss.com '));
        }

        foreach ($parsed['inlineCandidates'] as $candidate) {
            if (!isset($this->designSystem->invalidCandidates[$candidate])) {
                $this->allValidCandidates[$candidate] = true;
                $this->defaultDidChange = true;
            }
        }
    }

    /**
     * @param list<string> $newRawCandidates
     * @return list<Node>
     */
    public function build(array $newRawCandidates): array
    {
        $polyfills = $this->opts['polyfills'] ?? Polyfills::ALL;

        if ($this->features === Features::NONE) {
            $this->version = 0;
            return $this->input;
        }

        if ($this->utilitiesNode === null) {
            return $this->cached($polyfills);
        }

        $didChange = $this->defaultDidChange;
        $didAddExternalVariable = false;
        $this->defaultDidChange = false;

        $ds = $this->designSystem;

        // add all new candidates unless they are known to be invalid
        $prevSize = count($this->allValidCandidates);
        foreach ($newRawCandidates as $candidate) {
            if (!isset($ds->invalidCandidates[$candidate])) {
                if (isset($candidate[1]) && $candidate[0] === '-' && $candidate[1] === '-') {
                    $didMarkVariableAsUsed = $ds->theme->markUsedVariable($candidate);
                    $didChange = $didChange || $didMarkVariableAsUsed;
                    $didAddExternalVariable = $didAddExternalVariable || $didMarkVariableAsUsed;
                } else {
                    $this->allValidCandidates[$candidate] = true;
                    $didChange = $didChange || count($this->allValidCandidates) !== $prevSize;
                }
            }
        }

        // no new candidates: the original CSS is returned (only new candidates are ever added, never removed)
        if (!$didChange) {
            return $this->cached($polyfills);
        }

        $designSystem = $ds;
        $newNodes = Compile::compileCandidates(array_map('strval', array_keys($this->allValidCandidates)), $designSystem, [
            'onInvalidCandidate' => static function (string $candidate) use ($designSystem): void {
                $designSystem->invalidCandidates[$candidate] = true;
            },
            'budget' => $this->opts['budget'] ?? null,
            'untrusted' => !empty($this->opts['untrustedCandidates']),
            'blockRemoteUrls' => !empty($this->opts['untrustedCandidates']) && ($this->opts['allowRemoteUrls'] ?? true) === false,
        ])['astNodes'];

        if (isset($this->opts['from'])) {
            $usrc = $this->utilitiesNode->src;
            Walk::walk($newNodes, static function ($node) use ($usrc) {
                // conditional: preserves source locations from both `@utility` and `@custom-variant`
                if ($node->src === null) {
                    $node->src = $usrc;
                }
                return null;
            });
        }

        // no new ast nodes: the original CSS is returned (nodes are only added, never removed)
        if (!$didAddExternalVariable && $this->previousAstNodeCount === count($newNodes)) {
            return $this->cached($polyfills);
        }

        $this->previousAstNodeCount = count($newNodes);

        $this->utilitiesContext->nodes = $newNodes;

        $this->compiled = AstUtil::optimizeAst($this->ast, $this->designSystem, $polyfills);
        $this->version++;
        return $this->compiled;
    }

    /** @return list<Node> */
    private function cached(int $polyfills): array
    {
        if ($this->compiled === null) {
            $this->compiled = AstUtil::optimizeAst($this->ast, $this->designSystem, $polyfills);
            $this->version++;
        }
        return $this->compiled;
    }
}
