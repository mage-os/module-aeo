<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model\ApiCatalog;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * RFC 9727 linkset for this store view's REST and GraphQL APIs.
 *
 * GraphQL has no schema file Magento serves, so that entry carries service-doc only;
 * introspection is the endpoint itself.
 */
class ApiCatalog
{
    public const PATH = '.well-known/api-catalog';

    /**
     * Without RFC 9727's profile parameter: laminas-http sends header parameters unquoted, and a URL
     * is not a valid unquoted value.
     */
    public const CONTENT_TYPE = 'application/linkset+json';

    /**
     * @param ModuleManager $moduleManager
     */
    public function __construct(
        private readonly ModuleManager $moduleManager
    ) {
    }

    /**
     * The catalog URL, keeping the store code when "Add Store Code to URLs" is on.
     *
     * @param StoreInterface $store
     * @return string
     */
    public function url(StoreInterface $store): string
    {
        return $store->getBaseUrl() . self::PATH;
    }

    /**
     * Link header pointing at the catalog (RFC 9727 §2).
     *
     * @param StoreInterface $store
     * @return string
     */
    public function linkHeader(StoreInterface $store): string
    {
        return '<' . $this->url($store) . '>; rel="api-catalog"';
    }

    /**
     * The linkset document, or null when neither API module is enabled.
     *
     * @param StoreInterface $store
     * @return string|null
     */
    public function build(StoreInterface $store): ?string
    {
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true);
        $code = $store->getCode();
        $entries = [];

        if ($this->moduleManager->isEnabled('Magento_Webapi')) {
            $entries[] = [
                'anchor' => $base . 'rest/' . $code,
                'service-desc' => [[
                    'href' => $base . 'rest/' . $code . '/schema?services=all',
                    'type' => 'application/json',
                ]],
                'service-doc' => [[
                    'href' => 'https://developer.adobe.com/commerce/webapi/rest/',
                    'type' => 'text/html',
                ]],
            ];
        }

        if ($this->moduleManager->isEnabled('Magento_GraphQl')) {
            $entries[] = [
                'anchor' => $base . 'graphql',
                'service-doc' => [[
                    'href' => 'https://developer.adobe.com/commerce/webapi/graphql/',
                    'type' => 'text/html',
                ]],
            ];
        }

        if ($entries === []) {
            return null;
        }

        return json_encode(
            ['linkset' => $entries],
            JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
        );
    }
}
