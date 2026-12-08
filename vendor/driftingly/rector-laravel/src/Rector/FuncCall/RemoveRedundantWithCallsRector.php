<?php

namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\RemoveRedundantWithCallsRector\RemoveRedundantWithCallsRectorTest;
/**
 * @see RemoveRedundantWithCallsRectorTest
 */
final class RemoveRedundantWithCallsRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Removes redundant with helper calls', [new CodeSample('with(new Object())->something();', '(new Object())->something();')]);
    }
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    /**
     * @param  FuncCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->name instanceof Name) {
            return null;
        }
        if (!$this->isName($node->name, 'with')) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) < 1 || count($args) > 2) {
            return null;
        }
        if (count($args) === 2) {
            $secondArgumentType = $this->getType($args[1]->value);
            if ($secondArgumentType->isCallable()->no() === \false) {
                return null;
            }
        }
        return $args[0]->value;
    }
}
