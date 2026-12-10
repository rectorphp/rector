<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm213\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/orm/blob/3.0.x/UPGRADE.md#bc-break-omitting-only-the-alias-argument-for-querybuilderupdate-and-querybuilderdelete-is-not-supported-anymore
 * @see \Rector\Doctrine\Tests\Orm213\Rector\MethodCall\SplitDeleteUpdateAliasArgRector\SplitDeleteUpdateAliasArgRectorTest
 */
final class SplitDeleteUpdateAliasArgRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const ENTITY_ALIAS_REGEX = '#^\s*(?<entity>[A-Za-z_\\\\][\w\\\\:]*)\s+(?<alias>[A-Za-z_]\w*)\s*$#';
    /**
     * @var string
     */
    private const ALIAS_REGEX = '#^\s+(?<alias>[A-Za-z_]\w*)\s*$#';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Split entity and alias in ORM QueryBuilder::delete() and update() into 2 arguments, as omitting the alias argument is not supported in ORM 3', [new CodeSample(<<<'CODE_SAMPLE'
$queryBuilder->delete('App\Entity\User u');
$queryBuilder->update(User::class . ' u');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$queryBuilder->delete('App\Entity\User', 'u');
$queryBuilder->update(User::class, 'u');
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=2.13 <5.0');
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isNames($node->name, ['delete', 'update']) || $node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->args) !== 1) {
            return null;
        }
        $arg = $node->args[0];
        if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
            return null;
        }
        $entityAndAlias = $this->resolveEntityAndAlias($arg->value);
        if ($entityAndAlias === null) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Doctrine\ORM\QueryBuilder'))) {
            return null;
        }
        [$entityExpr, $alias] = $entityAndAlias;
        $node->args = [new Arg($entityExpr), new Arg(new String_($alias))];
        return $node;
    }
    /**
     * @return array{Expr, string}|null
     */
    private function resolveEntityAndAlias(Expr $expr): ?array
    {
        if ($expr instanceof String_) {
            $match = preg_match(self::ENTITY_ALIAS_REGEX, $expr->value, $matches);
            if ($match !== 1) {
                return null;
            }
            return [new String_($matches['entity']), $matches['alias']];
        }
        if (!$expr instanceof Concat) {
            return null;
        }
        if (!$expr->left instanceof ClassConstFetch || !$this->isName($expr->left->name, 'class')) {
            return null;
        }
        if (!$expr->right instanceof String_) {
            return null;
        }
        $match = preg_match(self::ALIAS_REGEX, $expr->right->value, $matches);
        if ($match !== 1) {
            return null;
        }
        return [$expr->left, $matches['alias']];
    }
}
