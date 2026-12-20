<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use Rector\PHPUnit\CodeQuality\NodeAnalyser\AssignedMocksCollector;
use Rector\PHPUnit\CodeQuality\NodeAnalyser\MockObjectExprDetector;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\ClassMethod\ExpressionCreateMockToCreateStubRector\ExpressionCreateMockToCreateStubRectorTest
 */
final class ExpressionCreateMockToCreateStubRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private AssignedMocksCollector $assignedMocksCollector;
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private MockObjectExprDetector $mockObjectExprDetector;
    public function __construct(AssignedMocksCollector $assignedMocksCollector, TestsNodeAnalyzer $testsNodeAnalyzer, MockObjectExprDetector $mockObjectExprDetector)
    {
        $this->assignedMocksCollector = $assignedMocksCollector;
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->mockObjectExprDetector = $mockObjectExprDetector;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace createMock() assigned to variable that is only used as arg with no expectations, to createStub()', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $mock = $this->createMock(SomeClass::class);

        $someObject = new SomeClass($mock);
        $this->assertSame($mock, $someObject->getDependency());
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $mock = $this->createStub(SomeClass::class);

        $someObject = new SomeClass($mock);
        $this->assertSame($mock, $someObject->getDependency());
    }
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        $hasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            if (!$this->testsNodeAnalyzer->isTestClassMethod($classMethod)) {
                continue;
            }
            if ($this->refactorClassMethod($classMethod, $node)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorClassMethod(ClassMethod $classMethod, Class_ $class): bool
    {
        if ($classMethod->stmts === null || count($classMethod->stmts) < 2) {
            return \false;
        }
        $hasChanged = \false;
        foreach ($classMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $typeArg = $this->assignedMocksCollector->matchCreateMockArgAssignedToVariable($stmt->expr);
            if (!$typeArg instanceof Arg) {
                continue;
            }
            $assign = $stmt->expr;
            if (!$assign->var instanceof Variable) {
                continue;
            }
            if ($this->mockObjectExprDetector->isUsedForMocking($assign->var, $classMethod)) {
                continue;
            }
            // the mock can be configured through an alias, e.g. foreach ([$a, $b] as $mock)
            if ($this->mockObjectExprDetector->isEscapingToAlias($assign->var, $classMethod)) {
                continue;
            }
            // the mock can be configured in a helper method, e.g. $this->expectSomething($mock)
            if ($this->mockObjectExprDetector->isExpectedInLocalMethod($assign->var, $classMethod, $class)) {
                continue;
            }
            /** @var MethodCall $methodCall */
            $methodCall = $assign->expr;
            $methodCall->name = new Identifier('createStub');
            $hasChanged = \true;
        }
        return $hasChanged;
    }
}
