<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Form\TaxRateDraft;
use Hyva\AdminCompatibility\Plugin\TaxRateSaveDraft;
use Magento\Backend\Model\Session;
use Magento\Directory\Model\Config\Source\Country;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\MessageInterface;
use Magento\Tax\Controller\Adminhtml\Rate\Save;

/**
 * The form family's signed-flow draft (tax rate, as the model for tax rule, sitemap, variable, agreement, design
 * schedule, virtual theme…) and its save plugin.
 */
class TaxRateDraftTest extends DraftTestCase
{
    private const POST = [
        'form_key' => 'form-key-a', 'tax_calculation_rate_id' => '7', 'code' => 'Duplicate', 'tax_country_id' => 'GB',
        'tax_region_id' => '0', 'tax_postcode' => '*', 'rate' => '20', 'title' => ['1' => 'VAT'],
    ];

    private mixed $formData = null;

    public function testARememberedDraftComesBackOnlyInItsOwnFlow(): void
    {
        $draft = $this->draft();
        $flow = $this->flowOf($draft->prepare($this->request(), 7));
        $draft->remember(7, $flow, self::POST);

        $values = $draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['values'];
        self::assertSame('Duplicate', $values['code']);
        self::assertSame('GB', $values['tax_country_id']);
        self::assertSame(['1' => 'VAT'], $values['title']);
        self::assertSame([], $draft->prepare($this->request(), 7)['values']);
    }

    public function testASignedSaveUrlIsAcceptedAndATamperedOneIsNot(): void
    {
        $draft = $this->draft();
        $query = $this->query($draft->prepare($this->request(), 7)['action']);
        $flow = $query['hyva_admin_tax_rate_flow'];

        self::assertSame($flow, $draft->signedFlow($this->request($query), 7));
        self::assertNull($draft->signedFlow($this->request($query), 8), 'proof for another record');
        $query['hyva_admin_tax_rate_draft'] = str_repeat('0', 64);
        self::assertNull($draft->signedFlow($this->request($query), 7), 'tampered proof');
    }

    public function testAnotherUserCannotReadOrUseTheDraft(): void
    {
        $draft = $this->draft();
        $prepared = $draft->prepare($this->request(), 7);
        $flow = $this->flowOf($prepared);
        $draft->remember(7, $flow, self::POST);

        $this->user = 6;
        self::assertSame([], $draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['values']);
        self::assertNull($draft->signedFlow($this->request($this->query($prepared['action'])), 7));
    }

    public function testAnotherSessionCannotUseTheSignedUrl(): void
    {
        $draft = $this->draft();
        $query = $this->query($draft->prepare($this->request(), 7)['action']);

        $this->formKeyValue = 'form-key-b';
        self::assertNull($draft->signedFlow($this->request($query), 7));
    }

    public function testTheResetLinkDiscardsTheDraft(): void
    {
        $draft = $this->draft();
        $flow = $this->flowOf($draft->prepare($this->request(), 7));
        $draft->remember(7, $flow, self::POST);
        $reset = $this->query($draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['resetUrl']);
        self::assertArrayHasKey('hyva_admin_tax_rate_discard', $reset);

        $wrong = ['hyva_admin_tax_rate_discard' => str_repeat('a', 64)] + $reset;
        self::assertNotSame([], $draft->prepare($this->request($wrong), 7)['values'], 'a wrong discard proof keeps it');
        self::assertSame([], $draft->prepare($this->request($reset), 7)['values']);
        self::assertSame([], $draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['values']);
    }

    public function testARejectedSaveKeepsTheValuesAndReturnsToTheEditor(): void
    {
        $draft = $this->draft();
        $query = $this->query($draft->prepare($this->request(), 7)['action']);
        $result = $this->save($draft, $query, function (): void {
            $this->formData = self::POST;
            $this->addMessage(MessageInterface::TYPE_ERROR);
        });

        $flow = $query['hyva_admin_tax_rate_flow'];
        self::assertSame('tax/rate/edit', $this->route($result));
        self::assertSame($flow, $this->query($result)['hyva_admin_tax_rate_flow']);
        self::assertSame('Duplicate', $draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['values']['code']);
        self::assertNull($this->formData, 'Magento\'s own form data is put back');
    }

    public function testASuccessfulSaveDiscardsTheDraft(): void
    {
        $draft = $this->draft();
        $query = $this->query($draft->prepare($this->request(), 7)['action']);
        $flow = $query['hyva_admin_tax_rate_flow'];
        $draft->remember(7, $flow, self::POST);

        $this->save($draft, $query, fn () => $this->addMessage(MessageInterface::TYPE_SUCCESS));

        self::assertSame([], $draft->prepare($this->request(['hyva_admin_tax_rate_flow' => $flow]), 7)['values']);
    }

    public function testAnErrorQueuedBeforeTheSaveDoesNotCount(): void
    {
        $draft = $this->draft();
        $query = $this->query($draft->prepare($this->request(), 7)['action']);
        $this->addMessage(MessageInterface::TYPE_ERROR);

        $result = $this->save($draft, $query, function (): void {
            $this->formData = self::POST;
        });

        self::assertSame('/admin/tax/rate/edit/rate/7/', $result);
        self::assertSame([], $this->stored);
    }

    private function draft(): TaxRateDraft
    {
        return $this->build(TaxRateDraft::class, ['countries' => $this->createStub(Country::class)]);
    }

    private function flowOf(array $prepared): string
    {
        return $this->query($prepared['action'])['hyva_admin_tax_rate_flow'];
    }

    /**
     * Runs the save plugin around a save that does $magento, and returns where it redirects.
     */
    private function save(TaxRateDraft $draft, array $query, callable $magento): string
    {
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(function (string $method, array $arguments): mixed {
            if ($method === 'setFormData') {
                $this->formData = $arguments[0];
            }

            return $method === 'getFormData' ? $this->formData : null;
        });
        $plugin = $this->build(TaxRateSaveDraft::class, ['draft' => $draft, 'session' => $session]);
        $action = $this->createStub(Save::class);
        $action->method('getRequest')->willReturn($this->request($query, self::POST));
        $url = '/admin/tax/rate/edit/rate/7/';
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('getUrl')->willReturnCallback(function () use (&$url): string {
            return $url;
        });
        $redirect->method('setUrl')->willReturnCallback(function (string $value) use (&$url, $redirect): Redirect {
            $url = $value;

            return $redirect;
        });

        $plugin->aroundExecute($action, function () use ($magento, $redirect): Redirect {
            $magento();

            return $redirect;
        });

        return $url;
    }
}
