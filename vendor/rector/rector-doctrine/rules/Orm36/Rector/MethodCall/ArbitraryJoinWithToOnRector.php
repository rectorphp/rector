<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm36\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/issues/12192
 * @see \Rector\Doctrine\Tests\Orm36\Rector\MethodCall\ArbitraryJoinWithToOnRector\ArbitraryJoinWithToOnRectorTest
 */
final class ArbitraryJoinWithToOnRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @var string
     */
    private const JOIN_CLASS = 'Doctrine\ORM\Query\Expr\Join';
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change Join::WITH to Join::ON in Doctrine QueryBuilder joins on an entity class, as WITH is deprecated for arbitrary joins', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Query\Expr\Join;

$queryBuilder->leftJoin(Address::class, 'a', Join::WITH, 'a.user = u.id');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Query\Expr\Join;

$queryBuilder->leftJoin(Address::class, 'a', Join::ON, 'a.user = u.id');
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.6');
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class, New_::class];
    }
    /**
     * @param MethodCall|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if ($node instanceof MethodCall) {
            if (!$this->isNames($node->name, ['join', 'innerJoin', 'leftJoin'])) {
                return null;
            }
            if (!$this->isQueryBuilder($node->var)) {
                return null;
            }
            $joinPosition = 0;
        } else {
            if (!$this->isName($node->class, self::JOIN_CLASS)) {
                return null;
            }
            $joinPosition = 1;
        }
        $args = $node->getArgs();
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier || $arg->unpack) {
                return null;
            }
        }
        $conditionTypeArg = $args[$joinPosition + 2] ?? null;
        if (!$conditionTypeArg instanceof Arg) {
            return null;
        }
        $conditionType = $conditionTypeArg->value;
        $isWithString = $conditionType instanceof String_ && strtoupper($conditionType->value) === 'WITH';
        if (!$isWithString && !$this->isJoinWithConstFetch($conditionType)) {
            return null;
        }
        if (!$this->isClassName($args[$joinPosition]->value)) {
            return null;
        }
        if ($conditionType instanceof String_) {
            $conditionTypeArg->value = new String_('ON');
            return $node;
        }
        /** @var ClassConstFetch $conditionType */
        $conditionType->name = new Identifier('ON');
        return $node;
    }
    /**
     * Walks the fluent chain, as its type can be lost mid-chain
     */
    private function isQueryBuilder(Node $node): bool
    {
        if ($this->isObjectType($node, new ObjectType('Doctrine\ORM\QueryBuilder'))) {
            return \true;
        }
        // only continue through links without type info; any other object, e.g. DBAL QueryBuilder created from ORM one, stops the walk
        if (!$this->getType($node) instanceof MixedType) {
            return \false;
        }
        if ($node instanceof MethodCall) {
            return $this->isQueryBuilder($node->var);
        }
        return \false;
    }
    private function isJoinWithConstFetch(Expr $expr): bool
    {
        if (!$expr instanceof ClassConstFetch) {
            return \false;
        }
        if (!$this->isName($expr->name, 'WITH')) {
            return \false;
        }
        return $this->isName($expr->class, self::JOIN_CLASS);
    }
    /**
     * An association join uses "alias.association" path, an arbitrary join uses an entity class name
     */
    private function isClassName(Expr $expr): bool
    {
        if ($expr instanceof ClassConstFetch) {
            return $this->isName($expr->name, 'class');
        }
        if (!$expr instanceof String_) {
            return \false;
        }
        if (strpos($expr->value, '.') !== \false) {
            return \false;
        }
        return $this->reflectionProvider->hasClass($expr->value);
    }
}
