<?php

declare (strict_types=1);
namespace Rector\Pest\Pest30\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\Pest30\Rector\Expression\UsesCompactToPrinterCompactRector\UsesCompactToPrinterCompactRectorTest
 */
final class UsesCompactToPrinterCompactRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=3.0.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated uses()->compact() to pest()->printer()->compact()', [new CodeSample(<<<'CODE_SAMPLE'
uses(TestCase::class)->compact()->in('Feature');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
uses(TestCase::class)->in('Feature');
pest()->printer()->compact();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     * @return Expression[]|null
     */
    public function refactor(Node $node): ?array
    {
        if (!$node->expr instanceof MethodCall) {
            return null;
        }
        $parentMethodCall = null;
        $currentExpr = $node->expr;
        $compactMethodCall = null;
        $compactParentMethodCall = null;
        while ($currentExpr instanceof MethodCall) {
            if ($this->isName($currentExpr->name, 'compact') && $currentExpr->args === []) {
                $compactMethodCall = $currentExpr;
                $compactParentMethodCall = $parentMethodCall;
            }
            $parentMethodCall = $currentExpr;
            $currentExpr = $currentExpr->var;
        }
        if (!$compactMethodCall instanceof MethodCall) {
            return null;
        }
        if (!$currentExpr instanceof FuncCall || !$this->isName($currentExpr, 'uses')) {
            return null;
        }
        if ($compactParentMethodCall instanceof MethodCall) {
            $compactParentMethodCall->var = $compactMethodCall->var;
        } else {
            $node->expr = $compactMethodCall->var;
        }
        $printerCompactMethodCall = new MethodCall(new MethodCall(new FuncCall(new Name('pest')), 'printer'), 'compact');
        return [$node, new Expression($printerCompactMethodCall)];
    }
}
