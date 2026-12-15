<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\PermissionRules;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

class PermissionRulesTest extends TestCase
{
    private const CODES = ['grant_catalog_category_view', 'grant_catalog_product_price', 'grant_checkout_items'];

    public function testReadsMagentosGridWithTheGrantsThatFollowDeny(): void
    {
        $columns = (new PermissionRules())->columns($this->children());

        $this->assertNotNull($columns);
        $this->assertSame(['hidden' => true, 'default' => '1', 'options' => [], 'label' => 'Website'], $columns['website']);
        $this->assertSame(['', '-1', '0', '1'], array_column($columns['group']['options'], 'value'));
        $this->assertSame('-- Please select --', $columns['group']['options'][0]['label']);
        $this->assertSame(self::CODES, array_column($columns['grants'], 'code'));
        $this->assertSame(['category', 'product', 'checkout'], array_column($columns['grants'], 'key'));
        $this->assertSame(
            [[], ['grant_catalog_category_view'], ['grant_catalog_category_view', 'grant_catalog_product_price']],
            array_column($columns['grants'], 'follows')
        );
        $this->assertSame('(Allow)', $columns['grants'][0]['options'][0]['parent']);
        $this->assertSame('0', $columns['grants'][2]['default']);
    }

    public function testReadsTheWebsiteSelectOfAStoreWithSeveralWebsites(): void
    {
        $children = $this->children();
        $children['website_id'] = ['formElement' => 'select', 'dataScope' => 'website_id', 'label' => 'Website',
            'options' => [['value' => '', 'label' => '-- Please select --'], ['value' => -1, 'label' => new Phrase('All Websites')],
                ['value' => 1, 'label' => 'Main Website']]];

        $website = (new PermissionRules())->columns($children)['website'];

        $this->assertFalse($website['hidden']);
        $this->assertSame(['', '-1', '1'], array_column($website['options'], 'value'));
        $this->assertSame('All Websites', $website['options'][1]['label']);
    }

    public function testDeclinesAGridAnotherModuleChanged(): void
    {
        $rules = new PermissionRules();
        $extra = $this->children() + ['priority' => ['formElement' => 'input', 'dataScope' => 'priority']];
        $choices = $this->children();
        $choices['grant_checkout_items']['options'][] = ['value' => '-3', 'label' => 'Ask'];
        $linked = $this->children();
        $linked['grant_checkout_items']['imports']['visible'] = '${ $.parentName }.website_id:value';
        $multiple = $this->children();
        $multiple['customer_group_id']['multiple'] = true;

        $this->assertNull($rules->columns($extra));
        $this->assertNull($rules->columns($choices));
        $this->assertNull($rules->columns($linked));
        $this->assertNull($rules->columns($multiple));
    }

    public function testRowsReadAnEmptyWebsiteOrGroupAsAll(): void
    {
        $rows = (new PermissionRules())->rows([
            ['permission_id' => 7, 'category_id' => 70, 'website_id' => null, 'customer_group_id' => 0,
                'grant_catalog_category_view' => -1, 'grant_catalog_product_price' => -2, 'grant_checkout_items' => -2],
        ], self::CODES);

        $this->assertSame([[
            'id' => '7', 'website_id' => '-1', 'customer_group_id' => '0', 'grant_catalog_category_view' => '-1',
            'grant_catalog_product_price' => '-2', 'grant_checkout_items' => '-2',
        ]], $rows);
    }

