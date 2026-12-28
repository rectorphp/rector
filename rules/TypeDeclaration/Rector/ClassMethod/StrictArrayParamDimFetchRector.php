<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignOpCoalesce;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast\Array_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\NodeTypeResolver\PHPStan\Type\TypeFactory;
use Rector\NodeTypeResolver\TypeComparator\TypeComparator;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VendorLocker\ParentClassMethodTypeOverrideGuard;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector\StrictArrayParamDimFetchRectorTest
 */
final class StrictArrayParamDimFetchRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard;
    /**
     * @readonly
     */
    private TypeComparator $typeComparator;
    /**
     * @readonly
     */
    private TypeFactory $typeFactory;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @var array<string, true>
     */
    private const TYPE_CHECK_FUNCTIONS = ['is_array' => \true, 'is_string' => \true, 'is_int' => \true, 'is_bool' => \true, 'is_float' => \true, 'is_null' => \true, 'is_object' => \true, 'is_callable' => \true, 'is_iterable' => \true, 'is_countable' => \true, 'is_scalar' => \true, 'is_numeric' => \true];
    public function __construct(ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard, TypeComparator $typeComparator, TypeFactory $typeFactory, BetterNodeFinder $betterNodeFinder, PhpDocInfoFactory $phpDocInfoFactory)
    {
        $this->parentClassMethodTypeOverrideGuard = $parentClassMethodTypeOverrideGuard;
        $this->typeComparator = $typeComparator;
        $this->typeFactory = $typeFactory;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add array type based on array dim fetch use', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function resolve($item)
    {
        return $item['name'];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function resolve(array $item)
    {
        return $item['name'];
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
        return [ClassLike::class, Function_::class, Closure::class];
    }
    /**
     * @param ClassLike|Function_|Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof ClassLike) {
            return $this->refactorFunctionLike($node, null) ? $node : null;
        }
        // only callers of a private method inside a class are checked
        $class = $node instanceof Class_ ? $node : null;
        $hasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            if ($this->refactorFunctionLike($classMethod, $class)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    /**
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $node
     */
    private function refactorFunctionLike($node, ?Class_ $class): bool
    {
        // cheap bail - collect untyped params, skip costly parent reflection guards below
        $untypedParamNames = [];
        foreach ($node->getParams() as $param) {
            if ($param->type instanceof Node || $param->variadic) {
                continue;
            }
            $untypedParamNames[] = $this->getName($param);
        }
        if ($untypedParamNames === []) {
            return \false;
        }
        // cheap syntactic bail - no param is dim-fetched at all, skip reflection and type resolution
        if (!$this->hasArrayDimFetchOnParamNames($node, $untypedParamNames)) {
            return \false;
        }
        $hasChanged = \false;
        if ($node instanceof ClassMethod && $this->parentClassMethodTypeOverrideGuard->hasParentClassMethod($node)) {
            return \false;
        }
        if ($node instanceof ClassMethod && $this->parentClassMethodTypeOverrideGuard->isTypeGuardedClass($node)) {
            return \false;
        }
        foreach ($node->getParams() as $position => $param) {
            if ($param->type instanceof Node) {
                continue;
            }
            if ($param->variadic) {
                continue;
            }
            if ($param->default instanceof Expr && !$this->getType($param->default)->isArray()->yes()) {
                continue;
            }
            // the passed variable might not exist yet, then it is null
            if ($param->byRef) {
                continue;
            }
            if (!$this->isParamAccessedArrayDimFetch($param, $node)) {
                continue;
            }
            // a private method is only reachable from inside the class, so all its callers are visible here;
            // skip if any of them passes an ArrayAccess object, which also supports dim fetch
            if ($node instanceof ClassMethod && $class instanceof Class_ && $node->isPrivate() && $this->isCalledWithArrayAccessArg($class, $node, $position)) {
                continue;
            }
            if ($this->isDocumentedAsMixed($node, $param)) {
                continue;
            }
            if ($node instanceof Closure && $this->isClosureWithUnknownArg($node, $position)) {
                continue;
            }
            $param->type = new Identifier('array');
            $hasChanged = \true;
        }
        return $hasChanged;
    }
    /**
     * @param string[] $paramNames
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function hasArrayDimFetchOnParamNames($functionLike, array $paramNames): bool
    {
        if ($functionLike->stmts === null) {
            return \false;
        }
        $hasArrayDimFetch = \false;
        $this->traverseNodesWithCallable($functionLike->stmts, function (Node $node) use ($paramNames, &$hasArrayDimFetch): ?int {
            if ($node instanceof Class_ || $node instanceof FunctionLike) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$node instanceof ArrayDimFetch) {
                return null;
            }
            if (!$node->var instanceof Variable) {
                return null;
            }
            if (!in_array($this->getName($node->var), $paramNames, \true)) {
                return null;
            }
            $hasArrayDimFetch = \true;
            return NodeVisitor::STOP_TRAVERSAL;
        });
        return $hasArrayDimFetch;
    }
    /**
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function isParamAccessedArrayDimFetch(Param $param, $functionLike): bool
    {
        if ($functionLike->stmts === null) {
            return \false;
        }
        $paramName = $this->getName($param);
        $isParamAccessedArrayDimFetch = \false;
        $this->traverseNodesWithCallable($functionLike->stmts, function (Node $node) use ($paramName, &$isParamAccessedArrayDimFetch): ?int {
            if ($node instanceof Class_ || $node instanceof FunctionLike) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($this->shouldStop($node, $paramName)) {
                // force set to false to avoid too early replaced
                $isParamAccessedArrayDimFetch = \false;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            // later dim fetches are on the new value, not on the passed one
            if (!$isParamAccessedArrayDimFetch && $this->isReassignedWithoutParam($node, $paramName)) {
                return NodeVisitor::STOP_TRAVERSAL;
            }
            if (!$node instanceof ArrayDimFetch) {
                return null;
            }
            if (!$node->dim instanceof Expr) {
                return null;
            }
            if (!$node->var instanceof Variable) {
                return null;
            }
            if (!$this->isName($node->var, $paramName)) {
                return null;
            }
            // skip possible strings
            $variableType = $this->getType($node->var);
            if ($variableType->isString()->yes()) {
                // force set to false to avoid too early replaced
                $isParamAccessedArrayDimFetch = \false;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            // skip integer in possibly string type as string can be accessed via int
            $dimType = $this->getType($node->dim);
            if ($dimType->isInteger()->yes() && $variableType->isString()->maybe()) {
                return null;
            }
            $variableType = $this->typeFactory->createMixedPassedOrUnionType([$variableType]);
            if ($variableType instanceof UnionType) {
                $isParamAccessedArrayDimFetch = \false;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            if ($this->isArrayAccess($variableType)) {
                $isParamAccessedArrayDimFetch = \false;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            $isParamAccessedArrayDimFetch = \true;
            return null;
        });
        return $isParamAccessedArrayDimFetch;
    }
    private function isEchoed(Node $node, string $paramName): bool
    {
        if (!$node instanceof Echo_) {
            return \false;
        }
        $found = \false;
        foreach ($node->exprs as $expr) {
            if ($expr instanceof Variable && $this->isName($expr, $paramName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function shouldStop(Node $node, string $paramName): bool
    {
        $nodeToCheck = null;
        if ($node instanceof FuncCall && !$node->isFirstClassCallable() && isset(self::TYPE_CHECK_FUNCTIONS[strtolower((string) $this->getName($node))])) {
            $firstArg = $node->getArg('value', 0);
            $nodeToCheck = $firstArg instanceof Arg ? $firstArg->value : null;
        }
        if ($node instanceof Expression) {
            $nodeToCheck = $node->expr;
        }
        if ($node instanceof Coalesce) {
            $nodeToCheck = $node->left;
        }
        if ($node instanceof AssignOpCoalesce) {
            $nodeToCheck = $node->var;
        }
        if ($this->isMethodCall($paramName, $nodeToCheck)) {
            return \true;
        }
        if ($nodeToCheck instanceof Variable && $this->isName($nodeToCheck, $paramName)) {
            return \true;
        }
        if ($this->isEmptyOrEchoedOrCasted($node, $paramName)) {
            return \true;
        }
        if ($this->isCheckedInCondition($node, $paramName)) {
            return \true;
        }
        if ($this->isPropertyFetchedOnArrayDimFetch($node, $paramName)) {
            return \true;
        }
        if ($this->isInstanceofParam($node, $paramName)) {
            return \true;
        }
        if ($node instanceof BinaryOp && $this->isComparedWithNonArray($node, $paramName)) {
            return \true;
        }
        if ($node instanceof Isset_ && $this->isIssetParam($node, $paramName)) {
            return \true;
        }
        // array cannot be an array key
        if ($node instanceof ArrayDimFetch && $node->dim instanceof Variable && $this->isName($node->dim, $paramName)) {
            return \true;
        }
        return $this->isReassignAndUseAsArg($node, $paramName);
    }
    private function isReassignAndUseAsArg(Node $node, string $paramName): bool
    {
        if (!$node instanceof Assign) {
            return \false;
        }
        if (!$node->var instanceof Variable) {
            return \false;
        }
        if (!$this->isName($node->var, $paramName)) {
            return \false;
        }
        if (!$node->expr instanceof CallLike) {
            return \false;
        }
        // the param can be passed to a nested call, e.g. $text = explode(' ', trim($text));
        /** @var CallLike[] $callLikes */
        $callLikes = $this->betterNodeFinder->findInstanceOf($node->expr, CallLike::class);
        $found = \false;
        foreach ($callLikes as $callLike) {
            if (!$callLike->isPartialFunctionApplication() && array_any($callLike->getArgs(), fn(Arg $arg): bool => $arg->value instanceof Variable && $this->isName($arg->value, $paramName))) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function isReassignedWithoutParam(Node $node, string $paramName): bool
    {
        if (!$node instanceof Assign) {
            return \false;
        }
        if (!$node->var instanceof Variable || !$this->isName($node->var, $paramName)) {
            return \false;
        }
        return !$this->betterNodeFinder->findFirst($node->expr, fn(Node $subNode): bool => $subNode instanceof Variable && $this->isName($subNode, $paramName)) instanceof Node;
    }
    private function isEmptyOrEchoedOrCasted(Node $node, string $paramName): bool
    {
        if ($node instanceof Empty_ && $node->expr instanceof Variable && $this->isName($node->expr, $paramName)) {
            return \true;
        }
        if ($this->isEchoed($node, $paramName)) {
            return \true;
        }
        return $node instanceof Array_ && $node->expr instanceof Variable && $this->isName($node->expr, $paramName);
    }
    /**
     * Same as empty(), the param can be null or false, e.g. if ($param) { ... }
     */
    private function isCheckedInCondition(Node $node, string $paramName): bool
    {
        switch (\true) {
            case $node instanceof If_:
            case $node instanceof ElseIf_:
            case $node instanceof Ternary:
                $exprs = [$node->cond];
                break;
            case $node instanceof While_:
            case $node instanceof Do_:
                $exprs = [$node->cond];
                break;
            case $node instanceof For_:
                $exprs = $node->cond;
                break;
            case $node instanceof BooleanNot:
                $exprs = [$node->expr];
                break;
            case $node instanceof BooleanAnd:
            case $node instanceof BooleanOr:
                $exprs = [$node->left, $node->right];
                break;
            case $node instanceof LogicalAnd:
            case $node instanceof LogicalOr:
                $exprs = [$node->left, $node->right];
                break;
            default:
                $exprs = [];
                break;
        }
        $found = \false;
        foreach ($exprs as $expr) {
            if ($expr instanceof Variable && $this->isName($expr, $paramName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function isPropertyFetchedOnArrayDimFetch(Node $node, string $paramName): bool
    {
        if (!$node instanceof PropertyFetch && !$node instanceof StaticPropertyFetch) {
            return \false;
        }
        $fetchedOn = $node instanceof PropertyFetch ? $node->var : $node->class;
        if (!$fetchedOn instanceof ArrayDimFetch) {
            return \false;
        }
        return $fetchedOn->var instanceof Variable && $this->isName($fetchedOn->var, $paramName);
    }
    private function isInstanceofParam(Node $node, string $paramName): bool
    {
        return $node instanceof Instanceof_ && $node->expr instanceof Variable && $this->isName($node->expr, $paramName);
    }
    private function isIssetParam(Isset_ $isset, string $paramName): bool
    {
        $found = \false;
        foreach ($isset->vars as $expr) {
            if ($expr instanceof Variable && $this->isName($expr, $paramName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * The check tells that the param is not always an array, e.g. $param === null
     */
    private function isComparedWithNonArray(BinaryOp $binaryOp, string $paramName): bool
    {
        if (!$binaryOp instanceof Identical && !$binaryOp instanceof NotIdentical && !$binaryOp instanceof Equal && !$binaryOp instanceof NotEqual) {
            return \false;
        }
        foreach ([[$binaryOp->left, $binaryOp->right], [$binaryOp->right, $binaryOp->left]] as [$expr, $comparedExpr]) {
            if (!$expr instanceof Variable || !$this->isName($expr, $paramName)) {
                continue;
            }
            if ($comparedExpr instanceof ConstFetch || $comparedExpr instanceof Scalar) {
                return \true;
            }
        }
        return \false;
    }
    private function isMethodCall(string $paramName, ?Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return $node->var instanceof Variable && $this->isName($node->var, $paramName);
        }
        return \false;
    }
    /**
     * Explicit "@param mixed" $functionLike accepts anything, including ArrayAccess objects
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function isDocumentedAsMixed($functionLike, Param $param): bool
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($functionLike);
        $paramTagValueNode = ($nullsafeVariable1 = $phpDocInfo) ? $nullsafeVariable1->getParamTagValueByName((string) $this->getName($param)) : null;
        return $paramTagValueNode instanceof ParamTagValueNode && $paramTagValueNode->type instanceof IdentifierTypeNode && strtolower($paramTagValueNode->type->name) === 'mixed';
    }
    /**
     * Closure passed to a call, returned or held in an array is called by unknown code,
     * assigned closure can be called with a non-array value
     */
    private function isClosureWithUnknownArg(Closure $closure, int $position): bool
    {
        $newStmts = $this->getFile()->getNewStmts();
        // e.g. $this->app->bind(Foo::class, function ($app) { ... }); the container passes itself
        /** @var Arg[] $args */
        $args = $this->betterNodeFinder->findInstanceOf($newStmts, Arg::class);
        if (array_any($args, fn(Arg $arg): bool => $arg->value === $closure)) {
            return \true;
        }
        /** @var Return_[] $returns */
        $returns = $this->betterNodeFinder->findInstanceOf($newStmts, Return_::class);
        if (array_any($returns, fn(Return_ $return): bool => $return->expr === $closure)) {
            return \true;
        }
        /** @var ArrayItem[] $arrayItems */
        $arrayItems = $this->betterNodeFinder->findInstanceOf($newStmts, ArrayItem::class);
        if (array_any($arrayItems, fn(ArrayItem $arrayItem): bool => $arrayItem->value === $closure)) {
            return \true;
        }
        /** @var Assign[] $assigns */
        $assigns = $this->betterNodeFinder->findInstanceOf($newStmts, Assign::class);
        $closureAssign = null;
        foreach ($assigns as $assign) {
            if ($assign->expr === $closure) {
                $closureAssign = $assign;
                break;
            }
        }
        if (!$closureAssign instanceof Assign) {
            return \false;
        }
        // e.g. $container['service'] = function ($container) { ... };
        if ($closureAssign->var instanceof ArrayDimFetch) {
            return \true;
        }
        if (!$closureAssign->var instanceof Variable) {
            return \false;
        }
        $variableName = $this->getName($closureAssign->var);
        if ($variableName === null) {
            return \false;
        }
        /** @var FuncCall[] $funcCalls */
        $funcCalls = $this->betterNodeFinder->findInstanceOf($newStmts, FuncCall::class);
        return array_any($funcCalls, function (FuncCall $funcCall) use ($variableName, $position): bool {
            if (!$funcCall->name instanceof Variable || !$this->isName($funcCall->name, $variableName)) {
                return \false;
            }
            if ($funcCall->isPartialFunctionApplication()) {
                return \false;
            }
            $arg = $funcCall->getArgs()[$position] ?? null;
            return $arg instanceof Arg && !$this->getType($arg->value)->isArray()->yes();
        });
    }
    private function isCalledWithArrayAccessArg(Class_ $class, ClassMethod $classMethod, int $position): bool
    {
        $methodName = $this->getName($classMethod);
        $calls = $this->betterNodeFinder->findInstancesOf($class->getMethods(), [MethodCall::class, StaticCall::class]);
        return array_any($calls, function ($call) use ($methodName, $position): bool {
            if ($call->isPartialFunctionApplication()) {
                return \false;
            }
            if (!$this->isName($call->name, $methodName)) {
                return \false;
            }
            $args = $call->getArgs();
            if (!isset($args[$position])) {
                return \false;
            }
            return $this->isArrayAccess($this->getType($args[$position]->value));
        });
    }
    private function isArrayAccess(Type $type): bool
    {
        if (!$type instanceof ObjectType) {
            return \false;
        }
        return $this->typeComparator->isSubtype($type, new ObjectType('ArrayAccess'));
    }
}
