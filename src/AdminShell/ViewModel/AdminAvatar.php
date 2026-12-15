<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Hyva\AdminShell\Model\Avatar\AvatarStorage;
use Hyva\AdminShell\Model\Avatar\Initials;
use Hyva\AdminShell\Ui\Styles;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;

/**
 * An admin's avatar: their profile picture, or their initials when they have none.
 *
 * $avatar = $viewModels->require(AdminAvatar::class);
 * echo $avatar->renderHtml($userId, 'size-8 text-caption'); // null: the signed-in admin
 *
 * Every rendered avatar carries data-admin-avatar="<user id>", so a script can swap the picture in place.
 */
class AdminAvatar implements ArgumentInterface
{
    /** @var array<int, array{userId: int, name: string, username: string, initials: string, url: ?string}|null> */
    private array $avatars = [];

    public function __construct(
        private readonly Session $session,
        private readonly UserFactory $users,
        private readonly AvatarStorage $storage,
        private readonly Escaper $escaper,
        private readonly Styles $styles
    ) {
    }

    /**
     * The admin's display name ("First Last", or the username), initials and picture URL (null when none),
     * or null when there's no such admin.
     *
     * @return array{userId: int, name: string, username: string, initials: string, url: ?string}|null
     */
    public function get(?int $userId = null): ?array
    {
        $current = $this->session->getUser();
        $userId ??= (int) $current?->getId();
        if ($userId <= 0) {
            return null;
        }
        if (!array_key_exists($userId, $this->avatars)) {
            $user = $current && (int) $current->getId() === $userId ? $current : $this->users->create()->load($userId);
            $this->avatars[$userId] = $user->getId() ? $this->describe($user) : null;
        }

        return $this->avatars[$userId];
    }

    /**
     * Whether a picture can be uploaded as WebP besides JPEG and PNG (it depends on Magento's image adapter).
     */
    public function acceptsWebp(): bool
    {
        return $this->storage->acceptsWebp();
    }

    /**
     * The avatar as a decorative circle (aria-hidden: put the admin's name beside it or in an aria-label). Pass the
     * size and text size, such as "size-6 text-micro" or "size-9 text-body". Pass $eager for an avatar shown above
     * the fold on every page (the header's); others load lazily.
     */
    public function renderHtml(?int $userId = null, string $classes = '', bool $eager = false): string
    {
        $avatar = $this->get($userId);
        if ($avatar === null) {
            return '';
        }

        $image = $avatar['url'] === null ? '' : sprintf(
            '<img class="%s" src="%s" alt="" loading="%s" decoding="async">',
            $this->escaper->escapeHtmlAttr($this->styles->get('control.avatar-image')),
            $this->escaper->escapeUrl($avatar['url']),
            $eager ? 'eager' : 'lazy'
        );

        return sprintf(
            '<span class="%s" data-admin-avatar="%d" aria-hidden="true">%s%s</span>',
            $this->escaper->escapeHtmlAttr(trim($this->styles->get('control.avatar') . ' ' . $classes)),
            $avatar['userId'],
            $this->escaper->escapeHtml($avatar['initials']),
            $image
        );
    }

    /**
     * @return array{userId: int, name: string, username: string, initials: string, url: ?string}
     */
    private function describe(User $user): array
    {
        $first = (string) $user->getFirstName();
        $last = (string) $user->getLastName();
        $username = (string) $user->getUserName();
        $userId = (int) $user->getId();

        return [
            'userId' => $userId,
            'name' => Initials::name($first, $last, $username),
            'username' => $username,
            'initials' => Initials::of($first, $last, $username),
            'url' => $this->storage->url($userId),
        ];
    }
}
