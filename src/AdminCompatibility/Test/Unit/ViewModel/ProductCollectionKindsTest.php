<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\ProductCollectionKinds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductCollectionKindsTest extends TestCase
{
    /**
     * @dataProvider sections
     */
    #[DataProvider('sections')]
    public function testKindFollowsTheCollectionsASectionHolds(array $data, string $kind): void
    {
        self::assertSame($kind, (new ProductCollectionKinds())->kind($data));
    }

    public static function sections(): array
    {
        $links = static fn (string $name, array $extra = []): array => $extra + [
            'name' => $name, 'linkRows' => true, 'fields' => [],
        ];
        return [
            'related, up-sells, cross-sells' => [['collections' => [
                $links('links[related]'), $links('links[upsell]'), $links('links[crosssell]'),
            ]], 'related'],
            'a module link mode' => [['collections' => [$links('links[linked]')]], 'related'],
            'grouped' => [
                ['collections' => [$links('links[associated]', ['fields' => [['path' => 'qty']]])]],
                'grouped'
            ],
            'link rows with settings' => [
                ['collections' => [$links('links[custom]', ['fields' => [['path' => 'qty']]])]],
                'list'
            ],
            'bundle' => [['collections' => [['name' => 'bundle_options[bundle_options]']]], 'bundle'],
            'custom options' => [['collections' => [['name' => 'product[options]']]], 'options'],
            'downloadable' => [
                ['collections' => [['name' => 'downloadable[link]']], 'downloadable' => []],
                'downloadable'
            ],
            'tier prices' => [['collections' => [['name' => 'product[tier_price]']]], 'list'],
            'a listing picker' => [
                ['collections' => [['name' => 'data[members]', 'linkRows' => true, 'fields' => []]]],
                'list'
            ],
            'named kind' => [['kind' => 'grouped', 'collections' => []], 'grouped'],
        ];
    }

    public function testTemplatesCanBeAddedOrReplaced(): void
    {
        $kinds = new ProductCollectionKinds(
            ['related' => 'Vendor_Module::related.phtml', 'swatches' => 'Vendor_Module::s.phtml']
        );

        self::assertSame('Vendor_Module::related.phtml', $kinds->template('related'));
        self::assertSame('swatches', $kinds->kind(['kind' => 'swatches']));
        self::assertSame('Hyva_AdminCompatibility::product/collection/list.phtml', $kinds->template('missing'));
    }

    public function testClaimIsTrueOncePerKey(): void
    {
        $kinds = new ProductCollectionKinds();

        self::assertTrue($kinds->claim('script:grouped'));
        self::assertFalse($kinds->claim('script:grouped'));
        self::assertTrue($kinds->claim('script:related'));
    }
}
