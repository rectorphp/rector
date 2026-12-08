<?php

declare (strict_types=1);
namespace RectorLaravel\Set;

/**
 * Warns once per process, as level sets include each other in a chain.
 */
final class LevelSetDeprecationNotifier
{
    private static bool $isNotified = \false;
    public static function notify(string $setFilePath): void
    {
        if (self::$isNotified) {
            return;
        }
        self::$isNotified = \true;
        fwrite(\STDERR, sprintf('%s[WARNING] The level set "%s" is deprecated. Use "->withComposerBased(laravel: true)" instead, it picks the rules by your installed package versions automatically.%s%s', \PHP_EOL, basename($setFilePath), \PHP_EOL, \PHP_EOL));
    }
}
