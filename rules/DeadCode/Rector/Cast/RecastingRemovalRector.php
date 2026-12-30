<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Cast;

use PhpParser\Node\VariadicPlaceholder;
use PhpParser\Node\ArgPlaceholder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Cast\Array_;
use PhpParser\Node\Expr\Cast\Bool_;
use PhpParser\Node\Expr\Cast\Double;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\Cast\Object_;
use PhpParser\Node\Expr\Cast\String_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeAnalyzer\PropertyFetchAnalyzer;
use Rector\NodeAnalyzer\VariableAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Cast\RecastingRemovalRector\RecastingRemovalRectorTest
 */
final class RecastingRemovalRector extends AbstractRector
{
    /**
     * @readonly
     */
    private PropertyFetchAnalyzer $propertyFetchAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private VariableAnalyzer $variableAnalyzer;
    /**
     * @var array<class-string<Node>, class-string<Type>>
     */
    private const CAST_CLASS_TO_NODE_TYPE = [String_::class => StringType::class, Bool_::class => BooleanType::class, Array_::class => ArrayType::class, Int_::class => IntegerType::class, Object_::class => ObjectType::class, Double::class => FloatType::class];
    public function __construct(PropertyFetchAnalyzer $propertyFetchAnalyzer, ReflectionResolver $reflectionResolver, ExprAnalyzer $exprAnalyzer, VariableAnalyzer $variableAnalyzer)
    {
        $this->propertyFetchAnalyzer = $propertyFetchAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->variableAnalyzer = $variableAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove recasting of the same type', [new CodeSample(<<<'CODE_SAMPLE'
$string = '';
$string = (string) $string;

$array = [];
$array = (array) $array;
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$string = '';

$array = [];
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Cast::class];
    }
    /**
     * @param Expression|Cast $node
     * @return Node|NodeVisitor::REMOVE_NODE|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof Expression) {
            return $this->refactorSelfAssign($node);
        }
        return $this->refactorCast($node);
    }
    /**
     * Remove "$value = (string) $value;" as a whole, instead of leaving "$value = $value;"
     *
     * @return NodeVisitor::REMOVE_NODE|null
     */
    private function refactorSelfAssign(Expression $expression): ?int
    {
        if (!$expression->expr instanceof Assign) {
            return null;
        }
        $assign = $expression->expr;
        if (!$assign->expr instanceof Cast) {
            return null;
        }
        if (!$assign->var instanceof Variable || !$assign->expr->expr instanceof Variable) {
            return null;
        }
        if (!$this->nodeComparator->areNodesEqual($assign->var, $assign->expr->expr)) {
            return null;
        }
        if (!$this->refactorCast($assign->expr) instanceof Expr) {
            return null;
        }
        return NodeVisitor::REMOVE_NODE;
    }
    private function refactorCast(Cast $node): ?Expr
    {
        $nodeClass = get_class($node);
        if (!isset(self::CAST_CLASS_TO_NODE_TYPE[$nodeClass])) {
            return null;
        }
        $nodeType = $this->nodeTypeResolver->getNativeType($node->expr);
        if ($nodeType instanceof MixedType) {
            return null;
        }
        if ($nodeType instanceof ConstantArrayType && $nodeClass === Array_::class) {
            if ($this->shouldSkip($node->expr)) {
                return null;
            }
            if ($this->shouldSkipCall($node->expr)) {
                return null;
            }
            return $this->removeCast($node);
        }
        $sameNodeType = self::CAST_CLASS_TO_NODE_TYPE[$nodeClass];
        if (!$nodeType instanceof $sameNodeType) {
            return null;
        }
        if ($node instanceof String_ && $this->isArrayKey($node->expr)) {
            return null;
        }
        if ($this->shouldSkip($node->expr)) {
            return null;
        }
        if ($this->shouldSkipCall($node->expr)) {
            return null;
        }
        return $this->removeCast($node);
    }
    /**
     * PHP turns a numeric string array key to int, even if the type of the key is string
     */
    private function isArrayKey(Expr $expr): bool
    {
        $iteratedExpr = $expr->getAttribute(AttributeKey::FOREACH_KEY_ITERATED_EXPR);
        if (!$iteratedExpr instanceof Expr) {
            return \false;
        }
        return !$this->getType($iteratedExpr)->isArray()->no();
    }
    /**
     * Reprint the expression, so the printer adds parentheses only where the operator precedence needs them
     */
    private function removeCast(Cast $cast): Expr
    {
        $expr = $cast->expr;
        $expr->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        return $expr;
    }
    private function shouldSkipCall(Expr $expr): bool
    {
        if (!$expr instanceof MethodCall && !$expr instanceof StaticCall) {
            return \false;
        }
        $type = $this->nodeTypeResolver->getNativeType($expr);
        return $type instanceof MixedType && !$type->isExplicitMixed();
    }
    /**
     * The type of a native function call can come only from a docblock of its argument, e.g. end($values) of string[] $values
     */
    private function isTypedByDocblockArg(FuncCall $funcCall): bool
    {
        $scope = ScopeFetcher::fetch($funcCall);
        if (!$scope->getNativeType($funcCall) instanceof MixedType) {
            return \false;
        }
        $found = \false;
        foreach ($funcCall->args as $arg) {
            if ($arg instanceof Arg && !$scope->getType($arg->value)->equals($scope->getNativeType($arg->value))) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function shouldSkip(Expr $expr): bool
    {
        // array dim fetch value can be anything, the type is often inaccurate
        if ($expr instanceof ArrayDimFetch) {
            return \true;
        }
        // same for its fallback, e.g. $values['key'] ?? ''
        if ($expr instanceof Coalesce && $expr->left instanceof ArrayDimFetch) {
            return \true;
        }
        if ($expr instanceof FuncCall && $this->isTypedByDocblockArg($expr)) {
            return \true;
        }
        // value can be changed from outside, e.g. after a closure is created
        if ($expr instanceof Variable && $this->variableAnalyzer->isUsedByReference($expr)) {
            return \true;
        }
        $type = $this->getType($expr);
        if ($type instanceof UnionType) {
            foreach ($type->getTypes() as $unionedType) {
                if ($unionedType instanceof MixedType) {
                    return \true;
                }
            }
        }
        if (!$this->propertyFetchAnalyzer->isPropertyFetch($expr)) {
            return $this->exprAnalyzer->isNonTypedFromParam($expr);
        }
        $phpPropertyReflection = $this->reflectionResolver->resolvePropertyReflectionFromPropertyFetch($expr);
        if (!$phpPropertyReflection instanceof PhpPropertyReflection) {
            return \true;
        }
        $nativeType = $phpPropertyReflection->getNativeType();
        return $nativeType instanceof MixedType;
    }
}
