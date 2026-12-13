<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Array_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\PhpParser\Printer\BetterStandardPrinter;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Array_\RemoveDuplicatedArrayKeyRector\RemoveDuplicatedArrayKeyRectorTest
 */
final class RemoveDuplicatedArrayKeyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BetterStandardPrinter $betterStandardPrinter;
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    public function __construct(BetterStandardPrinter $betterStandardPrinter, ExprAnalyzer $exprAnalyzer, SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->betterStandardPrinter = $betterStandardPrinter;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove duplicated key in defined arrays', [new CodeSample(<<<'CODE_SAMPLE'
$item = [
    1 => 'A',
    1 => 'B'
];
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$item = [
    1 => 'B'
];
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Array_::class];
    }
    /**
     * @param Array_ $node
     */
    public function refactor(Node $node): ?Node
    {
        $duplicatedArrayItemsGroups = $this->resolveDuplicatedArrayItemsGroups($node);
        if ($duplicatedArrayItemsGroups === []) {
            return null;
        }
        foreach ($duplicatedArrayItemsGroups as $duplicatedArrayItems) {
            $keys = array_keys($duplicatedArrayItems);
            // the last value wins, but the key stays at its first position
            $node->items[$keys[0]] = $duplicatedArrayItems[$keys[count($keys) - 1]];
            foreach (array_slice($keys, 1) as $key) {
                unset($node->items[$key]);
            }
        }
        return $node;
    }
    /**
     * @return array<array<int, ArrayItem>> items with the same key, by their position in the array
     */
    private function resolveDuplicatedArrayItemsGroups(Array_ $array): array
    {
        $arrayItemsByKeys = [];
        foreach ($array->items as $position => $arrayItem) {
            if (!$arrayItem instanceof ArrayItem) {
                continue;
            }
            if (!$arrayItem->key instanceof Expr) {
                continue;
            }
            // local variable is mostly fine, other dynamic, just skip
            if (!$arrayItem->key instanceof Variable && $this->exprAnalyzer->isDynamicExpr($arrayItem->key)) {
                continue;
            }
            $keyValue = $this->betterStandardPrinter->print($arrayItem->key);
            $arrayItemsByKeys[$keyValue][$position] = $arrayItem;
        }
        return $this->filterItemsWithSameKey($arrayItemsByKeys);
    }
    /**
     * @param array<string, array<int, ArrayItem>> $arrayItemsByKeys
     * @return array<array<int, ArrayItem>>
     */
    private function filterItemsWithSameKey(array $arrayItemsByKeys): array
    {
        return array_filter($arrayItemsByKeys, function (array $arrayItems): bool {
            if (count($arrayItems) <= 1) {
                return \false;
            }
            $firstKey = current($arrayItems)->key;
            if ($firstKey instanceof PreInc || $firstKey instanceof PreDec) {
                return \false;
            }
            $found = \true;
            foreach ($arrayItems as $arrayItem) {
                if (!!$this->sideEffectNodeDetector->detect($arrayItem->value)) {
                    $found = \false;
                    break;
                }
            }
            return $found;
        });
    }
}
