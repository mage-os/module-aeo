<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Integration\Controller;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\Config as AeoConfig;

/**
 * The agent skills while they are switched on.
 *
 * @magentoAppArea frontend
 */
class AgentSkillsTest extends AbstractController
{
    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheIndexIsServedWithItsTypeAndCacheTags(): void
    {
        $this->dispatch('/.well-known/agent-skills/index.json');

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $contentType = $response->getHeader('Content-Type');
        $this->assertNotFalse($contentType);
        $this->assertSame('application/json', $contentType->getFieldValue());

        $tagsHeader = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($tagsHeader);
        $tags = explode(',', $tagsHeader->getFieldValue());
        $this->assertContains('MAGEOS_AEO_AGENT_SKILLS', $tags);
        $this->assertContains('store', $tags);
        $this->assertContains('store_group', $tags);

        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertIsArray($body['skills']);
        $this->assertSame(AgentSkills::NAMES, array_column($body['skills'], 'name'));

        $objectManager = Bootstrap::getObjectManager();
        $agentSkills = $objectManager->get(AgentSkills::class);
        $store = $objectManager->get(StoreManagerInterface::class)->getStore('default');
        $this->assertInstanceOf(Store::class, $store);
        foreach ($body['skills'] as $skill) {
            $name = $skill['name'];
            $this->assertSame(
                'sha256:' . hash('sha256', (string) $agentSkills->skill($store, $name)),
                $skill['digest']
            );
        }
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testASkillIsServedAsMarkdownWithItsCacheTags(): void
    {
        $this->dispatch('/.well-known/agent-skills/store-information/SKILL.md');

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $contentType = $response->getHeader('Content-Type');
        $this->assertNotFalse($contentType);
        $this->assertSame('text/markdown; charset=utf-8', $contentType->getFieldValue());

        $tagsHeader = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($tagsHeader);
        $tags = explode(',', $tagsHeader->getFieldValue());
        $this->assertContains('MAGEOS_AEO_AGENT_SKILLS', $tags);
        $this->assertContains('store', $tags);
        $this->assertContains('store_group', $tags);

        $this->assertStringStartsWith("---\nname: store-information\n", (string) $response->getContent());
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('checkout/options/guest_checkout', 0, ScopeInterface::SCOPE_STORE, 'default')]
    public function testGuestCheckoutIsLeftOutWhenTheStoreDoesNotAllowIt(): void
    {
        $this->dispatch('/.well-known/agent-skills/index.json');

        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertSame(
            ['catalog-search', 'product-details', 'store-information'],
            array_column($body['skills'], 'name')
        );
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('checkout/options/guest_checkout', 0, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheGuestCheckoutSkillIsNotFoundWhenTheStoreDoesNotAllowIt(): void
    {
        $this->dispatch('/.well-known/agent-skills/guest-checkout/SKILL.md');

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_AGENT_SKILLS_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    public function testANameWithALineBreakIsNotFoundWithoutARedirect(): void
    {
        $this->getRequest()->setParam('name', "store-information\r\nX: y");
        $this->dispatch('/mageos-aeo/agentskills/skill');

        $response = $this->getResponse();
        $this->assertSame(404, $response->getHttpResponseCode());
        $this->assertFalse($response->getHeader('Location'));
    }
}
