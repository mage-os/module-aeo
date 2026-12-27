<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model\AiCatalog;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;
use MageOS\Seo\Api\OrganizationRepositoryInterface;

/**
 * AI Catalog (ARD) listing this store view's API catalog and agent skills.
 */
class AiCatalog
{
    public const PATH = '.well-known/ai-catalog.json';

    public const SPEC_VERSION = '0.9';

    public const SKILL_TYPE = 'application/agent-skills+md';

    private const API_TYPE = 'application/linkset+json';

    /**
     * Display name and three representative queries. %s is the host's display name.
     *
     * @var array<string, array{displayName: string, queries: string[]}>
     */
    private const SKILLS = [
        'catalog-search' => [
            'displayName' => 'Search the %s catalog',
            'queries' => [
                'find a product at %s',
                'what does %s sell',
                'search %s for products in a price range',
            ],
        ],
        'product-details' => [
            'displayName' => '%s product details',
            'queries' => [
                'show the details and price of a %s product',
                'which sizes or colours does this %s product come in',
                'is this %s product in stock',
            ],
        ],
        'guest-checkout' => [
            'displayName' => 'Guest checkout at %s',
            'queries' => [
                'buy this product from %s',
                'put these products in a %s cart and check out',
                'order from %s without an account',
            ],
        ],
        'store-information' => [
            'displayName' => 'About %s',
            'queries' => [
                'what is the returns policy of %s',
                'how can I contact %s',
                'which currency does %s use',
            ],
        ],
    ];

    /**
     * @param Config $aeoConfig
     * @param ApiCatalog $apiCatalog
     * @param AgentSkills $agentSkills
     * @param OrganizationRepositoryInterface $organizationRepository
     */
    public function __construct(
        private readonly Config $aeoConfig,
        private readonly ApiCatalog $apiCatalog,
        private readonly AgentSkills $agentSkills,
        private readonly OrganizationRepositoryInterface $organizationRepository
    ) {
    }

    /**
     * The catalog document, or null when this store view publishes nothing it lists.
     *
     * @param Store $store
     * @return string|null
     */
    public function build(Store $store): ?string
    {
        $storeId = (int) $store->getId();
        $name = $this->organizationRepository->getForScope($storeId, (int) $store->getWebsiteId())->getName();
        if ($name === '') {
            $name = $store->getFrontendName();
        }

        [$host, $hostId] = $this->host($store);
        $entries = [];

        if ($this->aeoConfig->isApiCatalogEnabled($storeId) && $this->apiCatalog->build($store) !== null) {
            $entries[] = $this->entry(
                'urn:air:' . $host . ':api-catalog',
                \sprintf('%s API catalog', $name),
                self::API_TYPE,
                $this->apiCatalog->url($store),
                [
                    'which APIs does %s offer',
                    'where is the REST API description of %s',
                    'where is the GraphQL endpoint of %s',
                ],
                $name
            );
        }

        if ($this->aeoConfig->isAgentSkillsEnabled($storeId)) {
            foreach ($this->agentSkills->served($store) as $skillName) {
                if (!isset(self::SKILLS[$skillName])) {
                    continue;
                }
                $skill = self::SKILLS[$skillName];
                $entries[] = $this->entry(
                    'urn:air:' . $host . ':' . $skillName . ':skill',
                    \sprintf($skill['displayName'], $name),
                    self::SKILL_TYPE,
                    $store->getBaseUrl() . $this->agentSkills->skillPath($skillName),
                    $skill['queries'],
                    $name
                );
            }
        }

        if ($entries === []) {
            return null;
        }

        return json_encode(
            [
                'specVersion' => self::SPEC_VERSION,
                'host' => ['displayName' => $name, 'identifier' => $hostId],
                'entries' => $entries,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Host name, and the did:web identifier (port encoded when the base URL has one).
     *
     * @param Store $store
     * @return array{0: string, 1: string}
     */
    private function host(Store $store): array
    {
        $url = $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true);
        $host = '';
        $port = '';
        if (preg_match('#://([^/:]+)(?::(\d+))?#', $url, $matches) === 1) {
            $host = $matches[1];
            $port = $matches[2] ?? '';
        }
        $identifier = 'did:web:' . $host;
        if ($port !== '') {
            $identifier .= '%3A' . $port;
        }

        return [$host, $identifier];
    }

    /**
     * One catalog entry.
     *
     * @param string $identifier
     * @param string $displayName
     * @param string $type
     * @param string $url
     * @param string[] $queries
     * @param string $name
     * @return array{
     *     identifier: string,
     *     displayName: string,
     *     type: string,
     *     url: string,
     *     representativeQueries: string[]
     * }
     */
    private function entry(
        string $identifier,
        string $displayName,
        string $type,
        string $url,
        array $queries,
        string $name
    ): array {
        return [
            'identifier' => $identifier,
            'displayName' => $displayName,
            'type' => $type,
            'url' => $url,
            'representativeQueries' => array_map(
                static fn (string $query): string => \sprintf($query, $name),
                $queries
            ),
        ];
    }
}
