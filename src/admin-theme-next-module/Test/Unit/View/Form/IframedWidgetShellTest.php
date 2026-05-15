<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\View\Form;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

/**
 * Structural tests for the reusable iframed-widget shell template
 * (`src/theme-admin-next/Magento_Ui/templates/form/widget/iframed-widget.phtml`).
 *
 * The shell is the canonical bridge for legacy widgets we keep on the legacy
 * theme and iframe in. The protocol (sessionStorage handoff under
 * `hyva-editor-{requestId}` plus `hyva-editor-save` / `hyva-editor-cancel`
 * postMessage events) is documented in `docs/iframed-widgets.md`. These
 * tests pin the rendered HTML to that contract so future refactors can't
 * silently break the bridge.
 *
 * Tests render the template directly via an output buffer with stub `$block`
 * + `$escaper` locals — no DI container, no Magento bootstrap. The
 * assertions are intentionally substring-based rather than DOM-based: the
 * shell uses inline Alpine handlers that are themselves load-bearing strings
 * the parent's `$event` listener parses, so the precise textual form is
 * what we want to pin.
 */
class IframedWidgetShellTest extends TestCase
{
    private const TEMPLATE_PATH = __DIR__
        . '/../../../../../theme-admin-next/Magento_Ui/templates/form/widget/iframed-widget.phtml';

    public function testRenderEmitsModalIframeAndInputUnderConfiguredNames(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        $this->assertStringContainsString(
            'data-hyva-iframed-widget="content"',
            $html,
            'shell root carries the field-name discriminator as a data-* hook'
        );
        $this->assertStringContainsString(
            'data-hyva-iframed-widget-modal="content"',
            $html,
            'modal node is tagged with the field-name so multiple widgets are addressable'
        );
        $this->assertStringContainsString(
            ':src="frameUrl"',
            $html,
            'iframe binds its src to the Alpine `frameUrl` state minted on open'
        );
        $this->assertStringContainsString(
            'name="content"',
            $html,
            'hidden textarea is emitted under the configured input_name'
        );
        $this->assertStringContainsString(
            'data-hyva-iframed-widget-input="content"',
            $html,
            'hidden input carries the field-name hook for the test selector contract'
        );
    }

