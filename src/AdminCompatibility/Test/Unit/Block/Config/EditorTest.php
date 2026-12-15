<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Block\Config;

use Hyva\AdminCompatibility\Block\Adminhtml\Config\Editor;
use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Config\Model\Config\Structure;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\Escaper;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EditorTest extends TestCase
{
    public function testMalformedHelpIsRepairedAndStillEscapedWithoutLogging(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('critical');
        // Magento's backend template and Escaper ask the global object manager for their helpers.
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnMap([
            [LoggerInterface::class, $logger],
            [InlineInterface::class, $this->createStub(InlineInterface::class)],
            [JsonHelper::class, $this->createStub(JsonHelper::class)],
            [DirectoryHelper::class, $this->createStub(DirectoryHelper::class)],
        ]);
        $instance = new \ReflectionProperty(AppObjectManager::class, '_instance');
        $previous = $instance->getValue();
        AppObjectManager::setInstance($objects);
        try {
            $this->assertHelpIsRepaired();
        } finally {
            $instance->setValue(null, $previous);
        }
    }

    public function testDependentSettingsSitUnderTheSettingTheyDependOnAndRowsTakeTheirPlace(): void
    {
        $on = static fn (string $id): array => [['id' => $id, 'values' => ['1'], 'negative' => false]];
        $items = [
            ['kind' => 'field', 'id' => 'g_active', 'depends' => []],
            ['kind' => 'field', 'id' => 'g_title', 'depends' => []],
            ['kind' => 'field', 'id' => 'g_mode', 'depends' => $on('g_active')],
            ['kind' => 'group', 'id' => 'g_sub', 'depends' => $on('g_active'), 'items' => []],
            ['kind' => 'field', 'id' => 'g_detail', 'depends' => $on('g_mode')],
            ['kind' => 'field', 'id' => 'g_other', 'depends' => $on('elsewhere')],
        ];
        $locked = [
            ['kind' => 'locked', 'id' => 'g_wide', 'before' => 'g_title', 'depends' => []],
            ['kind' => 'locked', 'id' => 'g_wide_mode', 'before' => null, 'depends' => $on('g_wide')],
        ];

        $tree = Editor::arrangeItems($items, $locked);
        $ids = static fn (array $nodes): array => array_map(static fn (array $node): string => $node['item']['id'], $nodes);

        self::assertSame(['g_active', 'g_wide', 'g_title', 'g_sub', 'g_other'], $ids($tree));
        self::assertSame(['g_mode'], $ids($tree[0]['children']));
        self::assertSame(['g_detail'], $ids($tree[0]['children'][0]['children']));
        self::assertSame(['g_wide_mode'], $ids($tree[1]['children']));
        self::assertSame('locked', $tree[1]['kind']);
        self::assertSame([], $tree[3]['children'], 'A subgroup stays in its place.');
    }

    public function testOnlyTabsWithABrandClassGetAMark(): void
    {
        self::assertNull(Editor::getTabBrand('general', ''));
        self::assertSame('hyva', Editor::getTabBrand('hyva_pos', 'hyva-tab'));
        self::assertSame('hyva', Editor::getTabBrand('hyva_themes', 'some-logo'), 'The tab id names Hyvä.');
        self::assertSame('letter', Editor::getTabBrand('mollie', 'mollie-tab'));
    }

    public function testAGroupSwitchIsItsOwnYesNoActiveOrEnabledField(): void
    {
        $yesNo = [['value' => '1', 'label' => 'Yes'], ['value' => '0', 'label' => 'No']];
        $field = static fn (string $path, mixed $value, array $options, string $type = 'select'): array => [
            'kind' => 'field', 'id' => str_replace('/', '_', $path), 'type' => $type,
            'configPath' => $path, 'value' => $value, 'options' => $options,
        ];

        self::assertSame(['id' => 'payment_checkmo_active', 'on' => true], Editor::getGroupSwitch(['items' => [
            $field('payment/checkmo/title', 'Check', []),
            $field('payment/checkmo/active', '1', $yesNo),
        ]]));
        self::assertSame(['id' => 'general_single_store_mode_enabled', 'on' => false], Editor::getGroupSwitch(['items' => [
            $field('general/single_store_mode/enabled', '0', ['1' => 'Yes', '0' => 'No']),
        ]]));
        self::assertNull(Editor::getGroupSwitch(['items' => [
            $field('carriers/x/active', '1', [['value' => '1'], ['value' => '0'], ['value' => '2']]),
        ]]), 'More than on and off is not a switch.');
        self::assertNull(Editor::getGroupSwitch(['items' => [$field('a/b/active', '1', $yesNo, 'text')]]));
        self::assertNull(Editor::getGroupSwitch(['items' => [
            ['kind' => 'group', 'id' => 'sub', 'items' => [$field('a/sub/active', '1', $yesNo)]],
        ]]), 'A subsection\'s switch is its own, not its parent\'s.');
    }

    private function assertHelpIsRepaired(): void
    {
        $context = $this->createStub(Context::class);
        $context->method('getEscaper')->willReturn(new Escaper());
        $editor = new Editor(
            $context,
            $this->createStub(SectionForm::class),
            $this->createStub(Structure::class),
            $this->createStub(Session::class),
            $this->createStub(SectionDraft::class),
            $this->createStub(FallbackDiagnostics::class)
        );

        // Magento_Analytics' comment closes a `</br>`; Commerce Services Connector nests a list straight in a list.
        self::assertSame(
            'Reports.  See <a href="https://example.com/terms">terms</a>.<ol></ol><ul><li>Keys</li></ul>alert(1)',
            $editor->getHelpHtml(
                'Reports. </br> See <a target="_blank" href="https://example.com/terms" onclick="alert(1)">terms</a>.'
                . '<ol><ul><li>Keys</li></ul></ol><script>alert(1)</script>'
            )
        );
    }
}
