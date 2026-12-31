<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Reflection\ReflectionProvider;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\PHPUnit\Enum\PHPUnitAttribute;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * The CoversClass attribute accepts only classes since PHPUnit 12.0
 *
 * @see https://github.com/sebastianbergmann/phpunit/blob/12.0.0/src/Metadata/Api/CodeCoverage.php
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\Class_\CoversClassOnTraitToCoversTraitRector\CoversClassOnTraitToCoversTraitRectorTest
 */
final class CoversClassOnTraitToCoversTraitRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ReflectionProvider $reflectionProvider, ValueResolver $valueResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=12.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change `#[CoversClass]` attribute on a trait to `#[CoversTrait]`', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SomeTrait::class)]
final class SomeTest extends TestCase
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\CoversTrait(SomeTrait::class)]
final class SomeTest extends TestCase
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
        $hasChanged = \false;
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if (!$this->isCoversClassOnTrait($attribute)) {
                    continue;
                }
                $attribute->name = new FullyQualified(PHPUnitAttribute::COVERS_TRAIT);
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function isCoversClassOnTrait(Attribute $attribute): bool
    {
        if (!$this->isName($attribute->name, PHPUnitAttribute::COVERS_CLASS)) {
            return \false;
        }
        // the CoversTrait parameter has a different name
        $firstArg = $attribute->args[0] ?? null;
        if (!$firstArg instanceof Arg || $firstArg->name instanceof Identifier) {
            return \false;
        }
        $className = $this->valueResolver->getValue($firstArg->value);
        if (!is_string($className) || !$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        return $this->reflectionProvider->getClass($className)->isTrait();
    }
}
