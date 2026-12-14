<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\FuncCall;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorPrefix202612\Webmozart\Assert\Assert;
/**
 * @see \Rector\Tests\CodeQuality\Rector\FuncCall\SingleInArrayToCompareRector\SingleInArrayToCompareRectorTest
 */
final class SingleInArrayToCompareRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes in_array() with single element to ===', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        if (in_array(strtolower($type), ['$this'], true)) {
            return strtolower($type);
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        if (strtolower($type) === '$this') {
            return strtolower($type);
        }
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
        return [BooleanNot::class, FuncCall::class];
    }
    /**
     * @param BooleanNot|FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof BooleanNot) {
            if (!$node->expr instanceof FuncCall) {
                return null;
            }
            $firstArrayItem = $this->resolveArrayItem($node->expr);
            if (!$firstArrayItem instanceof ArrayItem) {
                return null;
            }
            return $this->processCompare($firstArrayItem, $node->expr, \true);
        }
        $firstArrayItem = $this->resolveArrayItem($node);
        if (!$firstArrayItem instanceof ArrayItem) {
            return null;
        }
        return $this->processCompare($firstArrayItem, $node);
    }
    private function resolveArrayItem(FuncCall $funcCall): ?ArrayItem
    {
        if (!$this->isName($funcCall, 'in_array')) {
            return null;
        }
        if ($funcCall->isPartialFunctionApplication()) {
            return null;
        }
        if (!isset($funcCall->args[1])) {
            return null;
        }
        if (!$funcCall->args[1] instanceof Arg) {
            return null;
        }
        if (!$funcCall->args[1]->value instanceof Array_) {
            return null;
        }
        $arrayNode = $funcCall->args[1]->value;
        if (count($arrayNode->items) !== 1) {
            return null;
        }
        $firstArrayItem = $arrayNode->items[0];
        if (!$firstArrayItem instanceof ArrayItem) {
            return null;
        }
        if ($firstArrayItem->unpack) {
            return null;
        }
        if (!$funcCall->getArg('needle', 0) instanceof Arg) {
            return null;
        }
        return $firstArrayItem;
    }
    private function processCompare(ArrayItem $firstArrayItem, FuncCall $funcCall, bool $isNegated = \false): ?Node
    {
        $firstArrayItemValue = $firstArrayItem->value;
        $firstArg = $funcCall->getArg('needle', 0);
        Assert::isInstanceOf($firstArg, Arg::class);
        $strictArg = $funcCall->getArg('strict', 2);
        if (isset($funcCall->args[2]) && !$strictArg instanceof Arg) {
            // Unpacked arguments may supply strictness at runtime.
            return null;
        }
        if ($strictArg instanceof Arg && !$this->valueResolver->isTrueOrFalse($strictArg->value)) {
            return null;
        }
        if ($strictArg instanceof Arg && $this->valueResolver->isTrue($strictArg->value)) {
            return $isNegated ? new NotIdentical($firstArg->value, $firstArrayItemValue) : new Identical($firstArg->value, $firstArrayItemValue);
        }
        return $isNegated ? new NotEqual($firstArg->value, $firstArrayItemValue) : new Equal($firstArg->value, $firstArrayItemValue);
    }
}
