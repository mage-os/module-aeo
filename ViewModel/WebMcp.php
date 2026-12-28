<?php

declare(strict_types=1);

namespace MageOS\Aeo\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\Config;
use MageOS\Seo\Api\OrganizationRepositoryInterface;
use MageOS\Seo\Api\StorefrontSettingsInterface;

/**
 * What the storefront's WebMCP script (view/frontend/web/js/webmcp.js) needs to register its tools,
 * and the Origin Trial tokens sent alongside it.
 *
 * Everything here is the store view's: its URLs, name and settings. Nothing depends on the shopper or
 * the page, so the block stays in the full page cache like the rest of the head.
 */
class WebMcp implements ArgumentInterface
{
    private const XML_CONTACT_ENABLED = 'contact/contact/enabled';

    /**
     * The modules whose GraphQL schema the product tools' queries use: `products`, `stock_status` and
     * `url_suffix`.
     */
    public const CATALOG_GRAPHQL_MODULES = [
        'Magento_CatalogGraphQl',
        'Magento_CatalogInventoryGraphQl',
        'Magento_CatalogUrlRewriteGraphQl',
    ];

    /** The module that adds a configurable product's options and variants to the schema. */
    public const CONFIGURABLE_GRAPHQL_MODULE = 'Magento_ConfigurableProductGraphQl';

    /** The module that adds a grouped product's items to the schema. */
    public const GROUPED_GRAPHQL_MODULE = 'Magento_GroupedProductGraphQl';

    /**
     * @param Config $config
     * @param StorefrontSettingsInterface $seoSettings
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param ModuleManager $moduleManager
     * @param OrganizationRepositoryInterface $organizationRepository
     * @param Json $json
     */
    public function __construct(
        private readonly Config $config,
        private readonly StorefrontSettingsInterface $seoSettings,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ModuleManager $moduleManager,
        private readonly OrganizationRepositoryInterface $organizationRepository,
        private readonly Json $json
    ) {
    }

    /**
     * The Origin Trial tokens to send as `<meta http-equiv="origin-trial">`.
     *
     * @return string[]
     */
    public function getOriginTrialTokens(): array
    {
        return $this->config->getWebMcpOriginTrialTokens((int) $this->storeManager->getStore()->getId());
    }

    /**
     * The script's settings, as JSON for its `data-config` attribute.
     *
     * @return string
     */
    public function getScriptConfigJson(): string
    {
        return (string) $this->json->serialize($this->getScriptConfig());
    }

    /**
     * The script's settings.
     *
     * `graphqlUrl` is null while one of the catalog's GraphQL modules is disabled, and the script then
     * leaves out the tools that need it. `configurableProducts` says whether the product query can ask
     * for a configurable product's options and variants, `groupedProducts` whether the queries can ask
     * for a grouped product's items. The `store` part is what get_store_info returns as it is; a link
     * that isn't available (llms.txt switched off, the contact form disabled) is left out of it.
     *
     * @return array<string,mixed>
     */
    public function getScriptConfig(): array
    {
        /** @var Store $store */
        $store     = $this->storeManager->getStore();
        $storeId   = (int) $store->getId();
        $websiteId = (int) $store->getWebsiteId();
        $baseUrl   = (string) $store->getBaseUrl();
        $org       = $this->organizationRepository->getForScope($storeId, $websiteId);

        $links = [
            'search_url_template' => rtrim($baseUrl, '/') . '/catalogsearch/result?q={query}',
        ];
        if ($this->config->isLlmsTxtEnabled($storeId)) {
            $links['llms_txt'] = $baseUrl . 'llms.txt';
        }
        if ($this->scopeConfig->isSetFlag(self::XML_CONTACT_ENABLED, ScopeInterface::SCOPE_STORE, $storeId)) {
            $links['contact'] = (string) $store->getUrl('contact');
        }

        $info = [
            'name'     => trim($org->getName()) ?: (string) $store->getName(),
            'url'      => $baseUrl,
            'locale'   => str_replace('_', '-', $this->seoSettings->getLocaleCode($storeId)),
            'currency' => (string) $store->getDefaultCurrencyCode(),
        ];
        $description = trim($org->getDescription());
        if ($description !== '') {
            $info['description'] = $description;
        }

        return [
            'storeCode'            => (string) $store->getCode(),
            'baseUrl'              => $baseUrl,
            'graphqlUrl'           => $this->hasCatalogGraphql()
                ? $store->getBaseUrl(UrlInterface::URL_TYPE_WEB) . 'graphql'
                : null,
            'configurableProducts' => $this->moduleManager->isEnabled(self::CONFIGURABLE_GRAPHQL_MODULE),
            'groupedProducts'      => $this->moduleManager->isEnabled(self::GROUPED_GRAPHQL_MODULE),
            'store'                => $info + ['links' => $links],
        ];
    }

    /**
     * Whether every module the product tools' queries depend on is enabled.
     *
     * @return bool
     */
    private function hasCatalogGraphql(): bool
    {
        foreach (self::CATALOG_GRAPHQL_MODULES as $module) {
            if (!$this->moduleManager->isEnabled($module)) {
                return false;
            }
        }

        return true;
    }
}
