<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm30\Rector\Attribute;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/orm/blob/3.0.0/UPGRADE.md#minor-bc-break-changed-order-of-arguments-passed-to-onetoone-manytoone-and-index-mapping-php-attributes
 * @see \Rector\Doctrine\Tests\Orm30\Rector\Attribute\OneToOneAndIndexPositionalArgsToNamedArgsRector\OneToOneAndIndexPositionalArgsToNamedArgsRectorTest
 */
final class OneToOneAndIndexPositionalArgsToNamedArgsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @var string[]
     */
    private const ONE_TO_ONE_2X_PARAMS = ['mappedBy', 'inversedBy', 'targetEntity', 'cascade', 'fetch', 'orphanRemoval'];
    /**
     * @var string[]
     */
    private const INDEX_2X_PARAMS = ['columns', 'fields', 'name', 'flags', 'options'];
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change positional arguments of #[ORM\OneToOne] and #[ORM\Index] in ORM 2.x order to named arguments, as their order changed in ORM 3.0', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

#[ORM\Index(['email'], null, 'email_idx')]
class SomeEntity
{
    #[ORM\OneToOne('user', null, Profile::class)]
    private $profile;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

#[ORM\Index(columns: ['email'], name: 'email_idx')]
class SomeEntity
{
    #[ORM\OneToOne(mappedBy: 'user', targetEntity: Profile::class)]
    private $profile;
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.0 <5.0');
    }
    public function getNodeTypes(): array
    {
        return [Attribute::class, New_::class];
    }
    /**
     * @param Attribute|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof New_ && $node->isPartialFunctionApplication()) {
            return null;
        }
        /** @var Arg[] $args */
        $args = $node->args;
        $positionalArgs = [];
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier) {
                break;
            }
            if ($arg->unpack || $arg->byRef) {
                return null;
            }
            $positionalArgs[] = $arg;
        }
        if ($positionalArgs === []) {
            return null;
        }
        $className = $node instanceof Attribute ? $node->name : $node->class;
        if ($this->isName($className, 'Doctrine\ORM\Mapping\OneToOne')) {
            if (!$this->isOneToOneIn2xOrder($positionalArgs, $args)) {
                return null;
            }
            return $this->nameArgs($node, $positionalArgs, self::ONE_TO_ONE_2X_PARAMS) ? $node : null;
        }
        if ($this->isName($className, 'Doctrine\ORM\Mapping\Index')) {
            // 3.x starts with string $name, 2.x with array $columns
            if (!$positionalArgs[0]->value instanceof Array_) {
                return null;
            }
            return $this->nameArgs($node, $positionalArgs, self::INDEX_2X_PARAMS) ? $node : null;
        }
        return null;
    }
    /**
     * @param Arg[] $positionalArgs
     * @param Arg[] $args
     */
    private function isOneToOneIn2xOrder(array $positionalArgs, array $args): bool
    {
        // 3.x starts with $targetEntity
        if ($this->isClassConstantReference($positionalArgs[0]->value)) {
            return \false;
        }
        // 2.x has $targetEntity on the 3rd position
        if (isset($positionalArgs[2]) && $this->isClassConstantReference($positionalArgs[2]->value)) {
            return \true;
        }
        // positional args next to named $targetEntity can only be 2.x $mappedBy/$inversedBy
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier && $arg->name->toString() === 'targetEntity') {
                return count($positionalArgs) <= 2;
            }
        }
        return \false;
    }
    private function isClassConstantReference(Expr $expr): bool
    {
        if (!$expr instanceof ClassConstFetch) {
            return \false;
        }
        return $this->isName($expr->name, 'class');
    }
    /**
     * @param Arg[] $positionalArgs
     * @param string[] $paramNames
     * @param \PhpParser\Node\Attribute|\PhpParser\Node\Expr\New_ $node
     */
    private function nameArgs($node, array $positionalArgs, array $paramNames): bool
    {
        if (count($positionalArgs) > count($paramNames)) {
            return \false;
        }
        foreach ($positionalArgs as $position => $positionalArg) {
            // null is default of all params, so it can be dropped
            if ($this->valueResolver->isNull($positionalArg->value)) {
                unset($node->args[$position]);
                continue;
            }
            $positionalArg->name = new Identifier($paramNames[$position]);
        }
        $node->args = array_values($node->args);
        return \true;
    }
}
