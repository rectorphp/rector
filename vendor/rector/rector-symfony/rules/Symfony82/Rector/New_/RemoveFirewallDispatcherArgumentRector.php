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
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#security
 * @see \Rector\Symfony\Tests\Symfony82\Rector\New_\RemoveFirewallDispatcherArgumentRector\RemoveFirewallDispatcherArgumentRectorTest
 */
final class RemoveFirewallDispatcherArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-http', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated event dispatcher argument of Firewall constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\Firewall;

$firewall = new Firewall($map, $dispatcher);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\Firewall;

$firewall = new Firewall($map);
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
        // exact name, as FirewallListener child takes the logout url generator as 2nd argument
        if (!$this->isName($node->class, 'Symfony\Component\Security\Http\Firewall')) {
            return null;
        }
        if (count($node->args) !== 2) {
            return null;
        }
        unset($node->args[1]);
        return $node;
    }
}
