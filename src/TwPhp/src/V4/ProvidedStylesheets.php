<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Node;

/**
 * A `loadStylesheet` callable that asks a {@see StylesheetProvider} first and falls back to another loader (normally
 * {@see StylesheetLoader}). Validates what the provider returns. Used by {@see Engine::parseCss()} and
 * {@see Compiler}.
 */
final class ProvidedStylesheets
{
    /** Largest accepted node tree (nodes) and nesting depth of a provided stylesheet. */
    public const MAX_NODES = 2000000;
    public const MAX_DEPTH = 256;

    /** @var StylesheetProvider */
    private $provider;
    /** @var callable */
    private $fallback;
    /** @var callable|null fn(string $path): bool */
    private $pathGuard;
    /** @var callable|null fn(string $path): void */
    private $onDependency;
    /** @var int */
    private $maxBytes;

    /**
     * @param callable $fallback fn(string $id, string $base): array{path,base,content}
     * @param callable|null $pathGuard decides whether a provided `path` is acceptable; when set a result without a path
     *        is refused (pass the loader's confinement check when imports are confined)
     * @param callable|null $onDependency receives the `path` of every provided stylesheet
     */
    public function __construct(StylesheetProvider $provider, callable $fallback, ?callable $pathGuard = null, ?callable $onDependency = null, int $maxBytes = 5242880)
    {
        $this->provider = $provider;
        $this->fallback = $fallback;
        $this->pathGuard = $pathGuard;
        $this->onDependency = $onDependency;
        $this->maxBytes = $maxBytes;
    }

    /** @return callable(string,string):array<string,mixed> */
    public function callable(): callable
    {
        return function (string $id, string $base): array {
            return $this->load($id, $base);
        };
    }

    /** @return array<string,mixed> */
    public function load(string $id, string $base): array
    {
        $r = $this->provider->provide($id, $base);
        if ($r === null) {
            return ($this->fallback)($id, $base);
        }
        if (!is_array($r) || !isset($r['base']) || !is_string($r['base'])) {
            throw new \Exception("The stylesheet provider returned an invalid result for '$id'.");
        }
        $path = $r['path'] ?? null;
        if ($path !== null && (!is_string($path) || $path === '' || strpos($path, "\0") !== false)) {
            throw new \Exception("The stylesheet provider returned an invalid path for '$id'.");
        }
        if ($this->pathGuard !== null && ($path === null || !($this->pathGuard)($path))) {
            throw new \Exception("The stylesheet provider supplied '$id' from outside the allowed directories.");
        }
        $nodes = $r['nodes'] ?? null;
        $content = $r['content'] ?? null;
        if ($content !== null && (!is_string($content) || strlen($content) > $this->maxBytes)) {
            throw new \Exception("The stylesheet '$id' from the provider is invalid or too large.");
        }
        if ($nodes === null && $content === null) {
            throw new \Exception("The stylesheet provider returned neither content nor nodes for '$id'.");
        }
        if ($nodes !== null) {
            if (!is_array($nodes) || !self::validNodes($nodes)) {
                throw new \Exception("The stylesheet provider returned invalid nodes for '$id'.");
            }
            if (empty($r['fresh'])) {
                $nodes = array_map(static function (Node $n): Node {
                    return clone $n;
                }, $nodes);
            }
        }
        if ($this->onDependency !== null && $path !== null) {
            ($this->onDependency)($path);
        }
        $out = ['path' => $path ?? $id, 'base' => $r['base'], 'content' => $content ?? ''];
        if ($nodes !== null) {
            $out['nodes'] = array_values($nodes);
            $out['hasContent'] = $content !== null;
        }
        return $out;
    }

    /**
     * Every element is an AST node, nesting and count are bounded, and no node occurs twice (a shared node would be
     * modified for every later compile).
     *
     * @param array<mixed> $nodes
     */
    private static function validNodes(array $nodes): bool
    {
        $count = 0;
        $seen = [];
        $stack = [[$nodes, 1]];
        while ($stack !== []) {
            [$list, $depth] = array_pop($stack);
            if ($depth > self::MAX_DEPTH) {
                return false;
            }
            foreach ($list as $n) {
                if (!$n instanceof Node || ++$count > self::MAX_NODES) {
                    return false;
                }
                $h = spl_object_id($n);
                if (isset($seen[$h])) {
                    return false;
                }
                $seen[$h] = true;
                if (isset($n->nodes)) {
                    if (!is_array($n->nodes)) {
                        return false;
                    }
                    $stack[] = [$n->nodes, $depth + 1];
                }
            }
        }
        return true;
    }
}
