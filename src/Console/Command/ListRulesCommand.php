<?php

declare (strict_types=1);
namespace Rector\Console\Command;

use RectorPrefix202612\Entropy\Console\Contract\CommandInterface;
use RectorPrefix202612\Entropy\Console\Output\OutputPrinter;
use RectorPrefix202612\Nette\Utils\Json;
use Rector\ChangesReporting\Output\ConsoleOutputFormatter;
use Rector\Console\ExitCode;
use Rector\Console\Rule\AllRectorRulesProvider;
use Rector\Contract\Rector\RectorInterface;
use Rector\PostRector\Contract\Rector\PostRectorInterface;
use Rector\Skipper\Skipper\Skipper;
final class ListRulesCommand implements CommandInterface
{
    /**
     * @readonly
     */
    private OutputPrinter $outputPrinter;
    /**
     * @readonly
     */
    private Skipper $skipper;
    /**
     * @readonly
     */
    private AllRectorRulesProvider $allRectorRulesProvider;
    /**
     * @var RectorInterface[]
     * @readonly
     */
    private array $rectors;
    /**
     * @param RectorInterface[] $rectors
     */
    public function __construct(OutputPrinter $outputPrinter, Skipper $skipper, AllRectorRulesProvider $allRectorRulesProvider, array $rectors)
    {
        $this->outputPrinter = $outputPrinter;
        $this->skipper = $skipper;
        $this->allRectorRulesProvider = $allRectorRulesProvider;
        $this->rectors = $rectors;
    }
    public function getName(): string
    {
        return 'list-rules';
    }
    public function getDescription(): string
    {
        return 'Show loaded Rectors';
    }
    /**
     * @param bool   $all          List all existing rules in core and rector-* packages, not only the loaded ones
     * @param string $outputFormat Select output format
     * @param string $config       Path to config file, read by the container before the command runs
     *
     * @option $outputFormat
     * @option $config -c
     *
     * @api invoked via reflection by the Entropy console application
     *
     * @return ExitCode::*
     */
    public function run(bool $all = \false, string $outputFormat = ConsoleOutputFormatter::NAME, string $config = ''): int
    {
        $rectorClasses = $all ? $this->allRectorRulesProvider->provide() : $this->resolveRectorClasses();
        $skippedClasses = $this->getSkippedRectorClasses();
        if ($outputFormat === 'json') {
            $data = ['rectors' => $rectorClasses, 'skipped-rectors' => $skippedClasses];
            echo Json::encode($data, \true) . \PHP_EOL;
            return ExitCode::SUCCESS;
        }
        $this->outputPrinter->title('Loaded Rector rules');
        $this->outputPrinter->listing($rectorClasses);
        if ($skippedClasses !== []) {
            $this->outputPrinter->title('Skipped Rector rules');
            $this->outputPrinter->listing($skippedClasses);
        }
        $this->outputPrinter->newline();
        $this->outputPrinter->writeln(sprintf('Loaded %d rules', count($rectorClasses)));
        return ExitCode::SUCCESS;
    }
    /**
     * @return array<class-string<RectorInterface>>
     */
    private function resolveRectorClasses(): array
    {
        $customRectors = array_filter($this->rectors, static fn(RectorInterface $rector): bool => !$rector instanceof PostRectorInterface);
        $rectorClasses = array_map(static fn(RectorInterface $rector): string => get_class($rector), $customRectors);
        sort($rectorClasses);
        return array_unique($rectorClasses);
    }
    /**
     * @return array<class-string>
     */
    private function getSkippedRectorClasses(): array
    {
        $skippedRectorClasses = [];
        foreach ($this->skipper->resolveSkippedClasses() as $rectorClass => $fileList) {
            // ignore specific skips
            if ($fileList !== null) {
                continue;
            }
            $skippedRectorClasses[] = $rectorClass;
        }
        return $skippedRectorClasses;
    }
}
