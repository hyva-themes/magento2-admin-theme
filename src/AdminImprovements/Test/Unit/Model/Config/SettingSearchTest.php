<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\PlainValue;
use Hyva\AdminImprovements\Model\Config\SettingSearch;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\ScopeDefiner;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Config\Model\Config\Structure\Element\Tab;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\TestCase;

class SettingSearchTest extends TestCase
{
    public function testWholeWordsAndWordStartsRankAboveMatchesInsideAWord(): void
    {
        $titles = array_column($this->search([
            'Credit Memo Comment Email Template for Guest',
            'Guestbook Size',
            'Nonguest Pricing',
            'Allow Guests to Write Reviews',
            'Allow Guest Checkout',
            'Requests limit per guest',
        ])->find('guest', []), 'title');

        $this->assertSame([
            'Allow Guest Checkout',
            'Requests limit per guest',
            'Credit Memo Comment Email Template for Guest',
            'Guestbook Size',
            'Allow Guests to Write Reviews',
            'Nonguest Pricing',
        ], $titles);
    }

    public function testResultsShowLabelsWithoutMarkup(): void
    {
        $result = $this->search(['PayPal&nbsp;<i>Express</i> Checkout'], ['Sales', 'Other&nbsp;<i>PayPal</i>'])
            ->find('express', [])[0];

        $this->assertSame('PayPal Express Checkout', $result['title']);
        $this->assertSame(['Sales', 'Other PayPal'], $result['context']);
    }

    public function testValuesHereMatchBelowLabelsAndSecretsAreNeverRead(): void
    {
        $read = [];
        $search = $this->search(['Grid Size', 'List Mode', 'Store Name', 'API Secret'], ['Catalog', 'Storefront'], [
            1 => ['catalog/frontend/list_mode', 's', ['grid' => 'Grid Only', 'list' => 'List Only']],
            2 => ['general/store_information/name', 't', []],
            // An obscured setting carries no value entry, so its value is never read.
        ], ['catalog/frontend/list_mode' => 'grid', 'general/store_information/name' => 'Grid & Co',
            'catalog/frontend/secret' => 'grid'], $read);

        $results = $search->find('grid', ['store' => '3'], values: true);

        $this->assertSame(['Grid Size', 'List Mode', 'Store Name'], array_column($results, 'title'));
        $this->assertArrayNotHasKey('value', $results[0]);
        $this->assertSame('Grid Only', $results[1]['value']);
        $this->assertSame('Grid & Co', $results[2]['value']);
        $this->assertSame([['catalog/frontend/list_mode', 'stores', '3'], ['general/store_information/name', 'stores', '3']], $read);
        $this->assertSame(['Grid Size'], array_column($search->find('grid', []), 'title'), 'Values only when asked.');
    }

    /** A search over one cached section whose fields have these titles. */
    private function search(
        array $titles,
        array $context = ['Sales', 'Checkout'],
        array $valueEntries = [],
        array $values = [],
        array &$read = []
    ): SettingSearch {
        $normalise = static fn (string $value): string => trim((string) preg_replace(
            '/[^\pL\pN]+/u',
            ' ',
            mb_strtolower(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')))
        ));
        $records = [];
        foreach ($titles as $index => $title) {
            $records[] = [$title, $normalise($title), 'group/field' . $index, 1, 0, '',
                ...(isset($valueEntries[$index]) ? [$valueEntries[$index]] : [])];
        }
        $cache = $this->createStub(ConfigCache::class);
        $cache->method('load')->willReturn(json_encode(['checkout' => [
            'g' => [[$context, $normalise(implode(' ', $context))]],
            'r' => $records,
        ]], JSON_THROW_ON_ERROR));

        $section = $this->createStub(Section::class);
        $section->method('getId')->willReturn('checkout');
        $section->method('isAllowed')->willReturn(true);
        $tab = $this->createStub(Tab::class);
        $tab->method('getLabel')->willReturn('Sales');
        $tab->method('getChildren')->willReturn(new \ArrayIterator([$section]));
        $structure = $this->createStub(Structure::class);
        $structure->method('getTabs')->willReturn(new \ArrayIterator([$tab]));

        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $scope = $this->createStub(ScopeDefiner::class);
        $scope->method('getScope')->willReturn('default');
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://example.test/admin/system_config/edit/');

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static function (string $path, string $type, ?string $id) use ($values, &$read) {
            $read[] = [$path, $type, $id];
            return $values[$path] ?? null;
        });

        return new SettingSearch($structure, $url, $cache, $locale, $scope, $config, $this->createStub(PlainValue::class));
    }
}
