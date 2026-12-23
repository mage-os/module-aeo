<?php

declare(strict_types=1);

namespace MageOS\Aeo\Plugin\Cms;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\HTTP\PhpEnvironment\Response as HttpResponse;
use Magento\Framework\View\Result\Page;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;

/**
 * Adds Link: rel="api-catalog" on the home page (RFC 9727).
 *
 * Every Link value is merged into one header, because PHP and the page cache keep only the last
 * Link header.
 */
class AddApiCatalogLinkHeader
{
    /**
     * @param Config $aeoConfig
     * @param StoreManagerInterface $storeManager
     * @param ApiCatalog $apiCatalog
     * @param Http $request
     */
    public function __construct(
        private readonly Config $aeoConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ApiCatalog $apiCatalog,
        private readonly Http $request
    ) {
    }

    /**
     * Merge the catalog Link with any Link header already on the home page response.
     *
     * @param Page $subject
     * @param mixed $result
     * @param ResponseInterface $response
     * @return mixed
     */
    public function afterRenderResult(Page $subject, mixed $result, ResponseInterface $response): mixed
    {
        if (!$response instanceof HttpResponse
            || $this->request->getFullActionName() !== 'cms_index_index'
            || !$this->aeoConfig->isApiCatalogEnabled()
        ) {
            return $result;
        }

        $links = [];
        foreach ($response->getHeaders() as $header) {
            if ($header instanceof HeaderInterface
                && strcasecmp($header->getFieldName(), 'Link') === 0
            ) {
                $links[] = $header->getFieldValue();
            }
        }
        $links[] = $this->apiCatalog->linkHeader($this->storeManager->getStore());
        while ($response->getHeaders()->has('Link')) {
            $response->clearHeader('Link');
        }
        $response->setHeader('Link', implode(', ', $links), true);

        return $result;
    }
}
