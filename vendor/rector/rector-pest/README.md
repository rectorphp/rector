# Rector Rules for Pest

Upgrade your [Pest](https://pestphp.com) test suite from Pest 2 to the latest version.

## Install

```bash
composer require rector/rector-pest --dev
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

To use strict comparison and more specific matchers, with a clearer message when a test fails, add the code quality set:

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
| `ExpectCountToHaveCountRector` | `expect(count($items))->toBe(2)` to `expect($items)->toHaveCount(2)` |

## Blueprint

The `/blueprint` directory contains the [Pest upgrade guide](https://github.com/pestphp/docs/blob/master/upgrade-guide.md) and Pest release notes from 2.x onwards, used as the source for these rules.
