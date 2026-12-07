<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Customer;

use Hyva\AdminCompatibility\Model\Customer\LegacySections;
use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class LegacySectionsTest extends TestCase
{
    private const SECTIONS = [
        'reward' => [
            'content' => 'reward_content',
            'parts' => [
                'balance' => ['type' => 'table'],
                'update' => ['type' => 'fields', 'group' => 'reward'],
            ],
        ],
        'customerbalance' => [
            'content' => 'customerbalance_content',
            'parts' => ['form' => ['type' => 'fields', 'group' => 'customerbalance']],
        ],
        'giftregistry' => ['parts' => ['grid' => ['type' => 'grid']]],
    ];

    private const OVERVIEW = [
        'reward.points.balance' => ['class' => 'Reward\\Balance', 'section' => 'reward', 'part' => 'balance'],
        'customerbalance.balance' => [
            'class' => 'Balance\\Block', 'template' => 'Module::balance.phtml',
            'section' => 'customerbalance', 'part' => 'form',
        ],
    ];

    public function testContentsAndGroupsComeFromTheDeclaredSections(): void
    {
        $sections = $this->sections();

        self::assertSame(['reward_content', 'customerbalance_content'], $sections->contents());
        self::assertSame(['reward', 'customerbalance'], $sections->groups());
        self::assertNull($sections->section('unknown'));
    }

    public function testPostedValuesKeepEveryFieldAsMagentoPostsThem(): void
    {
        self::assertSame(
            ['reward[points_delta]' => '', 'reward[reward_update_notification]' => '1'],
            LegacySections::posted([
                ['name' => 'reward[points_delta]', 'value' => ''],
                ['name' => 'reward[reward_update_notification]', 'value' => 1],
            ])
        );
    }

    public static function posts(): array
    {
        return [
            'no groups' => [['customer' => ['entity_id' => '1']], true],
            'flat values' => [['reward' => ['points_delta' => '10', 'comment' => ''], 'customerbalance' => []], true],
            'not a list' => [['reward' => '10'], false],
            'nested value' => [['reward' => ['points_delta' => ['10']]], false],
            'unexpected key' => [['customerbalance' => ['amount-delta' => '5']], false],
            'numeric key' => [['customerbalance' => ['5']], false],
        ];
    }

    #[DataProvider('posts')]
    public function testValidGroupsAcceptsOnlyFlatFieldValues(array $post, bool $valid): void
    {
        self::assertSame($valid, $this->sections()->validGroups($post));
    }

    public function testOverviewWithoutModuleBlocksAddsNothing(): void
    {
        self::assertSame([], $this->overview('<referenceBlock name="other"><block class="X" name="x"/></referenceBlock>'));
    }

    public static function unknownOverviews(): array
    {
        return [
            'unknown block' => ['<referenceBlock name="customer_edit_tab_view"><block class="X" name="x"/></referenceBlock>'],
            'other class' => ['<referenceBlock name="customer_edit_tab_view"><block class="X" name="reward.points.balance"/></referenceBlock>'],
            'other template' => ['<referenceBlock name="customer_edit_tab_view"><block class="Balance\\Block" name="customerbalance.balance" template="Other::balance.phtml"/></referenceBlock>'],
            'other position' => ['<referenceBlock name="customer_edit_tab_view"><block class="Reward\\Balance" name="reward.points.balance" before="-"/></referenceBlock>'],
            'children' => ['<referenceBlock name="customer_edit_tab_view"><block class="Reward\\Balance" name="reward.points.balance"><block class="X" name="x"/></block></referenceBlock>'],
            'container' => ['<referenceBlock name="customer_edit_tab_view"><container name="x"/></referenceBlock>'],
            'removed' => ['<referenceBlock name="customer_edit_tab_view" remove="true"/>'],
            'moved in' => ['<move element="x" destination="customer_edit_tab_view"/>'],
        ];
    }

    #[DataProvider('unknownOverviews')]
    public function testOverviewKeepsTheOriginalPageForUndeclaredContent(string $xml): void
    {
        self::assertNull($this->overview($xml));
    }

    public function testOverviewOmitsBlocksTheUserMayNotSee(): void
    {
        $xml = '<referenceBlock name="customer_edit_tab_view">'
            . '<block class="Reward\\Balance" name="reward.points.balance" after="personal_info"/></referenceBlock>';
        $overview = self::OVERVIEW;
        $overview['reward.points.balance']['resource'] = 'Magento_Reward::reward_balance';

        self::assertSame([], $this->overview($xml, $overview, false));
    }

    private function overview(string $xml, array $overview = self::OVERVIEW, bool $allowed = true): ?array
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('asSimplexml')->willReturn(simplexml_load_string('<layout>' . $xml . '</layout>'));
        $updates = $this->createMock(ProcessorFactory::class);
        $updates->method('create')->willReturn($update);

        return $this->sections($updates, $overview, $allowed)
            ->overview($this->createMock(Http::class), $this->createMock(ThemeInterface::class), [], 1);
    }

    private function sections(?ProcessorFactory $updates = null, array $overview = self::OVERVIEW, bool $allowed = true): LegacySections
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return new LegacySections(
            $updates ?? $this->createMock(ProcessorFactory::class),
            $this->createMock(LegacyLayoutFactory::class),
            $this->createMock(StructureFactory::class),
            $this->createMock(LegacyGrid::class),
            $this->createMock(LegacyFields::class),
            new Registry(),
            $authorization,
            $this->createMock(ObjectManagerInterface::class),
            self::SECTIONS,
            $overview
        );
    }
}
