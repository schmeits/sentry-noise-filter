<?php

declare(strict_types=1);

/**
 * tests/NoiseFilterTest.php
 *
 * Unit tests for the NoiseFilter service. Both pattern types are covered:
 * the flat substring lists and the stack-aware {value, frame} pairs.
 */

namespace Schmeits\SentryNoiseFilter\Tests;

use Schmeits\SentryNoiseFilter\NoiseFilter;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;

/**
 * @param  list<string>  $framePaths  list of file paths to put in the stacktrace
 */
function makeEvent(string $type, string $value, array $framePaths = []): Event
{
    $stacktrace = null;

    if ($framePaths !== []) {
        $frames = array_map(
            static fn (string $path): Frame => new Frame(null, $path, 1, null, $path),
            $framePaths
        );

        $stacktrace = new Stacktrace($frames);
    }

    $exception = new ExceptionDataBag(new \RuntimeException($value), $stacktrace);
    // ExceptionDataBag derives its type from the throwable. To assert against an
    // explicit type string, override it after construction.
    $exception->setType($type);
    $exception->setValue($value);

    $event = Event::createEvent();
    $event->setExceptions([$exception]);

    return $event;
}

test('passes events through when no patterns match', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['SomethingElse']);

    $event = makeEvent('LogicException', 'oh no');

    expect((new NoiseFilter)($event))->toBe($event);
});

test('suppresses events that match a simple pattern', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['CannotUpdateLockedPropertyException']);

    $event = makeEvent('Livewire\\CannotUpdateLockedPropertyException', 'locked');

    expect((new NoiseFilter)($event))->toBeNull();
});

test('suppresses the Filament page.component not-found noise', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['Unable to find component: [page.component]']);

    $event = makeEvent('Livewire\\ComponentNotFoundException', 'Unable to find component: [page.component]');

    expect((new NoiseFilter)($event))->toBeNull();
});

test('suppresses the Livewire 2 emit() bot probe', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['Public method [emit] not found']);

    $event = makeEvent(
        'Livewire\\Exceptions\\MethodNotFoundException',
        'Unable to call component method. Public method [emit] not found on component: [some-component]',
    );

    expect((new NoiseFilter)($event))->toBeNull();
});

test('suppresses the Livewire 2 dispatchBrowserEvent() bot probe', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['Public method [dispatchBrowserEvent] not found']);

    $event = makeEvent(
        'Livewire\\Exceptions\\MethodNotFoundException',
        'Unable to call component method. Public method [dispatchBrowserEvent] not found on component: [some-component]',
    );

    expect((new NoiseFilter)($event))->toBeNull();
});

test('suppresses the bot-dispatched system event handler probe', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['Handler for event system does not exist']);

    $event = makeEvent(
        'Livewire\\Exceptions\\EventHandlerDoesNotExist',
        'Handler for event system does not exist',
    );

    expect((new NoiseFilter)($event))->toBeNull();
});

test('still surfaces a MethodNotFoundException for a real application method', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', [
        'Public method [emit] not found',
        'Public method [dispatchBrowserEvent] not found',
    ]);

    $event = makeEvent(
        'Livewire\\Exceptions\\MethodNotFoundException',
        'Unable to call component method. Public method [saveReservation] not found on component: [checkout]',
    );

    expect((new NoiseFilter)($event))->toBe($event);
});

