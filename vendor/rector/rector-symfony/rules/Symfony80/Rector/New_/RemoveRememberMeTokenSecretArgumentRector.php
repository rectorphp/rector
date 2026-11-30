<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#security
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\RemoveRememberMeTokenSecretArgumentRector\RemoveRememberMeTokenSecretArgumentRectorTest
 */
final class RemoveRememberMeTokenSecretArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-core', '>=7.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated $secret argument of RememberMeToken constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;

$token = new RememberMeToken($user, 'main', $secret);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;

$token = new RememberMeToken($user, 'main');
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
        if (!$this->isName($node->class, 'Symfony\Component\Security\Core\Authentication\Token\RememberMeToken')) {
            return null;
        }
        if (count($node->args) !== 3) {
            return null;
        }
        unset($node->args[2]);
        return $node;
    }
}
