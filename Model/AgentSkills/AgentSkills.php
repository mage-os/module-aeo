<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model\AgentSkills;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use MageOS\Aeo\Model\Config;
use MageOS\Seo\Api\StorefrontSettingsInterface;

/**
 * Renders the agent skills and the discovery index; each digest is the sha256 of the exact bytes served.
 */
class AgentSkills
{
    public const NAMES = ['catalog-search', 'product-details', 'guest-checkout', 'store-information'];

    public const SCHEMA = 'https://schemas.agentskills.io/discovery/0.2.0/schema.json';

    public const INDEX_PATH = '.well-known/agent-skills/index.json';

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * @param Reader $moduleDirReader
     * @param File $file
     * @param ModuleManager $moduleManager
     * @param Config $aeoConfig
     * @param ScopeConfigInterface $scopeConfig
     * @param StorefrontSettingsInterface $storefrontSettings
     */
    public function __construct(
        private readonly Reader $moduleDirReader,
        private readonly File $file,
        private readonly ModuleManager $moduleManager,
        private readonly Config $aeoConfig,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StorefrontSettingsInterface $storefrontSettings
    ) {
    }

    /**
     * Public path of one skill document.
     *
     * @param string $name
     * @return string
     */
    public function skillPath(string $name): string
    {
        return '.well-known/agent-skills/' . $name . '/SKILL.md';
    }

    /**
     * The skill names this store view serves.
     *
     * GraphQL on: all four, without guest-checkout when the store does not allow guest checkout.
     * Off: store-information, and only when it has a page line.
     *
     * @param Store $store
     * @return string[]
     */
    public function served(Store $store): array
    {
        if ($this->moduleManager->isEnabled('Magento_GraphQl')) {
            return $this->guestCheckoutAllowed($store)
                ? self::NAMES
                : array_values(array_diff(self::NAMES, ['guest-checkout']));
        }
        if ($this->storePageLines($store) !== '') {
            return ['store-information'];
        }

        return [];
    }

    /**
     * The skill document for this store, or null when that name is not served.
     *
     * @param Store $store
     * @param string $name
     * @return string|null
     */
    public function skill(Store $store, string $name): ?string
    {
        if (!$this->isServed($store, $name)) {
            return null;
        }
        $template = $this->template($name);
        if ($template === null) {
            return null;
        }

        return $this->render($store, $template);
    }

    /**
     * The skill's description, the same text the frontmatter serves, or null when the skill is not served.
     *
     * @param Store $store
     * @param string $name
     * @return string|null
     */
    public function description(Store $store, string $name): ?string
    {
        if (!$this->isServed($store, $name)) {
            return null;
        }
        $text = $this->quotedDescription($this->template($name));
        if ($text === null) {
            return null;
        }

        return $this->replacePlain($store, $text);
    }

    /**
     * The discovery index, or null when nothing is served.
     *
     * @param Store $store
     * @return string|null
     */
    public function index(Store $store): ?string
    {
        $names = $this->served($store);
        if ($names === []) {
            return null;
        }

        $skills = [];
        foreach ($names as $name) {
            $body = $this->skill($store, $name);
            if ($body === null) {
                continue;
            }
            $skills[] = [
                'name' => $name,
                'type' => 'skill-md',
                'description' => $this->description($store, $name),
                'url' => $store->getBaseUrl() . $this->skillPath($name),
                'digest' => 'sha256:' . hash('sha256', $body),
            ];
        }

        return json_encode(
            ['$schema' => self::SCHEMA, 'skills' => $skills],
            self::JSON_FLAGS | JSON_PRETTY_PRINT
        );
    }

    /**
     * The template, or null when the name is not one of the skills.
     *
     * @param string $name
     * @return string|null
     */
    private function template(string $name): ?string
    {
        if (!\in_array($name, self::NAMES, true)) {
            return null;
        }

        $path = $this->moduleDirReader->getModuleDir('', 'MageOS_Aeo') . '/agent-skills/' . $name . '/SKILL.md';

        return $this->file->fileGetContents($path);
    }

