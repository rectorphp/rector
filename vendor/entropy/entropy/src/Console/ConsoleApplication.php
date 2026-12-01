<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console;

use RectorPrefix202612\Entropy\Attribute\RelatedTest;
use RectorPrefix202612\Entropy\Console\Contract\CommandInterface;
use RectorPrefix202612\Entropy\Console\Enum\ExitCode;
use RectorPrefix202612\Entropy\Console\Exception\ConsoleInputMappingException;
use RectorPrefix202612\Entropy\Console\Input\InputParser;
use RectorPrefix202612\Entropy\Console\Mapper\CLIRequestMapper;
use RectorPrefix202612\Entropy\Console\Output\CommandHelpFactory;
use RectorPrefix202612\Entropy\Console\Output\HelpPrinter;
use RectorPrefix202612\Entropy\Console\Output\OutputPrinter;
use RectorPrefix202612\Entropy\Tests\Console\ConsoleApplication\ConsoleApplicationTest;
use Throwable;
final class ConsoleApplication
{
    private HelpPrinter $helpPrinter;
    private OutputPrinter $outputPrinter;
    private CommandHelpFactory $commandHelpFactory;
    private InputParser $inputParser;
    private CommandRegistry $commandRegistry;
    private CLIRequestMapper $cliRequestMapper;
    private ?string $version = null;
    public function __construct(HelpPrinter $helpPrinter, OutputPrinter $outputPrinter, CommandHelpFactory $commandHelpFactory, InputParser $inputParser, CommandRegistry $commandRegistry, CLIRequestMapper $cliRequestMapper)
    {
        $this->helpPrinter = $helpPrinter;
        $this->outputPrinter = $outputPrinter;
        $this->commandHelpFactory = $commandHelpFactory;
        $this->inputParser = $inputParser;
        $this->commandRegistry = $commandRegistry;
        $this->cliRequestMapper = $cliRequestMapper;
    }
    /**
     * Printed on "--version" or "-V", e.g. "Rector 2.1.0"
     */
    public function setVersion(string $version): void
    {
        $this->version = $version;
    }
    /**
     * @param mixed[] $argv
     * @return ExitCode::*
     */
    public function run(array $argv): int
    {
        $cliRequest = $this->inputParser->parse($argv);
        if ($this->version !== null && array_intersect(['version', 'V'], array_keys($cliRequest->getOptions())) !== []) {
            $this->outputPrinter->writeln($this->version);
            return ExitCode::SUCCESS;
        }
        $commandName = $cliRequest->getCommandName();
        // no command name given - fall back to the default command, or show help
        if ($commandName === null) {
            $defaultCommand = $this->commandRegistry->getDefault();
            $wantsHelp = array_intersect(['h', 'help'], array_keys($cliRequest->getOptions())) !== [];
            if (!$defaultCommand instanceof CommandInterface || $wantsHelp) {
                $this->helpPrinter->print();
                return ExitCode::SUCCESS;
            }
            $commandName = $defaultCommand->getName();
        }
        // "help" or "list" shows help, like symfony/console - checked before the default command fallback swallows it
        if ($this->isHelpToken($commandName)) {
            $arguments = $cliRequest->getArguments();
            // "help <command>" shows that command's help
            if (isset($arguments[0]) && $this->commandRegistry->has((string) $arguments[0])) {
                $command = $this->commandRegistry->get((string) $arguments[0]);
                $this->outputPrinter->writeln($this->commandHelpFactory->build($command));
                return ExitCode::SUCCESS;
            }
            $this->helpPrinter->print();
            return ExitCode::SUCCESS;
        }
        if (!$this->commandRegistry->has($commandName)) {
            $defaultCommand = $this->commandRegistry->getDefault();
            // with a default command, an unknown leading token is its first argument (e.g. "ecs src")
            if (!$defaultCommand instanceof CommandInterface) {
                fwrite(\STDERR, sprintf("Unknown command: %s\n\n", $commandName));
                $this->helpPrinter->print();
                return ExitCode::INVALID_COMMAND;
            }
            $cliRequest = $cliRequest->withCommandNameAndPrependedArgument($defaultCommand->getName(), $commandName);
            $commandName = $defaultCommand->getName();
        }
        try {
            $command = $this->commandRegistry->get($commandName);
            if ($cliRequest->isCommandHelp()) {
                // build command help here :)
                $commandHelp = $this->commandHelpFactory->build($command);
                $this->outputPrinter->writeln($commandHelp);
                return ExitCode::SUCCESS;
            }
            $runArguments = $this->cliRequestMapper->resolveArguments($command, $cliRequest);
            return $command->run(...$runArguments);
        } catch (ConsoleInputMappingException $consoleInputMappingException) {
            // user input error - show a clean message without a stack trace
            $this->outputPrinter->redBackground('Run failed: ' . $consoleInputMappingException->getMessage());
            return ExitCode::ERROR;
        } catch (Throwable $throwable) {
            $this->outputPrinter->redBackground('Run failed: ' . $throwable->getMessage());
            $this->outputPrinter->newline();
            $this->outputPrinter->writeln($throwable->getTraceAsString());
            return ExitCode::ERROR;
        }
    }
    /**
     * A command registered under the exact same name wins
     */
    private function isHelpToken(string $commandName): bool
    {
        if (!in_array($commandName, ['help', 'list'], \true)) {
            return \false;
        }
        foreach ($this->commandRegistry->all() as $command) {
            if ($command->getName() === $commandName) {
                return \false;
            }
        }
        return \true;
    }
}
