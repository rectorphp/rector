<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#security
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\RemovePersistentTokenUserClassArgumentRector\RemovePersistentTokenUserClassArgumentRectorTest
 */
final class RemovePersistentTokenUserClassArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-core', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated user class first argument of PersistentToken constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authentication\RememberMe\PersistentToken;

$token = new PersistentToken(User::class, 'john', $series, $tokenValue, new \DateTime());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authentication\RememberMe\PersistentToken;

$token = new PersistentToken('john', $series, $tokenValue, new \DateTime());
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
        if (!$this->isName($node->class, 'Symfony\Component\Security\Core\Authentication\RememberMe\PersistentToken')) {
            return null;
        }
        // the old signature has the user class as an extra first argument
        if (count($node->args) <= 4) {
            return null;
        }
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        $node->args = array_slice($node->args, 1, 4);
        return $node;
    }
}
