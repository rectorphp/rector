<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
final class ContextNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * PHPUnit, Mockery and Laravel doubles
     *
     * @var string[]
     */
    private const MOCK_EXPECTATION_METHODS = ['method', 'expects', 'allows', 'received', 'shouldreceive', 'shouldnotreceive', 'shouldhavereceived', 'shouldnothavereceived'];
    /**
     * Context is tracked by depth during the main traversal, instead of traversing
     * the loop, try and attribute children again on every enter
     */
    private int $loopDepth = 0;
    private int $tryDepth = 0;
    private int $attributeDepth = 0;
    /**
     * Loops only, without switch, to collect variables assigned in the loop body
     */
    private int $realLoopDepth = 0;
    /**
     * @var array<string, true>
     */
    private array $loopAssignedVariableNames = [];
    /**
     * @var If_[]
     */
    private array $loopIfs = [];
    /**
     * @var array<array{int, array<string, true>, If_[]}>
     */
    private array $outerLoopAssigns = [];
    /**
     * @var list<array{Assign|AssignOp, bool}>
     */
    private array $variableAssigns = [];
    /**
     * Number of variable assigns above each of the open ifs, loops, switches and tries
     *
     * @var int[]
     */
    private array $branchAssignOffsets = [];
    /**
     * @var array<array{list<array{Assign|AssignOp, bool}>, int[]}>
     */
    private array $outerVariableAssigns = [];
    /**
     * Node owning the current constant expression: property or param default, constant or static var
     */
    private ?Node $constExprOwner = null;
    /**
     * @var array<Node|null>
     */
    private array $outerConstExprOwners = [];
    /**
     * @var array<array{int, int}>
     */
    private array $outerLoopAndTryDepths = [];
    /**
     * Whether the enclosing function-like declares a native return type not accepting a Closure
     *
     * @var bool[]
     */
    private array $returnsArrayStack = [];
    /**
     * @var bool[]
     */
    private array $returnsCallableStack = [];
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [
            // all stmts, as any of them can be in a try block
            Stmt::class,
            Arg::class,
            Array_::class,
            ArrayDimFetch::class,
            Assign::class,
            AssignOp::class,
            AssignRef::class,
            Attribute::class,
            BooleanAnd::class,
            Const_::class,
            FunctionLike::class,
            Isset_::class,
            MethodCall::class,
            NullsafeMethodCall::class,
            Param::class,
            PostDec::class,
            PostInc::class,
            PreDec::class,
            PreInc::class,
            PropertyItem::class,
            StaticCall::class,
            StaticVar::class,
        ];
    }
    /**
     * @param Node[] $nodes
     * @return null
     */
    public function beforeTraverse(array $nodes)
    {
        $this->loopDepth = 0;
        $this->tryDepth = 0;
        $this->attributeDepth = 0;
        $this->realLoopDepth = 0;
        $this->loopAssignedVariableNames = [];
        $this->loopIfs = [];
        $this->outerLoopAssigns = [];
        $this->variableAssigns = [];
        $this->branchAssignOffsets = [];
        $this->outerVariableAssigns = [];
        $this->constExprOwner = null;
        $this->outerConstExprOwners = [];
        $this->outerLoopAndTryDepths = [];
        $this->returnsArrayStack = [];
        $this->returnsCallableStack = [];
        return null;
    }
    public function enterNode(Node $node): ?Node
    {
        $this->decorateEnclosingContext($node);
        if ($this->realLoopDepth > 0) {
            $this->collectLoopAssignedVariable($node);
        }
        $this->processVariableAssign($node);
        if ($node instanceof For_ || $node instanceof Foreach_ || $node instanceof While_ || $node instanceof Do_ || $node instanceof Switch_) {
            $this->processContextInLoop($node);
            ++$this->loopDepth;
            $this->branchAssignOffsets[] = count($this->variableAssigns);
            if (!$node instanceof Switch_) {
                ++$this->realLoopDepth;
            }
            return null;
        }
        if ($node instanceof FunctionLike) {
            // function body is not part of the outer constant expression
            $this->outerConstExprOwners[] = $this->constExprOwner;
            $this->constExprOwner = null;
            $this->processReturnType($node);
        }
        if ($node instanceof ClassMethod) {
            $this->processEventsMethod($node);
        }
        if ($node instanceof Const_ || ($node instanceof Param || $node instanceof PropertyItem || $node instanceof StaticVar) && $node->default instanceof Expr) {
            $this->constExprOwner = $node;
        }
        if ($node instanceof Return_ && $node->expr instanceof Array_ && end($this->returnsArrayStack)) {
            $node->expr->setAttribute(AttributeKey::IS_RETURN_NOT_ACCEPTING_CLOSURE, \true);
            return null;
        }
        if ($node instanceof Return_ && $node->expr instanceof Array_ && end($this->returnsCallableStack)) {
            $node->expr->setAttribute(AttributeKey::IS_RETURN_FOR_CALLABLE_TYPE, \true);
            return null;
        }
        if ($node instanceof ArrayDimFetch) {
            $this->processInsideArrayDimFetch($node);
            return null;
        }
        if ($node instanceof Unset_) {
            foreach ($node->vars as $var) {
                $var->setAttribute(AttributeKey::IS_UNSET_VAR, \true);
                $this->markArrayDimFetchChain($var, AttributeKey::IS_UNSET_VAR);
            }
            return null;
        }
        if ($node instanceof TryCatch) {
            ++$this->tryDepth;
            $this->branchAssignOffsets[] = count($this->variableAssigns);
            return null;
        }
        if ($node instanceof Isset_) {
            foreach ($node->vars as $var) {
                $var->setAttribute(AttributeKey::IS_ISSET_VAR, \true);
            }
            return null;
        }
        if ($node instanceof Attribute) {
            ++$this->attributeDepth;
            return null;
        }
        if ($node instanceof Array_) {
            $this->processArrayInSerializedCallableKey($node);
            return null;
        }
        if ($node instanceof MethodCall) {
            $this->processSetFactoryArgument($node);
            $this->processEventHandlerArgs($node);
            $this->processMockWithArgs($node);
            return null;
        }
        if ($node instanceof NullsafeMethodCall || $node instanceof StaticCall) {
            $this->processEventHandlerArgs($node);
            return null;
        }
        if ($node instanceof If_ || $node instanceof Else_ || $node instanceof ElseIf_) {
            $this->processContextInIf($node);
            return null;
        }
        if ($node instanceof Arg) {
            $node->value->setAttribute(AttributeKey::IS_ARG_VALUE, \true);
            if ($node->unpack) {
                $node->value->setAttribute(AttributeKey::IS_UNPACKED_ARG_VALUE, \true);
            }
            return null;
        }
        if ($node instanceof Param) {
            $node->var->setAttribute(AttributeKey::IS_PARAM_VAR, \true);
            return null;
        }
        if ($node instanceof PostDec || $node instanceof PostInc || $node instanceof PreDec || $node instanceof PreInc) {
            $node->var->setAttribute(AttributeKey::IS_INCREMENT_OR_DECREMENT, \true);
            $this->markArrayDimFetchChain($node->var, AttributeKey::IS_INCREMENT_OR_DECREMENT);
            return null;
        }
        if ($node instanceof BooleanAnd) {
            $node->right->setAttribute(AttributeKey::IS_RIGHT_AND, \true);
            return null;
        }
        $this->processContextInClass($node);
        return null;
    }
    /**
     * @return null
     */
    public function leaveNode(Node $node)
    {
        if ($node instanceof For_ || $node instanceof Foreach_ || $node instanceof While_ || $node instanceof Do_ || $node instanceof Switch_) {
            --$this->loopDepth;
            $this->markAssignsInBranch(array_pop($this->branchAssignOffsets));
            if (!$node instanceof Switch_) {
                --$this->realLoopDepth;
                $this->decorateLoopIfs();
            }
            return null;
        }
        if ($node instanceof TryCatch) {
            --$this->tryDepth;
            $this->markAssignsInBranch(array_pop($this->branchAssignOffsets));
            return null;
        }
        if ($node instanceof If_) {
            $this->markAssignsInBranch(array_pop($this->branchAssignOffsets));
            return null;
        }
        // back to the try stmts of the parent TryCatch, see decorateEnclosingContext()
        if ($node instanceof Catch_ || $node instanceof Finally_) {
            ++$this->tryDepth;
            return null;
        }
        if ($node instanceof Attribute) {
            --$this->attributeDepth;
            return null;
        }
        if ($this->constExprOwner === $node) {
            $this->constExprOwner = null;
        }
        if ($node instanceof FunctionLike) {
            array_pop($this->returnsArrayStack);
            array_pop($this->returnsCallableStack);
            $this->constExprOwner = array_pop($this->outerConstExprOwners);
        }
        if ($node instanceof Class_ || $node instanceof FunctionLike) {
            [$this->loopDepth, $this->tryDepth] = array_pop($this->outerLoopAndTryDepths) ?? [0, 0];
            [$this->realLoopDepth, $this->loopAssignedVariableNames, $this->loopIfs] = array_pop($this->outerLoopAssigns) ?? [0, [], []];
            [$this->variableAssigns, $this->branchAssignOffsets] = array_pop($this->outerVariableAssigns) ?? [[], []];
        }
        return null;
    }
    private function decorateEnclosingContext(Node $node): void
    {
        // catch and finally are not part of the try block of their parent TryCatch
        if ($node instanceof Catch_ || $node instanceof Finally_) {
            --$this->tryDepth;
        }
        // nested class or function-like does not belong to outer loop or try block
        if ($node instanceof Class_ || $node instanceof FunctionLike) {
            $this->outerLoopAndTryDepths[] = [$this->loopDepth, $this->tryDepth];
            $this->loopDepth = 0;
            $this->tryDepth = 0;
            $this->outerLoopAssigns[] = [$this->realLoopDepth, $this->loopAssignedVariableNames, $this->loopIfs];
            $this->realLoopDepth = 0;
            $this->loopAssignedVariableNames = [];
            $this->loopIfs = [];
            $this->outerVariableAssigns[] = [$this->variableAssigns, $this->branchAssignOffsets];
            $this->branchAssignOffsets = [];
            // these can read variables of the outer scope
            if (!$node instanceof ArrowFunction && (!$node instanceof Closure || $node->uses === [])) {
                $this->variableAssigns = [];
            }
        } elseif ($this->tryDepth > 0) {
            $node->setAttribute(AttributeKey::IS_IN_TRY_BLOCK, \true);
        }
        if ($this->loopDepth > 0 && ($node instanceof If_ || $node instanceof Break_)) {
            $node->setAttribute(AttributeKey::IS_IN_LOOP_OR_SWITCH, \true);
        }
        if ($this->realLoopDepth > 0 && $node instanceof If_) {
            $this->loopIfs[] = $node;
        }
        if ($this->constExprOwner instanceof Node && $node instanceof Closure) {
            $node->setAttribute(AttributeKey::IS_CLOSURE_IN_CONST_EXPR, \true);
        }
        if ($this->attributeDepth > 0) {
            if ($node instanceof Array_) {
                $node->setAttribute(AttributeKey::IS_ARRAY_IN_ATTRIBUTE, \true);
            }
            if ($node instanceof Closure) {
                $node->setAttribute(AttributeKey::IS_CLOSURE_IN_ATTRIBUTE, \true);
            }
        }
    }
    private function processVariableAssign(Node $node): void
    {
        if ($node instanceof Assign || $node instanceof AssignOp) {
            if ($node->var instanceof Variable && is_string($node->var->name)) {
                $this->variableAssigns[] = [$node, \false];
            }
            return;
        }
        if (!$node instanceof Stmt) {
            return;
        }
        if ($node instanceof If_) {
            if ($this->variableAssigns !== []) {
                $node->setAttribute(AttributeKey::ASSIGNS_ABOVE_IF, $this->variableAssigns);
            }
            $this->branchAssignOffsets[] = count($this->variableAssigns);
            return;
        }
        // the previous branch of the same if, switch or try might not be run
        if ($node instanceof Else_ || $node instanceof ElseIf_ || $node instanceof Case_ || $node instanceof Catch_ || $node instanceof Finally_) {
            $this->markAssignsInBranch(end($this->branchAssignOffsets));
        }
    }
    /**
     * @param int|false|null $offset
     */
    private function markAssignsInBranch($offset): void
    {
        $assignCount = count($this->variableAssigns);
        for ($i = (int) $offset; $i < $assignCount; ++$i) {
            $this->variableAssigns[$i][1] = \true;
        }
    }
    private function processReturnType(FunctionLike $functionLike): void
    {
        $returnsArray = $this->isArrayNotAcceptingClosureType($functionLike->getReturnType());
        $this->returnsArrayStack[] = $returnsArray;
        if ($returnsArray && $functionLike instanceof ArrowFunction && $functionLike->expr instanceof Array_) {
            $functionLike->expr->setAttribute(AttributeKey::IS_RETURN_NOT_ACCEPTING_CLOSURE, \true);
        }
        $returnsCallable = $this->isCallableType($functionLike->getReturnType());
        $this->returnsCallableStack[] = $returnsCallable;
        if ($returnsCallable && $functionLike instanceof ArrowFunction && $functionLike->expr instanceof Array_) {
            $functionLike->expr->setAttribute(AttributeKey::IS_RETURN_FOR_CALLABLE_TYPE, \true);
        }
    }
    /**
     * @param ComplexType|Identifier|Name|null $type
     */
    private function isCallableType($type): bool
    {
        if ($type instanceof NullableType) {
            $type = $type->type;
        }
        return $type instanceof Identifier && $type->toLowerString() === 'callable';
    }
    /**
     * @param ComplexType|Identifier|Name|null $type
     */
    private function isArrayNotAcceptingClosureType($type): bool
    {
        if ($type instanceof NullableType) {
            $type = $type->type;
        }
        $types = $type instanceof UnionType ? $type->types : [$type];
        $typeNames = [];
        foreach ($types as $singleType) {
            if (!$singleType instanceof Identifier && !$singleType instanceof Name) {
                return \false;
            }
            $typeNames[] = strtolower($singleType->toString());
        }
        if (array_intersect($typeNames, ['callable', 'closure', 'mixed', 'object']) !== []) {
            return \false;
        }
        return array_intersect($typeNames, ['array', 'iterable']) !== [];
    }
    private function processInsideArrayDimFetch(ArrayDimFetch $arrayDimFetch): void
    {
        if ($arrayDimFetch->var instanceof PropertyFetch || $arrayDimFetch->var instanceof StaticPropertyFetch) {
            $arrayDimFetch->var->setAttribute(AttributeKey::INSIDE_ARRAY_DIM_FETCH, \true);
        }
    }
    private function processContextInClass(Node $node): void
    {
        if ($node instanceof Class_) {
            if ($node->extends instanceof FullyQualified) {
                $node->extends->setAttribute(AttributeKey::IS_CLASS_EXTENDS, \true);
            }
            foreach ($node->implements as $implement) {
                $implement->setAttribute(AttributeKey::IS_CLASS_IMPLEMENT, \true);
            }
        }
    }
    /**
     * The array is data, not a callable to convert: 'callback'/'factory' keyed item holds
     * a [$value, 'method'] pair likely to be serialized as a string.
     */
    private function processArrayInSerializedCallableKey(Array_ $array): void
    {
        foreach ($array->items as $arrayItem) {
            if (!$arrayItem instanceof ArrayItem) {
                continue;
            }
            if (!$arrayItem->key instanceof String_) {
                continue;
            }
            if (!in_array($arrayItem->key->value, ['callback', 'factory', 'validation_groups'], \true)) {
                continue;
            }
            if ($arrayItem->value instanceof Array_) {
                $arrayItem->value->setAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE, \true);
            }
        }
    }
    /**
     * Symfony's Definition::setFactory() does not accept a first class callable,
     * keep the [$value, 'method'] array as is.
     */
    private function processSetFactoryArgument(MethodCall $methodCall): void
    {
        if (!$methodCall->name instanceof Identifier) {
            return;
        }
        if ($methodCall->name->toString() !== 'setFactory') {
            return;
        }
        $firstArg = $methodCall->args[0] ?? null;
        if (!$firstArg instanceof Arg) {
            return;
        }
        if ($firstArg->value instanceof Array_) {
            $firstArg->value->setAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE, \true);
        }
    }
    /**
     * Event handlers are removed by identity, e.g. Yii's off() or Symfony's removeListener() compare with ===.
     * An array callable is equal by value, each first class callable is a new Closure, so keep the array.
     * @param MethodCall|NullsafeMethodCall|StaticCall $call
     */
    private function processEventHandlerArgs($call): void
    {
        if (!$call->name instanceof Identifier) {
            return;
        }
        if (!in_array($call->name->toLowerString(), ['on', 'off', 'addlistener', 'removelistener'], \true)) {
            return;
        }
        if ($call->isPartialFunctionApplication()) {
            return;
        }
        foreach ($call->getArgs() as $arg) {
            if ($arg->value instanceof Array_) {
                $arg->value->setAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE, \true);
            }
        }
    }
    /**
     * Mock compares with() args with the passed ones, e.g. $mock->expects('call')->with([$object, 'run']).
     * A first class callable is never equal to the array, so keep the array.
     */
    private function processMockWithArgs(MethodCall $methodCall): void
    {
        if (!$methodCall->name instanceof Identifier || $methodCall->name->toLowerString() !== 'with') {
            return;
        }
        if ($methodCall->isPartialFunctionApplication() || !$this->isMockExpectation($methodCall->var)) {
            return;
        }
        foreach ($methodCall->getArgs() as $arg) {
            if ($arg->value instanceof Array_) {
                $arg->value->setAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE, \true);
            }
        }
    }
    private function isMockExpectation(Expr $expr): bool
    {
        while ($expr instanceof MethodCall) {
            if ($expr->name instanceof Identifier && in_array($expr->name->toLowerString(), self::MOCK_EXPECTATION_METHODS, \true)) {
                return \true;
            }
            $expr = $expr->var;
        }
        return \false;
    }
    /**
     * Yii's Behavior::detach() calls events() again and passes each handler to off(), keep the arrays.
     */
    private function processEventsMethod(ClassMethod $classMethod): void
    {
        if ($classMethod->name->toLowerString() !== 'events' || $classMethod->stmts === null) {
            return;
        }
        $arrays = (new NodeFinder())->findInstanceOf($classMethod->stmts, Array_::class);
        foreach ($arrays as $array) {
            $array->setAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE, \true);
        }
    }
    /**
     * @param Else_|ElseIf_|If_ $node
     */
    private function processContextInIf($node): void
    {
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof Break_) {
                $stmt->setAttribute(AttributeKey::IS_IN_IF, \true);
            }
        }
    }
    /**
     * @param Do_|For_|Foreach_|Switch_|While_ $node
     */
    private function processContextInLoop($node): void
    {
        if ($node instanceof Foreach_) {
            if ($node->keyVar instanceof Variable) {
                $node->keyVar->setAttribute(AttributeKey::IS_VARIABLE_LOOP, \true);
            }
            $node->valueVar->setAttribute(AttributeKey::IS_VARIABLE_LOOP, \true);
        }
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
    private function collectLoopAssignedVariable(Node $node): void
    {
        if ($node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef || $node instanceof PostDec || $node instanceof PostInc || $node instanceof PreDec || $node instanceof PreInc) {
            $this->collectAssignedVariable($node->var);
            return;
        }
        if ($node instanceof Unset_) {
            foreach ($node->vars as $var) {
                $this->collectAssignedVariable($var);
            }
        }
    }
    private function collectAssignedVariable(Expr $expr): void
    {
        if ($expr instanceof List_ || $expr instanceof Array_) {
            foreach ($expr->items as $item) {
                if ($item instanceof ArrayItem) {
                    $this->collectAssignedVariable($item->value);
                }
            }
            return;
        }
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        if ($expr instanceof Variable && is_string($expr->name)) {
            $this->loopAssignedVariableNames[$expr->name] = \true;
        }
    }
    /**
     * On leaving the outermost loop, all its assigns are known, including the ones after the if
     */
    private function decorateLoopIfs(): void
    {
        if ($this->realLoopDepth > 0) {
            return;
        }
        $variableNames = array_keys($this->loopAssignedVariableNames);
        foreach ($this->loopIfs as $loopIf) {
            $loopIf->setAttribute(AttributeKey::LOOP_ASSIGNED_VARIABLE_NAMES, $variableNames);
        }
        $this->loopAssignedVariableNames = [];
        $this->loopIfs = [];
    }
}
