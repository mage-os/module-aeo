<?php

declare(strict_types=1);

namespace MageOS\Aeo\Plugin\Robots;

use Magento\Robots\Model\Robots;
use MageOS\Aeo\Model\Config;
use MageOS\Aeo\Model\Config\Source\AiBots;

/**
 * Adds per-user-agent AI crawler directives to robots.txt.
 *
 * Emits a "Disallow: /" group only for AI user-agents on the configured disallow list. Allowed
 * bots get no group of their own: under robots.txt group-matching semantics a crawler obeys only
 * its most specific User-agent group, so giving an allowed bot an "Allow: /" group would exempt
 * it from every rule in the store's "User-agent: *" group. Disabled by default; adds nothing
 * when disabled so the store's robots.txt is unchanged.
 *
 * The groups go before the store's content. Only the last group of a robots.txt may have no rules
 * (RFC 9309, section 2.1): after a store group with, say, only a Crawl-delay, crawlers would read
 * both as one group and apply the "Disallow: /" to the store's user-agents too.
 *
 * Also adds a Content-Signal line (contentsignals.org) to the store's first "User-agent: *" group,
 * or, when it has none, appends one with only that line. Crawlers with a group of their own follow
 * that group and do not see the signal. The contentsignals.org policy text (CC0) goes at the top of
 * the file. A robots.txt whose "User-agent: *" group already has a Content-Signal line gets neither, as a
 * second line could contradict it. Disabled by default too.
 */
class AppendAiDirectivesPlugin
{
    private const CONTENT_SIGNAL_POLICY = [
        '# As a condition of accessing this website, you agree to abide by the following content signals:',
        '#',
        '# (a)  If a content-signal = yes, you may collect content for the corresponding use.',
        '# (b)  If a content-signal = no, you may not collect content for the corresponding use.',
        '# (c)  If the website operator does not include a content signal for a corresponding use, the website operator'
            . ' neither grants nor restricts permission via content signal with respect to the corresponding use.',
        '#',
        '# The content signals and their meanings are:',
        '#',
        '# search: building a search index and providing search results (e.g., returning hyperlinks and short excerpts'
            . " from your website's contents).  Search does not include providing AI-generated search summaries.",
        '# ai-input: inputting content into one or more AI models (e.g., retrieval augmented generation, grounding, or'
            . ' other real-time taking of content for generative AI search answers).',
        '# ai-train: training or fine-tuning AI models.',
        '#',
        '# ANY RESTRICTIONS EXPRESSED VIA CONTENT SIGNALS ARE EXPRESS RESERVATIONS OF RIGHTS UNDER ARTICLE 4 OF THE'
            . ' EUROPEAN UNION DIRECTIVE 2019/790 ON COPYRIGHT AND RELATED RIGHTS IN THE DIGITAL SINGLE MARKET.',
    ];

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
     * Put the content signals policy and the AI crawler directives first, and add the content signal.
     *
     * @param Robots $subject
     * @param string|null $result
     * @return string
     */
    public function afterGetData(Robots $subject, ?string $result): string
    {
        $result = $result ?? '';
        $policy = '';
        $signalGroup = '';
        $signal = $this->buildContentSignal();
        if ($signal !== '' && !$this->hasWildcardContentSignal($result)) {
            $policy = implode("\n", self::CONTENT_SIGNAL_POLICY);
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

        $aiDirectives = $this->buildAiDirectives();
        if ($aiDirectives === '' && $policy === '') {
            return $result;
        }

        if (str_starts_with($result, "\u{FEFF}")) {
            // Crawlers skip a byte order mark only at the start of the file. Further down, it would
            // hide the store's first line from them.
            $result = substr($result, 3);
        }

        return implode("\n\n", array_filter([$policy, $aiDirectives, rtrim($result), $signalGroup])) . "\n";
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
     * Whether a "User-agent: *" group already has a Content-Signal line.
     *
     * @param string $robots
     * @return bool
     */
    private function hasWildcardContentSignal(string $robots): bool
    {
        $wildcard = false;
        $inUserAgents = false;
        foreach (explode("\n", $robots) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^user-agent[ \t]*:[ \t]*(.*)$/i', $line, $match) === 1) {
                $wildcard = ($inUserAgents && $wildcard) || $match[1] === '*';
                $inUserAgents = true;
                continue;
            }
            $inUserAgents = false;
            if ($wildcard && preg_match('/^content-signal[ \t]*:/i', $line) === 1) {
                return true;
            }
        }

        return false;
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
