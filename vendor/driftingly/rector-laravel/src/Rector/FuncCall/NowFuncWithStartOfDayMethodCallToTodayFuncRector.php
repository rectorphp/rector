<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\NowFuncWithStartOfDayMethodCallToTodayFuncRector\NowFuncWithStartOfDayMethodCallToTodayFuncRectorTest;
/**
 * @see NowFuncWithStartOfDayMethodCallToTodayFuncRectorTest
 */
final class NowFuncWithStartOfDayMethodCallToTodayFuncRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use today() instead of now()->startOfDay()', [new CodeSample(<<<'CODE_SAMPLE'
$now = now()->startOfDay();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$now = today();
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?FuncCall
    {
        if (!$node->name instanceof Identifier || !$this->isName($node->name, 'startOfDay')) {
            return null;
        }
        if (!$node->var instanceof FuncCall) {
            return null;
        }
        if (!$this->isName($node->var, 'now')) {
            return null;
        }
        return $this->nodeFactory->createFuncCall('today', $node->var->args);
    }
}
