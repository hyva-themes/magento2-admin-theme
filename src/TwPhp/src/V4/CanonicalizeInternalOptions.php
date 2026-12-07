<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** `InternalCanonicalizeOptions` plus its candidate/variant/utility caches. */
final class CanonicalizeInternalOptions
{
    /** @var int */
    public $features;
    /** @var CanonicalizeSignatureOptions */
    public $signatureOptions;
    /** @var array<string,string> */
    public $candidateCache = [];
    /** @var array<int,array{0:Variant,1:list<Variant>}> */
    public $variantCache = [];
    /** @var array<string,string> */
    public $utilityCache = [];

    public function __construct(int $features, CanonicalizeSignatureOptions $signatureOptions)
    {
        $this->features = $features;
        $this->signatureOptions = $signatureOptions;
    }
}
