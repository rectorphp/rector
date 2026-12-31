<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit110\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * The invocation matcher methods are not static since PHPUnit 11.0
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit110\Rector\ClassMethod\NonStaticClosureForInvocationMatcherRector\NonStaticClosureForInvocationMatcherRectorTest
 */
final class NonStaticClosureForInvocationMatcherRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @var string[]
     */
    private const MATCHER_METHODS = ['any', 'never', 'atLeast', 'atLeastOnce', 'once', 'exactly', 'atMost'];
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change static closure to non-static, when it calls an invocation matcher, e.g. self::once(), that is not static anymore', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $configure = static function (MockObject $someMock): void {
            $someMock->expects(self::exactly(2))
                ->method('someMethod');
        };
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $configure = function (MockObject $someMock): void {
            $someMock->expects($this->exactly(2))
                ->method('someMethod');
        };
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class];
    }
    /**
     * @param ClassMethod $node
     */
    public function refactor(Node $node): ?ClassMethod
    {
        // there is no $this to use
        if ($node->isStatic() || $node->stmts === null) {
            return null;
        }
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        return $this->refactorStaticClosures($node->stmts) ? $node : null;
    }
    /**
     * @param Stmt[] $stmts
     */
    private function refactorStaticClosures(array $stmts): bool
    {
        $matcherStaticCalls = [];
        $this->traverseNodesWithCallable($stmts, function (Node $node) use (&$matcherStaticCalls): ?int {
            if ($this->isOwnScope($node)) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$node instanceof Closure && !$node instanceof ArrowFunction) {
                return null;
            }
            if (!$node->static) {
                return null;
            }
            $closureMatcherStaticCalls = $this->findMatcherStaticCalls($node);
            if ($closureMatcherStaticCalls !== []) {
                $node->static = \false;
                $matcherStaticCalls = array_merge($matcherStaticCalls, $closureMatcherStaticCalls);
            }
            return null;
        });
        if ($matcherStaticCalls === []) {
            return \false;
        }
        $this->traverseNodesWithCallable($stmts, static function (Node $node) use ($matcherStaticCalls): ?MethodCall {
            if (!$node instanceof StaticCall || !in_array($node, $matcherStaticCalls, \true)) {
                return null;
            }
            return new MethodCall(new Variable('this'), $node->name, $node->args);
        });
        return \true;
    }
    /**
     * Including the nested closures, as they take $this from the outer one
     *
     * @return StaticCall[]
     * @param \PhpParser\Node\Expr\ArrowFunction|\PhpParser\Node\Expr\Closure $closure
     */
    private function findMatcherStaticCalls($closure): array
    {
        $matcherStaticCalls = [];
        $this->traverseNodesWithCallable($closure->getStmts(), function (Node $node) use (&$matcherStaticCalls): ?int {
            if ($this->isOwnScope($node)) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($node instanceof StaticCall && $this->isMatcherStaticCall($node)) {
                $matcherStaticCalls[] = $node;
            }
            return null;
        });
        return $matcherStaticCalls;
    }
    private function isMatcherStaticCall(StaticCall $staticCall): bool
    {
        if ($staticCall->isPartialFunctionApplication()) {
            return \false;
        }
        if (!$this->isNames($staticCall->class, ['self', 'static', 'parent', PHPUnitClassName::TEST_CASE])) {
            return \false;
        }
        return $this->isNames($staticCall->name, self::MATCHER_METHODS);
    }
    /**
     * $this is another object there, or none
     */
    private function isOwnScope(Node $node): bool
    {
        return $node instanceof Class_ || $node instanceof Function_;
    }
}
