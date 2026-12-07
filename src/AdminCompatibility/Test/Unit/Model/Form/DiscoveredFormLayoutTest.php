<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\DiscoveredForm;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DiscoveredFormLayoutTest extends TestCase
{
    public static function blocks(): array
    {
        return [
            ['Magento\Framework\View\Element\Text', 'string', 'Instructions', true],
            ['Magento\Framework\View\Element\Text', 'string', '&lt;input name="code"&gt;', false],
            ['Magento\Framework\View\Element\Text', 'object', 'Vendor\Module\Model\Instructions', false],
            ['Vendor\Module\Block\Instructions', 'string', 'Instructions', false],
        ];
    }

    #[DataProvider('blocks')]
    public function testOnlyStaticTextIsAutomaticallySupported(
        string $class,
        string $type,
        string $text,
        bool $expected
    ): void {
        $xml = simplexml_load_string(<<<XML
            <layout xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
                <block class="$class" name="instructions">
                    <arguments><argument name="text" xsi:type="$type">$text</argument></arguments>
                </block>
            </layout>
            XML);
        self::assertSame($expected, (new LayoutPresentation())->isPlainTextBlock($xml->block));
    }

    public function testRendererOccupiesOriginalMagentoOrderingAnchorOnce(): void
    {
        $xml = simplexml_load_string(<<<'XML'
            <layout><body>
                <referenceContainer name="content">
                    <uiComponent name="vendor_form" as="editor" after="title" aclResource="Vendor_Module::edit"/>
                    <block name="intro" before="vendor_form"/>
                    <block name="summary" after="vendor_form"/>
                </referenceContainer>
                <referenceContainer name="content">
                    <block name="hyva.admin.discovered.form"><block name="hyva.admin.discovered.form.toolbar"/></block>
                </referenceContainer>
            </body></layout>
            XML, Element::class);
        $layout = $this->createStub(Layout::class);
        $layout->method('getNode')->willReturn($xml);
        $page = $this->createStub(Page::class);
        $page->method('getLayout')->willReturn($layout);
        $form = new DiscoveredForm();
        $form->prepare('vendor_item_edit', 'vendor_form', [], true);
        $form->bind($page, 'vendor_item_edit');

        self::assertTrue($form->placeAtOriginalPosition($layout));
        self::assertCount(0, $xml->xpath('.//uiComponent'));
        self::assertCount(1, $xml->xpath('.//block[@name="hyva.admin.discovered.form"]'));
        $original = $xml->xpath('.//block[@name="vendor_form"]')[0];
        self::assertSame(ListText::class, (string) $original['class']);
        self::assertSame('editor', (string) $original['as']);
        self::assertSame('title', (string) $original['after']);
        self::assertSame('Vendor_Module::edit', (string) $original['aclResource']);
        self::assertSame('hyva.admin.discovered.form.toolbar', (string) $original->block->block['name']);
        self::assertCount(1, $xml->xpath('.//block[@before="vendor_form"]'));
        self::assertCount(1, $xml->xpath('.//block[@after="vendor_form"]'));
    }

    public function testEditorCleanupDeclinesNewBehaviorAndPreservesIndependentStyles(): void
    {
        $layout = new LayoutPresentation();
        $modals = simplexml_load_string('<referenceContainer name="before.body.end"><uiComponent name="pagebuilder_modal_form"/></referenceContainer>');
        self::assertTrue($layout->isStandardEditorRegion($modals));
        $modals->addChild('uiComponent')->addAttribute('name', 'vendor_editor_workflow');
        self::assertFalse($layout->isStandardEditorRegion($modals));
        self::assertTrue($layout->plainFormHeadAsset(simplexml_load_string('<link src="Magento_Backend::js/bootstrap/editor.js"/>')));
        self::assertFalse($layout->plainFormHeadAsset(simplexml_load_string('<link src="Vendor_Module::js/editor.js"/>')));
        self::assertFalse($layout->plainFormHeadAsset(simplexml_load_string('<link src="Magento_Backend::js/bootstrap/editor.js" defer="defer"/>')));
        self::assertTrue($layout->plainFormHeadAsset(simplexml_load_string('<css src="Vendor_Module::css/comments.css"/>')));
    }

    public function testNeighborContractFollowsParentClassAndTemplateAcrossFormsAndAliases(): void
    {
        $layout = new LayoutPresentation(['content' => ['Vendor\Module\Block\Note' => ['Vendor_Module::note.phtml']]]);
        $block = simplexml_load_string('<block name="vendor.note" class="Vendor\Module\Block\Note" template="Vendor_Module::note.phtml" after="vendor_form"/>');
        self::assertTrue($layout->supportsFormBlock('content', $block));
        $block['name'] = 'another.form.note';
        self::assertTrue($layout->supportsFormBlock('content', $block));
        self::assertFalse($layout->supportsFormBlock('header.inner.left', $block));
        $block['template'] = 'Another_Module::controls.phtml';
        self::assertFalse($layout->supportsFormBlock('content', $block));
        $block['template'] = 'Vendor_Module::note.phtml';
        $block->addChild('arguments');
        self::assertFalse($layout->supportsFormBlock('content', $block));
    }
}
