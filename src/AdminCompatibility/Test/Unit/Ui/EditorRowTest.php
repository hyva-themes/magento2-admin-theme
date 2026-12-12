<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\EditorRow;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class EditorRowTest extends TestCase
{
    public function testDataAttributesKeepPlainNamesAndEscapeValues(): void
    {
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(
            static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES)
        );

        self::assertSame(
            ' data-catalog-cms-row="75" data-content-takeover data-note="&quot;x&quot;"',
            EditorRow::dataHtml($escaper, [
                'catalog-cms-row' => 75,
                'Content-Takeover' => null,
                'off' => false,
                'bad name' => 'x',
                'x" onclick="y' => 'z',
                'note' => '"x"',
            ])
        );
    }
}
