<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\MethodCall\ToBeToSpecificMatcherRector\ToBeToSpecificMatcherRectorTest
 */
final class ToBeToSpecificMatcherRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ValueResolver $valueResolver)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change toBe() with true, false or null to toBeTrue(), toBeFalse() or toBeNull()', [new CodeSample(<<<'CODE_SAMPLE'
expect($isActive)->toBe(true);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($isActive)->toBeTrue();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->expectChainAnalyzer->isToBeCall($node)) {
            return null;
        }
        if (!$this->expectChainAnalyzer->isRootedInExpect($node)) {
            return null;
        }
        $args = $node->getArgs();
        $matcherName = $this->matchMatcherName($args[0]);
        if ($matcherName === null) {
            return null;
        }
        $node->name = new Identifier($matcherName);
        // the message stays
        $node->args = array_slice($args, 1);
        return $node;
    }
    private function matchMatcherName(Arg $arg): ?string
    {
        if ($this->valueResolver->isTrue($arg->value)) {
            return 'toBeTrue';
        }
        if ($this->valueResolver->isFalse($arg->value)) {
            return 'toBeFalse';
        }
        return $this->valueResolver->isNull($arg->value) ? 'toBeNull' : null;
    }
}
