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
    private const POLICY_FIRST_LINE =
        '# As a condition of accessing this website, you agree to abide by the following content signals:';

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

    /**
     * The robots.txt after the contentsignals.org policy text, which comes first.
     *
     * @param string $robotsTxt
     * @return string
     */
    private function afterPolicy(string $robotsTxt): string
    {
        $this->assertStringStartsWith(self::POLICY_FIRST_LINE . "\n", $robotsTxt);

        return explode("\n\n", $robotsTxt, 2)[1] ?? '';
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

        $this->assertSame($expected, $this->afterPolicy($this->plugin->afterGetData($robots, $robotsTxt)));
    }

    /**
     * @return array<string,array{0:string,1:string}>
     */
    public static function wildcardGroups(): array
    {
        return [
            'only group' => [
                "User-agent: *\nDisallow: /checkout/",
                "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /checkout/\n",
            ],
            'after another group, with more user-agents' => [
                "User-agent: Googlebot\nDisallow: /a/\n\nuser-agent:*\nUser-agent: Bingbot\nDisallow: /b/\n",
                "User-agent: Googlebot\nDisallow: /a/\n\nuser-agent:*\nUser-agent: Bingbot\n"
                    . "Content-Signal: ai-train=no\nDisallow: /b/\n",
            ],
            'first of two' => [
                "User-agent: *\nDisallow: /a/\n\nUser-agent: *\nDisallow: /b/",
                "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /a/\n\nUser-agent: *\nDisallow: /b/\n",
            ],
            'windows line endings' => [
                "User-agent: *\r\nDisallow: /a/\r\n",
                "User-agent: *\r\nContent-Signal: ai-train=no\r\nDisallow: /a/\n",
            ],
            'commented-out Content-Signal line' => [
                "User-agent: *\n# Content-Signal: search=no\nDisallow: /a/\n",
                "User-agent: *\nContent-Signal: ai-train=no\n# Content-Signal: search=no\nDisallow: /a/\n",
            ],
            'Content-Signal only in an earlier named group' => [
                "User-agent: Googlebot\nContent-Signal: search=yes\nDisallow: /a/\n\nUser-agent: *\nDisallow: /b/\n",
                "User-agent: Googlebot\nContent-Signal: search=yes\nDisallow: /a/\n\n"
                    . "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /b/\n",
            ],
            'Content-Signal only in a later named group' => [
                "User-agent: *\nDisallow: /a/\n\nUser-agent: Googlebot\nContent-Signal: search=yes\n",
                "User-agent: *\nContent-Signal: ai-train=no\nDisallow: /a/\n\n"
                    . "User-agent: Googlebot\nContent-Signal: search=yes\n",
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

        $this->assertStringStartsWith('# AI crawlers', $this->afterPolicy($result));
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
            $this->afterPolicy($result)
        );
    }

    public function testAfterGetDataPutsTheContentSignalsPolicyFirst(): void
    {
        $this->config->method('isAiRobotsEnabled')->willReturn(true);
        $this->config->method('getAiDisallowedBots')->willReturn(['CCBot']);
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['ai-train' => 'no']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $result = $this->plugin->afterGetData($robots, "User-agent: *\nAllow: /");
        $policy = explode("\n\n", $result, 2)[0];

        $this->assertStringStartsWith(self::POLICY_FIRST_LINE . "\n", $policy);
        $this->assertStringEndsWith(
            "\n# ANY RESTRICTIONS EXPRESSED VIA CONTENT SIGNALS ARE EXPRESS RESERVATIONS OF RIGHTS UNDER ARTICLE 4"
                . ' OF THE EUROPEAN UNION DIRECTIVE 2019/790 ON COPYRIGHT AND RELATED RIGHTS'
                . ' IN THE DIGITAL SINGLE MARKET.',
            $policy
        );
        $this->assertMatchesRegularExpression('/\A#.*(\n#.*)*\z/', $policy);
        $this->assertStringStartsWith('# AI crawlers', $this->afterPolicy($result));
    }

    public function testAfterGetDataDropsAByteOrderMarkBelowThePolicy(): void
    {
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['ai-train' => 'no']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $result = $this->plugin->afterGetData($robots, "\u{FEFF}User-agent: *\nDisallow: /a/\n");

        $this->assertStringNotContainsString("\u{FEFF}", $result);
        $this->assertSame("User-agent: *\nContent-Signal: ai-train=no\nDisallow: /a/\n", $this->afterPolicy($result));
    }

    /**
     * A second Content-Signal line could contradict the store's own, so the store's line stays the only one.
     *
     * @dataProvider storeContentSignals
     * @param string $robotsTxt
     * @return void
     */
    #[DataProvider('storeContentSignals')]
    public function testAfterGetDataLeavesAStoreContentSignalAlone(string $robotsTxt): void
    {
        $this->config->method('isContentSignalEnabled')->willReturn(true);
        $this->config->method('getContentSignals')->willReturn(['search' => 'yes', 'ai-train' => 'no']);
        $robots = $this->createStub(\Magento\Robots\Model\Robots::class);

        $this->assertSame($robotsTxt, $this->plugin->afterGetData($robots, $robotsTxt));
    }

    /**
     * @return array<string,array{0:string}>
     */
    public static function storeContentSignals(): array
    {
        return [
            'in the wildcard group' => [
                "User-agent: *\nContent-Signal: search=yes, ai-input=yes\nDisallow: /a/\n",
            ],
            'in a later wildcard group' => [
                "User-agent: *\nDisallow: /a/\n\nUser-agent: *\nContent-Signal: search=no\n",
            ],
            'in a group shared with a named user-agent, lower case' => [
                "User-agent: Googlebot\nuser-agent:*\ncontent-signal: search=yes\nDisallow: /a/",
            ],
            'first in a group shared with a named user-agent' => [
                "User-agent: *\nUser-agent: Googlebot\nContent-Signal: search=no\n",
            ],
            'windows line endings and a comment' => [
                "User-agent: * # everyone\r\nContent-Signal: search=no\r\n",
            ],
            'after a byte order mark' => [
                "\u{FEFF}User-agent: *\nContent-Signal: search=no\n",
            ],
        ];
    }
}
