<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Review\Controller\Adminhtml\Product\Post;
use Magento\Review\Controller\Adminhtml\Product\Save;
use Magento\Review\Model\ResourceModel\Review as ReviewResource;
use Magento\Review\Model\Review;
use Magento\Review\Model\ReviewFactory;

class EditDraft
{
    private const FLOW = 'hyva_admin_review_flow';
    private const PROOF = 'hyva_admin_review_proof';
    private const DISCARD = 'hyva_admin_review_discard';
    private const PICKER_STORE = 'hyva_admin_review_picker_store';
    private const TEXT_FIELDS = ['title', 'nickname', 'detail'];

    private array $saving = [];
    private bool $saved = false;

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly ReviewAccess $access,
        private readonly ReviewFactory $reviews,
        private readonly UrlInterface $urls,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly ManagerInterface $messages,
        private readonly Serialize $serializer,
        private readonly ReviewContext $reviewContext
    ) {
    }

    public function prepare(Http $request, array $context): array
    {
        $creating = isset($context['product_id']);
        $editor = $creating ? 'new' : 'edit';
        $flow = $this->flow($request, $context, $editor) ?? bin2hex(random_bytes(16));
        $key = $this->key($context, $flow);
        $result = ['action' => $this->url($context, $flow, $creating ? 'post' : 'save'), 'values' => []];
        $draft = $this->data->get($key);
        if (!is_array($draft)) {
            return $result;
        }
        $proof = $this->sign($context, $flow, self::DISCARD . ':' . $draft['revision']);
        $discard = $request->getQueryValue(self::DISCARD);
        if (is_string($discard) && hash_equals($proof, $discard)) {
            $this->data->clear($key);
            return $result;
        }

        return [
            'action' => $result['action'],
            'values' => $draft['values'],
            'reset' => $this->url($context, $flow, $editor, [self::DISCARD => $proof]),
        ];
    }

    public function aroundExecute(Save|Post $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $creating = $action instanceof Post;
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax() || !$this->validator->validate($request)
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            || ($context = $this->saveContext($request, $creating)) === null
            || ($flow = $this->flow($request, $context, $creating ? 'post' : 'save')) === null
            || ($values = $this->values($request, $creating)) === null
        ) {
            return $proceed();
        }

        if (!$this->canSave($context, $creating)) {
            return $proceed();
        }

        $errors = $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_ERROR);
        $this->saving = $context;
        try {
            $result = $proceed();
            $saved = $this->saved;
        } finally {
            $this->saving = [];
            $this->saved = false;
        }

        $key = $this->key($context, $flow);
        if ($saved) {
            $this->data->clear($key);
        } elseif ($result instanceof Redirect
            && $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_ERROR) > $errors
        ) {
            $this->data->set($key, ['revision' => bin2hex(random_bytes(16)), 'values' => $values]);
            $result->setUrl($this->url($context, $flow, $creating ? 'new' : 'edit'));
        }

        return $result;
    }

    public function afterSave(ReviewResource $resource, mixed $result, AbstractModel $entity): mixed
    {
        if ($this->saving && $entity instanceof Review && $entity->getId()) {
            $this->saved = $this->saved || (isset($this->saving['id'])
                ? $this->saving['id'] === (int) $entity->getId()
                : !$entity->getOrigData('review_id') && $this->saving['product_id'] === (int) $entity->getEntityPkValue());
        }

        return $result;
    }

    private function canSave(array $context, bool $creating): bool
    {
        if ($creating) {
            return $this->access->canManageAll();
        }
        $review = $this->reviews->create()->load($context['id']);

        return $review->getId() && $this->access->canEdit($review);
    }

    private function saveContext(Http $request, bool $creating): ?array
    {
        $context = $this->reviewContext->read($request, $creating);
        if (!$creating || $context === null) {
            return $context;
        }
        if (!isset($context['product_id']) || (string) $context['product_id'] !== $request->getPostValue('product_id')) {
            return null;
        }
        $store = $request->getQueryValue(self::PICKER_STORE);
        if ($store === null) {
            return $context;
        }
        $id = filter_var($store, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $id === false ? null : ['product_id' => $context['product_id'], 'store' => $id] + $context;
    }

    private function values(Http $request, bool $creating): ?array
    {
        $post = $request->getPostValue();
        $stores = $creating ? 'select_stores' : 'stores';
        $allowed = [...self::TEXT_FIELDS, 'status_id', $stores, 'ratings', 'form_key', 'validate_rating',
            ...($creating ? ['product_id', 'ret'] : ['next_item'])];
        if (!is_array($post) || array_diff(array_keys($post), $allowed)) {
            return null;
        }
        foreach ($post as $name => $value) {
            if ($request->getParam($name) !== $value) {
                return null;
            }
        }

        $values = [];
        foreach (self::TEXT_FIELDS as $name) {
            if (!is_string($post[$name] ?? null) || strlen($post[$name]) > 65535) {
                return null;
            }
            $values[$name] = $post[$name];
        }
        foreach (['stores' => $stores, 'ratings' => 'ratings'] as $field => $name) {
            $options = $post[$name] ?? [];
            if (!is_array($options) || count($options) > 200) {
                return null;
            }
            foreach ($options as $key => $option) {
                if (!is_int($key) || $key < 0 || !is_string($option) || !preg_match('/\A[0-9]{1,10}\z/', $option)) {
                    return null;
                }
            }
            $values[$field] = $options;
        }
        $status = $post['status_id'] ?? null;
        if (!is_string($status) || !ctype_digit($status)) {
            return null;
        }
        $values['status_id'] = $status;

        return strlen($this->serializer->serialize($values)) <= 131072 ? $values : null;
    }

    private function flow(Http $request, array $context, string $action): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow)
            && is_string($proof) && hash_equals($this->sign($context, $flow, $action), $proof) ? $flow : null;
    }

    private function url(array $context, string $flow, string $action, array $query = []): string
    {
        $params = $context;
        if ($action === 'post') {
            $params = [];
            if (isset($context['store'])) {
                $query[self::PICKER_STORE] = $context['store'];
            }
        }

        return $this->urls->getUrl('review/product/' . $action, $params + [
            '_query' => [self::FLOW => $flow, self::PROOF => $this->sign($context, $flow, $action)] + $query,
        ]);
    }

    private function key(array $context, string $flow): string
    {
        return self::PROOF . '_' . hash('sha256', $this->serializer->serialize($context)) . '_' . $flow;
    }

    private function sign(array $context, string $flow, string $action): string
    {
        return $this->encryptor->hash($this->key($context, $flow) . ':' . $action . ':' . $this->formKey->getFormKey());
    }
}
