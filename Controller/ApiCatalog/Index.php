<?php

declare(strict_types=1);

namespace MageOS\Aeo\Controller\ApiCatalog;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Seo\Api\Router\CanonicalPathRedirectInterface;

class Index implements HttpGetActionInterface
{
    /**
     * @param RawFactory $rawFactory
     * @param Config $aeoConfig
     * @param CanonicalPathRedirectInterface $canonicalPathRedirect
     * @param StoreManagerInterface $storeManager
     * @param ApiCatalog $apiCatalog
     */
    public function __construct(
        private readonly RawFactory                     $rawFactory,
        private readonly Config                         $aeoConfig,
        private readonly CanonicalPathRedirectInterface $canonicalPathRedirect,
        private readonly StoreManagerInterface          $storeManager,
        private readonly ApiCatalog                     $apiCatalog,
    ) {
    }

    /**
     * Serve /.well-known/api-catalog.
     *
     * Switched off, the standard-router URL answers 404 itself rather than redirecting
     * to a path the router no longer claims. A HEAD is the same action (HttpGetActionInterface).
     *
     * @return ResultInterface|ResponseInterface
     */
    public function execute(): ResultInterface|ResponseInterface
    {
        $result = $this->rawFactory->create();

        if (!$this->aeoConfig->isApiCatalogEnabled()) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $redirect = $this->canonicalPathRedirect->check(ApiCatalog::PATH);
        if ($redirect !== null) {
            return $redirect;
        }

        $store = $this->storeManager->getStore();
        $body = $this->apiCatalog->build($store);
        if ($body === null) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $result->setHttpResponseCode(200);
        $result->setHeader('Content-Type', ApiCatalog::CONTENT_TYPE, true);
        $result->setHeader('Cache-Control', FeedCache::CACHE_CONTROL, true);
        $result->setHeader('X-Magento-Tags', FeedCache::TAG_API_CATALOG . ',' . Store::CACHE_TAG, true);
        $result->setHeader('Link', $this->apiCatalog->linkHeader($store), true);
        $result->setContents($body);

        return $result;
    }
}
