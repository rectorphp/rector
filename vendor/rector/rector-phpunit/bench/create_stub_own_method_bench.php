<?php

declare (strict_types=1);
namespace RectorPrefix202701;

/**
 * Benchmark for CreateStubOverCreateMockArgRector and ExpressionCreateMockToCreateStubRector
 * on mocks configured or stored in a property by a method of the test itself.
 *
 * Run once per rule, on both branches to compare. CPU (user+sys) is the reliable metric; wall is noisy:
 *
 * php bench/create_stub_own_method_bench.php arg
 * php bench/create_stub_own_method_bench.php expression
 */
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\PHPUnit120\Rector\CallLike\CreateStubOverCreateMockArgRector;
use Rector\PHPUnit\PHPUnit120\Rector\ClassMethod\ExpressionCreateMockToCreateStubRector;
use Rector\Testing\TestingParser\TestingParser;
require __DIR__ . '/../vendor/autoload.php';
switch ($argv[1] ?? null) {
    case 'arg':
        $rectorClass = CreateStubOverCreateMockArgRector::class;
        break;
    case 'expression':
        $rectorClass = ExpressionCreateMockToCreateStubRector::class;
        break;
    default:
        $rectorClass = exit('Pass the rule to run: "arg" or "expression"' . \PHP_EOL);
        break;
}
\define('PARENTS', 10);
\define('TESTS_PER_PARENT', 10);
\define('FILLER_METHODS', 15);
// extra methods per parent and service class, to make parsing realistic
$directory = \sys_get_temp_dir() . '/rector_phpunit_create_stub_own_method_bench_' . \getmypid();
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
    $parentClassName = \sprintf('AbstractOwnMethodParent%d', $parent);
    $writeClass($parentClassName, "abstract class {$parentClassName} extends \\PHPUnit\\Framework\\TestCase\n{\n    protected function register(Client \$client): void\n    {\n        echo \$client::class;\n    }\n\n{$fillerMethods}}\n");
    for ($test = 0; $test < \TESTS_PER_PARENT; ++$test) {
        $className = \sprintf('OwnMethodParent%dTest%d', $parent, $test);
        // must stay createMock()
        $methods = "    private \$client;\n\n";
        $methods .= "    public function testConfiguredArg(): void\n    {\n        \$this->expectRun(\$this->createMock(Client::class));\n    }\n\n";
        $methods .= "    public function testConfiguredStaticArg(): void\n    {\n        self::expectRunStatic(\$this->createMock(Client::class));\n    }\n\n";
        $methods .= "    public function testStoredVariable(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$this->setClient(\$client);\n        \$this->client->expects(\$this->once())->method('run');\n    }\n\n";
        // can be createStub()
        $methods .= "    public function testParentHelper(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$this->register(\$client);\n        \$this->register(\$this->createMock(Client::class));\n    }\n\n";
        $methods .= "    public function testService(): void\n    {\n        \$client = \$this->createMock(Client::class);\n        \$service = new {$serviceClassName}();\n        \$service->process(\$this->createMock(Client::class));\n        \$this->assertSame(\$client, \$service->process(\$client));\n    }\n\n";
        $methods .= "    private function expectRun(Client \$client): void\n    {\n        \$client->expects(\$this->once())->method('run');\n    }\n\n";
        $methods .= "    private static function expectRunStatic(Client \$client): void\n    {\n        \$client->expects(self::once())->method('run');\n    }\n\n";
        $methods .= "    private function setClient(Client \$client): void\n    {\n        \$this->client = \$client;\n    }\n";
        $testFilePaths[] = $writeClass($className, "final class {$className} extends {$parentClassName}\n{\n{$methods}}\n");
    }
}
$rectorConfig = (new LazyContainerFactory())->create();
$rectorConfig->boot();
/** @var TestingParser $testingParser */
$testingParser = $rectorConfig->make(TestingParser::class);
/** @var BetterNodeFinder $betterNodeFinder */
$betterNodeFinder = $rectorConfig->make(BetterNodeFinder::class);
$rector = $rectorConfig->make($rectorClass);
// parse test files up front, called classes are left for the rule to resolve
$allStmts = [];
$nodes = [];
foreach ($testFilePaths as $testFilePath) {
    $stmts = $testingParser->parseFileToDecoratedNodes($testFilePath);
    $allStmts = \array_merge($allStmts, $stmts);
    $nodes = \array_merge($nodes, $betterNodeFinder->findInstancesOf($stmts, $rector->getNodeTypes()));
}
$cpuSeconds = static function (): float {
    $usage = \getrusage();
    return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1000000 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1000000;
};
$wallStart = \microtime(\true);
$cpuStart = $cpuSeconds();
foreach ($nodes as $node) {
    $rector->refactor($node);
}
$cpu = $cpuSeconds() - $cpuStart;
$wall = \microtime(\true) - $wallStart;
\array_map('unlink', \glob($directory . '/*.php'));
@\rmdir($directory);
$createStubCalls = $betterNodeFinder->find($allStmts, static fn(Node $node): bool => $node instanceof MethodCall && $node->name instanceof Identifier && $node->name->toString() === 'createStub');
\printf('test classes: %d, createStub() calls: %d%s', \count($testFilePaths), \count($createStubCalls), \PHP_EOL);
\printf('CPU:  %.4f s  (%.3f ms/class)%s', $cpu, $cpu / \count($testFilePaths) * 1000, \PHP_EOL);
\printf('wall: %.4f s%s', $wall, \PHP_EOL);
