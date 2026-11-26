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
