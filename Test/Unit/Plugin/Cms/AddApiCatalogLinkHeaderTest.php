<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Plugin\Cms;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\HTTP\PhpEnvironment\Response as HttpResponse;
use Magento\Framework\View\Result\Page;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Plugin\Cms\AddApiCatalogLinkHeader;
use PHPUnit\Framework\TestCase;

class AddApiCatalogLinkHeaderTest extends TestCase
{
    private const HEADER = '<https://example.test/.well-known/api-catalog>; rel="api-catalog"';

    private const PRELOAD = '</static/font.woff2>; rel=preload; as=font';

    private function plugin(bool $enabled, string $action = 'cms_index_index'): AddApiCatalogLinkHeader
    {
        $config = $this->createStub(Config::class);
        $config->method('isApiCatalogEnabled')->willReturn($enabled);

        $store = $this->createStub(StoreInterface::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $catalog = $this->createStub(ApiCatalog::class);
        $catalog->method('linkHeader')->willReturn(self::HEADER);

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);

        return new AddApiCatalogLinkHeader($config, $storeManager, $catalog, $request);
    }

    /**
     * @return list<string>
     */
    private function linkValues(HttpResponse $response): array
    {
        $links = [];
        foreach ($response->getHeaders() as $header) {
            if ($header instanceof HeaderInterface
                && strcasecmp($header->getFieldName(), 'Link') === 0
            ) {
                $links[] = $header->getFieldValue();
            }
        }

        return $links;
    }

    public function testOnSetsExactlyOneLinkHeader(): void
    {
        $page = $this->createStub(Page::class);
        $response = new HttpResponse();
        $response->setHeader('Content-Type', 'text/html', true);

        $result = $this->plugin(true)->afterRenderResult($page, $page, $response);

        $this->assertSame($page, $result);
        $this->assertSame([self::HEADER], $this->linkValues($response));
    }

    public function testOnMergesAnEarlierLinkHeader(): void
    {
        $page = $this->createStub(Page::class);
        $response = new HttpResponse();
        $response->setHeader('Content-Type', 'text/html', true);
        $response->setHeader('Link', self::PRELOAD, false);

        $result = $this->plugin(true)->afterRenderResult($page, $page, $response);

        $this->assertSame($page, $result);
        $this->assertSame([self::PRELOAD . ', ' . self::HEADER], $this->linkValues($response));
    }

    public function testOnMergesTwoEarlierLinkHeadersInOrder(): void
    {
        $page = $this->createStub(Page::class);
        $response = new HttpResponse();
        $response->setHeader('Content-Type', 'text/html', true);
        $response->setHeader('Link', self::PRELOAD, false);
        $response->setHeader('link', '</static/app.css>; rel=preload; as=style', false);

        $result = $this->plugin(true)->afterRenderResult($page, $page, $response);

        $this->assertSame($page, $result);
        $this->assertSame(
            [self::PRELOAD . ', </static/app.css>; rel=preload; as=style, ' . self::HEADER],
            $this->linkValues($response)
        );
    }

    public function testOffLeavesHeadersUnchanged(): void
    {
        $page = $this->createStub(Page::class);
        $response = new HttpResponse();
        $response->setHeader('Link', self::PRELOAD, false);

        $result = $this->plugin(false)->afterRenderResult($page, $page, $response);

        $this->assertSame($page, $result);
        $this->assertSame([self::PRELOAD], $this->linkValues($response));
    }

    public function testAnotherActionLeavesHeadersUnchanged(): void
    {
        $page = $this->createStub(Page::class);
        $response = new HttpResponse();
        $response->setHeader('Link', self::PRELOAD, false);

        $result = $this->plugin(true, 'catalog_product_view')->afterRenderResult($page, $page, $response);

        $this->assertSame($page, $result);
        $this->assertSame([self::PRELOAD], $this->linkValues($response));
    }

    public function testAResponseInterfaceStubIsReturnedAsIs(): void
    {
        $page = $this->createStub(Page::class);
        $response = $this->createMock(ResponseInterface::class);
        $response->expects($this->never())->method('sendResponse');

        $this->assertSame($page, $this->plugin(true)->afterRenderResult($page, $page, $response));
    }
}
