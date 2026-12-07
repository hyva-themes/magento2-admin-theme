<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\LegacyFormDependence;
use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Magento\Backend\Block\Widget\Form\Element\Dependence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class LegacyFormDependenceTest extends TestCase
{
    public function testSelectValuesShowAndEnableTheDependentField(): void
    {
        $block = $this->block(
            ['apply_to' => 'rule_apply_to', 'positions' => 'rule_positions'],
            ['positions' => ['apply_to' => $this->condition(['1', '2'])]]
        );

        $bindings = (new LegacyFormDependence())->switchers([$block], $this->fields());

        self::assertSame(['apply_to' => ['rules' => [
            ['value' => '1', 'actions' => [['positions', 'show'], ['positions', 'enable']]],
            ['value' => '2', 'actions' => [['positions', 'show'], ['positions', 'enable']]],
            ['value' => '3', 'actions' => [['positions', 'hide'], ['positions', 'disable']]],
        ], 'legacyDependence' => true]], $bindings);
    }

    public function testNegativeDependenceHidesForTheGivenValues(): void
    {
        $block = $this->block(
            ['apply_to' => 'rule_apply_to', 'positions' => 'rule_positions'],
            ['positions' => ['apply_to' => $this->condition(['3'], true)]]
        );

        $rules = (new LegacyFormDependence())->switchers([$block], $this->fields())['apply_to']['rules'];

        self::assertSame(['show', 'show', 'hide'], array_map(static fn (array $rule): string => $rule['actions'][0][1], $rules));
    }

    public function testOnlyThePlainBlockWithoutConfigOptionsIsAccepted(): void
    {
        $dependence = new LegacyFormDependence();

        self::assertTrue($dependence->accepts($this->block([], [])));
        self::assertFalse($dependence->accepts($this->block([], [], ['levels_up' => 2])));
        self::assertFalse($dependence->accepts(new \stdClass()));
    }

    #[DataProvider('unsupported')]
    public function testUnsupportedDependenciesKeepTheOriginalPage(array $map, array $depends): void
    {
        try {
            (new LegacyFormDependence())->switchers([$this->block($map, $depends)], $this->fields());
            self::fail('Expected form.legacy.dependence');
        } catch (LegacyFormRejected $rejection) {
            self::assertSame('form.legacy.dependence', $rejection->reason);
        }
    }

    public static function unsupported(): array
    {
        $condition = new class {
            public function getValues(): array
            {
                return ['1'];
            }

            public function isNegative(): bool
            {
                return false;
            }
        };
        $map = ['apply_to' => 'rule_apply_to', 'positions' => 'rule_positions', 'name' => 'rule_name', 'gone' => 'rule_gone'];
        return [
            'unknown target' => [$map, ['gone' => ['apply_to' => $condition]]],
            'two sources' => [$map, ['positions' => ['apply_to' => $condition, 'name' => $condition]]],
            'text source' => [$map, ['positions' => ['name' => $condition]]],
            'plain value condition' => [$map, ['positions' => ['apply_to' => '1']]],
        ];
    }

    private function fields(): array
    {
        return [
            ['id' => 'legacy-form-rule_apply_to', 'scope' => 'apply_to', 'type' => 'select', 'options' => [
                ['value' => '1', 'label' => 'One'],
                ['label' => 'Group', 'value' => [['value' => '2', 'label' => 'Two'], ['value' => '3', 'label' => 'Three']]],
            ]],
            ['id' => 'legacy-form-rule_positions', 'scope' => 'positions', 'type' => 'text'],
            ['id' => 'legacy-form-rule_name', 'scope' => 'name', 'type' => 'text'],
        ];
    }

    private function condition(array $values, bool $negative = false): object
    {
        return new class ($values, $negative) {
            public function __construct(private readonly array $values, private readonly bool $negative)
            {
            }

            public function getValues(): array
            {
                return $this->values;
            }

            public function isNegative(): bool
            {
                return $this->negative;
            }
        };
    }

    private function block(array $fields, array $depends, array $config = []): Dependence
    {
        $class = new ReflectionClass(Dependence::class);
        /** @var Dependence $block */
        $block = $class->newInstanceWithoutConstructor();
        $class->getProperty('_fields')->setValue($block, $fields);
        $class->getProperty('_depends')->setValue($block, $depends);
        $class->getProperty('_configOptions')->setValue($block, $config);
        return $block;
    }
}
