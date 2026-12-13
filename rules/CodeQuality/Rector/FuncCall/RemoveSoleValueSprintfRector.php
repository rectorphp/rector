<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\FuncCall\RemoveSoleValueSprintfRector\RemoveSoleValueSprintfRectorTest
 */
final class RemoveSoleValueSprintfRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove `sprintf()` wrapper if not needed', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $welcome = 'hello';
        $value = sprintf('%s', $welcome);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $welcome = 'hello';
        $value = $welcome;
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
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node, 'sprintf')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->getRawArgs()) !== 2) {
            return null;
        }
        $firstArg = $node->getArg('format', 0);
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $maskArgument = $firstArg->value;
        if (!$maskArgument instanceof String_) {
            return null;
        }
        if ($maskArgument->value !== '%s') {
            return null;
        }
        $secondArg = $node->getArg('values', 1);
        if (!$secondArg instanceof Arg) {
            return null;
        }
        $valueArgument = $secondArg->value;
        $valueType = $this->getNativeType($valueArgument);
        if (!$valueType->isString()->yes()) {
            return null;
        }
        return $valueArgument;
    }
}
