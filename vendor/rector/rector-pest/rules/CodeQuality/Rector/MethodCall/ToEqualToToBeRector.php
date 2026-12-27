<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\MethodCall\ToEqualToToBeRector\ToEqualToToBeRectorTest
 */
final class ToEqualToToBeRector extends AbstractRector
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
        return new RuleDefinition('Change loose toEqual() to strict toBe(), when the value is known to have the type of the expected scalar', [new CodeSample(<<<'CODE_SAMPLE'
expect((float) $price)->toEqual(12.5);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect((float) $price)->toBe(12.5);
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
        if (!$this->isName($node->name, 'toEqual') || !$this->expectChainAnalyzer->hasPositionalArgs($node)) {
            return null;
        }
        if (!$this->expectChainAnalyzer->isRootedInExpect($node)) {
            return null;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($node);
        if ($valueCall === null) {
            return null;
        }
        if (!$this->isSameScalarType($node->getArgs()[0]->value, $valueCall->getArgs()[0]->value)) {
            return null;
        }
        $node->name = new Identifier('toBe');
        return $node;
    }
    private function isSameScalarType(Expr $expected, Expr $actual): bool
    {
        $actualType = $this->nodeTypeResolver->getNativeType($actual);
        if ($expected instanceof Int_) {
            return $actualType->isInteger()->yes();
        }
        if ($expected instanceof Float_) {
            return $actualType->isFloat()->yes();
        }
        if ($expected instanceof String_) {
            // numeric strings are compared as numbers, "1.0" equals "1"
            return !is_numeric($expected->value) && $actualType->isString()->yes();
        }
        return $this->valueResolver->isTrueOrFalse($expected) && $actualType->isBoolean()->yes();
    }
}
