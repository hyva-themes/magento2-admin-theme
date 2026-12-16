<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Hyva\AdminCompatibility\Model\Form\ThemeEditorButtonInterface;
use Hyva\AdminCompatibility\Model\Form\ThemeEditorExtensions;
use Hyva\AdminCompatibility\Model\Form\VirtualTheme;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Model\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeEditorTest extends TestCase
{
    private const STOCK = 'https://shop.test/admin/admin/system_design_theme/delete/id/7/key/signed/';
    private const OWN = 'https://shop.test/admin/vendor/theme/delete/id/7/key/signed/';

    public function testOnlyDeclaredDisplayFieldsAndButtonsAreAccepted(): void
    {
        $button = $this->createStub(ThemeEditorButtonInterface::class);
        $extensions = new ThemeEditorExtensions(
            ['colors' => ['ignore' => true], 'other' => ['ignore' => false]],
            ['vendor_button' => $button, 'broken_button' => 'Vendor\\Missing']
        );

        self::assertTrue($extensions->ignoresField('colors'));
        self::assertFalse($extensions->ignoresField('other'));
        self::assertFalse($extensions->ignoresField('unknown'));
        self::assertSame($button, $extensions->button('vendor_button'));
        self::assertNull($extensions->button('broken_button'));
        self::assertNull($extensions->button('unknown_button'));
    }

    public function testNoDeleteButtonMeansNoDelete(): void
    {
        self::assertSame('', $this->readDelete(null, 'POST')['delete']);
    }

    public function testMagentoDeleteStaysAGetToItsOwnAction(): void
    {
        $escaper = new Escaper();
        $onclick = sprintf("deleteConfirm('%s', '%s', {data: {}})", $escaper->escapeJs('Sure?'), self::STOCK);

        self::assertSame(
            ['delete' => self::STOCK, 'deletePost' => false, 'deleteMessage' => 'Are you sure you want to do this?'],
            $this->readDelete($onclick, null)
        );
    }

    public function testAModuleDeleteKeepsItsTargetMethodAndMessage(): void
    {
        $escaper = new Escaper();
        $prompt = $escaper->escapeJs($escaper->escapeHtml("Delete this theme's settings?"));

        self::assertSame(
            ['delete' => self::OWN, 'deletePost' => true, 'deleteMessage' => "Delete this theme's settings?"],
            $this->readDelete(sprintf("deleteConfirm('%s', '%s', {data: {}})", $prompt, self::OWN), 'POST')
        );
        self::assertSame(
            ['delete' => self::OWN, 'deletePost' => false, 'deleteMessage' => 'Sure?'],
            $this->readDelete(sprintf("deleteConfirm('Sure?', '%s')", self::OWN), 'GET')
        );
    }

    /**
     * @dataProvider rejectedDeletes
     */
    #[DataProvider('rejectedDeletes')]
    public function testAnUnreadableOrUnauthorizedDeleteKeepsThePageOnMagento(string $onclick, ?string $method): void
    {
        $this->expectException(LegacyFormRejected::class);
        $this->readDelete($onclick, $method);
    }

    public static function rejectedDeletes(): array
    {
        return [
            'script' => ["setLocation('" . self::OWN . "')", 'POST'],
            'extra code' => ["deleteConfirm('Sure?', '" . self::OWN . "'); alert(1)", 'POST'],
            'unknown action' => ["deleteConfirm('Sure?', '" . self::OWN . "', {data: {}})", null],
            'wrong method' => ["deleteConfirm('Sure?', '" . self::OWN . "', {data: {}})", 'GET'],
        ];
    }

    /**
     * @param string|null $method the HTTP method the module's delete action accepts, null for no admin action
     */
    private function readDelete(?string $onclick, ?string $method): array
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getResource')->willReturnCallback(
            static fn (string $url, string $requested): ?string => $url === self::OWN && $requested === $method
                ? 'Vendor_Theme::delete' : null
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $editor = $this->createStub(Edit::class);
        $editor->method('getUrl')->willReturn(self::STOCK);
        $theme = $this->createStub(Theme::class);
        $theme->method('getId')->willReturn(7);
        $theme->method('hasChildThemes')->willReturn(false);
        $button = $onclick === null ? null : new Item(['onclick' => $onclick]);
        $editorModel = new VirtualTheme(new ThemeEditorExtensions(), $actions, $authorization);

        return (new \ReflectionMethod(VirtualTheme::class, 'readDelete'))->invoke($editorModel, $editor, $button, $theme);
    }
}
