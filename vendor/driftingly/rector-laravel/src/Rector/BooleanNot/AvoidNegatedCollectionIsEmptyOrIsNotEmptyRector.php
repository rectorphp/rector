<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\BooleanNot;

use PhpParser\Node;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\BooleanNot\AvoidNegatedCollectionIsEmptyOrIsNotEmptyRector\AvoidNegatedCollectionIsEmptyOrIsNotEmptyRectorTest;
/**
 * @see AvoidNegatedCollectionIsEmptyOrIsNotEmptyRectorTest
 */
final class AvoidNegatedCollectionIsEmptyOrIsNotEmptyRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert negated calls to `isEmpty` to `isNotEmpty`, or vice versa.', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Support\Collection;

$collection = new Collection([1, 2, 3]);
! $collection->isEmpty();
! $collection->isNotEmpty();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Support\Collection;

$collection = new Collection([1, 2, 3]);
$collection->isNotEmpty();
$collection->isEmpty();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [BooleanNot::class];
    }
    /**
     * @param  BooleanNot  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        $expr = $node->expr;
        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
            return null;
        }
        if ($this->isName($expr->name, 'isEmpty')) {
            $replacement = 'isNotEmpty';
        } elseif ($this->isName($expr->name, 'isNotEmpty')) {
            $replacement = 'isEmpty';
        } else {
            return null;
        }
        if (!$this->isObjectType($expr->var, new ObjectType('Illuminate\Support\Enumerable'))) {
            return null;
        }
        $expr->name = new Identifier($replacement);
        return $expr;
    }
}
