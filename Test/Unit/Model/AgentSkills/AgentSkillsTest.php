<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Model\AgentSkills;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\Config;
use MageOS\Seo\Api\StorefrontSettingsInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The agent skills rendered from the real templates, and the discovery index of those bytes.
 */
class AgentSkillsTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../../../';

    private const BASE_URL = 'https://shop.example.test/';

    private const GRAPHQL_BASE = 'https://example.test/';

    /**
     * @var Reader&MockObject
     */
    private Reader $reader;

    /**
     * @var ModuleManager&MockObject
     */
    private ModuleManager $moduleManager;

    /**
     * @var Config&MockObject
     */
    private Config $aeoConfig;

    /**
     * @var ScopeConfigInterface&MockObject
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var StorefrontSettingsInterface&Stub
     */
    private StorefrontSettingsInterface $storefrontSettings;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(Reader::class);
        $this->reader->method('getModuleDir')
            ->with('', 'MageOS_Aeo')
            ->willReturn(self::MODULE_DIR);
        $this->storefrontSettings = $this->createStub(StorefrontSettingsInterface::class);
        $this->storefrontSettings->method('getReturnPolicyUrl')->willReturn(null);
    }

    /**
     * GraphQL on, and the contact module on when a test reads the contact page.
     *
     * @param bool $contact
     * @return void
     */
    private function graphQlOn(bool $contact = true): void
    {
        $this->moduleManager = $this->createMock(ModuleManager::class);
        $this->moduleManager->expects($this->atLeastOnce())->method('isEnabled')->willReturnCallback(
            static fn (string $module): bool => $module === 'Magento_GraphQl'
                || ($contact && $module === 'Magento_Contact')
        );
    }

    /**
     * No llms.txt line and no contact line.
     *
     * @param bool $contactModule
     * @return void
     */
    private function pagesOff(bool $contactModule = true): void
    {
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($contactModule ? $this->atLeastOnce() : $this->once())
            ->method('isLlmsTxtEnabled')
            ->willReturn(false);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        if ($contactModule) {
            $this->scopeConfig->expects($this->atLeastOnce())->method('getValue')->willReturn(false);
        } else {
            $this->scopeConfig->expects($this->never())->method('getValue');
        }
        $this->scopeConfig->method('isSetFlag')->with(
            'checkout/options/guest_checkout',
            ScopeInterface::SCOPE_STORE,
            7
        )->willReturn(true);
    }

    public function testEverySkillRendersTheStoreAndMatchesTheIndex(): void
    {
        $this->graphQlOn();
        $this->pagesOff();
        $skills = $this->skills();
        $store = $this->store('Example Shop');
        $rawIndex = (string) $skills->index($store);
        $index = json_decode($rawIndex, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString("\n", $rawIndex);
        $this->assertStringContainsString('https://schemas.agentskills.io/', $rawIndex);
        $this->assertStringNotContainsString('\\/', $rawIndex);
        $this->assertSame(AgentSkills::SCHEMA, $index['$schema']);
        $this->assertSame(AgentSkills::NAMES, array_column($index['skills'], 'name'));

        foreach (AgentSkills::NAMES as $position => $name) {
            $body = $skills->skill($store, $name);
            $this->assertIsString($body);
            $this->assertStringNotContainsString('{{', $body);
            $this->assertStringNotContainsString('<!--', $body);
            $this->assertMatchesRegularExpression('/^name: ' . preg_quote($name, '/') . '$/m', $body);
            $this->assertStringContainsString(self::BASE_URL, $body);
            $this->assertStringContainsString(self::GRAPHQL_BASE . 'graphql', $body);
            $this->assertStringContainsString('default', $body);

            $description = $this->frontmatterDescription($body);
            $this->assertSame($description, $skills->description($store, $name));
            $this->assertSame($description, $index['skills'][$position]['description']);
            $this->assertSame('skill-md', $index['skills'][$position]['type']);
            $this->assertSame(
                self::BASE_URL . '.well-known/agent-skills/' . $name . '/SKILL.md',
                $index['skills'][$position]['url']
            );
            $this->assertSame(
                '.well-known/agent-skills/' . $name . '/SKILL.md',
                $skills->skillPath($name)
            );
            $this->assertSame('sha256:' . hash('sha256', $body), $index['skills'][$position]['digest']);
            $this->assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/', $index['skills'][$position]['digest']);
        }
    }

    public function testAStoreNameWithQuotesStaysPlainInTheBodyAndValidInTheFrontmatter(): void
    {
        $this->graphQlOn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->never())->method('isLlmsTxtEnabled');
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->scopeConfig->method('isSetFlag')->willReturn(false);
        $this->storefrontSettings = $this->createMock(StorefrontSettingsInterface::class);
        $this->storefrontSettings->expects($this->never())->method('getReturnPolicyUrl');
        $skills = $this->skills();
        $store = $this->store('Shop: "Best"');
        $body = (string) $skills->skill($store, 'catalog-search');

        $this->assertSame(
            'Search the Shop: "Best" catalog by keyword, category or price, and get names, SKUs, prices, '
            . 'stock and product page URLs. Use when a shopper asks what this store sells or looks for a product here.',
            $this->frontmatterDescription($body)
        );
        $bodyText = (string) preg_replace('/^---\n.*?\n---\n/s', '', $body, 1);
        $this->assertStringContainsString('# Search the Shop: "Best" catalog', $bodyText);
        $this->assertStringContainsString('Shop: "Best"', $bodyText);
        $this->assertStringNotContainsString('\\"', $bodyText);
    }

    public function testTheIndexKeepsUnicodeAndSlashes(): void
    {
        $this->graphQlOn();
        $this->pagesOff();
        $raw = (string) $this->skills()->index($this->store('Café/Shop'));

        $this->assertStringContainsString('Café/Shop', $raw);
        $this->assertStringNotContainsString('\\u00e9', $raw);
        $this->assertStringNotContainsString('\\/', $raw);
        $this->assertStringContainsString("\n", $raw);
    }

    public function testStoreInformationListsLlmsAndContactWhenBothAreOn(): void
    {
        $this->graphQlOn();
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->once())->method('isLlmsTxtEnabled')->with(7)->willReturn(true);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            'contact/contact/enabled',
            ScopeInterface::SCOPE_STORE,
            7
        )->willReturn('1');
        $this->scopeConfig->method('isSetFlag')->willReturn(false);

        $body = (string) $this->skills()->skill($this->store('Example Shop'), 'store-information');

        $this->assertStringContainsString(
            "## Pages\n\n- Store overview, categories and policies: " . self::BASE_URL . "llms.txt\n"
            . '- Contact form: ' . self::BASE_URL . "contact\n- A content page",
            $body
        );
        $this->assertStringNotContainsString('Returns policy', $body);
        $this->assertStringNotContainsString("\n\n\n", $body);
        $this->assertStringNotContainsString("contact\n\n- A content page", $body);
    }

    public function testStoreInformationOmitsBothPagesWithoutAnExtraBlankLine(): void
    {
        $this->graphQlOn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->once())->method('isLlmsTxtEnabled')->with(7)->willReturn(false);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->scopeConfig->method('isSetFlag')->willReturn(false);

        $body = (string) $this->skills()->skill($this->store('Example Shop'), 'store-information');

        $this->assertStringNotContainsString('llms.txt', $body);
        $this->assertStringNotContainsString('Contact form', $body);
        $this->assertStringNotContainsString('Returns policy', $body);
        $this->assertStringContainsString("## Pages\n\n- A content page", $body);
        $this->assertStringNotContainsString("\n\n\n", $body);
    }

    public function testNothingIsServedWhenGraphQlIsOffOrTheNameIsUnknown(): void
    {
        $this->moduleManager = $this->createMock(ModuleManager::class);
        $this->moduleManager->expects($this->atLeastOnce())->method('isEnabled')->willReturn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->atLeastOnce())->method('isLlmsTxtEnabled')->willReturn(false);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $store = $this->createMock(Store::class);
        $store->expects($this->never())->method('getFrontendName');
        $store->expects($this->never())->method('getCode');
        $store->expects($this->atLeastOnce())->method('getId')->willReturn(7);
        $store->method('getBaseUrl')->willReturn(self::BASE_URL);
        $skills = $this->skills();

        $this->assertNull($skills->index($store));
        foreach (AgentSkills::NAMES as $name) {
            $this->assertNull($skills->skill($store, $name));
            $this->assertNull($skills->description($store, $name));
        }

        $this->moduleManager = $this->createMock(ModuleManager::class);
        $this->moduleManager->expects($this->never())->method('isEnabled');
        $skills = $this->skills();

        $this->assertNull($skills->skill($store, 'unknown'));
        $this->assertNull($skills->description($store, 'unknown'));
    }

    public function testGraphQlOffListsOnlyStoreInformationAndDropsTheGraphqlBlocks(): void
    {
        $this->moduleManager = $this->createMock(ModuleManager::class);
        $this->moduleManager->expects($this->atLeastOnce())->method('isEnabled')->willReturn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->atLeastOnce())->method('isLlmsTxtEnabled')->willReturn(true);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $skills = $this->skills();
        $store = $this->store('Example Shop');
        $index = json_decode((string) $skills->index($store), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(['store-information'], array_column($index['skills'], 'name'));
        $body = (string) $skills->skill($store, 'store-information');
        $this->assertStringNotContainsString('graphql', $body);
        $this->assertStringNotContainsString('<!--', $body);
        $this->assertStringNotContainsString('{{', $body);
        $this->assertNull($skills->skill($store, 'catalog-search'));
        $this->assertNull($skills->description($store, 'product-details'));
    }

    public function testServedNamesUseAnIntegerStoreId(): void
    {
        $this->graphQlOn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->once())->method('isLlmsTxtEnabled')->with(7)->willReturn(true);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->scopeConfig->method('isSetFlag')->with(
            'checkout/options/guest_checkout',
            ScopeInterface::SCOPE_STORE,
            '7'
        )->willReturn(true);
        $this->storefrontSettings = $this->createMock(StorefrontSettingsInterface::class);
        $this->storefrontSettings->expects($this->once())->method('getReturnPolicyUrl')->with(7)->willReturn(null);
        $store = $this->createStub(Store::class);
        $store->method('getFrontendName')->willReturn('Example Shop');
        $store->method('getCode')->willReturn('default');
        $store->method('getId')->willReturn('7');
        $store->method('getBaseUrl')->willReturn(self::BASE_URL);
        $skills = $this->skills();

        $this->assertSame(AgentSkills::NAMES, $skills->served($store));
        $this->assertStringContainsString(
            self::BASE_URL . 'llms.txt',
            (string) $skills->skill($store, 'store-information')
        );
    }

    public function testGuestCheckoutIsLeftOutWhenTheStoreDoesNotAllowIt(): void
    {
        $this->graphQlOn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->atLeastOnce())->method('isLlmsTxtEnabled')->willReturn(false);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->scopeConfig->expects($this->atLeastOnce())->method('isSetFlag')->with(
            'checkout/options/guest_checkout',
            ScopeInterface::SCOPE_STORE,
            7
        )->willReturn(false);
        $skills = $this->skills();
        $store = $this->store('Example Shop');
        $served = $skills->served($store);

        $this->assertSame(['catalog-search', 'product-details', 'store-information'], $served);
        $this->assertSame([0, 1, 2], array_keys($served));
        $index = json_decode((string) $skills->index($store), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            ['catalog-search', 'product-details', 'store-information'],
            array_column($index['skills'], 'name')
        );
        $this->assertNull($skills->skill($store, 'guest-checkout'));
        $this->assertNull($skills->description($store, 'guest-checkout'));
    }

    public function testAReturnsPolicyLineIsPresentOnlyWhenTheUrlIsSet(): void
    {
        $this->graphQlOn(false);
        $this->aeoConfig = $this->createMock(Config::class);
        $this->aeoConfig->expects($this->atLeastOnce())->method('isLlmsTxtEnabled')->willReturn(false);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->scopeConfig->method('isSetFlag')->willReturn(false);
        $this->storefrontSettings = $this->createMock(StorefrontSettingsInterface::class);
        $this->storefrontSettings->expects($this->once())->method('getReturnPolicyUrl')->with(7)->willReturn(
            'https://shop.example.test/returns'
        );
        $withUrl = (string) $this->skills()->skill($this->store('Example Shop'), 'store-information');

        $this->assertStringContainsString(
            "- Returns policy: https://shop.example.test/returns\n- A content page",
            $withUrl
        );
        $this->assertStringNotContainsString("\n\n\n", $withUrl);

        $this->storefrontSettings = $this->createStub(StorefrontSettingsInterface::class);
        $this->storefrontSettings->method('getReturnPolicyUrl')->willReturn(null);
        $withoutUrl = (string) $this->skills()->skill($this->store('Example Shop'), 'store-information');
        $this->assertStringNotContainsString('Returns policy', $withoutUrl);
    }

    /**
     * The description scalar after `description: `.
     *
     * @param string $body
     * @return string
     */
    private function frontmatterDescription(string $body): string
    {
        $this->assertSame(1, preg_match('/^description: (".*")$/m', $body, $matches));

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function skills(): AgentSkills
    {
        return new AgentSkills(
            $this->reader,
            new File(),
            $this->moduleManager,
            $this->aeoConfig,
            $this->scopeConfig,
            $this->storefrontSettings
        );
    }

    private function store(string $name, bool $used = true, bool $withId = true): Store
    {
        $store = $this->createMock(Store::class);
        $times = $used ? $this->atLeastOnce() : $this->never();
        $store->expects($times)->method('getFrontendName')->willReturn($name);
        $store->expects($times)->method('getCode')->willReturn('default');
        $store->expects($withId ? $times : $this->never())->method('getId')->willReturn(7);
        $store->expects($times)->method('getBaseUrl')->willReturnCallback(
            static function (string $type = UrlInterface::URL_TYPE_LINK, ?bool $secure = null): string {
                if ($type === UrlInterface::URL_TYPE_WEB && $secure === true) {
                    return self::GRAPHQL_BASE;
                }

                return self::BASE_URL;
            }
        );

        return $store;
    }
}
