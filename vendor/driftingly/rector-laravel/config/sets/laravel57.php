<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use PHPStan\Type\ObjectType;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdder;
use Rector\Config\RectorConfig;
use Rector\Removing\Rector\ClassMethod\ArgumentRemoverRector;
use Rector\Removing\ValueObject\ArgumentRemover;
use Rector\ValueObject\Visibility;
use Rector\Visibility\Rector\Class_\ChangeMethodVisibilityRector;
use Rector\Visibility\ValueObject\ChangeMethodVisibility;
use RectorLaravel\Rector\Class_\AddMockConsoleOutputFalseToConsoleTestsRector;
use RectorLaravel\Rector\ClassMethod\AddParentBootToModelClassMethodRector;
use RectorLaravel\Rector\MethodCall\ChangeQueryWhereDateValueWithCarbonRector;
use RectorLaravel\Rector\New_\AddGuardToLoginEventRector;
use RectorLaravel\Rector\StaticCall\Redirect301ToPermanentRedirectRector;
// see: https://laravel.com/docs/5.7/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Routing\Router', 'addRoute', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Contracts\Auth\Access\Gate', 'raw', Visibility::PUBLIC)])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdder('Illuminate\Auth\Middleware\Authenticate', 'authenticate', 0, 'request'), new ArgumentAdder('Illuminate\Foundation\Auth\ResetsPasswords', 'sendResetResponse', 0, 'request', null, new ObjectType('Illuminate\Http\Illuminate\Http')), new ArgumentAdder('Illuminate\Foundation\Auth\SendsPasswordResetEmails', 'sendResetLinkResponse', 0, 'request', null, new ObjectType('Illuminate\Http\Illuminate\Http')), new ArgumentAdder('Illuminate\Database\ConnectionInterface', 'select', 2, 'useReadPdo', \true), new ArgumentAdder('Illuminate\Database\ConnectionInterface', 'selectOne', 2, 'useReadPdo', \true)])->withRules([Redirect301ToPermanentRedirectRector::class])->withConfiguredRule(ArgumentRemoverRector::class, [new ArgumentRemover('Illuminate\Foundation\Application', 'register', 1, ['name' => 'options'])])->withRules([AddParentBootToModelClassMethodRector::class, ChangeQueryWhereDateValueWithCarbonRector::class, AddMockConsoleOutputFalseToConsoleTestsRector::class, AddGuardToLoginEventRector::class]);
