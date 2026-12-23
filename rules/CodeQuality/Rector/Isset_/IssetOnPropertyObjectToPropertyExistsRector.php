<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Isset_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Reflection\ReflectionProvider;
use Rector\CodeQuality\NodeAnalyzer\UnsetPropertyNamesResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\Resolver\ClassNameFromObjectTypeResolver;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector\IssetOnPropertyObjectToPropertyExistsRectorTest
 */
final class IssetOnPropertyObjectToPropertyExistsRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private UnsetPropertyNamesResolver $unsetPropertyNamesResolver;
    public function __construct(ReflectionProvider $reflectionProvider, ReflectionResolver $reflectionResolver, ValueResolver $valueResolver, BetterNodeFinder $betterNodeFinder, UnsetPropertyNamesResolver $unsetPropertyNamesResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->reflectionResolver = $reflectionResolver;
        $this->valueResolver = $valueResolver;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->unsetPropertyNamesResolver = $unsetPropertyNamesResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change isset on property object to `property_exists()` and not null check', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    private $x;

    public function run(): void
    {
        isset($this->x);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    private $x;

    public function run(): void
    {
        property_exists($this, 'x') && $this->x !== null;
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
        return [Isset_::class, BooleanNot::class];
    }
    /**
     * @param Isset_|BooleanNot $node
     */
    public function refactor(Node $node): ?Node
    {
        $isNegated = \false;
        if ($node instanceof BooleanNot) {
            if ($node->expr instanceof Isset_) {
                $isNegated = \true;
                $isset = $node->expr;
            } else {
                return null;
            }
        } else {
            $isset = $node;
        }
        $scope = ScopeFetcher::fetch($isset);
        $newNodes = [];
        $hasRefactoredExpr = \false;
        $keptIsset = null;
        foreach ($isset->vars as $issetExpr) {
            $newNode = $this->refactorIssetExpr($issetExpr, $isNegated, $scope);
            if ($newNode instanceof Expr) {
                $newNodes[] = $newNode;
                $hasRefactoredExpr = \true;
                $keptIsset = null;
                continue;
            }
            // keep neighboring expressions together, e.g. isset($first, $second)
            if ($keptIsset instanceof Isset_) {
                $keptIsset->vars[] = $issetExpr;
                continue;
            }
            // keep the check of an expression that is not changed, e.g. isset($this->key, $this->map[$this->key])
            $keptIsset = new Isset_([$issetExpr]);
            $newNodes[] = $isNegated ? new BooleanNot($keptIsset) : $keptIsset;
        }
        if (!$hasRefactoredExpr) {
            return null;
        }
        if ($isNegated && count($newNodes) > 1) {
            // ! isset($a, $b) is true when any of them is not set
            $booleanOr = array_shift($newNodes);
            foreach ($newNodes as $newNode) {
                $booleanOr = new BooleanOr($booleanOr, $newNode);
            }
            return $booleanOr;
        }
        return $this->nodeFactory->createReturnBooleanAnd($newNodes);
    }
    private function isPropertyUnsetInFile(string $propertyName): bool
    {
        $unsets = $this->betterNodeFinder->findInstanceOf($this->getFile()->getNewStmts(), Unset_::class);
        foreach ($unsets as $unset) {
            foreach ($unset->vars as $unsetExpr) {
                if ($unsetExpr instanceof PropertyFetch && $this->isName($unsetExpr->name, $propertyName)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    private function refactorIssetExpr(Expr $issetExpr, bool $isNegated, Scope $scope): ?Expr
    {
        if (!$issetExpr instanceof PropertyFetch) {
            return null;
        }
        // possibly by docblock, dynamic array access
        if ($issetExpr->var instanceof ArrayDimFetch) {
            return null;
        }
        // the scope inside isset() removes null, so use the one of isset() itself
        // reading a property of null is a warning and property_exists() on null a type error
        if (!$scope->getNativeType($issetExpr->var)->isObject()->yes()) {
            return null;
        }
        // has property PHP 7.4 type?
        if ($this->shouldSkipForPropertyTypeDeclaration($issetExpr)) {
            return null;
        }
        // Ignore dynamically accessed properties ($o->$p)
        $propertyFetchName = $this->getName($issetExpr->name);
        if (!is_string($propertyFetchName)) {
            return null;
        }
        $classReflection = $this->matchPropertyTypeClassReflection($issetExpr);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        if ($classReflection->hasNativeMethod(MethodName::ISSET)) {
            return null;
        }
        $isDeclaredProperty = $classReflection->hasInstanceProperty($propertyFetchName) && !$classReflection->isBuiltin();
        // another processed file can unset a property that is not private, reading it then throws or warns
        // checked first, as the result is cached and avoids the whole file traversal below
        if ($isDeclaredProperty && $classReflection->hasNativeProperty($propertyFetchName) && !$classReflection->getNativeProperty($propertyFetchName)->isPrivate() && $this->unsetPropertyNamesResolver->isUnsetInProcessedPaths($propertyFetchName)) {
            return null;
        }
        // reading a property after unset() throws an error or a warning, isset() does not
        if ($this->isPropertyUnsetInFile($propertyFetchName)) {
            return null;
        }
        if (!$isDeclaredProperty) {
            return $this->replaceToPropertyExistsWithNullCheck($issetExpr->var, $propertyFetchName, $issetExpr, $isNegated);
        }
        if ($isNegated) {
            return $this->createIdenticalToNull($issetExpr);
        }
        return $this->createNotIdenticalToNull($issetExpr);
    }
    /**
     * @return \PhpParser\Node\Expr\BinaryOp\BooleanAnd|\PhpParser\Node\Expr\BinaryOp\BooleanOr
     */
    private function replaceToPropertyExistsWithNullCheck(Expr $expr, string $property, PropertyFetch $propertyFetch, bool $isNegated)
    {
        $args = [new Arg($expr), new Arg(new String_($property))];
        $propertyExistsFuncCall = $this->nodeFactory->createFuncCall('property_exists', $args);
        if ($isNegated) {
            $booleanNot = new BooleanNot($propertyExistsFuncCall);
            return new BooleanOr($booleanNot, $this->createIdenticalToNull($propertyFetch));
        }
        return new BooleanAnd($propertyExistsFuncCall, $this->createNotIdenticalToNull($propertyFetch));
    }
    private function createNotIdenticalToNull(PropertyFetch $propertyFetch): NotIdentical
    {
        return new NotIdentical($propertyFetch, $this->nodeFactory->createNull());
    }
    private function shouldSkipForPropertyTypeDeclaration(PropertyFetch $propertyFetch): bool
    {
        if (!$propertyFetch->name instanceof Identifier) {
            return \true;
        }
        $phpPropertyReflection = $this->reflectionResolver->resolvePropertyReflectionFromPropertyFetch($propertyFetch);
        if (!$phpPropertyReflection instanceof PhpPropertyReflection) {
            // the docblock type can be an intersection with a generic parent, e.g. after "instanceof self"
            $classReflection = $this->matchPropertyTypeClassReflection($propertyFetch);
            $propertyName = $propertyFetch->name->toString();
            if (!$classReflection instanceof ClassReflection || !$classReflection->hasNativeProperty($propertyName)) {
                return \false;
            }
            $phpPropertyReflection = $classReflection->getNativeProperty($propertyName);
        }
        // a property without a type is null until it is set, a typed one is uninitialized
        if (!$phpPropertyReflection->hasNativeType()) {
            return \false;
        }
        $propertyType = $phpPropertyReflection->getNativeType();
        if ($propertyType->isNull()->no()) {
            return \true;
        }
        $nativeReflectionProperty = $phpPropertyReflection->getNativeReflection();
        if (!$nativeReflectionProperty->hasDefaultValue()) {
            return \true;
        }
        $defaultValueExpr = $nativeReflectionProperty->getDefaultValueExpression();
        return !$this->valueResolver->isNull($defaultValueExpr);
    }
    private function createIdenticalToNull(PropertyFetch $propertyFetch): Identical
    {
        return new Identical($propertyFetch, $this->nodeFactory->createNull());
    }
    private function matchPropertyTypeClassReflection(PropertyFetch $propertyFetch): ?ClassReflection
    {
        $propertyFetchVarType = $this->getNativeType($propertyFetch->var);
        $className = ClassNameFromObjectTypeResolver::resolve($propertyFetchVarType);
        if ($className === null) {
            return null;
        }
        if ($className === 'stdClass') {
            return null;
        }
        if (!$this->reflectionProvider->hasClass($className)) {
            return null;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        // XML elements resolve properties from the XML document itself
        if ($classReflection->is('SimpleXMLElement')) {
            return null;
        }
        return $classReflection;
    }
}
