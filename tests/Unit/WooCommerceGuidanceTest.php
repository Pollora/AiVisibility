<?php

declare(strict_types=1);

use Automattic\WooCommerce\Internal\LlmsTxt\LlmsTxt;
use Brain\Monkey\Functions;
use Pollora\AiVisibility\Plugin;
use Pollora\AiVisibility\WooCommerceGuidance;

require_once __DIR__ . '/../Fixtures/woocommerce.php';

const STORE_SECTION = "## Agentic capabilities\n\n- [WooCommerce Store API](https://example.test/wp-json/wc/store/v1): Browse products.\n\n## Policies\n\n- [Privacy policy](https://example.test/privacy)\n";

/**
 * A container that gives one service, whatever it is asked for.
 */
function storeContainer(mixed $service): object
{
    return new class ($service) {
        public function __construct(private readonly mixed $service)
        {
        }

        public function get(string $id): mixed
        {
            return $this->service;
        }
    };
}

/**
 * A store whose WooCommerce answers with this status.
 */
function storeSays(mixed $status): void
{
    Functions\when('wc_get_container')->justReturn(storeContainer(new LlmsTxt($status)));
}

describe('what is added to llms.txt', function (): void {
    it('is the text of WooCommerce, word for word, at the end', function (): void {
        storeSays(['status' => 'unknown', 'section' => STORE_SECTION]);

        expect((new WooCommerceGuidance())->append("# Shop\n\n- [Page](https://example.test/page.md)\n"))
            ->toBe("# Shop\n\n- [Page](https://example.test/page.md)\n\n" . STORE_SECTION);
    });

    it('matches what the readiness check looks for, whatever the line endings', function (): void {
        storeSays(['status' => 'unknown', 'section' => str_replace("\n", "\r\n", STORE_SECTION)]);

        expect((new WooCommerceGuidance())->append('# Shop'))->toContain(trim(STORE_SECTION));
    });

    it('is not added twice', function (): void {
        storeSays(['status' => 'unknown', 'section' => STORE_SECTION]);
        $guidance = new WooCommerceGuidance();
        $once = $guidance->append('# Shop');

        expect($guidance->append($once))->toBe($once);
    });

    it('is nothing while the store is not open', function (): void {
        storeSays(['status' => 'unknown', 'section' => STORE_SECTION]);
        $this->setOption('woocommerce_coming_soon', 'yes');

        expect((new WooCommerceGuidance())->append('# Shop'))->toBe('# Shop');
    });

    it('is nothing when WooCommerce says nothing, or something unexpected', function (mixed $status): void {
        storeSays($status);

        expect((new WooCommerceGuidance())->append("# Shop\n"))->toBe("# Shop\n");
    })->with([
        'turned off' => [['status' => 'disabled', 'section' => '']],
        'blank' => [['status' => 'unknown', 'section' => " \n"]],
        'no section' => [['status' => 'unknown']],
        'not a text' => [['section' => ['a']]],
        'not an array' => ['section'],
        'nothing' => [null],
        'an error' => [new RuntimeException('Broken.')],
    ]);

    it('is nothing when the container has changed', function (mixed $container): void {
        Functions\when('wc_get_container')->justReturn($container);

        expect((new WooCommerceGuidance())->append('# Shop'))->toBe('# Shop');
    })->with([
        'gone' => [null],
        'without get()' => [new stdClass()],
        'without the service' => [storeContainer(null)],
        'with another service' => [storeContainer(new stdClass())],
    ]);
});

describe('dropping an outdated file', function (): void {
    beforeEach(function (): void {
        $this->uploads = sys_get_temp_dir() . '/ai-visibility-store-' . bin2hex(random_bytes(6));
        $this->file = $this->uploads . '/ai-visibility/llms.txt';
        mkdir(dirname($this->file), 0o777, true);
        file_put_contents($this->file, 'stale');

        Functions\when('wp_upload_dir')->justReturn(['basedir' => $this->uploads, 'error' => false]);
        Functions\when('wp_delete_file')->alias(static fn (string $path): bool => unlink($path));

        $this->guidance = new WooCommerceGuidance();
    });

    afterEach(function (): void {
        exec('rm -rf ' . escapeshellarg($this->uploads));
    });

    it('happens once when the plugin meets a store', function (): void {
        $this->guidance->refreshWhenStoreChanges();

        expect(is_file($this->file))->toBeFalse();

        file_put_contents($this->file, 'untouched');
        $this->guidance->refreshWhenStoreChanges();

        expect(file_get_contents($this->file))->toBe('untouched');
    });

    it('happens when something the text depends on changes', function (string $option): void {
        $this->guidance->refreshWhenStoreChanges();
        file_put_contents($this->file, 'stale');

        $this->setOption($option, 'changed');
        $this->guidance->refreshWhenStoreChanges();

        expect(is_file($this->file))->toBeFalse();
    })->with([
        'woocommerce_version',
        'woocommerce_terms_page_id',
        'woocommerce_refund_returns_page_id',
        'wp_page_for_privacy_policy',
        'woocommerce_coming_soon',
        'woocommerce_feature_ucp_enabled',
    ]);

    it('happens as soon as a setting is saved, without waiting for an admin page', function (): void {
        $this->guidance->register();

        expect(has_action('update_option_woocommerce_coming_soon', 'Pollora\AiVisibility\WooCommerceGuidance->forget()'))->not->toBeFalse()
            ->and(has_action('add_option_woocommerce_coming_soon', 'Pollora\AiVisibility\WooCommerceGuidance->forget()'))->not->toBeFalse();

        $this->guidance->forget();

        expect(is_file($this->file))->toBeFalse();
    });

    it('remembers the store even when there is no file yet', function (): void {
        unlink($this->file);

        $this->guidance->refreshWhenStoreChanges();

        expect($this->optionValues[WooCommerceGuidance::STATE_OPTION])->not->toBe('');
    });
});

it('is wired in before the filters of the site', function (): void {
    Functions\when('is_admin')->justReturn(false);
    $this->setSettings([]);

    (new Plugin())->boot();

    expect(has_filter('ai_visibility_llms_txt', 'Pollora\AiVisibility\WooCommerceGuidance->append()'))->toBe(5)
        ->and(has_action('admin_init', 'Pollora\AiVisibility\WooCommerceGuidance->refreshWhenStoreChanges()'))->not->toBeFalse();
});
