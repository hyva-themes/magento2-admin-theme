<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Ui;

use Hyva\AdminCompatibility\Model\Ui\RequireJsSource;
use PHPUnit\Framework\TestCase;

class RequireJsSourceTest extends TestCase
{
    private const STOCK = ['required-entry', 'validate-number'];

    public function testReadsMixinsAndReplacementsFromAnOrdinaryConfig(): void
    {
        $config = (new RequireJsSource())->config(<<<'JS'
            /** A comment that mentions mixins: {} is ignored. */
            var config = {
                map: {
                    '*': {
                        alias: 'Vendor_Module/js/thing', // trailing comment
                        'Magento_Ui/js/form/element/abstract': "Vendor_Module/js/abstract"
                    }
                },
                shim: {'vendor/lib': {deps: ['jquery'], init: function (a, b) { return {a: [b, 1]}; }}},
                deps: ['Vendor_Module/js/boot'],
                config: {
                    mixins: {
                        'Magento_Ui/js/form/form': {
                            'Vendor_Module/js/form-mixin': true,
                            'Vendor_Module/js/disabled-mixin': false
                        },
                        'Magento_Ui/js/lib/validation/validator': {'Vendor_Module/js/rules-mixin': true},
                    }
                }
            };
            JS);

        self::assertSame([
            'Magento_Ui/js/form/form' => ['Vendor_Module/js/form-mixin'],
            'Magento_Ui/js/lib/validation/validator' => ['Vendor_Module/js/rules-mixin'],
        ], $config['mixins']);
        self::assertSame('Vendor_Module/js/abstract', $config['map']['Magento_Ui/js/form/element/abstract']);
        self::assertSame('Vendor_Module/js/thing', $config['map']['alias']);
    }

    public function testAConfigWithoutOverridesIsEmpty(): void
    {
        self::assertSame(['mixins' => [], 'map' => []], (new RequireJsSource())->config("var config = {paths: {a: 'b'}};"));
    }

    public function testMixinsThatCannotBeReadStaticallyAreReportedAsUnreadable(): void
    {
        $reader = new RequireJsSource();
        self::assertNull($reader->config("var config = {config: {mixins: buildMixins()}};"));
        self::assertNull($reader->config("var config = {}; config.config = {mixins: {}}; config.config.mixins[target] = {a: true};"));
        self::assertNull($reader->config("var config = {config: {mixins: {'Magento_Ui/js/form/form': {'Vendor/js/m': enabled()}}}};"));
        self::assertNull($reader->config("var mixins = {}; require.config({config: {mixins: mixins}});"));
    }

    public function testAValidatorMixinThatOnlyAddsNewRulesIsRecognised(): void
    {
        $source = <<<'JS'
            define(['jquery'], function ($) {
                return function (validator) {
                    validator.addRule('vendor-code', function (value) { return /^['"a-z]+$/.test(value); }, $.mage.__('Invalid.'));
                    validator.addRule(
                        "vendor-other",
                        function (value) { return !value; },
                        'Empty.'
                    );
                    return validator;
                };
            });
            JS;
        self::assertTrue((new RequireJsSource())->addsOnlyNewRules($source, self::STOCK));
    }

    public function testAValidatorMixinThatChangesExistingBehaviourIsNotRecognised(): void
    {
        $reader = new RequireJsSource();
        $wrap = "return function (validator) { %s return validator; };";
        foreach ([
            "validator.addRule('required-entry', function () { return true; }, '');",
            "var rule = validator.getRule('validate-number'); validator.addRule('vendor-code', rule.handler, '');",
            "validator.addRule(name, function () { return true; }, '');",
            "validator.validate = function () { return {passed: true}; };",
            "validator.addRule('vendor-code', fn, ''); return wrapper.wrap(validator, function (original) { return original(); });",
            "",
        ] as $body) {
            self::assertFalse($reader->addsOnlyNewRules(sprintf($wrap, $body), self::STOCK), $body);
        }
    }

    public function testStockRuleNamesComeFromMagentosRuleFile(): void
    {
        $rules = (new RequireJsSource())->ruleNames("return _.mapObject({\n    'required-entry': [\n fn, ''],\n    \"min_text_length\": [\n fn ]\n});");
        self::assertSame(['required-entry', 'min_text_length'], $rules);
    }
}
