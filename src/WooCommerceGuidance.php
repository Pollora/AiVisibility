<?php

declare(strict_types=1);

namespace Pollora\AiVisibility;

use Pollora\AiVisibilityCore\Artifact;

/**
 * Adds to llms.txt what WooCommerce tells AI agents about a store.
 *
 * Since 11.4, WooCommerce serves an llms.txt of its own when nothing else does. This plugin
 * answers first, so without this class a store loses that text: its public APIs and its policy
 * pages. WooCommerce's readiness check also looks for it word for word in the file, whoever serves
 * it, hence a copy rather than a rewrite.
 *
 * The text comes from an internal class of WooCommerce, the only place that gives it. It can change
 * without notice, so anything unexpected leaves the file as it was.
 */
final class WooCommerceGuidance
{
    /**
     * Where the state of the store the file was last built from is kept.
     */
    public const string STATE_OPTION = 'ai_visibility_store_state';

    private const string PROVIDER = 'Automattic\WooCommerce\Internal\LlmsTxt\LlmsTxt';

    /**
     * Options that change what WooCommerce says: its version, the policy pages, whether the store is open, the UCP endpoints.
     */
    private const array SOURCES = [
        'woocommerce_version',
        'woocommerce_terms_page_id',
        'woocommerce_refund_returns_page_id',
        'wp_page_for_privacy_policy',
        'woocommerce_coming_soon',
        'woocommerce_feature_ucp_enabled',
    ];

    /**
     * Attach the hooks. Harmless on a site without WooCommerce.
     */
    public function register(): void
    {
        // Before the filters of the site, which are documented as receiving the complete file.
        add_filter('ai_visibility_llms_txt', [$this, 'append'], 5);
        add_action('admin_init', [$this, 'refreshWhenStoreChanges']);

        // A setting changed by WP-CLI, the REST API or a task, with no admin page in between.
        foreach (self::SOURCES as $option) {
            add_action("add_option_{$option}", [$this, 'forget']);
            add_action("update_option_{$option}", [$this, 'forget']);
        }
    }

    /**
     * Add the text at the end of the file, once.
     */
    public function append(string $contents): string
    {
        $section = $this->section();

        if ($section === '' || str_contains($contents, $section)) {
            return $contents;
        }

        return rtrim($contents) . "\n\n" . $section . "\n";
    }

    /**
     * Drop the stored llms.txt, for the library to build it again on the next visit.
     */
    public function forget(): void
    {
        $path = Provider::library()->uploads()->path(Artifact::LlmsTxt->value);

        if ($path !== null && is_file($path)) {
            wp_delete_file($path);
        }
    }

    /**
     * Drop the stored llms.txt when what WooCommerce says may have changed.
     *
     * The library builds it again on the next visit, in the language of the site. Built here, it
     * would take the language of whoever is in the admin.
     *
     * The file is stored on disk and otherwise rebuilt when content is saved, which none of these
     * changes is. Settings are caught as they are saved; this comparison on admin pages covers the
     * rest, updates and activation of either plugin included.
     */
    public function refreshWhenStoreChanges(): void
    {
        $state = $this->state();

        if ($state === get_option(self::STATE_OPTION, '')) {
            return;
        }

        $this->forget();

        update_option(self::STATE_OPTION, $state);
    }

    /**
     * What WooCommerce would say, or an empty string when it says nothing.
     */
    private function section(): string
    {
        // A store that is not open yet has nothing to announce.
        if (!self::hasStore() || get_option('woocommerce_coming_soon') === 'yes') {
            return '';
        }

        try {
            $status = $this->status();
        } catch (\Throwable) {
            return '';
        }

        $section = is_array($status) ? ($status['section'] ?? '') : '';

        return is_string($section) ? trim(str_replace("\r\n", "\n", $section)) : '';
    }

    /**
     * Ask WooCommerce. Every step is checked: nothing here is promised to stay.
     */
    private function status(): mixed
    {
        $container = function_exists('wc_get_container') ? wc_get_container() : null;

        if (!class_exists(self::PROVIDER) || !is_object($container) || !method_exists($container, 'get')) {
            return null;
        }

        $provider = $container->get(self::PROVIDER);

        return is_object($provider) && method_exists($provider, 'get_status') ? $provider->get_status() : null;
    }

    /**
     * A digest of what the text depends on, empty without WooCommerce.
     */
    private function state(): string
    {
        if (!self::hasStore()) {
            return '';
        }

        return md5((string) wp_json_encode([
            VERSION,
            // The text mentions the MCP server of the store when this plugin runs.
            class_exists('WP\MCP\Core\McpAdapter'),
            array_map(static fn (string $option): mixed => get_option($option), self::SOURCES),
        ]));
    }

    /**
     * Whether WooCommerce is active.
     */
    private static function hasStore(): bool
    {
        return class_exists('WooCommerce', false);
    }
}
