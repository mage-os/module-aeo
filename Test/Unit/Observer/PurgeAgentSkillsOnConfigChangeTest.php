<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Observer;

use Magento\Config\Model\ResourceModel\Config\Data as ConfigDataResource;
use Magento\Framework\App\Config\Value as ConfigValue;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Aeo\Observer\PurgeAgentSkillsOnConfigChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class PurgeAgentSkillsOnConfigChangeTest extends TestCase
{
    private FeedCache&MockObject $feedCache;

    private ConfigDataResource&Stub $configData;

    private AdapterInterface&Stub $connection;

    private int $transactionLevel = 0;

    /** @var list<callable> */
    private array $callbacks = [];

    protected function setUp(): void
    {
        $this->feedCache = $this->createMock(FeedCache::class);
        $this->connection = $this->createStub(AdapterInterface::class);
        $this->connection->method('getTransactionLevel')->willReturnCallback(
            fn (): int => $this->transactionLevel
        );
        $this->configData = $this->createStub(ConfigDataResource::class);
        $this->configData->method('getConnection')->willReturn($this->connection);
        $this->configData->method('addCommitCallback')->willReturnCallback(function (callable $callback): void {
            $this->callbacks[] = $callback;
        });
    }

    private function observer(): PurgeAgentSkillsOnConfigChange
    {
        return new PurgeAgentSkillsOnConfigChange($this->feedCache, $this->configData);
    }

    private function event(string $name, mixed $path, bool $changed): Observer
    {
        $value = $this->createStub(ConfigValue::class);
        $value->method('getData')->willReturnCallback(
            static fn (string $key): mixed => $key === 'path' ? $path : ''
        );
        $value->method('isValueChanged')->willReturn($changed);

        return new Observer(['event' => new Event(['name' => $name, 'data_object' => $value])]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function watchedPathProvider(): array
    {
        return [
            'agent skills switch'    => ['mageos_aeo/agent_skills/enabled'],
            'return policy'          => ['mageos_seo_merchant/return/policy_url'],
            'llms.txt switch'        => ['mageos_aeo/llms_txt/enabled'],
            'contact form'           => ['contact/contact/enabled'],
            'store name'             => ['general/store_information/name'],
            'unsecure base url'      => ['web/unsecure/base_url'],
            'unsecure base link url' => ['web/unsecure/base_link_url'],
            'secure base url'        => ['web/secure/base_url'],
            'secure base link url'   => ['web/secure/base_link_url'],
            'use store in url'       => ['web/url/use_store'],
            'web server rewrites'    => ['web/seo/use_rewrites'],
            'guest checkout'         => ['checkout/options/guest_checkout'],
        ];
    }

    /**
     * @dataProvider watchedPathProvider
     */
    #[DataProvider('watchedPathProvider')]
    public function testAWatchedPathPurges(string $path): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags')->with([FeedCache::TAG_AGENT_SKILLS]);

        $this->observer()->execute($this->event('config_data_save_commit_after', $path, true));
    }

    public function testAnUnrelatedPathPurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer()->execute($this->event('config_data_save_commit_after', 'web/cookie/cookie_lifetime', true));
    }

    public function testAnUnchangedValuePurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer()->execute(
            $this->event('config_data_save_commit_after', 'mageos_aeo/agent_skills/enabled', false)
        );
    }

    public function testADeletionPurgesEvenWhenTheValueModelSaysUnchanged(): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags')->with([FeedCache::TAG_AGENT_SKILLS]);

        $this->observer()->execute($this->event('config_data_delete_after', 'contact/contact/enabled', false));
    }

    public function testAnOpenTransactionDefersThePurgeUntilCommit(): void
    {
        $this->transactionLevel = 1;
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer()->execute($this->event('config_data_save_commit_after', 'web/secure/base_url', true));

        $this->assertCount(1, $this->callbacks);
    }

    public function testANonConfigValuePurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');
        $event = new Event(['name' => 'config_data_save_commit_after', 'data_object' => new \stdClass()]);

        $this->observer()->execute(new Observer(['event' => $event]));
    }

    public function testAStringPathStillMatches(): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags')->with([FeedCache::TAG_AGENT_SKILLS]);
        $path = new class ('mageos_aeo/agent_skills/enabled') {
            public function __construct(private string $value)
            {
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };

        $this->observer()->execute($this->event('config_data_save_commit_after', $path, true));
    }

    public function testNoDatabaseConnectionPurgesImmediately(): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags');
        $configData = $this->createMock(ConfigDataResource::class);
        $configData->method('getConnection')->willReturn(false);
        $configData->expects($this->never())->method('addCommitCallback');

        $observer = new PurgeAgentSkillsOnConfigChange($this->feedCache, $configData);
        $observer->execute($this->event('config_data_save_commit_after', 'mageos_aeo/llms_txt/enabled', true));
    }
}
