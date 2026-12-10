<?php

declare(strict_types=1);

namespace MageOS\Aeo\Plugin\Robots;

use Magento\Robots\Model\Robots;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Config\Source\AiBots;

/**
 * Appends per-user-agent AI crawler directives to robots.txt.
 *
 * Emits a "Disallow: /" group only for AI user-agents on the configured disallow list. Allowed
 * bots get no group of their own: under robots.txt group-matching semantics a crawler obeys only
 * its most specific User-agent group, so giving an allowed bot an "Allow: /" group would exempt
 * it from every rule in the store's "User-agent: *" group. Disabled by default; appends nothing
 * when disabled so the store's robots.txt is unchanged.
 *
 * Also adds a Content-Signal line (contentsignals.org) to the store's first "User-agent: *" group,
 * or, when it has none, appends one with only that line. Crawlers with a group of their own follow
 * that group and do not see the signal. Disabled by default too.
 */
class AppendAiDirectivesPlugin
{
    /**
     * @param Config $aeoConfig
     * @param AiBots $aiBots
     */
    public function __construct(
        private readonly Config $aeoConfig,
        private readonly AiBots $aiBots
    ) {
    }

    /**
     * Append AI crawler directives after the standard robots.txt content.
     *
     * @param Robots $subject
     * @param string|null $result
     * @return string
     */
    public function afterGetData(Robots $subject, ?string $result): string
    {
        $result = $result ?? '';
        $signalGroup = '';
        $signal = $this->buildContentSignal();
        if ($signal !== '') {
            $withSignal = $this->addToWildcardGroup($result, $signal);
            if ($withSignal === null) {
                $signalGroup = implode("\n", [
                    '# Content signals (managed by MageOS_Aeo), see https://contentsignals.org/',
                    'User-agent: *',
                    $signal,
                ]);
            } else {
                $result = $withSignal;
            }
        }

        $blocks = array_filter([$this->buildAiDirectives(), $signalGroup]);
        if ($blocks === []) {
            return $result;
        }

        return rtrim($result) . "\n\n" . implode("\n\n", $blocks) . "\n";
    }

    /**
     * Build the AI crawler directive block, or an empty string when disabled or nothing is disallowed.
     *
     * @return string
     */
    public function buildAiDirectives(): string
    {
        if (!$this->aeoConfig->isAiRobotsEnabled()) {
            return '';
        }

        $disallowed = $this->aeoConfig->getAiDisallowedBots();

        $blocks = ['# AI crawlers (managed by MageOS_Aeo)'];
        foreach ($this->aiBots->toOptionArray() as $option) {
            $bot = (string) $option['value'];
            if (!\in_array($bot, $disallowed, true)) {
                // Allowed bots fall through to the store's User-agent: * group.
                continue;
            }
            $blocks[] = "User-agent: {$bot}";
            $blocks[] = 'Disallow: /';
            $blocks[] = '';
        }

        if (\count($blocks) === 1) {
            return '';
        }

        return trim(implode("\n", $blocks));
    }

    /**
     * Build the Content-Signal line, or an empty string when disabled or no signal is set.
     *
     * @return string
     */
    public function buildContentSignal(): string
    {
        if (!$this->aeoConfig->isContentSignalEnabled()) {
            return '';
        }

        $signals = [];
        foreach ($this->aeoConfig->getContentSignals() as $signal => $value) {
            $signals[] = "{$signal}={$value}";
        }

        return $signals === [] ? '' : 'Content-Signal: ' . implode(', ', $signals);
    }

    /**
     * Add the line after the User-agent lines of the first "User-agent: *" group, or null without one.
     *
     * @param string $robots
     * @param string $line
     * @return string|null
     */
    private function addToWildcardGroup(string $robots, string $line): ?string
    {
        $result = preg_replace_callback(
            '/^[ \t]*user-agent[ \t]*:[ \t]*\*[ \t]*\r?$(?:\n[ \t]*user-agent[ \t]*:[^\n]*)*/im',
            static fn (array $match): string => $match[0] . "\n" . $line
                . (str_ends_with($match[0], "\r") ? "\r" : ''),
            $robots,
            1,
            $count
        );

        return $count === 1 ? $result : null;
    }
}
