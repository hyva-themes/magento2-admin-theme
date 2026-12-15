<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

/**
 * A route capability whose plugin methods for Magento's page lifecycle run for its own actions without plugin
 * declarations: beforeCreate/afterCreate on PageFactory or ResultFactory, before/afterLoadLayout and
 * before/aroundRenderLayout on App\View, aroundRenderResult on Result\Page. The methods keep Magento's plugin
 * signatures. Hyvä Admin's dispatcher plugins look the capability up in the RouteRegistry for the current action and
 * build it only then, so a page costs nothing on other requests. Declare a plain plugin instead for actions that are
 * not registered to the class.
 */
interface PageHooksInterface
{
}
