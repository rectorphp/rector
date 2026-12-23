<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Property;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeVisitor;
use Rector\BetterPhpDocParser\PhpDoc\DoctrineAnnotationTagValueNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\DeadCode\NodeAnalyzer\IncludedFileAnalyzer;
use Rector\DeadCode\NodeAnalyzer\PropertyWriteonlyAnalyzer;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\NodeFinder\PropertyFetchFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\DeadCode\Rector\Property\RemoveUnusedPrivatePropertyRector\RemoveUnusedPrivatePropertyRectorTest
 */
final class RemoveUnusedPrivatePropertyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private PropertyFetchFinder $propertyFetchFinder;
    /**
     * @readonly
     */
    private PropertyWriteonlyAnalyzer $propertyWriteonlyAnalyzer;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private IncludedFileAnalyzer $includedFileAnalyzer;
    public function __construct(PropertyFetchFinder $propertyFetchFinder, PropertyWriteonlyAnalyzer $propertyWriteonlyAnalyzer, PhpDocInfoFactory $phpDocInfoFactory, SideEffectNodeDetector $sideEffectNodeDetector, BetterNodeFinder $betterNodeFinder, IncludedFileAnalyzer $includedFileAnalyzer)
    {
        $this->propertyFetchFinder = $propertyFetchFinder;
        $this->propertyWriteonlyAnalyzer = $propertyWriteonlyAnalyzer;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->includedFileAnalyzer = $includedFileAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unused private properties', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    private $property;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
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
        $hasAnyPrivateProperty = \false;
        foreach ($node->getProperties() as $property) {
            if ($property->isPrivate()) {
                $hasAnyPrivateProperty = \true;
                break;
            }
        }
        if (!$hasAnyPrivateProperty) {
            return null;
        }
        if ($this->shouldSkipClass($node)) {
            return null;
        }
        $hasChanged = \false;
        $soleParamAssignedVars = null;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Property) {
                continue;
            }
            if ($this->shouldSkipProperty($stmt)) {
                continue;
            }
            if (!$this->shouldRemoveProperty($node, $stmt)) {
                continue;
            }
            $propertyName = $this->getName($stmt);
            // removing the assign would leave the constructor parameter unused
            $soleParamAssignedVars ??= $this->resolveSoleParamAssignedVars($node);
            if ($this->isAssignedFromSoleParam($node, $propertyName, $soleParamAssignedVars)) {
                continue;
            }
            if (!$hasChanged && $this->includedFileAnalyzer->hasIncludedFile($node)) {
                return null;
            }
            // remove property
            unset($node->stmts[$key]);
            $this->removePropertyAssigns($node, $propertyName);
            // removed assigns change the constructor param uses
            $soleParamAssignedVars = null;
            $hasChanged = \true;
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    private function shouldSkipProperty(Property $property): bool
    {
        // has some attribute logic
        if ($property->attrGroups !== []) {
            return \true;
        }
        if (count($property->props) !== 1) {
            return \true;
        }
        if (!$property->isPrivate()) {
            return \true;
        }
        // has some possible magic
        if ($property->isStatic()) {
            return \true;
        }
        $propertyPhpDocInfo = $this->phpDocInfoFactory->createFromNode($property);
        if (!$propertyPhpDocInfo instanceof PhpDocInfo) {
            return \false;
        }
        // skip as might contain important metadata
        return $propertyPhpDocInfo->hasByType(DoctrineAnnotationTagValueNode::class);
    }
    private function shouldRemoveProperty(Class_ $class, Property $property): bool
    {
        $propertyName = $this->getName($property);
        $propertyFetches = $this->propertyFetchFinder->findLocalPropertyFetchesByName($class, $propertyName);
        if ($propertyFetches === []) {
            return \true;
        }
        return $this->propertyWriteonlyAnalyzer->arePropertyFetchesExclusivelyBeingAssignedTo($propertyFetches);
    }
    /**
     * @param Expr[] $soleParamAssignedVars
     */
    private function isAssignedFromSoleParam(Class_ $class, string $propertyName, array $soleParamAssignedVars): bool
    {
        $found = \false;
        foreach ($soleParamAssignedVars as $soleParamAssignedVar) {
            if ($this->propertyFetchFinder->isLocalPropertyFetchByName($soleParamAssignedVar, $class, $propertyName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * Assigned vars of assigns that are the only use of a constructor param, found in a single traversal
     *
     * @return Expr[]
     */
    private function resolveSoleParamAssignedVars(Class_ $class): array
    {
        $constructClassMethod = $class->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod || $constructClassMethod->params === []) {
            return [];
        }
        $paramNames = [];
        foreach ($constructClassMethod->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $paramNames[$param->var->name] = \true;
            }
        }
        $variableCountByName = [];
        $assignedVarsByName = [];
        $this->traverseNodesWithCallable((array) $constructClassMethod->stmts, static function (Node $node) use ($paramNames, &$variableCountByName, &$assignedVarsByName) {
            if ($node instanceof Variable && is_string($node->name) && isset($paramNames[$node->name])) {
                $variableCountByName[$node->name] = ($variableCountByName[$node->name] ?? 0) + 1;
                return null;
            }
            if ($node instanceof Assign && $node->expr instanceof Variable && is_string($node->expr->name) && isset($paramNames[$node->expr->name])) {
                $assignedVarsByName[$node->expr->name] = $node->var;
            }
            return null;
        });
        $soleParamAssignedVars = [];
        foreach ($assignedVarsByName as $name => $assignedVar) {
            if ($variableCountByName[$name] === 1) {
                $soleParamAssignedVars[] = $assignedVar;
            }
        }
        return $soleParamAssignedVars;
    }
    private function shouldSkipClass(Class_ $class): bool
    {
        // skip Doctrine static function mapping, properties are mapped in loadMetadata() method
        // @see https://www.doctrine-project.org/projects/doctrine-orm/en/3.6/reference/php-mapping.html#static-function
        if ($class->getMethod('loadMetadata') instanceof ClassMethod) {
            return \true;
        }
        foreach ($class->stmts as $stmt) {
            // unclear what property can be used there
            if ($stmt instanceof TraitUse) {
                return \true;
            }
        }
        return $this->propertyWriteonlyAnalyzer->hasClassDynamicPropertyNames($class);
    }
    private function removePropertyAssigns(Class_ $class, string $propertyName): void
    {
        $this->traverseNodesWithCallable($class, function (Node $node) use ($class, $propertyName) {
            if (!$node instanceof Expression && !$node instanceof Return_) {
                if ($node instanceof Arg && $node->value instanceof Assign) {
                    $assign = $node->value;
                    if ($this->propertyFetchFinder->isLocalPropertyFetchByName($assign->var, $class, $propertyName)) {
                        $node->value = $assign->expr;
                        return $node;
                    }
                }
                return null;
            }
            if (!$node->expr instanceof Assign) {
                return null;
            }
            $assign = $node->expr;
            if (!$this->propertyFetchFinder->isLocalPropertyFetchByName($assign->var, $class, $propertyName)) {
                return null;
            }
            if ($node instanceof Expression) {
                // keep the side effect of the assigned value, e.g. a "new" or a call
                $assignedExpr = $this->cleanCastedExpr($assign->expr);
                if ($this->hasSideEffect($assignedExpr)) {
                    $node->expr = $assignedExpr;
                    return $node;
                }
                return NodeVisitor::REMOVE_NODE;
            }
            $node->expr = $node->expr->expr;
            return $node;
        });
    }
    private function hasSideEffect(Expr $expr): bool
    {
        // function body does not run on assign
        if ($expr instanceof FunctionLike) {
            return \false;
        }
        if ($this->sideEffectNodeDetector->detect($expr)) {
            return \true;
        }
        return $this->betterNodeFinder->hasInstancesOf($expr, [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class]);
    }
    private function cleanCastedExpr(Expr $expr): Expr
    {
        if (!$expr instanceof Cast) {
            return $expr;
        }
        return $this->cleanCastedExpr($expr->expr);
    }
}
