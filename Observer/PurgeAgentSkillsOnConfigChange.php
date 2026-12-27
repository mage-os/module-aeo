<?php

declare(strict_types=1);

namespace MageOS\Aeo\Observer;

use Magento\Config\Model\ResourceModel\Config\Data as ConfigDataResource;
use Magento\Framework\App\Config\Value as ConfigValue;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use MageOS\Aeo\Model\Feed\FeedCache;

/**
 * Purges the cached agent skills when a value they show changes.
 *
 * Only a changed value, or a deleted one, counts, and the purge waits for the commit.
 */
class PurgeAgentSkillsOnConfigChange implements ObserverInterface
{
    /**
     * Settings whose every field can change a skill.
     */
    private const PREFIXES = [
        'mageos_aeo/agent_skills/',
        'mageos_seo_merchant/return/',
    ];

    /**
     * The exact paths a skill shows.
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
     * @param FeedCache $feedCache
     * @param ConfigDataResource $configDataResource
     */
    public function __construct(
        private readonly FeedCache $feedCache,
        private readonly ConfigDataResource $configDataResource
    ) {
    }

    /**
     * Schedule the purge for the commit when a shown value changed.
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
            $this->feedCache->purgeTags([FeedCache::TAG_AGENT_SKILLS]);
        };

        $connection = $this->configDataResource->getConnection();
        if ($connection === false || $connection->getTransactionLevel() === 0) {
            $purge();
            return;
        }
        $this->configDataResource->addCommitCallback($purge);
    }

    /**
     * Whether this path changes a skill.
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
