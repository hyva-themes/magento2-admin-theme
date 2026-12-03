<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

abstract class Node
{
    /** Set on the top-level nodes Tailwind generated (`base`, `components`, `utilities`, `variants`); null for the user's own CSS. */
    public ?string $twLayer = null;
}
