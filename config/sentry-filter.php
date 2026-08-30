<?php

declare(strict_types=1);

/**
 * config/sentry-filter.php
 *
 * Configuration for the Sentry noise filter.
 * Publish with: php artisan vendor:publish --tag=sentry-filter-config
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Enable/disable the noise filter
    |--------------------------------------------------------------------------
    */
    'enabled' => env('SENTRY_FILTER_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Bot patterns
    |--------------------------------------------------------------------------
    |
    | Exception types and messages from bots hitting Livewire/Filament endpoints
    | with invalid payloads. These are never real application errors.
    |
    */
    'bot_patterns' => [
        'CannotUpdateLockedPropertyException',
        'RootTagMissingFromViewException',
        'Filament\\Notifications\\Collection::fromLivewire',
        'Cannot assign array to property Filament\\Notifications\\Livewire\\Notifications',
        'Cannot assign array to property Filament\\Pages\\BasePage',
        // Filament/Livewire-bug: bots en stale tabs vragen een niet-bestaande page-component op.
        // Upstream gefixt in nieuwere Filament; tot dan is dit pure ruis.
        'Unable to find component: [page.component]',
        // Livewire 3 gooit een MethodNotFoundException wanneer bots (of stale tabs
        // met oude JS) Livewire 2 API-methods proberen aan te roepen op
        // /livewire/update. `emit` en `dispatchBrowserEvent` bestaan niet meer in
        // v3; geen enkele legitieme frontend raakt ze nog. Pure bot-ruis.
        'Public method [emit] not found',
        'Public method [dispatchBrowserEvent] not found',
        // Bots dispatchen een niet-bestaand `system` event; Livewire gooit dan
        // EventHandlerDoesNotExist ("Handler for event system does not exist").
        'Handler for event system does not exist',
        // Upload-scan: een script POST een nepbestand naar een component die
        // helemaal geen uploads accepteert, op zoek naar een ongeauthenticeerde
        // bestandsupload. Een app die uploads wil hebben voegt de trait toe, dus
        // deze exception in productie is altijd een probe en nooit eigen code.
        'MissingFileUploadsTraitException',
        // Zelfde scan, iets verder gekomen: het nepbestand haalt een Blade-view
        // die er een array verwacht, waarna de render klapt.
        'TemporaryUploadedFile as array',
        // Livewire hydrateert een Carbon-property uit de request-payload. Een
        // array daarin kan niet uit eigen code komen, alleen uit een aangepast
        // verzoek. De bestandsnaam staat in de boodschap zelf.
        'CarbonSynth.php',
    ],

    /*
    |--------------------------------------------------------------------------
    | Transient infrastructure patterns
    |--------------------------------------------------------------------------
    |
    | Errors from temporary service outages (server updates, restarts).
    | These resolve themselves and don't require developer action.
    |
    */
    'infra_patterns' => [
        'Connection refused',
        'MySQL server has gone away',
        'Redis server went away',
    ],

    /*
    |--------------------------------------------------------------------------
    | Development patterns
    |--------------------------------------------------------------------------
    |
    | Errors that should only occur in local development but sometimes
    | leak to error tracking when the DSN is configured locally.
    |
    */
    'dev_patterns' => [
        'Vite manifest not found',
        'Command "boost" is not defined',
        'There are no commands defined in the "boost"',
    ],

    /*
    |--------------------------------------------------------------------------
    | Extra patterns (project-specific)
    |--------------------------------------------------------------------------
    |
    | Add additional patterns here for project-specific noise.
    | These are checked against both exception type and message.
    |
    */
    'extra_patterns' => [],

    /*
    |--------------------------------------------------------------------------
    | Stack-aware patterns
    |--------------------------------------------------------------------------
    |
    | Each entry is a pair: ['value' => ..., 'frame' => ...].
    |   - 'value' is matched against the exception type + message
    |   - 'frame' is matched against any stacktrace frame's file path
    | The event is only suppressed when BOTH match. Use this when the message
    | alone is too generic to filter on (for example a vanilla
    | "Trying to access array offset on null" ErrorException), but the
    | combination with a specific vendor frame is uniquely bot-spam.
    |
    */
    'stack_patterns' => [
        // Livewire 3 receives malformed snapshot payloads from bots and bubbles
        // an ErrorException at HandleComponents::update line 88
        // ($snapshot['data']). Livewire 4 added strict snapshot validation, but
        // 3.x apps will keep seeing this. Combination is unique bot-spam.
        [
            'value' => 'Trying to access array offset on null',
            'frame' => 'Mechanisms/HandleComponents/HandleComponents.php',
        ],
    ],

];
