<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\UnionType;
use PHPStan\Type\VoidType;
use Rector\Arguments\NodeAnalyzer\ArgumentAddingScope;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdder;
use Rector\Arguments\ValueObject\ArgumentAdderWithoutDefaultValue;
use Rector\Config\RectorConfig;
use Rector\Removing\Rector\Class_\RemoveInterfacesRector;
use Rector\Removing\Rector\ClassMethod\ArgumentRemoverRector;
use Rector\Removing\ValueObject\ArgumentRemover;
use Rector\Renaming\Rector\FuncCall\RenameFunctionRector;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Renaming\ValueObject\RenameProperty;
use Rector\Transform\Rector\StaticCall\StaticCallToFuncCallRector;
use Rector\Transform\ValueObject\StaticCallToFuncCall;
use Rector\Transform\ValueObject\StringToClassConstant;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeDeclarationRector;
use Rector\TypeDeclaration\ValueObject\AddParamTypeDeclaration;
use Rector\TypeDeclaration\ValueObject\AddReturnTypeDeclaration;
use Rector\ValueObject\Visibility;
use Rector\Visibility\Rector\Class_\ChangeMethodVisibilityRector;
use Rector\Visibility\ValueObject\ChangeMethodVisibility;
use RectorLaravel\Rector\Array_\PostgresSchemaToSearchPathConfigRector;
use RectorLaravel\Rector\Cast\DatabaseExpressionCastsToMethodCallRector;
use RectorLaravel\Rector\Class_\AddAuthContractMethodsRector;
use RectorLaravel\Rector\Class_\AddExtendsAnnotationToModelFactoriesRector;
use RectorLaravel\Rector\Class_\AddMockConsoleOutputFalseToConsoleTestsRector;
use RectorLaravel\Rector\Class_\AddOAuthenticatableInterfaceToPassportUserRector;
use RectorLaravel\Rector\Class_\AddTouchMethodToCacheStoreRector;
use RectorLaravel\Rector\Class_\AliasesPropertyToAliasesAttributeRector;
use RectorLaravel\Rector\Class_\AppendsPropertyToAppendsAttributeRector;
use RectorLaravel\Rector\Class_\BackoffPropertyToBackoffAttributeRector;
use RectorLaravel\Rector\Class_\CashierStripeOptionsToStripeRector;
use RectorLaravel\Rector\Class_\CollectedByPropertyToCollectedByAttributeRector;
use RectorLaravel\Rector\Class_\CollectsPropertyToCollectsAttributeRector;
use RectorLaravel\Rector\Class_\CommandHiddenPropertyToHiddenAttributeRector;
use RectorLaravel\Rector\Class_\ConnectionPropertyToConnectionAttributeRector;
use RectorLaravel\Rector\Class_\DateFormatPropertyToDateFormatAttributeRector;
use RectorLaravel\Rector\Class_\DelayPropertyToDelayAttributeRector;
use RectorLaravel\Rector\Class_\DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRector;
use RectorLaravel\Rector\Class_\DescriptionPropertyToDescriptionAttributeRector;
use RectorLaravel\Rector\Class_\EmptyGuardedPropertyToUnguardedAttributeRector;
use RectorLaravel\Rector\Class_\ErrorBagPropertyToErrorBagAttributeRector;
use RectorLaravel\Rector\Class_\FailOnTimeoutPropertyToFailOnTimeoutAttributeRector;
use RectorLaravel\Rector\Class_\FillablePropertyToFillableAttributeRector;
use RectorLaravel\Rector\Class_\GuardedPropertyToGuardedAttributeRector;
use RectorLaravel\Rector\Class_\HelpPropertyToHelpAttributeRector;
use RectorLaravel\Rector\Class_\HiddenPropertyToHiddenAttributeRector;
use RectorLaravel\Rector\Class_\JobConnectionPropertyToJobConnectionAttributeRector;
use RectorLaravel\Rector\Class_\MaxExceptionsPropertyToMaxExceptionsAttributeRector;
use RectorLaravel\Rector\Class_\ModelCastsPropertyToCastsMethodRector;
use RectorLaravel\Rector\Class_\NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector;
use RectorLaravel\Rector\Class_\NewFactoryMethodToUseFactoryAttributeRector;
use RectorLaravel\Rector\Class_\ObserveInBootToWhenBootedRector;
use RectorLaravel\Rector\Class_\PreserveKeysPropertyToPreserveKeysAttributeRector;
use RectorLaravel\Rector\Class_\PropertyDeferToDeferrableProviderToRector;
use RectorLaravel\Rector\Class_\QueuePropertyToQueueAttributeRector;
use RectorLaravel\Rector\Class_\RemoveTraitUseRector;
use RectorLaravel\Rector\Class_\ReplaceExpectsMethodsInTestsRector;
use RectorLaravel\Rector\Class_\ReplaceQueueTraitsWithQueueableRector;
use RectorLaravel\Rector\Class_\RouteKeyMethodToRouteKeyAttributeRector;
use RectorLaravel\Rector\Class_\SignaturePropertyToSignatureAttributeRector;
use RectorLaravel\Rector\Class_\StopOnFirstFailurePropertyToStopOnFirstFailureAttributeRector;
use RectorLaravel\Rector\Class_\TablePropertyToTableAttributeRector;
use RectorLaravel\Rector\Class_\TimeoutPropertyToTimeoutAttributeRector;
use RectorLaravel\Rector\Class_\TouchesPropertyToTouchesAttributeRector;
use RectorLaravel\Rector\Class_\TranslationLoadPathToLoadPathsRector;
use RectorLaravel\Rector\Class_\TriesPropertyToTriesAttributeRector;
use RectorLaravel\Rector\Class_\UnifyModelDatesWithCastsRector;
use RectorLaravel\Rector\Class_\UniqueForPropertyToUniqueForAttributeRector;
use RectorLaravel\Rector\Class_\VisiblePropertyToVisibleAttributeRector;
use RectorLaravel\Rector\Class_\WithoutIncrementingPropertyToWithoutIncrementingAttributeRector;
use RectorLaravel\Rector\Class_\WithoutTimestampsPropertyToWithoutTimestampsAttributeRector;
use RectorLaravel\Rector\ClassConstFetch\ForwardedAllHeaderToExplicitHeadersRector;
use RectorLaravel\Rector\ClassMethod\AddArgumentDefaultValueRector;
use RectorLaravel\Rector\ClassMethod\AddParentBootToModelClassMethodRector;
use RectorLaravel\Rector\ClassMethod\AddParentRegisterToEventServiceProviderRector;
use RectorLaravel\Rector\ClassMethod\MiddlewareResponseHeaderToHeadersSetRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;
use RectorLaravel\Rector\Expr\PaginationBootstrap3ViewNameRector;
use RectorLaravel\Rector\Expression\RemoveDoctrineTypeRegistrationRector;
use RectorLaravel\Rector\Expression\RemovePassportRoutesRector;
use RectorLaravel\Rector\FuncCall\DispatchNonShouldQueueToDispatchSyncRector;
use RectorLaravel\Rector\FuncCall\FuncCallToStaticCallRector;
use RectorLaravel\Rector\MethodCall\AddRequestToAuthenticationExceptionRedirectToRector;
use RectorLaravel\Rector\MethodCall\AssertSeeToAssertSeeHtmlRector;
use RectorLaravel\Rector\MethodCall\ChangeQueryWhereDateValueWithCarbonRector;
use RectorLaravel\Rector\MethodCall\ContainerBindConcreteWithClosureOnlyRector;
use RectorLaravel\Rector\MethodCall\DatabaseExpressionToStringToMethodCallRector;
use RectorLaravel\Rector\MethodCall\DoctrineSchemaManagerToSchemaBuilderRector;
use RectorLaravel\Rector\MethodCall\LarapexChartAddDataArgumentsOrderRector;
use RectorLaravel\Rector\MethodCall\PasswordRuleToCurrentPasswordRector;
use RectorLaravel\Rector\MethodCall\PublicPathBindingToUsePublicPathRector;
use RectorLaravel\Rector\MethodCall\RawExpressionToStringInConnectionCallRector;
use RectorLaravel\Rector\MethodCall\RedirectHomeToRouteRector;
use RectorLaravel\Rector\MethodCall\RefactorBlueprintGeometryColumnsRector;
use RectorLaravel\Rector\MethodCall\ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector;
use RectorLaravel\Rector\MethodCall\UnsignedDecimalDoubleFloatToUnsignedRector;
use RectorLaravel\Rector\MethodCall\ValidateToValidateResolvedRector;
use RectorLaravel\Rector\New_\AddGuardToLoginEventRector;
use RectorLaravel\Rector\PropertyFetch\JobAttemptedExceptionOccurredToExceptionRector;
use RectorLaravel\Rector\PropertyFetch\ReplaceFakerInstanceWithHelperRector;
use RectorLaravel\Rector\PropertyFetch\ReplaceFakerPropertyFetchWithMethodCallRector;
use RectorLaravel\Rector\StaticCall\EventStringToClassConstantRector;
use RectorLaravel\Rector\StaticCall\Redirect301ToPermanentRedirectRector;
use RectorLaravel\Rector\StaticCall\RenameStaticMethodRector;
use RectorLaravel\Rector\StaticCall\ReplaceAssertTimesSendWithAssertSentTimesRector;
use RectorLaravel\Set\Packages\Livewire\LivewireSetList;
use RectorLaravel\ValueObject\AddArgumentDefaultValue;
use RectorLaravel\ValueObject\FuncCallToStaticCall;
use RectorLaravel\ValueObject\RenameStaticMethod;
/**
 * Single composer-based config, picked up by `RectorConfig::configure()->withComposerBased(laravel: true)`.
 *
 * Every rule below is bound to the package version that introduced its upgrade. Configurable rules use
 * `ruleWithConfigurationComposerVersionBound()`; non-configurable rules implement
 * `Rector\VersionBonding\Contract\ComposerPackageConstraintInterface` and self-filter, so a plain `rule()`
 * registration only runs when the installed package version satisfies the constraint.
 *
 * A rule stays active from its version upwards, so a direct upgrade across several major versions is covered
 * by this one config.
 */
