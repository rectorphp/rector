<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectIdenticalToToBeRector\ExpectIdenticalToToBeRectorTest
 */
final class ExpectIdenticalToToBeRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect($a === $b)->toBeTrue() to strict expect($a)->toBe($b)', [new CodeSample(<<<'CODE_SAMPLE'
expect($name === 'Tom')->toBeTrue();
expect($name !== 'Tom')->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($name)->toBe('Tom');
expect($name)->not->toBe('Tom');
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
        if (!$this->isNames($methodCall->name, ['toBeTrue', 'toBeFalse'])) {
            return \false;
        }
        if ($methodCall->isFirstClassCallable() || $this->expectChainAnalyzer->isNot($methodCall->var)) {
            return \false;
        }
        // only the message is allowed
        $args = $methodCall->getArgs();
        if ($args !== [] && !$this->expectChainAnalyzer->hasPositionalArgs($methodCall)) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if ($valueCall === null || $valueCall->isFirstClassCallable()) {
            return \false;
        }
        $comparison = $valueCall->getArgs()[0]->value;
        if (!$comparison instanceof Identical && !$comparison instanceof NotIdentical) {
            return \false;
        }
        [$actual, $expected] = $this->isLiteral($comparison->left) ? [$comparison->right, $comparison->left] : [$comparison->left, $comparison->right];
        if ($comparison instanceof Identical !== $this->isName($methodCall->name, 'toBeTrue')) {
            $methodCall->var = new PropertyFetch($methodCall->var, new Identifier('not'));
        }
        $valueCall->args[0] = new Arg($actual);
        $methodCall->name = new Identifier('toBe');
        $methodCall->args = array_merge([new Arg($expected)], $args);
        return \true;
    }
    private function isLiteral(Expr $expr): bool
    {
        return $expr instanceof Scalar || $expr instanceof ConstFetch;
    }
}
