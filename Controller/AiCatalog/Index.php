<?php

declare(strict_types=1);

namespace MageOS\Aeo\Controller\AiCatalog;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\AiCatalog\AiCatalog;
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
     * @param AiCatalog $aiCatalog
     */
    public function __construct(
        private readonly RawFactory                     $rawFactory,
        private readonly Config                         $aeoConfig,
        private readonly CanonicalPathRedirectInterface $canonicalPathRedirect,
        private readonly StoreManagerInterface          $storeManager,
        private readonly AiCatalog                      $aiCatalog,
    ) {
    }

    /**
     * Serve /.well-known/ai-catalog.json.
     *
     * Switched off, the standard-router URL answers 404 itself rather than redirecting
     * to a path the router no longer claims. A HEAD is the same action (HttpGetActionInterface).
     *
     * @return ResultInterface|ResponseInterface
     */
    public function execute(): ResultInterface|ResponseInterface
    {
        $result = $this->rawFactory->create();

        if (!$this->aeoConfig->isAiCatalogEnabled()) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $redirect = $this->canonicalPathRedirect->check(AiCatalog::PATH);
        if ($redirect !== null) {
            return $redirect;
        }

        $store = $this->storeManager->getStore();
        $body = $store instanceof Store ? $this->aiCatalog->build($store) : null;
        if ($body === null) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $result->setHttpResponseCode(200);
        $result->setHeader('Content-Type', 'application/json', true);
        $result->setHeader('Access-Control-Allow-Origin', '*', true);
        $result->setHeader('Cache-Control', FeedCache::CACHE_CONTROL, true);
        $tags = [FeedCache::TAG_AI_CATALOG, Store::CACHE_TAG, Group::CACHE_TAG];
        $result->setHeader('X-Magento-Tags', implode(',', $tags), true);
        $result->setContents($body);

        return $result;
    }
}
