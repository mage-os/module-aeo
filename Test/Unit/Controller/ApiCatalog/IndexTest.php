<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Controller\ApiCatalog;

use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Controller\ApiCatalog\Index;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Seo\Api\Router\CanonicalPathRedirectInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Doubles Magento's generated RawFactory, so it runs in the unit job inside an
 * installation, not under Infection.
 */
#[Group('magento-generated')]
class IndexTest extends TestCase
{
    private Raw&Stub $result;

    /**
     * @var array<string, string>
     */
    private array $headers = [];

    private ?int $code = null;

    private ?string $body = null;

    private bool $enabled = true;

    private ?string $built = '{"linkset":[]}';

    private (CanonicalPathRedirectInterface&MockObject)|null $redirect = null;

    protected function setUp(): void
    {
        $this->result = $this->createStub(Raw::class);
        $this->result->method('setHttpResponseCode')->willReturnCallback(function (int $code) {
            $this->code = $code;
            return $this->result;
        });
        $this->result->method('setHeader')->willReturnCallback(function (string $name, string $value) {
            $this->headers[$name] = $value;
            return $this->result;
        });
        $this->result->method('setContents')->willReturnCallback(function (string $contents) {
            $this->body = $contents;
            return $this->result;
        });
    }

    private function controller(): Index
    {
        $rawFactory = $this->createStub(RawFactory::class);
        $rawFactory->method('create')->willReturn($this->result);

        $config = $this->createStub(Config::class);
        $config->method('isApiCatalogEnabled')->willReturnCallback(fn (): bool => $this->enabled);

        if ($this->redirect === null) {
            $redirect = $this->createStub(CanonicalPathRedirectInterface::class);
            $redirect->method('check')->willReturn(null);
        } else {
            $redirect = $this->redirect;
        }

        $store = $this->createStub(StoreInterface::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $catalog = $this->createStub(ApiCatalog::class);
        $catalog->method('build')->willReturnCallback(fn (): ?string => $this->built);
        $catalog->method('linkHeader')->willReturn('<https://example.test/.well-known/api-catalog>; rel="api-catalog"');

        return new Index($rawFactory, $config, $redirect, $storeManager, $catalog);
    }

    public function testOffAnswers404AndDoesNotRedirect(): void
    {
        $this->enabled = false;
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $this->redirect->expects($this->never())->method('check');

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testRedirectIsReturnedAsIs(): void
    {
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $redirect = $this->createStub(Redirect::class);
        $this->redirect->expects($this->once())->method('check')->with(ApiCatalog::PATH)->willReturn($redirect);

        $this->assertSame($redirect, $this->controller()->execute());
    }

    public function testNoApisAnswers404(): void
    {
        $this->built = null;

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testOnSendsTheLinksetAndTheFourHeaders(): void
    {
        $this->built = '{"linkset":[]}';

        $this->assertSame($this->result, $this->controller()->execute());
        $this->assertSame(200, $this->code);
        $this->assertSame(ApiCatalog::CONTENT_TYPE, $this->headers['Content-Type']);
        $this->assertSame(FeedCache::CACHE_CONTROL, $this->headers['Cache-Control']);
        $this->assertSame(FeedCache::TAG_API_CATALOG . ',' . Store::CACHE_TAG, $this->headers['X-Magento-Tags']);
        $this->assertSame(
            '<https://example.test/.well-known/api-catalog>; rel="api-catalog"',
            $this->headers['Link']
        );
        $this->assertSame('{"linkset":[]}', $this->body);
    }
}
