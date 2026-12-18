<?php

declare(strict_types=1);

namespace Pollora\AiVisibility;

use Pollora\AiVisibilityCore\AiVisibility;
use Pollora\AiVisibilityCore\Configuration;

/**
 * The library of pollora/ai-visibility-core, set up the way this plugin always ran it.
 *
 * Every name below is the one the plugin stored data under before the engine became a library:
 * the settings, the schedule, the generated files and the Markdown cache of a site that upgrades
 * stay where they were. Changing one would lose the settings of every site, so a test pins them
 * and uninstall.php, which cannot load the library, repeats them.
 */
final class Provider
{
    private static ?AiVisibility $library = null;

    private function __construct()
    {
    }

    /**
     * The library, built on first use.
     */
    public static function library(): AiVisibility
    {
        return self::$library ??= new AiVisibility(self::names());
    }

    /**
     * Forget the library built so far. Meant for tests.
     */
    public static function forget(): void
    {
        self::$library = null;
    }

    /**
     * Where this plugin stores what the library keeps.
     */
    public static function names(): Configuration
    {
        return Configuration::legacy();
    }
}
