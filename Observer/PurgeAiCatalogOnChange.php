<?php

declare(strict_types=1);

namespace MageOS\Aeo\Observer;

use Magento\Config\Model\ResourceModel\Config\Data as ConfigDataResource;
use Magento\Framework\App\Config\Value as ConfigValue;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use MageOS\Aeo\Model\Feed\FeedCache;

/**
 * Purges the cached AI catalog when a value it lists changes, or the Organization does.
 *
 * A changed config value, or a deleted one, waits for the config resource commit.
 * An Organization save or delete, after its own commit, purges at once.
 */
class PurgeAiCatalogOnChange implements ObserverInterface
{
    /**
     * Settings whose every field can change the catalog.
     */
    private const PREFIXES = [
        'mageos_aeo/ai_catalog/',
        'mageos_aeo/api_catalog/',
        'mageos_aeo/agent_skills/',
        'mageos_seo_merchant/return/',
    ];

    /**
     * The exact paths the catalog shows.
     */
    private const PATHS = [
        'mageos_aeo/llms_txt/enabled',
        'contact/contact/enabled',
        'general/store_information/name',
        'web/unsecure/base_url',
        'web/unsecure/base_link_url',
        'web/secure/base_url',
        'web/secure/base_link_url',
        'web/url/use_store',
        'web/seo/use_rewrites',
        'checkout/options/guest_checkout',
    ];

    /**
     * Organization events already dispatched after the model's commit.
     */
    private const ORGANIZATION_COMMIT_EVENTS = [
        'mageos_seo_organization_save_commit_after',
        'mageos_seo_organization_delete_commit_after',
    ];

    /**
     * @param FeedCache $feedCache
     * @param ConfigDataResource $configDataResource
     */
    public function __construct(
        private readonly FeedCache $feedCache,
        private readonly ConfigDataResource $configDataResource
    ) {
    }

    /**
     * Schedule the purge for the commit when a listed value changed.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $name = $event->getName();
        if (\in_array($name, self::ORGANIZATION_COMMIT_EVENTS, true)) {
            $this->feedCache->purgeTags([FeedCache::TAG_AI_CATALOG]);
            return;
        }

        $value = $event->getData('data_object');
        if (!$value instanceof ConfigValue || !$this->watches((string) $value->getData('path'))) {
            return;
        }

        $deleted = str_ends_with($name, '_delete_after');
        if (!$deleted && !$value->isValueChanged()) {
            return;
        }

        $purge = function (): void {
            $this->feedCache->purgeTags([FeedCache::TAG_AI_CATALOG]);
        };

        $connection = $this->configDataResource->getConnection();
        if ($connection === false || $connection->getTransactionLevel() === 0) {
            $purge();
            return;
        }
        $this->configDataResource->addCommitCallback($purge);
    }

    /**
     * Whether this path changes the catalog.
     *
     * @param string $path
     * @return bool
     */
    private function watches(string $path): bool
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return \in_array($path, self::PATHS, true);
    }
}