    public function testRenderEmitsHyvaEditorSaveAndCancelHandlersBoundToFieldName(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'description',
            'input_name'       => 'product[description]',
            'model_expression' => "formState['description']",
        ]);

        // Field-name discriminator is JSON-encoded into the message handler
        // string so the same-origin guard's equality check can compare
        // against a string literal. Pin both the guard and the two event
        // branches.
        $this->assertStringContainsString(
            '$event.data.field !== &quot;description&quot;',
            $html,
            'message handler discriminates on the configured field_name'
        );
        $this->assertStringContainsString(
            '$event.data.type === &#039;hyva-editor-save&#039;',
            $html,
            'save branch listens for the canonical hyva-editor-save event'
        );
        $this->assertStringContainsString(
            '$event.data.type === &#039;hyva-editor-cancel&#039;',
            $html,
            'cancel branch listens for the canonical hyva-editor-cancel event'
        );
        $this->assertStringContainsString(
            "formState[&#039;description&#039;] = String(\$event.data.value || &#039;&#039;)",
            $html,
            'save branch writes value into the configured model_expression'
        );
        $this->assertStringContainsString(
            "\$event.origin !== window.location.origin",
            $html,
            'same-origin guard is present — non-negotiable per the protocol'
        );
    }

    public function testRenderEmitsSessionStorageHandoffOnOpen(): void
    {
        $html = $this->renderShell([
            'frame_url'            => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'           => 'content',
            'input_name'           => 'content',
            'model_expression'     => "formState['content']",
            'request_id_namespace' => 'wysiwyg-content',
        ]);

        $this->assertStringContainsString(
            "sessionStorage.setItem(&#039;hyva-editor-&#039; + requestId",
            $html,
            'open handler seeds sessionStorage under the documented hyva-editor-{requestId} key'
        );
        $this->assertStringContainsString(
            "requestId = &quot;wysiwyg-content&quot; + &#039;-&#039; + Date.now().toString()",
            $html,
            'request id is namespaced by the configured request_id_namespace'
        );
        $this->assertStringContainsString(
            "&#039;request_id=&#039; + encodeURIComponent(requestId)",
            $html,
            'iframe URL carries request_id as a query parameter'
        );
    }

    public function testRequestIdNamespaceDefaultsToFieldNameWhenOmitted(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=heading',
            'field_name'       => 'heading',
            'input_name'       => 'heading',
            'model_expression' => "formState['heading']",
        ]);

        $this->assertStringContainsString(
            "requestId = &quot;heading&quot; + &#039;-&#039; + Date.now().toString()",
            $html,
            'omitted request_id_namespace falls back to the field_name'
        );
    }

    public function testRenderOmitsHiddenInputWhenInputNameIsEmpty(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            // No input_name — the caller is rendering the value-carrying
            // input themselves (e.g. a complex widget posting multiple
            // fields). The shell must NOT emit a stray hidden textarea
            // that would collide with the caller's inputs.
            'model_expression' => "formState['content']",
        ]);

        $this->assertStringNotContainsString(
            'data-hyva-iframed-widget-input',
            $html,
            'no hidden value-carrying input is rendered when input_name is empty'
        );
    }

    public function testRenderOmitsPreviewWhenShowPreviewIsFalse(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
            'show_preview'     => false,
        ]);

        $this->assertStringNotContainsString(
            'x-text="formState',
            $html,
            'preview block (the x-text node) is omitted when show_preview is false'
        );
    }

    public function testRenderBailsWhenRequiredKeysAreMissing(): void
    {
        $html = $this->renderShell([
            // Missing frame_url, field_name, model_expression — the shell
            // must render nothing rather than emit a broken bridge that
            // would postMessage to nobody.
        ]);

        $this->assertSame('', trim($html));
    }

    public function testRenderBailsWhenWidgetConfigIsNotAnArray(): void
    {
        $html = $this->renderShellWithRawConfig('not an array');

        $this->assertSame('', trim($html));
    }

    public function testRenderAppendsRequestIdAsFirstQueryParamWhenFrameUrlIsBare(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        $this->assertStringContainsString(
            ".indexOf(&#039;?&#039;) === -1 ? &#039;?&#039; : &#039;&amp;&#039;",
            $html,
            'shell appends request_id with `?` when frame_url has no query string, `&` otherwise'
        );
    }

    public function testRenderDeclaresSaveAndOpenTimestampsForDraftCollector(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        // The on-submit draft collector
        // (window.hyvaFormSerialiser.collectIframedWidgetDrafts) reads
        // `lastSaveAt` and `lastOpenedAt` off each shell's Alpine state to
        // decide whether to scrape the iframe or trust the already-saved
        // value. Both keys must be declared in x-data and updated by the
        // open/save handlers so the collector can apply its gating rule.
        $this->assertStringContainsString(
            'lastSaveAt: 0',
            $html,
            'shell declares lastSaveAt in x-data so the collector can detect saves'
        );
        $this->assertStringContainsString(
            'lastOpenedAt: 0',
            $html,
            'shell declares lastOpenedAt in x-data so the collector can detect reopens'
        );
    }

    public function testRenderStampsLastSaveAtOnHyvaEditorSave(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        // The save branch must stamp lastSaveAt to Date.now() so the
        // collector's `lastSaveAt >= lastOpenedAt` rule correctly skips
        // iframes whose saved value is already authoritative.
        $this->assertStringContainsString(
            'lastSaveAt = Date.now()',
            $html,
            'save handler stamps lastSaveAt so the on-submit collector can defer to the saved value'
        );
    }

    public function testRenderStampsLastOpenedAtOnOpen(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        // The open handler must stamp lastOpenedAt so the collector knows
        // the user reopened the iframe after the last save and a fresh
        // scrape should override the older saved value.
        $this->assertStringContainsString(
            'lastOpenedAt = Date.now()',
            $html,
            'open handler stamps lastOpenedAt so reopens override prior saves'
        );
    }

    public function testRenderTagsIframeAndShellWithFieldNameForCollectorLookup(): void
    {
        $html = $this->renderShell([
            'frame_url'        => '/admin/hyva_admin_next/editor/index?field=content',
            'field_name'       => 'content',
            'input_name'       => 'content',
            'model_expression' => "formState['content']",
        ]);

        // The collector walks `[data-hyva-iframed-widget]` shells and within
        // each finds the iframe via `[data-hyva-iframed-widget-frame]`.
        // Both attributes are part of the protocol contract.
        $this->assertStringContainsString(
            'data-hyva-iframed-widget-frame="content"',
            $html,
            'iframe carries the field-name hook so the collector can find it inside the shell'
        );
        $this->assertStringContainsString(
            'data-hyva-iframed-widget-field-name="content"',
            $html,
            'shell carries an explicit field-name attribute for collector lookups'
        );
    }

    /**
     * @param array<string, mixed> $widgetConfig
     */
    private function renderShell(array $widgetConfig): string
    {
        return $this->renderShellWithRawConfig($widgetConfig);
    }

    private function renderShellWithRawConfig(mixed $widgetConfig): string
    {
        $block = new class ($widgetConfig) extends Template {
            public function __construct(private readonly mixed $widgetConfig)
            {
                // Skip parent constructor — we don't need the DI context for
                // a substring-style template render.
            }

            public function getData($key = '', $index = null)
            {
                if ($key === 'widget_config') {
                    return $this->widgetConfig;
                }
                return parent::getData($key, $index);
            }
        };

        $escaper = new StubEscaper();

        ob_start();
        try {
            include self::TEMPLATE_PATH;
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }
}

/**
 * Minimal Escaper stub.
 *
 * The shell template only exercises `escapeHtml`, `escapeHtmlAttr`, and
 * `escapeJs`. We model them as Magento's real Escaper does for the inputs the
 * tests pass (no edge-case unicode, no malformed UTF-8): `htmlspecialchars`
 * with `ENT_QUOTES | ENT_HTML5` matches the attribute-encoding `escapeHtmlAttr`
 * produces for strings containing `"`, `'`, `<`, `>`, `&`. `escapeJs` is a
 * no-op for the simple ASCII paths the tests use.
 */
class StubEscaper extends Escaper
{
    public function __construct()
    {
        // Skip parent constructor — Escaper expects logger / translator that
        // we don't have in unit-test isolation.
    }

    public function escapeHtml($data, $allowedTags = null): string
    {
        if (is_array($data)) {
            return '';
        }
        return htmlspecialchars((string) $data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function escapeHtmlAttr($data, $escapeSingleQuote = true): string
    {
        return htmlspecialchars((string) $data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function escapeJs($string): string
    {
        return (string) $string;
    }

    public function escapeUrl($string): string
    {
        return htmlspecialchars((string) $string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
