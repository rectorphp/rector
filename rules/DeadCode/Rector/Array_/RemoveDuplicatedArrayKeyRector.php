<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Array_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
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
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterStandardPrinter $betterStandardPrinter, ExprAnalyzer $exprAnalyzer, SideEffectNodeDetector $sideEffectNodeDetector, BetterNodeFinder $betterNodeFinder)
    {
        $this->betterStandardPrinter = $betterStandardPrinter;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->betterNodeFinder = $betterNodeFinder;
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
        $hasChanged = \false;
        foreach ($duplicatedArrayItemsGroups as $duplicatedArrayItems) {
            $keys = array_keys($duplicatedArrayItems);
            if ($this->hasConflictingItemBetween($node, $duplicatedArrayItems)) {
                continue;
            }
            // the last value wins, but the key stays at its first position
            $node->items[$keys[0]] = $duplicatedArrayItems[$keys[count($keys) - 1]];
            foreach (array_slice($keys, 1) as $key) {
                unset($node->items[$key]);
            }
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    /**
     * @param array<int, ArrayItem> $duplicatedArrayItems
     */
    private function hasConflictingItemBetween(Array_ $array, array $duplicatedArrayItems): bool
    {
        $positions = array_keys($duplicatedArrayItems);
        $lastPosition = $positions[count($positions) - 1];
        $lastArrayItem = $duplicatedArrayItems[$lastPosition];
        // a value or key that can be changed by the items between
        $isChangeable = $lastArrayItem->key instanceof Variable || $this->exprAnalyzer->isDynamicExpr($lastArrayItem->value);
        for ($position = $positions[0] + 1; $position < $lastPosition; ++$position) {
            $arrayItem = $array->items[$position] ?? null;
            if (!$arrayItem instanceof ArrayItem) {
                continue;
            }
            if ($isChangeable && $this->hasSideEffect($arrayItem->value)) {
                return \true;
            }
            if (isset($duplicatedArrayItems[$position])) {
                continue;
            }
            if ($arrayItem->unpack) {
                return \true;
            }
            // the item may set the same key, so the last value would not win anymore once moved
            if ($arrayItem->key instanceof Expr && !$this->areDifferentLiteralKeys($arrayItem->key, $lastArrayItem->key)) {
                return \true;
            }
        }
        return \false;
    }
    private function hasSideEffect(Expr $expr): bool
    {
        if ($this->sideEffectNodeDetector->detect($expr)) {
            return \true;
        }
        return $this->betterNodeFinder->hasInstancesOf($expr, [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PreDec::class, PostInc::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, Eval_::class, Print_::class, ShellExec::class]);
    }
    private function areDifferentLiteralKeys(Expr $firstKey, ?Expr $secondKey): bool
    {
        if (!$firstKey instanceof String_ && !$firstKey instanceof Int_) {
            return \false;
        }
        if (!$secondKey instanceof String_ && !$secondKey instanceof Int_) {
            return \false;
        }
        // let PHP normalize the keys, as "1" and 1 are the same key
        return array_key_first([$firstKey->value => \true]) !== array_key_first([$secondKey->value => \true]);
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
                if (!!$this->hasSideEffect($arrayItem->value)) {
                    $found = \false;
                    break;
                }
            }
            return $found;
        });
    }
}
