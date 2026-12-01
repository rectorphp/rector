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
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\RemoveRememberMeDetailsUserFqcnArgumentRector\RemoveRememberMeDetailsUserFqcnArgumentRectorTest
 */
final class RemoveRememberMeDetailsUserFqcnArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-http', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated user FQCN first argument of RememberMeDetails constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

$details = new RememberMeDetails(User::class, 'john', $expires, $value);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

$details = new RememberMeDetails('john', $expires, $value);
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
        if (!$this->isName($node->class, 'Symfony\Component\Security\Http\RememberMe\RememberMeDetails')) {
            return null;
        }
        // the old signature has the user class as an extra first argument
        if (count($node->args) <= 3) {
            return null;
        }
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        $node->args = array_slice($node->args, 1, 3);
        return $node;
    }
}
