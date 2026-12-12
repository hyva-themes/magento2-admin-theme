<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Magento\Framework\Message\MessageInterface;

class DraftStoreTest extends DraftTestCase
{
    public function testTheKeyHoldsThePrefixUserAndOwner(): void
    {
        $slot = $this->draftStore()->slot('hyva_admin_x_draft', 7, 'abc');
        $slot->save(['name' => 'A']);

        self::assertSame(['hyva_admin_x_draft_5_7_abc'], array_keys($this->stored));
        self::assertSame(['name' => 'A'], $slot->values());
        self::assertSame(hash('sha256', 'hyva_admin_x_draft_5_7_abc:edit:form-key-a'), $slot->sign('edit'));
    }

    public function testAProofOnlyVerifiesForItsKeyIntentAndSession(): void
    {
        $store = $this->draftStore();
        $proof = $store->slot('p', 7, 'f')->sign('save');

        self::assertTrue($store->slot('p', 7, 'f')->verifies('save', $proof));
        self::assertFalse($store->slot('p', 7, 'f')->verifies('edit', $proof));
        self::assertFalse($store->slot('p', 8, 'f')->verifies('save', $proof));
        self::assertFalse($store->slot('p', 7, 'f')->verifies('save', null));
        $this->user = 6;
        self::assertFalse($store->slot('p', 7, 'f')->verifies('save', $proof));
        $this->user = 5;
        $this->formKeyValue = 'form-key-b';
        self::assertFalse($store->slot('p', 7, 'f')->verifies('save', $proof));
    }

    public function testSignedFlowNeedsAWellFormedFlowAndItsProof(): void
    {
        $store = $this->draftStore();
        $flow = $store->newFlow();
        $proof = $store->slot('p', 7, $flow)->sign('save');

        self::assertSame($flow, $store->signedFlow($this->request(['f' => $flow, 'x' => $proof]), 'f', 'x', 'save', 'p', 7));
        self::assertNull($store->signedFlow($this->request(['f' => $flow, 'x' => $proof]), 'f', 'x', 'save', 'p', 8));
        self::assertNull($store->signedFlow($this->request(['f' => 'ABC', 'x' => $proof]), 'f', 'x', 'save', 'p', 7));
        self::assertNull($store->token(['array']));
        self::assertNull($store->token(strtoupper($flow)));
    }

    public function testAnEntryInAnotherShapeIsIgnored(): void
    {
        $slot = $this->draftStore()->slot('p', 7);
        $this->stored['p_5_7'] = ['revision' => 'r', 'fields' => ['a' => 1]];

        self::assertNull($slot->entry());
        self::assertSame([], $slot->values());
        self::assertNull($slot->discardProof('d'));
    }

    public function testDiscardNeedsTheProofForTheCurrentRevision(): void
    {
        $slot = $this->draftStore()->slot('p', 7);
        $slot->save(['a' => '1']);
        $old = $slot->discardProof('d');
        $slot->save(['a' => '2'], ['extra' => true]);
        $slot->amend(['more' => 1]);

        self::assertFalse($slot->discardIfRequested($this->request(['d' => $old]), 'd'));
        self::assertSame(['a' => '2'], $slot->values());
        self::assertTrue($slot->entry()['extra']);
        self::assertTrue($slot->discardIfRequested($this->request(['d' => $slot->discardProof('d')]), 'd'));
        self::assertNull($slot->entry());
    }

    public function testARetryTokenOnlyReturnsItsOwnPayload(): void
    {
        $slot = $this->draftStore()->slot('p', 7);
        $token = $slot->stash(['data' => ['name' => 'A']]);

        self::assertSame(['name' => 'A'], $slot->claim($token)['data']);
        self::assertNull($slot->claim(str_repeat('a', 32)));
        self::assertNull($slot->claim(null));
        self::assertNull($this->draftStore()->slot('p', 8)->claim($token));
        $this->user = 6;
        self::assertNull($this->draftStore()->slot('p', 7)->claim($token));
    }

    public function testTheGuardOnlyCountsMessagesAddedAfterTheSnapshot(): void
    {
        $guard = $this->service(\Hyva\AdminCompatibility\Model\Draft\SaveGuard::class);
        $this->addMessage(MessageInterface::TYPE_ERROR);
        $before = $guard->snapshot();

        self::assertFalse($guard->failed($before));
        self::assertFalse($guard->succeeded($before));
        $this->addMessage(MessageInterface::TYPE_SUCCESS);
        self::assertTrue($guard->succeeded($before));
        self::assertFalse($guard->failed($before));
        self::assertTrue($guard->accepts($this->request([], ['form_key' => 'k']), 'Magento_Backend::admin'));
        self::assertFalse($guard->accepts($this->request(['form_key' => 'k'], ['form_key' => 'k'], ['form_key' => 'q']), 'x'));
        self::assertFalse($guard->accepts($this->request(), 'Magento_Backend::admin'), 'not a post');
    }
}
