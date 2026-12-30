<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Empty_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use Rector\PHPStan\ScopeFetcher;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Empty_\EmptyToBlankAndFilledFuncRector\EmptyToBlankAndFilledFuncRectorTest;
/**
 * @see EmptyToBlankAndFilledFuncRectorTest
 */
final class EmptyToBlankAndFilledFuncRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace use of the unsafe empty() function with Laravel\'s safer blank() & filled() functions.', [new CodeSample(<<<'CODE_SAMPLE'
empty([]);
!empty([]);
empty($data['name']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
blank([]);
filled([]);
blank($data['name'] ?? null);
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Empty_::class, BooleanNot::class];
    }
    /**
     * @param  BooleanNot|Empty_  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof BooleanNot) {
            if (!$node->expr instanceof Empty_) {
                return null;
            }
            $method = 'filled';
            $expr = $node->expr->expr;
        } elseif ($node instanceof Empty_) {
            $method = 'blank';
            $expr = $node->expr;
        } else {
            return null;
        }
        // empty() accepts undefined keys, properties and variables, a function argument does not
        if ($this->canBeUndefined($expr, ScopeFetcher::fetch($node))) {
            $expr = new Coalesce($expr, $this->nodeFactory->createNull());
        }
        return $this->nodeFactory->createFuncCall($method, [$expr]);
    }
    private function canBeUndefined(Expr $expr, Scope $scope): bool
    {
        if ($expr instanceof Variable) {
            return !is_string($expr->name) || !$scope->hasVariableType($expr->name)->yes();
        }
        if ($expr instanceof ArrayDimFetch || $expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch || $expr instanceof StaticPropertyFetch) {
            return !$scope->getNativeType(new Isset_([$expr]))->isTrue()->yes();
        }
        return \false;
    }
}
