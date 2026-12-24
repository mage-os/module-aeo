<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Integration\Controller;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Aeo\Model\Config as AeoConfig;
use MageOS\Aeo\ViewModel\WebMcp;

/**
 * The WebMCP script, with its configuration, and the store view's Origin Trial tokens are in the
 * head of every storefront page while the store view has WebMCP switched on, and absent otherwise.
 *
 * @magentoAppArea frontend
 */
class WebMcpScriptTest extends AbstractController
{
    private const TOKEN = 'AqHhLWV0bWNwLXRyaWFsLXRva2Vu';

    /** The token, and a line that is not one, which is left out. */
    private const TOKENS = self::TOKEN . "\r\nnot a token";

    private const SCRIPT = '#<script src="[^"]+/MageOS_Aeo/js/webmcp\.js"\s+data-config="[^"]+"\s+defer>#';

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_WEBMCP_ENABLED, 1, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(AeoConfig::XML_WEBMCP_TRIAL_TOKENS, self::TOKENS, ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheScriptAndTokensAreInTheHeadWhileSwitchedOn(): void
    {
        $this->dispatch('/');
        $head = $this->head();

        $this->assertMatchesRegularExpression(self::SCRIPT, $head);
        $this->assertStringContainsString('<meta http-equiv="origin-trial" content="' . self::TOKEN . '">', $head);
        $this->assertSame(1, substr_count($head, 'http-equiv="origin-trial"'));

        preg_match('#data-config="([^"]+)"#', $head, $match);
        $config = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), true);
        $this->assertSame('default', $config['storeCode'] ?? null);
        $this->assertArrayHasKey('graphqlUrl', $config);
        if ($this->hasCatalogGraphql()) {
            $this->assertStringEndsWith('/graphql', (string) $config['graphqlUrl']);
        } else {
            $this->assertNull($config['graphqlUrl']);
        }
        $this->assertNotSame('', $config['store']['name'] ?? '');
    }

    /**
     * @return void
     */
    #[Config(AeoConfig::XML_WEBMCP_ENABLED, 0, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(AeoConfig::XML_WEBMCP_TRIAL_TOKENS, self::TOKEN, ScopeInterface::SCOPE_STORE, 'default')]
    public function testNothingIsAddedWhileSwitchedOff(): void
    {
        $this->dispatch('/');
        $head = $this->head();

        $this->assertStringNotContainsString('webmcp.js', $head);
        $this->assertStringNotContainsString('origin-trial', $head);
    }

    /**
     * Whether this installation has the catalog's GraphQL modules. Mage-OS's minimal edition doesn't.
     *
     * @return bool
     */
    private function hasCatalogGraphql(): bool
    {
        $moduleManager = $this->_objectManager->get(ModuleManager::class);
        foreach (WebMcp::CATALOG_GRAPHQL_MODULES as $module) {
            if (!$moduleManager->isEnabled($module)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return string
     */
    private function head(): string
    {
        $body = (string) $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertMatchesRegularExpression('#<head[ >].*</head>#s', $body);

        return (string) preg_replace('#^.*?<head[ >](.*?)</head>.*$#s', '$1', $body);
    }
}
