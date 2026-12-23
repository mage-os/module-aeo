<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Model\ApiCatalog;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use PHPUnit\Framework\TestCase;

class ApiCatalogTest extends TestCase
{
    private const BASE = 'https://example.test/';

    /**
     * @param array<string, bool> $enabled
     */
    private function catalog(array $enabled): ApiCatalog
    {
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturnCallback(
            static fn (string $name): bool => $enabled[$name] ?? false
        );

        return new ApiCatalog($modules);
    }

    private function store(): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getCode')->willReturn('default');
        $store->method('getBaseUrl')->willReturnCallback(
            static function (string $type = UrlInterface::URL_TYPE_LINK, ?bool $secure = null): string {
                unset($type);
                return $secure === false ? 'http://insecure.test/' : self::BASE;
            }
        );

        return $store;
    }

    public function testBothModulesProduceTheLinkset(): void
    {
        $json = $this->catalog(['Magento_Webapi' => true, 'Magento_GraphQl' => true])->build($this->store());

        $this->assertIsString($json);
        $this->assertStringNotContainsString('\\/', $json);
        $this->assertSame(
            [
                'linkset' => [
                    [
                        'anchor' => 'https://example.test/rest/default',
                        'service-desc' => [[
                            'href' => 'https://example.test/rest/default/schema?services=all',
                            'type' => 'application/json',
                        ]],
                        'service-doc' => [[
                            'href' => 'https://developer.adobe.com/commerce/webapi/rest/',
                            'type' => 'text/html',
                        ]],
                    ],
                    [
                        'anchor' => 'https://example.test/graphql',
                        'service-doc' => [[
                            'href' => 'https://developer.adobe.com/commerce/webapi/graphql/',
                            'type' => 'text/html',
                        ]],
                    ],
                ],
            ],
            json_decode($json, true)
        );
    }

    public function testOnlyWebapi(): void
    {
        $decoded = json_decode(
            (string) $this->catalog(['Magento_Webapi' => true])->build($this->store()),
            true
        );

        $this->assertCount(1, $decoded['linkset']);
        $this->assertSame('https://example.test/rest/default', $decoded['linkset'][0]['anchor']);
    }

    public function testOnlyGraphQlHasNoServiceDesc(): void
    {
        $decoded = json_decode(
            (string) $this->catalog(['Magento_GraphQl' => true])->build($this->store()),
            true
        );

        $this->assertCount(1, $decoded['linkset']);
        $this->assertSame('https://example.test/graphql', $decoded['linkset'][0]['anchor']);
        $this->assertArrayNotHasKey('service-desc', $decoded['linkset'][0]);
    }

    public function testNoApiModuleReturnsNull(): void
    {
        $this->assertNull($this->catalog([])->build($this->store()));
    }

    public function testUrlAndLinkHeader(): void
    {
        $catalog = $this->catalog([]);
        $store = $this->store();

        $this->assertSame('https://example.test/.well-known/api-catalog', $catalog->url($store));
        $this->assertSame(
            '<https://example.test/.well-known/api-catalog>; rel="api-catalog"',
            $catalog->linkHeader($store)
        );
    }
}
