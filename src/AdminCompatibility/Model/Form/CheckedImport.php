<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http;
use Magento\ImportExport\Model\History;
use Magento\ImportExport\Model\HistoryFactory;
use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\ResourceModel\Import\Data;
use Magento\Framework\Serialize\Serializer\Serialize;

class CheckedImport
{
    public const PROOF = 'hyva_admin_import_check';
    public const HISTORY = '_import_history_id';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly Data $batches,
        private readonly HistoryFactory $history
    ) {
    }

    public function remember(Http $request, array $checked): ?array
    {
        $fields = array_replace($request->getPostValue(), $checked);
        $key = $this->key($fields);
        if ($key === null || !$this->session->getUser()?->getId()) {
            return null;
        }
        $proof = bin2hex(random_bytes(16));
        $this->session->setData($key, ['proof' => $proof, 'settings' => $this->settings($fields)]);

        return $checked + [self::PROOF => $proof];
    }

    public function key(array $fields): ?string
    {
        $ids = $fields[Import::FIELD_IMPORT_IDS] ?? null;
        if (!is_string($ids) || !preg_match('/\A[1-9]\d{0,9}(?:,[1-9]\d{0,9})*\z/', $ids)) {
            return null;
        }

        return 'hyva_admin_import_' . explode(',', $ids, 2)[0];
    }

    public function matches(string $key, array $fields): bool
    {
        $checked = $this->session->getData($key);
        $proof = $fields[self::PROOF] ?? null;

        return is_string($proof) && is_array($checked) && hash_equals($checked['proof'], $proof)
            && hash_equals($checked['settings'], $this->settings($fields));
    }

    public function remove(string $key): void
    {
        $this->session->unsetData($key);
    }

    public function status(array $fields): string
    {
        if ($fields[self::HISTORY] !== '') {
            $history = $this->history->create()->load($fields[self::HISTORY]);
            if ((int) $history->getUserId() !== (int) $this->session->getUser()?->getId()
                || $history->getExecutionTime() !== History::IMPORT_VALIDATION
            ) {
                return 'unconfirmed';
            }
        }

        $ids = explode(',', $fields[Import::FIELD_IMPORT_IDS]);
        $db = $this->batches->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->batches->getMainTable(), [
            'entity', 'behavior', 'is_processed',
            'fresh' => new \Zend_Db_Expr('TIMESTAMPADD(DAY, 1, updated_at) >= CURRENT_TIMESTAMP()'),
        ])->where('id IN (?)', $ids));
        $fresh = count($rows) === count($ids);
        foreach ($rows as $row) {
            if ((int) $row['is_processed'] || $row['entity'] !== $fields['entity'] || $row['behavior'] !== $fields['behavior']) {
                return 'unconfirmed';
            }
            $fresh = $fresh && (bool) $row['fresh'];
        }

        return $fresh ? 'ready' : 'stale-check';
    }

    private function settings(array $fields): string
    {
        unset($fields[self::PROOF]);
        ksort($fields, SORT_STRING);

        return hash('sha256', $this->serializer->serialize([(int) $this->session->getUser()?->getId(), $fields]));
    }
}
