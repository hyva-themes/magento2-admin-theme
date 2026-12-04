<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Magento\Framework\Exception\LocalizedException;

/**
 * Another request holds the build lock of the theme. Pages ask again shortly instead of waiting for it.
 */
class BuildInProgressException extends LocalizedException
{
}
