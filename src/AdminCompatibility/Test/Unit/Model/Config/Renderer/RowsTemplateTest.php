<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminFoundation\Model\ViewModelRegistry;
use Hyva\AdminFoundation\ViewModel\Icons;
use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

/**
 * The rows control (config/control/rows.phtml): `hyva_admin_sortable` adds a grip and an unnamed order input to each
 * row, the added-row template included; without it the markup carries nothing of the sortable list.
 */
class RowsTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../../../view/adminhtml/templates/config/control/rows.phtml';

    public function testWithoutTheFlagNothingOfTheSortableListIsPrinted(): void
    {
        $html = $this->render(['sortable' => false]);

        foreach (['data-sortable', 'sortable-list.', 'grip', 'order-help'] as $marker) {
            self::assertStringNotContainsString($marker, $html);
        }
        $document = $this->document($html);
        $list = $this->query($document, '//*[@data-config-row-list]')->item(0);
        self::assertSame('grid gap-2', $list->getAttribute('class'));
        self::assertSame(
            'flex flex-wrap items-end gap-2',
            $this->query($document, '//*[@data-config-row]')->item(0)->getAttribute('class')
        );
    }

    public function testTheFlagPrintsAGripAndAnUnnamedOrderInputPerRowAndInTheTemplate(): void
    {
        $plain = $this->document($this->render(['sortable' => false]));
        $document = $this->document($this->render(['sortable' => true]));

        $list = $this->query($document, '//*[@data-config-row-list]')->item(0);
        self::assertTrue($list->hasAttribute('data-sortable-list'));
        self::assertStringContainsString('sortable-list.list', $list->getAttribute('class'));

        $rows = $this->query($document, '//*[@data-config-row-list]/*[@data-config-row]');
        self::assertSame(2, $rows->length);
        foreach ($rows as $index => $row) {
            self::assertSame('Row', $row->getAttribute('data-sortable-item'));
            self::assertStringContainsString('sortable-list.item', $row->getAttribute('class'));
            $handle = $this->query($document, './/button[@data-sortable-handle]', $row)->item(0);
            self::assertSame('Move Row, position ' . ($index + 1), $handle->getAttribute('aria-label'));
            self::assertSame('vendor_menu_links-order-help', $handle->getAttribute('aria-describedby'));
            self::assertFalse($handle->hasAttribute('disabled'));
            $order = $this->query($document, './/input[@data-sortable-order]', $row)->item(0);
            self::assertSame((string) ($index + 1), $order->getAttribute('value'));
            self::assertFalse($order->hasAttribute('name'), 'The order input posts nothing.');
            self::assertTrue($order->hasAttribute('data-config-input'));
            self::assertSame('', $order->getAttribute('data-validation'));
        }
        // The first control of a row stays its first cell, which config.js focuses on Add.
        $first = $this->query($document, './/*[@data-config-input]', $rows->item(0))->item(0);
        self::assertTrue($first->hasAttribute('data-config-row-column'));

        $template = $this->query($document, '//template//*[@data-config-row]')->item(0);
        self::assertSame(1, $this->query($document, './/button[@data-sortable-handle]', $template)->length);
        $order = $this->query($document, './/input[@data-sortable-order]', $template)->item(0);
        self::assertSame('3', $order->getAttribute('value'));

        self::assertNotNull($document->getElementById('vendor_menu_links-order-help'));
        self::assertSame($this->names($plain), $this->names($document), 'The flag posts no new names.');
    }

    public function testTheGripIsDisabledWithTheRowControlsOfAnInheritedOrLockedField(): void
    {
        $inherited = $this->document($this->render(['sortable' => true, 'inherit' => true]));
        $locked = $this->document($this->render(['sortable' => true, 'readonly' => true]));

        foreach (['inherited' => $inherited, 'locked' => $locked] as $case => $document) {
            foreach ($this->query($document, '//*[@data-config-row]') as $row) {
                $cell = $this->query($document, './/input[@data-config-row-column]', $row)->item(0);
                $handle = $this->query($document, './/button[@data-sortable-handle]', $row)->item(0);
                $order = $this->query($document, './/input[@data-sortable-order]', $row)->item(0);
                self::assertTrue($cell->hasAttribute('disabled'), $case);
                self::assertTrue($handle->hasAttribute('disabled'), $case);
                self::assertTrue($order->hasAttribute('disabled'), $case);
                // config.js enables controls that are not locked once the page runs; the grip follows its order input.
                self::assertSame(
                    $cell->hasAttribute('data-config-locked'),
                    $order->hasAttribute('data-config-locked'),
                    $case
                );
                self::assertSame($case === 'locked', $order->hasAttribute('data-config-locked'), $case);
            }
        }
    }

    private function render(array $field): string
    {
        $field += [
            'id' => 'vendor_menu_links',
            'name' => 'groups[menu][fields][links][value]',
            'disabled' => false,
            'readonly' => false,
            'inherit' => false,
            'addLabel' => 'Add',
            'addAfter' => true,
            'columns' => [
                'title' => ['label' => 'Title', 'options' => null, 'validation' => ['required-entry']],
                'block' => ['label' => 'Block', 'options' => [['value' => 'a', 'label' => 'A']], 'validation' => []],
            ],
            'rows' => [
                '_1_1' => ['title' => 'Home', 'block' => 'a'],
                '_2_2' => ['title' => 'Shop', 'block' => 'a'],
            ],
        ];
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnCallback(static fn (string $key = '') => $key === 'field' ? $field : null);
        $styles = $this->createStub(Styles::class);
        $styles->method('get')->willReturnArgument(0);
        $icons = $this->createStub(Icons::class);
        $icons->method('renderHtml')->willReturn('<svg></svg>');
        $viewModels = $this->createStub(ViewModelRegistry::class);
        $viewModels->method('require')->willReturnCallback(static fn (string $class) => match ($class) {
            Styles::class => $styles,
            Icons::class => $icons,
        });
        $escaper = $this->createStub(Escaper::class);
        $escape = static fn ($text): string => htmlspecialchars((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $escaper->method('escapeHtmlAttr')->willReturnCallback($escape);
        $escaper->method('escapeHtml')->willReturnCallback($escape);

        $render = static function () use ($block, $escaper, $viewModels): void {
            include self::TEMPLATE;
        };
        ob_start();
        try {
            $render();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    private function document(string $html): \DOMDocument
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    private function query(\DOMDocument $document, string $path, ?\DOMNode $context = null): \DOMNodeList
    {
        return (new \DOMXPath($document))->query($path, $context);
    }

    /** @return list<string> Every posted name in document order. */
    private function names(\DOMDocument $document): array
    {
        return array_map(
            static fn (\DOMElement $element): string => $element->getAttribute('name'),
            iterator_to_array($this->query($document, '//*[@name]'))
        );
    }
}
