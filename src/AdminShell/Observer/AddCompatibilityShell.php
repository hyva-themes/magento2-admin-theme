<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Observer;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\LayoutDeclarations;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Model\Layout\Merge;

class AddCompatibilityShell implements ObserverInterface
{
    public const HANDLE = HyvaHandles::COMPATIBILITY_SHELL;
    private const DOCUMENT_LAYOUTS = ['admin-1column', 'admin-2columns-left'];

    public function __construct(
        private readonly Http $request,
        private readonly SelectTheme $themeSelector,
        private readonly ResetTheme $resetTheme,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LayoutDeclarations $declarations
    ) {
    }

    public function execute(Observer $observer): void
    {
        $action = strtolower((string) $observer->getData('full_action_name'));
        $destination = $this->request->getHeader('Sec-Fetch-Dest');
        if ($action === '' || $action === 'adminhtml_denied'
            || ($destination && $destination !== 'document')
            || $this->request->isAjax()
            || $this->request->getHeader('X-Hyva-Admin-Grid')
            || $this->themeSelector->isDiscoveredRoute()
            || !$this->themeSelector->getCandidateTheme()
        ) {
            return;
        }

        $update = $observer->getData('layout')->getUpdate();
        if (!$update instanceof Merge || $this->resetTheme->matches($update->getTheme(), SelectTheme::SHELL_THEME)) {
            return;
        }
        if (!in_array('default', $update->getHandles(), true) || !in_array($action, $update->getHandles(), true)) {
            $this->diagnostics->record('shell-document-handles-missing');
            return;
        }

        $layouts = $this->declarations->pageLayouts($update);
        foreach ($update->getHandles() as $handle) {
            if (!preg_match('/\A[\w-]+\z/', $handle)) {
                $this->diagnostics->record('shell-layout-handle-unsupported');
                return;
            }
            foreach ($layouts[$handle] ?? [] as $layout) {
                if (!in_array($layout, self::DOCUMENT_LAYOUTS, true)) {
                    $this->diagnostics->record('shell-page-layout-unsupported', [
                        'handle' => $handle, 'layout' => $layout,
                    ]);
                    return;
                }
            }
        }
        $update->addHandle(self::HANDLE);
    }
}
