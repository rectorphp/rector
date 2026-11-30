<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#securitybundle
 * @see \Rector\Symfony\Tests\Symfony82\Rector\New_\RemoveFirewallListenerDispatcherArgumentRector\RemoveFirewallListenerDispatcherArgumentRectorTest
 */
final class RemoveFirewallListenerDispatcherArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-bundle', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated event dispatcher argument of FirewallListener constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Bundle\SecurityBundle\EventListener\FirewallListener;

$firewallListener = new FirewallListener($map, $dispatcher, $logoutUrlGenerator);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Bundle\SecurityBundle\EventListener\FirewallListener;

$firewallListener = new FirewallListener($map, $logoutUrlGenerator);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class];
    }
    /**
     * @param New_ $node
     */
    public function refactor(Node $node): ?New_
    {
        if (!$this->isNames($node->class, ['Symfony\Bundle\SecurityBundle\EventListener\FirewallListener', 'Symfony\Bundle\SecurityBundle\Debug\TraceableFirewallListener'])) {
            return null;
        }
        // the current signature takes 2 arguments, so 3 means the dispatcher is still passed
        if (count($node->args) !== 3) {
            return null;
        }
        unset($node->args[1]);
        $node->args = array_values($node->args);
        return $node;
    }
}
