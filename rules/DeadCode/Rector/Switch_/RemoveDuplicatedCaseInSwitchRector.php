<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Switch_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use Rector\PhpParser\Printer\BetterStandardPrinter;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Switch_\RemoveDuplicatedCaseInSwitchRector\RemoveDuplicatedCaseInSwitchRectorTest
 */
final class RemoveDuplicatedCaseInSwitchRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BetterStandardPrinter $betterStandardPrinter;
    private bool $hasChanged = \false;
    public function __construct(BetterStandardPrinter $betterStandardPrinter)
    {
        $this->betterStandardPrinter = $betterStandardPrinter;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('2 following switch keys with identical  will be reduced to one result', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        switch ($name) {
             case 'clearHeader':
                 return $this->modifyHeader($node, 'remove');
             case 'clearAllHeaders':
                 return $this->modifyHeader($node, 'replace');
             case 'clearRawHeaders':
                 return $this->modifyHeader($node, 'replace');
             case '...':
                 return 5;
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        switch ($name) {
             case 'clearHeader':
                 return $this->modifyHeader($node, 'remove');
             case 'clearAllHeaders':
             case 'clearRawHeaders':
                 return $this->modifyHeader($node, 'replace');
             case '...':
                 return 5;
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
        return [Switch_::class];
    }
    /**
     * @param Switch_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if (count($node->cases) < 2) {
            return null;
        }
        $this->hasChanged = \false;
        $this->removeDuplicatedCases($node);
        if (!$this->hasChanged) {
            return null;
        }
        return $node;
    }
    private function removeDuplicatedCases(Switch_ $switch): void
    {
        /** @var array<int, Case_[]> $resultByKey */
        $resultByKey = [];
        /** @var int[] $processedCasesKeys */
        $processedCasesKeys = [];
        $fallThroughCasesKeys = $this->resolveFallThroughCasesKeys($switch);
        foreach ($switch->cases as $outerCaseKey => $outerCase) {
            if (in_array($outerCaseKey, $processedCasesKeys)) {
                continue;
            }
            $processedCasesKeys[] = $outerCaseKey;
            if ($outerCase->stmts === []) {
                $resultByKey[$outerCaseKey] = [$outerCase];
                continue;
            }
            /** @var array<int, Case_> */
            $casesWithoutStmts = [];
            /** @var Case_[] $equalCases */
            $equalCases = [];
            // cases left in place between the outer case and the inner one
            $hasCasesBetween = \false;
            $areCasesBetweenStatic = \true;
            // merged cases are placed where the default is, so it stays last
            $anchorKey = $outerCaseKey;
            $isOuterCaseStatic = $this->areCasesStatic([$outerCase]);
            foreach ($switch->cases as $innerCaseKey => $innerCase) {
                if (in_array($innerCaseKey, $processedCasesKeys)) {
                    continue;
                }
                if ($innerCase->stmts === []) {
                    $casesWithoutStmts[$innerCaseKey] = $innerCase;
                    continue;
                }
                $areInnerCasesStatic = $this->areCasesStatic(array_merge($casesWithoutStmts, [$innerCase]));
                // moving a case reached by fall-through would change what the previous case runs into
                if (in_array($innerCaseKey, $fallThroughCasesKeys, \true)) {
                    $hasCasesBetween = \true;
                    $areCasesBetweenStatic = $areCasesBetweenStatic && $areInnerCasesStatic;
                    $casesWithoutStmts = [];
                    continue;
                }
                // cases are evaluated in order, so a case with e.g. a call cannot be moved over another one
                $canBeMoved = !$hasCasesBetween || $areCasesBetweenStatic && $isOuterCaseStatic && $areInnerCasesStatic;
                if ($canBeMoved && $this->areSwitchStmtsEqualsAndWithBreak($outerCase, $innerCase)) {
                    foreach ($casesWithoutStmts + [$innerCaseKey => $innerCase] as $equalCaseKey => $equalCase) {
                        $equalCases[] = $equalCase;
                        $processedCasesKeys[] = $equalCaseKey;
                        if (!$equalCase->cond instanceof Expr) {
                            $anchorKey = $equalCaseKey;
                        }
                    }
                    $innerCase->stmts = [];
                } else {
                    $hasCasesBetween = \true;
                    $areCasesBetweenStatic = $areCasesBetweenStatic && $areInnerCasesStatic;
                }
                $casesWithoutStmts = [];
            }
            if ($equalCases === []) {
                $resultByKey[$outerCaseKey] = [$outerCase];
                continue;
            }
            $this->hasChanged = \true;
            $equalCases[array_key_last($equalCases)]->stmts = $outerCase->stmts;
            $outerCase->stmts = [];
            $resultByKey[$anchorKey] = array_merge([$outerCase], $equalCases);
        }
        ksort($resultByKey);
        $switch->cases = array_merge(...$resultByKey);
    }
    /**
     * @param Case_[] $cases
     */
    private function areCasesStatic(array $cases): bool
    {
        return array_all($cases, static function (Case_ $case): bool {
            $cond = $case->cond instanceof UnaryMinus ? $case->cond->expr : $case->cond;
            return !$cond instanceof Expr || $cond instanceof Scalar || $cond instanceof ConstFetch || $cond instanceof ClassConstFetch;
        });
    }
    /**
     * @return int[]
     */
    private function resolveFallThroughCasesKeys(Switch_ $switch): array
    {
        $fallThroughCasesKeys = [];
        $isPreviousFallingThrough = \false;
        foreach ($switch->cases as $key => $case) {
            if ($case->stmts === []) {
                continue;
            }
            if ($isPreviousFallingThrough) {
                $fallThroughCasesKeys[] = $key;
            }
            $isPreviousFallingThrough = !$this->isTerminatingStmt($case->stmts[array_key_last($case->stmts)]);
        }
        return $fallThroughCasesKeys;
    }
    private function isTerminatingStmt(Stmt $stmt): bool
    {
        if ($stmt instanceof Break_ || $stmt instanceof Return_ || $stmt instanceof Continue_) {
            return \true;
        }
        return $stmt instanceof Expression && $stmt->expr instanceof Throw_;
    }
    private function areSwitchStmtsEqualsAndWithBreak(Case_ $currentCase, Case_ $nextCase): bool
    {
        /**
         * Skip multi no stmts
         * @see rules-tests/DeadCode/Rector/Switch_/RemoveDuplicatedCaseInSwitchRector/Fixture/skip_multi_no_stmts.php.inc
         */
        if ($currentCase->stmts[0] instanceof Break_ && $nextCase->stmts[0] instanceof Break_) {
            return $this->areSwitchStmtsEqualsConsideringComments($currentCase, $nextCase);
        }
        if (count($currentCase->stmts) !== count($nextCase->stmts)) {
            return \false;
        }
        foreach ($currentCase->stmts as $key => $currentStmt) {
            if (!$this->nodeComparator->areNodesEqual($currentStmt, $nextCase->stmts[$key])) {
                return \false;
            }
        }
        $found = \false;
        foreach ($currentCase->stmts as $stmt) {
            if ($stmt instanceof Break_ || $stmt instanceof Return_) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function areSwitchStmtsEqualsConsideringComments(Case_ $currentCase, Case_ $nextCase): bool
    {
        $currentCasePrintResult = $this->betterStandardPrinter->print($currentCase->stmts);
        $nextCasePrintResult = $this->betterStandardPrinter->print($nextCase->stmts);
        return $currentCasePrintResult === $nextCasePrintResult;
    }
}
