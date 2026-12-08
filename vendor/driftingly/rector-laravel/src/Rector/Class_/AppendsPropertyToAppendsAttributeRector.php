<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\AppendsPropertyToAppendsAttributeRector\AppendsPropertyToAppendsAttributeRectorTest;
/**
 * @see AppendsPropertyToAppendsAttributeRectorTest
 */
final class AppendsPropertyToAppendsAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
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
        return new ComposerPackageConstraint('laravel/framework', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes model appends property to use the appends attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    protected $appends = [
        'full_name',
    ];
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Appends;

#[Appends(['full_name'])]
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
        $appendsProperty = $node->getProperty('appends');
        if ($appendsProperty === null) {
            return null;
        }
        if (!$appendsProperty->isProtected()) {
            return null;
        }
        $propertyProperty = $appendsProperty->props[0];
        if ($propertyProperty->default === null || !$propertyProperty->default instanceof Array_) {
            return null;
        }
        $appendsArray = $propertyProperty->default;
        if ($appendsArray->items === []) {
            return null;
        }
        if (!$this->isArrayOfStrings($appendsArray)) {
            return null;
        }
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($node, 'Illuminate\Database\Eloquent\Attributes\Appends')) {
            return null;
        }
        // Add attribute to class
        $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified('Illuminate\Database\Eloquent\Attributes\Appends'), [new Arg($appendsArray)])]);
        // Remove property
        foreach ($node->stmts as $key => $stmt) {
            if ($stmt === $appendsProperty) {
                unset($node->stmts[$key]);
                break;
            }
        }
        return $node;
    }
    private function isArrayOfStrings(Array_ $array): bool
    {
        foreach ($array->items as $item) {
            if ($item === null) {
                return \false;
            }
            if (!$item->value instanceof String_) {
                return \false;
            }
        }
        return \true;
    }
}
