<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Newsletter\TemplateFilterInput;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\FilterInput;
use Magento\Framework\Validator\EmailAddress;
use Magento\Framework\Validator\IntUtils;
use Magento\Newsletter\Model\Template;

class NewsletterTemplateValidation
{
    public function __construct(
        private readonly Http $request,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundValidate(Template $template, callable $proceed): mixed
    {
        try {
            return $proceed();
        } catch (\Error $error) {
            if (!$this->request->isPost() || !$this->currentTheme->isSwitchedOn() || $this->request->getFullActionName() !== 'newsletter_template_save'
                || !TemplateFilterInput::isMissingErrorCodes($error)
            ) {
                throw $error;
            }

            $rules = [
                'template_code' => [FilterInput::ALLOW_EMPTY => false],
                'template_type' => IntUtils::class,
                'template_sender_email' => EmailAddress::class,
                'template_sender_name' => [FilterInput::ALLOW_EMPTY => false],
            ];
            $data = [];
            foreach (array_keys($rules) as $field) {
                $data[$field] = $template->getDataUsingMethod($field);
            }
            $input = new TemplateFilterInput([], $rules, $data);
            if ($input->isValid()) {
                throw $error;
            }

            $messages = [];
            foreach ($input->getMessages() as $ruleMessages) {
                array_push($messages, ...array_values((array) $ruleMessages));
            }
            throw new LocalizedException(__(implode("\n", $messages)));
        }
    }
}
