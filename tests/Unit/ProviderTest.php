<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibility\Provider;
use Pollora\AiVisibilityCore\AiVisibility;
use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Cache\Invalidation;

describe('the names the library stores things under', function (): void {
    // Each of these is where a site that ran 1.x keeps its settings, schedule, generated files and
    // Markdown cache. Renaming one loses the settings of every site that upgrades: the values are
    // pinned here, in full, on purpose.
    it('are the ones the plugin has always used', function (): void {
        expect(get_object_vars(Provider::names()))->toBe([
            'settingsOption' => 'ai_visibility_settings',
            'uploadDirectory' => 'ai-visibility',
            'cronHook' => 'ai_visibility_regenerate',
            'flushRewriteOption' => 'ai_visibility_flush_rewrite',
            'lastGeneratedOption' => 'ai_visibility_last_generated',
            'markdownCachePrefix' => 'ai_vis_md_',
        ]);
    });

    it('are the ones uninstall.php deletes', function (): void {
        $uninstall = (string) file_get_contents(dirname(__DIR__, 2) . '/uninstall.php');
        $names = Provider::names();

        foreach ([$names->settingsOption, $names->lastGeneratedOption, $names->flushRewriteOption] as $option) {
            expect($uninstall)->toContain("delete_option('{$option}')");
        }

        expect($uninstall)
            ->toContain("wp_clear_scheduled_hook('{$names->cronHook}')")
            ->toContain("delete_transient('{$names->markdownCachePrefix}' . (int) \$id)")
            ->toContain("'/{$names->uploadDirectory}'");
    });

    it('are the ones the deactivation hook and the settings form use', function (): void {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/ai-visibility.php');

        expect($plugin)->toContain('wp_clear_scheduled_hook(Provider::names()->cronHook)')
            ->and(Pollora\AiVisibility\Admin\Field::name('enable_robots'))
            ->toBe(Provider::names()->settingsOption . '[enable_robots]');
    });

    it('keep the Ajax action and nonce of the regenerate button', function (): void {
        expect((string) file_get_contents(dirname(__DIR__, 2) . '/src/Plugin.php'))
            ->toContain("'wp_ajax_ai_visibility_regenerate'");
    });
});

describe('the library the plugin runs', function (): void {
    it('is built once and kept', function (): void {
        expect(Provider::library())->toBeInstanceOf(AiVisibility::class)->toBe(Provider::library());
    });

    it('is built again after forget()', function (): void {
        $first = Provider::library();
        Provider::forget();

        expect(Provider::library())->not->toBe($first);
    });

    it('is configured with the legacy names', function (): void {
        expect(Provider::library()->configuration())->toEqual(Provider::names());
    });

    it('reads the settings a 1.x site stored, in the option it stored them in', function (): void {
        $this->setSettings(['enable_robots' => false, 'posts_per_type' => 12, 'post_types' => ['page']]);

        $settings = Provider::library()->settings()->get();

        expect($settings['enable_robots'])->toBeFalse()
            ->and($settings['posts_per_type'])->toBe(12)
            ->and($settings['post_types'])->toBe(['page'])
            ->and($settings['enable_llms_txt'])->toBeTrue();
    });

    it('saves the settings into that same option', function (): void {
        Provider::library()->settings()->save(['site_description' => 'A site']);

        expect($this->optionValues['ai_visibility_settings']['site_description'])->toBe('A site');
    });

    it('finds the files a 1.x site already generated, in its uploads folder', function (): void {
        $uploads = sys_get_temp_dir() . '/ai-visibility-provider-' . bin2hex(random_bytes(6));
        mkdir($uploads . '/ai-visibility', 0o777, true);
        file_put_contents($uploads . '/ai-visibility/llms.txt', 'existing');

        Functions\when('wp_upload_dir')->justReturn(['basedir' => $uploads, 'error' => false]);

        $library = Provider::library();

        expect($library->uploads()->directory())->toBe($uploads . '/ai-visibility')
            ->and($library->store()->read(Artifact::LlmsTxt))->toBe('existing')
            ->and($library->store()->stat(Artifact::LlmsTxt))->toMatchArray(['size' => 8]);

        exec('rm -rf ' . escapeshellarg($uploads));
    });

    it('reports the time of the last regeneration a 1.x site recorded', function (): void {
        $this->setOption('ai_visibility_last_generated', '1700000000');

        expect(Provider::library()->lastGenerated())->toBe(1_700_000_000);
    });

    it('asks for the rewrite flush through the option 1.x used', function (): void {
        Provider::library()->requestRewriteFlush();

        expect($this->optionValues['ai_visibility_flush_rewrite'])->toBeTrue();
    });

    it('keeps the Markdown cache under the prefix 1.x used and schedules on its cron hook', function (): void {
        $this->setSettings(['post_types' => ['post']]);

        Functions\when('wp_is_post_revision')->justReturn(false);
        Functions\when('wp_is_post_autosave')->justReturn(false);
        Functions\when('get_post_type')->justReturn('post');
        Functions\when('wp_next_scheduled')->justReturn(false);
        Functions\expect('delete_transient')->once()->with('ai_vis_md_42');
        Functions\expect('wp_schedule_single_event')
            ->once()
            ->withArgs(static fn (int $when, string $hook): bool => $hook === 'ai_visibility_regenerate');

        // The same pieces the library wires into `save_post`, built from the plugin's names.
        $library = Provider::library();
        (new Invalidation(Provider::names(), $library->settings(), $library->store(), $library->markdownCache()))
            ->scheduleRegeneration(42);
    });
});
