<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\ReCaptchaUi\Block\ReCaptcha;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;

class LoginRecaptcha
{
    public function __construct(
        private readonly Manager $modules,
        private readonly Reader $moduleDirs,
        private readonly ObjectManagerInterface $objects,
        private readonly File $file
    ) {
    }

    public function prepare(LayoutInterface $layout, bool $forgot): ?array
    {
        $module = 'Magento_ReCaptchaUser';
        $block = $layout->getBlock('recaptcha');
        if (!$this->modules->isEnabled($module)) {
            return $block ? null : [];
        }

        $key = $forgot ? 'user_forgot_password' : 'user_login';
        if ($block) {
            if (!$block instanceof ReCaptcha || $block->getData('recaptcha_for') !== $key
                || ($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class) !== ReCaptcha::class
                || $layout->getParentName('recaptcha') !== 'form.additional.info'
                || $block->getTemplate() !== $module . '::recaptcha.phtml'
            ) {
                return null;
            }
            $original = $this->file->getRealPath($this->moduleDirs->getModuleDir(Dir::MODULE_VIEW_DIR, $module)
                . '/adminhtml/templates/recaptcha.phtml');
            if (!$original || $this->file->getRealPath((string) $block->getTemplateFile()) !== $original) {
                return null;
            }
        }

        try {
            if (!$this->objects->get(IsCaptchaEnabledInterface::class)->isCaptchaEnabledFor($key)) {
                return [];
            }
            if (!$block) {
                return null;
            }
            $config = $block->getCaptchaUiConfig();
        } catch (InputException) {
            return null;
        }

        $rendering = $config['rendering'] ?? null;
        $invisible = $config['invisible'] ?? null;
        if (array_diff(array_keys($config), ['rendering', 'invisible'])
            || !is_array($rendering) || !is_bool($invisible)
            || array_diff(array_keys($rendering), ['sitekey', 'size', 'theme', 'hl', 'badge'])
            || count(array_filter($rendering, 'is_string')) !== count($rendering)
            || empty($rendering['sitekey']) || $invisible !== (($rendering['size'] ?? '') === 'invisible')
        ) {
            return null;
        }

        return ['rendering' => $rendering, 'invisible' => $invisible];
    }
}
