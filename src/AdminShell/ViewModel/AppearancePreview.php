<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Small sketches of the admin for the Appearance option cards: the menu beside a page, drawn with the palette in
 * use. The parts are styled by .ha-mini in appearance.css.
 */
class AppearancePreview implements ArgumentInterface
{
    private const SIDE = '<span class="ha-mini-side"><i class="is-logo"></i><i></i><i class="is-on"></i><i></i><i></i><i></i></span>';
    private const STAGE = '<span class="ha-mini-stage"><span class="ha-mini-title"></span><span class="ha-mini-button"></span>'
        . '<span class="ha-mini-cards"><i></i><i></i><i></i></span></span>';

    public function html(string $kind): string
    {
        $markup = match ($kind) {
            'light' => ['is-light', self::SIDE . self::STAGE],
            'dark' => ['is-dark', self::SIDE . self::STAGE],
            'system' => ['is-light is-split', self::SIDE . self::STAGE
                . '<span class="ha-mini is-dark is-half">' . self::SIDE . self::STAGE . '</span>'],
            'tree' => ['', '<span class="ha-mini-side"><i class="is-logo"></i><i></i><i class="is-on"></i>'
                . '<i class="is-in"></i><i class="is-in"></i><i></i><i></i></span>' . self::STAGE],
            'adaptive' => ['', '<span class="ha-mini-side is-narrow"><i class="is-logo"></i><i></i><i class="is-on"></i><i></i><i></i></span>'
                . '<span class="ha-mini-panel"><i class="is-on"></i><i></i><i></i><i></i></span>'
                . '<span class="ha-mini-stage is-beside"><span class="ha-mini-title"></span><span class="ha-mini-button"></span>'
                . '<span class="ha-mini-cards is-2"><i></i><i></i></span></span>'],
            'comfortable', 'compact' => ['', $this->sheet($kind === 'compact')],
            'composer-centre', 'composer-corner' => ['', $this->composer($kind === 'composer-corner')],
            'motion-full', 'motion-reduced' => [
                'ha-motion-preview ' . ($kind === 'motion-full' ? 'is-full' : 'is-reduced'),
                '<span class="ha-mini-side"><i class="is-logo"></i><i></i><i class="is-on"></i><i></i><i></i></span>'
                . '<span class="ha-mini-stage">'
                . '<span class="ha-mini-title"></span><span class="ha-mini-button"></span>'
                . '<span class="ha-mini-cards"><i></i><i></i><i></i></span>'
                . '<span class="ha-mini-pop"><i></i><i></i><i></i></span></span>',
            ],
            default => ['', self::SIDE . self::STAGE],
        };

        return '<span class="ha-mini ' . $markup[0] . '" aria-hidden="true"' . ($kind === 'motion-full' || $kind === 'motion-reduced'
            ? ' data-motion-preview="' . substr($kind, 7) . '"' : '') . '>' . $markup[1] . '</span>';
    }

    private function sheet(bool $compact): string
    {
        $row = '<span class="ha-mini-row"><b></b><i></i><i></i><em></em></span>';

        return '<span class="ha-mini-stage is-full"><span class="ha-mini-title"></span><span class="ha-mini-button"></span>'
            . '<span class="ha-mini-grid"><span class="ha-mini-tabs"><i class="is-on"></i><i></i><i></i></span>'
            . '<span class="ha-mini-sheet' . ($compact ? ' is-compact' : '') . '">'
            . '<span class="ha-mini-row is-head"><b></b><i></i><i></i><em></em></span>' . $row
            . '<span class="ha-mini-row is-selected"><b></b><i></i><i></i><em></em></span>' . str_repeat($row, 6)
            . '</span></span></span>';
    }

    private function composer(bool $corner): string
    {
        $place = $corner ? ' is-corner' : '';

        return '<span class="ha-mini-side"><i class="is-logo"></i><i></i><i class="is-on"></i><i></i><i></i></span>'
            . '<span class="ha-mini-stage"><span class="ha-mini-title"></span><span class="ha-mini-cards"><i></i><i></i><i></i></span></span>'
            . '<span class="ha-mini-toast is-second' . $place . '"></span><span class="ha-mini-toast' . $place . '"></span>'
            . '<span class="ha-mini-composer' . $place . '"></span>';
    }
}
