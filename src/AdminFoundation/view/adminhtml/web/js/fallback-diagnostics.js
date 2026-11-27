/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const report = JSON.parse(document.currentScript.dataset.hyvaAdminFallback);
    const message = `[Hyvä Admin] ${report.route} (${report.mode})`;
    if (report.mode === 'original-page') {
        console.info(message, report);
        return;
    }
    console.warn(message, report);
})();
