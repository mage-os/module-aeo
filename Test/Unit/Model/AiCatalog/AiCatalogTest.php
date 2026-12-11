<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Model\AiCatalog;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\AiCatalog\AiCatalog;
use MageOS\Aeo\Model\ApiCatalog\ApiCatalog;
use MageOS\Aeo\Model\Config;
use MageOS\Seo\Api\Data\OrganizationInterface;
use MageOS\Seo\Api\OrganizationRepositoryInterface;
use PHPUnit\Framework\TestCase;

class AiCatalogTest extends TestCase
{
    private bool $apiOn = true;

    private bool $skillsOn = true;

    private ?string $apiBody = '{}';

    private string $orgName = 'café';

    private string $base = 'https://shop.example/';

    /** @var string[] */
    private array $served = AgentSkills::NAMES;

    /** @var array{0: int|string, 1: int|string}|null */
    private ?array $scope = null;

    private function catalog(): AiCatalog
    {
        $config = $this->createStub(Config::class);
        $config->method('isApiCatalogEnabled')->willReturnCallback(fn (): bool => $this->apiOn);
        $config->method('isAgentSkillsEnabled')->willReturnCallback(fn (): bool => $this->skillsOn);

        $api = $this->createStub(ApiCatalog::class);
        $api->method('build')->willReturnCallback(fn (): ?string => $this->apiBody);
        $api->method('url')->willReturnCallback(
            fn (Store $store): string => $store->getBaseUrl() . ApiCatalog::PATH
        );

        $skills = $this->createStub(AgentSkills::class);
        $skills->method('served')->willReturnCallback(fn (): array => $this->served);
        $skills->method('skillPath')->willReturnCallback(
            static fn (string $name): string => '.well-known/agent-skills/' . $name . '/SKILL.md'
        );

        $org = $this->createStub(OrganizationInterface::class);
        $org->method('getName')->willReturnCallback(fn (): string => $this->orgName);
        $repository = $this->createStub(OrganizationRepositoryInterface::class);
        $repository->method('getForScope')->willReturnCallback(
            function (int|string $storeId, int|string $websiteId) use ($org): OrganizationInterface {
                $this->scope = [$storeId, $websiteId];
                return $org;
            }
        );

        return new AiCatalog($config, $api, $skills, $repository);
    }

    private function store(): Store
    {
        $base = $this->base;
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn('7');
        $store->method('getWebsiteId')->willReturn('4');
        $store->method('getFrontendName')->willReturn('Shop');
        $store->method('getBaseUrl')->willReturnCallback(
            static function (string $type = UrlInterface::URL_TYPE_LINK, ?bool $secure = null) use ($base): string {
                unset($type);
                return $secure === false ? 'http://insecure.example/' : $base;
            }
        );

        return $store;
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        $json = $this->catalog()->build($this->store());
        $this->assertIsString($json);
        $this->assertStringContainsString("\n", $json);
        $this->assertStringContainsString('https://', $json);
        $this->assertStringNotContainsString('\\/', $json);
        $this->assertStringNotContainsString('\\u00e9', $json);
        $this->assertSame([7, 4], $this->scope);

        return json_decode($json, true);
    }

