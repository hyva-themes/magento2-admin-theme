<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Category\DraftContext;
use Hyva\AdminCompatibility\Plugin\CategoryDraftRecovery;
use Magento\Backend\Model\Session;
use Magento\Catalog\Controller\Adminhtml\Category\Save;
use Magento\Framework\Controller\Result\Redirect;

/**
 * Category drafts: a rejected save is kept in the session under a retry token that the redirect carries.
 */
class CategoryDraftTest extends DraftTestCase
{
    private const POST = ['form_key' => 'form-key-a', 'entity_id' => '4', 'store_id' => '0', 'name' => 'Seating', 'url_key' => 'taken'];

    private array $session = [];

    public function testTheDraftBelongsToOneCategoryAndStore(): void
    {
        self::assertSame(['id' => 4, 'store' => 0], DraftContext::fromPost(self::POST));
        self::assertNull(DraftContext::fromPost(['entity_id' => '1'] + self::POST), 'root categories are not edited');
        self::assertNull(DraftContext::fromPost(['parent' => '3', 'entity_id' => '4'] + self::POST));
        self::assertSame(['parent' => 3, 'store' => 0], DraftContext::fromPost(['parent' => '3', 'store_id' => '0']));
        self::assertNull(DraftContext::fromPost(['parent' => '3', 'store_id' => '1']), 'new categories start in all stores');
        self::assertNull(DraftContext::token($this->request([DraftContext::RETRY => 'not-a-token']), DraftContext::RETRY));
    }

    public function testARejectedSaveIsKeptUnderARetryToken(): void
    {
        [$path, $params] = $this->save(rejected: true);

        self::assertSame('catalog/category/edit', $path);
        $token = $params['_query'][DraftContext::RETRY];
        self::assertNotNull(DraftContext::token($this->request([DraftContext::RETRY => $token]), DraftContext::RETRY));
        $stored = $this->sessionEntry();
        self::assertSame($token, $stored['token']);
        self::assertSame('taken', $stored['data']['url_key']);
        self::assertSame('previous', $this->session['category_data'], 'Magento\'s own category data is put back');
    }

    public function testASuccessfulSaveDiscardsTheDraft(): void
    {
        $this->save(rejected: true);
        self::assertNotNull($this->sessionEntry());

        $this->save(rejected: false);
        self::assertNull($this->sessionEntry());
    }

    private function sessionEntry(): ?array
    {
        foreach ($this->session as $key => $value) {
            if (str_starts_with($key, 'hyva_admin_category_draft_')) {
                return $value;
            }
        }

        return null;
    }

    private function save(bool $rejected): array
    {
        $this->session['category_data'] = 'previous';
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(fn (string $key = ''): mixed => $this->session[$key] ?? null);
        $session->method('__call')->willReturnCallback(function (string $method, array $arguments): mixed {
            match ($method) {
                'setData' => $this->session[$arguments[0]] = $arguments[1],
                'unsetData' => $this->session = array_diff_key($this->session, [$arguments[0] => true]),
                'setCategoryData' => $this->session['category_data'] = $arguments[0],
                default => null,
            };

            return $method === 'getCategoryData' ? $this->session['category_data'] ?? null : null;
        });
        $request = $this->request([DraftContext::SUBMIT => '1'], self::POST);
        $plugin = $this->build(CategoryDraftRecovery::class, ['request' => $request, 'session' => $session]);
        $action = $this->createStub(Save::class);
        $redirected = [null, []];
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('getUrl')->willReturn('https://example.test/admin/catalog/category/edit/id/4/');
        $redirect->method('setPath')->willReturnCallback(function (string $path, array $params) use (&$redirected, $redirect) {
            $redirected = [$path, $params];

            return $redirect;
        });

        $plugin->beforeExecute($action);
        if ($rejected) {
            $session->setCategoryData(self::POST);
        }
        $plugin->afterExecute($action, $redirect);

        return $redirected;
    }
}
