<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Cast\Bool_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\SimplifyBoolExpectationRector\SimplifyBoolExpectationRectorTest
 */
final class SimplifyBoolExpectationRector extends AbstractRector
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
        return new RuleDefinition('Change a bool cast to toBeTruthy() or toBeFalsy(), and drop a negation of a bool value', [new CodeSample(<<<'CODE_SAMPLE'
expect((bool) $items)->toBeTrue();
expect(! $isActive)->toBeTrue();
expect($isActive)->not->toBeFalse();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($items)->toBeTruthy();
expect($isActive)->toBeFalse();
expect($isActive)->toBeTrue();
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
            if ($this->refactorValue($methodCall) || $this->refactorNot($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorValue(MethodCall $methodCall): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $isTrue = $this->isName($methodCall->name, 'toBeTrue');
        $value = $valueCall->getArgs()[0]->value;
        if ($value instanceof Bool_) {
            $matcherName = $isTrue ? 'toBeTruthy' : 'toBeFalsy';
            $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value->expr, $matcherName, $methodCall->getArgs(), \false);
            return \true;
        }
        // ! turns any value to a bool, toBeTrue() and toBeFalse() check for a bool
        if (!$value instanceof BooleanNot || !$this->getType($value->expr)->isBoolean()->yes()) {
            return \false;
        }
        $matcherName = $isTrue ? 'toBeFalse' : 'toBeTrue';
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value->expr, $matcherName, $methodCall->getArgs(), \false);
        return \true;
    }
    /**
     * Changes ->not->toBeFalse() to ->toBeTrue() on a bool, other values are neither
     */
    private function refactorNot(MethodCall $methodCall): bool
    {
        if (!$this->isNames($methodCall->name, ['toBeTrue', 'toBeFalse']) || $methodCall->isFirstClassCallable()) {
            return \false;
        }
        $not = $methodCall->var;
        if (!$not instanceof PropertyFetch || !$this->expectChainAnalyzer->isNot($not)) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if (!$valueCall instanceof MethodCall && !$valueCall instanceof FuncCall) {
            return \false;
        }
        if (!$this->getType($valueCall->getArgs()[0]->value)->isBoolean()->yes()) {
            return \false;
        }
        $methodCall->var = $not->var;
        $methodCall->name = new Identifier($this->isName($methodCall->name, 'toBeTrue') ? 'toBeFalse' : 'toBeTrue');
        return \true;
    }
}
