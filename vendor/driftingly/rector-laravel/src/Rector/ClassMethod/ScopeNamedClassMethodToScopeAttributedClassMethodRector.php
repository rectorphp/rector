<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Privatization\NodeManipulator\VisibilityManipulator;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VendorLocker\ParentClassMethodTypeOverrideGuard;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\ScopeAnalyzer;
use RectorLaravel\Tests\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector\ScopeNamedClassMethodToScopeAttributedClassMethodRectorTest;
/**
 * @see ScopeNamedClassMethodToScopeAttributedClassMethodRectorTest
 */
final class ScopeNamedClassMethodToScopeAttributedClassMethodRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ScopeAnalyzer $scopeAnalyzer;
    /**
     * @readonly
     */
    private ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard;
    /**
     * @readonly
     */
    private VisibilityManipulator $visibilityManipulator;
    /**
     * @var string
     */
    private const SCOPE_ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\Scope';
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer, ReflectionProvider $reflectionProvider, ScopeAnalyzer $scopeAnalyzer, ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard, VisibilityManipulator $visibilityManipulator)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
        $this->scopeAnalyzer = $scopeAnalyzer;
        $this->parentClassMethodTypeOverrideGuard = $parentClassMethodTypeOverrideGuard;
        $this->visibilityManipulator = $visibilityManipulator;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=12.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model scope methods to use the scope attribute', [new CodeSample(<<<'CODE_SAMPLE'
class User extends Model
{
    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class User extends Model
{
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function active($query)
    {
        return $query->where('active', 1);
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
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        if (!is_string($className = $this->getName($node))) {
            return null;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        $changes = \false;
        foreach ($node->getMethods() as $classMethod) {
            if ($classMethod->isAbstract()) {
                continue;
            }
            if (!$this->scopeAnalyzer->isNamedScope($classMethod)) {
                continue;
            }
            $name = $this->getName($classMethod);
            $newName = lcfirst((string) substr($name, 5));
            if ($classReflection->hasMethod($newName)) {
                continue;
            }
            if ($this->parentClassMethodTypeOverrideGuard->hasParentClassMethod($classMethod)) {
                continue;
            }
            if ($this->phpAttributeAnalyzer->hasPhpAttribute($classMethod, self::SCOPE_ATTRIBUTE)) {
                continue;
            }
            $this->visibilityManipulator->makeProtected($classMethod);
            $classMethod->name = new Identifier($newName);
            $classMethod->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(self::SCOPE_ATTRIBUTE))]);
            $changes = \true;
        }
        if ($changes === \false) {
            return null;
        }
        return $node;
    }
}
