<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm30\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/blob/3.0.x/UPGRADE.md#bc-break-lazy-ghosts-are-enabled-unconditionally
 * @see \Rector\Doctrine\Tests\Orm30\Rector\Expression\RemoveNoOpConfigurationMethodCallRector\RemoveNoOpConfigurationMethodCallRectorTest
 */
final class RemoveNoOpConfigurationMethodCallRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @var string[]
     */
    private const NO_OP_METHODS = ['setLazyGhostObjectEnabled', 'setRejectIdCollisionInIdentityMap'];
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove Doctrine ORM Configuration calls that are no-ops since ORM 3.0 and removed in 4.0', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Configuration;

function configure(Configuration $config)
{
    $config->setLazyGhostObjectEnabled(true);
    $config->setRejectIdCollisionInIdentityMap(true);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Configuration;

function configure(Configuration $config)
{
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.0');
    }
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     */
    public function refactor(Node $node): ?int
    {
        if (!$node->expr instanceof MethodCall) {
            return null;
        }
        $methodCall = $node->expr;
        if (!$this->isNames($methodCall->name, self::NO_OP_METHODS)) {
            return null;
        }
        // keep chained calls, e.g. $this->getConfig()->setLazyGhostObjectEnabled(true)
        if ($methodCall->var instanceof MethodCall) {
            return null;
        }
        if (!$this->isObjectType($methodCall->var, new ObjectType('Doctrine\ORM\Configuration'))) {
            return null;
        }
        // keep calls whose arguments have side effects, e.g. setProxyDir($this->createDir())
        foreach ($methodCall->getArgs() as $arg) {
            if ($this->sideEffectNodeDetector->detect($arg->value)) {
                return null;
            }
        }
        return NodeVisitor::REMOVE_NODE;
    }
}