test('suppresses the livewire file upload scan', function (): void {
    // Echte scan van 2026-08-30 op een publieke Livewire-pagina: twee
    // woordenlijsten met property- en methodenamen afgelopen op zoek naar een
    // ongeauthenticeerde bestandsupload. Dit zijn de drie boodschappen die
    // nooit uit eigen code kunnen komen.
    TestConfig::set('sentry-filter.bot_patterns', [
        'MissingFileUploadsTraitException',
        'TemporaryUploadedFile as array',
        'CarbonSynth.php',
    ]);

    $missingTrait = makeEvent(
        'Livewire\\Features\\SupportFileUploads\\MissingFileUploadsTraitException',
        'Cannot handle file upload without [Livewire\\WithFileUploads] trait on the [notifications] component class.',
    );
    expect((new NoiseFilter)($missingTrait))->toBeNull();

    $temporaryUpload = makeEvent(
        'Illuminate\\View\\ViewException',
        'Cannot use object of type Livewire\\Features\\SupportFileUploads\\TemporaryUploadedFile as array (View: /vendor/filament/actions/resources/views/components/modals.blade.php)',
    );
    expect((new NoiseFilter)($temporaryUpload))->toBeNull();

    $carbonSynth = makeEvent(
        'TypeError',
        'Carbon\\Carbon::__construct(): Argument #1 ($time) must be of type DateTimeInterface|Carbon\\WeekDay|Carbon\\Month|string|int|float|null, array given, called in /vendor/livewire/livewire/src/Mechanisms/HandleComponents/Synthesizers/CarbonSynth.php on line 44',
    );
    expect((new NoiseFilter)($carbonSynth))->toBeNull();
});

test('does not suppress a genuine carbon type error from own code', function (): void {
    // Zonder de CarbonSynth-frame in de boodschap is het gewoon een bug.
    TestConfig::set('sentry-filter.bot_patterns', ['CarbonSynth.php']);

    $event = makeEvent(
        'TypeError',
        'Carbon\\Carbon::__construct(): Argument #1 ($time) must be of type DateTimeInterface|string|int|float|null, array given, called in /app/Actions/Ticket/GetTicketDates.php on line 71',
    );

    expect((new NoiseFilter)($event))->toBe($event);
});

test('suppresses events that match a stack pattern when both value and frame match', function (): void {
    TestConfig::set('sentry-filter.stack_patterns', [
        [
            'value' => 'Trying to access array offset on null',
            'frame' => 'Mechanisms/HandleComponents/HandleComponents.php',
        ],
    ]);

    $event = makeEvent(
        'ErrorException',
        'Trying to access array offset on null',
        ['/vendor/livewire/livewire/src/Mechanisms/HandleComponents/HandleComponents.php']
    );

    expect((new NoiseFilter)($event))->toBeNull();
});

test('does not suppress when only the value matches but no frame does', function (): void {
    TestConfig::set('sentry-filter.stack_patterns', [
        [
            'value' => 'Trying to access array offset on null',
            'frame' => 'Mechanisms/HandleComponents/HandleComponents.php',
        ],
    ]);

    $event = makeEvent(
        'ErrorException',
        'Trying to access array offset on null',
        ['/app/Http/Controllers/SomeController.php']
    );

    expect((new NoiseFilter)($event))->toBe($event);
});

test('does not suppress when only the frame matches but the value does not', function (): void {
    TestConfig::set('sentry-filter.stack_patterns', [
        [
            'value' => 'Trying to access array offset on null',
            'frame' => 'Mechanisms/HandleComponents/HandleComponents.php',
        ],
    ]);

    $event = makeEvent(
        'TypeError',
        'Some unrelated error',
        ['/vendor/livewire/livewire/src/Mechanisms/HandleComponents/HandleComponents.php']
    );

    expect((new NoiseFilter)($event))->toBe($event);
});

test('suppresses boost-namespace errors leaking from production composer scripts', function (): void {
    TestConfig::set('sentry-filter.dev_patterns', [
        'There are no commands defined in the "boost"',
    ]);

    $event = makeEvent(
        'Symfony\\Component\\Console\\Exception\\NamespaceNotFoundException',
        'There are no commands defined in the "boost" namespace.',
    );

    expect((new NoiseFilter)($event))->toBeNull();
});

test('passes events through when no exception is attached', function (): void {
    TestConfig::set('sentry-filter.bot_patterns', ['anything']);

    $event = Event::createEvent();

    expect((new NoiseFilter)($event))->toBe($event);
});

test('passes events through when filter is disabled', function (): void {
    TestConfig::set('sentry-filter.enabled', false);
    TestConfig::set('sentry-filter.bot_patterns', ['ErrorException']);

    $event = makeEvent('ErrorException', 'should still pass');

    expect((new NoiseFilter)($event))->toBe($event);
});
