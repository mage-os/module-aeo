<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Integration\Controller;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Aeo\Model\Config as AeoConfig;

/**
 * The API catalog and the home page Link header while the catalog is switched on.
 *
 * @magentoAppArea frontend
 */
class ApiCatalogTest extends AbstractController
{
    /**
     * @return void
     */
    #[Config(AeoConfig::XML_API_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheCatalogIsServedWithItsTypeAndCacheTags(): void
    {
        $this->dispatch('/.well-known/api-catalog');

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $contentType = $response->getHeader('Content-Type');
        $this->assertNotFalse($contentType);
        $this->assertStringStartsWith('application/linkset+json', $contentType->getFieldValue());

        $tags = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($tags);
        $this->assertStringContainsString('MAGEOS_AEO_API_CATALOG', $tags->getFieldValue());
        $this->assertStringContainsString('store', $tags->getFieldValue());

        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertArrayHasKey('linkset', $body);
        $this->assertIsArray($body['linkset']);

        $restAnchor = null;
        foreach ($body['linkset'] as $entry) {
            if (isset($entry['anchor']) && str_ends_with((string) $entry['anchor'], '/rest/default')) {
                $restAnchor = (string) $entry['anchor'];
                break;
            }
        }
        $this->assertNotNull($restAnchor, 'The linkset has no REST anchor ending in /rest/default.');
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_API_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheHomePageKeepsAnotherLinkHeader(): void
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $response->setHeader('Link', '</static/font.woff2>; rel=preload; as=font', false);

        $this->dispatch('/');

        $links = [];
        foreach ($response->getHeaders() as $header) {
            if ($header instanceof HeaderInterface
                && strcasecmp($header->getFieldName(), 'Link') === 0
            ) {
                $links[] = $header->getFieldValue();
            }
        }

        $this->assertCount(1, $links);
        $this->assertStringContainsString('</static/font.woff2>; rel=preload; as=font', $links[0]);
        $this->assertStringContainsString('rel="api-catalog"', $links[0]);
    }
}
