<?php

declare(strict_types=1);

namespace MageOS\Aeo\Observer;

use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Helper\Page as CmsPage;
use Magento\Cms\Model\Page;
use Magento\Config\Model\ResourceModel\Config\Data as ConfigDataResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value as ConfigValue;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\Feed\FeedCache;

/**
 * Purges the cached API catalog and each store view's home page when the catalog switch or a base URL changes.
 *
 * The home page carries the Link header, and core caches that page under its CMS page tag, so
 * the header would stay until that page was purged. Only a changed value, or a deleted one,
 * counts, and the purge waits for the commit: purged before it, a request could cache the old
 * header again.
 */
class PurgeApiCatalogOnConfigChange implements ObserverInterface
{
    /**
     * The catalog switch.
     */
    private const PATH_PREFIX = 'mageos_aeo/api_catalog/';

    /**
     * Base URL settings the catalog anchors and the home page Link use.
     */
    private const PATHS = [
        'web/unsecure/base_url',
        'web/unsecure/base_link_url',
        'web/secure/base_url',
        'web/secure/base_link_url',
        'web/url/use_store',
    ];

    /**
     * @param StoreManagerInterface $storeManager
     * @param FeedCache $feedCache
     * @param ConfigDataResource $configDataResource
     * @param ScopeConfigInterface $scopeConfig
     * @param GetPageByIdentifierInterface $getPageByIdentifier
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly FeedCache $feedCache,
        private readonly ConfigDataResource $configDataResource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly GetPageByIdentifierInterface $getPageByIdentifier
    ) {
    }

    /**
     * Schedule the purge for the commit when the catalog switch changed.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $value = $event->getData('data_object');
        if (!$value instanceof ConfigValue || !$this->watches((string) $value->getData('path'))) {
            return;
        }

        $deleted = str_ends_with($event->getName(), '_delete_after');
        if (!$deleted && !$value->isValueChanged()) {
            return;
        }

        $purge = function (): void {
            $tags = [FeedCache::TAG_API_CATALOG];
            foreach ($this->storeManager->getStores() as $store) {
                $storeId = (int) $store->getId();
                $id = $this->homePageId($storeId);
                if ($id === null) {
                    continue;
                }
                $tags[] = Page::CACHE_TAG . '_' . $id;
            }
            $this->feedCache->purgeTags($tags);
        };

        $connection = $this->configDataResource->getConnection();
        if ($connection === false || $connection->getTransactionLevel() === 0) {
            $purge();
            return;
        }
        $this->configDataResource->addCommitCallback($purge);
    }

    /**
     * Whether this path changes what the catalog or the home page Link shows.
     *
     * @param string $path
     * @return bool
     */
    private function watches(string $path): bool
    {
        return str_starts_with($path, self::PATH_PREFIX) || \in_array($path, self::PATHS, true);
    }

    /**
     * The home page id for a store view.
     *
     * Core's page source stores a duplicate identifier as identifier|ID; the id is the part
     * after the last "|". A plain identifier is looked up, and a missing page is skipped.
     *
     * @param int $storeId
     * @return string|null
     */
    private function homePageId(int $storeId): ?string
    {
        $identifier = (string) $this->scopeConfig->getValue(
            CmsPage::XML_PATH_HOME_PAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if (str_contains($identifier, '|')) {
            return substr($identifier, strrpos($identifier, '|') + 1);
        }

        try {
            return (string) $this->getPageByIdentifier->execute($identifier, $storeId)->getId();
        } catch (NoSuchEntityException) {
            return null;
        }
    }
}
