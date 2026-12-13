<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\PHPUnit\Tests\CodeQuality\Rector\MethodCall\SingleWithConsecutiveToWithRector\SingleWithConsecutiveToWithRectorTest
 */
final class SingleWithConsecutiveToWithRector extends AbstractRector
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
        return new RuleDefinition('Change single-value withConsecutive() to with() call, willReturnOnConsecutiveCalls() to willReturn() call', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function run()
    {
        $this->personServiceMock->expects($this->exactly(3))
            ->method('prepare')
            ->withConsecutive(
                [1],
            );
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function run()
    {
        $this->personServiceMock->expects($this->exactly(3))
            ->method('prepare')
            ->with([1]);
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<MethodCall>>
     */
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
        if (!$this->isNames($node->name, ['withConsecutive', 'willReturnOnConsecutiveCalls'])) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->getRawArgs()) !== 1) {
            return null;
        }
        $firstArg = $node->getArgs()[0];
        // skip as multiple unique values
        if ($firstArg->unpack) {
            return null;
        }
        if ($this->isName($node->name, 'withConsecutive')) {
            $args = $this->createWithArgs($firstArg->value);
            if ($args === null) {
                return null;
            }
            $node->name = new Identifier('with');
        } else {
            $args = [new Arg($firstArg->value)];
            $node->name = new Identifier('willReturn');
        }
        // replace $this->equalsTo() with direct value
        $this->traverseNodesWithCallable($args, function (Node $node): ?Node {
            if (!$node instanceof MethodCall) {
                return null;
            }
            if (!$this->isName($node->name, 'equalTo')) {
                return null;
            }
            return $node->getArgs()[0]->value;
        });
        $node->args = $args;
        return $node;
    }
    /**
     * withConsecutive() takes one array of arguments per call, with() takes the arguments themselves
     *
     * @return Arg[]|null
     */
    private function createWithArgs(Expr $argumentsExpr): ?array
    {
        if (!$argumentsExpr instanceof Array_) {
            return [new Arg($argumentsExpr, \false, \true)];
        }
        $args = [];
        foreach ($argumentsExpr->items as $arrayItem) {
            if ($arrayItem->key instanceof Expr || $arrayItem->byRef) {
                return null;
            }
            $args[] = new Arg($arrayItem->value, \false, $arrayItem->unpack);
        }
        return $args;
    }
}
