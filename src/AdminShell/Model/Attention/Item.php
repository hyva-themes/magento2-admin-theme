<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use InvalidArgumentException;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Phrase;

/**
 * One row in the sidebar's Needs attention panel. Title and description are plain text and always escaped.
 */
final class Item
{
    public const SEVERITY_CRITICAL = MessageInterface::SEVERITY_CRITICAL;
    public const SEVERITY_MAJOR = MessageInterface::SEVERITY_MAJOR;
    public const SEVERITY_MINOR = MessageInterface::SEVERITY_MINOR;
    public const SEVERITY_NOTICE = MessageInterface::SEVERITY_NOTICE;
    public const ID = '/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/';

    /**
     * @param string $id Unique across providers: prefix it with your module, e.g. `acme_payments.key_expiry`.
     *                   A dismissal is remembered per id, so put a version in it when the condition can recur.
     * @param string|Phrase $title One short sentence.
     * @param string|Phrase $description What happens if nobody acts.
     * @param int $severity SEVERITY_CRITICAL and SEVERITY_MAJOR count as urgent.
     * @param Action[] $actions Buttons, in order; actions the admin is not allowed to use are left out.
     * @param string|null $aclResource The item only shows to admins with this resource.
     * @param bool $dismissible Show a dismiss button; the admin will not see this id again.
     * @param int|null $count A number shown beside the title, such as the number of affected records.
     * @param string|null $descriptionHtml Internal: the system message adapter's description. It is sanitised
     *                                     again when rendered; other providers use $description.
     * @param string|null $supersededBy Id of another item; while that item shows, this one is left out.
     */
    public function __construct(
        public readonly string $id,
        public readonly string|Phrase $title,
        public readonly string|Phrase $description = '',
        public readonly int $severity = self::SEVERITY_MAJOR,
        public readonly array $actions = [],
        public readonly ?string $aclResource = null,
        public readonly bool $dismissible = false,
        public readonly ?int $count = null,
        public readonly ?string $descriptionHtml = null,
        public readonly ?string $supersededBy = null
    ) {
        foreach ([$id, $supersededBy ?? 'none'] as $value) {
            if (!preg_match(self::ID, $value)) {
                throw new InvalidArgumentException(sprintf('Invalid Needs attention item id "%s".', $value));
            }
        }
        if (trim((string) $title) === '') {
            throw new InvalidArgumentException(sprintf('Needs attention item "%s" needs a title.', $id));
        }
        if ($severity < self::SEVERITY_CRITICAL || $severity > self::SEVERITY_NOTICE) {
            throw new InvalidArgumentException(sprintf('Invalid severity %d for Needs attention item "%s".', $severity, $id));
        }
        $ids = [];
        foreach ($actions as $action) {
            if (!$action instanceof Action) {
                throw new InvalidArgumentException(sprintf('Needs attention item "%s" has an action that is not an Action.', $id));
            }
            if (isset($ids[$action->id])) {
                throw new InvalidArgumentException(sprintf('Needs attention item "%s" repeats action "%s".', $id, $action->id));
            }
            $ids[$action->id] = true;
        }
    }

    public function isUrgent(): bool
    {
        return $this->severity <= self::SEVERITY_MAJOR;
    }

    public function getAction(string $id): ?Action
    {
        foreach ($this->actions as $action) {
            if ($action->id === $id) {
                return $action;
            }
        }
        return null;
    }

    /**
     * @param Action[] $actions
     */
    public function withActions(array $actions): self
    {
        return new self(
            $this->id,
            $this->title,
            $this->description,
            $this->severity,
            array_values($actions),
            $this->aclResource,
            $this->dismissible,
            $this->count,
            $this->descriptionHtml,
            $this->supersededBy
        );
    }
}
