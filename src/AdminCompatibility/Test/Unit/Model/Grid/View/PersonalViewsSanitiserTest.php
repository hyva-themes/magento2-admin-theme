<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\View\PersonalViewsSanitiser;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonalViewsSanitiserTest extends TestCase
{
    public function testKeepsAValidDocumentAndDropsEmptyListings(): void
    {
        $document = [
            'sales_order_grid' => [
                'views' => ['v1a2b3' => ['label' => ' Late orders ', 'snapshot' => ['filters' => ['status' => 'processing']]]],
                'default' => 'u.v1a2b3',
                'hidden' => ['p.pickup', 's.4', 'p.pickup'],
                'imported' => true,
            ],
            'cms_page_listing' => [],
        ];

        self::assertSame(['sales_order_grid' => [
            'views' => ['v1a2b3' => ['label' => 'Late orders', 'snapshot' => ['filters' => ['status' => 'processing']]]],
            'default' => 'u.v1a2b3',
            'hidden' => ['p.pickup', 's.4'],
            'imported' => true,
        ]], (new PersonalViewsSanitiser(new Snapshot()))->sanitise($document, 1));
    }

    public static function invalidDocuments(): array
    {
        $view = ['label' => 'View', 'snapshot' => []];
        return [
            'listing name' => [['sales order' => []]],
            'listing key' => [['listing' => ['order' => []]]],
            'view id' => [['listing' => ['views' => ['V-1' => $view]]]],
            'view key' => [['listing' => ['views' => ['v1' => $view + ['shared' => true]]]]],
            'empty label' => [['listing' => ['views' => ['v1' => ['label' => ' ', 'snapshot' => []]]]]],
            'long label' => [['listing' => ['views' => ['v1' => ['label' => str_repeat('x', 81), 'snapshot' => []]]]]],
            'snapshot' => [['listing' => ['views' => ['v1' => ['label' => 'View', 'snapshot' => ['pageSize' => 0]]]]]],
            'view not an array' => [['listing' => ['views' => ['v1' => 'View']]]],
            'too many views' => [['listing' => ['views' => array_fill_keys(
                array_map(static fn (int $i): string => 'v' . $i, range(1, 31)),
                $view
            )]]],
            'default ref' => [['listing' => ['default' => 'x.1']]],
            'hidden all' => [['listing' => ['hidden' => ['all']]]],
            'hidden map' => [['listing' => ['hidden' => ['a' => 'p.pickup']]]],
            'imported' => [['listing' => ['imported' => 'yes']]],
            'too many listings' => [array_fill_keys(array_map(static fn (int $i): string => 'l' . $i, range(1, 101)), [])],
        ];
    }

    #[DataProvider('invalidDocuments')]
    public function testRejectsAnythingOutsideTheShape(array $document): void
    {
        $this->expectException(LocalizedException::class);

        (new PersonalViewsSanitiser(new Snapshot()))->sanitise($document, 1);
    }
}
