<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Csp;

/**
 * Inline scripts of other modules' blocks that a native page prints, allowed by the hash of their exact text.
 *
 * A block rendered while the page is still being prepared gets no nonce from Magento's SecureHtmlRenderer, because the
 * policy then still allows inline scripts. `NativeCsp` adds these hashes to `script-src` only when the page turns out
 * native, so Magento's original page keeps its policy untouched (a hash in a policy that allows inline scripts would
 * make browsers ignore `'unsafe-inline'` and block every other inline script there).
 */
class NativeInlineScripts
{
    /** @var array<string,string> Base64 SHA-256 hash => algorithm, as `FetchPolicy` takes them. */
    private array $hashes = [];

    /**
     * Allow exactly this script text, as the browser reads it between `<script>` and `</script>`.
     *
     * @param string $script
     * @return void
     */
    public function allow(string $script): void
    {
        if ($script !== '') {
            // Browsers normalise line breaks in the page before they read a script, so hash what they read.
            $script = str_replace(["\r\n", "\r"], "\n", $script);
            $this->hashes[base64_encode(hash('sha256', $script, true))] = 'sha256';
        }
    }

    /**
     * The hashes allowed so far in this request.
     *
     * @return array<string,string>
     */
    public function hashes(): array
    {
        return $this->hashes;
    }

    /**
     * Forget the allowed scripts between requests of a long-running application server.
     *
     * @return void
     */
    public function _resetState(): void
    {
        $this->hashes = [];
    }
}
