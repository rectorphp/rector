<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\Tests\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector\AddGenericReturnTypeToRelationsRectorTest;
/**
 * Adds generics in the Laravel 12.3+ format, using `$this` as the child generic and the Pivot generic for
 * BelongsToMany relations.
 *
 * @see AddGenericReturnTypeToRelationsRectorTest
 */
final class AddGenericReturnTypeToRelationsRector extends \RectorLaravel\Rector\ClassMethod\AbstractAddGenericReturnTypeToRelationsRector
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
    /** @return HasMany<Account, $this> */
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
        return new ComposerPackageConstraint('laravel/framework', '>=12.3');
    }
    protected function shouldUseNewGenerics(): bool
    {
        return \true;
    }
    protected function shouldUsePivotGeneric(): bool
    {
        return \true;
    }
}
