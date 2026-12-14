<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\DocumentDraft;
use Hyva\AdminCompatibility\Model\Sales\SelfContainedScript;
use PHPUnit\Framework\TestCase;

class SelfContainedScriptTest extends TestCase
{
    /** Mollie's `payment_hold_warning.phtml` script as it renders (Mollie_Payment 2.x). */
    public const MOLLIE = '
    (() => {
        let warningElement = document.querySelector(\'.mollie-manual-capture-warning\');
        let fields = Array.from(document.querySelectorAll(\'.qty-item\'));
        fields.forEach(function (item) {
            item.addEventListener(\'change\', function (event) {
                checkFields();
            });
        });

        function checkFields() {
            const alteredFields = fields.filter(element => {
                return element.value != element.defaultValue;
            })

            warningElement.style.display = alteredFields.length ? \'block\' : \'none\';
        }

        checkFields();
    })();
';

    public function testAcceptsMolliesWarningScriptOnTheShipmentFormWithItsStockHooks(): void
    {
        $known = DocumentDraft::FORM_HOOKS['shipment'] + ['classes' => []];
        $known['classes'][] = 'mollie-manual-capture-warning';

        self::assertNull((new SelfContainedScript())->blocker(self::MOLLIE, $known));
    }

    public function testRejectsAScriptThatLooksUpWhatTheNativeFormDoesNotHave(): void
    {
        $script = new SelfContainedScript();
        $mollie = ['classes' => ['mollie-manual-capture-warning']];
        $invoice = DocumentDraft::FORM_HOOKS['invoice'];
        $invoice['classes'][] = 'mollie-manual-capture-warning';

        // The invoice form's quantity inputs are `.qty-input`, as on Magento's page; `.qty-item` is the shipment's.
        self::assertSame(['script-target', '.qty-item'], $script->blocker(self::MOLLIE, $invoice));
        self::assertSame(['script-target', '.qty-item'], $script->blocker(self::MOLLIE, $mollie));
        $cases = [
            'document.querySelector(".order-shipment-table tr")' => '.order-shipment-table tr',
            'document.querySelectorAll("input:checked")' => 'input:checked',
            'document.getElementById("order-history_form")' => 'order-history_form',
            'document.querySelector("[data-vendor]")' => '[data-vendor]',
            'document.querySelector(selector)' => 'dynamic selector',
            'document.querySelector(`.qty-item`)' => 'dynamic selector',
            'document.querySelector(".a, .b\\\\:c")' => 'dynamic selector',
        ];
        foreach ($cases as $code => $detail) {
            self::assertSame(
                ['script-target', $detail],
                $script->blocker($code, DocumentDraft::FORM_HOOKS['shipment']),
                $code
            );
        }
    }

    public function testAcceptsLookupsOfStockHooksFormFieldsAndTheBlocksOwnMarkup(): void
    {
        $known = DocumentDraft::FORM_HOOKS['creditmemo']
            + ['tags' => ['div'], 'attributes' => ['data-vendor-note']];
        $code = 'const form = document.getElementById("edit_form");'
            . 'form.querySelectorAll(\'input[name^="creditmemo[items]"]\');'
            . 'document.querySelector("#edit_form .submit-button, button.update-totals-button");'
            . 'document.getElementsByClassName("qty-input");'
            . 'document.getElementsByName("creditmemo[send_email]");'
            . 'document.querySelector("div[data-vendor-note]").hidden = false;'
            . 'el.closest("form"); console.log(fetch, setTimeout(go, 10));';

        self::assertNull((new SelfContainedScript())->blocker($code, $known));
    }

    public function testRejectsAScriptThatNeedsMagentosScriptRuntime(): void
    {
        $cases = [
            'require' => [
                'require(["jquery"], function ($) { $(".x").hide(); });',
                'define("x", [], function () {});',
                'requirejs.config({});',
            ],
            'jquery' => ['jQuery(".qty-item").on("change", go);', '$(".qty-item")', '$.ajax({})'],
            'prototype' => [
                'new Ajax.Request(url, {});',
                'Event.observe(window, "load", go);',
                'var X = Class.create();',
            ],
            'knockout' => ['ko.applyBindings({});'],
            'magento-widget' => ['el.setAttribute("data-mage-init", "{}");', 'var t = "text/x-magento-init";'],
            'magento-global' => ['new varienForm("edit_form");', 'post({form_key: FORM_KEY});', 'editForm.submit();'],
            'eval' => ['eval("go()");', 'new Function("go()");', 'setTimeout("go()", 10);'],
            'module' => ['import("./x.js");', "import x from './x.js';"],
            'markup-injection' => [
                'el.innerHTML = "<b>x</b>";',
                'el.insertAdjacentHTML("beforeend", html);',
                'document.write("x");',
                'el.setAttribute("style", "display:none");',
                'el.setAttribute(\'onclick\', "go()");',
            ],
        ];
        $script = new SelfContainedScript();
        foreach ($cases as $needs => $codes) {
            foreach ($codes as $code) {
                self::assertSame(['script-runtime', $needs], $script->blocker($code, []), $code);
            }
        }
    }
}
