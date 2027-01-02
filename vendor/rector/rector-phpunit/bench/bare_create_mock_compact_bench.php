<?php

declare (strict_types=1);
namespace RectorPrefix202701;

/**
 * Benchmark for BareCreateMockAssignToDirectUseRector on test methods with many function calls.
 *
 * Every function call in the method is checked for compact() with the mock variable name.
 * 2 of 4 test methods use the mock in compact() and must stay unchanged.
 *
 * Run on both branches to compare. The fastest round is the reliable metric; the median is noisy on a busy machine.
 */
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\BareCreateMockAssignToDirectUseRector;
use Rector\Testing\TestingParser\TestingParser;
require __DIR__ . '/../vendor/autoload.php';
\define('TEST_CLASSES', 10);
\define('ROUNDS', 20);
\define('BODY_STATEMENTS', 10);
// statements per test method, each with 3 function calls
$directory = \sys_get_temp_dir() . '/rector_phpunit_bare_create_mock_compact_bench_' . \getmypid();
@\mkdir($directory);
// make generated classes visible to PHPStan reflection
\spl_autoload_register(static function (string $class) use ($directory): void {
    if (\strncmp($class, 'Bench\\', \strlen('Bench\\')) !== 0) {
        return;
    }
    $filePath = $directory . '/' . \substr($class, 6) . '.php';
    if (\is_file($filePath)) {
        require_once $filePath;
    }
});
$statements = '';
for ($statement = 0; $statement < \BODY_STATEMENTS; ++$statement) {
    $statements .= "        \$value{$statement} = \\strtoupper(\\trim(\\str_repeat('a', {$statement})));\n";
}
$mockUses = [
    // can be inlined
    'DirectUse' => '$this->process($someObject);',
    'DirectUseWithCompact' => "\$this->process(\$someObject, compact('value0', 'value1'));",
    // must stay unchanged
    'Compact' => "\$this->process(compact('someObject'));",
    'CompactArray' => "\$this->process(compact(['value0', 'someObject']));",
];
$testFilePaths = [];
for ($testClass = 0; $testClass < \TEST_CLASSES; ++$testClass) {
    $className = \sprintf('CompactTest%d', $testClass);
    $methods = '';
    foreach ($mockUses as $name => $mockUse) {
        $methods .= "    public function test{$name}(): void\n    {\n        \$someObject = \$this->createMock(\\stdClass::class);\n{$statements}        {$mockUse}\n    }\n\n";
    }
    $filePath = $directory . '/' . $className . '.php';
    \file_put_contents($filePath, "<?php\n\nnamespace Bench;\n\nfinal class {$className} extends \\PHPUnit\\Framework\\TestCase\n{\n{$methods}    private function process(...\$values): void\n    {\n    }\n}\n");
    $testFilePaths[] = $filePath;
}
$rectorConfig = (new LazyContainerFactory())->create();
$rectorConfig->boot();
/** @var TestingParser $testingParser */
$testingParser = $rectorConfig->make(TestingParser::class);
/** @var BetterNodeFinder $betterNodeFinder */
$betterNodeFinder = $rectorConfig->make(BetterNodeFinder::class);
$rector = $rectorConfig->make(BareCreateMockAssignToDirectUseRector::class);
$classMethods = [];
foreach ($testFilePaths as $testFilePath) {
    $stmts = $testingParser->parseFileToDecoratedNodes($testFilePath);
    $classMethods = \array_merge($classMethods, $betterNodeFinder->findInstanceOf($stmts, ClassMethod::class));
}
$cpuSeconds = static function (): float {
    $usage = \getrusage();
    return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1000000 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1000000;
};
$cloningTraverser = new NodeTraverser(new CloningVisitor());
$roundCpus = [];
$changedCount = 0;
$wronglyChangedCount = 0;
for ($round = 0; $round < \ROUNDS; ++$round) {
    /** @var ClassMethod[] $clonedClassMethods */
    $clonedClassMethods = $cloningTraverser->traverse($classMethods);
    $changedNames = [];
    $cpuStart = $cpuSeconds();
    foreach ($clonedClassMethods as $clonedClassMethod) {
        if ($rector->refactor($clonedClassMethod) instanceof ClassMethod) {
            $changedNames[] = $clonedClassMethod->name->toString();
        }
    }
    $roundCpus[] = $cpuSeconds() - $cpuStart;
    $changedCount = \count($changedNames);
    $wronglyChangedCount = \count(\array_intersect($changedNames, ['testCompact', 'testCompactArray']));
}
\array_map('unlink', \glob($directory . '/*.php'));
@\rmdir($directory);
\sort($roundCpus);
$testMethodCount = \TEST_CLASSES * \count($mockUses);
\printf('test methods: %d, changed: %d, wrongly changed: %d%s', $testMethodCount, $changedCount, $wronglyChangedCount, \PHP_EOL);
\printf('CPU per round, fastest: %.2f ms  (%.3f ms/method)%s', $roundCpus[0] * 1000, $roundCpus[0] * 1000 / $testMethodCount, \PHP_EOL);
\printf('CPU per round, median:  %.2f ms%s', $roundCpus[\intdiv(\ROUNDS, 2)] * 1000, \PHP_EOL);
