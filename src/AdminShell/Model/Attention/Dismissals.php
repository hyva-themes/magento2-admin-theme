<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\FlagManager;

/**
 * Item ids each admin user dismissed, kept in Magento's flag table so they follow the account across browsers.
 */
class Dismissals
{
    private const FLAG = 'hyva_admin_attention_dismissed_';
    private const LIMIT = 200;

    /** @var array<string, int>|null */
    private ?array $ids = null;

    public function __construct(
        private readonly FlagManager $flags,
        private readonly Session $session
    ) {
    }

    public function isDismissed(string $id): bool
    {
        return isset($this->load()[$id]);
    }

    public function dismiss(string $id): void
    {
        $code = $this->code();
        if ($code === null) {
            return;
        }
        $ids = $this->load();
        unset($ids[$id]);
        $ids[$id] = time();
        // Oldest first, so the newest survive when an account dismisses more than the limit.
        $this->ids = array_slice($ids, -self::LIMIT, null, true);
        $this->flags->saveFlag($code, $this->ids);
    }

    /**
     * @return array<string, int>
     */
    private function load(): array
    {
        if ($this->ids === null) {
            $code = $this->code();
            $data = $code === null ? null : $this->flags->getFlagData($code);
            $this->ids = is_array($data) ? array_filter($data, 'is_int') : [];
        }
        return $this->ids;
    }

    private function code(): ?string
    {
        $user = $this->session->getUser();
        $id = $user ? (int) $user->getId() : 0;
        return $id > 0 ? self::FLAG . $id : null;
    }
}
