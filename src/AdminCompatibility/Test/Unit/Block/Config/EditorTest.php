<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Block\Config;

use Hyva\AdminCompatibility\Block\Adminhtml\Config\Editor;
use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Config\Model\Config\Structure;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\Escaper;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EditorTest extends TestCase
{
    public function testMalformedHelpIsRepairedAndStillEscapedWithoutLogging(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('critical');
        // Magento's backend template and Escaper ask the global object manager for their helpers.
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnMap([
            [LoggerInterface::class, $logger],
            [InlineInterface::class, $this->createStub(InlineInterface::class)],
            [JsonHelper::class, $this->createStub(JsonHelper::class)],
            [DirectoryHelper::class, $this->createStub(DirectoryHelper::class)],
        ]);
        $instance = new \ReflectionProperty(AppObjectManager::class, '_instance');
        $previous = $instance->getValue();
        AppObjectManager::setInstance($objects);
        try {
            $this->assertHelpIsRepaired();
        } finally {
            $instance->setValue(null, $previous);
        }
    }

    private function assertHelpIsRepaired(): void
    {
        $context = $this->createStub(Context::class);
        $context->method('getEscaper')->willReturn(new Escaper());
        $editor = new Editor(
            $context,
            $this->createStub(SectionForm::class),
            $this->createStub(Structure::class),
            $this->createStub(Session::class),
            $this->createStub(SectionDraft::class),
            $this->createStub(FallbackDiagnostics::class)
        );

        // Magento_Analytics' comment closes a `</br>`; Commerce Services Connector nests a list straight in a list.
        self::assertSame(
            'Reports.  See <a href="https://example.com/terms">terms</a>.<ol></ol><ul><li>Keys</li></ul>alert(1)',
            $editor->getHelpHtml(
                'Reports. </br> See <a target="_blank" href="https://example.com/terms" onclick="alert(1)">terms</a>.'
                . '<ol><ul><li>Keys</li></ul></ol><script>alert(1)</script>'
            )
        );
    }
}
