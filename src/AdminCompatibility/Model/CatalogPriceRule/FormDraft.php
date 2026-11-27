<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CatalogPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\FormDraft as PromotionDraft;

class FormDraft extends PromotionDraft
{
    protected const ROUTE = 'catalog_rule/promo_catalog/';
    protected const FLOW = 'hyva_admin_catalog_rule_flow';
    protected const PROOF = 'hyva_admin_catalog_rule_draft';
    protected const DISCARD = 'hyva_admin_catalog_rule_discard';
}
