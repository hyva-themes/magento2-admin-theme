<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Customer;

use Hyva\AdminCompatibility\Model\Customer\LegacySections;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * The field groups a customer section save accepts are those of the sections the user may open.
 */
#[AllowMockObjectsWithoutExpectations]
class LegacySectionGroupsTest extends TestCase
{
    private const REWARD = 'Magento_Reward::reward_balance';
    private const SECTIONS = [
        'giftregistry' => ['parts' => ['grid' => ['type' => 'grid']]],
        'customerbalance' => ['parts' => ['form' => ['type' => 'fields', 'group' => 'customerbalance']]],
        'reward' => ['resource' => self::REWARD, 'parts' => ['update' => ['type' => 'fields', 'group' => 'reward']]],
    ];

    public function testAcceptsTheGroupsOfEverySectionTheUserMayOpen(): void
    {
        $sections = $this->sections([self::REWARD]);

        self::assertSame(['customerbalance', 'reward'], $sections->groups(true));
        self::assertTrue($sections->validGroups([
            'customerbalance' => ['amount_delta' => '5'],
            'reward' => ['points_delta' => '10'],
        ]));
    }

    public function testRejectsTheGroupOfASectionTheUserMayNotOpen(): void
    {
        $sections = $this->sections([]);

        self::assertSame(['customerbalance', 'reward'], $sections->groups());
        self::assertSame(['customerbalance'], $sections->groups(true));
        self::assertTrue($sections->validGroups(['customerbalance' => ['amount_delta' => '5']]));
        self::assertFalse($sections->validGroups([
            'customerbalance' => ['amount_delta' => '5'],
            'reward' => ['points_delta' => '10'],
        ]));
        // Even the untouched values of the hidden section are refused: no form of this user carries them.
        self::assertFalse($sections->validGroups(['reward' => ['points_delta' => '']]));
    }

    public function testRejectsGroupsThatAreNotFlatFieldLists(): void
    {
        $sections = $this->sections([self::REWARD]);

        self::assertFalse($sections->validGroups(['reward' => '10']));
        self::assertFalse($sections->validGroups(['reward' => ['points_delta' => ['10']]]));
        self::assertFalse($sections->validGroups(['reward' => ['Points-Delta' => '10']]));
    }

    private function sections(array $granted): LegacySections
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')
            ->willReturnCallback(static fn (string $resource): bool => in_array($resource, $granted, true));

        return (new ObjectManager($this))->getObject(LegacySections::class, [
            'authorization' => $authorization,
            'sections' => self::SECTIONS,
        ]);
    }
}
