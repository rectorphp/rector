<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console;

use RectorPrefix202612\Entropy\Console\Contract\AliasedCommandInterface;
use RectorPrefix202612\Entropy\Console\Contract\CommandInterface;
use RectorPrefix202612\Entropy\Console\Contract\DefaultCommandInterface;
use RectorPrefix202612\Entropy\Console\Contract\HiddenCommandInterface;
use RectorPrefix202612\Entropy\Console\Exception\InvalidCommandException;
use RectorPrefix202612\Entropy\Utils\FuzzyMatcher;
use RectorPrefix202612\Entropy\Validation\Assert;
final class CommandRegistry
{
    /**
     * @var CommandInterface[]
     */
    private array $commands;
    /**
     * @param CommandInterface[] $commands
     */
    public function __construct(array $commands)
    {
        $this->commands = $commands;
        if ($commands === []) {
            throw new InvalidCommandException('Register at least one command, so application can run');
        }
        Assert::allIsInstanceOf($commands, CommandInterface::class);
        $existingNames = [];
        foreach ($commands as $command) {
            $names = $command instanceof AliasedCommandInterface ? array_merge([$command->getName()], $command->getAliases()) : [$command->getName()];
            // make sure the commandName and aliases are registered just once
            foreach ($names as $name) {
                if (in_array($name, $existingNames, \true)) {
                    throw new InvalidCommandException(sprintf('Duplicate command commandName: "%s"', $name));
                }
                $existingNames[] = $name;
            }
            $this->validateCommand($command);
        }
    }
    public function getCommandNameMaxLength(): int
    {
        $maxCommandNameLength = 0;
        foreach ($this->commands as $command) {
            $maxCommandNameLength = max($maxCommandNameLength, strlen($command->getName()));
        }
        return $maxCommandNameLength;
    }
    /**
     * @api used in tests and by applications inspecting registered commands
     *
     * @return CommandInterface[]
     */
    public function all(): array
    {
        return $this->commands;
    }
    /**
     * Commands that should be listed in help output (hidden ones are excluded).
     *
     * @return CommandInterface[]
     */
    public function getVisible(): array
    {
        return array_values(array_filter($this->commands, static fn(CommandInterface $command): bool => !$command instanceof HiddenCommandInterface));
    }
    public function getDefault(): ?CommandInterface
    {
        foreach ($this->commands as $command) {
            if ($command instanceof DefaultCommandInterface) {
                return $command;
            }
        }
        return null;
    }
    public function has(string $commandName): bool
    {
        return $this->matchCommandName($commandName) !== null;
    }
    public function get(string $commandName): CommandInterface
    {
        $matchedCommandName = $this->matchCommandName($commandName);
        foreach ($this->commands as $command) {
            if ($command->getName() === $matchedCommandName) {
                return $command;
            }
        }
        throw new InvalidCommandException(sprintf('Command not found: "%s". Try one of "%s"', $commandName, implode('", "', $this->getCommandsNames())));
    }
    /**
     * With a default command, only exact names match, so e.g. a "composer" path is not taken for "composer-based"
     */
    private function matchCommandName(string $commandName): ?string
    {
        $commandName = $this->resolveAlias($commandName);
        if (in_array($commandName, $this->getCommandsNames(), \true)) {
            return $commandName;
        }
        if ($this->getDefault() instanceof CommandInterface) {
            return null;
        }
        return FuzzyMatcher::match($commandName, $this->getCommandsNames());
    }
    private function resolveAlias(string $commandName): string
    {
        foreach ($this->commands as $command) {
            if ($command instanceof AliasedCommandInterface && in_array($commandName, $command->getAliases(), \true)) {
                return $command->getName();
            }
        }
        return $commandName;
    }
    private function validateCommand(CommandInterface $command): void
    {
        $name = $command->getName();
        if ($name === '') {
            throw new InvalidCommandException('Command commandName cannot be empty');
        }
        if ($command->getDescription() === '') {
            throw new InvalidCommandException('Command description cannot be empty');
        }
        if (!is_callable([$command, 'run'])) {
            throw new InvalidCommandException(sprintf('Command "%s" must have a public "run()" method', $name));
        }
    }
    /**
     * @return string[]
     */
    private function getCommandsNames(): array
    {
        $commandNames = [];
        foreach ($this->commands as $command) {
            $commandNames[] = $command->getName();
        }
        return $commandNames;
    }
}
