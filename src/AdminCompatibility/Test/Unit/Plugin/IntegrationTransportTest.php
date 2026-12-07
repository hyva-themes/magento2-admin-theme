<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Form\IntegrationDraft;
use Hyva\AdminCompatibility\Model\Form\IntegrationExchange;
use Hyva\AdminCompatibility\Plugin\IntegrationTransport;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\Integration\Controller\Adminhtml\Integration\TokensExchange;
use Magento\Integration\Helper\Oauth\Data;
use Magento\Integration\Model\Integration;
use PHPUnit\Framework\TestCase;

class IntegrationTransportTest extends TestCase
{
    public function testBlocksPlaintextBeforeSendingCredentials(): void
    {
        $this->expectException(LocalizedException::class);
        (new IntegrationTransport())->beforePostToConsumer(
            $this->createStub(OauthServiceInterface::class),
            1,
            'http://example.test/callback'
        );
    }

    public function testLegacyReauthorizationIsRejectedBeforeTheNativeControllerCanRevokeAToken(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getHeader')->willReturn(false);
        $request->method('getParam')->willReturn('5');
        $action = $this->createStub(TokensExchange::class);
        $action->method('getRequest')->willReturn($request);
        $drafts = $this->createStub(IntegrationDraft::class);
        $drafts->method('id')->willReturn(5);
        $record = $this->createStub(Integration::class);
        $record->method('getData')->willReturnCallback(static fn ($key) => [
            Integration::ENDPOINT => 'https://example.test/callback',
            Integration::IDENTITY_LINK_URL => 'http://example.test/identity',
        ][$key]);
        $service = $this->createStub(IntegrationServiceInterface::class);
        $service->method('get')->willReturn($record);
        $response = $this->createMock(Json::class);
        $response->expects(self::once())->method('setHttpResponseCode')->with(400)->willReturnSelf();
        $response->method('setData')->willReturnSelf();
        $responses = $this->createStub(JsonFactory::class);
        $responses->method('create')->willReturn($response);

        $guard = new IntegrationExchange(
            $this->createStub(Serialize::class),
            $this->createStub(Session::class),
            $this->createStub(AuthorizationInterface::class),
            $service,
            $drafts,
            $this->createStub(Validator::class),
            $responses
        );
        self::assertSame($response, $guard->aroundExecute($action, static fn () => self::fail('Unexpected reauthorization')));
    }

    public function testSavesOnlySecureExternalDestinationsAndRejectsLegacyHttpForReview(): void
    {
        $transport = new IntegrationTransport();
        $service = $this->createStub(IntegrationServiceInterface::class);
        $secure = [
            Integration::CONSUMER_ID => 1, Integration::ENDPOINT => 'https://example.test/callback',
            Integration::IDENTITY_LINK_URL => 'https://example.test/identity',
        ];
        self::assertTrue(IntegrationExchange::supports($secure));
        $transport->beforeCreate($service, $secure);
        $transport->beforeUpdate($service, [Integration::ENDPOINT => '', Integration::IDENTITY_LINK_URL => '']);
        self::assertSame(0, $transport->afterGetConsumerPostMaxRedirects($this->createStub(Data::class), 5));
        $insecure = array_replace($secure, [Integration::IDENTITY_LINK_URL => 'http://example.test/identity']);
        self::assertFalse(IntegrationExchange::supports($insecure));
        $this->expectException(LocalizedException::class);
        $transport->beforeUpdate($service, $insecure);
    }
}
