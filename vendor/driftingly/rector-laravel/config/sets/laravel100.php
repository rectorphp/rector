<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use PHPStan\Type\ObjectType;
use Rector\Arguments\NodeAnalyzer\ArgumentAddingScope;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdder;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\FuncCall\RenameFunctionRector;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Renaming\ValueObject\RenameProperty;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeDeclarationRector;
use Rector\TypeDeclaration\ValueObject\AddParamTypeDeclaration;
use Rector\TypeDeclaration\ValueObject\AddReturnTypeDeclaration;
use RectorLaravel\Rector\Cast\DatabaseExpressionCastsToMethodCallRector;
use RectorLaravel\Rector\Class_\ReplaceExpectsMethodsInTestsRector;
use RectorLaravel\Rector\Class_\TranslationLoadPathToLoadPathsRector;
use RectorLaravel\Rector\Class_\UnifyModelDatesWithCastsRector;
use RectorLaravel\Rector\FuncCall\DispatchNonShouldQueueToDispatchSyncRector;
use RectorLaravel\Rector\MethodCall\DatabaseExpressionToStringToMethodCallRector;
use RectorLaravel\Rector\MethodCall\PublicPathBindingToUsePublicPathRector;
use RectorLaravel\Rector\MethodCall\RawExpressionToStringInConnectionCallRector;
use RectorLaravel\Rector\MethodCall\RedirectHomeToRouteRector;
use RectorLaravel\Rector\MethodCall\ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector;
use RectorLaravel\Rector\StaticCall\ReplaceAssertTimesSendWithAssertSentTimesRector;
// see https://laravel.com/docs/10.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
    // https://github.com/laravel/framework/pull/32856/files
    UnifyModelDatesWithCastsRector::class,
    // https://github.com/laravel/framework/pull/44784/files
    DatabaseExpressionCastsToMethodCallRector::class,
    DatabaseExpressionToStringToMethodCallRector::class,
    // https://github.com/laravel/framework/pull/41136/files
    ReplaceExpectsMethodsInTestsRector::class,
    ReplaceAssertTimesSendWithAssertSentTimesRector::class,
    ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector::class,
    TranslationLoadPathToLoadPathsRector::class,
    PublicPathBindingToUsePublicPathRector::class,
    RawExpressionToStringInConnectionCallRector::class,
    RedirectHomeToRouteRector::class,
])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Database\Schema\Blueprint', 'ulid', 0, 'column', 'uuid', null, ArgumentAddingScope::SCOPE_METHOD_CALL)])->withConfiguredRule(AddParamTypeDeclarationRector::class, [new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Processor\ProcessorInterface', '__invoke', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Formatter\FormatterInterface', 'format', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\HandlerInterface', 'isHandling', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\HandlerInterface', 'handle', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord')), new AddParamTypeDeclaration('RectorPrefix202612\Monolog\Handler\AbstractProcessingHandler', 'write', 0, new ObjectType('RectorPrefix202612\Monolog\LogRecord'))])->withConfiguredRule(AddReturnTypeDeclarationRector::class, [new AddReturnTypeDeclaration('RectorPrefix202612\Monolog\Processor\ProcessorInterface', '__invoke', new ObjectType('RectorPrefix202612\Monolog\LogRecord'))])->withConfiguredRule(RenamePropertyRector::class, [
    // https://github.com/laravel/laravel/commit/edcbe6de7c3f17070bf0ccaa2e2b785158ae5ceb
    new RenameProperty('Illuminate\Foundation\Http\Kernel', 'routeMiddleware', 'middlewareAliases'),
])->withConfiguredRule(RenameMethodRector::class, [
    // https://github.com/laravel/framework/pull/42591/files
    new MethodCallRename('Illuminate\Support\Facades\Bus', 'dispatchNow', 'dispatchSync'),
    new MethodCallRename('Illuminate\Foundation\Bus\Dispatchable', 'dispatchNow', 'dispatchSync'),
    new MethodCallRename('Illuminate\Foundation\Bus\DispatchesJobs', 'dispatchNow', 'dispatchSync'),
])->withConfiguredRule(RenameFunctionRector::class, [
    // https://github.com/laravel/framework/pull/42591/files
    'dispatch_now' => 'dispatch_sync',
])->withRules([
    // https://laravel.com/docs/10.x/upgrade#dispatch-return
    DispatchNonShouldQueueToDispatchSyncRector::class,
]);
