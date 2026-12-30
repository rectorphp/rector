<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Class_\RenameAttributeRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\RenameAttribute;
use RectorLaravel\Rector\Class_\LivewireComponentComputedMethodToComputedAttributeRector;
use RectorLaravel\Rector\Class_\LivewireComponentQueryStringToUrlAttributeRector;
use RectorLaravel\Rector\Expression\LivewireForgetComputedToUnsetRector;
use RectorLaravel\Rector\Expression\LivewirePagePropertyToGetPageSetPageRector;
use RectorLaravel\Rector\MethodCall\LivewireEmitToDispatchRector;
use RectorLaravel\Rector\MethodCall\LivewireStreamPositionalToNamedArgsRector;
use RectorLaravel\Rector\MethodCall\LivewireTestBrowserEventToDispatchedRector;
use RectorLaravel\Rector\MethodCall\LivewireTestEmittedToDispatchedRector;
use RectorLaravel\Rector\MethodCall\LivewireTestPayloadToSnapshotRector;
use RectorLaravel\Rector\PropertyFetch\LivewireComponentIdToGetIdRector;
use RectorLaravel\Rector\StaticCall\LivewireSetUpdateRoutePathRector;
use RectorLaravel\Rector\StaticCall\RenameStaticMethodRector;
use RectorLaravel\Rector\StaticCall\RouteGetToRouteLivewireRector;
use RectorLaravel\ValueObject\RenameStaticMethod;
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withRules([
    // ---------------------------------------------------------------------------------------------
    // livewire/livewire 3.0
    // ---------------------------------------------------------------------------------------------
    // https://livewire.laravel.com/docs/3.x/upgrading#events
    LivewireEmitToDispatchRector::class,
    LivewireTestEmittedToDispatchedRector::class,
    LivewireTestBrowserEventToDispatchedRector::class,
    LivewireTestPayloadToSnapshotRector::class,
    LivewireComponentQueryStringToUrlAttributeRector::class,
    LivewireComponentComputedMethodToComputedAttributeRector::class,
    LivewireForgetComputedToUnsetRector::class,
    // https://livewire.laravel.com/docs/3.x/upgrading#accessing-this-page-directly
    LivewirePagePropertyToGetPageSetPageRector::class,
    // https://livewire.laravel.com/docs/3.x/upgrading#the-component-id-property
    LivewireComponentIdToGetIdRector::class,
])->withComposerBasedRule(RenameAttributeRector::class, [new RenameAttribute('RectorPrefix202612\Livewire\Attributes\Rule', 'RectorPrefix202612\Livewire\Attributes\Validate')], 'livewire/livewire', '>=3.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Livewire\ImplicitRouteBinding' => 'RectorPrefix202612\Livewire\Drawer\ImplicitRouteBinding', 'RectorPrefix202612\Livewire\Redirector' => 'RectorPrefix202612\Livewire\Features\SupportRedirects\Redirector', 'RectorPrefix202612\Livewire\TemporaryUploadedFile' => 'RectorPrefix202612\Livewire\Features\SupportFileUploads\TemporaryUploadedFile'], 'livewire/livewire', '>=3.0')->withComposerBasedRule(RenameStaticMethodRector::class, [new RenameStaticMethod('RectorPrefix202612\Livewire\Volt\Volt', 'route', 'Illuminate\Support\Facades\Route', 'livewire'), new RenameStaticMethod('RectorPrefix202612\Livewire\Volt\Volt', 'test', 'RectorPrefix202612\Livewire\Livewire', 'test'), new RenameStaticMethod('RectorPrefix202612\Livewire\Volt\Volt', 'actingAs', 'RectorPrefix202612\Livewire\Livewire', 'actingAs'), new RenameStaticMethod('RectorPrefix202612\Livewire\Volt\Volt', 'withQueryParams', 'RectorPrefix202612\Livewire\Livewire', 'withQueryParams')], 'livewire/livewire', '>=4.0')->withComposerBasedRule(RenameClassRector::class, ['RectorPrefix202612\Livewire\Volt\Component' => 'RectorPrefix202612\Livewire\Component'], 'livewire/livewire', '>=4.0')->withRules([
    // https://livewire.laravel.com/docs/4.x/upgrading#routing-changes
    RouteGetToRouteLivewireRector::class,
    // https://livewire.laravel.com/docs/4.x/upgrading#method-signature-changes
    LivewireStreamPositionalToNamedArgsRector::class,
    // https://livewire.laravel.com/docs/4.x/upgrading#livewire-asset-and-endpoint-url-changes
    LivewireSetUpdateRoutePathRector::class,
]);
