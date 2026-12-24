<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\ViewModel\WebMcp;
use MageOS\Seo\Api\Data\OrganizationInterface;
use MageOS\Seo\Api\OrganizationRepositoryInterface;
use MageOS\Seo\Api\StorefrontSettingsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The settings the storefront's WebMCP script gets: the store view's URLs and details, and which
 * tools and links it may offer.
 */
class WebMcpTest extends TestCase
{
    private const STORE_ID   = 3;
    private const WEBSITE_ID = 2;

    public function testTheScriptGetsTheStoreViewsUrlsAndDetails(): void
    {
        $config = $this->viewModel()->getScriptConfig();

        $this->assertSame([
            'storeCode'            => 'nl',
            'baseUrl'              => 'https://shop.example/nl/',
            'graphqlUrl'           => 'https://shop.example/graphql',
            'configurableProducts' => true,
            'groupedProducts'      => true,
            'store'                => [
                'name'        => 'Example Shop',
                'url'         => 'https://shop.example/nl/',
                'locale'      => 'nl-NL',
                'currency'    => 'EUR',
                'description' => 'Bikes and parts.',
                'links'       => [
                    'search_url_template' => 'https://shop.example/nl/catalogsearch/result?q={query}',
                    'llms_txt'            => 'https://shop.example/nl/llms.txt',
                    'contact'             => 'https://shop.example/nl/contact/',
                ],
            ],
        ], $config);
    }

