<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\DesignSystem;

/** Mutable state of one {@see ResolveConfig::resolveConfig()} run (`ResolutionContext` in resolve-config.ts). */
final class ResolutionContext
{
    /** @var DesignSystem */
    public $design;
    /** @var list<array<string,mixed>> */
    public $configs = [];
    /** @var list<array<string,mixed>> */
    public $plugins = [];
    /** @var array{files:list<array<string,mixed>>} */
    public $content = ['files' => []];
    /** @var array<int|string,mixed> */
    public $theme = [];
    /** @var array<int|string,list<mixed>> */
    public $extend = [];
    /** @var list<string> */
    public $blocklist = [];
    /** @var array<string,bool> */
    public $future = [];
    /** @var string */
    public $prefix = '';
    /** @var bool|string */
    public $important = false;
    /** @var mixed */
    public $darkMode = null;

    public function __construct(DesignSystem $design)
    {
        $this->design = $design;
    }
}
