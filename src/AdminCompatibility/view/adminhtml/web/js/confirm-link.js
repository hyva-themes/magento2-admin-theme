/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Links a PHP form's toolbar shows for Magento's confirmSetLocation() buttons ("Run Now"): the user confirms the
 * message Magento asks before the link opens.
 */
(() => {
    document.addEventListener('click', event => {
        const link = event.target instanceof Element ? event.target.closest('a[data-admin-confirm]') : null;
        if (link && !window.confirm(link.dataset.adminConfirm)) {
            event.preventDefault();
        }
    });
})();
