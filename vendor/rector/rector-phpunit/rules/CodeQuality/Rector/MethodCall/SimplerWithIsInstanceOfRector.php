<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\PHPUnit\Tests\CodeQuality\Rector\MethodCall\SimplerWithIsInstanceOfRector\SimplerWithIsInstanceOfRectorTest
 */
final class SimplerWithIsInstanceOfRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replaces use of with, callable and instance assert to simple isInstanceOf() method', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase

final class SomeClass extends TestCase
{
    public function test()
    {
        $someMock = $this->createMock(SomeClass::class)
            ->method('someMethod')
            ->with($this->callable(function ($arg): bool {
                return $arg instanceof SomeType;
            }));
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeClass extends TestCase
{
    public function test()
    {
        $someMock = $this->createMock(SomeClass::class)
            ->method('someMethod')
            ->with($this->isInstanceOf(SomeType::class));
    }
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?\PhpParser\Node\Expr\MethodCall
    {
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->isName($node->name, 'with')) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->getArgs() as $arg) {
            $instanceCheckedClassName = $this->matchCallbackSoleInstanceofCheckClassName($arg->value);
            if (!$instanceCheckedClassName instanceof Node) {
                continue;
            }
            // convert name to expr
            if ($instanceCheckedClassName instanceof Name) {
                $instanceCheckedClassName = $this->nodeFactory->createClassConstFetch($instanceCheckedClassName->toString(), 'class');
            }
            $arg->value = $arg->value instanceof StaticCall ? new StaticCall($arg->value->class, 'isInstanceOf', $this->nodeFactory->createArgs([$instanceCheckedClassName])) : $this->nodeFactory->createMethodCall('this', 'isInstanceOf', [$instanceCheckedClassName]);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    /**
     * @return \PhpParser\Node|\PhpParser\Node\Name|null
     */
    private function matchCallbackSoleInstanceofCheckClassName(Expr $expr)
    {
        if (!$this->testsNodeAnalyzer->isMethodCallOrTestCaseStaticCall($expr) || !$this->isName($expr->name, 'callback')) {
            return null;
        }
        $callbackArgs = $expr->getArgs();
        if ($callbackArgs === []) {
            return null;
        }
        $innerClosure = $callbackArgs[0]->value;
        if (!$innerClosure instanceof Closure) {
            return null;
        }
        return $this->matchSoleInstanceofCheckClassName($innerClosure);
    }
    /**
     * @return \PhpParser\Node|\PhpParser\Node\Expr|\PhpParser\Node\Name|null
     */
    private function matchSoleInstanceofCheckClassName(Closure $innerClosure)
    {
        // return + instancecheck only
        $innerClosureStmts = $innerClosure->getStmts();
        if (count($innerClosureStmts) === 2) {
            if (!$innerClosureStmts[1] instanceof Return_) {
                return null;
            }
            $firstStmt = $innerClosureStmts[0];
            if (!$firstStmt instanceof Expression) {
                return null;
            }
            $firstStmtExpr = $firstStmt->expr;
            if (!$this->testsNodeAnalyzer->isMethodCallOrTestCaseStaticCall($firstStmtExpr)) {
                return null;
            }
            if (!$this->isName($firstStmtExpr->name, 'assertInstanceOf')) {
                return null;
            }
            return $firstStmtExpr->getArgs()[0]->value;
        }
        if (count($innerClosureStmts) === 1) {
            $onlyStmt = $innerClosureStmts[0];
            if (!$onlyStmt instanceof Return_) {
                return null;
            }
            $returnExpr = $onlyStmt->expr;
            if (!$returnExpr instanceof Instanceof_) {
                return null;
            }
            $instanceofExpr = $returnExpr;
            if (!$instanceofExpr->class instanceof Name) {
                return null;
            }
            return $instanceofExpr->class;
        }
        return null;
    }
}
