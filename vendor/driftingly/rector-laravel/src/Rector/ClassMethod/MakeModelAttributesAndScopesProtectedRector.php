<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\PHPStan\ScopeFetcher;
use Rector\Privatization\NodeManipulator\VisibilityManipulator;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\ScopeAnalyzer;
use RectorLaravel\Tests\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector\MakeModelAttributesAndScopesProtectedRectorTest;
/**
 * @see MakeModelAttributesAndScopesProtectedRectorTest
 */
final class MakeModelAttributesAndScopesProtectedRector extends AbstractRector
{
    /**
     * @readonly
     */
    private VisibilityManipulator $visibilityManipulator;
    /**
     * @readonly
     */
    private ScopeAnalyzer $scopeAnalyzer;
    public function __construct(VisibilityManipulator $visibilityManipulator, ScopeAnalyzer $scopeAnalyzer)
    {
        $this->visibilityManipulator = $visibilityManipulator;
        $this->scopeAnalyzer = $scopeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Makes Model attributes and scopes protected', [new CodeSample(<<<'CODE_SAMPLE'
class User extends Model
{
    public function foo(): Attribute
    {
        return Attribute::get(fn () => $this->bar);
    }

    #[Scope]
    public function active(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class User extends Model
{
    protected function foo(): Attribute
    {
        return Attribute::get(fn () => $this->bar);
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', true);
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
        return [ClassMethod::class];
    }
    /** @param  ClassMethod  $node */
    public function refactor(Node $node): ?Node
    {
        $scope = ScopeFetcher::fetch($node);
        if ($this->shouldSkipNode($node, $scope)) {
            return null;
        }
        $this->visibilityManipulator->makeProtected($node);
        return $node;
    }
    private function shouldSkipNode(ClassMethod $classMethod, Scope $scope): bool
    {
        if ($classMethod->isProtected() || $classMethod->isStatic()) {
            return \true;
        }
        if (!$this->isAttributeMethod($classMethod) && !$this->scopeAnalyzer->isScopeMethod($classMethod)) {
            return \true;
        }
        $classReflection = $scope->getClassReflection();
        if (!$classReflection instanceof ClassReflection || $classReflection->isAnonymous()) {
            return \true;
        }
        if ($classReflection->getParentClass() instanceof ClassReflection && $classReflection->getParentClass()->hasMethod($this->getName($classMethod)) && $classReflection->getParentClass()->getMethod($this->getName($classMethod), $scope)->isPublic()) {
            return \true;
        }
        return !$classReflection->isTrait() && !$classReflection->is('Illuminate\Database\Eloquent\Model');
    }
    private function isAttributeMethod(ClassMethod $classMethod): bool
    {
        $name = $this->getName($classMethod);
        if ((bool) preg_match('/^[gs]et.+Attribute$/', $name)) {
            return \true;
        }
        if (!$classMethod->returnType instanceof Node) {
            return \false;
        }
        return $this->isObjectType($classMethod->returnType, new ObjectType('Illuminate\Database\Eloquent\Casts\Attribute'));
    }
}
