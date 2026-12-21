<?php

declare (strict_types=1);
namespace Rector\Console;

use RectorPrefix202612\Entropy\Console\Output\OutputColorizer;
use RectorPrefix202612\Entropy\Console\Output\OutputPrinter;
use Rector\DependencyInjection\RectorContainerFactory;
use Rector\Exception\Configuration\InvalidConfigurationException;
final class Notifier
{
    public static function notifyNotSuitableMethodForPHP74(string $calledMethod): void
    {
        if (\PHP_VERSION_ID >= 80000) {
            return;
        }
        $message = sprintf('The "%s()" method uses named arguments. Its suitable for PHP 8.0+. In lower PHP versions, use "withSets([...])" method instead', $calledMethod);
        $outputPrinter = new OutputPrinter(new OutputColorizer());
        $outputPrinter->warning($message);
        sleep(3);
    }
    public static function notifyDeprecatedPhpSet(string $set): void
    {
        // every parallel worker loads the config again, notify only once
        if (RectorContainerFactory::isWorkerRun()) {
            return;
        }
        $message = sprintf('The per-version PHP set "%s" is deprecated and no longer contains any rules. Remove it from your config and use "withPhpSets()" with no arguments instead. ' . 'It picks only the rules safe for the PHP version in your composer.json "require.php".', $set);
        $outputPrinter = new OutputPrinter(new OutputColorizer());
        $outputPrinter->warning($message);
        // no rules are applied, give it time to be noticed
        sleep(3);
    }
    public static function notifyDeprecatedLevelSetList(): void
    {
        // every parallel worker loads the config again, notify only once
        if (RectorContainerFactory::isWorkerRun()) {
            return;
        }
        $message = 'The "LevelSetList::UP_TO_PHP_*" sets are deprecated and no longer contain any rules. ' . 'Remove them from your config and use "withPhpSets()" or "withPhpLevel()" instead.';
        $outputPrinter = new OutputPrinter(new OutputColorizer());
        $outputPrinter->warning($message);
        // no rules are applied, give it time to be noticed
        sleep(3);
    }
    public static function notifyDeprecatedNamingSet(): void
    {
        $message = 'The "naming" prepared set is deprecated, as it often causes conflicting variable and param names and removes context. ' . 'Renaming to match types belongs to a coding standard tool rather than Rector.';
        $outputPrinter = new OutputPrinter(new OutputColorizer());
        $outputPrinter->warning($message);
    }
    public static function errorWithPhpSetsNotSuitableForPHP74AndLower(): void
    {
        if (\PHP_VERSION_ID >= 80000) {
            return;
        }
        throw new InvalidConfigurationException('The "->withPhpSets()" method uses named arguments. Its suitable for PHP 8.0+. Use "->withPhpLevel()" in lower PHP versions instead.');
    }
}
