<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectCountToHaveCountRector\ExpectCountToHaveCountRectorTest
 */
final class ExpectCountToHaveCountRector extends AbstractRector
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
        return new RuleDefinition('Change expect(count($items))->toBe() to expect($items)->toHaveCount()', [new CodeSample(<<<'CODE_SAMPLE'
expect(count($items))->toBe(2);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($items)->toHaveCount(2);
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
            if ($this->refactorToBe($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorToBe(MethodCall $methodCall): bool
    {
        if (!$this->expectChainAnalyzer->isToBeCall($methodCall)) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if ($valueCall === null || $valueCall->isFirstClassCallable()) {
            return \false;
        }
        $countCall = $valueCall->getArgs()[0]->value;
        if (!$countCall instanceof FuncCall || !$this->isName($countCall, 'count')) {
            return \false;
        }
        // count($items, COUNT_RECURSIVE) counts nested items too
        if (!$this->expectChainAnalyzer->hasPositionalArgs($countCall) || count($countCall->getArgs()) !== 1) {
            return \false;
        }
        $valueCall->args[0] = new Arg($countCall->getArgs()[0]->value);
        $methodCall->name = new Identifier('toHaveCount');
        return \true;
    }
}
