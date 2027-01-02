<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\PHPUnit\Tests\CodeQuality\Rector\MethodCall\AssertCompareOnCountableWithMethodToAssertCountRector\AssertCompareOnCountableWithMethodToAssertCountRectorTest
 */
final class AssertCompareOnCountableWithMethodToAssertCountRector extends AbstractRector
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
        return new RuleDefinition('Replaces use of assertSame and assertEquals on Countable objects with count method', [new CodeSample(<<<'CODE_SAMPLE'
$this->assertSame(1, $countable->count());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$this->assertCount(1, $countable);
CODE_SAMPLE
), new CodeSample('$this->assertSame(10, count($anything), "message");', '$this->assertCount(10, $anything, "message");')]);
    }
    /**
     * @return array<class-string<MethodCall|StaticCall>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param MethodCall|StaticCall $node
     * @return MethodCall|StaticCall|null
     */
    public function refactor(Node $node)
    {
        if (!$this->testsNodeAnalyzer->isPHPUnitMethodCallNames($node, ['assertSame', 'assertNotSame', 'assertEquals', 'assertNotEquals'])) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $assertArgs = $node->getArgs();
        if (count($assertArgs) < 2) {
            return null;
        }
        // comparing 2 counts is more readable with the count on both sides
        if ($this->isCountCall($assertArgs[0]->value)) {
            return null;
        }
        $comparedExpr = $assertArgs[1]->value;
        if ($comparedExpr instanceof FuncCall && $this->isNames($comparedExpr->name, ['count', 'sizeof', 'iterator_count'])) {
            $countArg = $comparedExpr->getArgs()[0];
            if ($this->isObjectType($countArg->value, new ObjectType('Generator'))) {
                return null;
            }
            // assertCount() rejects a Generator, so iterator_count() value must be known not to be one
            if ($this->isName($comparedExpr->name, 'iterator_count') && !$this->getType($countArg->value)->isSuperTypeOf(new ObjectType('Generator'))->no()) {
                return null;
            }
            $assertArgs[1] = new Arg($countArg->value);
            $node->args = $assertArgs;
            $this->renameMethod($node);
            return $node;
        }
        if ($comparedExpr instanceof MethodCall && $this->isName($comparedExpr->name, 'count') && $comparedExpr->getArgs() === []) {
            $type = $this->getType($comparedExpr->var);
            if ((new ObjectType('Countable'))->isSuperTypeOf($type)->yes()) {
                $args = $assertArgs;
                $args[1] = new Arg($comparedExpr->var);
                $node->args = $args;
                $this->renameMethod($node);
                return $node;
            }
        }
        return null;
    }
    private function isCountCall(Expr $expr): bool
    {
        if ($expr instanceof FuncCall) {
            return $this->isNames($expr->name, ['count', 'sizeof', 'iterator_count']);
        }
        return $expr instanceof MethodCall && $this->isName($expr->name, 'count');
    }
    /**
     * @param MethodCall|StaticCall $node
     */
    private function renameMethod($node): void
    {
        if ($this->isNames($node->name, ['assertSame', 'assertEquals'])) {
            $node->name = new Identifier('assertCount');
        } elseif ($this->isNames($node->name, ['assertNotSame', 'assertNotEquals'])) {
            $node->name = new Identifier('assertNotCount');
        }
    }
}
