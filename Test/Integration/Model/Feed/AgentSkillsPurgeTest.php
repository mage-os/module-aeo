<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Integration\Model\Feed;

use Magento\Config\Model\Config;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\PageCache\Model\Cache\Type as FullPageCache;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\Aeo\Model\Feed\FeedCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Contact Us does not send config_data_save_after, so the skills purge listens for the commit;
 * database isolation is off because that purge waits for the commit.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation disabled
 * @magentoCache full_page enabled
 */
class AgentSkillsPurgeTest extends TestCase
{
    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $writer = Bootstrap::getObjectManager()->get(WriterInterface::class);
        $writer->delete('contact/contact/enabled');
        $writer->delete('checkout/options/guest_checkout');
        Bootstrap::getObjectManager()->get(ReinitableConfigInterface::class)->reinit();

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function settings(): array
    {
        return [
            'Contact Us'     => ['contact', 'contact', 'enabled', '0', 'contact/contact/enabled'],
            'Guest checkout' => ['checkout', 'options', 'guest_checkout', '0', 'checkout/options/guest_checkout'],
        ];
    }

    /**
     * @dataProvider settings
     * @param string $section
     * @param string $group
     * @param string $field
     * @param string $value
     * @param string $path
     * @return void
     */
    #[DataProvider('settings')]
    public function testChangingASettingPurgesTheCachedAgentSkills(
        string $section,
        string $group,
        string $field,
        string $value,
        string $path
    ): void {
        $this->cache()->save('skills', 'agent-skills', [FeedCache::TAG_AGENT_SKILLS]);
        $this->cache()->save('<html>home</html>', 'home', ['cms_p_1']);

        $config = Bootstrap::getObjectManager()->create(Config::class);
        $config->setSection($section);
        $config->setGroups([$group => ['fields' => [$field => ['value' => $value]]]]);
        $config->save();

        $this->assertFalse($this->cache()->load('agent-skills'), $path . ' did not purge the agent skills.');
        $this->assertSame('<html>home</html>', $this->cache()->load('home'), 'Other pages stay cached.');
    }

    /**
     * @return FullPageCache
     */
    private function cache(): FullPageCache
    {
        return Bootstrap::getObjectManager()->get(FullPageCache::class);
    }
}
