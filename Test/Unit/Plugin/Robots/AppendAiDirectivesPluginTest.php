<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Plugin\Robots;

use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Config\Source\AiBots;
use MageOS\Aeo\Plugin\Robots\AppendAiDirectivesPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class AppendAiDirectivesPluginTest extends TestCase
{
    private Config&Stub $config;
    private AppendAiDirectivesPlugin $plugin;

    protected function setUp(): void
    {
        $this->config = $this->createStub(Config::class);
        $this->plugin = $this->plugin();
    }

    /**
     * The plugin under test, over the given configuration or this test's stub.
     *
     * @param Config|null $config
     * @return AppendAiDirectivesPlugin
     */
    private function plugin(?Config $config = null): AppendAiDirectivesPlugin
    {
        return new AppendAiDirectivesPlugin($config ?? $this->config, new AiBots());
    }

    public function testReturnsEmptyWhenDisabled(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isAiRobotsEnabled')->willReturn(false);
        $config->expects($this->never())->method('getAiDisallowedBots');

        $this->assertSame('', $this->plugin($config)->buildAiDirectives());
    }

    public function testDisallowsConfiguredBotsAndEmitsNoGroupForTheRest(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn(['CCBot', 'Bytespider']);

        $output = $this->plugin->buildAiDirectives();

        $this->assertStringContainsString('# AI crawlers (managed by MageOS_Aeo)', $output);
        // Disallowed bots get a Disallow rule.
        $this->assertMatchesRegularExpression('/User-agent: CCBot\nDisallow: \//', $output);
        $this->assertMatchesRegularExpression('/User-agent: Bytespider\nDisallow: \//', $output);
        // Allowed bots must get NO group at all: a dedicated "Allow: /" group would
        // exempt them from every rule in the store's "User-agent: *" group.
        $this->assertStringNotContainsString('GPTBot', $output);
        $this->assertStringNotContainsString('Allow: /', $output);
    }

    public function testEmitsNothingWhenDisallowListEmpty(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn([]);

        $this->assertSame('', $this->plugin->buildAiDirectives());
    }

    public function testAfterGetDataLeavesResultUntouchedWhenDisabled(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(false);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $this->assertSame('Existing', $this->plugin->afterGetData($robots, 'Existing'));
    }

    /**
     * The AI crawler groups come first: a last store group without rules would merge with a group after it and take
     * its "Disallow: /".
     *
     * @dataProvider storeRobotsTxt
     * @param string|null $robotsTxt
     * @param string $expected
     * @return void
     */
    #[DataProvider('storeRobotsTxt')]
    public function testAfterGetDataPutsTheAiDirectivesBeforeTheStoreContent(
        ?string $robotsTxt,
        string $expected
    ): void {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn(['CCBot']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $this->assertSame($expected, $this->plugin->afterGetData($robots, $robotsTxt));
    }

    /**
     * @return array<string,array{0:string|null,1:string}>
     */
    public static function storeRobotsTxt(): array
    {
        $directives = "# AI crawlers (managed by MageOS_Aeo)\nUser-agent: CCBot\nDisallow: /\n";

        return [
            'last group with rules' => [
                "User-agent: *\nAllow: /",
                $directives . "\nUser-agent: *\nAllow: /\n",
            ],
            'last wildcard group without rules' => [
                "User-agent: *\nCrawl-delay: 10\n",
                $directives . "\nUser-agent: *\nCrawl-delay: 10\n",
            ],
            'last named group without rules' => [
                "User-agent: *\nDisallow: /a/\n\nUser-agent: Bingbot\nCrawl-delay: 10\n",
                $directives . "\nUser-agent: *\nDisallow: /a/\n\nUser-agent: Bingbot\nCrawl-delay: 10\n",
            ],
            'byte order mark, valid only at the start of the file' => [
                "\u{FEFF}User-agent: *\nDisallow: /a/\n",
                $directives . "\nUser-agent: *\nDisallow: /a/\n",
            ],
            'empty' => ['', $directives],
            'null' => [null, $directives],
        ];
    }

    public function testContentSignalIsEmptyWhenDisabled(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isContentSignalEnabled')->willReturn(false);
        $config->expects($this->never())->method('getContentSignals');

        $this->assertSame('', $this->plugin($config)->buildContentSignal());
    }

    public function testContentSignalIsEmptyWhenNoSignalIsSet(): void
    {
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn([]);

        $this->assertSame('', $this->plugin->buildContentSignal());
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);
        $this->assertSame("User-agent: *\nAllow: /", $this->plugin->afterGetData($robots, "User-agent: *\nAllow: /"));
    }

    public function testContentSignalListsTheSetSignals(): void
    {
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['search' => 'yes', 'ai-train' => 'no']);

        $this->assertSame('Content-Signal: search=yes, ai-train=no', $this->plugin->buildContentSignal());
    }

    /**
     * The line joins the store's first "User-agent: *" group, after all of its User-agent lines.
     *
     * @dataProvider wildcardGroups
     * @param string $robotsTxt
     * @param string $expected
     * @return void
     */
    #[DataProvider('wildcardGroups')]
    public function testAfterGetDataAddsTheContentSignalToTheWildcardGroup(string $robotsTxt, string $expected): void
    {
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['ai-train' => 'no']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $this->assertSame($expected, $this->plugin->afterGetData($robots, $robotsTxt));
    }

    /**
     * @return array<string,array{0:string,1:string}>
     */
    public static function wildcardGroups(): array
    {
        return [
            'only group' => [
                "User-agent: *\nDisallow: /checkout/",
                "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /checkout/",
            ],
            'after another group, with more user-agents' => [
                "User-agent: Googlebot\nDisallow: /a/\n\nuser-agent:*\nUser-agent: Bingbot\nDisallow: /b/\n",
                "User-agent: Googlebot\nDisallow: /a/\n\nuser-agent:*\nUser-agent: Bingbot\n"
                    . "Content-Signal: ai-train=no\nDisallow: /b/\n",
            ],
            'first of two' => [
                "User-agent: *\nDisallow: /a/\n\nUser-agent: *\nDisallow: /b/",
                "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /a/\n\nUser-agent: *\nDisallow: /b/",
            ],
            'windows line endings' => [
                "User-agent: *\r\nDisallow: /a/\r\n",
                "User-agent: *\r\nContent-Signal: ai-train=no\r\nDisallow: /a/\r\n",
            ],
        ];
    }

    public function testAfterGetDataAppendsAContentSignalGroupWithoutAWildcardGroup(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn(['CCBot']);
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['ai-train' => 'no']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $result = $this->plugin->afterGetData($robots, "User-agent: Googlebot\nDisallow: /a/");

        $this->assertStringStartsWith('# AI crawlers', $result);
        $this->assertStringContainsString(
            "Disallow: /\n\nUser-agent: Googlebot\nDisallow: /a/\n\n# Content signals",
            $result
        );
        $this->assertStringEndsWith("User-agent: *\nContent-Signal: ai-train=no\n", $result);
    }

    public function testAfterGetDataLeavesTheAiDirectivesWithoutTheContentSignal(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn(['CCBot']);
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['search' => 'yes']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $result = $this->plugin->afterGetData($robots, "User-agent: *\nAllow: /");

        $this->assertSame(
            "# AI crawlers (managed by MageOS_Aeo)\nUser-agent: CCBot\nDisallow: /\n\n"
                . "User-agent: *\nContent-Signal: search=yes\nAllow: /\n",
            $result
        );
    }
}
