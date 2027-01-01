<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Arguments\NodeAnalyzer\ArgumentAddingScope;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdder;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\ValueObject\Visibility;
use Rector\Visibility\Rector\Class_\ChangeMethodVisibilityRector;
use Rector\Visibility\ValueObject\ChangeMethodVisibility;
use RectorLaravel\Rector\Array_\PostgresSchemaToSearchPathConfigRector;
use RectorLaravel\Rector\Class_\AddExtendsAnnotationToModelFactoriesRector;
use RectorLaravel\Rector\ClassConstFetch\ForwardedAllHeaderToExplicitHeadersRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\MethodCall\PasswordRuleToCurrentPasswordRector;
use RectorLaravel\Rector\PropertyFetch\ReplaceFakerInstanceWithHelperRector;
// see https://laravel.com/docs/9.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Contracts\Foundation\Application', 'storagePath', 0, 'path', '', null, ArgumentAddingScope::SCOPE_CLASS_METHOD)])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Foundation\Application', 'langPath', 0, 'path', '', null, ArgumentAddingScope::SCOPE_CLASS_METHOD)])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Database\Eloquent\Model', 'touch', 0, 'attribute', null, null, ArgumentAddingScope::SCOPE_CLASS_METHOD)])->withConfiguredRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Foundation\Exceptions\Handler', 'ignore', Visibility::PUBLIC)])->withRules([
    // https://github.com/laravel/framework/commit/7746337149a7ffd6b4a862d9bd54593cf3520708
    ReplaceFakerInstanceWithHelperRector::class,
    // https://github.com/laravel/framework/pull/39169
    AddExtendsAnnotationToModelFactoriesRector::class,
])->withConfiguredRule(RenameMethodRector::class, [
    // https://github.com/laravel/framework/commit/9b4f011fb95c70444812f61d46c8e21fb5b66dd9
    new MethodCallRename('Illuminate\Support\Enumerable', 'reduceWithKeys', 'reduce'),
    // https://github.com/laravel/framework/commit/02365bb5ebafeeaef28b5eb659466c56b2634c65
    new MethodCallRename('Illuminate\Support\Enumerable', 'reduceMany', 'reduceSpread'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Mail\Message', 'getSwiftMessage', 'getSymfonyMessage'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Mail\Mailable', 'withSwiftMessage', 'withSymfonyMessage'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Notifications\Messages\MailMessage', 'withSwiftMessage', 'withSymfonyMessage'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Mail\Mailer', 'getSwiftMailer', 'getSymfonyTransport'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Mail\Mailer', 'setSwiftMailer', 'setSymfonyTransport'),
    // https://github.com/laravel/framework/commit/097107ab50ce754c709313fc75a6f1f4a9389bfc
    new MethodCallRename('Illuminate\Mail\MailManager', 'createTransport', 'createSymfonyTransport'),
    // https://github.com/laravel/framework/commit/59ff96c269f691bfd197090675c0235700f750b2
    // https://github.com/laravel/framework/commit/9894c2c64dc70f7dfda2ac46dfdaa8769ce4596a
    new MethodCallRename('Illuminate\Testing\TestResponse', 'assertDeleted', 'assertModelMissing'),
    // https://laravel.com/docs/9.x/upgrade#flysystem-3
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Filesystem\FilesystemAdapter', 'getSize', 'size'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Contracts\Filesystem\Filesystem', 'getSize', 'size'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getMimetype', 'mimeType'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getTimestamp', 'lastModified'),
    new MethodCallRename('Illuminate\Support\Facades\Storage', 'getSize', 'size'),
])->withConfiguredRule(RenameClassRector::class, [
    // https://laravel.com/docs/9.x/upgrade#trusted-proxies
    'RectorPrefix202701\Fideloper\Proxy\TrustProxies' => 'Illuminate\Http\Middleware\TrustProxies',
    'RectorPrefix202701\Fruitcake\Cors\HandleCors' => 'Illuminate\Http\Middleware\HandleCors',
])->withRules([
    // https://github.com/laravel/framework/commit/e0c2620b57be6416820ea7ca8e46fd2f71d2fe35
    MigrateToSimplifiedAttributeRector::class,
    PasswordRuleToCurrentPasswordRector::class,
    PostgresSchemaToSearchPathConfigRector::class,
    ForwardedAllHeaderToExplicitHeadersRector::class,
]);