$internalFunctions = \get_defined_functions()['internal'];
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php', LivewireSetList::COMPOSER_BASED])->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Cache\CacheManager' => 'Illuminate\Contracts\Cache\Repository', 'Illuminate\Database\Eloquent\SoftDeletingTrait' => 'Illuminate\Database\Eloquent\SoftDeletes'], 'laravel/framework', '>=5.0 <6.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'links', 'render'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getFrom', 'firstItem'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getTo', 'lastItem'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getPerPage', 'perPage'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getCurrentPage', 'currentPage'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getLastPage', 'lastPage'), new MethodCallRename('Illuminate\Contracts\Pagination\Paginator', 'getTotal', 'total')], 'laravel/framework', '>=5.0 <6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Validation\Validator' => 'Illuminate\Contracts\Validation\Validator'], 'laravel/framework', '>=5.1 <6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Auth\Access\UnauthorizedException' => 'Illuminate\Auth\Access\AuthorizationException', 'Illuminate\Http\Exception\HttpResponseException' => 'Illuminate\Foundation\Validation\ValidationException', 'Illuminate\Foundation\Composer' => 'Illuminate\Support\Composer'], 'laravel/framework', '>=5.2 <6.0')->withComposerBasedRule(EventStringToClassConstantRector::class, [new StringToClassConstant('artisan.start', 'Illuminate\Console\Events\ArtisanStarting', 'class'), new StringToClassConstant('auth.attempting', 'Illuminate\Auth\Events\Attempting', 'class'), new StringToClassConstant('auth.login', 'Illuminate\Auth\Events\Login', 'class'), new StringToClassConstant('auth.logout', 'Illuminate\Auth\Events\Logout', 'class'), new StringToClassConstant('cache.missed', 'Illuminate\Cache\Events\CacheMissed', 'class'), new StringToClassConstant('cache.hit', 'Illuminate\Cache\Events\CacheHit', 'class'), new StringToClassConstant('cache.write', 'Illuminate\Cache\Events\KeyWritten', 'class'), new StringToClassConstant('cache.delete', 'Illuminate\Cache\Events\KeyForgotten', 'class'), new StringToClassConstant('illuminate.query', 'Illuminate\Database\Events\QueryExecuted', 'class'), new StringToClassConstant('illuminate.queue.before', 'Illuminate\Queue\Events\JobProcessing', 'class'), new StringToClassConstant('illuminate.queue.after', 'Illuminate\Queue\Events\JobProcessed', 'class'), new StringToClassConstant('illuminate.queue.failed', 'Illuminate\Queue\Events\JobFailed', 'class'), new StringToClassConstant('illuminate.queue.stopping', 'Illuminate\Queue\Events\WorkerStopping', 'class'), new StringToClassConstant('mailer.sending', 'Illuminate\Mail\Events\MessageSending', 'class'), new StringToClassConstant('router.matched', 'Illuminate\Routing\Events\RouteMatched', 'class')], 'laravel/framework', '>=5.2 <6.0')->withComposerBasedRule(RemoveTraitUseRector::class, ['Illuminate\Foundation\Auth\Access\AuthorizesResources'], 'laravel/framework', '>=5.3 <6.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Support\Collection', 'lists', 'pluck'), new MethodCallRename('Illuminate\Database\Query\Builder', 'lists', 'pluck'), new MethodCallRename('Illuminate\Database\Eloquent\Collection', 'withHidden', 'makeVisible'), new MethodCallRename('Illuminate\Database\Eloquent\Model', 'withHidden', 'makeVisible')], 'laravel/framework', '>=5.3 <6.0')->withComposerBasedRule(RemoveInterfacesRector::class, ['Illuminate\Contracts\Bus\SelfHandling'], 'laravel/framework', '>=5.3 <6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Database\Eloquent\ScopeInterface' => 'Illuminate\Database\Eloquent\Scope', 'Illuminate\View\Expression' => 'Illuminate\Support\HtmlString'], 'laravel/framework', '>=5.3 <6.0')->withComposerBasedRule(StaticCallToFuncCallRector::class, [new StaticCallToFuncCall('Illuminate\Support\Str', 'randomBytes', 'random_bytes'), new StaticCallToFuncCall('Illuminate\Support\Str', 'equals', 'hash_equals')], 'laravel/framework', '>=5.3 <6.0')->withComposerBasedRule(EventStringToClassConstantRector::class, [new StringToClassConstant('kernel.handled', 'Illuminate\Foundation\Http\Events\RequestHandled', 'class'), new StringToClassConstant('locale.changed', 'Illuminate\Foundation\Events\LocaleUpdated', 'class'), new StringToClassConstant('illuminate.log', 'Illuminate\Log\Events\MessageLogged', 'class')], 'laravel/framework', '>=5.4 <6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Console\AppNamespaceDetectorTrait' => 'Illuminate\Console\DetectsApplicationNamespace', 'Illuminate\Http\Exception\HttpResponseException' => 'Illuminate\Http\Exceptions\HttpResponseException', 'Illuminate\Http\Exception\PostTooLargeException' => 'Illuminate\Http\Exceptions\PostTooLargeException', 'Illuminate\Foundation\Http\Middleware\VerifyPostSize' => 'Illuminate\Foundation\Http\Middleware\ValidatePostSize', 'RectorPrefix202612\Symfony\Component\HttpFoundation\Session\SessionInterface' => 'Illuminate\Contracts\Session\Session'], 'laravel/framework', '>=5.4 <6.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Database\Eloquent\Relations\BelongsToMany', 'setJoin', 'performJoin'), new MethodCallRename('Illuminate\Database\Eloquent\Relations\BelongsToMany', 'getRelatedIds', 'allRelatedIds'), new MethodCallRename('Illuminate\Routing\Router', 'middleware', 'aliasMiddleware'), new MethodCallRename('Illuminate\Routing\Route', 'getPath', 'uri'), new MethodCallRename('Illuminate\Routing\Route', 'getUri', 'uri'), new MethodCallRename('Illuminate\Routing\Route', 'getMethods', 'methods'), new MethodCallRename('Illuminate\Routing\Route', 'getParameter', 'parameter'), new MethodCallRename('Illuminate\Contracts\Session\Session', 'set', 'put'), new MethodCallRename('Illuminate\Contracts\Session\Session', 'getToken', 'token'), new MethodCallRename('Illuminate\Support\Facades\Request', 'setSession', 'setLaravelSession'), new MethodCallRename('Illuminate\Http\Request', 'setSession', 'setLaravelSession'), new MethodCallRename('Illuminate\Routing\UrlGenerator', 'forceSchema', 'forceScheme'), new MethodCallRename('Illuminate\Validation\Validator', 'addError', 'addFailure'), new MethodCallRename('Illuminate\Validation\Validator', 'doReplacements', 'makeReplacements'), new MethodCallRename('Illuminate\Foundation\Testing\Concerns\InteractsWithDatabase', 'seeInDatabase', 'assertDatabaseHas'), new MethodCallRename('Illuminate\Foundation\Testing\Concerns\InteractsWithDatabase', 'missingFromDatabase', 'assertDatabaseMissing'), new MethodCallRename('Illuminate\Foundation\Testing\Concerns\InteractsWithDatabase', 'dontSeeInDatabase', 'assertDatabaseMissing'), new MethodCallRename('Illuminate\Foundation\Testing\Concerns\InteractsWithDatabase', 'notSeeInDatabase', 'assertDatabaseMissing')], 'laravel/framework', '>=5.4 <6.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Console\Command', 'fire', 'handle')], 'laravel/framework', '>=5.5 <6.0')->withComposerBasedRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Database\Eloquent\Concerns\HasEvents', 'events', 'dispatchesEvents'), new RenameProperty('Illuminate\Database\Eloquent\Relations\Pivot', 'parent', 'pivotParent')], 'laravel/framework', '>=5.5 <6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Translation\LoaderInterface' => 'Illuminate\Contracts\Translation\Loader'], 'laravel/framework', '>=5.5 <6.0')->withRules([ValidateToValidateResolvedRector::class])->withComposerBasedRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Routing\Router', 'addRoute', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Contracts\Auth\Access\Gate', 'raw', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Database\Grammar', 'getDateFormat', Visibility::PUBLIC)], 'laravel/framework', '>=5.6 <6.0')->withComposerBasedRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Routing\Router', 'addRoute', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Contracts\Auth\Access\Gate', 'raw', Visibility::PUBLIC)], 'laravel/framework', '>=5.7 <6.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Auth\Middleware\Authenticate', 'authenticate', 0, 'request'), new ArgumentAdder('Illuminate\Foundation\Auth\ResetsPasswords', 'sendResetResponse', 0, 'request', null, new ObjectType('Illuminate\Http\Illuminate\Http')), new ArgumentAdder('Illuminate\Foundation\Auth\SendsPasswordResetEmails', 'sendResetLinkResponse', 0, 'request', null, new ObjectType('Illuminate\Http\Illuminate\Http')), new ArgumentAdder('Illuminate\Database\ConnectionInterface', 'select', 2, 'useReadPdo', \true), new ArgumentAdder('Illuminate\Database\ConnectionInterface', 'selectOne', 2, 'useReadPdo', \true)], 'laravel/framework', '>=5.7 <6.0')->withComposerBasedRule(ArgumentRemoverRector::class, [new ArgumentRemover('Illuminate\Foundation\Application', 'register', 1, ['name' => 'options'])], 'laravel/framework', '>=5.7 <6.0')->withRules([Redirect301ToPermanentRedirectRector::class, AddParentBootToModelClassMethodRector::class, ChangeQueryWhereDateValueWithCarbonRector::class, AddMockConsoleOutputFalseToConsoleTestsRector::class, AddGuardToLoginEventRector::class])->withComposerBasedRule(FuncCallToStaticCallRector::class, \array_filter([new FuncCallToStaticCall('array_add', 'Illuminate\Support\Arr', 'add'), new FuncCallToStaticCall('array_collapse', 'Illuminate\Support\Arr', 'collapse'), new FuncCallToStaticCall('array_divide', 'Illuminate\Support\Arr', 'divide'), new FuncCallToStaticCall('array_dot', 'Illuminate\Support\Arr', 'dot'), new FuncCallToStaticCall('array_except', 'Illuminate\Support\Arr', 'except'), new FuncCallToStaticCall('array_first', 'Illuminate\Support\Arr', 'first'), new FuncCallToStaticCall('array_flatten', 'Illuminate\Support\Arr', 'flatten'), new FuncCallToStaticCall('array_forget', 'Illuminate\Support\Arr', 'forget'), new FuncCallToStaticCall('array_get', 'Illuminate\Support\Arr', 'get'), new FuncCallToStaticCall('array_has', 'Illuminate\Support\Arr', 'has'), new FuncCallToStaticCall('array_last', 'Illuminate\Support\Arr', 'last'), new FuncCallToStaticCall('array_only', 'Illuminate\Support\Arr', 'only'), new FuncCallToStaticCall('array_pluck', 'Illuminate\Support\Arr', 'pluck'), new FuncCallToStaticCall('array_prepend', 'Illuminate\Support\Arr', 'prepend'), new FuncCallToStaticCall('array_pull', 'Illuminate\Support\Arr', 'pull'), new FuncCallToStaticCall('array_random', 'Illuminate\Support\Arr', 'random'), new FuncCallToStaticCall('array_sort', 'Illuminate\Support\Arr', 'sort'), new FuncCallToStaticCall('array_sort_recursive', 'Illuminate\Support\Arr', 'sortRecursive'), new FuncCallToStaticCall('array_where', 'Illuminate\Support\Arr', 'where'), new FuncCallToStaticCall('array_wrap', 'Illuminate\Support\Arr', 'wrap'), new FuncCallToStaticCall('array_set', 'Illuminate\Support\Arr', 'set'), new FuncCallToStaticCall('camel_case', 'Illuminate\Support\Str', 'camel'), new FuncCallToStaticCall('ends_with', 'Illuminate\Support\Str', 'endsWith'), new FuncCallToStaticCall('kebab_case', 'Illuminate\Support\Str', 'kebab'), new FuncCallToStaticCall('snake_case', 'Illuminate\Support\Str', 'snake'), new FuncCallToStaticCall('starts_with', 'Illuminate\Support\Str', 'startsWith'), new FuncCallToStaticCall('str_after', 'Illuminate\Support\Str', 'after'), new FuncCallToStaticCall('str_before', 'Illuminate\Support\Str', 'before'), new FuncCallToStaticCall('str_contains', 'Illuminate\Support\Str', 'contains'), new FuncCallToStaticCall('str_finish', 'Illuminate\Support\Str', 'finish'), new FuncCallToStaticCall('str_is', 'Illuminate\Support\Str', 'is'), new FuncCallToStaticCall('str_limit', 'Illuminate\Support\Str', 'limit'), new FuncCallToStaticCall('str_plural', 'Illuminate\Support\Str', 'plural'), new FuncCallToStaticCall('str_random', 'Illuminate\Support\Str', 'random'), new FuncCallToStaticCall('str_replace_array', 'Illuminate\Support\Str', 'replaceArray'), new FuncCallToStaticCall('str_replace_first', 'Illuminate\Support\Str', 'replaceFirst'), new FuncCallToStaticCall('str_replace_last', 'Illuminate\Support\Str', 'replaceLast'), new FuncCallToStaticCall('str_singular', 'Illuminate\Support\Str', 'singular'), new FuncCallToStaticCall('str_slug', 'Illuminate\Support\Str', 'slug'), new FuncCallToStaticCall('str_start', 'Illuminate\Support\Str', 'start'), new FuncCallToStaticCall('studly_case', 'Illuminate\Support\Str', 'studly'), new FuncCallToStaticCall('title_case', 'Illuminate\Support\Str', 'title')], fn(FuncCallToStaticCall $function): bool => !\in_array($function->getOldFuncName(), $internalFunctions, \true)), 'laravel/framework', '>=5.8 <6.0')->withComposerBasedRule(AddReturnTypeDeclarationRector::class, [new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Repository', 'put', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Repository', 'forever', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'put', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'putMany', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'forever', new BooleanType())], 'laravel/framework', '>=5.8 <6.0')->withComposerBasedRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Routing\UrlGenerator', 'cachedSchema', 'cachedScheme')], 'laravel/framework', '>=5.8 <6.0')->withRules([PropertyDeferToDeferrableProviderToRector::class])->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Auth\Access\Gate', 'access', 'inspect'), new MethodCallRename('Illuminate\Support\Facades\Lang', 'trans', 'get'), new MethodCallRename('Illuminate\Support\Facades\Lang', 'transChoice', 'choice'), new MethodCallRename('Illuminate\Translation\Translator', 'getFromJson', 'get')], 'laravel/framework', '>=6.0')->withComposerBasedRule(RenameStaticMethodRector::class, [new RenameStaticMethod('Illuminate\Support\Facades\Input', 'get', 'Illuminate\Support\Facades\Request', 'input')], 'laravel/framework', '>=6.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Support\Facades\Input' => 'Illuminate\Support\Facades\Request'], 'laravel/framework', '>=6.0')->withComposerBasedRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Foundation\Http\FormRequest', 'validationData', Visibility::PUBLIC)], 'laravel/framework', '>=6.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Database\Capsule\Manager', 'table', 1, 'as')], 'laravel/framework', '>=6.0')->withComposerBasedRule(AddParamTypeDeclarationRector::class, [new AddParamTypeDeclaration('Illuminate\Contracts\Debug\ExceptionHandler', 'report', 0, new ObjectType('Throwable')), new AddParamTypeDeclaration('Illuminate\Contracts\Debug\ExceptionHandler', 'shouldReport', 0, new ObjectType('Throwable')), new AddParamTypeDeclaration('Illuminate\Contracts\Debug\ExceptionHandler', 'render', 1, new ObjectType('Throwable')), new AddParamTypeDeclaration('Illuminate\Contracts\Debug\ExceptionHandler', 'renderForConsole', 1, new ObjectType('Throwable'))], 'laravel/framework', '>=7.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Contracts\Routing\UrlRoutable', 'resolveRouteBinding', 1, 'field')], 'laravel/framework', '>=7.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Database\Eloquent\Concerns\HidesAttributes', 'addHidden', 'makeHidden'), new MethodCallRename('Illuminate\Database\Eloquent\Concerns\HidesAttributes', 'addVisible', 'makeVisible')], 'laravel/framework', '>=7.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Http\Resources\Json\Resource' => 'Illuminate\Http\Resources\Json\JsonResource', 'Illuminate\Foundation\Testing\TestResponse' => 'Illuminate\Testing\TestResponse', 'Illuminate\Foundation\Testing\Assert' => 'Illuminate\Testing\Assert'], 'laravel/framework', '>=7.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdderWithoutDefaultValue('Illuminate\Contracts\Database\Eloquent\Castable', 'castUsing', 0, 'arguments', new ArrayType(new MixedType(), new MixedType()))], 'laravel/framework', '>=8.0')->withComposerBasedRule(AddArgumentDefaultValueRector::class, [new AddArgumentDefaultValue('Illuminate\Contracts\Events\Dispatcher', 'listen', 1, null)], 'laravel/framework', '>=8.0')->withRules([AddParentRegisterToEventServiceProviderRector::class])->withComposerBasedRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Support\Manager', 'app', 'container'), new RenameProperty('Illuminate\Contracts\Queue\ShouldQueue', 'retryAfter', 'backoff'), new RenameProperty('Illuminate\Contracts\Queue\ShouldQueue', 'timeoutAt', 'retryUntil')], 'laravel/framework', '>=8.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Mail\PendingMail', 'sendNow', 'send')], 'laravel/framework', '>=8.0 <11.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Contracts\Queue\ShouldQueue', 'retryAfter', 'backoff'), new MethodCallRename('Illuminate\Contracts\Queue\ShouldQueue', 'timeoutAt', 'retryUntil'), new MethodCallRename('Illuminate\Testing\TestResponse', 'decodeResponseJson', 'json')], 'laravel/framework', '>=8.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Contracts\Foundation\Application', 'storagePath', 0, 'path', '', null, ArgumentAddingScope::SCOPE_CLASS_METHOD)], 'laravel/framework', '>=9.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Foundation\Application', 'langPath', 0, 'path', '', null, ArgumentAddingScope::SCOPE_CLASS_METHOD)], 'laravel/framework', '>=9.0')->withComposerBasedRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Database\Eloquent\Model', 'touch', 0, 'attribute', null, null, ArgumentAddingScope::SCOPE_CLASS_METHOD)], 'laravel/framework', '>=9.0')->withComposerBasedRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Foundation\Exceptions\Handler', 'ignore', Visibility::PUBLIC)], 'laravel/framework', '>=9.0')->withRules([ReplaceFakerInstanceWithHelperRector::class, AddExtendsAnnotationToModelFactoriesRector::class])->withComposerBasedRule(RenameMethodRector::class, [
    new MethodCallRename('Illuminate\Support\Enumerable', 'reduceWithKeys', 'reduce'),
    new MethodCallRename('Illuminate\Support\Enumerable', 'reduceMany', 'reduceSpread'),
    new MethodCallRename('Illuminate\Mail\Message', 'getSwiftMessage', 'getSymfonyMessage'),
    new MethodCallRename('Illuminate\Mail\Mailable', 'withSwiftMessage', 'withSymfonyMessage'),
    new MethodCallRename('Illuminate\Notifications\Messages\MailMessage', 'withSwiftMessage', 'withSymfonyMessage'),
    new MethodCallRename('Illuminate\Mail\Mailer', 'getSwiftMailer', 'getSymfonyTransport'),
    new MethodCallRename('Illuminate\Mail\Mailer', 'setSwiftMailer', 'setSymfonyTransport'),
    new MethodCallRename('Illuminate\Mail\MailManager', 'createTransport', 'createSymfonyTransport'),
    new MethodCallRename('Illuminate\Testing\TestResponse', 'assertDeleted', 'assertModelMissing'),
    // Flysystem 1 methods, https://laravel.com/docs/9.x/upgrade#flysystem-3
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getSize', 'size'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getSize', 'size'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getSize', 'size'),
], 'laravel/framework', '>=9.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Fideloper\Proxy\TrustProxies' => 'Illuminate\Http\Middleware\TrustProxies'], 'laravel/framework', '>=9.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Fruitcake\Cors\HandleCors' => 'Illuminate\Http\Middleware\HandleCors'], 'laravel/framework', '>=9.2')->withRules([
    MigrateToSimplifiedAttributeRector::class,
    PasswordRuleToCurrentPasswordRector::class,
    PostgresSchemaToSearchPathConfigRector::class,
    ForwardedAllHeaderToExplicitHeadersRector::class,
    // ---------------------------------------------------------------------------------------------
    // Laravel 10.0 — see https://laravel.com/docs/10.x/upgrade
    // ---------------------------------------------------------------------------------------------
    UnifyModelDatesWithCastsRector::class,
    DatabaseExpressionCastsToMethodCallRector::class,
    DatabaseExpressionToStringToMethodCallRector::class,
    ReplaceExpectsMethodsInTestsRector::class,
    ReplaceAssertTimesSendWithAssertSentTimesRector::class,
    ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector::class,
    TranslationLoadPathToLoadPathsRector::class,
    PublicPathBindingToUsePublicPathRector::class,
    RawExpressionToStringInConnectionCallRector::class,
    RedirectHomeToRouteRector::class,
])->withComposerBasedRule(AddParamTypeDeclarationRector::class, [new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Processor\ProcessorInterface', '__invoke', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Formatter\FormatterInterface', 'format', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\HandlerInterface', 'isHandling', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\HandlerInterface', 'handle', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\AbstractProcessingHandler', 'write', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord'))], 'laravel/framework', '>=10.0')->withComposerBasedRule(AddReturnTypeDeclarationRector::class, [new AddReturnTypeDeclaration('RectorPrefix202612\Monolog\Processor\ProcessorInterface', '__invoke', new ObjectType('RectorPrefix202612\Monolog\LogRecord'))], 'laravel/framework', '>=10.0')->withComposerBasedRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Foundation\Http\Kernel', 'routeMiddleware', 'middlewareAliases')], 'laravel/framework', '>=10.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Support\Facades\Bus', 'dispatchNow', 'dispatchSync'), new MethodCallRename('Illuminate\Foundation\Bus\Dispatchable', 'dispatchNow', 'dispatchSync'), new MethodCallRename('Illuminate\Foundation\Bus\DispatchesJobs', 'dispatchNow', 'dispatchSync')], 'laravel/framework', '>=10.0')->withComposerBasedRule(RenameFunctionRector::class, ['dispatch_now' => 'dispatch_sync'], 'laravel/framework', '>=10.0')->withRules([
    DispatchNonShouldQueueToDispatchSyncRector::class,
    // ---------------------------------------------------------------------------------------------
    // Laravel 11.0 — see https://laravel.com/docs/11.x/upgrade
    // ---------------------------------------------------------------------------------------------
    ModelCastsPropertyToCastsMethodRector::class,
    RefactorBlueprintGeometryColumnsRector::class,
    UnsignedDecimalDoubleFloatToUnsignedRector::class,
    AssertSeeToAssertSeeHtmlRector::class,
    ReplaceQueueTraitsWithQueueableRector::class,
    AddAuthContractMethodsRector::class,
    RemoveDoctrineTypeRegistrationRector::class,
    AddRequestToAuthenticationExceptionRedirectToRector::class,
    DoctrineSchemaManagerToSchemaBuilderRector::class,
    // ---------------------------------------------------------------------------------------------
    // Laravel 12.0 — see https://laravel.com/docs/12.x/upgrade
    // ---------------------------------------------------------------------------------------------
    ContainerBindConcreteWithClosureOnlyRector::class,
    ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,
])->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Http\Request', 'get', 'input'), new MethodCallRename('Illuminate\Support\Facades\Request', 'get', 'input')], 'laravel/framework', '>=12.0')->withComposerBasedRule(RemoveTraitUseRector::class, ['RectorPrefix202612\Staudenmeir\EloquentEagerLimit\HasEagerLimit'], 'laravel/framework', '>=11.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids' => 'Illuminate\Database\Eloquent\Concerns\HasUuids'], 'laravel/framework', '>=12.0')->withComposerBasedRule(RenameClassRector::class, ['Illuminate\Foundation\Http\Middleware\VerifyCsrfToken' => 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery', 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken' => 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery'], 'laravel/framework', '>=13.0')->withComposerBasedRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Queue\Events\QueueBusy', 'connection', 'connectionName')], 'laravel/framework', '>=13.0')->withRules([
    PaginationBootstrap3ViewNameRector::class,
    JobAttemptedExceptionOccurredToExceptionRector::class,
    AddTouchMethodToCacheStoreRector::class,
    ObserveInBootToWhenBootedRector::class,
    // Console
    AliasesPropertyToAliasesAttributeRector::class,
    CommandHiddenPropertyToHiddenAttributeRector::class,
    DescriptionPropertyToDescriptionAttributeRector::class,
    HelpPropertyToHelpAttributeRector::class,
    SignaturePropertyToSignatureAttributeRector::class,
    // Eloquent
    AppendsPropertyToAppendsAttributeRector::class,
    CollectedByPropertyToCollectedByAttributeRector::class,
    ConnectionPropertyToConnectionAttributeRector::class,
    DateFormatPropertyToDateFormatAttributeRector::class,
    EmptyGuardedPropertyToUnguardedAttributeRector::class,
    FillablePropertyToFillableAttributeRector::class,
    GuardedPropertyToGuardedAttributeRector::class,
    HiddenPropertyToHiddenAttributeRector::class,
    NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector::class,
    NewFactoryMethodToUseFactoryAttributeRector::class,
    RouteKeyMethodToRouteKeyAttributeRector::class,
    TablePropertyToTableAttributeRector::class,
    TouchesPropertyToTouchesAttributeRector::class,
    VisiblePropertyToVisibleAttributeRector::class,
    WithoutIncrementingPropertyToWithoutIncrementingAttributeRector::class,
    WithoutTimestampsPropertyToWithoutTimestampsAttributeRector::class,
    // API Resource
    CollectsPropertyToCollectsAttributeRector::class,
    PreserveKeysPropertyToPreserveKeysAttributeRector::class,
    // Form Request
    ErrorBagPropertyToErrorBagAttributeRector::class,
    StopOnFirstFailurePropertyToStopOnFirstFailureAttributeRector::class,
    // Queue
    BackoffPropertyToBackoffAttributeRector::class,
    DelayPropertyToDelayAttributeRector::class,
    DeleteWhenMissingModelsPropertyToDeleteWhenMissingModelsAttributeRector::class,
    FailOnTimeoutPropertyToFailOnTimeoutAttributeRector::class,
    JobConnectionPropertyToJobConnectionAttributeRector::class,
    MaxExceptionsPropertyToMaxExceptionsAttributeRector::class,
    QueuePropertyToQueueAttributeRector::class,
    TimeoutPropertyToTimeoutAttributeRector::class,
    TriesPropertyToTriesAttributeRector::class,
    UniqueForPropertyToUniqueForAttributeRector::class,
    // ---------------------------------------------------------------------------------------------
    // fakerphp/faker 1.0
    // ---------------------------------------------------------------------------------------------
    ReplaceFakerPropertyFetchWithMethodCallRector::class,
])->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'subscribedToPlan', 'subscribedToPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'onPlan', 'onPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'planTaxRates', 'priceTaxRates'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\SubscriptionBuilder', 'plan', 'price'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\SubscriptionBuilder', 'meteredPlan', 'meteredPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasMultiplePlans', 'hasMultiplePrices'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasSinglePlan', 'hasSinglePrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasPlan', 'hasPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'addPlan', 'addPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'addPlanAndInvoice', 'addPriceAndInvoice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'removePlan', 'removePrice')], 'laravel/cashier', '>=13.0')->withRules([CashierStripeOptionsToStripeRector::class])->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'removePaymentMethod', 'deletePaymentMethod'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Payment', 'isCancelled', 'isCanceled'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'cancelled', 'canceled'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'markAsCancelled', 'markAsCanceled')], 'laravel/cashier', '>=14.0')->withRules([RemovePassportRoutesRector::class, AddOAuthenticatableInterfaceToPassportUserRector::class, MiddlewareResponseHeaderToHeadersSetRector::class])->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckScopes' => 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckToken', 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckForAnyScope' => 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckTokenForAnyScope', 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckClientCredentials' => 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckToken', 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckClientCredentialsForAnyScope' => 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckTokenForAnyScope', 'RectorPrefix202612\Laravel\Passport\Http\Middleware\CheckCredentials' => 'RectorPrefix202612\Laravel\Passport\Http\Middleware\ValidateToken'], 'laravel/passport', '>=13.0')->withComposerBasedRule(AddReturnTypeDeclarationRector::class, [new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\FromArray', 'array', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\FromCollection', 'collection', new ObjectType('Illuminate\Support\Enumerable')), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\FromGenerator', 'generator', new ObjectType('Generator')), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\FromIterator', 'iterator', new ObjectType('Iterator')), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\FromView', 'view', new ObjectType('Illuminate\Contracts\View\View')), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\ToArray', 'array', new VoidType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\ToCollection', 'collection', new VoidType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\ToModel', 'model', new UnionType([new ObjectType('Illuminate\Database\Eloquent\Model'), new ArrayType(new MixedType(), new MixedType()), new NullType()])), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\SkipsOnError', 'onError', new VoidType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\SkipsOnFailure', 'onFailure', new VoidType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\SkipsUnknownSheets', 'onUnknownSheet', new VoidType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithBatchInserts', 'batchSize', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithChunkReading', 'chunkSize', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithColumnFormatting', 'columnFormats', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithColumnLimit', 'endColumn', new StringType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithColumnWidths', 'columnWidths', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithCustomChunkSize', 'chunkSize', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithCustomCsvSettings', 'getCsvSettings', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithCustomQuerySize', 'querySize', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithCustomStartCell', 'startCell', new StringType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithEvents', 'registerEvents', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithHeadings', 'headings', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithLimit', 'limit', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithMappedCells', 'mapping', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithMapping', 'map', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithMultipleSheets', 'sheets', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithProperties', 'properties', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithStartRow', 'startRow', new IntegerType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithStyles', 'styles', new UnionType([new ArrayType(new MixedType(), new MixedType()), new NullType()])), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithTitle', 'title', new StringType()), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithUpsertColumns', 'upsertColumns', new ArrayType(new MixedType(), new MixedType())), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithUpserts', 'uniqueBy', new UnionType([new StringType(), new ArrayType(new MixedType(), new MixedType())])), new AddReturnTypeDeclaration('RectorPrefix202612\Maatwebsite\Excel\Concerns\WithValidation', 'rules', new ArrayType(new MixedType(), new MixedType()))], 'maatwebsite/excel', '>=4.0')->withRules([LarapexChartAddDataArgumentsOrderRector::class])->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Barryvdh\DomPDF\Facade' => 'RectorPrefix202612\Barryvdh\DomPDF\Facade\Pdf'], 'barryvdh/laravel-dompdf', '>=2.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Barryvdh\Debugbar\Facade' => 'RectorPrefix202612\Fruitcake\LaravelDebugbar\Facades\Debugbar', 'RectorPrefix202612\Barryvdh\Debugbar\Facades\Debugbar' => 'RectorPrefix202612\Fruitcake\LaravelDebugbar\Facades\Debugbar', 'RectorPrefix202612\Barryvdh\Debugbar\LaravelDebugbar' => 'RectorPrefix202612\Fruitcake\LaravelDebugbar\LaravelDebugbar', 'RectorPrefix202612\Barryvdh\Debugbar\Middleware\DebugbarEnabled' => 'RectorPrefix202612\Fruitcake\LaravelDebugbar\Middleware\DebugbarEnabled', 'RectorPrefix202612\Barryvdh\Debugbar\ServiceProvider' => 'RectorPrefix202612\Fruitcake\LaravelDebugbar\ServiceProvider'], 'fruitcake/laravel-debugbar', '>=4.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Intervention\Image\Facades\Image' => 'RectorPrefix202612\Intervention\Image\Laravel\Facades\Image', 'RectorPrefix202612\Intervention\Image\ImageServiceProvider' => 'RectorPrefix202612\Intervention\Image\Laravel\ServiceProvider'], 'intervention/image-laravel', '>=1.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Spatie\Permission\Middlewares\PermissionMiddleware' => 'RectorPrefix202612\Spatie\Permission\Middleware\PermissionMiddleware', 'RectorPrefix202612\Spatie\Permission\Middlewares\RoleMiddleware' => 'RectorPrefix202612\Spatie\Permission\Middleware\RoleMiddleware', 'RectorPrefix202612\Spatie\Permission\Middlewares\RoleOrPermissionMiddleware' => 'RectorPrefix202612\Spatie\Permission\Middleware\RoleOrPermissionMiddleware'], 'spatie/laravel-permission', '>=6.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Spatie\ResponseCache\Serializers\DefaultSerializer' => 'RectorPrefix202612\Spatie\ResponseCache\Serializers\JsonSerializer'], 'spatie/laravel-responsecache', '>=8.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Spatie\Activitylog\ActivityLogger' => 'RectorPrefix202612\Spatie\Activitylog\Support\ActivityLogger', 'RectorPrefix202612\Spatie\Activitylog\ActivityLogStatus' => 'RectorPrefix202612\Spatie\Activitylog\Support\ActivityLogStatus', 'RectorPrefix202612\Spatie\Activitylog\CauserResolver' => 'RectorPrefix202612\Spatie\Activitylog\Support\CauserResolver', 'RectorPrefix202612\Spatie\Activitylog\LogOptions' => 'RectorPrefix202612\Spatie\Activitylog\Support\LogOptions', 'RectorPrefix202612\Spatie\Activitylog\PendingActivityLog' => 'RectorPrefix202612\Spatie\Activitylog\Support\PendingActivityLog', 'RectorPrefix202612\Spatie\Activitylog\CleanActivitylogCommand' => 'RectorPrefix202612\Spatie\Activitylog\Commands\CleanActivitylogCommand', 'RectorPrefix202612\Spatie\Activitylog\Traits\CausesActivity' => 'RectorPrefix202612\Spatie\Activitylog\Models\Concerns\CausesActivity', 'RectorPrefix202612\Spatie\Activitylog\Traits\LogsActivity' => 'RectorPrefix202612\Spatie\Activitylog\Models\Concerns\LogsActivity'], 'spatie/laravel-activitylog', '>=5.0')->withComposerBasedRule(RenameMethodRector::class, [new MethodCallRename('RectorPrefix202612\Spatie\Activitylog\Models\Activity', 'getExtraProperty', 'getProperty'), new MethodCallRename('RectorPrefix202612\Spatie\Activitylog\Support\LogOptions', 'dontSubmitEmptyLogs', 'dontLogEmptyChanges'), new MethodCallRename('RectorPrefix202612\Spatie\Activitylog\Support\LogOptions', 'submitEmptyLogs', 'logEmptyChanges'), new MethodCallRename('RectorPrefix202612\Spatie\Activitylog\LogOptions', 'dontSubmitEmptyLogs', 'dontLogEmptyChanges'), new MethodCallRename('RectorPrefix202612\Spatie\Activitylog\LogOptions', 'submitEmptyLogs', 'logEmptyChanges')], 'spatie/laravel-activitylog', '>=5.0');
