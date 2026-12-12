<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Cms\EditDraft;
use Hyva\AdminCompatibility\Model\Cms\PageRevision;
use Hyva\AdminCompatibility\Plugin\CmsSaveDraft;
use Magento\Cms\Controller\Adminhtml\Page\Save as PageSave;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\MessageInterface;

/**
 * CMS page and block drafts and their save plugin.
 */
class CmsEditDraftTest extends DraftTestCase
{
    private const EDITOR = ['action' => '', 'hidden' => [], 'saveUrl' => '', 'resetUrl' => ''];
    private const POST = [
        'form_key' => 'form-key-a', 'page_id' => '3', 'title' => 'About', 'identifier' => 'taken-url', 'is_active' => '1',
        'content' => '<p>Edited</p>', 'layout_update_xml' => '<xml/>',
    ];

    public function testASignedSaveUrlBelongsToOneKindRecordUserAndSession(): void
    {
        $draft = $this->build(EditDraft::class);
        $context = $draft->enter($this->request(), 'page', 3);
        $query = $this->query($draft->decorate('page', 3, self::EDITOR, $context)['saveUrl']);

        self::assertSame($context['flow'], $draft->flow($this->request($query), 'page', 3, 'save'));
        self::assertNull($draft->flow($this->request($query), 'page', 3, 'edit'), 'another intent');
        self::assertNull($draft->flow($this->request($query), 'block', 3, 'save'), 'another kind');
        self::assertNull($draft->flow($this->request($query), 'page', 4, 'save'), 'another record');
        $this->user = 6;
        self::assertNull($draft->flow($this->request($query), 'page', 3, 'save'), 'another user');
        $this->user = 5;
        $this->formKeyValue = 'form-key-b';
        self::assertNull($draft->flow($this->request($query), 'page', 3, 'save'), 'another session');
    }

    public function testARejectedSaveIsRestoredWithoutTransportFieldsAndCanBeDiscarded(): void
    {
        $draft = $this->build(EditDraft::class);
        $context = $draft->enter($this->request(), 'page', 3);
        $flow = $context['flow'];
        $draft->remember('page', 3, $flow, self::POST + ['store_id' => ['0']], self::POST, 'revision-1');

        $edit = $this->query($draft->editUrl('page', 3, $flow));
        self::assertNull($draft->enter($this->request(['hyva_admin_cms_flow' => $flow]), 'page', 3)['values'] ?: null);
        $context = $draft->enter($this->request($edit), 'page', 3);
        self::assertTrue($context['owned']);
        self::assertSame(
            ['title' => 'About', 'identifier' => 'taken-url', 'is_active' => '1', 'content' => '<p>Edited</p>'],
            $context['values']
        );
        $editor = $draft->decorate('page', 3, self::EDITOR, $context);
        self::assertSame('revision-1', $editor['hidden'][PageRevision::FIELD]);

        $this->user = 6;
        self::assertSame([], $draft->enter($this->request($edit), 'page', 3)['values'], 'another user');
        $this->user = 5;

        $reset = $this->query($editor['resetUrl']);
        $context = $draft->enter($this->request($reset), 'page', 3);
        self::assertTrue($context['discarding']);
        $draft->decorate('page', 3, self::EDITOR, $context);
        self::assertSame([], $draft->enter($this->request($edit), 'page', 3)['values']);
    }

    public function testTheSavePluginKeepsARejectedSaveAndDropsItAfterASuccessfulOne(): void
    {
        $draft = $this->build(EditDraft::class);
        $context = $draft->enter($this->request(), 'page', 3);
        $query = $this->query($draft->decorate('page', 3, self::EDITOR, $context)['saveUrl']);
        $edit = $this->query($draft->editUrl('page', 3, $context['flow']));

        $url = $this->save($draft, $query, function (): void {
            $this->put('cms_page', self::POST);
            $this->addMessage(MessageInterface::TYPE_ERROR);
        });
        self::assertSame('cms/page/edit', $this->route($url));
        self::assertSame('taken-url', $draft->enter($this->request($edit), 'page', 3)['values']['identifier']);
        self::assertNull($this->read('cms_page'), 'Magento\'s own retained data is put back');

        $this->save($draft, $query, fn () => $this->addMessage(MessageInterface::TYPE_ERROR));
        self::assertNotSame([], $draft->enter($this->request($edit), 'page', 3)['values'], 'an old error does not count');

        $this->save($draft, $query, fn () => $this->addMessage(MessageInterface::TYPE_SUCCESS));
        self::assertSame([], $draft->enter($this->request($edit), 'page', 3)['values']);
    }

    private function save(EditDraft $draft, array $query, callable $magento): string
    {
        $plugin = $this->build(CmsSaveDraft::class, ['draft' => $draft]);
        $action = $this->createStub(PageSave::class);
        $action->method('getRequest')->willReturn($this->request($query, self::POST));
        $url = '/admin/cms/page/edit/page_id/3/';
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setUrl')->willReturnCallback(function (string $value) use (&$url, $redirect): Redirect {
            $url = $value;

            return $redirect;
        });
        $plugin->aroundExecute($action, function () use ($magento, $redirect): Redirect {
            $magento();

            return $redirect;
        });

        return $url;
    }
}
