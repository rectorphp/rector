<?php

declare (strict_types=1);
namespace RectorLaravel\Set\Packages\Livewire;

final class LivewireSetList
{
    /**
     * Rules bound to the installed livewire/livewire version, also part of LaravelSetList::COMPOSER_BASED
     * @var string
     */
    public const COMPOSER_BASED = __DIR__ . '/../../../../config/sets/packages/livewire/composer-based.php';
    /**
     * @deprecated Use RectorConfig::configure()->withComposerBased(laravel: true) instead.
     * @var string
     */
    public const LIVEWIRE_30 = __DIR__ . '/../../../../config/sets/packages/livewire/livewire-30.php';
    /**
     * @deprecated Use RectorConfig::configure()->withComposerBased(laravel: true) instead.
     * @var string
     */
    public const LIVEWIRE_40 = __DIR__ . '/../../../../config/sets/packages/livewire/livewire-40.php';
}
