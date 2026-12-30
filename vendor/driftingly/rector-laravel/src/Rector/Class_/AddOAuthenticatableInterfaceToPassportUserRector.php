<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\AddOAuthenticatableInterfaceToPassportUserRector\AddOAuthenticatableInterfaceToPassportUserRectorTest;
/**
 * @see https://github.com/laravel/passport/blob/13.x/UPGRADE.md#user-model-interface
 * @see AddOAuthenticatableInterfaceToPassportUserRectorTest
 */
final class AddOAuthenticatableInterfaceToPassportUserRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const OAUTHENTICATABLE = 'RectorPrefix202612\Laravel\Passport\Contracts\OAuthenticatable';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/passport', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add the OAuthenticatable interface to models with the Passport HasApiTokens trait', [new CodeSample(<<<'CODE_SAMPLE'
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$this->hasApiTokensTrait($node)) {
            return null;
        }
        if ($this->isObjectType($node, new ObjectType(self::OAUTHENTICATABLE))) {
            return null;
        }
        $node->implements[] = new FullyQualified(self::OAUTHENTICATABLE);
        return $node;
    }
    private function hasApiTokensTrait(Class_ $class): bool
    {
        foreach ($class->getTraitUses() as $traitUse) {
            foreach ($traitUse->traits as $trait) {
                if ($this->isName($trait, 'RectorPrefix202612\Laravel\Passport\HasApiTokens')) {
                    return \true;
                }
            }
        }
        return \false;
    }
}
