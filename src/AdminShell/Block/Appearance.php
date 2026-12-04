<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Hyva\AdminFoundation\ViewModel\Icons;
use Hyva\AdminShell\Block\Appearance\Setting;
use Hyva\AdminShell\Block\Appearance\SortedChildren;
use Hyva\AdminShell\Block\Appearance\Tab;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * The Appearance dialog. Its tabs are Tab children declared in layout XML (hyva_admin_appearance.xml declares the
 * built-in ones), so a module adds a tab, or a section to an existing tab, without replacing the template.
 */
class Appearance extends Template
{
    use SortedChildren;

    /** @var array<string, Setting>|null */
    private ?array $acceptedSettings = null;

    public function __construct(
        Context $context,
        private readonly Session $authSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return Tab[]
     */
    public function getTabs(): array
    {
        /** @var Tab[] $tabs */
        $tabs = $this->getSortedChildren(Tab::class);

        return array_values(array_filter($tabs, static fn (Tab $tab): bool => $tab->getLabel() !== ''));
    }

    public function getUserName(): string
    {
        $user = $this->authSession->getUser();

        return $user ? trim((string) $user->getFirstName()) : '';
    }

    /**
     * Tab icons: a missing or broken icon leaves the tab without one (logged) rather than breaking every page.
     */
    public function getTabIconHtml(Tab $tab, Icons $icons, string $classNames): string
    {
        $icon = (string) $tab->getData('icon');
        if ($icon === '') {
            return '';
        }
        try {
            if ($tab->getIcon() === '') {
                throw new \InvalidArgumentException('Invalid admin icon name.');
            }

            return $icons->renderHtml($tab->getIcon(), $classNames);
        } catch (\Throwable $error) {
            $this->_logger->warning(sprintf(
                'Appearance tab "%s": icon "%s" left out: %s',
                $tab->getNameInLayout(),
                $icon,
                $error->getMessage()
            ));

            return '';
        }
    }

    public function isAcceptedSetting(Setting $setting): bool
    {
        return isset($this->acceptedSettings()[$setting->getNameInLayout()]);
    }

    /**
     * Settings declared with Setting blocks anywhere in the dialog, for appearance.js to apply before first paint.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSettingDefinitions(): array
    {
        $definitions = [];
        foreach ($this->acceptedSettings() as $setting) {
            $definition = $setting->getDefinition();
            if ($definition !== null) {
                $definitions[] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * The usable Setting blocks, by name in layout: the first declaration of each setting. The rest are logged once.
     *
     * @return array<string, Setting>
     */
    private function acceptedSettings(): array
    {
        if ($this->acceptedSettings !== null) {
            return $this->acceptedSettings;
        }
        $accepted = $seen = [];
        $layout = $this->getLayout();
        $pending = $this->getChildNames();
        while ($pending) {
            $name = array_shift($pending);
            $block = $layout->getBlock($name);
            if ($block instanceof Setting) {
                $problem = $block->getProblem();
                $settingName = $block->getSettingName();
                if ($problem === '' && isset($seen[$settingName])) {
                    $problem = sprintf('"%s" is already declared by %s', $settingName, $seen[$settingName]);
                }
                if ($problem !== '') {
                    $this->_logger->warning(sprintf('Appearance setting %s left out: %s', $name, $problem));
                } else {
                    $seen[$settingName] = $name;
                    $accepted[$name] = $block;
                }
            }
            array_push($pending, ...$layout->getChildNames($name));
        }

        return $this->acceptedSettings = $accepted;
    }
}
