<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\TypeDeclarationDocblocks\NodeFinder\ReturnNodeFinder;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\ModelAnalyzer;
use RectorLaravel\Tests\Rector\Class_\NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector\NewEloquentBuilderMethodToUseEloquentBuilderAttributeRectorTest;
/**
 * @see NewEloquentBuilderMethodToUseEloquentBuilderAttributeRectorTest
 */
final class NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @readonly
     */
    private ReturnNodeFinder $returnNodeFinder;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private ModelAnalyzer $modelAnalyzer;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer, ReturnNodeFinder $returnNodeFinder, ReflectionResolver $reflectionResolver, ModelAnalyzer $modelAnalyzer, ReflectionProvider $reflectionProvider)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
        $this->returnNodeFinder = $returnNodeFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->modelAnalyzer = $modelAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=13.31');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model newEloquentBuilder method or $builder property to use the UseEloquentBuilder attribute', [new CodeSample(<<<'CODE_SAMPLE'
use App\Builders\UserBuilder;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    public function newEloquentBuilder($query): UserBuilder
    {
        return new UserBuilder($query);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use App\Builders\UserBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

#[UseEloquentBuilder(UserBuilder::class)]
class User extends Model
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
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder')) {
            return null;
        }
        $newEloquentBuilderMethod = $node->getMethod('newEloquentBuilder');
        $builderProperty = $node->getProperty('builder');
        if (!$newEloquentBuilderMethod instanceof ClassMethod && !$builderProperty instanceof Property) {
            return null;
        }
        if ($newEloquentBuilderMethod instanceof ClassMethod && $builderProperty instanceof Property) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        // the attribute is only read by Model::newEloquentBuilder(), so it must be what runs once the method is removed
        if (!$this->modelAnalyzer->isInheritedFromBaseModel($classReflection, 'newEloquentBuilder')) {
            return null;
        }
        // an inherited attribute beats static::$builder, so converting the property would change the builder
        if ($newEloquentBuilderMethod instanceof ClassMethod) {
            $replacedStmt = $newEloquentBuilderMethod;
            $builderClass = $this->resolveBuilderClassFromMethod($newEloquentBuilderMethod);
        } elseif ($builderProperty instanceof Property && !$this->inheritsUseEloquentBuilderAttribute($classReflection)) {
            $replacedStmt = $builderProperty;
            $builderClass = $this->resolveBuilderClassFromProperty($builderProperty);
        } else {
            return null;
        }
        if (!$builderClass instanceof ClassConstFetch || !$this->isEloquentBuilderSubclass($builderClass)) {
            return null;
        }
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder'), [new Arg($builderClass)])]);
        $this->removeStmt($node, $replacedStmt);
        return $node;
    }
    private function resolveBuilderClassFromMethod(ClassMethod $classMethod): ?ClassConstFetch
    {
        if ($classMethod->stmts === null || count($classMethod->stmts) !== 1 || count($classMethod->params) !== 1) {
            return null;
        }
        $return = $this->returnNodeFinder->findOnlyReturnWithExpr($classMethod);
        if (!(($nullsafeVariable1 = $return) ? $nullsafeVariable1->expr : null) instanceof New_) {
            return null;
        }
        $new = $return->expr;
        if (!$new->class instanceof Name || count($new->args) !== 1) {
            return null;
        }
        // the builder must be given the method's own $query, as the attribute passes it
        $arg = $new->args[0];
        if (!$arg instanceof Arg || !$this->nodeComparator->areNodesEqual($arg->value, $classMethod->params[0]->var)) {
            return null;
        }
        return new ClassConstFetch($new->class, 'class');
    }
    private function resolveBuilderClassFromProperty(Property $property): ?ClassConstFetch
    {
        if (!$property->isStatic() || count($property->props) !== 1) {
            return null;
        }
        $default = $property->props[0]->default;
        if (!$default instanceof ClassConstFetch || !$this->isName($default->name, 'class')) {
            return null;
        }
        if (!$default->class instanceof Name) {
            return null;
        }
        return $default;
    }
    /**
     * Model::newEloquentBuilder() ignores the attribute unless the class is a subclass of the Eloquent builder
     */
    private function isEloquentBuilderSubclass(ClassConstFetch $classConstFetch): bool
    {
        $className = $this->getName($classConstFetch->class);
        $builderClassName = 'Illuminate\Database\Eloquent\Builder';
        if ($className === null || !$this->reflectionProvider->hasClass($className) || !$this->reflectionProvider->hasClass($builderClassName)) {
            return \false;
        }
        return $this->reflectionProvider->getClass($className)->isSubclassOfClass($this->reflectionProvider->getClass($builderClassName));
    }
    /**
     * Mirrors Model::resolveClassAttribute(): the model's traits, then each parent class and its traits.
     */
    private function inheritsUseEloquentBuilderAttribute(ClassReflection $classReflection): bool
    {
        foreach (array_merge([$classReflection], $classReflection->getParents()) as $reflection) {
            $holders = array_merge([$reflection], array_values($reflection->getTraits()));
            foreach ($holders as $holder) {
                foreach ($holder->getAttributes() as $attributeReflection) {
                    if ($attributeReflection->getName() === 'Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder') {
                        return \true;
                    }
                }
            }
        }
        return \false;
    }
    private function removeStmt(Class_ $class, Stmt $replacedStmt): void
    {
        foreach ($class->stmts as $key => $stmt) {
            if ($stmt === $replacedStmt) {
                unset($class->stmts[$key]);
                break;
            }
        }
    }
}
