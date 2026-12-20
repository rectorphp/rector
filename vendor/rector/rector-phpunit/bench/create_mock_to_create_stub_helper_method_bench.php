<?php

declare (strict_types=1);
namespace RectorPrefix202612;

/**
 * Benchmark for ExpressionCreateMockToCreateStubRector on mocks passed to other methods.
 *
 * Each test class passes mocks to its own helper that calls expects(), to a helper in an abstract parent,
 * to a service and to assertSame(). This measures one cold pass.
 *
 * Run on both branches to compare. CPU (user+sys) is the reliable metric; wall is noisy.
 */
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\PHPUnit120\Rector\ClassMethod\ExpressionCreateMockToCreateStubRector;
use Rector\Testing\TestingParser\TestingParser;
require __DIR__ . '/../vendor/autoload.php';
\define('PARENTS', 10);
\define('TESTS_PER_PARENT', 30);
\define('FILLER_METHODS', 15);
// extra methods per parent and service class, to make parsing realistic
$directory = \sys_get_temp_dir() . '/rector_phpunit_create_stub_bench_' . \getmypid();
@\mkdir($directory);
$writeClass = static function (string $className, string $body) use ($directory): string {
    $filePath = $directory . '/' . $className . '.php';
    \file_put_contents($filePath, "<?php\n\nnamespace Bench;\n\n" . $body);
    return $filePath;
};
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
$fillerMethods = '';
for ($filler = 0; $filler < \FILLER_METHODS; ++$filler) {
    $fillerMethods .= "    protected function filler{$filler}(array \$items): array\n    {\n        return array_map(fn (\$item) => \$item * {$filler}, \$items);\n    }\n\n";
}
$writeClass('Client', "class Client\n{\n    public function run(): int\n    {\n        return 1;\n    }\n}\n");
$testFilePaths = [];
for ($parent = 0; $parent < \PARENTS; ++$parent) {
    $serviceClassName = \sprintf('Service%d', $parent);
    $writeClass($serviceClassName, "class {$serviceClassName}\n{\n    public function process(Client \$client): Client\n    {\n        return \$client;\n    }\n\n{$fillerMethods}}\n");
    $parentClassName = \sprintf('AbstractCreateStubParent%d', $parent);
    $writeClass($parentClassName, "abstract class {$parentClassName} extends \\PHPUnit\\Framework\\TestCase\n{\n    protected function register(Client \$client): void\n    {\n        \$client->run();\n    }\n\n{$fillerMethods}}\n");
    for ($test = 0; $test < \TESTS_PER_PARENT; ++$test) {
        $className = \sprintf('CreateStubParent%dTest%d', $parent, $test);
        // must stay createMock()
        $methods = "    public function testOwnHelper(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$this->expectRun(\$client);\n    }\n\n";
        // can be createStub()
        $methods .= "    public function testParentHelper(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$this->register(\$client);\n    }\n\n";
        $methods .= "    public function testService(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$service = new {$serviceClassName}();\n        \$result = \$service->process(\$client);\n        \$this->assertSame(\$client, \$result);\n    }\n\n";
        $methods .= "    private function expectRun(Client \$client): void\n    {\n        \$client->expects(\$this->once())->method('run');\n    }\n";
        $testFilePaths[] = $writeClass($className, "final class {$className} extends {$parentClassName}\n{\n{$methods}}\n");
    }
}
$rectorConfig = (new LazyContainerFactory())->create();
$rectorConfig->boot();
/** @var TestingParser $testingParser */
$testingParser = $rectorConfig->make(TestingParser::class);
/** @var BetterNodeFinder $betterNodeFinder */
$betterNodeFinder = $rectorConfig->make(BetterNodeFinder::class);
$rector = $rectorConfig->make(ExpressionCreateMockToCreateStubRector::class);
// parse test files up front, called classes are left for the rule to resolve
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
foreach ($classes as $class) {
    $rector->refactor($class);
}
$cpu = $cpuSeconds() - $cpuStart;
$wall = \microtime(\true) - $wallStart;
\array_map('unlink', \glob($directory . '/*.php'));
@\rmdir($directory);
$createStubCalls = $betterNodeFinder->find($classes, static fn(Node $node): bool => $node instanceof MethodCall && $node->name instanceof Identifier && $node->name->toString() === 'createStub');
\printf('test classes: %d, createStub() calls: %d%s', \count($classes), \count($createStubCalls), \PHP_EOL);
\printf('CPU:  %.4f s  (%.3f ms/class)%s', $cpu, $cpu / \count($classes) * 1000, \PHP_EOL);
\printf('wall: %.4f s%s', $wall, \PHP_EOL);
