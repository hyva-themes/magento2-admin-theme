<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ScopeValidatorInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Theme\Controller\Adminhtml\Design\Config\Save;
use Magento\Theme\Model\Design\Config\MetadataProviderInterface;

class ConfigurationDraft
{
    public const RESOURCE = 'Magento_Config::config_design';
    public const DISCARD = 'hyva_admin_design_discard';
    private const STOCK_KEY = 'theme_design_config';
    private const PROOF = 'hyva_admin_design_draft';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly DataPersistorInterface $data,
        private readonly Validator $validator,
        private readonly ScopeValidatorInterface $scopes,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly MetadataProviderInterface $metadata,
        private readonly ConfigurationImages $images,
        private readonly ConfigurationRules $rules
    ) {
    }

    public function hasStockDraft(string $scope, int $id): bool
    {
        return $this->isScope($this->data->get(self::STOCK_KEY), $scope, $id);
    }

    public function afterExecute(Save $action, mixed $result): mixed
    {
        $request = $action->getRequest();
        if (!$result instanceof Redirect || !$request instanceof Http || !$request->isPost()) {
            return $result;
        }
        $post = $request->getPostValue();
        $scope = $post['scope'] ?? null;
        $id = $post['scope_id'] ?? null;
        if (!in_array($scope, ['default', 'websites', 'stores'], true)
            || !is_string($id) || !ctype_digit($id) || $id !== $request->getParam('scope_id')
            || $scope !== $request->getParam('scope') || !$this->scopes->isValidScope($scope, $id)
            || !is_string($post['form_key'] ?? null) || $post['form_key'] !== $request->getParam('form_key')
            || !$this->authorization->isAllowed(self::RESOURCE) || !$this->validator->validate($request)
        ) {
            return $result;
        }

        $id = (int) $id;
        $stock = $this->data->get(self::STOCK_KEY);
        $proof = $request->getQueryValue(self::PROOF);
        $slot = $this->slot($scope, $id);
        if (!$stock) {
            $slot->clear();
        } elseif ($this->isScope($stock, $scope, $id) && is_string($proof)
            && $proof === ($stock[self::PROOF] ?? null) && $slot->verifies(self::PROOF, $proof)
        ) {
            $slot->save(array_intersect_key($post, $this->metadata->get()));
            $this->data->clear(self::STOCK_KEY);
        }

        return $result;
    }

    public function restore(array $editor, mixed $discard): array
    {
        $scope = $editor['scope'];
        $id = $editor['scopeId'];
        $slot = $this->slot($scope, $id);
        $editor['action'] = $this->urls->getUrl('theme/design_config/save', [
            '_query' => [self::PROOF => $slot->sign(self::PROOF)],
        ]);
        $editor['discard'] = null;
        $editor['missingImages'] = [];
        $token = $slot->discardProof(self::DISCARD);
        if ($token === null) {
            return $editor;
        }
        if (is_string($discard) && hash_equals($token, $discard)) {
            $slot->clear();
            return $editor;
        }
        $values = $slot->values();
        $editor['discard'] = $this->urls->getUrl('theme/design_config/edit', [
            'scope' => $scope, 'scope_id' => $id, '_query' => [self::DISCARD => $token],
        ]);
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if (empty($field['name']) || !empty($field['disabled'])) {
                    continue;
                }
                $value = $values[$field['name']] ?? null;
                if ($field['type'] === 'image') {
                    $image = $this->images->restore($field, $value, $scope, $id);
                    if ($image === false) {
                        $editor['missingImages'][] = $field['label'];
                    } else {
                        $field['current'] = $image;
                    }
                } elseif ($field['type'] === 'user_agent_rules') {
                    $field['rows'] = $this->rules->rows($value ?? []) ?? $field['rows'];
                } elseif (is_string($value)) {
                    $field['value'] = $value;
                }
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    private function isScope(mixed $data, string $scope, int $id): bool
    {
        if (!is_array($data) || ($data['scope'] ?? null) !== $scope) {
            return false;
        }
        $scopeId = $data['scope_id'] ?? null;

        return (is_int($scopeId) || is_string($scopeId)) && (string) $scopeId === (string) $id;
    }

    private function slot(string $scope, int $id): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $scope, $id);
    }
}
