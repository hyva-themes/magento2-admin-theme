<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\LegacyFormButtons;
use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Hyva\AdminCompatibility\Model\Form\UiFormButtons;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class LegacyFormButtonsTest extends TestCase
{
    public function testStockContainerButtonsBecomeTheNativeToolbar(): void
    {
        $toolbar = $this->buttons()->translate($this->stock(), 'edit_form', '/rate/save');

        self::assertSame('Save', $toolbar['saveLabel']);
        self::assertSame(['/rate/index', 'Back'], [$toolbar['backUrl'], $toolbar['backLabel']]);
        self::assertTrue($toolbar['reset']);
        self::assertSame(['label' => 'Delete', 'prompt' => 'Are you sure?', 'url' => '/rate/delete'], $toolbar['deletePost']);
        self::assertSame('/rate/save/back/edit/', $toolbar['continueUrl']);
    }

    #[DataProvider('rejections')]
    public function testUnknownButtonBehaviourKeepsTheOriginalPage(array $items): void
    {
        try {
            $this->buttons()->translate($items, 'edit_form', '/rate/save');
            self::fail('Expected form.legacy.button');
        } catch (LegacyFormRejected $rejection) {
            self::assertSame('form.legacy.button', $rejection->reason);
        }
    }

    public static function rejections(): array
    {
        $save = ['save' => self::item(['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save', 'target' => '#edit_form']]]])];
        return [
            'no save' => [['back' => self::item(['label' => 'Back', 'onclick' => "setLocation('/rate/index')"])]],
            'save for another form' => [['save' => self::item(['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save', 'target' => '#other']]]])]],
            'unknown key' => [$save + ['print' => self::item(['label' => 'Print', 'onclick' => "setLocation('/rate/print')", 'disabled' => true])]],
            'submit type' => [$save + ['apply' => self::item(['label' => 'Apply', 'type' => 'submit'])]],
            'script' => [$save + ['apply' => self::item(['label' => 'Apply', 'onclick' => 'vendor.apply()'])]],
            'delete with GET' => [$save + ['delete' => self::item(['label' => 'Delete', 'onclick' => "deleteConfirm('Sure?', '/rate/delete')"])]],
            'reset with script' => [$save + ['reset' => self::item(['label' => 'Reset', 'onclick' => 'form.reset()'])]],
            'save-like link' => [$save + ['save_and_continue' => self::item(['label' => 'Continue', 'onclick' => "setLocation('/rate/save')"])]],
        ];
    }

    private function stock(): array
    {
        return [
            'back' => self::item(['label' => 'Back', 'onclick' => "setLocation('/rate/index')", 'class' => 'back', 'level' => -1]),
            'reset' => self::item(['label' => 'Reset', 'onclick' => 'setLocation(window.location.href)', 'class' => 'reset']),
            'delete' => self::item(['label' => 'Delete', 'onclick' => "deleteConfirm('Are you sure?', '/rate/delete', {data: {}})"]),
            'save' => self::item(['label' => 'Save', 'class' => 'save primary', 'data_attribute' => [
                'mage-init' => ['button' => ['event' => 'save', 'target' => '#edit_form']],
            ]]),
            'saveandcontinue' => self::item(['label' => 'Save and Continue Edit', 'data_attribute' => [
                'mage-init' => ['button' => ['event' => 'saveAndContinueEdit', 'target' => '#edit_form']],
            ]]),
        ];
    }

    private static function item(array $data): Item
    {
        /** @var Item $item */
        $item = (new ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $item->setData($data);
        return $item;
    }

    private function buttons(): LegacyFormButtons
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getNavigationUrl')->willReturnCallback(
            static fn (?string $click): ?string => preg_match("~\\AsetLocation\\('([^']+)'\\)\\z~", (string) $click, $m) ? $m[1] : null
        );
        $actions->method('getResource')->willReturn('Vendor_Rates::rates');
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        return new LegacyFormButtons(new UiFormButtons($this->createStub(ButtonProviderFactory::class), $acl, $actions));
    }
}
