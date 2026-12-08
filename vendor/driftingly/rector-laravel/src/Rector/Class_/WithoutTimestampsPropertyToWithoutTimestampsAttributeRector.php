<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\WithoutTimestampsPropertyToWithoutTimestampsAttributeRector\WithoutTimestampsPropertyToWithoutTimestampsAttributeRectorTest;
/**
 * @see WithoutTimestampsPropertyToWithoutTimestampsAttributeRectorTest
 */
final class WithoutTimestampsPropertyToWithoutTimestampsAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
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
        return new ComposerPackageConstraint('laravel/framework', '>=13.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model timestamps = false property to use the WithoutTimestamps attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class EventLog extends Model
{
    public $timestamps = false;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;

#[WithoutTimestamps]
class EventLog extends Model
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
        $timestampsProperty = $node->getProperty('timestamps');
        if ($timestampsProperty === null) {
            return null;
        }
        if (!$timestampsProperty->isPublic()) {
            return null;
        }
        $propertyProperty = $timestampsProperty->props[0];
        if ($propertyProperty->default === null) {
            return null;
        }
        $value = $propertyProperty->default;
        if (!$value instanceof ConstFetch || $value->name->toLowerString() !== 'false') {
            return null;
        }
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Database\Eloquent\Attributes\WithoutTimestamps')) {
            return null;
        }
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Database\Eloquent\Attributes\WithoutTimestamps'))]);
        foreach ($node->stmts as $key => $stmt) {
            if ($stmt === $timestampsProperty) {
                unset($node->stmts[$key]);
                break;
            }
        }
        return $node;
    }
}
