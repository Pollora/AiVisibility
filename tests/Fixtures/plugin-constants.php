<?php
/**
 * The namespaced constants ai-visibility.php declares.
 *
 * The plugin file itself cannot be loaded in unit tests: it registers hooks at
 * file scope, before Brain Monkey is up. DistributionTest asserts these values
 * still match the ones in ai-visibility.php, so the duplication cannot drift.
 *
 * @package Pollora\AiVisibility
 */

declare(strict_types=1);

namespace Pollora\AiVisibility;

defined(__NAMESPACE__ . '\VERSION') || define(__NAMESPACE__ . '\VERSION', '2.0.0');
defined(__NAMESPACE__ . '\PLUGIN_FILE') || define(__NAMESPACE__ . '\PLUGIN_FILE', dirname(__DIR__, 2) . '/ai-visibility.php');
defined(__NAMESPACE__ . '\PLUGIN_DIR') || define(__NAMESPACE__ . '\PLUGIN_DIR', dirname(__DIR__, 2));
