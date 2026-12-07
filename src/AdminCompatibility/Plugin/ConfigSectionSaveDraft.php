<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\Config\Backend\Baseurl;
use Magento\Config\Model\Config\Backend\Currency\Allow;
use Magento\Config\Model\Config\Backend\Currency\Base;
use Magento\Config\Model\Config\Backend\Currency\DefaultCurrency;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Url\Helper\Data as UrlHelper;
use Magento\Framework\Validator\Exception as ValidatorException;
use Magento\OrderCancellation\Model\Config\Backend\Reasons;
use Magento\Securitytxt\Model\Config\Backend\SecureUrl;
use Psr\Log\LoggerInterface;

class ConfigSectionSaveDraft
{
    private ?array $validation = null;
    private bool $tracking = false;

    public function __construct(
        private readonly SectionDraft $drafts,
        private readonly SectionForm $forms,
        private readonly Validator $formKey,
        private readonly UrlHelper $urls,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $section = $request->getParam('section');
        if (!$request instanceof Http || !$request->isPost() || LegacyFrame::isRequested($request)
            || !is_string($section) || !$this->drafts->supports($section)
            || !($flow = $this->drafts->flow($request->getQueryValue(SectionDraft::FLOW)))
        ) {
            return $proceed();
        }
        $candidate = null;
        try {
            $candidate = $this->prepare($request, $section, $flow);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot prepare the Hyvä Admin configuration draft.', ['exception' => $error::class]);
        }
        if ($candidate === null) {
            return $proceed();
        }

        [$form, $fields, $snapshot] = $candidate;
        $this->validation = null;
        $this->tracking = true;
        try {
            $result = $proceed();
        } finally {
            $this->tracking = false;
        }

        try {
            if ($result instanceof Redirect && $this->validation !== null
                && $this->drafts->isRejection($form, $fields, ...$this->validation)
                && $snapshot === $this->drafts->snapshot($form)
            ) {
                $this->drafts->remember($form, $flow, $fields, $snapshot);
                $result->setUrl($this->urls->addRequestParam(RedirectTarget::url($result), [SectionDraft::FLOW => $flow]));
            } else {
                $this->drafts->clear($form, $flow);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot remember the Hyvä Admin configuration draft.', ['exception' => $error::class]);
        }

        return $result;
    }

    public function aroundBeforeSave(Value $subject, callable $proceed): mixed
    {
        if (!$this->tracking || (!$subject instanceof SecureUrl && !$subject instanceof Baseurl && !$subject instanceof Reasons)) {
            return $proceed();
        }
        try {
            return $proceed();
        } catch (LocalizedException $error) {
            if ($subject instanceof Baseurl || $subject instanceof Reasons || $error instanceof ValidatorException) {
                $backend = match (true) {
                    $subject instanceof Baseurl => Baseurl::class,
                    $subject instanceof Reasons => Reasons::class,
                    default => SecureUrl::class,
                };
                $this->validation = [(string) $subject->getPath(), $backend];
            }
            throw $error;
        }
    }

    public function aroundAfterSave(Value $subject, callable $proceed): mixed
    {
        $backend = match (true) {
            $subject instanceof Allow => Allow::class,
            $subject instanceof Base => Base::class,
            $subject instanceof DefaultCurrency => DefaultCurrency::class,
            default => null,
        };
        if (!$this->tracking || $backend === null) {
            return $proceed();
        }
        try {
            return $proceed();
        } catch (LocalizedException $error) {
            $this->validation = [(string) $subject->getPath(), $backend];
            throw $error;
        }
    }

    private function prepare(Http $request, string $section, string $flow): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || array_diff(array_keys($post), ['form_key', 'groups', 'config_state'])
            || !is_array($post['groups'] ?? null) || $request->getFiles('groups')
            || !is_string($post['form_key'] ?? null) || $post['form_key'] !== $request->getParam('form_key')
            || !$this->formKey->validate($request)
        ) {
            return null;
        }

        $form = $this->forms->get($section);
        if ($form === null || !$this->drafts->accepts($form, $flow, $request->getQueryValue(SectionDraft::PROOF))
            || ($fields = $this->drafts->capture($form, $post['groups'])) === null
        ) {
            return null;
        }

        return [$form, $fields, $this->drafts->snapshot($form)];
    }
}
