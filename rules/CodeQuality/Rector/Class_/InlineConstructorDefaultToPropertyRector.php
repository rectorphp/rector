<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Property;
use PHPStan\Reflection\ClassReflection;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\NodeFinder\PropertyFetchFinder;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\StaticTypeMapper;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Class_\InlineConstructorDefaultToPropertyRector\InlineConstructorDefaultToPropertyRectorTest
 */
final class InlineConstructorDefaultToPropertyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PropertyFetchFinder $propertyFetchFinder;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    public function __construct(ExprAnalyzer $exprAnalyzer, BetterNodeFinder $betterNodeFinder, PropertyFetchFinder $propertyFetchFinder, ReflectionResolver $reflectionResolver, StaticTypeMapper $staticTypeMapper)
    {
        $this->exprAnalyzer = $exprAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->propertyFetchFinder = $propertyFetchFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->staticTypeMapper = $staticTypeMapper;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Move property default from constructor to property default', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    private $name;

    public function __construct()
    {
        $this->name = 'John';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    private $name = 'John';

    public function __construct()
    {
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Node
    {
        // A child class may bypass the constructor and depend on the declared property default
        if (!$node->isFinal()) {
            return null;
        }
        $hasChanged = \false;
        $constructClassMethod = $node->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return null;
        }
        if ($constructClassMethod->stmts === null) {
            return null;
        }
        $hasParentConstructCall = \false;
        $usedPropertyNames = [];
        $previousStmt = null;
        $previousKey = null;
        foreach ($constructClassMethod->stmts as $key => $stmt) {
            // inlined assigns are removed, so they do not count
            if ($previousStmt instanceof Stmt && isset($constructClassMethod->stmts[$previousKey])) {
                $stmtPropertyNames = $this->resolveUsedPropertyNames($previousStmt);
                // $this is passed elsewhere, any property can be used from now on
                if ($stmtPropertyNames === null) {
                    break;
                }
                $usedPropertyNames += $stmtPropertyNames;
            }
            $previousStmt = $stmt;
            $previousKey = $key;
            // code that is possibly breaking flow; keep any inlining already done before it
            if ($stmt instanceof If_) {
                break;
            }
            if (!$stmt instanceof Expression) {
                continue;
            }
            if ($this->isParentConstructCall($stmt->expr)) {
                $hasParentConstructCall = \true;
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $assign = $stmt->expr;
            $propertyName = $this->matchAssignedLocalPropertyName($assign);
            if (!is_string($propertyName)) {
                continue;
            }
            $defaultExpr = $assign->expr;
            if ($this->exprAnalyzer->isDynamicExpr($defaultExpr)) {
                continue;
            }
            // parent constructor may set the very same property, keep assign order as is
            if ($hasParentConstructCall && $this->isPropertyDefinedInParentClass($node, $propertyName)) {
                continue;
            }
            // the assign overrides a value that was set or used before, keep assign order as is
            if (isset($usedPropertyNames[$propertyName])) {
                continue;
            }
            $hasPropertyChanged = $this->refactorProperty($node, $propertyName, $defaultExpr, $constructClassMethod, $key);
            if ($hasPropertyChanged) {
                $hasChanged = \true;
            }
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    /**
     * @return array<string, true>|null null if $this is used in other way than a property fetch
     */
    private function resolveUsedPropertyNames(Stmt $stmt): ?array
    {
        $nodes = $this->betterNodeFinder->find($stmt, fn(Node $node): bool => $node instanceof StaticCall || $node instanceof PropertyFetch || $this->isThisVariable($node));
        $thisVariableCount = 0;
        $propertyFetchCount = 0;
        $propertyNames = [];
        foreach ($nodes as $node) {
            if ($node instanceof StaticCall) {
                // e.g. self::load() passes $this as well
                if ($this->isNames($node->class, ['self', 'static', 'parent']) && !$this->isParentConstructCall($node)) {
                    return null;
                }
                continue;
            }
            if (!$node instanceof PropertyFetch) {
                ++$thisVariableCount;
                continue;
            }
            if ($node->name instanceof Identifier && $this->isThisVariable($node->var)) {
                ++$propertyFetchCount;
                $propertyNames[$node->name->toString()] = \true;
            }
        }
        return $thisVariableCount === $propertyFetchCount ? $propertyNames : null;
    }
    /**
     * The assigned value can be converted to the property type, the default value cannot
     */
    private function isAcceptedByType(Node $typeNode, Expr $defaultExpr): bool
    {
        $propertyType = $this->staticTypeMapper->mapPhpParserNodePHPStanType($typeNode);
        return $propertyType->accepts($this->getNativeType($defaultExpr), \true)->yes();
    }
    private function isThisVariable(Node $node): bool
    {
        return $node instanceof Variable && $this->isName($node, 'this');
    }
    private function isParentConstructCall(Expr $expr): bool
    {
        if (!$expr instanceof StaticCall) {
            return \false;
        }
        if (!$this->isName($expr->class, 'parent')) {
            return \false;
        }
        return $this->isName($expr->name, MethodName::CONSTRUCT);
    }
    private function isPropertyDefinedInParentClass(Class_ $class, string $propertyName): bool
    {
        $classReflection = $this->reflectionResolver->resolveClassReflection($class);
        if (!$classReflection instanceof ClassReflection) {
            // unknown parent, keep it safe
            return \true;
        }
        $found = \false;
        foreach ($classReflection->getParents() as $parentClassReflection) {
            if ($parentClassReflection->getNativeReflection()->hasProperty($propertyName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function matchAssignedLocalPropertyName(Assign $assign): ?string
    {
        if (!$assign->var instanceof PropertyFetch) {
            return null;
        }
        $propertyFetch = $assign->var;
        if (!$this->isName($propertyFetch->var, 'this')) {
            return null;
        }
        $propertyName = $this->getName($propertyFetch->name);
        if (!is_string($propertyName)) {
            return null;
        }
        return $propertyName;
    }
    private function isFoundInAnyPropertyHooks(Class_ $class, string $propertyName): bool
    {
        $propertyHooks = array_reduce($class->getProperties(), static fn(array $hooks, Property $property): array => array_merge($hooks, $property->hooks), []);
        return (bool) $this->betterNodeFinder->findFirst($propertyHooks, function (Node $subNode) use ($class, $propertyName): bool {
            if (!$subNode instanceof PropertyFetch) {
                return \false;
            }
            return $this->propertyFetchFinder->isLocalPropertyFetchByName($subNode, $class, $propertyName);
        });
    }
    private function refactorProperty(Class_ $class, string $propertyName, Expr $defaultExpr, ClassMethod $constructClassMethod, int $key): bool
    {
        if ($class->isReadonly()) {
            return \false;
        }
        if ($this->isFoundInAnyPropertyHooks($class, $propertyName)) {
            return \false;
        }
        foreach ($class->stmts as $classStmt) {
            if (!$classStmt instanceof Property) {
                continue;
            }
            // readonly property cannot have default value
            if ($classStmt->isReadonly()) {
                continue;
            }
            foreach ($classStmt->props as $propertyProperty) {
                if (!$this->isName($propertyProperty, $propertyName)) {
                    continue;
                }
                if ($classStmt->type instanceof Node && !$this->isAcceptedByType($classStmt->type, $defaultExpr)) {
                    return \false;
                }
                $propertyProperty->default = $defaultExpr;
                $classStmt->setAttribute(AttributeKey::COMMENTS, array_merge($classStmt->getComments(), isset($constructClassMethod->stmts[$key]) ? $constructClassMethod->stmts[$key]->getComments() : []));
                // remove assign
                unset($constructClassMethod->stmts[$key]);
                return \true;
            }
        }
        return \false;
    }
}
