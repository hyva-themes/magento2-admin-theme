<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Customer\FormDraft;
use Hyva\AdminCompatibility\Model\Customer\GroupDraft;
use Hyva\AdminCompatibility\Plugin\CustomerGroupSaveDraft;
use Magento\Backend\Model\Session;
use Magento\Customer\Controller\Adminhtml\Group\Save;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\MessageInterface;

/**
 * The customer form's signed rejected save (kept by Magento itself) and the customer group draft.
 */
class CustomerDraftTest extends DraftTestCase
{
    private const GROUP_POST = ['form_key' => 'form-key-a', 'id' => '4', 'code' => 'Wholesale', 'tax_class' => '3'];

    public function testARejectedCustomerSaveIsTrustedOnlyWithItsOwnProofAndFormKey(): void
    {
        $drafts = $this->build(FormDraft::class);
        $data = [
            'customer' => ['entity_id' => '12', 'firstname' => 'Edited'], 'customer_id' => '12',
            'form_key' => 'form-key-a', FormDraft::PROOF => $drafts->proof(12),
        ];

        self::assertSame(12, $drafts->trusted($data)['id']);
        self::assertNull($drafts->trusted([FormDraft::PROOF => $drafts->proof(13)] + $data), 'proof for another customer');
        self::assertNull($drafts->trusted(['customer_id' => '13'] + $data), 'mismatched record');
        self::assertNull($drafts->trusted(['unexpected' => '1'] + $data), 'unknown fields');
        $this->formKeyValue = 'form-key-b';
        self::assertNull($drafts->trusted($data), 'another session');
    }

    public function testAGroupDraftIsRestoredAndDiscarded(): void
    {
        $draft = $this->build(GroupDraft::class);
        $draft->remember(4, ['code' => 'Wholesale', 'tax_class' => '3', 'customer_group_excluded_websites' => []]);
        self::assertTrue($draft->has(4));

        $form = $draft->apply($this->request(), 4, $this->groupForm());
        self::assertSame('Wholesale', $form['groups'][0]['fields'][0]['value']);
        $reset = $this->query($form['reset']);
        self::assertArrayHasKey('hyva_admin_group_discard', $reset);

        $form = $draft->apply($this->request($reset), 4, $this->groupForm());
        self::assertSame('', $form['groups'][0]['fields'][0]['value']);
        self::assertFalse($draft->has(4));
    }

    public function testTheGroupSaveUrlIsSignedForItsRecord(): void
    {
        $draft = $this->build(GroupDraft::class);
        $save = $this->query($draft->apply($this->request(), 4, $this->groupForm())['action']);

        self::assertTrue($draft->matches($this->request($save), 4));
        self::assertFalse($draft->matches($this->request($save), 5));
        $this->formKeyValue = 'form-key-b';
        self::assertFalse($draft->matches($this->request($save), 4));
    }

    public function testTheGroupSavePluginKeepsARejectionAndDropsTheDraftAfterSuccess(): void
    {
        $draft = $this->build(GroupDraft::class);
        $save = $this->query($draft->apply($this->request(), 4, $this->groupForm())['action']);

        $this->save($draft, $save, MessageInterface::TYPE_ERROR);
        self::assertTrue($draft->has(4));

        $this->save($draft, $save, MessageInterface::TYPE_SUCCESS);
        self::assertFalse($draft->has(4));
    }

    private function groupForm(): array
    {
        return ['action' => '', 'reset' => '', 'groups' => [['fields' => [
            ['name' => 'code', 'type' => 'text', 'value' => '', 'disabled' => false, 'notice' => ''],
        ]]]];
    }

    private function save(GroupDraft $draft, array $query, string $message): void
    {
        $data = null;
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(function (string $method, array $arguments) use (&$data): mixed {
            if ($method === 'setCustomerGroupData') {
                $data = $arguments[0];
            }

            return $method === 'getCustomerGroupData' ? $data : null;
        });
        $plugin = $this->build(CustomerGroupSaveDraft::class, ['draft' => $draft, 'session' => $session]);
        $action = $this->createStub(Save::class);
        $action->method('getRequest')->willReturn($this->request($query, self::GROUP_POST));
        $redirect = $this->createStub(Redirect::class);
        $plugin->aroundExecute($action, function () use ($session, $message, $redirect): Redirect {
            $session->setCustomerGroupData(['id' => '4', 'code' => 'Wholesale', 'tax_class_id' => '3']);
            $this->addMessage($message);

            return $redirect;
        });
    }
}
