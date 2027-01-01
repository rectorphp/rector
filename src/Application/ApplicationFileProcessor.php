<?php

declare (strict_types=1);
namespace Rector\Application;

use RectorPrefix202701\Entropy\Console\Output\OutputPrinter;
use RectorPrefix202701\Entropy\Console\Output\ProgressBar;
use RectorPrefix202701\Nette\Utils\FileSystem as UtilsFileSystem;
use PhpParser\Node;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Parser\ParserErrorsException;
use Rector\Application\Provider\CurrentFileProvider;
use Rector\Caching\Detector\ChangedFilesDetector;
use Rector\Caching\Detector\FileDependencyResolver;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\FileSystem\FilesFinder;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Parallel\Application\ParallelFileProcessor;
use Rector\Parallel\CpuCoreCountProvider;
use Rector\Parallel\Exception\ParallelShouldNotHappenException;
use Rector\Parallel\ScheduleFactory;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Parser\ParserErrors;
use Rector\Reporting\MissConfigurationReporter;
use Rector\Skipper\Skipper\Skipper;
use Rector\Testing\PHPUnit\StaticPHPUnitEnvironment;
use Rector\Util\ArrayParametersMerger;
use Rector\ValueObject\Application\File;
use Rector\ValueObject\Configuration;
use Rector\ValueObject\Error\SystemError;
use Rector\ValueObject\FileProcessResult;
use Rector\ValueObject\ProcessResult;
use Rector\ValueObject\Reporting\FileDiff;
use Throwable;
final class ApplicationFileProcessor
{
    /**
     * @readonly
     */
    private OutputPrinter $outputPrinter;
    /**
     * @readonly
     */
    private ProgressBar $progressBar;
    /**
     * @readonly
     */
    private FilesFinder $filesFinder;
    /**
     * @readonly
     */
    private ParallelFileProcessor $parallelFileProcessor;
    /**
     * @readonly
     */
    private ScheduleFactory $scheduleFactory;
    /**
     * @readonly
     */
    private CpuCoreCountProvider $cpuCoreCountProvider;
    /**
     * @readonly
     */
    private ChangedFilesDetector $changedFilesDetector;
    /**
     * @readonly
     */
    private CurrentFileProvider $currentFileProvider;
    /**
     * @readonly
     */
    private \Rector\Application\FileProcessor $fileProcessor;
    /**
     * @readonly
     */
    private ArrayParametersMerger $arrayParametersMerger;
    /**
     * @readonly
     */
    private MissConfigurationReporter $missConfigurationReporter;
    /**
     * @readonly
     */
    private Skipper $skipper;
    /**
     * @readonly
     */
    private FileDependencyResolver $fileDependencyResolver;
    /**
     * @readonly
     */
    private NodeScopeResolver $nodeScopeResolver;
    /**
     * @var string
     */
    private const ARGV = 'argv';
    /**
     * @var SystemError[]
     */
    private array $systemErrors = [];
    public function __construct(OutputPrinter $outputPrinter, ProgressBar $progressBar, FilesFinder $filesFinder, ParallelFileProcessor $parallelFileProcessor, ScheduleFactory $scheduleFactory, CpuCoreCountProvider $cpuCoreCountProvider, ChangedFilesDetector $changedFilesDetector, CurrentFileProvider $currentFileProvider, \Rector\Application\FileProcessor $fileProcessor, ArrayParametersMerger $arrayParametersMerger, MissConfigurationReporter $missConfigurationReporter, Skipper $skipper, FileDependencyResolver $fileDependencyResolver, NodeScopeResolver $nodeScopeResolver)
    {
        $this->outputPrinter = $outputPrinter;
        $this->progressBar = $progressBar;
        $this->filesFinder = $filesFinder;
        $this->parallelFileProcessor = $parallelFileProcessor;
        $this->scheduleFactory = $scheduleFactory;
        $this->cpuCoreCountProvider = $cpuCoreCountProvider;
        $this->changedFilesDetector = $changedFilesDetector;
        $this->currentFileProvider = $currentFileProvider;
        $this->fileProcessor = $fileProcessor;
        $this->arrayParametersMerger = $arrayParametersMerger;
        $this->missConfigurationReporter = $missConfigurationReporter;
        $this->skipper = $skipper;
        $this->fileDependencyResolver = $fileDependencyResolver;
        $this->nodeScopeResolver = $nodeScopeResolver;
    }
    public function run(Configuration $configuration): ProcessResult
    {
        // scope the cache to this run's --only / --only-suffix selection before any cache read/write
        $this->changedFilesDetector->setActiveScope($configuration->getOnlyRules(), $configuration->getOnlySuffix(), $configuration->getFilters());
        $filePaths = $this->filesFinder->findFilesInPaths($configuration->getPaths(), $configuration);
        // no files found
        if ($filePaths === []) {
            return new ProcessResult([], [], 0);
        }
        $this->missConfigurationReporter->reportVendorInPaths($filePaths);
        $this->missConfigurationReporter->reportStartWithShortOpenTag();
        $this->configureCustomErrorHandler();
        /**
         * Mimic @see https://github.com/phpstan/phpstan-src/blob/ab154e1da54d42fec751e17a1199b3e07591e85e/src/Command/AnalyseApplication.php#L188C23-L244
         */
        if ($configuration->shouldShowProgressBar()) {
            $fileCount = count($filePaths);
            $this->progressBar->start($fileCount);
            $this->progressBar->advance(0);
            $postFileCallback = function (int $stepCount): void {
                $this->progressBar->advance($stepCount);
                // running in parallel here → nothing else to do
            };
        } else {
            $postFileCallback = static function (int $stepCount): void {
            };
        }
        if ($configuration->isDebug()) {
            $preFileCallback = function (string $filePath): void {
                $this->outputPrinter->writeln('[file] ' . $filePath);
            };
        } else {
            $preFileCallback = null;
        }
        if ($configuration->isParallel()) {
            $processResult = $this->runParallel($filePaths, $configuration, $postFileCallback);
        } else {
            $processResult = $this->processFiles($filePaths, $configuration, $preFileCallback, $postFileCallback);
        }
        $processResult->addSystemErrors($this->systemErrors);
        // path-only skips are matched in the main process while finding files; in parallel runs the
        // result comes from workers only, so merge those marks back in to avoid false "unused skip"
        $processResult->addUsedSkips($this->skipper->provideUsedSkips());
        $this->restoreErrorHandler();
        return $processResult;
    }
    /**
     * @param string[] $filePaths
     * @param callable(string $file): void|null $preFileCallback
     * @param callable(int $fileCount): void|null $postFileCallback
     */
    public function processFiles(array $filePaths, Configuration $configuration, ?callable $preFileCallback = null, ?callable $postFileCallback = null): ProcessResult
    {
        // also set here: parallel workers reach processFiles() via WorkerCommand, bypassing run()
        $this->changedFilesDetector->setActiveScope($configuration->getOnlyRules(), $configuration->getOnlySuffix(), $configuration->getFilters());
        /** @var SystemError[] $systemErrors */
        $systemErrors = [];
        /** @var FileDiff[] $fileDiffs */
        $fileDiffs = [];
        $totalChanged = 0;
        $totalChangeCount = 0;
        foreach ($filePaths as $filePath) {
            if ($preFileCallback !== null) {
                $preFileCallback($filePath);
            }
            $file = new File($filePath, UtilsFileSystem::read($filePath));
            try {
                $fileProcessResult = $this->processFile($file, $configuration);
                $systemErrors = $this->arrayParametersMerger->merge($systemErrors, $fileProcessResult->getSystemErrors());
                $currentFileDiff = $fileProcessResult->getFileDiff();
                if ($currentFileDiff instanceof FileDiff) {
                    $fileDiffs[] = $currentFileDiff;
                    $totalChangeCount += count($currentFileDiff->getRectorChanges());
                }
                // progress bar on parallel handled on runParallel()
                if (is_callable($postFileCallback)) {
                    $postFileCallback(1);
                }
                if ($fileProcessResult->hasChanged()) {
                    ++$totalChanged;
                }
                // stop once the requested number of changes is reached, leaving the rest untouched
                $maxChanges = $configuration->getMaxChanges();
                if ($maxChanges !== null && $totalChangeCount >= $maxChanges) {
                    break;
                }
            } catch (Throwable $throwable) {
                $this->changedFilesDetector->invalidateFile($filePath);
                if (StaticPHPUnitEnvironment::isPHPUnitRun()) {
                    throw $throwable;
                }
                $systemErrors[] = $this->resolveSystemError($throwable, $filePath, $configuration);
            }
            // PHPStan resets its results keyed by the nodes of a file in FileAnalyser, that Rector does not use
            $this->nodeScopeResolver->resetPerFileAnalysisState();
            $this->removeScopeFromFinishedFile($file);
        }
        return new ProcessResult($systemErrors, $fileDiffs, $totalChanged, $this->skipper->provideUsedSkips(), $this->skipper->provideSkippedFilePathsByRule());
    }
    /**
     * A node holds its scope, and the scope holds the node back,
     * so the nodes of a finished file stay in memory until the node lets its scope go.
     */
    private function removeScopeFromFinishedFile(File $file): void
    {
        $stmts = array_merge($file->getNewStmts(), $file->getOldStmts());
        SimpleCallableNodeTraverser::traverse($stmts, static function (Node $node) {
            $node->setAttribute(AttributeKey::SCOPE, null);
            return null;
        });
    }
    private function processFile(File $file, Configuration $configuration): FileProcessResult
    {
        $this->currentFileProvider->setFile($file);
        $fileProcessResult = $this->fileProcessor->processFile($file, $configuration);
        if ($fileProcessResult->getSystemErrors() !== []) {
            $this->changedFilesDetector->invalidateFile($file->getFilePath());
        } elseif (!$configuration->isDryRun() || !$fileProcessResult->hasChanged()) {
            // gate on the actual content change, not on FileDiff: a FileDiff also carries reported line changes
            // that print identically, and such files would otherwise be re-processed on every dry run
            // selective runs are safe to cache now — the key is scoped to the rule selection
            $dependentFilePaths = $this->fileDependencyResolver->resolveDependentFilePaths($file);
            $this->changedFilesDetector->cacheFile($file->getFilePath(), $dependentFilePaths);
        }
        return $fileProcessResult;
    }
    private function resolveSystemError(Throwable $throwable, string $filePath, Configuration $configuration): SystemError
    {
        $errorMessage = sprintf('System error: "%s"', $throwable->getMessage()) . \PHP_EOL;
        if ($configuration->isDebug()) {
            $errorMessage .= \PHP_EOL . 'Stack trace:' . \PHP_EOL . $throwable->getTraceAsString();
        } else {
            $errorMessage .= 'Run Rector with "--debug" option and post the report here: https://github.com/rectorphp/rector/issues/new';
        }
        if ($throwable instanceof ParserErrorsException) {
            $throwable = new ParserErrors($throwable);
        }
        return new SystemError($errorMessage, $filePath, $throwable->getLine());
    }
    /**
     * Inspired by @see https://github.com/phpstan/phpstan-src/blob/89af4e7db257750cdee5d4259ad312941b6b25e8/src/Analyser/Analyser.php#L134
     */
    private function configureCustomErrorHandler(): void
    {
        $errorHandlerCallback = function (int $code, string $message, string $file, int $line): bool {
            if ((error_reporting() & $code) === 0) {
                // silence @ operator
                return \true;
            }
            // not relevant for us
            if (in_array($code, [\E_DEPRECATED, \E_WARNING], \true)) {
                return \true;
            }
            $this->systemErrors[] = new SystemError($message, $file, $line);
            return \true;
        };
        set_error_handler($errorHandlerCallback);
    }
    private function restoreErrorHandler(): void
    {
        restore_error_handler();
    }
    /**
     * @param string[] $filePaths
     * @param callable(int $stepCount): void $postFileCallback
     */
    private function runParallel(array $filePaths, Configuration $configuration, callable $postFileCallback): ProcessResult
    {
        $mainScript = $this->resolveCalledRectorBinary();
        if ($mainScript === null) {
            throw new ParallelShouldNotHappenException('[parallel] Main script was not found');
        }
        $cpuCores = $this->cpuCoreCountProvider->provide();
        $jobSize = SimpleParameterProvider::provideIntParameter(Option::PARALLEL_JOB_SIZE);
        $maxNumberOfProcesses = SimpleParameterProvider::provideIntParameter(Option::PARALLEL_MAX_NUMBER_OF_PROCESSES);
        $schedule = $this->scheduleFactory->create($cpuCores, $jobSize, $maxNumberOfProcesses, $filePaths);
        // mimics see https://github.com/phpstan/phpstan-src/commit/9124c66dcc55a222e21b1717ba5f60771f7dda92#diff-387b8f04e0db7a06678eb52ce0c0d0aff73e0d7d8fc5df834d0a5fbec198e5daR139
        return $this->parallelFileProcessor->process($schedule, $mainScript, $postFileCallback, $configuration);
    }
    /**
     * Path to called "rector" binary file, e.g. "vendor/bin/rector" returns "vendor/bin/rector" This is needed to re-call the
     * rector binary in sub-process in the same location.
     */
    private function resolveCalledRectorBinary(): ?string
    {
        if (!isset($_SERVER[self::ARGV][0])) {
            return null;
        }
        $potentialRectorBinaryPath = $_SERVER[self::ARGV][0];
        if (!file_exists($potentialRectorBinaryPath)) {
            return null;
        }
        return $potentialRectorBinaryPath;
    }
}
