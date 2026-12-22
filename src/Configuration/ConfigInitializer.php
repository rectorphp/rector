<?php

declare (strict_types=1);
namespace Rector\Configuration;

use RectorPrefix202612\Entropy\Console\Output\OutputPrinter;
use RectorPrefix202612\Nette\Utils\FileSystem;
use Rector\Agentic\TerminalDetector;
use Rector\Bootstrap\RectorConfigsResolver;
use Rector\Contract\Rector\RectorInterface;
use Rector\FileSystem\InitFilePathsResolver;
use Rector\PostRector\Contract\Rector\PostRectorInterface;
final class ConfigInitializer
{
    /**
     * @var RectorInterface[]
     * @readonly
     */
    private array $rectors;
    /**
     * @readonly
     */
    private InitFilePathsResolver $initFilePathsResolver;
    /**
     * @readonly
     */
    private OutputPrinter $outputPrinter;
    /**
     * @readonly
     */
    private RectorConfigsResolver $rectorConfigsResolver;
    /**
     * @param RectorInterface[] $rectors
     */
    public function __construct(array $rectors, InitFilePathsResolver $initFilePathsResolver, OutputPrinter $outputPrinter, RectorConfigsResolver $rectorConfigsResolver)
    {
        $this->rectors = $rectors;
        $this->initFilePathsResolver = $initFilePathsResolver;
        $this->outputPrinter = $outputPrinter;
        $this->rectorConfigsResolver = $rectorConfigsResolver;
    }
    public function createConfig(string $projectDirectory): void
    {
        $commonRectorConfigPath = $projectDirectory . '/' . RectorConfigsResolver::DEFAULT_CONFIG_FILE;
        $distRectorConfigPath = $projectDirectory . '/' . RectorConfigsResolver::DEFAULT_DIST_CONFIG_FILE;
        if (file_exists($commonRectorConfigPath)) {
            $this->outputPrinter->warning('Register rules or sets in your "' . RectorConfigsResolver::DEFAULT_CONFIG_FILE . '" config');
            return;
        }
        if (file_exists($distRectorConfigPath)) {
            $this->outputPrinter->warning('Register rules or sets in your "' . RectorConfigsResolver::DEFAULT_DIST_CONFIG_FILE . '" config');
            return;
        }
        $mainConfigFile = $this->rectorConfigsResolver->provide()->getMainConfigFile();
        if ($mainConfigFile !== null && file_exists($mainConfigFile)) {
            $this->outputPrinter->warning('Register rules or sets in your "' . basename($mainConfigFile) . '" config');
            return;
        }
        // non-interactive terminal, e.g. piped output, CI or an agent: never prompt or silently write a
        // config, just say what to do - Symfony still treats a closed STDIN as interactive here
        if (!TerminalDetector::isInputTty()) {
            $this->outputPrinter->warning(sprintf('No "%s" config found. Create one, or pass "--config <path>".', RectorConfigsResolver::DEFAULT_CONFIG_FILE));
            return;
        }
        $response = $this->outputPrinter->ask('No "' . RectorConfigsResolver::DEFAULT_CONFIG_FILE . '" config found. Should we generate it for you?', 'yes');
        // be tolerant about input
        if (!in_array($response, ['yes', 'YES', 'y', 'Y'], \true)) {
            // okay, nothing we can do
            return;
        }
        $configContents = FileSystem::read(__DIR__ . '/../../templates/rector.php.dist');
        $configContents = $this->replacePathsContents($configContents, $projectDirectory);
        FileSystem::write($commonRectorConfigPath, $configContents, null);
        $this->outputPrinter->success('The config is added now. Re-run command to make Rector do the work!');
    }
    public function areSomeRectorsLoaded(): bool
    {
        $activeRectors = $this->filterActiveRectors($this->rectors);
        return $activeRectors !== [];
    }
    /**
     * @param RectorInterface[] $rectors
     * @return RectorInterface[]
     */
    private function filterActiveRectors(array $rectors): array
    {
        return array_filter($rectors, static fn(RectorInterface $rector): bool => !$rector instanceof PostRectorInterface);
    }
    private function replacePathsContents(string $rectorPhpTemplateContents, string $projectDirectory): string
    {
        $projectPhpDirectories = $this->initFilePathsResolver->resolve($projectDirectory);
        // fallback to default 'src' in case of empty one
        if ($projectPhpDirectories === []) {
            $projectPhpDirectories[] = 'src';
        }
        $projectPhpDirectoriesContents = '';
        foreach ($projectPhpDirectories as $projectPhpDirectory) {
            // escape, as directory names can contain quotes
            $projectPhpDirectoriesContents .= '        __DIR__ . ' . var_export('/' . $projectPhpDirectory, \true) . ',' . \PHP_EOL;
        }
        $projectPhpDirectoriesContents = rtrim($projectPhpDirectoriesContents);
        return str_replace('__PATHS__', $projectPhpDirectoriesContents, $rectorPhpTemplateContents);
    }
}
