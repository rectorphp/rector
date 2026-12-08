<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\Tests\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector\AddLegacyGenericReturnTypeToRelationsRectorTest;
/**
 * Adds generics in the pre-11.15 format, using the child model class as the second generic instead of `$this`.
 *
 * @see AddLegacyGenericReturnTypeToRelationsRectorTest
 */
final class AddLegacyGenericReturnTypeToRelationsRector extends \RectorLaravel\Rector\ClassMethod\AbstractAddGenericReturnTypeToRelationsRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add generic return type to relations in child of Illuminate\Database\Eloquent\Model', [new CodeSample(<<<'CODE_SAMPLE'
use App\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use App\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    /** @return HasMany<Account> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '<11.15');
    }
    protected function shouldUseNewGenerics(): bool
    {
        return \false;
    }
    protected function shouldUsePivotGeneric(): bool
    {
        return \false;
    }
}
