<?php

namespace Tests;

use App\Contracts\ReplayVerifier;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\LaravelSettings\Settings;
use Tests\Fakes\FakeReplayVerifier;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // what the app defers after the response (the events of the realtime, App\Support\RealtimeOutbox) runs at once:
        // the tests that call a service see them ($this->withDefer() to test the deferring)
        $this->withoutDefer();
    }

    /**
     * Changes settings of the site (App\Settings\*) for a test: saved, as from the admin panel.
     *
     * @param  class-string<Settings>  $class
     * @param  array<string, mixed>  $values
     */
    protected function setSettings(string $class, array $values): void
    {
        $settings = app($class);
        foreach ($values as $name => $value) {
            $settings->{$name} = $value;
        }
        $settings->save();
    }

    // the replays are not played in Chrome: the verifier gives $result (or what $result computes from the run)
    protected function fakeReplayVerifier(array|Closure $result): FakeReplayVerifier
    {
        $fake = new FakeReplayVerifier($result);
        $this->app->instance(ReplayVerifier::class, $fake);

        return $fake;
    }
}
