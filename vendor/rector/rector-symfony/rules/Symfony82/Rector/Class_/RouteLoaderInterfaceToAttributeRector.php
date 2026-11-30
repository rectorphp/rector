<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\NodeManipulator\ClassManipulator;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.3/UPGRADE-8.2.md#frameworkbundle
 * @see \Rector\Symfony\Tests\Symfony82\Rector\Class_\RouteLoaderInterfaceToAttributeRector\RouteLoaderInterfaceToAttributeRectorTest
 */
final class RouteLoaderInterfaceToAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ClassManipulator $classManipulator;
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @var string
     */
    private const ROUTE_LOADER_INTERFACE = 'Symfony\Bundle\FrameworkBundle\Routing\RouteLoaderInterface';
    /**
     * @var string
     */
    private const AS_ROUTE_LOADER_ATTRIBUTE = 'Symfony\Component\Routing\Attribute\AsRouteLoader';
    public function __construct(ClassManipulator $classManipulator, PhpAttributeAnalyzer $phpAttributeAnalyzer)
    {
        $this->classManipulator = $classManipulator;
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/framework-bundle', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated RouteLoaderInterface with #[AsRouteLoader] attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Bundle\FrameworkBundle\Routing\RouteLoaderInterface;

final class SomeRouteLoader implements RouteLoaderInterface
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Routing\Attribute\AsRouteLoader;

#[AsRouteLoader]
final class SomeRouteLoader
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
    public function refactor(Node $node): ?Class_
    {
        if (!$this->hasDirectImplements($node)) {
            return null;
        }
        $this->classManipulator->removeImplements($node, [self::ROUTE_LOADER_INTERFACE]);
        if (!$this->phpAttributeAnalyzer->hasPhpAttribute($node, self::AS_ROUTE_LOADER_ATTRIBUTE)) {
            $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(self::AS_ROUTE_LOADER_ATTRIBUTE))]);
        }
        return $node;
    }
    private function hasDirectImplements(Class_ $class): bool
    {
        $found = \false;
        foreach ($class->implements as $implement) {
            if ($this->isName($implement, self::ROUTE_LOADER_INTERFACE)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
