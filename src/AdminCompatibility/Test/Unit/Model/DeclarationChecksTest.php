<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model;

use Hyva\AdminCompatibility\Model\Category\SelectorTree;
use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\ViewModel\CategorySelector;
use Hyva\AdminCompatibility\ViewModel\ProductCollectionKinds;
use Hyva\AdminCompatibility\ViewModel\ProductSections;
use InvalidArgumentException;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\FileSystem;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * The module declarations checked by DeclarationCheck: developer mode names the mistake and the closest valid name,
 * production logs it once and carries on as before.
 */
class DeclarationChecksTest extends TestCase
{
    public function testAFieldPlacedInAnUnknownCardNamesTheClosestPlacement(): void
    {
        $sections = new ProductSections([], ['my_attribute' => 'seo/advanced-settings'], [], $this->check());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('entry "my_attribute" places it in "seo/advanced-settings", which is no section');
        $sections->arrange([], 'simple');
    }

    public function testAFieldEntryWithAnUnknownKeyNamesTheKnownOnes(): void
    {
        $fields = ['my_attribute' => ['place' => 'seo/advanced', 'lable' => 'Care']];
        $sections = new ProductSections([], $fields, [], $this->check());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Did you mean "label"?');
        $sections->arrange([], 'simple');
    }

    public function testAGroupMenuLinkWithoutARouteIsReported(): void
    {
        $groups = ['my-listing' => ['menuLink' => ['label' => 'Movements']]];
        $sections = new ProductSections([], [], $groups, $this->check());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a menuLink needs a label and a route');
        $sections->arrange([], 'simple');
    }

    public function testValidPlacementsPassAndProductionOnlyLogsOnce(): void
    {
        $fields = ['a' => 'seo/advanced', 'b' => ['place' => 'seo', 'label' => 'B', 'wide' => true]];
        $valid = new ProductSections([], $fields, [
            'g' => 'shopper/options',
            'h' => ['menuLink' => ['label' => 'L', 'route' => 'vendor/x/index', 'idParam' => 'id']],
        ], $this->check());
        self::assertSame([], $valid->arrange([], 'simple')[ProductSections::LINKS]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $check = new DeclarationCheck($this->state(State::MODE_PRODUCTION), $logger);
        $wrong = new ProductSections([], ['my_attribute' => 'nowhere'], [], $check);
        $wrong->arrange([], 'simple');
        $wrong->arrange([], 'simple');
        (new ProductSections([], ['my_attribute' => 'nowhere'], [], $check))->arrange([], 'simple');
    }

    public function testAnUnregisteredCollectionKindNamesTheClosestKind(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('asks for kind "bundel"');
        $this->expectExceptionMessage('Did you mean "bundle"?');
        (new ProductCollectionKinds([], $this->check()))->kind(['kind' => 'bundel']);
    }

    public function testACollectionKindTemplateMustBeATemplateFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The template of product collection kind "swatches"');
        (new ProductCollectionKinds(['swatches' => 'swatches.phtml'], $this->check()))->template('swatches');
    }

    public function testAPresentationThatIsNoFieldPresentationIsReported(): void
    {
        $extensions = new FieldExtensions(
            $this->createStub(FileSystem::class),
            $this->createStub(Validator::class),
            $this->createStub(TextFieldPresentation::class),
            $this->createStub(AuthorizationInterface::class),
            presentations: ['swatches' => new stdClass()],
            check: $this->check()
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"swatches" in ' . FieldExtensions::class . '\'s presentations argument does not'
            . ' implement');
        $extensions->prepareField(['formElement' => 'select', 'component' => 'Magento_Ui/js/form/element/select']);
    }

    public function testAnUnknownCategorySelectorOptionOrPresentationIsReported(): void
    {
        $selector = new CategorySelector(
            $this->createStub(UrlInterface::class),
            $this->createStub(SelectorTree::class),
            $this->createStub(Escaper::class),
            $this->check()
        );
        $selector->fieldAttribute(['presentation' => 'inline', 'appearance' => 'tokens', 'chipLimit' => 3]);

        try {
            $selector->fieldAttribute(['chiplimit' => 3]);
            self::fail('An unknown option should be reported.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Did you mean "chipLimit"?', $exception->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('presentation "dialog" in the options of');
        $selector->fieldAttribute(['presentation' => 'dialog']);
    }

    private function check(): DeclarationCheck
    {
        return new DeclarationCheck($this->state(State::MODE_DEVELOPER), $this->createStub(LoggerInterface::class));
    }

    private function state(string $mode): State
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return $state;
    }
}
