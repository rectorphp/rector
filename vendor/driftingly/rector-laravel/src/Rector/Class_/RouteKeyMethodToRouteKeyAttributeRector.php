<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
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
use RectorLaravel\Tests\Rector\Class_\RouteKeyMethodToRouteKeyAttributeRector\RouteKeyMethodToRouteKeyAttributeRectorTest;
/**
 * @see RouteKeyMethodToRouteKeyAttributeRectorTest
 */
final class RouteKeyMethodToRouteKeyAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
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
        return new ComposerPackageConstraint('laravel/framework', '>=13.21');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model getRouteKeyName() method to use the RouteKey attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

#[\Illuminate\Database\Eloquent\Attributes\RouteKey('slug')]
class Post extends Model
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
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Database\Eloquent\Attributes\RouteKey')) {
            return null;
        }
        $routeKeyMethod = $node->getMethod('getRouteKeyName');
        if (!$routeKeyMethod instanceof ClassMethod) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        // the attribute is only read by Model::getRouteKeyName(), so it must be what runs once the method is removed
        if (!$this->modelAnalyzer->isInheritedFromBaseModel($classReflection, 'getRouteKeyName')) {
            return null;
        }
        $returnExpr = $this->returnNodeFinder->findOnlyReturnWithExpr($routeKeyMethod);
        if (!(($nullsafeVariable1 = $returnExpr) ? $nullsafeVariable1->expr : null) instanceof String_) {
            return null;
        }
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Database\Eloquent\Attributes\RouteKey'), [new Arg($returnExpr->expr)])]);
        foreach ($node->stmts as $key => $stmt) {
            if ($stmt === $routeKeyMethod) {
                unset($node->stmts[$key]);
                break;
            }
        }
        return $node;
    }
}
