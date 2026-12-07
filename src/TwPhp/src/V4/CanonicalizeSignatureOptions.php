<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** `SignatureOptions` plus the per-options caches the TS code keeps in `designSystem.storage`. */
final class CanonicalizeSignatureOptions
{
    /** @var float|null */
    public $rem;
    /** @var int */
    public $features;
    /** @var array<string,string|object> */
    public $signatures = [];
    /** @var array<string,array<string,array<string,array<string,true>>>> property => value => class names */
    public $staticUtilities = [];
    /** @var array<string,array<string,array<string,true>>> */
    public $utilityProperties = [];
    /** @var array<string,list<string>>|null */
    public $preComputed = null;

    public function __construct(?float $rem, int $features)
    {
        $this->rem = $rem;
        $this->features = $features;
    }
}
