<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibility\Plugin;
use Pollora\AiVisibility\Provider;

/**
 * has_action()/has_filter() answer with the priority, or false.
 */
function wiredTo(string $hook, string $callback): bool
{
    return has_action($hook, $callback) !== false || has_filter($hook, $callback) !== false;
}

describe('boot', function (): void {
    it('registers the library: the endpoints, robots.txt and the cache invalidation', function (): void {
        Functions\when('is_admin')->justReturn(false);
        $this->setSettings([]);

        (new Plugin())->boot();

        expect(wiredTo('init', 'Pollora\AiVisibilityCore\Endpoint\LlmsTxtEndpoint->registerRewriteRules()'))->toBeTrue()
            ->and(wiredTo('robots_txt', 'Pollora\AiVisibilityCore\RobotsTxt\AiDirectives->addDirectives()'))->toBeTrue()
            ->and(has_action('save_post', 'Pollora\AiVisibilityCore\Cache\Invalidation->scheduleRegeneration()'))->toBe(20)
            ->and(has_action(Provider::names()->cronHook, 'Pollora\AiVisibilityCore\Cache\Invalidation->regenerate()'))->not->toBeFalse()
            ->and(has_filter('redirect_canonical', 'Pollora\AiVisibilityCore\AiVisibility->preventTrailingSlash()'))->toBe(10)
            ->and(has_action('init', 'Pollora\AiVisibilityCore\AiVisibility->maybeFlushRewrites()'))->toBe(99);
    });

    it('honours the settings stored by the site', function (): void {
        Functions\when('is_admin')->justReturn(false);
        $this->setSettings(['enable_llms_txt' => false, 'enable_robots' => false]);

        (new Plugin())->boot();

        expect(wiredTo('init', 'Pollora\AiVisibilityCore\Endpoint\LlmsTxtEndpoint->registerRewriteRules()'))->toBeFalse()
            ->and(wiredTo('robots_txt', 'Pollora\AiVisibilityCore\RobotsTxt\AiDirectives->addDirectives()'))->toBeFalse();
    });

    it('registers the administration screen only inside wp-admin', function (bool $isAdmin): void {
        Functions\when('is_admin')->justReturn($isAdmin);
        $this->setSettings([]);

        (new Plugin())->boot();

        expect(wiredTo('admin_menu', 'Pollora\AiVisibility\Admin\SettingsPage->register()'))->toBe($isAdmin)
            ->and(wiredTo('admin_init', 'Pollora\AiVisibility\Admin\SettingsPage->registerSettings()'))->toBe($isAdmin)
            ->and(wiredTo('admin_enqueue_scripts', 'Pollora\AiVisibility\Admin\SettingsPage->enqueueAssets()'))->toBe($isAdmin)
            ->and(wiredTo('wp_ajax_ai_visibility_regenerate', 'Pollora\AiVisibility\Admin\SettingsPage->handleRegenerate()'))->toBe($isAdmin);
    })->with([true, false]);

    it('registers the library once, however many times the plugin boots', function (): void {
        Functions\when('is_admin')->justReturn(false);
        $this->setSettings([]);

        (new Plugin())->boot();
        (new Plugin())->boot();

        expect(has_action('save_post', 'Pollora\AiVisibilityCore\Cache\Invalidation->scheduleRegeneration()'))->toBe(20);
    });
});
