# AGENTS.md

Guidance for AI agents working on `rector/rector-downgrade-php`.

## Guarding call-like nodes before reading args

`FuncCall`, `MethodCall`, `StaticCall` and `New_` extend `PhpParser\Node\Expr\CallLike`.
Calling `->getArgs()` on them asserts the call has no placeholder, so every rule that reads or changes args must guard first. Which guard to use depends on the rule set the rule lives in.

### Rules below `DowngradePhp86` (`DowngradePhp72` to `DowngradePhp85`)

Use `->isFirstClassCallable()`:

```php
if ($node->isFirstClassCallable()) {
    return null;
}
```

Do not use `->isPartialFunctionApplication()` in these rule sets. Partial function application (`foo(?, 1)`, `foo(1, ...)`) is PHP 8.6 syntax and is handled by `DowngradePartialFunctionApplicationRector` in `DowngradePhp86`.

### Rules in `DowngradePhp86` and above

Use `->isPartialFunctionApplication()`:

```php
if ($node->isPartialFunctionApplication()) {
    return null;
}
```

It returns `true` when the args contain a `?` placeholder (`ArgPlaceholder`) or a `...` placeholder (`VariadicPlaceholder`), so it also covers first-class callables. A separate `->isFirstClassCallable()` check is only needed when the rule has to tell the two apart, as `DowngradePartialFunctionApplicationRector` does to leave `foo(...)` to `DowngradeFirstClassCallableSyntaxRector`.

### Both cases

- Add a `skip_*.php.inc` fixture covering the guarded syntax: a first-class callable for rules below `DowngradePhp86`, a partial function application for `DowngradePhp86` and above.
- Use `->getRawArgs()` only when the rule deliberately handles placeholders.

## Rule order in `config/set/downgrade-php86.php`

Keep `DowngradePartialFunctionApplicationRector` as the first rule registered in `config/set/downgrade-php86.php`. Add new `DowngradePhp86` rules after it, so partial function application is downgraded before any other rule in the set runs on the same node.
