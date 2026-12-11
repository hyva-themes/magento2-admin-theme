<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\TestCase;

class SelectorFieldsTest extends TestCase
{
    public function testReadsPastedSkusOnePerLine(): void
    {
        $query = $this->fields()->query($this->request([
            SelectorFields::SKUS_PARAM => " oak-lp-arc \n\nOAK-SF-DUN\noak-lp-arc\n",
        ]));

        $this->assertSame(['oak-lp-arc', 'OAK-SF-DUN'], $query['skus']);
        $this->assertSame('', $query['search']);
    }

    public function testNoSkusByDefault(): void
    {
        $this->assertSame([], $this->fields()->query($this->request([]))['skus']);
    }

    public function testRefusesTooManySkus(): void
    {
        $skus = implode("\n", array_map(static fn (int $index): string => 'sku-' . $index, range(0, SelectorFields::MAX_SKUS)));

        $this->assertNull($this->fields()->query($this->request([SelectorFields::SKUS_PARAM => $skus])));
        $this->assertNull($this->fields()->query($this->request([SelectorFields::SKUS_PARAM => ['a']])));
    }

    private function fields(): SelectorFields
    {
        return new SelectorFields($this->createStub(Type::class));
    }

    private function request(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => $params[$name] ?? $default
        );

        return $request;
    }
}
