# Laravel and Livewire Upgrade Guides vs. Rector Rules

Every change listed in the official Laravel and Livewire upgrade guides, mapped to the rule that handles it. A `-` means the change is not automated, typically because it changes behavior, config or composer dependencies only.

| Version | Official guide | Synced with commit | Rector set |
|---|---|---|---|
| 11.0 | [11.x/upgrade.md](https://github.com/laravel/docs/blob/11.x/upgrade.md) | [`be9d43b`](https://github.com/laravel/docs/commit/be9d43b) | `LaravelSetList::LARAVEL_110` |
| 12.0 | [12.x/upgrade.md](https://github.com/laravel/docs/blob/12.x/upgrade.md) | [`82e0a98`](https://github.com/laravel/docs/commit/82e0a98) | `LaravelSetList::LARAVEL_120` |
| 13.0 | [13.x/upgrade.md](https://github.com/laravel/docs/blob/13.x/upgrade.md) | [`3ad8a99`](https://github.com/laravel/docs/commit/3ad8a99) | `LaravelSetList::LARAVEL_130` |
| Livewire 3.0 | [3.x/upgrading.md](https://github.com/livewire/livewire/blob/3.x/docs/upgrading.md) | [`f5f9efe`](https://github.com/livewire/livewire/commit/f5f9efe) | `LivewireSetList::COMPOSER_BASED` |
| Livewire 4.0 | [4.x/upgrading.md](https://github.com/livewire/livewire/blob/4.x/docs/upgrading.md) | [`dc45a54`](https://github.com/livewire/livewire/commit/dc45a54) | `LivewireSetList::COMPOSER_BASED` |

When a guide changes, compare it from the commit above and update the table.

<br>

## Laravel 11

| Change | Impact | Rule |
|---|---|---|
| [Updating Dependencies](https://laravel.com/docs/11.x/upgrade#updating-dependencies) | High | - |
| [Application Structure](https://laravel.com/docs/11.x/upgrade#application-structure) | - | - |
| [Password Rehashing](https://laravel.com/docs/11.x/upgrade#password-rehashing) | Low | - |
| [The `UserProvider` Contract](https://laravel.com/docs/11.x/upgrade#the-user-provider-contract) | Low | - |
| [The `Authenticatable` Contract](https://laravel.com/docs/11.x/upgrade#the-authenticatable-contract) | Low | - |
| [The `AuthenticationException` Class](https://laravel.com/docs/11.x/upgrade#the-authentication-exception-class) | Very Low | - |
| [Email Verification Notification on Registration](https://laravel.com/docs/11.x/upgrade#email-verification-notification-on-registration) | Very Low | - |
| [Cache Key Prefixes](https://laravel.com/docs/11.x/upgrade#cache-key-prefixes) | Very Low | - |
| [The `Enumerable` Contract](https://laravel.com/docs/11.x/upgrade#the-enumerable-contract) | Low | - |
| [SQLite 3.26.0+](https://laravel.com/docs/11.x/upgrade#sqlite-minimum-version) | High | - |
| [Eloquent Model `casts` Method](https://laravel.com/docs/11.x/upgrade#eloquent-model-casts-method) | Low | `ModelCastsPropertyToCastsMethodRector` |
| [Modifying Columns](https://laravel.com/docs/11.x/upgrade#modifying-columns) | High | - |
| [Floating-Point Types](https://laravel.com/docs/11.x/upgrade#floating-point-types) | High | `UnsignedDecimalDoubleFloatToUnsignedRector` ([#671](https://github.com/driftingly/rector-laravel/pull/671)) |
| [Dedicated MariaDB Driver](https://laravel.com/docs/11.x/upgrade#dedicated-mariadb-driver) | Very Low | - |
| [Spatial Types](https://laravel.com/docs/11.x/upgrade#spatial-types) | Low | `RefactorBlueprintGeometryColumnsRector` |
| [Doctrine DBAL Removal](https://laravel.com/docs/11.x/upgrade#doctrine-dbal-removal) | Low | - |
| [Deprecated Schema Methods](https://laravel.com/docs/11.x/upgrade#deprecated-schema-methods) | Very Low | - |
| [Schema Builder `getColumnType()` Method](https://laravel.com/docs/11.x/upgrade#get-column-types) | Very Low | - |
| [Database Connection Interface](https://laravel.com/docs/11.x/upgrade#database-connection-interface) | Very Low | - |
| [Carbon 3](https://laravel.com/docs/11.x/upgrade#carbon-3) | Medium | - |
| [The `Mailer` Contract](https://laravel.com/docs/11.x/upgrade#the-mailer-contract) | Very Low | - |
| [Publishing Service Providers to the Application](https://laravel.com/docs/11.x/upgrade#publishing-service-providers) | Very Low | - |
| [The `BatchRepository` Interface](https://laravel.com/docs/11.x/upgrade#the-batch-repository-interface) | Very Low | - |
| [Synchronous Jobs in Database Transactions](https://laravel.com/docs/11.x/upgrade#synchronous-jobs-in-database-transactions) | Very Low | - |
| [Per-Second Rate Limiting](https://laravel.com/docs/11.x/upgrade#per-second-rate-limiting) | Medium | `RateLimitDecayMinutesToSecondsRector`, `LimitDecayMinutesPropertyToSecondsRector` ([#673](https://github.com/driftingly/rector-laravel/pull/673)) |
| [Updating Cashier Stripe](https://laravel.com/docs/11.x/upgrade#updating-cashier-stripe) | High | - |
| [Updating Spark Stripe](https://laravel.com/docs/11.x/upgrade#updating-spark-stripe) | High | - |
| [Updating Passport](https://laravel.com/docs/11.x/upgrade#passport) | High | - |
| [Updating Sanctum](https://laravel.com/docs/11.x/upgrade#updating-sanctum) | High | - |
| [Updating Telescope](https://laravel.com/docs/11.x/upgrade#telescope) | High | - |
| [Spatie Once Package](https://laravel.com/docs/11.x/upgrade#spatie-once-package) | Medium | - |

Also in the set, but not in the guide:

* `AssertSeeToAssertSeeHtmlRector` - [laravel/framework#52285](https://github.com/laravel/framework/pull/52285)
* `ReplaceQueueTraitsWithQueueableRector` - [laravel/framework@b397704](https://github.com/laravel/framework/commit/b397704f8a5bae532bd03fa4acf8aa08cd40c4e7)

<br>

## Laravel 12

| Change | Impact | Rule |
|---|---|---|
| [Updating Dependencies](https://laravel.com/docs/12.x/upgrade#updating-dependencies) | High | - |
| [Carbon 3](https://laravel.com/docs/12.x/upgrade#carbon-3) | Low | - |
| [Updating the Laravel Installer](https://laravel.com/docs/12.x/upgrade#updating-the-laravel-installer) | High | - |
| [Updated `DatabaseTokenRepository` Constructor Signature](https://laravel.com/docs/12.x/upgrade#updated-databasetokenrepository-constructor-signature) | Very Low | - |
| [Concurrency Result Index Mapping](https://laravel.com/docs/12.x/upgrade#concurrency-result-index-mapping) | Low | - |
| [Container Class Dependency Resolution](https://laravel.com/docs/12.x/upgrade#container-class-dependency-resolution) | Low | - |
| [Multi-Schema Database Inspecting](https://laravel.com/docs/12.x/upgrade#multi-schema-database-inspecting) | Low | - |
| [Database Constructor Signature Changes](https://laravel.com/docs/12.x/upgrade#database-constructor-signature-changes) | Very Low | - |
| [Models and UUIDv7](https://laravel.com/docs/12.x/upgrade#models-and-uuidv7) | Medium | `RenameClassRector`: `HasVersion7Uuids` to `HasUuids`<br>`HasUuidsToHasVersion4UuidsRector`, only in the `LARAVEL_120` set |
| [Nested Array Request Merging](https://laravel.com/docs/12.x/upgrade#nested-array-request-merging) | Low | - |
| [Route Precedence](https://laravel.com/docs/12.x/upgrade#route-precedence) | Low | - |
| [Local Filesystem Disk Default Root Path](https://laravel.com/docs/12.x/upgrade#local-filesystem-disk-default-root-path) | Low | - |
| [Image Validation Now Excludes SVGs](https://laravel.com/docs/12.x/upgrade#image-validation) | Low | - |

Also in the set, but not in the guide:

* `ContainerBindConcreteWithClosureOnlyRector` - [laravel/framework#54628](https://github.com/laravel/framework/pull/54628)
* `ScopeNamedClassMethodToScopeAttributedClassMethodRector` - [laravel/framework#54450](https://github.com/laravel/framework/pull/54450)
* `RenameMethodRector`: `Request::get()` to `input()` - [laravel/framework#58635](https://github.com/laravel/framework/pull/58635)

<br>

## Laravel 13

| Change | Impact | Rule |
|---|---|---|
| [Updating Dependencies](https://laravel.com/docs/13.x/upgrade#updating-dependencies) | High | - |
| [Updating the Laravel Installer](https://laravel.com/docs/13.x/upgrade#updating-the-laravel-installer) | High | - |
| [Cache Prefixes and Session Cookie Names](https://laravel.com/docs/13.x/upgrade#cache-prefixes-and-session-cookie-names) | Low | - |
| [`Store` and `Repository` Contracts: `touch`](https://laravel.com/docs/13.x/upgrade#store-and-repository-contracts-touch) | Very Low | - |
| [Cache `serializable_classes` Configuration](https://laravel.com/docs/13.x/upgrade#cache-serializable_classes-configuration) | Medium | - |
| [`Container::call` and Nullable Class Defaults](https://laravel.com/docs/13.x/upgrade#containercall-and-nullable-class-defaults) | Low | - |
| [`Dispatcher` Contract: `dispatchAfterResponse`](https://laravel.com/docs/13.x/upgrade#dispatcher-contract-dispatchafterresponse) | Very Low | - |
| [`ResponseFactory` Contract: `eventStream`](https://laravel.com/docs/13.x/upgrade#responsefactory-contract-eventstream) | Very Low | - |
| [`MustVerifyEmail` Contract: `markEmailAsUnverified`](https://laravel.com/docs/13.x/upgrade#mustverifyemail-contract-markemailasunverified) | Very Low | - |
| [Database `upsert` With MySQL or MariaDB](https://laravel.com/docs/13.x/upgrade#database-upsert-mariadb-mysql) | Medium | - |
| [MySQL `DELETE` Queries With `JOIN`, `ORDER BY`, and `LIMIT`](https://laravel.com/docs/13.x/upgrade#mysql-delete-queries-with-join-order-by-and-limit) | Low | - |
| [Model Booting and Nested Instantiation](https://laravel.com/docs/13.x/upgrade#model-booting-and-nested-instantiation) | Very Low | - |
| [Polymorphic Pivot Table Name Generation](https://laravel.com/docs/13.x/upgrade#polymorphic-pivot-table-name-generation) | Low | - |
| [Collection Model Serialization Restores Eager-Loaded Relations](https://laravel.com/docs/13.x/upgrade#collection-model-serialization-restores-eager-loaded-relations) | Low | - |
| [HTTP Client `Response::throw` and `throwIf` Signatures](https://laravel.com/docs/13.x/upgrade#http-client-response-throw-and-throwif-signatures) | Very Low | - |
| [Default Password Reset Subject](https://laravel.com/docs/13.x/upgrade#default-password-reset-subject) | Very Low | - |
| [Queued Notifications and Missing Models](https://laravel.com/docs/13.x/upgrade#queued-notifications-and-missing-models) | Very Low | - |
| [`JobAttempted` Event Exception Payload](https://laravel.com/docs/13.x/upgrade#jobattempted-event-exception-payload) | Low | `JobAttemptedExceptionOccurredToExceptionRector` ([#672](https://github.com/driftingly/rector-laravel/pull/672)) |
| [`QueueBusy` Event Property Rename](https://laravel.com/docs/13.x/upgrade#queuebusy-event-property-rename) | Low | `RenamePropertyRector`: `$connection` to `$connectionName` ([#672](https://github.com/driftingly/rector-laravel/pull/672)) |
| [`Queue` Contract Method Additions](https://laravel.com/docs/13.x/upgrade#queue-contract-method-additions) | Very Low | - |
| [Domain Route Registration Precedence](https://laravel.com/docs/13.x/upgrade#domain-route-registration-precedence) | Low | - |
| [Session `serialization` Configuration](https://laravel.com/docs/13.x/upgrade#session-serialization-configuration) | Low | - |
| [`withScheduling` Registration Timing](https://laravel.com/docs/13.x/upgrade#withscheduling-registration-timing) | Very Low | - |
| [Request Forgery Protection](https://laravel.com/docs/13.x/upgrade#request-forgery-protection) | High | `RenameClassRector`: `VerifyCsrfToken` and `ValidateCsrfToken` to `PreventRequestForgery` |
| [Manager `extend` Callback Binding](https://laravel.com/docs/13.x/upgrade#manager-extend-callback-binding) | Low | - |
| [`Str` Factories Reset Between Tests](https://laravel.com/docs/13.x/upgrade#str-factories-reset-between-tests) | Low | - |
| [`Js::from` Uses Unescaped Unicode By Default](https://laravel.com/docs/13.x/upgrade#jsfrom-uses-unescaped-unicode-by-default) | Very Low | - |
| [Symfony PHP 8.5 Polyfill and Global Function Conflicts](https://laravel.com/docs/13.x/upgrade#symfony-polyfill) | Low | `FuncCallToStaticCall`: `array_first()` to `Arr::first()`, in the `LARAVEL_ARRAY_STR_FUNCTION_TO_STATIC_CALL` set only |
| [Pagination Bootstrap View Names](https://laravel.com/docs/13.x/upgrade#pagination-bootstrap-view-names) | Low | `PaginationBootstrap3ViewNameRector` |
| [Global Scope Removal in Nested Where Conditions](https://laravel.com/docs/13.x/upgrade#global-scope-removal-in-nested-where-conditions) | Low | - |

Also in the set, but not in the guide:

* `LaravelSetList::LARAVEL_130` includes property-to-attribute rules, e.g. `FillablePropertyToFillableAttributeRector`, `TablePropertyToTableAttributeRector`. Embrace them, or skip particular ones via `->withSkip([FillablePropertyToFillableAttributeRector::class])`.

<br>

## Livewire 3

The guide does not state any impact.

| Change | Rule |
|---|---|
| [Upgrade PHP](https://livewire.laravel.com/docs/3.x/upgrading#upgrade-php) | - |
| [Update Livewire to version 3](https://livewire.laravel.com/docs/3.x/upgrading#update-livewire-to-version-3) | - |
| [Clear the view cache](https://livewire.laravel.com/docs/3.x/upgrading#clear-the-view-cache) | - |
| [Merge new configuration](https://livewire.laravel.com/docs/3.x/upgrading#merge-new-configuration) | - |
| [Livewire app namespace](https://livewire.laravel.com/docs/3.x/upgrading#livewire-app-namespace) | - |
| [Page component layout view](https://livewire.laravel.com/docs/3.x/upgrading#page-component-layout-view) | - |
| [Eloquent model binding](https://livewire.laravel.com/docs/3.x/upgrading#eloquent-model-binding) | - |
| [AlpineJS](https://livewire.laravel.com/docs/3.x/upgrading#alpinejs) | - |
| [`wire:model`](https://livewire.laravel.com/docs/3.x/upgrading#wiremodel) | - |
| [`@entangle`](https://livewire.laravel.com/docs/3.x/upgrading#entangle) | - |
| [Events](https://livewire.laravel.com/docs/3.x/upgrading#events) | `LivewireEmitToDispatchRector`, except positional event parameters, as Livewire 3 needs their names |
| [`emitUp()`](https://livewire.laravel.com/docs/3.x/upgrading#emitup) | - |
| [Testing events](https://livewire.laravel.com/docs/3.x/upgrading#testing-events) | `LivewireTestEmittedToDispatchedRector`, except `assertEmittedUp()`, and `LivewireTestBrowserEventToDispatchedRector` |
| [URL query string](https://livewire.laravel.com/docs/3.x/upgrading#url-query-string) | - |
| [Update published pagination views](https://livewire.laravel.com/docs/3.x/upgrading#update-published-pagination-views) | - |
| [Accessing `$this->page` directly](https://livewire.laravel.com/docs/3.x/upgrading#accessing-this-page-directly) | `LivewirePagePropertyToGetPageSetPageRector` |
| [`wire:click.prefetch`](https://livewire.laravel.com/docs/3.x/upgrading#wireclickprefetch) | - |
| [The component `$id` property](https://livewire.laravel.com/docs/3.x/upgrading#the-component-id-property) | `LivewireComponentIdToGetIdRector` |
| [Duplicate method and property names](https://livewire.laravel.com/docs/3.x/upgrading#duplicate-method-and-property-names) | - |
| [JavaScript API changes](https://livewire.laravel.com/docs/3.x/upgrading#javascript-api-changes) | - |
| [Localization](https://livewire.laravel.com/docs/3.x/upgrading#localization) | - |

Also in the set, but not in the guide:

* `LivewireComponentQueryStringToUrlAttributeRector` - [`#[Url]` attribute](https://livewire.laravel.com/docs/3.x/url)
* `LivewireComponentComputedMethodToComputedAttributeRector` - [`#[Computed]` attribute](https://livewire.laravel.com/docs/3.x/computed-properties)
* `LivewireForgetComputedToUnsetRector`: `forgetComputed()` to `unset()` - [`livewire:upgrade` command](https://github.com/livewire/livewire/blob/3.x/src/Features/SupportConsoleCommands/Commands/Upgrade/ChangeForgetComputedToUnset.php)
* `LivewireTestPayloadToSnapshotRector`: `assertPayloadSet()` to `assertSnapshotSet()` - [testing](https://livewire.laravel.com/docs/3.x/testing)
* `RenameClassRector`: `Livewire\TemporaryUploadedFile` to `Livewire\Features\SupportFileUploads\TemporaryUploadedFile` - [`livewire:upgrade` command](https://github.com/livewire/livewire/blob/3.x/src/Features/SupportConsoleCommands/Commands/Upgrade/ReplaceTemporaryUploadedFileNamespace.php)
* `RenameAttributeRector`: `#[Rule]` to `#[Validate]` - [validation](https://livewire.laravel.com/docs/3.x/validation)

<br>

## Livewire 4

| Change | Impact | Rule |
|---|---|---|
| [Installation](https://livewire.laravel.com/docs/4.x/upgrading#installation) | - | - |
| [Config file updates](https://livewire.laravel.com/docs/4.x/upgrading#config-file-updates) | High | - |
| [Routing changes](https://livewire.laravel.com/docs/4.x/upgrading#routing-changes) | High | `RouteGetToRouteLivewireRector` |
| [`wire:model` now ignores child events by default](https://livewire.laravel.com/docs/4.x/upgrading#wiremodel-now-ignores-child-events-by-default) | High | - |
| [Use `wire:navigate:scroll`](https://livewire.laravel.com/docs/4.x/upgrading#use-wirenavigatescroll) | High | - |
| [Component tags must be closed](https://livewire.laravel.com/docs/4.x/upgrading#component-tags-must-be-closed) | High | - |
| [`wire:model` modifiers now control client-side sync timing](https://livewire.laravel.com/docs/4.x/upgrading#wiremodel-modifiers-now-control-client-side-sync-timing) | Medium | - |
| [`wire:transition` now uses View Transitions API](https://livewire.laravel.com/docs/4.x/upgrading#wiretransition-now-uses-view-transitions-api) | Medium | - |
| [Performance improvements](https://livewire.laravel.com/docs/4.x/upgrading#performance-improvements) | Medium | - |
| [Update hooks consolidate array/object changes](https://livewire.laravel.com/docs/4.x/upgrading#update-hooks-consolidate-arrayobject-changes) | Medium | - |
| [Method signature changes](https://livewire.laravel.com/docs/4.x/upgrading#method-signature-changes) | Medium | `LivewireStreamPositionalToNamedArgsRector` |
| [`wire:model` now supports bracket notation](https://livewire.laravel.com/docs/4.x/upgrading#wiremodel-now-supports-bracket-notation) | Low | - |
| [Livewire Asset and Endpoint URL Changes](https://livewire.laravel.com/docs/4.x/upgrading#livewire-asset-and-endpoint-url-changes) | Low | `LivewireSetUpdateRoutePathRector` |
| [JavaScript deprecations](https://livewire.laravel.com/docs/4.x/upgrading#javascript-deprecations) | Low | - |
| [Update component imports](https://livewire.laravel.com/docs/4.x/upgrading#update-component-imports) | - | `RenameClassRector`: `Livewire\Volt\Component` to `Livewire\Component` |
| [Update route definitions](https://livewire.laravel.com/docs/4.x/upgrading#update-route-definitions) | - | `RenameStaticMethodRector`: `Volt::route()` to `Route::livewire()` |
| [Update test files](https://livewire.laravel.com/docs/4.x/upgrading#update-test-files) | - | `RenameStaticMethodRector`: `Volt::test()`, `actingAs()` and `withQueryParams()` to `Livewire` |
| [Remove Volt service provider](https://livewire.laravel.com/docs/4.x/upgrading#remove-volt-service-provider) | - | - |
| [Remove Volt package](https://livewire.laravel.com/docs/4.x/upgrading#remove-volt-package) | - | - |

The guide renames the `to:` argument of `stream()` to `el:`, but `el:` is a CSS selector, while `to:` targets `wire:stream="..."` by name. Livewire 4 still accepts `to:`, so the rule keeps it.