    public function testBothOnListsFiveEntriesInOrder(): void
    {
        $doc = $this->document();

        $this->assertSame('0.9', $doc['specVersion']);
        $this->assertSame('café', $doc['host']['displayName']);
        $this->assertSame('did:web:shop.example', $doc['host']['identifier']);
        $this->assertSame(
            [
                'urn:air:shop.example:api-catalog',
                'urn:air:shop.example:catalog-search:skill',
                'urn:air:shop.example:product-details:skill',
                'urn:air:shop.example:guest-checkout:skill',
                'urn:air:shop.example:store-information:skill',
            ],
            array_column($doc['entries'], 'identifier')
        );
        $this->assertSame(
            [
                'application/linkset+json',
                AiCatalog::SKILL_TYPE,
                AiCatalog::SKILL_TYPE,
                AiCatalog::SKILL_TYPE,
                AiCatalog::SKILL_TYPE,
            ],
            array_column($doc['entries'], 'type')
        );
        $this->assertSame(
            [
                'https://shop.example/.well-known/api-catalog',
                'https://shop.example/.well-known/agent-skills/catalog-search/SKILL.md',
                'https://shop.example/.well-known/agent-skills/product-details/SKILL.md',
                'https://shop.example/.well-known/agent-skills/guest-checkout/SKILL.md',
                'https://shop.example/.well-known/agent-skills/store-information/SKILL.md',
            ],
            array_column($doc['entries'], 'url')
        );
        $this->assertSame(
            [
                'café API catalog',
                'Search the café catalog',
                'café product details',
                'Guest checkout at café',
                'About café',
            ],
            array_column($doc['entries'], 'displayName')
        );
        $this->assertSame(
            [
                [
                    'which APIs does café offer',
                    'where is the REST API description of café',
                    'where is the GraphQL endpoint of café',
                ],
                ['find a product at café', 'what does café sell', 'search café for products in a price range'],
                [
                    'show the details and price of a café product',
                    'which sizes or colours does this café product come in',
                    'is this café product in stock',
                ],
                [
                    'buy this product from café',
                    'put these products in a café cart and check out',
                    'order from café without an account',
                ],
                ['what is the returns policy of café', 'how can I contact café', 'which currency does café use'],
            ],
            array_column($doc['entries'], 'representativeQueries')
        );
        foreach ($doc['entries'] as $entry) {
            $this->assertCount(3, $entry['representativeQueries']);
            $this->assertArrayNotHasKey('data', $entry);
        }
    }

    public function testAnEmptyOrganizationNameUsesTheStoreFrontendName(): void
    {
        $this->orgName = '';

        $doc = $this->document();

        $this->assertSame('Shop', $doc['host']['displayName']);
        $this->assertSame('Shop API catalog', $doc['entries'][0]['displayName']);
    }

    public function testAPortIsEncodedInTheHostIdentifier(): void
    {
        $this->base = 'https://shop.example:8443/';

        $doc = $this->document();

        $this->assertSame('did:web:shop.example%3A8443', $doc['host']['identifier']);
        $this->assertSame('urn:air:shop.example:api-catalog', $doc['entries'][0]['identifier']);
    }

    public function testOnlyTheApiCatalog(): void
    {
        $this->skillsOn = false;

        $doc = $this->document();

        $this->assertCount(1, $doc['entries']);
        $this->assertSame('urn:air:shop.example:api-catalog', $doc['entries'][0]['identifier']);
    }

    public function testOnlyTheSkills(): void
    {
        $this->apiOn = false;

        $doc = $this->document();

        $this->assertCount(4, $doc['entries']);
        $this->assertSame('urn:air:shop.example:catalog-search:skill', $doc['entries'][0]['identifier']);
    }

    public function testGraphQlOffListsOnlyTheServedSkill(): void
    {
        $this->apiOn = false;
        $this->served = ['not-a-skill', 'store-information'];

        $doc = $this->document();

        $this->assertCount(1, $doc['entries']);
        $this->assertSame('urn:air:shop.example:store-information:skill', $doc['entries'][0]['identifier']);
        $this->assertSame(AiCatalog::SKILL_TYPE, $doc['entries'][0]['type']);
    }

    public function testNothingPublishedReturnsNull(): void
    {
        $this->apiOn = false;
        $this->skillsOn = false;

        $this->assertNull($this->catalog()->build($this->store()));
    }

    public function testAnEmptyApiCatalogAndNoSkillsReturnsNull(): void
    {
        $this->apiBody = null;
        $this->served = [];

        $this->assertNull($this->catalog()->build($this->store()));
    }
}
