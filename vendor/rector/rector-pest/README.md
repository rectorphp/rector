# Rector Rules for Pest

Upgrade your [Pest](https://pestphp.com) test suite from Pest 2 to the latest version.

## Install

This package is already part of [rector/rector](http://github.com/rectorphp/rector) package, so it works out of the box.

All you need to do is install the main package, and you're good to go:

```bash
composer require rector/rector --dev
```

## Use Sets

Enable the composer-based Pest set in your config. Each rule is bound to the `pestphp/pest` version installed in your project, so it is applied only once its target API exists:

```php
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withComposerBased(pest: true);
```

| Rule | Change | Pest |
| --- | --- | --- |
| `TapToDeferRector` | `tap()` to `defer()` in high order tests | `>=2.0` |
| `ExpectObjectToHaveMethodToClassRector` | object to class name in `toHaveMethod()`/`toHaveMethods()` | `>=3.0` |
| `ThemeToPrinterRector` | `pest()->theme()` to `pest()->printer()` | `>=3.0.3` |
| `UsesCompactToPrinterCompactRector` | deprecated `uses()->compact()` to `pest()->printer()->compact()` | `>=3.0.3` |
| `RemoveCoversNothingRector` | remove `->coversNothing()`, dropped with PHPUnit 12 and restored in Pest 5.3.4 | `>=4.0 <5.3.4` |

Pest 5 has no code-level changes, only dependency and PHPUnit 13 updates. Pest 5.3.4 brings back `->coversNothing()`, so `RemoveCoversNothingRector` leaves it in place from that version on.

To use strict comparison and more specific matchers, with a clearer message when a test fails, add the code quality set. Each rule changes a check only where the new matcher passes and fails on exactly the same values:

```php
use Rector\Config\RectorConfig;
use Rector\Pest\Set\PestSetList;

return RectorConfig::configure()
    ->withSets([PestSetList::PEST_CODE_QUALITY]);
```

| Rule | Change |
| --- | --- |
| `ToEqualToToBeRector` | `toEqual(12.5)` to strict `toBe(12.5)`, when the value is known to have the same scalar type |
| `ExpectIdenticalToToBeRector` | `expect($a === $b)->toBeTrue()` to `expect($a)->toBe($b)` |
| `ToBeToSpecificMatcherRector` | `toBe(true)`, `toBe(false)` and `toBe(null)` to `toBeTrue()`, `toBeFalse()` and `toBeNull()` |
| `ExpectTypeCheckToMatcherRector` | `expect(is_string($name))->toBeTrue()` to `expect($name)->toBeString()`, also the other `is_*()`, `instanceof`, `empty()` and `file_exists()` |
| `ExpectComparisonToMatcherRector` | `expect($total > 100)->toBeTrue()` to `expect($total)->toBeGreaterThan(100)`, and `abs($a - $b) <= $delta` to `toEqualWithDelta()` |
| `ExpectRangeToBetweenRector` | `expect($total >= 1 && $total <= 5)->toBeTrue()` to `expect($total)->toBeBetween(1, 5)`, from Pest 2.20 |
| `ExpectIdenticalOrToBeInRector` | `expect($status === 'draft' \|\| $status === 'published')->toBeTrue()` to `expect($status)->toBeIn(['draft', 'published'])` |
| `ExpectStringFunctionToMatcherRector` | `str_contains()`, `str_starts_with()`, `str_ends_with()`, `preg_match()` and `ctype_*()` checks to `toContain()`, `toStartWith()`, `toEndWith()`, `toMatch()`, `toBeDigits()` and the like, from Pest 2.16 |
| `ExpectArrayFunctionToMatcherRector` | strict `in_array()`, `array_key_exists()`, `property_exists()`, `array_is_list()` and two `count()` to `toContain()`, `toHaveKey()`, `toHaveProperty()`, `toBeList()` and `toHaveSameSize()`, from Pest 2.34.8 |
| `ExpectCountToHaveCountRector` | `expect(count($items))->toBe(2)` to `expect($items)->toHaveCount(2)`, also `sizeof()` and `->count()` of a `Countable` |
| `SimplifyBoolExpectationRector` | `expect((bool) $items)->toBeTrue()` to `expect($items)->toBeTruthy()`, and `expect(! $isActive)->toBeTrue()` to `expect($isActive)->toBeFalse()` on a bool |
| `SkipOsFamilyToSkipOnOsRector` | `->skip(PHP_OS_FAMILY === 'Windows')` to `->skipOnWindows()`, also Mac and Linux, from Pest 2.4 |
| `ThrowsIfNotToThrowsUnlessRector` | `->throwsIf(! $isSupported, ...)` to `->throwsUnless($isSupported, ...)` on a bool, from Pest 2.24 |
| `ExpectExceptionToThrowsRector` | `->expectException(SomeException::class)->expectExceptionMessage('Not supported')` on a test call to `->throws(SomeException::class, 'Not supported')` |

Two more sets change only the style, so pick them when you prefer it:

```php
use Rector\Config\RectorConfig;
use Rector\Pest\Set\PestSetList;

return RectorConfig::configure()
    ->withSets([PestSetList::PEST_ASSERT_TO_EXPECT, PestSetList::PEST_USES_TO_EXTEND]);
```

| Set | Rule | Change |
| --- | --- | --- |
| `PEST_ASSERT_TO_EXPECT` | `AssertToExpectRector` | `$this->assertSame(10, $total)` to `expect($total)->toBe(10)`, also the other PHPUnit asserts with an exact matcher, from Pest 2.34.8 |
| `PEST_USES_TO_EXTEND` | `UsesToPestExtendRector` | `uses(TestCase::class, RefreshDatabase::class)` to `pest()->extend(TestCase::class)->use(RefreshDatabase::class)`, from Pest 3.0 |

## Blueprint

The `/blueprint` directory contains the [Pest upgrade guide](https://github.com/pestphp/docs/blob/master/upgrade-guide.md) and Pest release notes from 2.x onwards, used as the source for these rules.
