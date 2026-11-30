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
    }
};
