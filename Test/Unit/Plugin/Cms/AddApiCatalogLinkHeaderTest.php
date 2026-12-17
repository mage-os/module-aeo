<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Plugin\Cms;

use Magento\Cms\Controller\Index\Index;
use Magento\Framework\Controller\Result\Raw;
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

    private function plugin(bool $enabled): AddApiCatalogLinkHeader
    {
        $config = $this->createStub(Config::class);
        $config->method('isApiCatalogEnabled')->willReturn($enabled);

        $store = $this->createStub(StoreInterface::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $catalog = $this->createStub(ApiCatalog::class);
        $catalog->method('linkHeader')->willReturn(self::HEADER);

        return new AddApiCatalogLinkHeader($config, $storeManager, $catalog);
    }

    public function testOnSetsTheLinkHeaderWithoutReplacingOthers(): void
    {
        $page = $this->createMock(Page::class);
        $page->expects($this->once())->method('setHeader')->with('Link', self::HEADER, false)->willReturnSelf();

        $this->assertSame($page, $this->plugin(true)->afterExecute($this->createStub(Index::class), $page));
    }

    public function testOffNeverSetsAHeader(): void
    {
        $page = $this->createMock(Page::class);
        $page->expects($this->never())->method('setHeader');

        $this->assertSame($page, $this->plugin(false)->afterExecute($this->createStub(Index::class), $page));
    }

    public function testANonPageResultIsReturnedAsIs(): void
    {
        $raw = $this->createStub(Raw::class);

        $this->assertSame($raw, $this->plugin(true)->afterExecute($this->createStub(Index::class), $raw));
    }
}
