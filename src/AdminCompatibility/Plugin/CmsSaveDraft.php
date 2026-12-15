<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Cms\EditDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Cms\Controller\Adminhtml\Block\Save as BlockSave;
use Magento\Cms\Controller\Adminhtml\Page\Save as PageSave;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;

class CmsSaveDraft
{
    public function __construct(
        private readonly EditDraft $draft,
        private readonly DataPersistorInterface $data,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(PageSave|BlockSave $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->guard->accepts($request, $action::ADMIN_RESOURCE) || $request->isAjax()
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
        ) {
            return $proceed();
        }
        $post = $request->getPostValue();
        if (!is_array($post) || !is_string($post['title'] ?? null) || !is_string($post['identifier'] ?? null)) {
            return $proceed();
        }
        $kind = $action instanceof PageSave ? 'page' : 'block';
        $idField = $kind . '_id';
        $raw = $post[$idField] ?? null;
        $id = $raw === null ? 0 : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $request->getParam($idField) !== $raw
            || ($flow = $this->draft->flow($request, $kind, $id, 'save')) === null
        ) {
            return $proceed();
        }

        $key = 'cms_' . $kind;
        $previous = $this->data->get($key);
        $before = $this->guard->snapshot();
        $this->data->clear($key);
        try {
            $result = $proceed();
            $failed = $this->data->get($key);
        } finally {
            if ($previous === null) {
                $this->data->clear($key);
            } else {
                $this->data->set($key, $previous);
            }
        }

        if ($this->guard->succeeded($before)) {
            $this->draft->clear($kind, $id, $flow);
        } elseif ($result instanceof Redirect && is_array($failed) && (int) ($failed[$idField] ?? 0) === $id
            && ($failed['identifier'] ?? null) === $post['identifier'] && $this->guard->failed($before)
        ) {
            $this->draft->remember($kind, $id, $flow, $failed, $post);
            $result->setUrl($this->draft->editUrl($kind, $id, $flow));
        } elseif ($failed !== null) {
            $this->data->set($key, $failed);
        }

        return $result;
    }
}
