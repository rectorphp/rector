<?php

declare (strict_types=1);
namespace RectorPrefix202612;

/**
 * Benchmark for AddDoesNotPerformAssertionToNonAssertingTestRector on test methods with many calls.
 *
 * Every node in a test body is checked for a dynamic call on the test case, e.g. "$this->{$assertMethod}()",
 * so long bodies full of method, static and function calls measure the cost of that check.
 * Every 4th test class only asserts through dynamic calls and must stay unchanged.
 *
 * Run on both branches to compare. CPU (user+sys) is the reliable metric; wall is noisy.
 */
use PhpParser\Node\Stmt\Class_;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\PHPUnit60\Rector\ClassMethod\AddDoesNotPerformAssertionToNonAssertingTestRector;
use Rector\Testing\TestingParser\TestingParser;
require __DIR__ . '/../vendor/autoload.php';
\define('TEST_CLASSES', 80);
\define('TEST_METHODS', 6);
\define('BODY_STATEMENTS', 4);
\define('MAX_CPU_SECONDS', 1.5);
// fails in CI above this
$directory = \sys_get_temp_dir() . '/rector_phpunit_dynamic_call_bench_' . \getmypid();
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
// calls on an untyped object and to functions only, so no other file is parsed
$statements = '';
for ($statement = 0; $statement < \BODY_STATEMENTS; ++$statement) {
    $statements .= "        \$items = array_map(fn (\$item) => strtoupper(trim(\$item)), \$object->getItems({$statement}));\n";
    $statements .= "        \$count = \\count(\$items) + \$object->count() + \\strlen('{$statement}');\n";
}
$dynamicCalls = ['$this->{$assertMethod}(1, $count);', '$this->$assertMethod(1, $count);', 'static::$assertMethod(1, $count);', 'call_user_func([$this, $assertMethod], 1, $count);', 'call_user_func_array([$this, $assertMethod], [1, $count]);'];
$testFilePaths = [];
for ($testClass = 0; $testClass < \TEST_CLASSES; ++$testClass) {
    $className = \sprintf('DynamicCallTest%d', $testClass);
    $isDynamicOnly = $testClass % 4 === 0;
    $methods = '';
    for ($testMethod = 0; $testMethod < \TEST_METHODS; ++$testMethod) {
        $lastStatement = $isDynamicOnly ? '        ' . $dynamicCalls[$testMethod % \count($dynamicCalls)] . "\n" : '';
        $methods .= "    public function testSomething{$testMethod}(\$object = null, string \$assertMethod = 'assertSame'): void\n    {\n{$statements}{$lastStatement}    }\n\n";
    }
    $filePath = $directory . '/' . $className . '.php';
    \file_put_contents($filePath, "<?php\n\nnamespace Bench;\n\nfinal class {$className} extends \\PHPUnit\\Framework\\TestCase\n{\n{$methods}}\n");
    $testFilePaths[] = $filePath;
}
$rectorConfig = (new LazyContainerFactory())->create();
$rectorConfig->boot();
/** @var TestingParser $testingParser */
$testingParser = $rectorConfig->make(TestingParser::class);
/** @var BetterNodeFinder $betterNodeFinder */
$betterNodeFinder = $rectorConfig->make(BetterNodeFinder::class);
$rector = $rectorConfig->make(AddDoesNotPerformAssertionToNonAssertingTestRector::class);
$classes = [];
foreach ($testFilePaths as $testFilePath) {
    $stmts = $testingParser->parseFileToDecoratedNodes($testFilePath);
    $classes = \array_merge($classes, $betterNodeFinder->findInstanceOf($stmts, Class_::class));
}
$cpuSeconds = static function (): float {
    $usage = \getrusage();
    return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1000000 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1000000;
};
$wallStart = \microtime(\true);
$cpuStart = $cpuSeconds();
$changedCount = 0;
foreach ($classes as $class) {
    if ($rector->refactor($class) instanceof Class_) {
        ++$changedCount;
    }
}
$cpu = $cpuSeconds() - $cpuStart;
$wall = \microtime(\true) - $wallStart;
\array_map('unlink', \glob($directory . '/*.php'));
@\rmdir($directory);
\printf('test classes: %d, changed: %d%s', \count($classes), $changedCount, \PHP_EOL);
\printf('CPU:  %.4f s  (%.3f ms/class)%s', $cpu, $cpu / \count($classes) * 1000, \PHP_EOL);
\printf('wall: %.4f s%s', $wall, \PHP_EOL);
if ($cpu > \MAX_CPU_SECONDS) {
    \printf('CPU %.4f s is over the %.1f s limit%s', $cpu, \MAX_CPU_SECONDS, \PHP_EOL);
    exit(1);
}
