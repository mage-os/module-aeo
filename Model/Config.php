<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Settings of the answer-engine documents: /llms.txt, /llms-full.txt and /llms.jsonl, where their
 * pre-generated files are stored, the AI crawler directives and content signals appended to
 * robots.txt, and the API catalog at /.well-known/api-catalog.
 *
 * The rest of the SEO settings are MageOS_Seo's Model\Config's; the locale the llms documents show is
 * read there (Config::getLocaleCode()).
 */
class Config
{
    public const XML_LLMS_ENABLED         = 'mageos_aeo/llms_txt/enabled';
    public const XML_LLMS_FULL_ENABLED    = 'mageos_aeo/llms_txt/full_enabled';
    public const XML_LLMS_JSONL_ENABLED   = 'mageos_aeo/llms_txt/jsonl_enabled';
    public const XML_LLMS_FAQ_GROUPS      = 'mageos_aeo/llms_txt/faq_groups';
    public const XML_LLMS_POLICY_PAGES    = 'mageos_aeo/llms_txt/policy_pages';
    public const XML_LLMS_EXCLUDE_NOINDEX = 'mageos_aeo/llms_txt/exclude_noindex';
    public const XML_FEEDS_STORAGE_DIR    = 'mageos_aeo/feeds/storage_dir';
    public const XML_AI_ROBOTS_ENABLED    = 'mageos_aeo/ai_robots/enabled';
    public const XML_AI_ROBOTS_DISALLOWED = 'mageos_aeo/ai_robots/disallowed';
    public const XML_CONTENT_SIGNAL_ENABLED  = 'mageos_aeo/ai_robots/content_signal_enabled';
    public const XML_CONTENT_SIGNAL_SEARCH   = 'mageos_aeo/ai_robots/content_signal_search';
    public const XML_CONTENT_SIGNAL_AI_INPUT = 'mageos_aeo/ai_robots/content_signal_ai_input';
    public const XML_CONTENT_SIGNAL_AI_TRAIN = 'mageos_aeo/ai_robots/content_signal_ai_train';
    public const XML_API_CATALOG_ENABLED     = 'mageos_aeo/api_catalog/enabled';
    /** Read by the layout's ifconfig (view/frontend/layout/default.xml), which is the switch. */
    public const XML_WEBMCP_ENABLED       = 'mageos_aeo/webmcp/enabled';
    public const XML_WEBMCP_TRIAL_TOKENS  = 'mageos_aeo/webmcp/origin_trial_tokens';

    /**
     * The content signals, in the order robots.txt lists them, by the setting each is read from.
     */
    private const CONTENT_SIGNALS = [
        'search'   => self::XML_CONTENT_SIGNAL_SEARCH,
        'ai-input' => self::XML_CONTENT_SIGNAL_AI_INPUT,
        'ai-train' => self::XML_CONTENT_SIGNAL_AI_TRAIN,
    ];

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Check if the llms.txt endpoint is enabled.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isLlmsTxtEnabled(int|string|null $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_LLMS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if the llms-full.txt endpoint is enabled.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isLlmsFullTxtEnabled(int|string|null $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_LLMS_FULL_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if the /llms.jsonl product catalog endpoint is enabled.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isLlmsJsonlEnabled(int|string|null $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_LLMS_JSONL_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if /.well-known/api-catalog and the home page Link header are published.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isApiCatalogEnabled(int|string|null $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_API_CATALOG_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Whether products and categories whose pages are NOINDEX are left out of the llms documents.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isNoindexExcluded(int|string|null $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_LLMS_EXCLUDE_NOINDEX,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Return the FAQ groups whose questions go into /llms.txt and /llms-full.txt, in order.
     *
     * None selected is an empty list: the documents then carry no FAQ section.
     *
     * @param int $storeId
     * @return string[]
     */
    public function getLlmsFaqGroups(int $storeId): array
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::XML_LLMS_FAQ_GROUPS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $group): bool => $group !== ''
        ));
    }

    /**
     * Return the CMS pages listed under Policies in /llms.txt and /llms-full.txt, in order.
     *
     * Each is a value of core's CMS page source: the page identifier, with `|ID` added when another
     * page has the same one. None selected is an empty list.
     *
     * @param int $storeId
     * @return string[]
     */
    public function getLlmsPolicyPages(int $storeId): array
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::XML_LLMS_POLICY_PAGES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $page): bool => $page !== ''
        ));
    }

    /**
     * Absolute directory for pre-generated feed files, or '' for the default (var/mageos_aeo).
     *
     * Scaled deployments point this at a mount shared between the web hosts and the
     * host running cron/queue consumers; var/ is host-local on multi-server setups.
     *
     * @return string
     */
    public function getFeedStorageDir(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_FEEDS_STORAGE_DIR));
    }

    /**
     * Check if AI-crawler directives are appended to robots.txt.
     *
     * @return bool
     */
    public function isAiRobotsEnabled(): bool
    {
        return (bool) $this->scopeConfig->getValue(self::XML_AI_ROBOTS_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Return the AI user-agents to disallow in robots.txt.
     *
     * @return string[]
     */
    public function getAiDisallowedBots(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_AI_ROBOTS_DISALLOWED, ScopeInterface::SCOPE_STORE);
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /**
     * Check if a Content-Signal line is appended to robots.txt.
     *
     * @return bool
     */
    public function isContentSignalEnabled(): bool
    {
        return (bool) $this->scopeConfig->getValue(self::XML_CONTENT_SIGNAL_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Return the content signals that are set, as signal => "yes" or "no".
     *
     * @return array<string,string>
     */
    public function getContentSignals(): array
    {
        $signals = [];
        foreach (self::CONTENT_SIGNALS as $signal => $path) {
            $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
            if ($value === 'yes' || $value === 'no') {
                $signals[$signal] = $value;
            }
        }

        return $signals;
    }

    /**
     * Return the browser Origin Trial tokens the storefront sends, in order and without repeats.
     *
     * One token per line. A line that isn't a token (a token is base64, so only letters, digits,
     * "+", "/" and "=") is skipped rather than sent, as the browser would reject it anyway.
     *
     * @param int|string|null $storeId
     * @return string[]
     */
    public function getWebMcpOriginTrialTokens(int|string|null $storeId = null): array
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::XML_WEBMCP_TRIAL_TOKENS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        $tokens = array_filter(
            array_map('trim', preg_split('/\R/', $raw) ?: []),
            static fn (string $token): bool => preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $token) === 1
        );

        return array_values(array_unique($tokens));
    }
}
