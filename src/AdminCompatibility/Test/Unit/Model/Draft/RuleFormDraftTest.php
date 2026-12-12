<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\CartPriceRule\FormDraft;

/**
 * Cart and catalog price rule drafts.
 */
class RuleFormDraftTest extends DraftTestCase
{
    private const EDITOR = ['action' => '', 'continueUrl' => 'continue', 'reset' => 'reset'];

    public function testTheEditorPostsToSignedSaveAndContinueUrls(): void
    {
        $draft = $this->build(FormDraft::class);
        $context = $draft->enter($this->request(), 9);
        self::assertFalse($context['owned']);
        $editor = $draft->decorate(9, self::EDITOR, $context);

        self::assertSame('sales_rule/promo_quote/save', $this->route($editor['action']));
        $save = $this->query($editor['action']);
        $continue = $this->query($editor['continueUrl']);
        self::assertSame('edit', $continue['back']);
        self::assertSame($context['flow'], $draft->flow($this->request($save), 9, 'save'));
        self::assertSame($context['flow'], $draft->flow($this->request($continue), 9, 'continue'));
        self::assertNull($draft->flow($this->request($save), 9, 'continue'));
        self::assertNull($draft->flow($this->request($save), 10, 'save'));
        $save['hyva_admin_cart_rule_draft'] = hash('sha256', 'forged');
        self::assertNull($draft->flow($this->request($save), 9, 'save'));
        self::assertSame('reset', $editor['reset'], 'no draft: the reset link stays Magento\'s');
    }

    public function testARememberedRuleComesBackForItsUserOnlyAndCanBeDiscarded(): void
    {
        $draft = $this->build(FormDraft::class);
        $flow = $draft->enter($this->request(), 9)['flow'];
        $draft->remember(9, $flow, ['form_key' => 'x', 'name' => 'Rule', 'from_date' => new \DateTimeImmutable('2026-01-02')]);
        $edit = $this->query($draft->editUrl(9, $flow));
        self::assertSame('9', $edit['id']);

        $context = $draft->enter($this->request($edit), 9);
        self::assertSame(['name' => 'Rule', 'from_date' => '2026-01-02'], $context['values']);
        self::assertSame([], $draft->enter($this->request(['hyva_admin_cart_rule_flow' => $flow]), 9)['values']);

        $this->user = 6;
        self::assertSame([], $draft->enter($this->request($edit), 9)['values']);
        $this->user = 5;

        $reset = $this->query($draft->decorate(9, self::EDITOR, $context)['reset']);
        $context = $draft->enter($this->request($reset), 9);
        self::assertTrue($context['discarding']);
        self::assertSame([], $context['values']);
        $draft->decorate(9, self::EDITOR, $context);
        self::assertSame([], $draft->enter($this->request($edit), 9)['values']);
    }
}
