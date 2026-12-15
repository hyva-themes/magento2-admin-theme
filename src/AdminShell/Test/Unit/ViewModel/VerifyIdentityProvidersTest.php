<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\ViewModel;

use Hyva\AdminShell\ViewModel\VerifyIdentityProviders;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use PHPUnit\Framework\TestCase;

class VerifyIdentityProvidersTest extends TestCase
{
    public function testListsOnlyProvidersWithAVerifyIdentityAction(): void
    {
        $actions = [
            'google' => [
                'verifyidentity' => 'tfa/google/verifyidentity',
                'verifyidentitypost' => 'tfa/google/verifyidentitypost',
            ],
            'custom' => ['configurepost' => 'tfa/custom/configurepost', 'authpost' => 'tfa/custom/authpost'],
            'blank' => ['verifyidentity' => ''],
        ];
        $tfa = $this->createStub(TfaInterface::class);
        $tfa->method('getProvider')->willReturnCallback(function (string $code) use ($actions): ?ProviderInterface {
            if (!isset($actions[$code])) {
                return null;
            }
            $provider = $this->createStub(ProviderInterface::class);
            $provider->method('getExtraActions')->willReturn($actions[$code]);
            return $provider;
        });

        $list = [
            ['code' => 'custom', 'name' => 'Custom', 'url' => 'https://example.test/admin/'],
            ['code' => 'google', 'name' => 'Google Authenticator', 'url' => 'https://example.test/admin/tfa/google/'],
            ['code' => 'blank', 'name' => 'Blank', 'url' => 'https://example.test/admin/'],
            ['code' => 'removed', 'name' => 'Removed', 'url' => 'https://example.test/admin/'],
            ['name' => 'No code'],
        ];

        self::assertSame([$list[1]], (new VerifyIdentityProviders($tfa))->filter($list));
    }
}
