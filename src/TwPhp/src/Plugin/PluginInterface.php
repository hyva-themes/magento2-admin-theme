<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Plugin;

interface PluginInterface
{
    public function register(PluginApi $api): void;

    /** Config merged into the user's config (usually `['theme' => ['extend' => [...]]]`). */
    public function config(): array;
}
