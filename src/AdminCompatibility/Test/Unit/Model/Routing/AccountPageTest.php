<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\AccountDraft;
use Hyva\AdminCompatibility\Model\Routing\AccountPage;
use Magento\Backend\Block\System\Account\Edit\Form as FormBlock;
use Magento\Backend\Block\System\Account\Edit\FormFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AccountPageTest extends TestCase
{
    public function testNamesTheFormAsMagentoDoesBeforeRenderingIt(): void
    {
        $calls = [];
        $block = $this->createStub(FormBlock::class);
        $block->method('setNameInLayout')->willReturnCallback(function (string $name) use ($block, &$calls) {
            $calls[] = 'name:' . $name;
            return $block;
        });
        $block->method('setTemplate')->willReturnSelf();
        $block->method('toHtml')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'render';
            return '';
        });
        $block->method('getForm')->willReturn($this->createStub(Form::class));
        $forms = $this->createStub(FormFactory::class);
        $forms->method('create')->willReturn($block);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $draft = $this->createStub(AccountDraft::class);
        $draft->method('accountId')->willReturn(0);
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);

        $page = new AccountPage($forms, $authorization, $this->createStub(LoggerInterface::class), $draft);

        self::assertFalse($page->prepare($request), 'No signed-in account');
        self::assertSame(['name:adminhtml.system.account.edit.form', 'render'], $calls);
    }
}
