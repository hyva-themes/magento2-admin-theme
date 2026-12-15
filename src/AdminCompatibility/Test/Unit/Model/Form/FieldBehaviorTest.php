<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\FieldBehavior;
use PHPUnit\Framework\TestCase;

class FieldBehaviorTest extends TestCase
{
    public function testTheMergedKeyListIsPinned(): void
    {
        self::assertSame(
            ['imports', 'exports', 'links', 'listens', 'switcherConfig', 'filterBy', 'service', 'deps'],
            (new FieldBehavior())->keys()
        );
    }

    public function testAModuleAddsAKeyThroughDi(): void
    {
        $rules = new FieldBehavior(['myBinding' => true, 'unused' => false]);

        self::assertSame([...FieldBehavior::KEYS, 'myBinding'], $rules->keys());
        self::assertTrue($rules->has(['myBinding' => ['x' => 'y']]));
        self::assertFalse($rules->has(['unused' => ['x' => 'y']]));
    }

    public function testOnlyNonEmptySettingsCount(): void
    {
        $rules = new FieldBehavior();

        self::assertFalse($rules->has(['imports' => [], 'deps' => '', 'label' => 'Name']));
        self::assertTrue($rules->has(['deps' => ['form.provider']]));
    }

    public function testACallerLeavesOutKeysItHandlesAndAddsItsOwn(): void
    {
        $rules = new FieldBehavior();
        $service = ['service' => ['template' => 'ui/form/element/helper/service']];

        self::assertTrue($rules->has($service));
        self::assertFalse($rules->has($service, ['service']));
        self::assertTrue($rules->has(['additionalForGroup' => true], [], ['additionalForGroup']));
    }

    public function testOptionValuesFlattenOneLevelOfGroups(): void
    {
        self::assertSame(['1', '2', '3'], FieldBehavior::optionValues([
            ['label' => 'A', 'value' => 1],
            ['label' => 'Group', 'value' => [['label' => 'B', 'value' => '2'], ['label' => 'C', 'value' => 3]]],
        ]));
        self::assertNull(FieldBehavior::optionValues([['label' => 'A']]));
        self::assertNull(FieldBehavior::optionValues([
            ['label' => 'G', 'value' => [['label' => 'H', 'value' => [['label' => 'I', 'value' => 1]]]]],
        ]));
    }
}
