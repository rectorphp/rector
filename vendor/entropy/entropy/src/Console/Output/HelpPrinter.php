<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console\Output;

use RectorPrefix202612\Entropy\Console\CommandRegistry;
use RectorPrefix202612\Entropy\Console\Contract\AliasedCommandInterface;
final class HelpPrinter
{
    private const MIN_WIDTH = 10;
    private CommandRegistry $commandRegistry;
    private OutputPrinter $outputPrinter;
    public function __construct(CommandRegistry $commandRegistry, OutputPrinter $outputPrinter)
    {
        $this->commandRegistry = $commandRegistry;
        $this->outputPrinter = $outputPrinter;
    }
    public function print(): void
    {
        $this->outputPrinter->yellow('Commands:');
        $maxCommandNameLength = $this->commandRegistry->getCommandNameMaxLength();
        $firstColumnWith = max(self::MIN_WIDTH, $maxCommandNameLength) + 3;
        foreach ($this->commandRegistry->getVisible() as $command) {
            $commandName = str_pad($command->getName(), $firstColumnWith);
            $description = $command->getDescription();
            if ($command instanceof AliasedCommandInterface) {
                $description = sprintf('[%s] %s', implode('|', $command->getAliases()), $description);
            }
            $this->outputPrinter->writeln(sprintf('  <fg=green>%s</>  %s', $commandName, $description));
        }
        $this->outputPrinter->newline();
        $this->outputPrinter->yellow('Options:');
        $optionName = str_pad('--help, -h', $firstColumnWith);
        $this->outputPrinter->writeln(sprintf('  <fg=green>%s</>  Show this help', $optionName));
    }
}
