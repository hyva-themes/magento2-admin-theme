/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

var config = {
    config: {
        mixins: {
            'Magento_Ui/js/grid/url-filter-applier': {
                'Hyva_AdminCompatibility/js/grid/original-filter-state': true
            },
            'Magento_Ui/js/grid/search/search': {
                'Hyva_AdminCompatibility/js/grid/original-search-state': true
            }
        }
    },
    // Magento's tabs template requires mage/backend/tabs inline while the page is still parsing, before the mixins
    // loader wraps require, so a mixin does not reach it. A map does: the original page loads the corrected widget.
    map: {
        '*': {
            'mage/backend/tabs': 'Hyva_AdminCompatibility/js/original-tabs'
        },
        'Hyva_AdminCompatibility/js/original-tabs': {
            'mage/backend/tabs': 'mage/backend/tabs'
        }
    }
};
