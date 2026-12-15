<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\Placement;
use Hyva\AdminCompatibility\Model\DeclarationCheck;
use InvalidArgumentException;
use Magento\Framework\App\State;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PlacementTest extends TestCase
{
    public function testMappedFieldsLandInTheirCardsAndAdvancedFieldsAreSetApart(): void
    {
        $page = $this->index((new Placement())->arrange([
            $this->group('general', 'Category Information', ['is_active', 'name', 'include_in_menu']),
            $this->group('search_engine_optimization', 'Search Engine Optimization', ['meta_title', 'meta_keywords']),
        ]));

        self::assertSame(['general', 'content', 'products', 'seo', 'design'], array_keys($page));
        self::assertSame(['name'], $this->names($page['general']['cards']['name_url']));
        self::assertSame(['is_active', 'include_in_menu'], $this->names($page['general']['cards']['visibility']));
        self::assertSame(['meta_title'], $this->names($page['seo']['cards']['search']));
        self::assertSame(['meta_keywords'], array_column($page['seo']['advanced'], 'name'));
    }

    public function testUnmappedFieldsStillRender(): void
    {
        $page = $this->index((new Placement())->arrange([
            $this->group('general', 'Category Information', ['name', 'vendor_flag']),
            $this->group('structured_data', 'SEO (Structured Data)', ['schema_type']),
        ]));

        self::assertSame(['vendor_flag'], $this->names($page['general']['cards']['more-general']));
        self::assertSame('SEO (Structured Data)', $page['structured_data']['label']);
        self::assertSame(['schema_type'], $this->names($page['structured_data']['cards']['main']));
        self::assertSame('structured_data', array_key_last($page));
    }

    public function testTheMapCanBeExtended(): void
    {
        $placement = new Placement(
            ['extras' => ['label' => 'Extras', 'sortOrder' => 35]],
            ['extras_main' => ['section' => 'extras', 'label' => 'Extra card']],
            ['vendor_flag' => ['section' => 'extras', 'card' => 'extras_main', 'label' => 'Flag']]
        );
        $page = $this->index($placement->arrange([$this->group('general', 'Category Information', ['vendor_flag'])]));

        self::assertSame(['general', 'content', 'products', 'extras', 'seo', 'design'], array_keys($page));
        self::assertSame(['vendor_flag'], $this->names($page['extras']['cards']['extras_main']));
    }

    public function testAFieldEntryWithoutASectionStaysWithItsFieldset(): void
    {
        $placement = new Placement([], [], ['vendor_flag' => ['label' => 'Flag']]);

        // PHP 8.5 deprecates a null array offset, and developer mode turns the deprecation into an exception.
        set_error_handler(static function (int $errno, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $errno, $file, $line);
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            $page = $this->index($placement->arrange([$this->group('general', 'Category Information', ['vendor_flag'])]));
        } finally {
            restore_error_handler();
        }

        self::assertSame(['vendor_flag'], $this->names($page['general']['cards']['more-general']));
    }

    /**
     * @param list<string> $names
     * @return array{id: string, label: string, fields: list<array<string, mixed>>}
     */
    public function testACardInASectionThatDoesNotExistThrowsInDeveloperMode(): void
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn(State::MODE_DEVELOPER);
        $check = new DeclarationCheck($state, $this->createStub(LoggerInterface::class));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Card "vendor_card"');
        $this->expectExceptionMessage('Did you mean "content"?');

        (new Placement([], ['vendor_card' => ['section' => 'contnet', 'label' => 'Vendor']], [], [], $check))
            ->arrange([$this->group('general', 'Category Information', ['name'])]);
    }

    private function group(string $id, string $label, array $names): array
    {
        return ['id' => $id, 'label' => $label, 'fields' => array_map(
            static fn (string $name): array => ['name' => $name, 'scope' => $name, 'label' => $name, 'type' => 'text'],
            $names
        )];
    }

    /**
     * @param list<array<string, mixed>> $page
     * @return array<string, array<string, mixed>>
     */
    private function index(array $page): array
    {
        $sections = [];
        foreach ($page as $section) {
            $section['cards'] = array_column($section['cards'], null, 'id');
            $sections[$section['id']] = $section;
        }

        return $sections;
    }

    /**
     * @param array{fields: list<array<string, mixed>>} $card
     * @return list<string>
     */
    private function names(array $card): array
    {
        return array_column($card['fields'], 'name');
    }
}
