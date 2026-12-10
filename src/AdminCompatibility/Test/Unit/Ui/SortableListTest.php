<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\SortableList;
use Magento\Framework\Escaper;
use PHPUnit\Framework\TestCase;

class SortableListTest extends TestCase
{
    public function testAttributeCarriesEveryAnnouncementAndKeepsReplacementsSafeInTheAttribute(): void
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(
            static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );
        $attribute = SortableList::attribute($escaper, ['moved' => '"%1" → %2 of %3']);

        self::assertMatchesRegularExpression('/^ data-sortable-list="[^"<>]*"$/', $attribute);
        $labels = json_decode(html_entity_decode(substr($attribute, 21, -1), ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
        self::assertEqualsCanonicalizing(['handle', 'lifted', 'position', 'dropped', 'moved', 'cancelled'], array_keys($labels));
        self::assertSame('"%1" → %2 of %3', $labels['moved']);
        self::assertSame('Move %1, position %2', $labels['handle']);
    }
}
