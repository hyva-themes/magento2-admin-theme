<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Block;

use Hyva\AdminShell\Block\Shortcuts;
use Hyva\AdminShell\Block\Shortcuts\Group;
use Hyva\AdminShell\Block\Shortcuts\Shortcut;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context as BlockContext;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ShortcutsTest extends TestCase
{
    private ?ObjectManagerInterface $previousObjects = null;

    protected function setUp(): void
    {
        try {
            $this->previousObjects = ObjectManager::getInstance();
        } catch (\RuntimeException) {
            $this->previousObjects = null;
        }
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(fn (string $type) => $this->createStub($type));
        ObjectManager::setInstance($objects);
    }

    protected function tearDown(): void
    {
        if ($this->previousObjects !== null) {
            ObjectManager::setInstance($this->previousObjects);
        }
    }

    public function testGroupsAndShortcutsInSortOrderWithTheFirstOfEachIdKept(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning');
        $dialog = $this->dialog($logger, [
            'editing' => [$this->group(['id' => 'editing', 'label' => 'Editing', 'sort_order' => 20]), [
                'save' => $this->shortcut(['id' => 'editing.save', 'label' => 'Save', 'keys' => 'Mod+S']),
            ]],
            'global' => [$this->group(['id' => 'global', 'label' => 'Anywhere', 'sort_order' => 10]), [
                'composer' => $this->shortcut(['id' => 'global.composer', 'label' => 'Composer', 'keys' => 'Mod+J', 'sort_order' => 20]),
                'search' => $this->shortcut(['id' => 'global.search', 'label' => 'Search', 'keys' => 'Mod+K', 'sort_order' => 10]),
                'again' => $this->shortcut(['id' => 'global.search', 'label' => 'Search again', 'keys' => 'Mod+E']),
                'broken' => $this->shortcut(['id' => 'global.broken', 'label' => 'Broken', 'keys' => 'Hyper+B']),
            ]],
            'empty' => [$this->group(['id' => 'empty', 'label' => 'Empty', 'sort_order' => 30]), []],
            'unlabelled' => [$this->group(['id' => 'unlabelled']), [
                'hidden' => $this->shortcut(['id' => 'vendor.hidden', 'label' => 'Hidden', 'keys' => 'Mod+H']),
            ]],
        ]);

        $definitions = $dialog->getDefinitions();

        self::assertSame([['id' => 'global', 'label' => 'Anywhere'], ['id' => 'editing', 'label' => 'Editing']], $definitions['groups']);
        self::assertSame(['global.search', 'global.composer', 'editing.save'], array_column($definitions['shortcuts'], 'id'));
        self::assertSame(['global', 'global', 'editing'], array_column($definitions['shortcuts'], 'group'));
        self::assertSame('Search', $definitions['shortcuts'][0]['label']);
        // Logged once, however often the definitions are read.
        $dialog->getDefinitions();
    }

    public function testTheJsonIsSafeInsideAScriptElement(): void
    {
        $dialog = $this->dialog($this->createStub(LoggerInterface::class), [
            'global' => [$this->group(['id' => 'global', 'label' => '</script><b>']), [
                'search' => $this->shortcut(['id' => 'global.search', 'label' => 'A & B', 'keys' => 'Mod+K']),
            ]],
        ]);

        $json = $dialog->getDefinitionsJson();

        self::assertStringNotContainsString('</script>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertSame('</script><b>', json_decode($json, true)['groups'][0]['label']);
    }

    /**
     * @param array<string, array{0: Group, 1: array<string, Shortcut>}> $groups
     */
    private function dialog(LoggerInterface $logger, array $groups): Shortcuts
    {
        $context = $this->createStub(Context::class);
        $context->method('getLogger')->willReturn($logger);
        $blocks = $children = [];
        foreach ($groups as $name => [$group, $shortcuts]) {
            $blocks[$name] = $group;
            $children[$name] = array_keys($shortcuts);
            foreach ($shortcuts as $shortcutName => $shortcut) {
                $blocks[$shortcutName] = $shortcut;
            }
        }
        $children['hyva.admin.shortcuts'] = array_keys($groups);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturnCallback(static fn (string $name): array => $children[$name] ?? []);
        $layout->method('getBlock')->willReturnCallback(static fn (string $name) => $blocks[$name] ?? false);
        foreach ($blocks as $name => $block) {
            $block->setNameInLayout($name);
            $block->setLayout($layout);
        }
        $dialog = new Shortcuts($context, $this->createStub(Session::class));
        $dialog->setNameInLayout('hyva.admin.shortcuts');
        $dialog->setLayout($layout);

        return $dialog;
    }

    private function group(array $data): Group
    {
        return new Group($this->createStub(BlockContext::class), $data);
    }

    private function shortcut(array $data): Shortcut
    {
        return new Shortcut($this->createStub(BlockContext::class), $data);
    }
}
