<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Observer;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Helper\Page as CmsPage;
use Magento\Cms\Model\Page;
use Magento\Config\Model\ResourceModel\Config\Data as ConfigDataResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value as ConfigValue;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Aeo\Observer\PurgeApiCatalogOnConfigChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class PurgeApiCatalogOnConfigChangeTest extends TestCase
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

    /**
     * @param array<int, mixed> $homes store id => home page config value
     */
    private function observer(array $homes): PurgeApiCatalogOnConfigChange
    {
        $stores = [];
        foreach ($homes as $id => $identifier) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn((string) $id);
            $stores[] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static function (string $path, string $scope, int $storeId) use ($homes): mixed {
                TestCase::assertSame(CmsPage::XML_PATH_HOME_PAGE, $path);
                TestCase::assertSame(ScopeInterface::SCOPE_STORE, $scope);
                TestCase::assertIsInt($storeId);

                return $homes[$storeId];
            }
        );

        $pages = $this->createStub(GetPageByIdentifierInterface::class);
        $pages->method('execute')->willReturnCallback(function (string $identifier, int $storeId): PageInterface {
            if ($identifier === 'missing') {
                throw new NoSuchEntityException(__('missing'));
            }
            $page = $this->createStub(PageInterface::class);
            $page->method('getId')->willReturn(4);

            return $page;
        });

        return new PurgeApiCatalogOnConfigChange(
            $storeManager,
            $this->feedCache,
            $this->configData,
            $scopeConfig,
            $pages
        );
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
    public static function baseUrlPathProvider(): array
    {
        return [
            'unsecure base url'      => ['web/unsecure/base_url'],
            'unsecure base link url' => ['web/unsecure/base_link_url'],
            'secure base url'        => ['web/secure/base_url'],
            'secure base link url'   => ['web/secure/base_link_url'],
            'use store in url'       => ['web/url/use_store'],
        ];
    }

    /**
     * @dataProvider baseUrlPathProvider
     */
    #[DataProvider('baseUrlPathProvider')]
    public function testABaseUrlChangePurges(string $path): void
    {
        $this->expectHomeTags();

        $this->observer([3 => 'missing', 1 => 'home', 2 => 'home|7'])->execute(
            $this->event('config_data_save_after', $path, true)
        );
    }

    public function testCookieLifetimePurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer([1 => 'home'])->execute(
            $this->event('config_data_save_after', 'web/cookie/cookie_lifetime', true)
        );
    }

    public function testAnotherPathPurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer([1 => 'home'])->execute(
            $this->event('config_data_save_after', 'mageos_aeo/llms_txt/enabled', true)
        );
    }

    public function testAnUnchangedValuePurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer([1 => 'home'])->execute(
            $this->event('config_data_save_after', 'mageos_aeo/api_catalog/enabled', false)
        );
    }

    public function testAChangePurgesTheCatalogAndTheHomePages(): void
    {
        $this->expectHomeTags();

        $this->observer([3 => 'missing', 1 => 'home', 2 => 'home|7'])->execute(
            $this->event('config_data_save_after', 'mageos_aeo/api_catalog/enabled', true)
        );
    }

    public function testADeletionPurgesEvenWhenTheValueModelSaysUnchanged(): void
    {
        $this->expectHomeTags();

        $this->observer([3 => 'missing', 1 => 'home', 2 => 'home|7'])->execute(
            $this->event('config_data_delete_after', 'mageos_aeo/api_catalog/enabled', false)
        );
    }

    public function testANonConfigValuePurgesNothing(): void
    {
        $this->feedCache->expects($this->never())->method('purgeTags');
        $event = new Event(['name' => 'config_data_save_after', 'data_object' => new \stdClass()]);

        $this->observer([1 => 'home'])->execute(new Observer(['event' => $event]));
    }

    public function testAStringPathAndHomeIdentifierStillMatch(): void
    {
        $this->expectHomeTags();
        $path = new class ('mageos_aeo/api_catalog/enabled') {
            public function __construct(private string $value)
            {
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };
        $homes = [
            3 => 'missing',
            1 => new class ('home') {
                public function __construct(private string $value)
                {
                }

                public function __toString(): string
                {
                    return $this->value;
                }
            },
            2 => 'home|7',
        ];

        $this->observer($homes)->execute(
            $this->event('config_data_save_after', $path, true)
        );
    }

    public function testNoDatabaseConnectionPurgesImmediately(): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags');
        $configData = $this->createMock(ConfigDataResource::class);
        $configData->method('getConnection')->willReturn(false);
        $configData->expects($this->never())->method('addCommitCallback');

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn('1');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([$store]);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('home');
        $page = $this->createStub(PageInterface::class);
        $page->method('getId')->willReturn(4);
        $pages = $this->createStub(GetPageByIdentifierInterface::class);
        $pages->method('execute')->willReturn($page);

        $observer = new PurgeApiCatalogOnConfigChange(
            $storeManager,
            $this->feedCache,
            $configData,
            $scopeConfig,
            $pages
        );
        $observer->execute($this->event('config_data_save_after', 'mageos_aeo/api_catalog/enabled', true));
    }

    public function testAnOpenTransactionDefersThePurgeUntilCommit(): void
    {
        $this->transactionLevel = 1;
        $this->feedCache->expects($this->never())->method('purgeTags');

        $this->observer([1 => 'home'])->execute(
            $this->event('config_data_save_after', 'mageos_aeo/api_catalog/enabled', true)
        );

        $this->assertCount(1, $this->callbacks);
    }

    private function expectHomeTags(): void
    {
        $this->feedCache->expects($this->once())->method('purgeTags')->with([
            FeedCache::TAG_API_CATALOG,
            Page::CACHE_TAG . '_4',
            Page::CACHE_TAG . '_7',
        ]);
    }
}
