<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm37\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Passing null lock mode is deprecated in ORM 3.7 and DoctrineBundle 3.4. LockMode::NONE is not used,
 * as it refreshes already managed entities before ORM 3.7.
 *
 * @see https://github.com/doctrine/DoctrineBundle/pull/2284
 * @see \Rector\Doctrine\Tests\Orm37\Rector\MethodCall\RemoveNullLockModeFromRepositoryFindRector\RemoveNullLockModeFromRepositoryFindRectorTest
 */
final class RemoveNullLockModeFromRepositoryFindRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.7');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated null lock mode argument from EntityRepository::find()', [new CodeSample(<<<'CODE_SAMPLE'
$entityRepository->find($id, null);
$entityRepository->find($id, null, $version);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$entityRepository->find($id);
$entityRepository->find($id, lockVersion: $version);
CODE_SAMPLE
)]);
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
        if (!$this->isName($node->name, 'find') || $node->isPartialFunctionApplication()) {
            return null;
        }
        $args = $node->args;
        if (count($args) < 2 || count($args) > 3) {
            return null;
        }
        foreach ($args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        /** @var Arg[] $args */
        if (!$this->valueResolver->isNull($args[1]->value)) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(DoctrineClass::ENTITY_REPOSITORY))) {
            return null;
        }
        $lockVersionArg = $args[2] ?? null;
        $node->args = [$args[0]];
        if ($lockVersionArg instanceof Arg && !$this->valueResolver->isNull($lockVersionArg->value)) {
            $lockVersionArg->name = new Identifier('lockVersion');
            $node->args[] = $lockVersionArg;
        }
        return $node;
    }
}
