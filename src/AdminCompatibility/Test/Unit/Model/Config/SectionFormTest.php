<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\LockedRows;
use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Config\PreparedFormFactory;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Model\Config\Structure;
use PHPUnit\Framework\TestCase;

class SectionFormTest extends TestCase
{
    public function testARecoveredDraftsValuesDecideWhatIsPrintedHidden(): void
    {
        $rule = [['id' => 'web_group_switch', 'values' => ['1'], 'negative' => false]];
        $section = [
            'groups' => [[
                'kind' => 'group', 'id' => 'web_group', 'depends' => [], 'dependencyHidden' => false, 'items' => [
                    // Saved as Yes, recovered from the draft as No.
                    ['kind' => 'field', 'id' => 'web_group_switch', 'value' => '0', 'depends' => [], 'dependencyHidden' => false],
                    ['kind' => 'field', 'id' => 'web_group_detail', 'value' => 'x', 'depends' => $rule, 'dependencyHidden' => false],
                ],
            ]],
            'locked' => ['web_group' => [
                ['kind' => 'locked', 'id' => 'web_group_wide', 'depends' => $rule, 'dependencyHidden' => false, 'before' => null],
            ]],
        ];

        $judged = $this->form()->judgeDependencies($section);

        $this->assertFalse($judged['groups'][0]['items'][0]['dependencyHidden']);
        $this->assertTrue($judged['groups'][0]['items'][1]['dependencyHidden']);
        $this->assertTrue($judged['locked']['web_group'][0]['dependencyHidden']);
    }

    public function testAGroupLegendWithMarkupSplitsIntoATitleAndADescription(): void
    {
        $this->assertSame(
            ['PayPal All-in-One Payment Solutions', 'Accept and process credit cards and PayPal payments.'],
            SectionForm::splitLegend('PayPal All-in-One Payment Solutions&nbsp;<i>Accept and process credit cards and PayPal payments.</i>')
        );
        $this->assertSame(['Country Options', ''], SectionForm::splitLegend('Country Options'));
        $this->assertSame(['Fish & Chips', ''], SectionForm::splitLegend('Fish &amp; Chips'));
        $this->assertSame(['Bold title', ''], SectionForm::splitLegend('<b>Bold title</b>'));
    }

    private function form(): SectionForm
    {
        return new SectionForm(
            $this->createStub(Structure::class),
            $this->createStub(RendererRegistry::class),
            $this->createStub(PreparedFormFactory::class),
            $this->createStub(PaymentSection::class),
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(LockedRows::class)
        );
    }
}
