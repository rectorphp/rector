<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\NodeTraverser\SimpleNodeTraverser;
/**
 * Marks by-ref returns IS_INSIDE_BYREF_FUNCTION_LIKE and by-ref variables
 * (IS_BYREF_VAR, IS_DYNAMIC_CALL_ARG_VAR) from a single FunctionLike entry, sharing the one node subscription.
 */
final class ByRefNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * By-ref variable names per entered function-like, tracked during the main traversal,
     * instead of traversing the function-like stmts again on every enter.
     * The first item is for the code outside any function-like
     *
     * @var array<string[]>
     */
    private array $byRefVariableNamesStack = [];
    /**
     * Names of variables passed to a call by a dynamic name, per entered function-like as above
     *
     * @var array<string[]>
     */
    private array $dynamicCallArgNamesStack = [];
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ArrayItem::class, AssignRef::class, CallLike::class, Foreach_::class, FunctionLike::class, Return_::class, Variable::class];
    }
    /**
     * @param Node[] $nodes
     * @return null
     */
    public function beforeTraverse(array $nodes)
    {
        $this->byRefVariableNamesStack = [[]];
        $this->dynamicCallArgNamesStack = [[]];
        return null;
    }
    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof AssignRef) {
            $node->expr->setAttribute(AttributeKey::IS_BYREF_VAR, \true);
            $this->markArrayDimFetchChain($node->expr, AttributeKey::IS_BYREF_VAR);
            // both sides share the same value from now on
            $this->rememberByRefVariable($node->var);
            $this->rememberByRefVariable($node->expr);
            return null;
        }
        // the loop value and the array item are bound to the same value from now on
        if ($node instanceof Foreach_ && $node->byRef) {
            $this->rememberByRefVariable($node->valueVar);
            $this->markArrayDimFetchChain($node->expr, AttributeKey::IS_BYREF_VAR);
            return null;
        }
        if ($node instanceof ArrayItem && $node->byRef) {
            $this->rememberByRefVariable($node->value);
            $this->markArrayDimFetchChain($node->value, AttributeKey::IS_BYREF_VAR);
            return null;
        }
        if ($node instanceof Return_ && $node->expr instanceof Expr && $node->getAttribute(AttributeKey::IS_INSIDE_BYREF_FUNCTION_LIKE) === \true) {
            $this->markArrayDimFetchChain($node->expr, AttributeKey::IS_BYREF_VAR);
            return null;
        }
        if ($node instanceof ArrowFunction && $node->byRef) {
            $this->markArrayDimFetchChain($node->expr, AttributeKey::IS_BYREF_VAR);
        }
        if ($node instanceof Variable) {
            $this->decorateByRefVariable($node);
            return null;
        }
        if (!$node instanceof FunctionLike) {
            return null;
        }
        $this->dynamicCallArgNamesStack[] = [];
        $stmts = $node->getStmts();
        if ($stmts === null) {
            // keep the stack in sync with leaveNode()
            $this->byRefVariableNamesStack[] = [];
            return null;
        }
        $this->decorateByRefReturn($node, $stmts);
        // closure by-ref use is a by-ref variable in the outer function-likes as well
        $closureUseVariableNames = $this->resolveClosureUseIsByRefAttribute($node);
        if ($closureUseVariableNames !== []) {
            foreach ($this->byRefVariableNamesStack as $key => $byRefVariableNames) {
                // the code outside function-likes is never popped, so only a closure created there changes it
                if ($key === 0 && count($this->byRefVariableNamesStack) > 1) {
                    continue;
                }
                $this->byRefVariableNamesStack[$key] = array_merge($byRefVariableNames, $closureUseVariableNames);
            }
        }
        $this->byRefVariableNamesStack[] = array_merge($closureUseVariableNames, $this->resolveParamIsByRefAttribute($node));
        return null;
    }
    /**
     * @return null
     */
    public function leaveNode(Node $node)
    {
        if ($node instanceof FunctionLike) {
            array_pop($this->byRefVariableNamesStack);
            array_pop($this->dynamicCallArgNamesStack);
        }
        // a function, method or class called by a dynamic name is unknown, so it can accept the arg by reference
        // the args are read before the call, so only the variables after it are marked
        if ($node instanceof CallLike && $this->isCalledByDynamicName($node)) {
            foreach ($node->getRawArgs() as $arg) {
                if (!$arg instanceof Arg) {
                    continue;
                }
                $variableName = $this->resolveBaseVariableName($arg->value);
                $lastStackKey = array_key_last($this->dynamicCallArgNamesStack);
                if ($variableName !== null && $lastStackKey !== null) {
                    $this->dynamicCallArgNamesStack[$lastStackKey][] = $variableName;
                }
            }
        }
        return null;
    }
    /**
     * @param Node\Stmt[] $stmts
     */
    private function decorateByRefReturn(FunctionLike $functionLike, array $stmts): void
    {
        if (!$functionLike->returnsByRef()) {
            return;
        }
        SimpleNodeTraverser::decorateWithAttributeValue($stmts, AttributeKey::IS_INSIDE_BYREF_FUNCTION_LIKE, \true);
    }
    /**
     * The value of $item in "$item = &$this->items[$key]" can be changed from another place since then,
     * as can the $items in "$item = &$items[$key]"
     */
    private function rememberByRefVariable(Expr $expr): void
    {
        $variableName = $this->resolveBaseVariableName($expr);
        $lastStackKey = array_key_last($this->byRefVariableNamesStack);
        if ($variableName === null || $lastStackKey === null) {
            return;
        }
        $this->byRefVariableNamesStack[$lastStackKey][] = $variableName;
    }
    private function resolveBaseVariableName(Expr $expr): ?string
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        if (!$expr instanceof Variable || !is_string($expr->name)) {
            return null;
        }
        return $expr->name;
    }
    private function isCalledByDynamicName(CallLike $callLike): bool
    {
        if ($callLike instanceof New_) {
            return $callLike->class instanceof Expr;
        }
        if ($callLike instanceof FuncCall || $callLike instanceof MethodCall || $callLike instanceof NullsafeMethodCall || $callLike instanceof StaticCall) {
            return $callLike->name instanceof Expr;
        }
        return \false;
    }
    private function decorateByRefVariable(Variable $variable): void
    {
        if (!is_string($variable->name)) {
            return;
        }
        foreach ($this->byRefVariableNamesStack as $byRefVariableNames) {
            if (in_array($variable->name, $byRefVariableNames, \true)) {
                $variable->setAttribute(AttributeKey::IS_BYREF_VAR, \true);
                break;
            }
        }
        foreach ($this->dynamicCallArgNamesStack as $dynamicCallArgNames) {
            if (in_array($variable->name, $dynamicCallArgNames, \true)) {
                $variable->setAttribute(AttributeKey::IS_DYNAMIC_CALL_ARG_VAR, \true);
                return;
            }
        }
    }
    /**
     * @return string[]
     */
    private function resolveParamIsByRefAttribute(FunctionLike $functionLike): array
    {
        $byRefVariableNames = [];
        foreach ($functionLike->getParams() as $param) {
            if ($param->byRef && $param->var instanceof Variable && !$param->var->name instanceof Expr) {
                $param->var->setAttribute(AttributeKey::IS_BYREF_VAR, \true);
                /** @var string $paramVarName */
                $paramVarName = $param->var->name;
                $byRefVariableNames[] = $paramVarName;
            }
        }
        return $byRefVariableNames;
    }
    /**
     * @return string[]
     */
    private function resolveClosureUseIsByRefAttribute(FunctionLike $functionLike): array
    {
        if (!$functionLike instanceof Closure) {
            return [];
        }
        $byRefVariableNames = [];
        foreach ($functionLike->uses as $closureUse) {
            if ($closureUse->byRef && !$closureUse->var->name instanceof Expr) {
                $closureUse->var->setAttribute(AttributeKey::IS_BYREF_VAR, \true);
                /** @var string $closureVarName */
                $closureVarName = $closureUse->var->name;
                $byRefVariableNames[] = $closureVarName;
            }
        }
        return $byRefVariableNames;
    }
    /**
     * Marks every array dim fetch in the chain: a write to $array[$key][0] writes to $array[$key] as well
     */
    private function markArrayDimFetchChain(Expr $expr, string $attributeKey): void
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr->setAttribute($attributeKey, \true);
            $expr = $expr->var;
        }
    }
}
