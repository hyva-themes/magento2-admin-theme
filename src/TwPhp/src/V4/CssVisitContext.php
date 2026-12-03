<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Context;

/**
 * Port of the object returned by `cssContext(ctx)` in `ast.ts`: a {@see VisitContext} view that hides `context` nodes
 * and exposes the merged `context` record. `context()`, `parent()` and `path()` are computed lazily and cached.
 */
final class CssVisitContext
{
    /** @var int */
    public $depth;
    /** @var int */
    public $index;
    /** @var VisitContext */
    private $ctx;
    /** @var array<string,string|bool>|null */
    private $context = null;
    /** @var bool */
    private $parentDone = false;
    /** @var object|null */
    private $parent = null;

    public function __construct(VisitContext $ctx)
    {
        $this->ctx = $ctx;
        $this->depth = $ctx->depth;
        $this->index = $ctx->index;
    }

    /** @return array<mixed> */
    public function siblings(): array
    {
        return $this->ctx->siblings();
    }

    /** @return array<string,string|bool> */
    public function context(): array
    {
        if ($this->context === null) {
            $context = [];
            foreach ($this->ctx->path() as $child) {
                if ($child instanceof Context) {
                    $context = $child->context + $context;
                }
            }
            $this->context = $context;
        }

        return $this->context;
    }

    /** @return object|null nearest ancestor that is not a `context` node */
    public function parent()
    {
        if (!$this->parentDone) {
            $path = $this->path();
            $this->parent = $path === [] ? null : $path[count($path) - 1];
            $this->parentDone = true;
        }

        return $this->parent;
    }

    /** @return list<object> */
    public function path(): array
    {
        return array_values(array_filter($this->ctx->path(), static function ($n): bool {
            return !($n instanceof Context);
        }));
    }
}
