<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Comment;
use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;

/**
 * Helpers for callers that cache parsed stylesheets behind a {@see StylesheetProvider}: build the import-resolved node
 * list of a stylesheet, turn it into a string and back, and derive a cache key from file identities.
 */
final class ParsedStylesheets
{
    /**
     * Parses a loaded stylesheet (the array a {@see StylesheetLoader} returns) and resolves its own `@import`s with
     * `$loadStylesheet`: the value to put into the `nodes` of a provider result.
     *
     * @param array{content:string,base:string} $loaded
     * @param callable $loadStylesheet fn(string $id, string $base): array (a StylesheetLoader callable)
     * @return list<Node>
     */
    public static function resolve(array $loaded, callable $loadStylesheet): array
    {
        $ast = CssParser::parse($loaded['content']);
        AtImport::substituteAtImports($ast, $loaded['base'], $loadStylesheet, 1);
        return $ast;
    }

    /** @param list<Node> $nodes */
    public static function encode(array $nodes): string
    {
        return serialize($nodes);
    }

    /**
     * Inverse of {@see encode()}; only AST node classes are instantiated. Returns null for anything that is not a
     * list of nodes (a damaged or foreign cache entry): treat it as a miss.
     *
     * @return list<Node>|null
     */
    public static function decode(string $data): ?array
    {
        $r = @unserialize($data, [
            'allowed_classes' => [AtRule::class, AtRoot::class, Comment::class, Context::class, Declaration::class, StyleRule::class],
            'max_depth' => 512,
        ]);
        if (!is_array($r)) {
            return null;
        }
        foreach ($r as $n) {
            if (!$n instanceof Node) {
                return null;
            }
        }
        return array_values($r);
    }

    /**
     * A cache key that changes when any of the files changes (path, size and modification time; with `$hashContent` the
     * content hash instead of the modification time). Pass the stylesheet and everything it imports, e.g.
     * `Compiler::$dependencies`.
     *
     * @param list<string> $paths
     */
    public static function key(array $paths, bool $hashContent = false): string
    {
        $paths = array_values(array_unique($paths));
        sort($paths);
        $ctx = hash_init('sha256');
        foreach ($paths as $p) {
            clearstatcache(true, $p);
            $id = $hashContent ? (string) @md5_file($p) : (int) @filemtime($p) . '.' . (int) @filesize($p);
            hash_update($ctx, $p . "\0" . $id . "\0");
        }
        return hash_final($ctx);
    }
}
