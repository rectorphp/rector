<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\FuncCall\SimplifyFuncGetArgsCountRector\SimplifyFuncGetArgsCountRectorTest
 */
final class SimplifyFuncGetArgsCountRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Simplify count of func_get_args() to func_num_args()', [new CodeSample('count(func_get_args());', 'func_num_args();')]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node, 'count')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $firstArg = $node->getArg('value', 0);
        if (!$firstArg instanceof Arg) {
            return null;
        }
        if (!$firstArg->value instanceof FuncCall) {
            return null;
        }
        $innerFuncCall = $firstArg->value;
        if (!$this->isName($innerFuncCall, 'func_get_args')) {
            return null;
        }
        return $this->nodeFactory->createFuncCall('func_num_args');
    }
}
