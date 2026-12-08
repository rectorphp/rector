<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRector\DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRectorTest;
/**
 * @see DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRectorTest
 */
final class DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes the deleteWhenMissingModels property to use the DeleteWhenMissingModels attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Contracts\Queue\ShouldQueue;

final class ProcessPodcast implements ShouldQueue
{
    public $deleteWhenMissingModels = true;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

#[DeleteWhenMissingModels]
final class ProcessPodcast implements ShouldQueue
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
        if (!$node->isFinal()) {
            return null;
        }
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Contracts\Queue\ShouldQueue'))) {
            return null;
        }
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Queue\Attributes\DeleteWhenMissingModels')) {
            return null;
        }
        $property = $node->getProperty('deleteWhenMissingModels');
        if ($property === null) {
            return null;
        }
        if (!$property->isPublic()) {
            return null;
        }
        $propertyProperty = $property->props[0];
        if ($propertyProperty->default === null) {
            return null;
        }
        $value = $propertyProperty->default;
        if (!$this->getType($value)->isTrue()->yes()) {
            return null;
        }
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Queue\Attributes\DeleteWhenMissingModels'))]);
        foreach ($node->stmts as $key => $stmt) {
            if ($stmt === $property) {
                unset($node->stmts[$key]);
                break;
            }
        }
        return $node;
    }
}
