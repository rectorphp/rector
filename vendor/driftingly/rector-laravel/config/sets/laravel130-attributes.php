<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\Class_\AliasesPropertyToAliasesAttributeRector;
use RectorLaravel\Rector\Class_\AppendsPropertyToAppendsAttributeRector;
use RectorLaravel\Rector\Class_\BackoffPropertyToBackoffAttributeRector;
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
use RectorLaravel\Rector\Class_\NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector;
use RectorLaravel\Rector\Class_\NewFactoryMethodToUseFactoryAttributeRector;
use RectorLaravel\Rector\Class_\PreserveKeysPropertyToPreserveKeysAttributeRector;
use RectorLaravel\Rector\Class_\QueuePropertyToQueueAttributeRector;
use RectorLaravel\Rector\Class_\RouteKeyMethodToRouteKeyAttributeRector;
use RectorLaravel\Rector\Class_\SignaturePropertyToSignatureAttributeRector;
use RectorLaravel\Rector\Class_\StopOnFirstFailurePropertyToStopOnFirstFailureAttributeRector;
use RectorLaravel\Rector\Class_\TablePropertyToTableAttributeRector;
use RectorLaravel\Rector\Class_\TimeoutPropertyToTimeoutAttributeRector;
use RectorLaravel\Rector\Class_\TouchesPropertyToTouchesAttributeRector;
use RectorLaravel\Rector\Class_\TriesPropertyToTriesAttributeRector;
use RectorLaravel\Rector\Class_\UniqueForPropertyToUniqueForAttributeRector;
use RectorLaravel\Rector\Class_\VisiblePropertyToVisibleAttributeRector;
use RectorLaravel\Rector\Class_\WithoutIncrementingPropertyToWithoutIncrementingAttributeRector;
use RectorLaravel\Rector\Class_\WithoutTimestampsPropertyToWithoutTimestampsAttributeRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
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
]);
