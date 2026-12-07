<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use SplObjectStorage;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Utils\Segment;

/** Port of apply.ts: substitutes `@apply` at-rules with the rules of the utilities they name. */
final class Apply
{
    /**
     * @param list<Node> $ast modified in place
     * @return int Features flags
     */
    public static function substituteAtApply(array &$ast, DesignSystem $designSystem): int
    {
        $features = Features::NONE;

        // wrap the whole AST in a root rule so there is always a parent for `@apply` at-rules
        $root = AstUtil::rule('&', $ast);

        /** @var SplObjectStorage $parents nodes containing `@apply` */
        $parents = new SplObjectStorage();
        /** @var SplObjectStorage $dependencies Node => array<string,true> */
        $dependencies = new SplObjectStorage();
        /** @var array<string,list<Node>> $definitions `@utility` definitions by root name */
        $definitions = [];

        $rootList = [$root];
        Walk::walk($rootList, static function ($node, $ctx) use (&$features, $parents, $dependencies, &$definitions, $designSystem) {
            if ($node->kind() !== 'at-rule') {
                return null;
            }

            // do not allow `@apply` inside `@keyframes`
            if ($node->name === '@keyframes') {
                Walk::walk($node->nodes, static function ($child) {
                    if ($child->kind() === 'at-rule' && $child->name === '@apply') {
                        throw new \Exception('You cannot use `@apply` inside `@keyframes`.');
                    }
                    return null;
                });
                return WalkAction::skip();
            }

            // `@utility` defines a utility: important for the topological sort
            if ($node->name === '@utility') {
                $name = preg_replace('/-\*$/', '', $node->params);
                $definitions[$name][] = $node;

                // in case `@apply` rules are used inside `@utility` rules
                Walk::walk($node->nodes, static function ($child) use ($node, $parents, $dependencies, $designSystem) {
                    if ($child->kind() !== 'at-rule' || $child->name !== '@apply') {
                        return null;
                    }
                    $parents[$node] = true;
                    $deps = isset($dependencies[$node]) ? $dependencies[$node] : [];
                    foreach (self::resolveApplyDependencies($child, $designSystem) as $dependency) {
                        $deps[$dependency] = true;
                    }
                    $dependencies[$node] = $deps;
                    return null;
                });
                return null;
            }

            // any other `@apply` node
            if ($node->name === '@apply') {
                // `@apply` cannot be top-level: a parent is needed to replace it
                if ($ctx->parent === null) {
                    return null;
                }

                $features |= Features::AT_APPLY;

                $parents[$ctx->parent] = true;

                foreach (self::resolveApplyDependencies($node, $designSystem) as $dependency) {
                    // mark every parent in the path as depending on that utility
                    foreach ($ctx->path() as $parent) {
                        if (!isset($parents[$parent])) {
                            continue;
                        }
                        $deps = isset($dependencies[$parent]) ? $dependencies[$parent] : [];
                        $deps[$dependency] = true;
                        $dependencies[$parent] = $deps;
                    }
                }
            }
            return null;
        });

        // topological sort before substituting `@apply`
        $seen = new SplObjectStorage();
        $sorted = [];
        $wip = new SplObjectStorage();

        $visit = null;
        $visit = static function (Node $node, array &$path) use (&$visit, $seen, &$sorted, $wip, $dependencies, &$definitions, $designSystem): void {
            if (isset($seen[$node])) {
                return;
            }

            // circular dependency detected
            if (isset($wip[$node])) {
                // the next node in the path is the one that caused the circular dependency
                $idx = array_search($node, $path, true);
                $next = $path[(($idx === false ? -1 : $idx) + 1) % count($path)];

                if ($node->kind() === 'at-rule' && $node->name === '@utility' && $next->kind() === 'at-rule' && $next->name === '@utility') {
                    Walk::walk($node->nodes, static function ($child) use ($next, $designSystem) {
                        if ($child->kind() !== 'at-rule' || $child->name !== '@apply') {
                            return null;
                        }
                        $candidates = preg_split('/\s+/u', $child->params);
                        foreach ($candidates as $candidate) {
                            foreach ($designSystem->parseCandidate($candidate) as $candidateAstNode) {
                                switch ($candidateAstNode->kind) {
                                    case 'arbitrary':
                                        break;
                                    case 'static':
                                    case 'functional':
                                        if (preg_replace('/-\*$/', '', $next->params) === $candidateAstNode->root) {
                                            throw new \Exception('You cannot `@apply` the `' . $candidate . '` utility here because it creates a circular dependency.');
                                        }
                                        break;
                                }
                            }
                        }
                        return null;
                    });
                }

                // generic fallback error in case the origin of the circular dependency cannot be detected
                throw new \Exception("Circular dependency detected:\n\n" . AstUtil::toCss([$node]) . "\nRelies on:\n\n" . AstUtil::toCss([$next]));
            }

            $wip[$node] = true;

            $deps = isset($dependencies[$node]) ? $dependencies[$node] : [];
            foreach ($deps as $dependencyId => $_) {
                foreach ($definitions[(string) $dependencyId] ?? [] as $dependency) {
                    $path[] = $node;
                    $visit($dependency, $path);
                    array_pop($path);
                }
            }

            $seen[$node] = true;
            unset($wip[$node]);

            $sorted[] = $node;
        };

        foreach ($parents as $node) {
            $path = [];
            $visit($node, $path);
        }

        // substitute the `@apply` at-rules in order; the list is flattened so child rules need no recursion
        foreach ($sorted as $parent) {
            if (!property_exists($parent, 'nodes')) {
                continue;
            }

            Walk::walk($parent->nodes, static function ($child) use ($designSystem) {
                if ($child->kind() !== 'at-rule' || $child->name !== '@apply') {
                    return null;
                }

                $parts = preg_split('/(\s+)/u', $child->params, -1, PREG_SPLIT_DELIM_CAPTURE);
                $candidateOffsets = [];
                $normalIdents = [];
                $dashedIdents = [];

                $offset = 0;
                foreach ($parts as $idx => $part) {
                    if ($idx % 2 === 0) {
                        if (strncmp($part, '--', 2) === 0) {
                            $dashedIdents[] = $part;
                        } else {
                            $normalIdents[] = $part;
                        }

                        $candidateOffsets[$part] = $offset;
                    }
                    $offset += strlen($part);
                }

                if ($dashedIdents !== []) {
                    // If we have an `@apply` that only consists of dashed idents then the user is intending to use a
                    // CSS mixin (https://drafts.csswg.org/css-mixins-1/#apply-rule). These are not considered
                    // utilities and need to be emitted literally.
                    if ($normalIdents === []) {
                        return WalkAction::skip();
                    }

                    // A dashed ident *here* means that someone is trying to use mixins and our `@apply` behavior
                    // together. This is invalid and the rules must be written separately.
                    throw new \Exception('You cannot use `@apply` with both mixins and utilities. Please move `@apply ' . implode(' ', $dashedIdents) . '` into a separate rule.');
                }

                if (count($child->nodes) > 0 && $normalIdents !== []) {
                    throw new \Exception('The rule `@apply ' . implode(' ', $normalIdents) . '` must not have a body.');
                }

                // replace the `@apply` rule with the actual utility classes
                $candidates = array_map('strval', array_keys($candidateOffsets));
                $compiled = Compile::compileCandidates($candidates, $designSystem, [
                    'respectImportant' => false,
                    'onInvalidCandidate' => static function (string $candidate) use ($designSystem): void {
                        self::throwInvalidCandidate($candidate, $designSystem);
                    },
                ]);

                $src = $child->src;

                $candidateAst = [];
                foreach ($compiled['astNodes'] as $node) {
                    $sorting = $compiled['nodeSorting'][$node] ?? null;
                    $candidate = $sorting['candidate'] ?? null;
                    $candidateOffset = $candidate !== null ? ($candidateOffsets[$candidate] ?? null) : null;

                    $node = clone $node;

                    if ($src === null || $candidate === null || $candidateOffset === null) {
                        // the `@apply` is ultimately the reason the node was emitted: use its source
                        $list = [$node];
                        Walk::walk($list, static function ($n) use ($src) {
                            $n->src = $src;
                            return null;
                        });
                        $candidateAst[] = $node;
                        continue;
                    }

                    $candidateSrc = [$src[0], $src[1], $src[2]];
                    $candidateSrc[1] += 7 /* strlen('@apply ') */ + $candidateOffset;
                    $candidateSrc[2] = $candidateSrc[1] + strlen($candidate);

                    $list = [$node];
                    Walk::walk($list, static function ($n) use ($candidateSrc) {
                        $n->src = $candidateSrc;
                        return null;
                    });
                    $candidateAst[] = $node;
                }

                // when a rule was used, insert its children instead of the rule (no wrapping selector)
                $newNodes = [];
                foreach ($candidateAst as $candidateNode) {
                    if ($candidateNode->kind() === 'rule') {
                        foreach ($candidateNode->nodes as $c) {
                            $newNodes[] = $c;
                        }
                    } else {
                        $newNodes[] = $candidateNode;
                    }
                }

                return WalkAction::replace($newNodes);
            });
        }

        $ast = $root->nodes;
        return $features;
    }

