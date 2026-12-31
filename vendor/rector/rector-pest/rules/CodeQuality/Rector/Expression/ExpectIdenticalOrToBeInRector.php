<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectIdenticalOrToBeInRector\ExpectIdenticalOrToBeInRectorTest
 */
final class ExpectIdenticalOrToBeInRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of a value identical to one of more constants to toBeIn()', [new CodeSample(<<<'CODE_SAMPLE'
expect($status === 'draft' || $status === 'published')->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($status)->toBeIn(['draft', 'published']);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Return_::class, ArrowFunction::class];
    }
    /**
     * @param Expression|Return_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof Expr) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorMatcher($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorMatcher(MethodCall $methodCall): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $value = null;
        $arrayItems = [];
        foreach ($this->flattenOr($valueCall->getArgs()[0]->value) as $check) {
            if (!$check instanceof Identical) {
                return \false;
            }
            [$checkedValue, $constant] = $this->isConstant($check->left) ? [$check->right, $check->left] : [$check->left, $check->right];
            if (!$this->isConstant($constant)) {
                return \false;
            }
            $value ??= $checkedValue;
            if (!$this->nodeComparator->areNodesEqual($value, $checkedValue)) {
                return \false;
            }
            $arrayItems[] = new ArrayItem($constant);
        }
        if (!$value instanceof Expr || count($arrayItems) < 2 || !$this->expectChainAnalyzer->isRepeatable($value)) {
            return \false;
        }
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value, 'toBeIn', array_merge([new Arg(new Array_($arrayItems))], $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * @return Expr[]
     */
    private function flattenOr(Expr $expr): array
    {
        if (!$expr instanceof BooleanOr) {
            return [$expr];
        }
        return array_merge($this->flattenOr($expr->left), $this->flattenOr($expr->right));
    }
    private function isConstant(Expr $expr): bool
    {
        return $this->expectChainAnalyzer->isLiteral($expr) || $expr instanceof ClassConstFetch;
    }
}
