<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\DeadCode\NodeAnalyzer\CallLikeParamDefaultResolver;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector\RemoveNullArgOnNullDefaultParamRectorTest
 */
final class RemoveNullArgOnNullDefaultParamRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private CallLikeParamDefaultResolver $callLikeParamDefaultResolver;
    public function __construct(ValueResolver $valueResolver, CallLikeParamDefaultResolver $callLikeParamDefaultResolver)
    {
        $this->valueResolver = $valueResolver;
        $this->callLikeParamDefaultResolver = $callLikeParamDefaultResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove default null argument, where null is already a default param value', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function call(ExternalClass $externalClass)
    {
        $externalClass->execute(null);
    }
}

class ExternalClass
{
    public function execute(?SomeClass $someClass = null)
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'

class SomeClass
{
    public function call(ExternalClass $externalClass)
    {
        $externalClass->execute();
    }
}

class ExternalClass
{
    public function execute(?SomeClass $someClass = null)
    {
    }
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class, New_::class, FuncCall::class];
    }
    /**
     * @param MethodCall|StaticCall|New_|FuncCall $node
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\New_|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $args = $node->getArgs();
        if ($args === []) {
            return null;
        }
        if ($node instanceof MethodCall && $this->isSymfonyRequestOrBagGet($node)) {
            return null;
        }
        // named args are handled by RemoveNullNamedArgOnNullDefaultParamRector
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier) {
                return null;
            }
            if ($arg->unpack) {
                return null;
            }
        }
        $nullPositions = $this->callLikeParamDefaultResolver->resolveNullPositions($node);
        if ($nullPositions === []) {
            return null;
        }
        $hasChanged = \false;
        for ($position = count($args) - 1; $position >= 0; --$position) {
            $arg = $args[$position];
            if (!$this->valueResolver->isNull($arg->value)) {
                // a named non-null argument can be skipped over: removing an earlier
                // named null argument still leaves the remaining named arguments validly bound
                if ($arg->name instanceof Identifier) {
                    continue;
                }
                break;
            }
            if (!in_array($position, $nullPositions, \true)) {
                break;
            }
            if ($this->hasComment($arg)) {
                break;
            }
            unset($node->args[$position]);
            $hasChanged = \true;
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    /**
     * explicit default is kept for readability, e.g. $request->query->get('id', null)
     */
    private function isSymfonyRequestOrBagGet(MethodCall $methodCall): bool
    {
        if (!$this->isName($methodCall->name, 'get')) {
            return \false;
        }
        $found = \false;
        foreach (['Symfony\Component\HttpFoundation\Request', 'Symfony\Component\HttpFoundation\ParameterBag', 'Symfony\Component\HttpFoundation\HeaderBag'] as $className) {
            if ($this->isObjectType($methodCall->var, new ObjectType($className))) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function hasComment(Arg $arg): bool
    {
        if ($arg->getComments() !== [] || $arg->value->getComments() !== []) {
            return \true;
        }
        // trailing comment, e.g. "null, // some comment"
        $oldTokens = $this->getFile()->getOldTokens();
        for ($i = $arg->getEndTokenPos() + 1; isset($oldTokens[$i]); ++$i) {
            $token = $oldTokens[$i];
            if ($token->is([\T_COMMENT, \T_DOC_COMMENT])) {
                return \true;
            }
            if (!$token->is([\T_WHITESPACE, ','])) {
                return \false;
            }
        }
        return \false;
    }
}
