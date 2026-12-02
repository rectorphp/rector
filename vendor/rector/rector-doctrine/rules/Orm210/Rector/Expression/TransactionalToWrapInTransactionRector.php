<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm210\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Only when the return value is unused, as transactional() returns true instead of a falsy closure result
 *
 * @see https://github.com/doctrine/orm/pull/8419
 * @see \Rector\Doctrine\Tests\Orm210\Rector\Expression\TransactionalToWrapInTransactionRector\TransactionalToWrapInTransactionRectorTest
 */
final class TransactionalToWrapInTransactionRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated EntityManager transactional() to wrapInTransaction(), if the return value is unused', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\EntityManagerInterface;

function save(EntityManagerInterface $entityManager)
{
    $entityManager->transactional(function () {
    });
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\EntityManagerInterface;

function save(EntityManagerInterface $entityManager)
{
    $entityManager->wrapInTransaction(function () {
    });
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=2.10');
    }
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     */
    public function refactor(Node $node): ?Expression
    {
        if (!$node->expr instanceof MethodCall) {
            return null;
        }
        $methodCall = $node->expr;
        if (!$this->isName($methodCall->name, 'transactional')) {
            return null;
        }
        if (!$this->isObjectType($methodCall->var, new ObjectType('Doctrine\ORM\EntityManagerInterface'))) {
            return null;
        }
        $methodCall->name = new Identifier('wrapInTransaction');
        return $node;
    }
}
