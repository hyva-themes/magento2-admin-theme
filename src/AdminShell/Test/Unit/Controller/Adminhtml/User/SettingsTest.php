<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Controller\Adminhtml\User;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Hyva\AdminShell\Controller\Adminhtml\User\Settings;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class SettingsTest extends TestCase
{
    private UserSettingsInterface&MockObject $settings;
    private int $status = 200;
    private array $data = [];

    protected function setUp(): void
    {
        $this->settings = $this->createMock(UserSettingsInterface::class);
    }

    public function testNeedsAValidFormKey(): void
    {
        $this->settings->expects(self::never())->method('set');

        $this->execute(['code' => 'appearance', 'action' => 'set', 'value' => '{}'], false);

        self::assertSame(403, $this->status);
    }

    public function testOnlyRegisteredBrowserCodes(): void
    {
        $this->settings->expects(self::never())->method('getEntry');

        $this->execute(['code' => 'avatar']);
        self::assertSame(404, $this->status);

        $this->execute(['code' => 'server_only']);
        self::assertSame(404, $this->status);
    }

    public function testRejectsOversizedAndUnreadableDocuments(): void
    {
        $this->settings->expects(self::never())->method('set');

        $this->execute(['code' => 'appearance', 'action' => 'set', 'value' => '{"a":"' . str_repeat('x', 300) . '"}']);
        self::assertSame(413, $this->status);

        $this->execute(['code' => 'appearance', 'action' => 'set', 'value' => '"text"']);
        self::assertSame(400, $this->status);
    }

    public function testSavesAndAnswersWithTheNewVersion(): void
    {
        $this->settings->expects(self::once())->method('set')->with('appearance', ['scheme' => 'dark']);
        $this->settings->method('getEntry')->willReturn(['value' => ['scheme' => 'dark'], 'version' => 'abc', 'updatedAt' => 5]);

        $this->execute(['code' => 'appearance', 'action' => 'set', 'value' => '{"scheme":"dark"}']);

        self::assertSame(200, $this->status);
        self::assertSame(
            ['ok' => true, 'code' => 'appearance', 'value' => ['scheme' => 'dark'], 'version' => 'abc', 'updatedAt' => 5],
            $this->data
        );
    }

    public function testDeletes(): void
    {
        $this->settings->expects(self::once())->method('delete')->with('appearance');
        $this->settings->method('getEntry')->willReturn(null);

        $this->execute(['code' => 'appearance', 'action' => 'delete']);

        self::assertNull($this->data['version']);
    }

    private function execute(array $params, bool $formKey = true): void
    {
        $this->status = 200;
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name): mixed => $params[$name] ?? null);
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn($formKey);
        $registry = new CodeRegistry($this->createStub(LoggerInterface::class), [
            'appearance' => ['maxSize' => 256],
            'server_only' => ['client' => false],
        ]);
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

        (new Settings($context, $factory, $validator, $registry, $this->settings))->execute();
    }
}
