<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Controller\AgentSkills;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Store\Model\Group as StoreGroup;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Aeo\Controller\AgentSkills\Skill;
use MageOS\Aeo\Model\AgentSkills\AgentSkills;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Feed\FeedCache;
use MageOS\Seo\Api\Router\CanonicalPathRedirectInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Doubles Magento's generated RawFactory, so it runs in the unit job inside an
 * installation, not under Infection.
 */
#[Group('magento-generated')]
class SkillTest extends TestCase
{
    private Raw&Stub $result;

    /**
     * @var array<string, string>
     */
    private array $headers = [];

    private ?int $code = null;

    private ?string $body = null;

    private bool $enabled = true;

    private mixed $name = 'guest-checkout';

    private ?string $built = "# guest\n";

    private (CanonicalPathRedirectInterface&MockObject)|null $redirect = null;

    protected function setUp(): void
    {
        $this->result = $this->createStub(Raw::class);
        $this->result->method('setHttpResponseCode')->willReturnCallback(function (int $code) {
            $this->code = $code;
            return $this->result;
        });
        $this->result->method('setHeader')->willReturnCallback(function (string $name, string $value) {
            $this->headers[$name] = $value;
            return $this->result;
        });
        $this->result->method('setContents')->willReturnCallback(function (string $contents) {
            $this->body = $contents;
            return $this->result;
        });
    }

    private function controller(): Skill
    {
        $rawFactory = $this->createStub(RawFactory::class);
        $rawFactory->method('create')->willReturn($this->result);

        $config = $this->createStub(Config::class);
        $config->method('isAgentSkillsEnabled')->willReturnCallback(fn (): bool => $this->enabled);

        if ($this->redirect === null) {
            $redirect = $this->createStub(CanonicalPathRedirectInterface::class);
            $redirect->method('check')->willReturn(null);
        } else {
            $redirect = $this->redirect;
        }

        $store = $this->createStub(Store::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $skills = $this->createStub(AgentSkills::class);
        $skills->method('skill')->willReturnCallback(fn (): ?string => $this->built);
        $skills->method('skillPath')->willReturnCallback(
            static fn (string $name): string => '.well-known/agent-skills/' . $name . '/SKILL.md'
        );

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            fn (string $key): mixed => $key === 'name' ? $this->name : null
        );

        return new Skill($rawFactory, $config, $redirect, $storeManager, $skills, $request);
    }

    public function testOffAnswers404AndDoesNotRedirect(): void
    {
        $this->enabled = false;
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $this->redirect->expects($this->never())->method('check');

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testRedirectIsReturnedAsIs(): void
    {
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $redirect = $this->createStub(Redirect::class);
        $this->redirect->expects($this->once())->method('check')
            ->with('.well-known/agent-skills/guest-checkout/SKILL.md')
            ->willReturn($redirect);

        $this->assertSame($redirect, $this->controller()->execute());
    }

    public function testAMissingNameAnswers404(): void
    {
        $this->name = null;
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $this->redirect->expects($this->never())->method('check');

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testANonStringNameAnswers404(): void
    {
        $this->name = 1;

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
    }

    public function testAnUnknownNameAnswers404(): void
    {
        $this->name = 'nope';
        $this->built = null;
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $this->redirect->expects($this->never())->method('check');

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testANameWithALineBreakAnswers404AndDoesNotRedirect(): void
    {
        $this->name = "store-information\r\nX: y";
        $this->redirect = $this->createMock(CanonicalPathRedirectInterface::class);
        $this->redirect->expects($this->never())->method('check');

        $this->controller()->execute();

        $this->assertSame(404, $this->code);
        $this->assertSame('', $this->body);
    }

    public function testOnSendsTheSkillAndTheHeaders(): void
    {
        $this->assertSame($this->result, $this->controller()->execute());
        $this->assertSame(200, $this->code);
        $this->assertSame('text/markdown; charset=utf-8', $this->headers['Content-Type']);
        $this->assertSame(FeedCache::CACHE_CONTROL, $this->headers['Cache-Control']);
        $this->assertSame(
            FeedCache::TAG_AGENT_SKILLS . ',' . Store::CACHE_TAG . ',' . StoreGroup::CACHE_TAG,
            $this->headers['X-Magento-Tags']
        );
        $this->assertSame("# guest\n", $this->body);
    }
}
