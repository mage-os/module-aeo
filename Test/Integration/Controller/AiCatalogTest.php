<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Integration\Controller;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Aeo\Model\AiCatalog\AiCatalog;
use MageOS\Aeo\Model\Config as AeoConfig;

/**
 * The AI catalog while it is switched on.
 *
 * @magentoAppArea frontend
 */
class AiCatalogTest extends AbstractController
{
    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AI_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(AeoConfig::XML_API_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheCatalogIsServedWithItsTypeAndCacheTags(): void
    {
        $this->dispatch('/.well-known/ai-catalog.json');

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $contentType = $response->getHeader('Content-Type');
        $this->assertNotFalse($contentType);
        $this->assertSame('application/json', $contentType->getFieldValue());

        $tagsHeader = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($tagsHeader);
        $tags = explode(',', $tagsHeader->getFieldValue());
        $this->assertContains('MAGEOS_AEO_AI_CATALOG', $tags);
        $this->assertContains('store', $tags);
        $this->assertContains('store_group', $tags);

        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertSame(AiCatalog::SPEC_VERSION, $body['specVersion']);
        $this->assertIsArray($body['entries']);
        $this->assertCount(5, $body['entries']);
        $this->assertSame('application/linkset+json', $body['entries'][0]['type']);
        foreach (\array_slice($body['entries'], 1) as $entry) {
            $this->assertSame(AiCatalog::SKILL_TYPE, $entry['type']);
        }
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AI_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('checkout/options/guest_checkout', 0, ScopeInterface::SCOPE_STORE, 'default')]
    public function testGuestCheckoutIsLeftOutWhenTheStoreDoesNotAllowIt(): void
    {
        $this->dispatch('/.well-known/ai-catalog.json');

        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertIsArray($body['entries']);
        $this->assertCount(3, $body['entries']);
        foreach ($body['entries'] as $entry) {
            $this->assertFalse(str_ends_with((string) $entry['identifier'], ':guest-checkout:skill'));
        }
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AI_CATALOG_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testNothingPublishedIsNotFound(): void
    {
        $this->dispatch('/.well-known/ai-catalog.json');

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }
}