    public function testRestoreShowsThePostedChangesRemovalsAndNewRows(): void
    {
        $saved = [
            ['id' => '7', 'website_id' => '1', 'customer_group_id' => '0'] + array_fill_keys(self::CODES, '0'),
            ['id' => '8', 'website_id' => '1', 'customer_group_id' => '-1'] + array_fill_keys(self::CODES, '-2'),
        ];
        $posted = [
            ['id' => '7', 'website_id' => '1', 'customer_group_id' => '0', 'grant_catalog_category_view' => '-1',
                'grant_catalog_product_price' => '0', 'grant_checkout_items' => '0', 'record_id' => '0', '_changed' => 'true'],
            ['id' => '8', 'website_id' => '1', 'customer_group_id' => '-1', 'record_id' => '1', '_deleted' => '1']
                + array_fill_keys(self::CODES, '-2'),
            ['id' => '', 'website_id' => '1', 'customer_group_id' => '2', 'record_id' => '2', '_changed' => 'true']
                + array_fill_keys(self::CODES, '-1'),
            ['id' => '', 'website_id' => '1', 'record_id' => '3', '_deleted' => '1'] + array_fill_keys(self::CODES, '0'),
        ];

        $rows = (new PermissionRules())->restore($saved, $posted, self::CODES);

        $this->assertCount(3, $rows);
        $this->assertSame('-1', $rows[0]['values']['grant_catalog_category_view']);
        $this->assertTrue($rows[0]['changed']);
        $this->assertTrue($rows[1]['deleted']);
        $this->assertSame('8', $rows[1]['values']['id']);
        $this->assertEquals(['id' => '', 'website_id' => '1', 'customer_group_id' => '2'], array_intersect_key(
            $rows[2]['values'],
            ['id' => 1, 'website_id' => 1, 'customer_group_id' => 1]
        ));
        $this->assertFalse($rows[2]['deleted']);
    }

    public function testRestoreRefusesRowsTheGridCannotHavePosted(): void
    {
        $saved = [['id' => '7', 'website_id' => '1', 'customer_group_id' => '0'] + array_fill_keys(self::CODES, '0')];
        $rules = new PermissionRules();

        $this->assertNull($rules->restore($saved, [['id' => '9', 'website_id' => '1']], self::CODES));
        $this->assertNull($rules->restore($saved, [['id' => '7', 'category_id' => '4']], self::CODES));
        $this->assertNull($rules->restore($saved, [['id' => '7', 'grant_checkout_items' => '5']], self::CODES));
        $this->assertNull($rules->restore($saved, [['id' => '7', 'website_id' => ['1']]], self::CODES));
        $this->assertNull($rules->restore($saved, 'permissions', self::CODES));
    }

    /**
     * The record children of Magento_CatalogPermissions' grid on a single-website store, as the category form has them.
     *
     * @return array<string, array>
     */
    private function children(): array
    {
        $choices = [
            ['value' => '-1', 'label' => new Phrase('Allow'), 'secondaryLabel' => new Phrase('(Allow)'), 'code' => 'allow'],
            ['value' => '-2', 'label' => new Phrase('Deny'), 'secondaryLabel' => new Phrase('(Deny)'), 'code' => 'deny'],
            ['value' => '0', 'label' => new Phrase('Use parent'), 'secondaryLabel' => '', 'code' => 'default'],
        ];
        $grant = static fn (string $code, string $label, string $key, int $sort, array $links = []): array => [
            'label' => $label, 'formElement' => 'radioset', 'dataScope' => $code, 'value' => '0', 'options' => $choices,
            'grantCode' => $key, 'sortOrder' => $sort,
        ] + $links;
        $view = '${ $.parentName }.grant_catalog_category_view:value';

        return [
            'website_id' => ['formElement' => 'hidden', 'dataScope' => 'website_id', 'default' => '1'],
            'customer_group_id' => [
                'label' => new Phrase('Customer Group'), 'formElement' => 'select', 'dataScope' => 'customer_group_id',
                'multiple' => false, 'selectedPlaceholders' => ['defaultPlaceholder' => new Phrase('-- Please select --')],
                'options' => [['label' => new Phrase('All Customer Groups'), 'value' => -1],
                    ['label' => 'NOT LOGGED IN', 'value' => 0], ['label' => 'General', 'value' => 1]],
            ],
            'grant_checkout_items' => $grant('grant_checkout_items', 'Add to Cart', 'checkout', 50, [
                'imports' => ['toggleDisabled' => $view, '__disableTmpl' => ['toggleDisabled' => false]],
            ]),
            'grant_catalog_category_view' => $grant('grant_catalog_category_view', 'Browsing Category', 'category', 30),
            'grant_catalog_product_price' => $grant('grant_catalog_product_price', 'Display Product Prices', 'product', 40, [
                'exports' => ['value' => '${ $.parentName }.grant_checkout_items:toggleDisabled',
                    '__disableTmpl' => ['value' => false]],
                'imports' => ['toggleDisabled' => $view, '__disableTmpl' => ['toggleDisabled' => false]],
            ]),
            'is_delete' => ['label' => 'Action', 'componentType' => 'actionDelete'],
            'id' => ['formElement' => 'input', 'componentType' => 'hidden', 'dataScope' => 'id'],
        ];
    }
}
