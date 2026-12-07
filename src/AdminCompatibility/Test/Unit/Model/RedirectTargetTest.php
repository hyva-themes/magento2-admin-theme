<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

/**
 * Uses the real framework Redirect so the test covers whichever accessor the installed edition offers:
 * Mage-OS has Redirect::getUrl(), Magento Open Source and Adobe Commerce do not.
 */
class RedirectTargetTest extends TestCase
{
    public function testReadsAnExplicitUrl(): void
    {
        $result = $this->redirect();
        $result->setUrl('https://example.test/admin/tax/rate/edit/rate/4/');

        self::assertSame('https://example.test/admin/tax/rate/edit/rate/4/', RedirectTarget::url($result));
    }

    public function testReadsTheUrlBuiltFromAPath(): void
    {
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $path, array $params): string => 'https://example.test/admin/' . $path . '/id/' . $params['id'] . '/'
        );
        $result = $this->redirect($urls);
        $result->setPath('review/rating/edit', ['id' => 7]);

        self::assertSame('https://example.test/admin/review/rating/edit/id/7/', RedirectTarget::url($result));
    }

    public function testReadsAnUnsetUrlAsEmpty(): void
    {
        self::assertSame('', RedirectTarget::url($this->redirect()));
    }

    private function redirect(?UrlInterface $urls = null): Redirect
    {
        $redirects = $this->createStub(RedirectInterface::class);
        $redirects->method('updatePathParams')->willReturnArgument(0);

        return new Redirect($redirects, $urls ?? $this->createStub(UrlInterface::class));
    }
}
