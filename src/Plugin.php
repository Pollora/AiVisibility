<?php

declare(strict_types=1);

namespace Pollora\AiVisibility;

use Pollora\AiVisibility\Admin\SettingsPage;

/**
 * The plugin: the library wired in, plus the administration screen the library does not carry.
 */
final class Plugin
{
    public function boot(): void
    {
        // Everything a visitor or a crawler reaches: endpoints, robots.txt, cache invalidation, abilities.
        Provider::library()->register();

        // What WooCommerce says to AI agents about a store, in the llms.txt this plugin serves in its place.
        (new WooCommerceGuidance())->register();

        // Admin
        if (is_admin()) {
            $settingsPage = new SettingsPage();
            add_action('admin_menu', [$settingsPage, 'register']);
            add_action('admin_init', [$settingsPage, 'registerSettings']);
            add_action('admin_enqueue_scripts', [$settingsPage, 'enqueueAssets']);
            // handleRegenerate() checks current_user_can('manage_options') then
            // check_ajax_referer(SettingsPage::NONCE_ACTION) before acting. Not
            // declared through pollora/ajax: this plugin is standalone and has no
            // dependency on the Pollora framework.
            // nosemgrep: pollora.sec-02.manual-ajax-hook
            add_action('wp_ajax_ai_visibility_regenerate', [$settingsPage, 'handleRegenerate']);
        }
    }
}
