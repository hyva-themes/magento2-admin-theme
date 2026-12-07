<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Controller\Adminhtml\Grid;

use Hyva\AdminCompatibility\Controller\Adminhtml\Grid\Views;
use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\ViewEditor;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ViewsTest extends TestCase
{
    private ViewEditor&MockObject $editor;
    private int $status = 200;
    private array $data = [];

    protected function setUp(): void
    {
        $this->editor = $this->createMock(ViewEditor::class);
    }

    public function testNeedsAValidFormKey(): void
    {
        $this->editor->expects(self::never())->method('run');

        $this->execute(['namespace' => 'sales_order_grid', 'action' => 'default', 'ref' => 'all'], formKey: false);

        self::assertSame(403, $this->status);
    }

    public function testTeamActionsNeedTheSharePermissionBeforeAnythingRuns(): void
    {
        $this->editor->expects(self::never())->method('run');

        foreach ([['action' => 'create', 'share' => '1'], ['action' => 'reset'], ['action' => 'reorder']] as $params) {
            $this->execute($params + ['namespace' => 'sales_order_grid', 'label' => 'Team', 'snapshot' => '{}'], allowed: false);
            self::assertSame(403, $this->status);
        }
    }

    public function testAnswersTheEditorsRefusalsWithTheirStatus(): void
    {
        $this->editor->method('run')->willReturnCallback(static function (string $namespace, string $action, array $params): never {
            throw $params['ref'] === 's.4' ? new AuthorizationException(__('No.')) : new LocalizedException(__('Gone.'));
        });

        $this->execute(['namespace' => 'sales_order_grid', 'action' => 'delete', 'ref' => 's.4']);
        self::assertSame([403, ['ok' => false, 'message' => 'No.']], [$this->status, $this->data]);

        $this->execute(['namespace' => 'sales_order_grid', 'action' => 'delete', 'ref' => 's.5']);
        self::assertSame([400, ['ok' => false, 'message' => 'Gone.']], [$this->status, $this->data]);
    }

    public function testPassesTheDecodedSnapshotAndAnswersWithTheView(): void
    {
        $this->editor->expects(self::once())->method('run')->with('sales_order_grid', 'create', [
            'ref' => '',
            'label' => 'Late',
            'snapshot' => ['filters' => ['status' => 'processing']],
            'share' => false,
            'refs' => [],
        ])->willReturn(['ref' => 'u.v1', 'message' => 'Saved.']);

        $this->execute([
            'namespace' => 'sales_order_grid', 'action' => 'create', 'label' => 'Late',
            'snapshot' => '{"filters":{"status":"processing"}}',
        ], allowed: false);

        self::assertSame([200, ['ok' => true, 'ref' => 'u.v1', 'message' => 'Saved.']], [$this->status, $this->data]);
    }

    public function testRejectsUnreadableSnapshots(): void
    {
        $this->editor->expects(self::never())->method('run');

        $this->execute(['namespace' => 'sales_order_grid', 'action' => 'update', 'ref' => 'u.v1', 'snapshot' => '{"filters":']);

        self::assertSame(400, $this->status);
    }

    private function execute(array $params, bool $formKey = true, bool $allowed = true): void
    {
        $this->status = 200;
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name): mixed => $params[$name] ?? null);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $resource !== GridViews::SHARE_RESOURCE || $allowed
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getAuthorization')->willReturn($authorization);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn($formKey);
        $json = $this->createStub(Json::class);
        $json->method('setHeader')->willReturnSelf();
        $json->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($json): Json {
            $this->status = $code;
            return $json;
        });
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->data = $data;
            return $json;
        });
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        (new Views($context, $factory, $validator, $this->editor))->execute();
    }
}
