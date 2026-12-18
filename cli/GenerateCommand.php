<?php
/**
 * WP-CLI commands for AI Visibility.
 *
 * @package Pollora\AiVisibility
 */

declare(strict_types=1);

namespace Pollora\AiVisibility\CLI;

// Unlike the rest of the codebase, this file does something when it loads: it
// registers the command at the bottom. Reached directly, that would run outside
// WordPress.
defined('ABSPATH') || exit;

use Pollora\AiVisibility\Provider;
use Pollora\AiVisibilityCore\Artifact;

/**
 * Manage AI visibility files (llms.txt, llms-full.txt, ai.txt, identity.json).
 */
class GenerateCommand
{
    /**
     * Generate AI visibility files.
     *
     * ## OPTIONS
     *
     * <type>
     * : Which file to generate.
     * ---
     * options:
     *   - llms-txt
     *   - llms-full-txt
     *   - ai-txt
     *   - identity-json
     *   - all
     * ---
     *
     * [--dry-run]
     * : Output content to stdout without saving to disk.
     *
     * ## EXAMPLES
     *
     *     # Generate all files
     *     wp ai-visibility generate all
     *
     *     # Preview llms.txt without saving
     *     wp ai-visibility generate llms-txt --dry-run
     *
     *     # Regenerate only llms-full.txt
     *     wp ai-visibility generate llms-full-txt
     *
     * @subcommand generate
     *
     * @param  list<string>  $args
     * @param  array<string, bool|string>  $assocArgs
     */
    public function generate(array $args, array $assocArgs): void
    {
        $type = $args[0] ?? '';
        $dryRun = (bool) \WP_CLI\Utils\get_flag_value($assocArgs, 'dry-run', false);

        if ($type === 'all') {
            $this->generateAll($dryRun);

            return;
        }

        $artifact = Artifact::fromSlug($type);

        if ($artifact === null) {
            \WP_CLI::error(sprintf(
                'Unknown file type "%s". Expected one of: %s.',
                $type,
                implode(', ', Artifact::slugs()),
            ));
        }

        $library = Provider::library();
        $content = $library->generate($artifact);

        if ($dryRun) {
            \WP_CLI::log($content);

            return;
        }

        if (!$library->store()->write($artifact, $content)) {
            \WP_CLI::error(sprintf(
                'Could not write %s. Check that %s is writable.',
                $artifact->value,
                $library->uploads()->directory() ?? 'the uploads directory',
            ));
        }

        \WP_CLI::success(sprintf(
            '%s generated (%s bytes) → %s',
            $artifact->value,
            number_format(strlen($content)),
            (string) $library->uploads()->path($artifact->value),
        ));
    }

    /**
     * Show status of AI visibility files.
     *
     * ## EXAMPLES
     *
     *     wp ai-visibility status
     *
     * @subcommand status
     *
     * @param  list<string>  $args
     * @param  array<string, bool|string>  $assocArgs
     */
    public function status(array $args, array $assocArgs): void
    {
        $library = Provider::library();
        $items = [];

        foreach (Artifact::cases() as $artifact) {
            $stat = $library->store()->stat($artifact);

            $items[] = [
                'File' => $artifact->value,
                'Size' => $stat === null ? '-' : size_format($stat['size']),
                'Modified' => $stat === null ? '-' : wp_date('Y-m-d H:i:s', $stat['mtime']),
                'Status' => $stat === null ? '✗ Not generated' : '✓',
            ];
        }

        \WP_CLI\Utils\format_items('table', $items, ['File', 'Size', 'Modified', 'Status']);

        $lastGenerated = $library->lastGenerated();
        if ($lastGenerated > 0) {
            \WP_CLI::log('Last regeneration: ' . (string) wp_date('Y-m-d H:i:s', $lastGenerated));
        }

        $settings = $library->settings()->get();
        \WP_CLI::log('');
        \WP_CLI::log('Tracked post types: ' . (implode(', ', $settings['post_types']) ?: '(none)'));
        \WP_CLI::log('Posts per type limit: ' . $settings['posts_per_type']);
    }

    private function generateAll(bool $dryRun): void
    {
        if ($dryRun) {
            \WP_CLI::error('--dry-run is not supported with "all". Use a specific file type.');
        }

        \WP_CLI::log('Regenerating all AI visibility files…');

        $library = Provider::library();
        $failed = $library->regenerate();

        if ($failed !== []) {
            \WP_CLI::error(sprintf(
                'Could not write: %s. Check that %s is writable.',
                implode(', ', $failed),
                $library->uploads()->directory() ?? 'the uploads directory',
            ));
        }

        \WP_CLI::success('All files regenerated in ' . ($library->uploads()->directory() ?? '?'));
    }
}

\WP_CLI::add_command('ai-visibility', GenerateCommand::class);
