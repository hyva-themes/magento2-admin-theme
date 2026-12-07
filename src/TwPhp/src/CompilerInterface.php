<?php

declare(strict_types=1);

namespace Hyva\TwPhp;

/** What every engine (Tailwind CSS 3 today, 4 later) offers. */
interface CompilerInterface
{
    /**
     * @param iterable<string>|null $classes explicit candidates; null = scan the configured content
     */
    public function build(?string $css = null, ?iterable $classes = null, bool $minify = false): string;

    /** @param iterable<string> $classes */
    public function utilities(iterable $classes, bool $minify = false): string;

    public function fromHtml(string $html, bool $minify = false, ?string $input = null): string;
}