    /**
     * Fill the template for this store.
     *
     * @param Store $store
     * @param string $template
     * @return string
     */
    private function render(Store $store, string $template): string
    {
        $text = $this->quotedDescription($template);
        if ($text !== null) {
            $encoded = json_encode($this->replacePlain($store, $text), self::JSON_FLAGS);
            $template = str_replace(
                'description: "' . $text . '"',
                'description: ' . $encoded,
                $template
            );
        }

        return $this->applyGraphqlBlocks(
            $this->replaceStorePages($store, $this->replacePlain($store, $template)),
            $this->moduleManager->isEnabled('Magento_GraphQl')
        );
    }

    /**
     * Whether this name is one this store view serves.
     *
     * @param Store $store
     * @param string $name
     * @return bool
     */
    private function isServed(Store $store, string $name): bool
    {
        return \in_array($name, self::NAMES, true) && \in_array($name, $this->served($store), true);
    }

    /**
     * Keep the GraphQL blocks when that module is on, and drop them when it is off.
     *
     * The marker lines themselves never reach the output.
     *
     * @param string $template
     * @param bool $graphqlOn
     * @return string
     */
    private function applyGraphqlBlocks(string $template, bool $graphqlOn): string
    {
        $replaced = preg_replace_callback(
            '/<!-- graphql -->\r?\n(.*?)<!-- \/graphql -->\r?\n?/s',
            static fn (array $match): string => $graphqlOn ? $match[1] : '',
            $template
        );

        return $replaced ?? $template;
    }

    /**
     * The description between the frontmatter quotes, before store values are filled in.
     *
     * @param string|null $template
     * @return string|null
     */
    private function quotedDescription(?string $template): ?string
    {
        if ($template === null) {
            return null;
        }

        $prefix = 'description: "';
        foreach (explode("\n", $template) as $line) {
            if (str_starts_with($line, $prefix)) {
                return substr($line, \strlen($prefix), -1);
            }
        }

        return null;
    }

    /**
     * Store name, base URL, GraphQL URL and store code.
     *
     * @param Store $store
     * @param string $text
     * @return string
     */
    private function replacePlain(Store $store, string $text): string
    {
        return strtr($text, [
            '{{store_name}}' => $store->getFrontendName(),
            '{{base_url}}' => $store->getBaseUrl(),
            '{{graphql_url}}' => $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true) . 'graphql',
            '{{store_code}}' => $store->getCode(),
        ]);
    }

    /**
     * The optional page lines. None leaves no extra blank line.
     *
     * @param Store $store
     * @param string $template
     * @return string
     */
    private function replaceStorePages(Store $store, string $template): string
    {
        if (!str_contains($template, '{{store_pages}}')) {
            return $template;
        }

        return str_replace("{{store_pages}}\n", $this->storePageLines($store), $template);
    }

    /**
     * Lines for llms.txt, the returns policy and the contact form, each ending in a newline.
     *
     * @param Store $store
     * @return string
     */
    private function storePageLines(Store $store): string
    {
        $lines = [];
        $baseUrl = $store->getBaseUrl();
        $storeId = (int) $store->getId();
        if ($this->aeoConfig->isLlmsTxtEnabled($storeId)) {
            $lines[] = '- Store overview, categories and policies: ' . $baseUrl . "llms.txt\n";
        }
        $returnUrl = $this->storefrontSettings->getReturnPolicyUrl($storeId);
        if ($returnUrl !== null) {
            $lines[] = '- Returns policy: ' . $returnUrl . "\n";
        }
        if ($this->moduleManager->isEnabled('Magento_Contact') && $this->contactEnabled($store)) {
            $lines[] = '- Contact form: ' . $baseUrl . "contact\n";
        }

        return implode('', $lines);
    }

    /**
     * Whether the contact form is enabled for this store.
     *
     * @param Store $store
     * @return bool
     */
    private function contactEnabled(Store $store): bool
    {
        return $this->scopeConfig->getValue(
            'contact/contact/enabled',
            ScopeInterface::SCOPE_STORE,
            $store->getId()
        ) === '1';
    }

    /**
     * Whether the store allows guest checkout.
     *
     * @param Store $store
     * @return bool
     */
    private function guestCheckoutAllowed(Store $store): bool
    {
        return $this->scopeConfig->isSetFlag(
            'checkout/options/guest_checkout',
            ScopeInterface::SCOPE_STORE,
            $store->getId()
        );
    }
}
