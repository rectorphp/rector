<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodingStyle\Rector\FuncCall\ConsistentImplodeRector\ConsistentImplodeRectorTest
 */
final class ConsistentImplodeRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes various implode forms to consistent one', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run(array $items)
    {
        $itemsAsStrings = implode($items);
        $itemsAsStrings = implode($items, '|');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run(array $items)
    {
        $itemsAsStrings = implode('', $items);
        $itemsAsStrings = implode('|', $items);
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
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isNames($node, ['implode', 'join'])) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->getRawArgs()) === 1) {
            $arrayArg = $node->getArg('array', 0);
            if (!$arrayArg instanceof Arg) {
                return null;
            }
            // complete default value ''
            $node->args[1] = $arrayArg;
            $node->args[0] = new Arg(new String_(''));
            return $node;
        }
        if (count($node->getRawArgs()) !== 2) {
            return null;
        }
        $firstArg = $node->getArg('separator', 0);
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $firstArgumentValue = $firstArg->value;
        $firstArgumentType = $this->getNativeType($firstArgumentValue);
        if ($firstArgumentType->isString()->yes()) {
            return null;
        }
        $secondArg = $node->getArg('array', 1);
        if (!$secondArg instanceof Arg) {
            return null;
        }
        if ($this->getNativeType($secondArg->value)->isString()->yes()) {
            $node->args = array_reverse($node->getArgs());
            return $node;
        }
        return null;
    }
}
