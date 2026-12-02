<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm40\Rector\Expression;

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
 * @see https://github.com/doctrine/orm/pull/12005
 * @see \Rector\Doctrine\Tests\Orm40\Rector\Expression\RemoveProxyConfigurationMethodCallRector\RemoveProxyConfigurationMethodCallRectorTest
 */
final class RemoveProxyConfigurationMethodCallRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @var string[]
     */
    private const REMOVED_METHODS = ['setProxyDir', 'setProxyNamespace', 'setAutoGenerateProxyClasses', 'enableNativeLazyObjects'];
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove Doctrine ORM Configuration proxy calls, as ORM 4.0 always uses native lazy objects', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Configuration;

function configure(Configuration $config)
{
    $config->setProxyDir(__DIR__ . '/proxies');
    $config->setProxyNamespace('Proxies');
    $config->setAutoGenerateProxyClasses(true);
    $config->enableNativeLazyObjects(true);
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
        return new ComposerPackageConstraint('doctrine/orm', '>=4.0');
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
        if (!$this->isNames($methodCall->name, self::REMOVED_METHODS)) {
            return null;
        }
        // keep chained calls, e.g. $this->getConfig()->setProxyDir($dir)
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
