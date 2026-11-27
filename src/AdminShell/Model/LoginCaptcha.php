<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Captcha\Block\Adminhtml\Captcha\DefaultCaptcha;
use Magento\Captcha\Block\Captcha;
use Magento\Captcha\Block\Captcha\DefaultCaptcha as CaptchaBlock;
use Magento\Captcha\Helper\Data;
use Magento\Captcha\Model\DefaultModel;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\View\LayoutInterface;

class LoginCaptcha
{
    public function __construct(private readonly Reader $modules, private readonly File $file)
    {
    }

    public function prepare(LayoutInterface $layout, bool $forgot): ?array
    {
        $form = $forgot ? 'forgotpassword.content' : 'admin.login';
        $container = 'form.additional.info';
        if ($layout->getChildName($form, $container) !== $container) {
            return null;
        }
        if (!in_array('captcha', $layout->getChildNames($container), true)) {
            return [];
        }
        if ($layout->getChildNames('captcha')
            || !$this->isDisplayed($layout, $container) || !$this->isDisplayed($layout, 'captcha')
        ) {
            return null;
        }

        $declaration = $layout->getBlock('captcha');
        $formId = $forgot ? 'backend_forgotpassword' : 'backend_login';
        if (!$declaration instanceof Captcha || $this->originalClass($declaration) !== Captcha::class
            || $declaration->getFormId() !== $formId || $declaration->getTemplate() || $declaration->getIsAjax()
            || ($declaration->hasData('frontend_validation') && !$declaration->getData('frontend_validation'))
        ) {
            return null;
        }

        $width = (int) $declaration->getImgWidth();
        $height = (int) $declaration->getImgHeight();
        $block = $layout->createBlock(CaptchaBlock::class);
        if (!$block instanceof DefaultCaptcha || $this->originalClass($block) !== DefaultCaptcha::class
            || $block->getTemplate() !== 'Magento_Captcha::default.phtml' || $width < 1 || $height < 1
        ) {
            return null;
        }
        $original = $this->file->getRealPath($this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, 'Magento_Captcha')
            . '/adminhtml/templates/default.phtml');
        if (!$original || $this->file->getRealPath((string) $block->getTemplateFile()) !== $original) {
            return null;
        }

        $block->setFormId($formId);
        $model = $block->getCaptchaModel();
        if (!$model instanceof DefaultModel || $this->originalClass($model) !== DefaultModel::class
            || $model->getBlockName() !== CaptchaBlock::class
        ) {
            return null;
        }
        if (!$model->isRequired()) {
            return [];
        }
        $refreshUrl = $block->getRefreshUrl();
        $model->generate();

        return [
            'formId' => $formId,
            'inputName' => Data::INPUT_NAME_FIELD_VALUE . '[' . $formId . ']',
            'imageUrl' => $model->getImgSrc(),
            'refreshUrl' => $refreshUrl,
            'width' => $width,
            'height' => $height,
            'caseSensitive' => $model->isCaseSensitive(),
        ];
    }

    private function isDisplayed(LayoutInterface $layout, string $name): bool
    {
        $display = $layout->getElementProperty($name, 'display');

        return in_array($display, ['', false, null], true) || filter_var($display, FILTER_VALIDATE_BOOLEAN);
    }

    private function originalClass(object $object): string
    {
        return $object instanceof InterceptorInterface ? get_parent_class($object) : $object::class;
    }
}
