<?php

declare (strict_types=1);
namespace Rector\Php70\Rector\Variable;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php70\Rector\Variable\WrapVariableVariableNameInCurlyBracesRector\WrapVariableVariableNameInCurlyBracesRectorTest
 */
final class WrapVariableVariableNameInCurlyBracesRector extends AbstractRector implements MinPhpVersionInterface
{
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_70;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Ensure variable variables and dynamic property and method names are wrapped in curly braces', [new CodeSample(<<<'CODE_SAMPLE'
function run($foo)
{
    global $$foo->bar;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
function run($foo)
{
    global ${$foo->bar};
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
$this->$method($value);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$this->{$method}($value);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Variable::class, PropertyFetch::class, NullsafePropertyFetch::class, MethodCall::class, NullsafeMethodCall::class];
    }
    /**
     * @param Variable|PropertyFetch|NullsafePropertyFetch|MethodCall|NullsafeMethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof Variable) {
            if (!$node->name instanceof Variable || $this->isWrappedInCurlyBraces($node->name)) {
                return null;
            }
            // the printer adds braces around a replaced name
            $node->name = new Variable($node->name->name);
            return $node;
        }
        $nodeName = $node->name;
        if (!$nodeName instanceof PropertyFetch && !$nodeName instanceof Variable) {
            return null;
        }
        if ($node->getEndTokenPos() !== $nodeName->getEndTokenPos()) {
            return null;
        }
        if ($nodeName instanceof PropertyFetch) {
            return new Variable(new PropertyFetch($nodeName->var, $nodeName->name));
        }
        return new Variable(new Variable($nodeName->name));
    }
    private function isWrappedInCurlyBraces(Variable $variable): bool
    {
        $oldTokens = $this->getFile()->getOldTokens();
        $position = $variable->getStartTokenPos() - 1;
        while (isset($oldTokens[$position]) && $oldTokens[$position]->isIgnorable()) {
            --$position;
        }
        // without original tokens, the node is new and printed with braces
        return !isset($oldTokens[$position]) || $oldTokens[$position]->text === '{';
    }
}
