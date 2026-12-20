<?php

declare (strict_types=1);
namespace Rector\Php81\Rector\Property;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitor;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeAnalyzer\ParamAnalyzer;
use Rector\NodeManipulator\PropertyFetchAssignManipulator;
use Rector\NodeManipulator\PropertyManipulator;
use Rector\NodeNestingScope\ContextAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStan\ScopeFetcher;
use Rector\Privatization\NodeManipulator\VisibilityManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\MethodName;
use Rector\ValueObject\PhpVersion;
use Rector\ValueObject\Visibility;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php81\Rector\Property\ReadOnlyPropertyRector\ReadOnlyPropertyRectorTest
 */
final class ReadOnlyPropertyRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private PropertyManipulator $propertyManipulator;
    /**
     * @readonly
     */
    private PropertyFetchAssignManipulator $propertyFetchAssignManipulator;
    /**
     * @readonly
     */
    private ParamAnalyzer $paramAnalyzer;
    /**
     * @readonly
     */
    private VisibilityManipulator $visibilityManipulator;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private ContextAnalyzer $contextAnalyzer;
    public function __construct(PropertyManipulator $propertyManipulator, PropertyFetchAssignManipulator $propertyFetchAssignManipulator, ParamAnalyzer $paramAnalyzer, VisibilityManipulator $visibilityManipulator, BetterNodeFinder $betterNodeFinder, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater, ExprAnalyzer $exprAnalyzer, ContextAnalyzer $contextAnalyzer)
    {
        $this->propertyManipulator = $propertyManipulator;
        $this->propertyFetchAssignManipulator = $propertyFetchAssignManipulator;
        $this->paramAnalyzer = $paramAnalyzer;
        $this->visibilityManipulator = $visibilityManipulator;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->contextAnalyzer = $contextAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Decorate read-only property with `readonly` attribute', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function __construct(
        private string $name
    ) {
    }

    public function getName()
    {
        return $this->name;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function __construct(
        private readonly string $name
    ) {
    }

    public function getName()
    {
        return $this->name;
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
        if ($this->shouldSkip($node)) {
            return null;
        }
        $hasChanged = \false;
        $classMethod = $node->getMethod(MethodName::CONSTRUCT);
        $scope = ScopeFetcher::fetch($node);
        if ($classMethod instanceof ClassMethod) {
            foreach ($classMethod->params as $param) {
                $justChanged = $this->refactorParam($node, $classMethod, $param, $scope);
                // different variable to ensure $hasRemoved not replaced
                if ($justChanged instanceof Param) {
                    $hasChanged = \true;
                }
            }
        }
        foreach ($node->getProperties() as $property) {
            $changedProperty = $this->refactorProperty($node, $property, $scope);
            if ($changedProperty instanceof Property) {
                $hasChanged = \true;
            }
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_81;
    }
    private function refactorProperty(Class_ $class, Property $property, Scope $scope): ?Property
    {
        // 1. is property read-only?
        if ($property->isReadonly()) {
            return null;
        }
        if ($property->hooks !== []) {
            return null;
        }
        if ($property->props[0]->default instanceof Expr) {
            return null;
        }
        if (!$property->type instanceof Node) {
            return null;
        }
        if ($property->isStatic()) {
            return null;
        }
        if (!$this->visibilityManipulator->hasVisibility($property, Visibility::PRIVATE)) {
            return null;
        }
        if ($this->propertyManipulator->isPropertyChangeableExceptConstructor($class, $property, $scope)) {
            return null;
        }
        if ($this->propertyFetchAssignManipulator->isAssignedMultipleTimesInConstructor($class, $property)) {
            return null;
        }
        // returned by reference can be mutated outside the class, so it cannot be readonly
        if ($this->isPropertyReturnedByRef($class, (string) $this->getName($property))) {
            return null;
        }
        // changed via reference in foreach, e.g. foreach ($this->items as &$item), so it cannot be readonly
        if ($this->isPropertyChangedInByRefForeach($class, (string) $this->getName($property))) {
            return null;
        }
        // a reference to or from it, e.g. $this->total = &$total, is a fatal error on a readonly property
        if ($this->isPropertyUsedInReference($class, (string) $this->getName($property))) {
            return null;
        }
        // PHPStan trusts the type assigned in constructor over the declared one on readonly property
        if ($this->isTypeNarrowedInConstructor($class, (string) $this->getName($property))) {
            return null;
        }
        $this->visibilityManipulator->makeReadonly($property);
        $this->removeReadOnlyDoc($property);
        return $property;
    }
    /**
     * @param \PhpParser\Node\Param|\PhpParser\Node\Stmt\Property $node
     */
    private function removeReadOnlyDoc($node): void
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($node);
        $readonlyDoc = $phpDocInfo->getByName('readonly');
        if (!$readonlyDoc instanceof PhpDocTagNode) {
            return;
        }
        if (!$readonlyDoc->value instanceof GenericTagValueNode) {
            return;
        }
        if ($readonlyDoc->value->value !== '') {
            return;
        }
        $phpDocInfo->removeByName('readonly');
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($node);
    }
    private function refactorParam(Class_ $class, ClassMethod $classMethod, Param $param, Scope $scope): ?\PhpParser\Node\Param
    {
        if (!$this->visibilityManipulator->hasVisibility($param, Visibility::PRIVATE)) {
            return null;
        }
        if (!$param->type instanceof Node) {
            return null;
        }
        // early check not property promotion and already readonly
        if (!$param->isPromoted() || $this->visibilityManipulator->isReadonly($param)) {
            return null;
        }
        if ($param->hooks !== []) {
            return null;
        }
        if ($this->propertyManipulator->isPropertyChangeableExceptConstructor($class, $param, $scope)) {
            return null;
        }
        if ($param->byRef) {
            return null;
        }
        if ($this->paramAnalyzer->isParamReassign($classMethod, $param)) {
            return null;
        }
        if ($this->isPromotedPropertyAssigned($class, $param)) {
            return null;
        }
        // returned by reference can be mutated outside the class, so it cannot be readonly
        if ($this->isPropertyReturnedByRef($class, (string) $this->getName($param))) {
            return null;
        }
        // changed via reference in foreach, e.g. foreach ($this->items as &$item), so it cannot be readonly
        if ($this->isPropertyChangedInByRefForeach($class, (string) $this->getName($param))) {
            return null;
        }
        // a reference to or from it, e.g. $this->total = &$total, is a fatal error on a readonly property
        if ($this->isPropertyUsedInReference($class, (string) $this->getName($param))) {
            return null;
        }
        $this->visibilityManipulator->makeReadonly($param);
        $this->removeReadOnlyDoc($param);
        return $param;
    }
    /**
     * Constant value makes comparisons always true/false, ignored assign has different type than the declared one
     */
    private function isTypeNarrowedInConstructor(Class_ $class, string $propertyName): bool
    {
        $constructClassMethod = $class->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return \false;
        }
        $assign = $this->betterNodeFinder->findFirst((array) $constructClassMethod->stmts, fn(Node $node): bool => $node instanceof Assign && $node->var instanceof PropertyFetch && $this->isName($node->var->var, 'this') && $this->isName($node->var, $propertyName));
        if (!$assign instanceof Assign) {
            return \false;
        }
        $assignedExpr = $assign->expr;
        while ($assignedExpr instanceof Assign) {
            $assignedExpr = $assignedExpr->expr;
        }
        if (!$this->exprAnalyzer->isDynamicExpr($assignedExpr)) {
            return \true;
        }
        return $this->isIgnoredByPHPStan($assign);
    }
    private function isIgnoredByPHPStan(Assign $assign): bool
    {
        $fileLines = explode("\n", $this->getFile()->getOriginalFileContent());
        // comment on the line above, unless it belongs to another statement
        $previousLine = ltrim($fileLines[$assign->getStartLine() - 2] ?? '');
        if (strpos($previousLine, '@phpstan-ignore') !== \false && preg_match('#^(//|/?\*|\#)#', $previousLine) === 1) {
            return \true;
        }
        for ($line = $assign->getStartLine(); $line <= $assign->getEndLine(); ++$line) {
            if (strpos($fileLines[$line - 1] ?? '', '@phpstan-ignore') !== \false) {
                return \true;
            }
        }
        return \false;
    }
    private function isPropertyReturnedByRef(Class_ $class, string $propertyName): bool
    {
        foreach ($class->getMethods() as $classMethod) {
            if (!$classMethod->byRef) {
                continue;
            }
            $returns = $this->betterNodeFinder->findInstanceOf($classMethod, Return_::class);
            foreach ($returns as $return) {
                if (!$return->expr instanceof Expr) {
                    continue;
                }
                $propertyFetch = $this->betterNodeFinder->findFirst($return->expr, fn(Node $subNode): bool => $subNode instanceof PropertyFetch && $this->isName($subNode->var, 'this') && $this->isName($subNode, $propertyName));
                if ($propertyFetch instanceof PropertyFetch) {
                    return \true;
                }
            }
        }
        return \false;
    }
    private function isPropertyChangedInByRefForeach(Class_ $class, string $propertyName): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $node) use ($propertyName): bool {
            if (!$node instanceof Foreach_) {
                return \false;
            }
            if (!$node->byRef) {
                return \false;
            }
            if (!$node->expr instanceof PropertyFetch) {
                return \false;
            }
            return $this->isName($node->expr->var, 'this') && $this->isName($node->expr, $propertyName);
        });
    }
    private function isPropertyUsedInReference(Class_ $class, string $propertyName): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $node) use ($propertyName): bool {
            if ($node instanceof AssignRef) {
                $referencedExprs = [$node->var, $node->expr];
            } elseif ($node instanceof ArrayItem && $node->byRef) {
                $referencedExprs = [$node->value];
            } else {
                return \false;
            }
            $found = \false;
            foreach ($referencedExprs as $referencedExpr) {
                if ($referencedExpr instanceof PropertyFetch && $this->isName($referencedExpr->var, 'this') && $this->isName($referencedExpr, $propertyName)) {
                    $found = \true;
                    break;
                }
            }
            return $found;
        });
    }
    private function isPromotedPropertyAssigned(Class_ $class, Param $param): bool
    {
        $constructClassMethod = $class->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return \false;
        }
        if (!$param->isPromoted()) {
            return \false;
        }
        $propertyFetch = new PropertyFetch(new Variable('this'), $this->getName($param));
        $isAssigned = \false;
        $this->traverseNodesWithCallable($class->stmts, function (Node $node) use ($propertyFetch, &$isAssigned): ?int {
            if (!$node instanceof Assign) {
                return null;
            }
            if ($this->nodeComparator->areNodesEqual($propertyFetch, $node->var)) {
                $isAssigned = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            return null;
        });
        return $isAssigned;
    }
    private function shouldSkip(Class_ $class): bool
    {
        if ($class->isReadonly()) {
            return \true;
        }
        // not safe
        if ($class->getTraitUses() !== []) {
            return \true;
        }
        // a write like $this->$name = ... can change any property
        if ($this->hasDynamicPropertyWrite($class)) {
            return \true;
        }
        // skip "clone $this" cases, as can create unexpected write to local constructor property
        return $this->hasCloneThis($class);
    }
    private function hasDynamicPropertyWrite(Class_ $class): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $node): bool {
            if ($node instanceof Foreach_) {
                return $this->isDynamicThisPropertyFetch($node->keyVar) || $this->isDynamicThisPropertyFetch($node->valueVar);
            }
            if (!$this->isDynamicThisPropertyFetch($node)) {
                return \false;
            }
            return $this->contextAnalyzer->isLeftPartOfAssign($node) || $this->contextAnalyzer->isChangeableContext($node);
        });
    }
    /**
     * @phpstan-assert-if-true PropertyFetch $node
     */
    private function isDynamicThisPropertyFetch(?Node $node): bool
    {
        if (!$node instanceof PropertyFetch) {
            return \false;
        }
        if ($node->name instanceof Identifier) {
            return \false;
        }
        return $this->isName($node->var, 'this');
    }
    private function hasCloneThis(Class_ $class): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $node): bool {
            if (!$node instanceof Clone_) {
                return \false;
            }
            if (!$node->expr instanceof Variable) {
                return \false;
            }
            return $this->isName($node->expr, 'this');
        });
    }
}
