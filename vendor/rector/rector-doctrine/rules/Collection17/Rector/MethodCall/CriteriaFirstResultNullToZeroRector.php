<?php

declare (strict_types=1);
namespace Rector\Doctrine\Collection17\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/collections/blob/2.6.x/UPGRADE.md#deprecated-null-first-result
 * @see https://github.com/doctrine/collections/pull/311
 * @see \Rector\Doctrine\Tests\Collection17\Rector\MethodCall\CriteriaFirstResultNullToZeroRector\CriteriaFirstResultNullToZeroRectorTest
 */
final class CriteriaFirstResultNullToZeroRector extends AbstractRector implements ComposerPackageConstraintInterface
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
        // deprecated in 1.7, removed in 3.0
        return new ComposerPackageConstraint('doctrine/collections', '>=1.7 <5.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated null first result with 0 in Criteria::setFirstResult() and Criteria constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$criteria = new Criteria(null, null, null, 10);
$criteria->setFirstResult(null);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$criteria = new Criteria(null, null, 0, 10);
$criteria->setFirstResult(0);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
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
        $criteriaObjectType = new ObjectType(DoctrineClass::COLLECTIONS_CRITERIA);
        if ($node instanceof MethodCall) {
            if (!$this->isName($node->name, 'setFirstResult') || !$this->isObjectType($node->var, $criteriaObjectType)) {
                return null;
            }
            $firstResultArg = $this->matchFirstResultArg($node->getArgs(), 0);
        } else {
            if (!$this->isObjectType($node->class, $criteriaObjectType)) {
                return null;
            }
            $firstResultArg = $this->matchFirstResultArg($node->getArgs(), 2);
        }
        if (!$firstResultArg instanceof Arg || !$this->valueResolver->isNull($firstResultArg->value)) {
            return null;
        }
        $firstResultArg->value = new Int_(0);
        return $node;
    }
    /**
     * @param Arg[] $args
     */
    private function matchFirstResultArg(array $args, int $position): ?Arg
    {
        foreach ($args as $arg) {
            if ($arg->name !== null && $this->isName($arg->name, 'firstResult')) {
                return $arg;
            }
        }
        $arg = $args[$position] ?? null;
        if (!$arg instanceof Arg || $arg->name instanceof Identifier) {
            return null;
        }
        return $arg;
    }
}
