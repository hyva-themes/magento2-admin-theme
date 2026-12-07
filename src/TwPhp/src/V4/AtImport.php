<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Context;
use Hyva\TwPhp\V4\Ast\Node;

/**
 * Port of at-import.ts. The stylesheet loader is synchronous here:
 * `callable(string $id, string $base): array{path:string,base:string,content:string}`; a result may also carry `nodes`
 * (the parsed, import-resolved stylesheet, see {@see StylesheetProvider}).
 */
final class AtImport
{
    /**
     * @param list<Node> $ast modified in place
     * @param callable $loadStylesheet
     * @return int Features flags
     */
    public static function substituteAtImports(array &$ast, string $base, callable $loadStylesheet, int $recurseCount = 0, bool $track = false): int
    {
        $features = Features::NONE;
        /** @var list<array{0:Context,1:AtRule,2:string,3:?string,4:?string,5:?string}> $pending */
        $pending = [];

        Walk::walk($ast, static function ($node) use (&$features, &$pending) {
            if ($node->kind() === 'at-rule' && ($node->name === '@import' || $node->name === '@reference')) {
                $parsed = self::parseImportParams(ValueParser::parse($node->params));
                if ($parsed === null) {
                    return null;
                }
                if ($node->name === '@reference') {
                    $parsed['media'] = 'reference';
                }

                $features |= Features::AT_IMPORT;

                $uri = $parsed['uri'];

                // skip importing data or remote URIs
                if (strncmp($uri, 'data:', 5) === 0) {
                    return null;
                }
                if (strncmp($uri, 'http://', 7) === 0 || strncmp($uri, 'https://', 8) === 0) {
                    return null;
                }

                $contextNode = new Context([], []);
                $pending[] = [$contextNode, $node, $uri, $parsed['layer'], $parsed['media'], $parsed['supports']];

                // the resolved stylesheets already have their transitive @imports resolved: skip walking them
                return WalkAction::replaceSkip($contextNode);
            }
            return null;
        });

        foreach ($pending as [$contextNode, $node, $uri, $layer, $media, $supports]) {
            // Core has no fully resolved paths, so circular imports can't be detected reliably: the recursion depth
            // is limited instead, to a number too large to be reached in practice.
            if ($recurseCount > 100) {
                throw new \Exception('Exceeded maximum recursion depth while resolving `' . $uri . '` in `' . $base . '`)');
            }

            $loaded = $loadStylesheet($uri, $base);
            if (isset($loaded['nodes']) && !$track) {
                // supplied by a StylesheetProvider: already parsed, its own imports resolved
                $importedAst = $loaded['nodes'];
            } else {
                if (isset($loaded['nodes']) && empty($loaded['hasContent'])) {
                    throw new \Exception("The stylesheet '" . $uri . "' was provided without its content, which source maps need.");
                }
                $importedAst = CssParser::parse($loaded['content'], $track ? $loaded['path'] : null);
                self::substituteAtImports($importedAst, $loaded['base'], $loadStylesheet, $recurseCount + 1, $track);
            }

            $contextNode->nodes = self::buildImportNodes($node, [new Context(['base' => $loaded['base']], $importedAst)], $layer, $media, $supports);
        }

        return $features;
    }

    /**
     * Modified and inlined version of `parse-statements` from `postcss-import`
     * (Copyright (c) 2014 Maxime Thirouin, Jason Campbell & Kevin Mårtensson, MIT License).
     *
     * @param list<array<string,mixed>> $params value-parser nodes
     * @return array{uri:string,layer:?string,media:?string,supports:?string}|null
     */
    public static function parseImportParams(array $params): ?array
    {
        $uri = null;
        $layer = null;
        $media = null;
        $supports = null;

        for ($i = 0, $n = count($params); $i < $n; $i++) {
            $node = $params[$i];

            if ($node['kind'] === 'separator') {
                continue;
            }

            if ($node['kind'] === 'word' && ($uri === null || $uri === '')) {
                if ($node['value'] === '') {
                    return null;
                }
                if ($node['value'][0] !== '"' && $node['value'][0] !== "'") {
                    return null;
                }
                $uri = (string) substr($node['value'], 1, -1);
                continue;
            }

            if ($node['kind'] === 'function' && strtolower($node['value']) === 'url') {
                // `@import url(…)` is not inlined but kept in the final CSS (e.g. `@import url("https://fonts…")`)
                return null;
            }

            if ($uri === null || $uri === '') {
                return null;
            }

            if (($node['kind'] === 'word' || $node['kind'] === 'function') && strtolower($node['value']) === 'layer') {
                if ($layer !== null && $layer !== '') {
                    return null;
                }
                if ($supports !== null && $supports !== '') {
                    throw new \Exception('`layer(…)` in an `@import` should come before any other functions or conditions');
                }
                $layer = isset($node['nodes']) ? ValueParser::toCss($node['nodes']) : '';
                continue;
            }

            if ($node['kind'] === 'function' && strtolower($node['value']) === 'supports') {
                if ($supports !== null && $supports !== '') {
                    return null;
                }
                $supports = ValueParser::toCss($node['nodes']);
                continue;
            }

            $media = ValueParser::toCss(array_slice($params, $i));
            break;
        }

        if ($uri === null || $uri === '') {
            return null;
        }

        return ['uri' => $uri, 'layer' => $layer, 'media' => $media, 'supports' => $supports];
    }

    /**
     * @param list<Node> $importedAst
     * @return list<Node>
     */
    private static function buildImportNodes(Node $importNode, array $importedAst, ?string $layer, ?string $media, ?string $supports): array
    {
        $root = $importedAst;

        if ($layer !== null) {
            $node = AstUtil::atRule('@layer', $layer, $root);
            $node->src = $importNode->src;
            $root = [$node];
        }

        if ($media !== null) {
            $node = AstUtil::atRule('@media', $media, $root);
            $node->src = $importNode->src;
            $root = [$node];
        }

        if ($supports !== null) {
            $node = AstUtil::atRule('@supports', $supports !== '' && $supports[0] === '(' ? $supports : '(' . $supports . ')', $root);
            $node->src = $importNode->src;
            $root = [$node];
        }

        return $root;
    }
}
