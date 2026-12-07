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

    public function testDeleteWithoutPostDataNeedsAControllerThatTakesPost(): void
    {
        $items = ['save' => $this->stock()['save'], 'delete' => self::item(['label' => 'Delete', 'onclick' => "deleteConfirm('Sure?', '/rate/delete')"])];

        self::assertSame('/rate/delete', $this->buttons()->translate($items, 'edit_form', '/rate/save')['deletePost']['url']);
        try {
            $this->buttons(static fn (string $url, string $method): ?string => $method === 'POST' ? null : 'Vendor_Rates::rates')
                ->translate($items, 'edit_form', '/rate/save');
            self::fail('Expected form.legacy.button');
        } catch (LegacyFormRejected $rejection) {
            self::assertSame('form.legacy.button', $rejection->reason);
        }
    }

    public function testDeletePostDataBecomesHiddenFields(): void
    {
        $items = ['save' => $this->stock()['save'], 'delete' => self::item([
            'label' => 'Delete',
            'onclick' => "deleteConfirm('Sure?', '/segment/delete/id/5', {data: {customersegment_id: 5, 'mode': \"all\"}})",
        ])];

        $delete = $this->buttons()->translate($items, 'edit_form', '/segment/save')['deletePost'];

        self::assertSame('/segment/delete/id/5', $delete['url']);
        self::assertSame(['customersegment_id' => '5', 'mode' => 'all'], $delete['fields']);
    }

    public function testConfirmSetLocationBecomesAConfirmedLink(): void
    {
        $items = ['save' => $this->stock()['save'], 'run_now' => self::item([
            'label' => 'Run Now',
            'onclick' => "confirmSetLocation('Match &quot;now&quot;?', '/reminder/run/id/2')",
        ])];

        $links = $this->buttons()->translate($items, 'edit_form', '/reminder/save')['links'] ?? [];

        self::assertSame([['/reminder/run/id/2', 'Match "now"?']], array_map(static fn (array $link): array => [$link['url'], $link['confirm'] ?? null], $links));
    }

    public function testSaveAfterAFailedSaveDropsTheReturnedBackParameter(): void
    {
        self::assertSame('/rate/save/back/edit/', $this->buttons()->translate($this->stock(), 'edit_form', '/rate/save/back/edit')['continueUrl']);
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
            'delete posting the form key' => [$save + ['delete' => self::item(['label' => 'Delete', 'onclick' => "deleteConfirm('Sure?', '/rate/delete', {data: {form_key: 'x'}})"])]],
            'delete posting a script value' => [$save + ['delete' => self::item(['label' => 'Delete', 'onclick' => "deleteConfirm('Sure?', '/rate/delete', {data: {id: rate.id()}})"])]],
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

    private function buttons(?\Closure $resource = null): LegacyFormButtons
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getNavigationUrl')->willReturnCallback(
            static fn (?string $click): ?string => preg_match("~\\AsetLocation\\('([^']+)'\\)\\z~", (string) $click, $m) ? $m[1] : null
        );
        $actions->method('getResource')->willReturnCallback($resource ?? static fn (): string => 'Vendor_Rates::rates');
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        return new LegacyFormButtons(new UiFormButtons($this->createStub(ButtonProviderFactory::class), $acl, $actions));
    }
}
