<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\Normaliser;
use Hyva\AdminCompatibility\Plugin\SaveGeneratedVariationsTogether;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Message\Collection;
use Magento\Framework\Message\Error;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Message\Success;
use Magento\Framework\Model\CallbackPool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * New variations of a configurations change, and edits to existing variations, are kept only when their product is
 * saved, judged by this save alone.
 */
class SaveGeneratedVariationsTogetherTest extends TestCase
{
    private const MATRIX = '[{"id":"11","newProduct":0},{"id":null,"newProduct":1,"sku":"chair-Leather"}]';
    private const CHANGED = '[{"id":"11","newProduct":0,"was_changed":true,"status":2},{"id":"12","newProduct":0}]';

    /**
     * @var string[] Transaction calls, saves and after-commit callbacks, in order.
     */
    private array $log = [];

    /**
     * @var int Open transaction depth of the fake connection.
     */
    private int $level = 0;

    /**
     * @var bool Whether an inner transaction was rolled back, so the outer commit fails.
     */
    private bool $innerRolledBack = false;

    /**
     * @var array|null The form draft the session keeps for the product page.
     */
    private ?array $draft = null;

    /**
     * @var Collection Admin messages added by the save.
     */
    private Collection $messages;

    /**
     * @var array|null Route and parameters of the redirect the save returns.
     */
    private ?array $redirect = null;

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->messages = new Collection();
        $this->connection = $this->createStub(AdapterInterface::class);
        $this->connection->method('getTransactionLevel')->willReturnCallback(fn (): int => $this->level);
        $this->connection->method('beginTransaction')->willReturnCallback(function () {
            $this->log[] = 'begin';
            $this->level++;
            return $this->connection;
        });
        // As Magento's connection with its ExecuteCommitCallbacks plugin: callbacks run on the outermost commit and are
        // dropped on a rollback.
        $this->connection->method('commit')->willReturnCallback(function () {
            if ($this->innerRolledBack) {
                throw new \Exception('Rolled back transaction has not been completed correctly.');
            }
            $this->log[] = 'commit';
            if (--$this->level === 0) {
                foreach (CallbackPool::get($this->poolKey()) as $callback) {
                    $callback();
                }
            }
            return $this->connection;
        });
        $this->connection->method('rollBack')->willReturnCallback(function () {
            $this->log[] = 'rollBack';
            $this->level--;
            $this->innerRolledBack = false;
            CallbackPool::clear($this->poolKey());
            return $this->connection;
        });
        CallbackPool::clear($this->poolKey());
    }

    /**
     * Save & Close, Save & Duplicate and Save & New all commit the same way: the redirect does not decide.
     */
    #[DataProvider('successfulSaves')]
    public function testASuccessfulSaveCommitsAndRunsWhatWaitedForTheCommitOnce(?string $back): void
    {
        $result = $this->save(function () {
            $this->afterCommit('reindex');
            return 'saved';
        }, ['back' => $back]);

        self::assertSame('saved', $result);
        self::assertSame(['begin', 'commit', 'reindex'], $this->log);
        self::assertSame([], CallbackPool::get($this->poolKey()));
    }

    public static function successfulSaves(): array
    {
        return [
            'save' => [null], 'save and continue' => ['edit'], 'duplicate' => ['duplicate'], 'save and new' => ['new']
        ];
    }

    #[DataProvider('successfulSaves')]
    public function testARejectedSaveRollsBackAndKeepsItsDraft(?string $back): void
    {
        $result = $this->save(function () {
            $this->afterCommit('reindex');
            $this->draft = ['product' => ['name' => 'Chair']];
            return 'rejected';
        }, ['back' => $back]);

        self::assertSame('rejected', $result);
        self::assertSame(['begin', 'rollBack'], $this->log);
        self::assertSame(['product' => ['name' => 'Chair']], $this->draft);
        self::assertSame([], CallbackPool::get($this->poolKey()));
    }

    public function testADraftOfAnEarlierSaveDoesNotTurnASuccessIntoARollback(): void
    {
        $this->draft = ['product' => ['name' => 'Another product']];

        $result = $this->save(fn () => 'saved');

        self::assertSame('saved', $result);
        self::assertSame(['begin', 'commit'], $this->log);
        // As after Magento's own successful save.
        self::assertNull($this->draft);
    }

    public function testASaveThatThrowsRollsBackAndKeepsTheEarlierDraft(): void
    {
        $this->draft = ['product' => ['name' => 'Another product']];

        try {
            $this->save(function () {
                $this->afterCommit('reindex');
                throw new \RuntimeException('Lost connection');
            });
            self::fail('The error was not passed on.');
        } catch (\RuntimeException $error) {
            self::assertSame('Lost connection', $error->getMessage());
        }
        self::assertSame(['begin', 'rollBack'], $this->log);
        self::assertSame(['product' => ['name' => 'Another product']], $this->draft);
        self::assertSame([], CallbackPool::get($this->poolKey()));
    }

    public function testASaveWithAPartRolledBackIsRejectedInsteadOfReportedAsSaved(): void
    {
        $earlier = new Success('An earlier success');
        $this->messages->addMessage($earlier);

        $result = $this->save(function () {
            $this->afterCommit('reindex');
            $this->innerRolledBack = true;
            $this->messages->addMessage(new Success('You saved the product.'));
            return 'saved';
        }, ['id' => '40', 'set' => '9']);

        self::assertInstanceOf(Redirect::class, $result);
        self::assertSame(['catalog/*/edit', ['id' => 40, '_current' => true, 'set' => 9]], $this->redirect);
        self::assertSame(['begin', 'rollBack'], $this->log);
        self::assertSame(['product' => ['name' => 'Chair'], EditRevision::FIELD => 'revision'], $this->draft);
        self::assertSame([$earlier], $this->messages->getItemsByType(MessageInterface::TYPE_SUCCESS));
        self::assertCount(1, $this->messages->getErrors());
        self::assertSame([], CallbackPool::get($this->poolKey()));
    }

    public function testLeavesOtherSavesToMagento(): void
    {
        // Hyvä Admin switched off, or the original admin's page.
        $this->save(fn () => 'saved', [], enabled: false);
        $this->save(fn () => 'saved', [], enabled: false, post: ['configurable-matrix-serialized' => self::CHANGED]);
        // No new or changed variations.
        $this->save(fn () => 'saved', [], post: [
            EditRevision::FIELD => 'revision', 'configurable-matrix-serialized' => '[{"id":"11","newProduct":0}]'
        ]);
        $this->save(fn () => 'saved', [], post: [
            'configurable-matrix-serialized' => '[{"id":"11","newProduct":0,"was_changed":false}]'
        ]);
        $this->save(fn () => 'saved', [], post: ['product' => ['name' => 'Chair']]);
        self::assertSame([], $this->log);
    }

    /**
     * Edits to existing variations (a variation enabled or disabled, its price or quantity, its quantities per source)
     * are saved before the product too: they go with the product, or not at all.
     */
    #[DataProvider('variantEdits')]
    public function testEditsToExistingVariationsAreKeptOnlyWithTheirProduct(array $post): void
    {
        $result = $this->save(function () {
            $this->log[] = 'variation saved';
            $this->draft = ['product' => ['name' => 'Chair']];
            return 'rejected';
        }, post: $post);
        self::assertSame('rejected', $result);
        self::assertSame(['begin', 'variation saved', 'rollBack'], $this->log);
        self::assertSame(['product' => ['name' => 'Chair']], $this->draft);

        $this->log = [];
        $this->draft = null;
        self::assertSame('saved', $this->save(fn () => 'saved', post: $post));
        self::assertSame(['begin', 'commit'], $this->log);
    }

    public static function variantEdits(): array
    {
        return [
            'status' => [['configurable-matrix-serialized' => self::CHANGED]],
            'price and quantity' => [[
                'configurable-matrix-serialized' => self::CHANGED, 'hyva_admin_configurable_values' => '{"11":"proof"}'
            ]],
            'source quantities' => [['hyva_admin_configurable_source_quantities' => '{"11":{"default":"4"}}']],
        ];
    }

    /**
     * Magento keys the pool by spl_object_hash(), which PHP 8.6 deprecates; the plugin never reads the key itself.
     */
    private function poolKey(): string
    {
        return 'connection-' . spl_object_id($this->connection);
    }

    private function afterCommit(string $entry): void
    {
        CallbackPool::attach($this->poolKey(), function () use ($entry): void {
            $this->log[] = $entry;
        });
    }

    private function save(callable $proceed, array $params = [], bool $enabled = true, ?array $post = null): mixed
    {
        $post ??= [EditRevision::FIELD => 'revision', 'configurable-matrix-serialized' => self::MATRIX];
        $request = $this->createStub(Http::class);
        $request->method('isPost')->willReturn(true);
        $request->method('getPost')->willReturnCallback(fn (string $name) => $post[$name] ?? null);
        $request->method('getPostValue')
            ->willReturn(['product' => ['name' => 'Chair'], EditRevision::FIELD => 'revision']);
        $request->method('getParam')->willReturnCallback(fn (string $name) => $params[$name] ?? null);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);

        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($this->connection);
        $theme = $this->createStub(CurrentTheme::class);
        $theme->method('isEnabled')->willReturn($enabled);
        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('getMessages')->willReturn($this->messages);
        $messages->method('addErrorMessage')->willReturnCallback(function ($text) use ($messages) {
            $this->messages->addMessage(new Error((string) $text));
            return $messages;
        });
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnCallback(function (string $path, array $params) use ($redirect) {
            $this->redirect = [$path, $params];
            return $redirect;
        });
        $redirects = $this->createStub(RedirectFactory::class);
        $redirects->method('create')->willReturn($redirect);

        $plugin = new SaveGeneratedVariationsTogether(
            $resources,
            $this->drafts(),
            $theme,
            $messages,
            $redirects,
            $this->createStub(LoggerInterface::class),
            new NativeSaveRequest($request, new NativeSave($request, new Normaliser()))
        );
        return $plugin->aroundExecute($save, $proceed);
    }

    private function drafts(): DataPersistorInterface
    {
        $test = $this;
        return new class ($test) implements DataPersistorInterface {
            public function __construct(private readonly SaveGeneratedVariationsTogetherTest $test)
            {
            }

            public function set($key, $data)
            {
                $this->test->setDraft($data);
            }

            public function get($key)
            {
                return $this->test->getDraft();
            }

            public function clear($key)
            {
                $this->test->setDraft(null);
            }
        };
    }

    public function setDraft(?array $draft): void
    {
        $this->draft = $draft;
    }

    public function getDraft(): ?array
    {
        return $this->draft;
    }
}
