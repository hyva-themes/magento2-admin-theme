<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Provider;

use Hyva\AdminFoundation\ViewModel\Styles;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ProviderInterface;

/**
 * The last Hyvä Admin stylesheet build failed; pages keep the last stylesheet that built.
 */
class StyleBuild implements ProviderInterface
{
    public function __construct(
        private readonly Styles $styles
    ) {
    }

    public function getItems(): array
    {
        $error = $this->styles->getBuildError();
        if ($error === null) {
            return [];
        }

        return [new Item(
            'hyva_admin.style_build',
            __('Hyvä Admin styles could not be built'),
            __(
                '%1 Pages use the last stylesheet that built until a build succeeds. Run %2 to see the full error.',
                rtrim($error, '.') . '.',
                'bin/magento hyva:admin:build --theme ' . $this->styles->getThemeCode()
            ),
            Item::SEVERITY_MAJOR
        )];
    }
}
