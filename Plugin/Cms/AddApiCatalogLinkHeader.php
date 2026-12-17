<?php

declare(strict_types=1);

namespace MageOS\Aeo\Plugin\Cms;

use Magento\Cms\Controller\Index\Index;
use Magento\Framework\View\Result\Page;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;

/**
 * Adds Link: rel="api-catalog" on the home page (RFC 9727).
 *
 * The third argument is false so another Link header on the page is kept.
 */
class AddApiCatalogLinkHeader
{
    /**
     * @param Config $aeoConfig
     * @param StoreManagerInterface $storeManager
     * @param ApiCatalog $apiCatalog
     */
    public function __construct(
        private readonly Config $aeoConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ApiCatalog $apiCatalog
    ) {
    }

    /**
     * Add the catalog Link header when the home page is served and the catalog is on.
     *
     * @param Index $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(Index $subject, mixed $result): mixed
    {
        if (!$result instanceof Page || !$this->aeoConfig->isApiCatalogEnabled()) {
            return $result;
        }

        $result->setHeader('Link', $this->apiCatalog->linkHeader($this->storeManager->getStore()), false);

        return $result;
    }
}