    /**
     * Without one of the modules its queries use, the script can't search or read products, so it
     * gets no endpoint.
     *
     * @param string $module
     * @return void
     */
    #[DataProvider('catalogGraphqlModules')]
    public function testThereIsNoGraphqlEndpointWhileACatalogGraphqlModuleIsDisabled(string $module): void
    {
        $enabled = array_diff(self::allModules(), [$module]);

        $this->assertNull($this->viewModel(modules: $enabled)->getScriptConfig()['graphqlUrl']);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function catalogGraphqlModules(): array
    {
        return array_combine(WebMcp::CATALOG_GRAPHQL_MODULES, array_map(
            static fn (string $module): array => [$module],
            WebMcp::CATALOG_GRAPHQL_MODULES
        ));
    }

    /**
     * Without the GraphQL module of a product type the queries can't ask for that type's fields, but
     * the tools are still offered, and the other type keeps its own.
     *
     * @param string $module
     * @param bool $configurable
     * @param bool $grouped
     * @return void
     */
    #[DataProvider('productTypeGraphqlModules')]
    public function testAProductTypeIsLeftOutOfTheQueriesWithoutItsGraphqlModule(
        string $module,
        bool $configurable,
        bool $grouped
    ): void {
        $config = $this->viewModel(modules: array_diff(self::allModules(), [$module]))->getScriptConfig();

        $this->assertSame('https://shop.example/graphql', $config['graphqlUrl']);
        $this->assertSame($configurable, $config['configurableProducts']);
        $this->assertSame($grouped, $config['groupedProducts']);
    }

    /**
     * @return array<string,array{string,bool,bool}>
     */
    public static function productTypeGraphqlModules(): array
    {
        return [
            'configurable' => [WebMcp::CONFIGURABLE_GRAPHQL_MODULE, false, true],
            'grouped'      => [WebMcp::GROUPED_GRAPHQL_MODULE, true, false],
        ];
    }

    /**
     * Every module the script's queries can use.
     *
     * @return string[]
     */
    private static function allModules(): array
    {
        return [
            ...WebMcp::CATALOG_GRAPHQL_MODULES,
            WebMcp::CONFIGURABLE_GRAPHQL_MODULE,
            WebMcp::GROUPED_GRAPHQL_MODULE,
        ];
    }

    /**
     * A link is only offered while what it points to is there.
     *
     * @return void
     */
    public function testTheLlmsTxtAndContactLinksFollowTheirSwitches(): void
    {
        $links = $this->viewModel(llmsTxt: false, contact: false)->getScriptConfig()['store']['links'];

        $this->assertSame(
            ['search_url_template' => 'https://shop.example/nl/catalogsearch/result?q={query}'],
            $links
        );
    }

    /**
     * Without an Organization name the store view's name stands in; an empty description is left out.
     *
     * @return void
     */
    public function testTheStoreNameStandsInForAMissingOrganization(): void
    {
        $store = $this->viewModel(orgName: '  ', orgDescription: '')->getScriptConfig()['store'];

        $this->assertSame('Dutch store view', $store['name']);
        $this->assertArrayNotHasKey('description', $store);
    }

    public function testTheConfigIsHandedOverAsJson(): void
    {
        $viewModel = $this->viewModel();

        $this->assertSame($viewModel->getScriptConfig(), json_decode($viewModel->getScriptConfigJson(), true));
    }

    public function testTheOriginTrialTokensAreTheStoreViews(): void
    {
        $config = $this->createMock(Config::class);
        $config->expects($this->once())
            ->method('getWebMcpOriginTrialTokens')
            ->with(self::STORE_ID)
            ->willReturn(['TOKEN1', 'TOKEN2']);

        $this->assertSame(['TOKEN1', 'TOKEN2'], $this->viewModel(config: $config)->getOriginTrialTokens());
    }

    /**
     * The view model over a store view `nl` (ID 3) at https://shop.example/nl/.
     *
     * @param string[]|null $modules The enabled modules; null is all the ones the script uses.
     * @param bool $llmsTxt
     * @param bool $contact
     * @param string $orgName
     * @param string $orgDescription
     * @param Config|null $config
     * @return WebMcp
     */
    private function viewModel(
        ?array $modules = null,
        bool $llmsTxt = true,
        bool $contact = true,
        string $orgName = 'Example Shop',
        string $orgDescription = ' Bikes and parts. ',
        ?Config $config = null
    ): WebMcp {
        // Every collaborator answers only for this store view (or this module), so a read for the wrong
        // one shows up as a missing value in the result.
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(self::STORE_ID);
        $store->method('getWebsiteId')->willReturn(self::WEBSITE_ID);
        $store->method('getCode')->willReturn('nl');
        $store->method('getName')->willReturn('Dutch store view');
        $store->method('getDefaultCurrencyCode')->willReturn('EUR');
        $store->method('getBaseUrl')->willReturnCallback(
            static fn (string $type = UrlInterface::URL_TYPE_LINK): string => $type === UrlInterface::URL_TYPE_WEB
                ? 'https://shop.example/'
                : 'https://shop.example/nl/'
        );
        $store->method('getUrl')->willReturnCallback(
            static fn (string $route): string => 'https://shop.example/nl/' . $route . '/'
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        if ($config === null) {
            $config = $this->createStub(Config::class);
            $config->method('isLlmsTxtEnabled')->willReturnCallback(
                static fn ($storeId): bool => $storeId === self::STORE_ID && $llmsTxt
            );
        }

        $seoSettings = $this->createStub(StorefrontSettingsInterface::class);
        $seoSettings->method('getLocaleCode')->willReturnCallback(
            static fn (int $storeId): string => $storeId === self::STORE_ID ? 'nl_NL' : ''
        );

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, $storeId): bool => $contact
                && [$path, $scope, $storeId]
                    === ['contact/contact/enabled', ScopeInterface::SCOPE_STORE, self::STORE_ID]
        );

        $moduleManager = $this->createStub(ModuleManager::class);
        $modules ??= self::allModules();
        $moduleManager->method('isEnabled')->willReturnCallback(
            static fn (string $module): bool => \in_array($module, $modules, true)
        );

        $organization = $this->createStub(OrganizationInterface::class);
        $organization->method('getName')->willReturn($orgName);
        $organization->method('getDescription')->willReturn($orgDescription);

        $organizations = $this->createStub(OrganizationRepositoryInterface::class);
        $organizations->method('getForScope')->willReturnCallback(
            function (int $storeId, int $websiteId) use ($organization): OrganizationInterface {
                $this->assertSame([self::STORE_ID, self::WEBSITE_ID], [$storeId, $websiteId]);

                return $organization;
            }
        );

        return new WebMcp(
            $config,
            $seoSettings,
            $storeManager,
            $scopeConfig,
            $moduleManager,
            $organizations,
            new Json()
        );
    }
}