    private static function throwInvalidCandidate(string $candidate, DesignSystem $designSystem): void
    {
        $prefix = $designSystem->theme->prefix;
        // when using a prefix, make sure the prefix is used in the candidate
        if ($prefix !== null && $prefix !== '' && strncmp($candidate, $prefix, strlen($prefix)) !== 0) {
            throw new \Exception('Cannot apply unprefixed utility class `' . $candidate . '`. Did you mean `' . $prefix . ':' . $candidate . '`?');
        }

        // when the utility is blocklisted, let the user know
        if (isset($designSystem->invalidCandidates[$candidate])) {
            throw new \Exception('Cannot apply utility class `' . $candidate . '` because it has been explicitly disabled: https://tailwindcss.com/docs/detecting-classes-in-source-files#explicitly-excluding-classes');
        }

        // verify that the variants exist
        $parts = Segment::segment($candidate, ':');
        if (count($parts) > 1) {
            $utility = array_pop($parts);

            // ensure the utility on its own compiles, otherwise fall back to the next error
            $own = $designSystem->candidatesToCss([$utility]);
            if ($own[0] !== null && $own[0] !== '') {
                $compiledVariants = $designSystem->candidatesToCss(array_map(static function (string $variant): string {
                    return $variant . ':[--tw-variant-check:1]';
                }, $parts));
                $unknownVariants = [];
                foreach ($parts as $i => $variant) {
                    if ($compiledVariants[$i] === null) {
                        $unknownVariants[] = $variant;
                    }
                }
                if (count($unknownVariants) > 0) {
                    $quoted = array_map(static function (string $v): string {
                        return '`' . $v . '`';
                    }, $unknownVariants);
                    if (count($unknownVariants) === 1) {
                        throw new \Exception('Cannot apply utility class `' . $candidate . '` because the ' . implode(',', $quoted) . ' variant does not exist.');
                    }
                    // Intl.ListFormat('en', { style: 'long', type: 'conjunction' })
                    $list = count($quoted) === 2
                        ? $quoted[0] . ' and ' . $quoted[1]
                        : implode(', ', array_slice($quoted, 0, -1)) . ', and ' . $quoted[count($quoted) - 1];
                    throw new \Exception('Cannot apply utility class `' . $candidate . '` because the ' . $list . ' variants do not exist.');
                }
            }
        }

        // when the theme is empty no theme was loaded: `@import "tailwindcss"` / `@reference` is likely missing
        if ($designSystem->theme->size() === 0) {
            throw new \Exception('Cannot apply unknown utility class `' . $candidate . '`. Are you using CSS modules or similar and missing `@reference`? https://tailwindcss.com/docs/functions-and-directives#reference-directive');
        }

        // fall back to the most generic error message
        throw new \Exception('Cannot apply unknown utility class `' . $candidate . '`');
    }

    /** @return list<string> */
    private static function resolveApplyDependencies(AtRule $node, DesignSystem $designSystem): array
    {
        $out = [];
        foreach (preg_split('/\s+/u', $node->params) as $candidate) {
            foreach ($designSystem->parseCandidate($candidate) as $parsed) {
                switch ($parsed->kind) {
                    case 'arbitrary':
                        // no lookup needed
                        break;
                    case 'static':
                    case 'functional':
                        // lookup by "root"
                        $out[] = (string) $parsed->root;
                        break;
                }
            }
        }
        return $out;
    }
}
