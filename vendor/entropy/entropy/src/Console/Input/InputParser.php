<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console\Input;

use RectorPrefix202612\Entropy\Attribute\RelatedTest;
use RectorPrefix202612\Entropy\Console\CommandRegistry;
use RectorPrefix202612\Entropy\Console\Contract\CommandInterface;
use RectorPrefix202612\Entropy\Console\ValueObject\CLIRequest;
use RectorPrefix202612\Entropy\Reflection\OptionNameResolver;
use RectorPrefix202612\Entropy\Reflection\ParameterOptionMarkerResolver;
use RectorPrefix202612\Entropy\Reflection\ValueOptionNameResolver;
use RectorPrefix202612\Entropy\Tests\Console\Input\InputParserTest;
use ReflectionMethod;
/**
 * @see \Entropy\Tests\Console\Input\InputParserTest
 */
final class InputParser
{
    private CommandRegistry $commandRegistry;
    public function __construct(CommandRegistry $commandRegistry)
    {
        $this->commandRegistry = $commandRegistry;
    }
    /**
     * @param array<int, mixed> $argv
     */
    public function parse(array $argv): CLIRequest
    {
        // remove script name
        array_shift($argv);
        if ($argv === []) {
            // fallback to show all commands
            return new CLIRequest(null);
        }
        // the first non-option token is the command name
        $command = null;
        if (strncmp((string) $argv[0], '-', strlen('-')) !== 0) {
            $command = array_shift($argv);
        }
        $runReflectionMethod = $this->resolveRunReflectionMethod($command);
        // which "--name" options take a value, so a flag never swallows the next token
        $valueOptionNames = $runReflectionMethod instanceof ReflectionMethod ? ValueOptionNameResolver::resolve($runReflectionMethod) : [];
        // "-c" short aliases declared via "@option $config -c"
        $shortAliases = $runReflectionMethod instanceof ReflectionMethod ? $this->resolveShortAliases($runReflectionMethod) : [];
        $args = [];
        $options = [];
        $optionsEnded = \false;
        // walk by position, as array_shift() re-indexes the whole array on every call
        $argv = array_values($argv);
        $count = count($argv);
        for ($i = 0; $i < $count; ++$i) {
            $item = $argv[$i];
            // "--" ends option parsing; everything after it is a positional argument
            if (!$optionsEnded && $item === '--') {
                $optionsEnded = \true;
                continue;
            }
            // --option or --option=value
            if (!$optionsEnded && strncmp((string) $item, '--', strlen('--')) === 0) {
                $name = ltrim((string) $item, '-');
                if (strpos($name, '=') !== \false) {
                    [$name, $value] = explode('=', $name, 2);
                } elseif (isset($valueOptionNames[$name]) && isset($argv[$i + 1]) && strncmp((string) $argv[$i + 1], '-', strlen('-')) !== 0) {
                    // only value options consume the next token; a flag never does
                    $value = $argv[++$i];
                } else {
                    $value = \true;
                }
                // flag, no value
                if ($value === \true) {
                    $options[$name] = \true;
                    continue;
                }
                // a repeatable array option collects numeric values too
                if (is_numeric($value) && !($valueOptionNames[$name] ?? \false)) {
                    $options[$name] = $value;
                    continue;
                }
                // allow a repeatable value option
                if (!isset($options[$name]) || !is_array($options[$name])) {
                    $options[$name] = [];
                }
                $options[$name][] = $value;
                continue;
            }
            // -v
            if (!$optionsEnded && strncmp((string) $item, '-', strlen('-')) === 0) {
                $name = ltrim((string) $item, '-');
                // "-c value" or "-c=value" short alias: re-read as its "--config" long form
                $shortName = explode('=', $name, 2)[0];
                if (isset($shortAliases[$shortName])) {
                    $argv[$i] = '--' . $shortAliases[$shortName] . substr($name, 1);
                    --$i;
                    continue;
                }
                // a single dash with a multi-char name is not a valid short flag (likely a missing dash: "-clear-cache"),
                // keep the raw spelling so it surfaces as an unknown option instead of silently matching a "--option"
                if (strlen($name) > 1) {
                    $options[(string) $item] = \true;
                    continue;
                }
                $options[$name] = \true;
                continue;
            }
            // positional argument
            $args[] = $item;
        }
        return new CLIRequest($command, $args, $options);
    }
    private function resolveRunReflectionMethod(?string $commandName): ?ReflectionMethod
    {
        $command = $this->resolveCommand($commandName);
        return $command instanceof CommandInterface ? new ReflectionMethod($command, 'run') : null;
    }
    /**
     * @return array<string, string> map: short alias => long option name
     */
    private function resolveShortAliases(ReflectionMethod $reflectionMethod): array
    {
        $optionNames = [];
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            $optionNames[$reflectionParameter->getName()] = OptionNameResolver::resolve($reflectionParameter);
        }
        $shortAliases = [];
        foreach (ParameterOptionMarkerResolver::resolveShortAliases($reflectionMethod) as $shortName => $paramName) {
            if (isset($optionNames[$paramName])) {
                $shortAliases[$shortName] = $optionNames[$paramName];
            }
        }
        return $shortAliases;
    }
    private function resolveCommand(?string $commandName): ?CommandInterface
    {
        if ($commandName !== null && $this->commandRegistry->has($commandName)) {
            return $this->commandRegistry->get($commandName);
        }
        // no command name (options first) or an unknown token: fall back to the default command's schema
        return $this->commandRegistry->getDefault();
    }
}
