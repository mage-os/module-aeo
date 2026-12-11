<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model\Router;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\Config;

/**
 * Intercepts requests for /llms.txt, /llms-full.txt, /llms.jsonl, /.well-known/api-catalog,
 * /.well-known/agent-skills/ and /.well-known/ai-catalog.json
 * and forwards them to the appropriate controllers without requiring URL rewrites.
 *
 * Registered at sort order 15, before core's URL-rewrite router (20).
 */
class LlmsTxtRouter implements RouterInterface
{
    /**
     * A skill document's path; the name is checked against AgentSkills::NAMES.
     */
    private const SKILL_PATH = '#^\.well-known/agent-skills/([a-z0-9-]+)/SKILL\.md$#';

    /**
     * Request path => the controller that answers it. The same paths are registered as public in
     * di.xml (MageOS_Seo's Api\Router\PublicPathsInterface), so no session is started for them.
     */
    private const ROUTES = [
        'llms.txt'      => ['module' => 'mageos-aeo', 'controller' => 'llms',      'action' => 'index'],
        'llms-full.txt' => ['module' => 'mageos-aeo', 'controller' => 'llmsfull',  'action' => 'index'],
        'llms.jsonl'    => ['module' => 'mageos-aeo', 'controller' => 'llmsjsonl', 'action' => 'index'],
        '.well-known/api-catalog' => [
            'module' => 'mageos-aeo', 'controller' => 'apicatalog', 'action' => 'index',
        ],
        '.well-known/agent-skills/index.json' => [
            'module' => 'mageos-aeo', 'controller' => 'agentskills', 'action' => 'index',
        ],
        '.well-known/ai-catalog.json' => [
            'module' => 'mageos-aeo', 'controller' => 'aicatalog', 'action' => 'index',
        ],
    ];

    /**
     * @param ActionFactory $actionFactory
     * @param Config $aeoConfig
     */
    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly Config $aeoConfig
    ) {
    }

    /**
     * Match the request path against known llms.txt paths and forward if matched.
     *
     * @param RequestInterface $request
     * @return ActionInterface|null
     */
    public function match(RequestInterface $request): ?ActionInterface
    {
        /** @var \Magento\Framework\App\Request\Http $request */
        $path = trim($request->getPathInfo(), '/');

        if (preg_match(self::SKILL_PATH, $path, $matches) === 1) {
            return $this->matchSkill($request, $path, $matches[1]);
        }

        if (!isset(self::ROUTES[$path])) {
            return null;
        }

        // Prevent infinite loop — if the module has already been set to ours
        // by a previous iteration, this router has already matched and forwarded.
        if ($request->getModuleName() === 'mageos-aeo') {
            return null;
        }

        // Claim the path only while the file is enabled for the current store.
        $enabled = match ($path) {
            'llms.txt'                => $this->aeoConfig->isLlmsTxtEnabled(),
            'llms-full.txt'           => $this->aeoConfig->isLlmsFullTxtEnabled(),
            'llms.jsonl'              => $this->aeoConfig->isLlmsJsonlEnabled(),
            '.well-known/api-catalog' => $this->aeoConfig->isApiCatalogEnabled(),
            '.well-known/agent-skills/index.json' => $this->aeoConfig->isAgentSkillsEnabled(),
            '.well-known/ai-catalog.json' => $this->aeoConfig->isAiCatalogEnabled(),
        };
        if (!$enabled) {
            return null;
        }

        $route = self::ROUTES[$path];

        $request->setModuleName($route['module'])
                ->setControllerName($route['controller'])
                ->setActionName($route['action'])
                ->setAlias(\Magento\Framework\Url::REWRITE_REQUEST_PATH_ALIAS, $path);

        return $this->actionFactory->create(\Magento\Framework\App\Action\Forward::class);
    }

    /**
     * Forward a skill document's request, or null for a name that is not a skill.
     *
     * @param RequestInterface $request
     * @param string $path
     * @param string $name
     * @return ActionInterface|null
     */
    private function matchSkill(RequestInterface $request, string $path, string $name): ?ActionInterface
    {
        /** @var \Magento\Framework\App\Request\Http $request */
        if (!\in_array($name, AgentSkills::NAMES, true)) {
            return null;
        }
        if ($request->getModuleName() === 'mageos-aeo') {
            return null;
        }
        if (!$this->aeoConfig->isAgentSkillsEnabled()) {
            return null;
        }

        $request->setModuleName('mageos-aeo')
            ->setControllerName('agentskills')
            ->setActionName('skill')
            ->setParam('name', $name)
            ->setAlias(\Magento\Framework\Url::REWRITE_REQUEST_PATH_ALIAS, $path);

        return $this->actionFactory->create(\Magento\Framework\App\Action\Forward::class);
    }
}
