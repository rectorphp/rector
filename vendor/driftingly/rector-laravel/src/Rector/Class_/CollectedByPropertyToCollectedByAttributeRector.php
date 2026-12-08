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
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ClassReflection;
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
use RectorLaravel\Tests\Rector\Class_\CollectedByPropertyToCollectedByAttributeRector\CollectedByPropertyToCollectedByAttributeRectorTest;
/**
 * @see CollectedByPropertyToCollectedByAttributeRectorTest
 */
final class CollectedByPropertyToCollectedByAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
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
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer, ReturnNodeFinder $returnNodeFinder, ReflectionResolver $reflectionResolver, ModelAnalyzer $modelAnalyzer)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
        $this->returnNodeFinder = $returnNodeFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->modelAnalyzer = $modelAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.28');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model newCollection method to use the CollectedBy attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use App\Collections\UserCollection;

class User extends Model
{
    /**
     * @param  array<int, \Illuminate\Database\Eloquent\Model>  $models
     * @return \Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model>
     */
    public function newCollection(array $models = []): Collection
    {
        return new UserCollection($models);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;
use App\Collections\UserCollection;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;

#[CollectedBy(UserCollection::class)]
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
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Database\Eloquent\Attributes\CollectedBy')) {
            return null;
        }
        $newCollectionMethod = $node->getMethod('newCollection');
        if (!$newCollectionMethod instanceof ClassMethod) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        // the attribute is only read by Model::newCollection(), so it must be what runs once the method is removed
        if (!$this->modelAnalyzer->isInheritedFromBaseModel($classReflection, 'newCollection')) {
            return null;
        }
        $value = $this->resolveCollectedByValue($newCollectionMethod);
        if (!$value instanceof ClassConstFetch) {
            return null;
        }
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Database\Eloquent\Attributes\CollectedBy'), [new Arg($value)])]);
        foreach ($node->stmts as $key => $stmt) {
            if ($stmt === $newCollectionMethod) {
                unset($node->stmts[$key]);
                break;
            }
        }
        return $node;
    }
    private function resolveCollectedByValue(ClassMethod $classMethod): ?ClassConstFetch
    {
        if ($classMethod->stmts === null || count($classMethod->stmts) !== 1) {
            return null;
        }
        $return = $this->returnNodeFinder->findOnlyReturnWithExpr($classMethod);
        if (!(($nullsafeVariable1 = $return) ? $nullsafeVariable1->expr : null) instanceof New_) {
            return null;
        }
        $newClass = $return->expr->class;
        if (!$newClass instanceof Name) {
            return null;
        }
        return new ClassConstFetch($newClass, 'class');
    }
}
