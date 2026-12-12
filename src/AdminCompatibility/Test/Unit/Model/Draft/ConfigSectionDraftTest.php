<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Serialize\Serializer\Serialize;

/**
 * Configuration section drafts: one per section, scope, flow, user and session, signed into the key itself.
 */
class ConfigSectionDraftTest extends DraftTestCase
{
    private const SECTION = ['id' => 'web', 'scope' => 'default', 'scopeId' => 0, 'groups' => []];

    public function testTheSaveProofBelongsToItsSectionScopeUserAndSession(): void
    {
        $drafts = $this->drafts();
        $query = $drafts->prepare(self::SECTION, null, null)['draftQuery'];
        $flow = $query[SectionDraft::FLOW];
        $proof = $query[SectionDraft::PROOF];

        self::assertTrue($drafts->accepts(self::SECTION, $flow, $proof));
        self::assertFalse($drafts->accepts(['scopeId' => 1, 'scope' => 'websites'] + self::SECTION, $flow, $proof));
        self::assertFalse($drafts->accepts(self::SECTION, $flow, hash('sha256', 'forged')));
        self::assertFalse($drafts->accepts(['id' => 'unknown'] + self::SECTION, $flow, $proof));
        $this->user = 6;
        self::assertFalse($drafts->accepts(self::SECTION, $flow, $proof));
        $this->user = 5;
        $this->formKeyValue = 'form-key-b';
        self::assertFalse($drafts->accepts(self::SECTION, $flow, $proof));
    }

    public function testARememberedSectionComesBackForItsUserAndIsDiscardedOrCleared(): void
    {
        $drafts = $this->drafts();
        $flow = $drafts->prepare(self::SECTION, null, null)['draftQuery'][SectionDraft::FLOW];
        $drafts->remember(self::SECTION, $flow, [], $drafts->snapshot(self::SECTION));

        $prepared = $drafts->prepare(self::SECTION, $flow, null);
        self::assertArrayHasKey('discardQuery', $prepared);
        $this->user = 6;
        self::assertArrayNotHasKey('discardQuery', $drafts->prepare(self::SECTION, $flow, null));
        $this->user = 5;

        $drafts->prepare(self::SECTION, $flow, $prepared['discardQuery'][SectionDraft::DISCARD]);
        self::assertArrayNotHasKey('discardQuery', $drafts->prepare(self::SECTION, $flow, null));

        $drafts->remember(self::SECTION, $flow, [], $drafts->snapshot(self::SECTION));
        $drafts->clear(self::SECTION, $flow);
        self::assertArrayNotHasKey('discardQuery', $drafts->prepare(self::SECTION, $flow, null));
    }

    private function drafts(): SectionDraft
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn([]);
        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);
        $resources->method('getTableName')->willReturnArgument(0);

        return $this->build(SectionDraft::class, [
            'serializer' => new Serialize(), 'resources' => $resources, 'sections' => ['web' => []],
        ]);
    }
}
