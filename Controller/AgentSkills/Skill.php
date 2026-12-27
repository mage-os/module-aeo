<?php

declare(strict_types=1);

namespace MageOS\Aeo\Controller\AgentSkills;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Seo\Api\Router\CanonicalPathRedirectInterface;

class Skill implements HttpGetActionInterface
{
    /**
     * @param RawFactory $rawFactory
     * @param Config $aeoConfig
     * @param CanonicalPathRedirectInterface $canonicalPathRedirect
     * @param StoreManagerInterface $storeManager
     * @param AgentSkills $agentSkills
     * @param RequestInterface $request
     */
    public function __construct(
        private readonly RawFactory                     $rawFactory,
        private readonly Config                         $aeoConfig,
        private readonly CanonicalPathRedirectInterface $canonicalPathRedirect,
        private readonly StoreManagerInterface          $storeManager,
        private readonly AgentSkills                    $agentSkills,
        private readonly RequestInterface               $request,
    ) {
    }

    /**
     * Serve one /.well-known/agent-skills/{name}/SKILL.md document.
     *
     * @return ResultInterface|ResponseInterface
     */
    public function execute(): ResultInterface|ResponseInterface
    {
        $result = $this->rawFactory->create();

        if (!$this->aeoConfig->isAgentSkillsEnabled()) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $name = $this->request->getParam('name');
        if (!\in_array($name, AgentSkills::NAMES, true)) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $redirect = $this->canonicalPathRedirect->check($this->agentSkills->skillPath($name));
        if ($redirect !== null) {
            return $redirect;
        }

        $store = $this->storeManager->getStore();
        $body = $store instanceof Store ? $this->agentSkills->skill($store, $name) : null;
        if ($body === null) {
            $result->setHttpResponseCode(404);
            $result->setContents('');
            return $result;
        }

        $result->setHttpResponseCode(200);
        $result->setHeader('Content-Type', 'text/markdown; charset=utf-8', true);
        $result->setHeader('Cache-Control', FeedCache::CACHE_CONTROL, true);
        $tags = [FeedCache::TAG_AGENT_SKILLS, Store::CACHE_TAG, Group::CACHE_TAG];
        $result->setHeader('X-Magento-Tags', implode(',', $tags), true);
        $result->setContents($body);

        return $result;
    }
}
