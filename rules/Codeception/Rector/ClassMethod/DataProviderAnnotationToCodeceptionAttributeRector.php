<?php

declare (strict_types=1);
namespace Rector\Codeception\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use Rector\BetterPhpDocParser\PhpDoc\DoctrineAnnotationTagValueNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\BetterPhpDocParser\PhpDocManipulator\PhpDocTagRemover;
use Rector\Codeception\Enum\CodeceptionClassName;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\PhpAttribute\NodeFactory\PhpAttributeGroupFactory;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Codeception reads data providers only from annotations and its own attribute, not the PHPUnit one
 *
 * @see \Rector\Tests\Codeception\Rector\ClassMethod\DataProviderAnnotationToCodeceptionAttributeRector\DataProviderAnnotationToCodeceptionAttributeRectorTest
 */
final class DataProviderAnnotationToCodeceptionAttributeRector extends AbstractRector implements MinPhpVersionInterface, ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeGroupFactory $phpAttributeGroupFactory;
    /**
     * @readonly
     */
    private PhpDocTagRemover $phpDocTagRemover;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(PhpAttributeGroupFactory $phpAttributeGroupFactory, PhpDocTagRemover $phpDocTagRemover, DocBlockUpdater $docBlockUpdater, PhpDocInfoFactory $phpDocInfoFactory, ReflectionProvider $reflectionProvider, ReflectionResolver $reflectionResolver)
    {
        $this->phpAttributeGroupFactory = $phpAttributeGroupFactory;
        $this->phpDocTagRemover = $phpDocTagRemover;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->reflectionProvider = $reflectionProvider;
        $this->reflectionResolver = $reflectionResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change dataProvider annotations to Codeception attribute in Codeception tests', [new CodeSample(<<<'CODE_SAMPLE'
use Codeception\Test\Unit;

final class SomeTest extends Unit
{
    /**
     * @dataProvider someMethod()
     */
    public function test(): void
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Codeception\Test\Unit;

final class SomeTest extends Unit
{
    #[\Codeception\Attribute\DataProvider('someMethod')]
    public function test(): void
    {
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
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // the DataProvider attribute was added in Codeception 5.0
        return new ComposerPackageConstraint('codeception/codeception', '>=5.0');
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_80;
    }
    /**
     * @param ClassMethod $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->isPublic()) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection || !$classReflection->is(CodeceptionClassName::UNIT)) {
            return null;
        }
        if (!$this->reflectionProvider->hasClass(CodeceptionClassName::DATA_PROVIDER)) {
            return null;
        }
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($node);
        if (!$phpDocInfo instanceof PhpDocInfo) {
            return null;
        }
        /** @var PhpDocTagNode[] $dataProviderTagNodes */
        $dataProviderTagNodes = $phpDocInfo->getTagsByName('dataProvider');
        if ($dataProviderTagNodes === []) {
            return null;
        }
        foreach ($dataProviderTagNodes as $dataProviderTagNode) {
            if ($dataProviderTagNode->value instanceof GenericTagValueNode) {
                $tagValue = $dataProviderTagNode->value->value;
            } elseif ($dataProviderTagNode->value instanceof DoctrineAnnotationTagValueNode) {
                $tagValue = $dataProviderTagNode->value->getOriginalContent();
            } else {
                continue;
            }
            $methodName = strtok($tagValue ?: '', " \t\n\r\x00\v");
            if ($methodName === \false) {
                continue;
            }
            // Codeception reads "Class::method" from its single argument
            $attributeGroup = $this->phpAttributeGroupFactory->createFromClassWithItems(CodeceptionClassName::DATA_PROVIDER, [new String_(trim($methodName, '()'))]);
            if (!$this->hasAttributeGroup($node, $attributeGroup)) {
                $node->attrGroups[] = $attributeGroup;
            }
            $this->phpDocTagRemover->removeTagValueFromNode($phpDocInfo, $dataProviderTagNode);
        }
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($node);
        return $node;
    }
    private function hasAttributeGroup(ClassMethod $classMethod, AttributeGroup $attributeGroup): bool
    {
        $found = \false;
        foreach ($classMethod->attrGroups as $existingAttributeGroup) {
            if ($this->nodeComparator->areNodesEqual($existingAttributeGroup, $attributeGroup)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
