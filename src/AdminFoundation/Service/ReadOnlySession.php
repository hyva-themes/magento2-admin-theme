<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Service;

use Magento\Framework\Data\Form\FormKey;

/**
 * Lets a request keep reading the admin session without holding its lock.
 *
 * With session locking (the default for files and Redis), every request waits for the one before it to release the
 * session, so a slow read-only request holds up page loads and actions started meanwhile. Closing the session is not
 * enough: Magento session objects start the session again when they are created, which takes the lock back for the
 * rest of the request. So the session is closed and then opened again over a handler that serves the data it already
 * had and writes nothing: it stays active, nothing starts it again, and no lock is held.
 *
 * Only for requests that read the session; anything written to it afterwards is dropped. Session objects created
 * before or after the release keep reading the same data. The form key is created first, because signed backend URLs
 * read it and creating it later would be a write that is lost.
 *
 * Safe to call more than once, and does nothing when no session is active.
 */
class ReadOnlySession
{
    private bool $released = false;

    public function __construct(private readonly FormKey $formKey)
    {
    }

    // phpcs:disable Magento2.Functions.DiscouragedFunction.Discouraged -- Swap the active PHP session to a read-only handler.
    public function release(): void
    {
        if ($this->released || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $this->formKey->getFormKey();
        $data = (string) session_encode();
        session_write_close();
        session_set_save_handler(new class($data) implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface {
            public function __construct(private readonly string $data)
            {
            }

            public function open(string $path, string $name): bool
            {
                return true;
            }

            public function close(): bool
            {
                return true;
            }

            public function read(string $id): string
            {
                return $this->data;
            }

            public function write(string $id, string $data): bool
            {
                return true;
            }

            public function destroy(string $id): bool
            {
                return true;
            }

            public function gc(int $max_lifetime): int
            {
                return 0;
            }

            public function validateId(string $id): bool
            {
                return true;
            }

            public function updateTimestamp(string $id, string $data): bool
            {
                return true;
            }
        }, false);
        // The cookie and cache headers were sent by the first start; this one only restores the data.
        session_start(['use_cookies' => 0, 'cache_limiter' => '']);
        $this->released = true;
    }
    // phpcs:enable Magento2.Functions.DiscouragedFunction.Discouraged
}
