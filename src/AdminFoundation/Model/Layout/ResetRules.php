<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\File;

class ResetRules
{
    private const CORE_THEME = 'adminhtml/Magento/backend';

    private const CONFIG_LAYOUTS = ['adminhtml_system_config_index.xml', 'adminhtml_system_config_edit.xml'];
    private const CONFIG_SCRIPTS = '/page/head/script | /page/head/link[substring(@src, string-length(@src) - 2) = ".js"]';

    private const STRUCTURE = '/layout//container/@htmlClass'
        . ' | /layout//container[not(@htmlId)]/@htmlTag';

    private const LEGACY_WRAPPER_CLASS = '//referenceContainer[@name="admin.scope.col.wrap" and @htmlClass="admin__old"'
        . ' and not(@htmlTag) and not(@htmlId)]/@htmlClass';

    private const LEGACY_WRAPPER_MODULES = [
        'Magento_Cms',
        'Magento_Customer',
        'Magento_Paypal',
        'Magento_Rma',
        'Magento_Sales',
        'Magento_Shipping',
    ];

    private const MODULES = [
        'Magento_AdminAnalytics' => [
            'adminhtml/layout/default.xml' => '//block[@name="tracking"]',
        ],
        'Magento_AdminNotification' => [
            'adminhtml/layout/default.xml' => '//uiComponent[@name="notification_area"]'
                . ' | //block[@name="unread_system_messages" or @name="notification_window"'
                . ' or @name="notification.messages"]',
        ],
        'Magento_Backend' => [
            'adminhtml/layout/default.xml' => '/page/head/meta[@name="viewport"]'
                . ' | /page/head/*[@src="requirejs/require.js" or @src="requirejs-config.js"]'
                . ' | //block[@name="require.js" or @name="requirejs-config" or @name="translate-config"'
                . ' or @name="translate" or @name="head.components" or @name="head.calendar"'
                . ' or @name="logo" or @name="global.search"]',
        ],
        'Magento_Catalog' => [
            'base/layout/default.xml' => '/page/head/css[@src="jquery/uppy/dist/uppy-custom.css"]',
        ],
        'Magento_Cookie' => [
            'adminhtml/layout/default.xml' => '//block[@name="cookie_config"]',
        ],
        'Magento_Security' => [
            'adminhtml/page_layout/admin-popup.xml' => self::STRUCTURE,
        ],
        'Magento_Theme' => [
            'adminhtml/page_layout/admin-1column.xml' => self::STRUCTURE,
            'adminhtml/page_layout/admin-2columns-left.xml' => self::STRUCTURE,
        ],
        'Magento_Ui' => [
            'base/layout/default.xml' => '//block[@name="theme.active.editor"]',
        ],
    ];

    private const THEME = [
        'Magento_Backend/layout/default.xml' => '/page/head/css[@src="css/styles.css"'
            . ' or @src="css/styles-old.css" or @src="jquery/jstree/themes/default/style.css"]'
            . ' | //container[@name="menu.wrapper" or @name="header.inner.left" or @name="header.inner.right"]'
            . ' | //referenceContainer[@name="header"]/@htmlClass'
            . ' | //move[@destination="menu.wrapper" or @destination="header.inner.left"'
            . ' or @destination="header.inner.right"]',
        'Magento_Backend/layout/styles.xml' => '/page/head/css[@src="css/styles.css"]'
            . ' | ' . self::LEGACY_WRAPPER_CLASS,
    ];

    public function __construct(private readonly ComponentRegistrarInterface $registrar)
    {
    }

    public function forFile(File $file): ?string
    {
        $theme = $file->getTheme();
        if (($theme === null || $theme->getFullPath() === self::CORE_THEME)
            && in_array($file->getName(), self::CONFIG_LAYOUTS, true)
        ) {
            // The outer editor replaces these controls. The original form loads its own scripts in the frame.
            return self::CONFIG_SCRIPTS;
        }

        $legacyWrapper = false;
        if ($theme === null) {
            $module = $file->getModule();
            $rules = self::MODULES[$module] ?? [];
            $legacyWrapper = in_array($module, self::LEGACY_WRAPPER_MODULES, true);
            $root = $rules || $legacyWrapper ? $this->registrar->getPath(ComponentRegistrar::MODULE, $module) . '/view/' : '';
        } elseif ($theme->getFullPath() === self::CORE_THEME) {
            $rules = self::THEME;
            $root = $this->registrar->getPath(ComponentRegistrar::THEME, self::CORE_THEME) . '/';
        } else {
            return null;
        }

        $filename = $file->getFilename();
        if ($root === '' || !str_starts_with($filename, $root)) {
            return null;
        }

        $path = substr($filename, strlen($root));
        $rule = $rules[$path] ?? null;
        if ($legacyWrapper && str_starts_with($path, 'adminhtml/layout/')) {
            return $rule ? $rule . ' | ' . self::LEGACY_WRAPPER_CLASS : self::LEGACY_WRAPPER_CLASS;
        }

        return $rule;
    }
}
