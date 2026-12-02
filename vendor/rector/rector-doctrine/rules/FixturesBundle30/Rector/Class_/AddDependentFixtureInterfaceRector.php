<?php

declare (strict_types=1);
namespace Rector\Doctrine\FixturesBundle30\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ClassReflection;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/DoctrineFixturesBundle/blob/3.0.0/UPGRADE.md
 *
 * @see \Rector\Doctrine\Tests\FixturesBundle30\Rector\Class_\AddDependentFixtureInterfaceRector\AddDependentFixtureInterfaceRectorTest
 */
final class AddDependentFixtureInterfaceRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @var string
     */
    private const FIXTURE_CLASS = 'Doctrine\Bundle\FixturesBundle\Fixture';
    /**
     * @var string
     */
    private const DEPENDENT_FIXTURE_INTERFACE = 'Doctrine\Common\DataFixtures\DependentFixtureInterface';
    public function __construct(ReflectionResolver $reflectionResolver)
    {
        $this->reflectionResolver = $reflectionResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/doctrine-fixtures-bundle', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add DependentFixtureInterface to fixtures with getDependencies(), as the base Fixture class no longer implements it', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Bundle\FixturesBundle\Fixture;

final class UserFixture extends Fixture
{
    public function getDependencies(): array
    {
        return [GroupFixture::class];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Bundle\FixturesBundle\Fixture;

final class UserFixture extends Fixture implements \Doctrine\Common\DataFixtures\DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [GroupFixture::class];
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
    public function refactor(Node $node): ?Class_
    {
        if (!$node->getMethod('getDependencies') instanceof ClassMethod) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        if (!$classReflection->is(self::FIXTURE_CLASS)) {
            return null;
        }
        if ($classReflection->implementsInterface(self::DEPENDENT_FIXTURE_INTERFACE)) {
            return null;
        }
        $node->implements[] = new FullyQualified(self::DEPENDENT_FIXTURE_INTERFACE);
        return $node;
    }
}
