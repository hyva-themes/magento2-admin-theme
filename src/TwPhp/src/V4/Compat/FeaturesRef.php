<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/** The `featuresRef` of `buildPluginApi` (`featuresRef.current |= flags`): a shared accumulator of `Features` flags. */
final class FeaturesRef
{
    /** @var int */
    public $current = 0;

    public function add(int $flags): void
    {
        $this->current |= $flags;
    }
}
