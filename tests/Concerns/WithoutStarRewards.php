<?php

namespace Tests\Concerns;

use App\Settings\SiteSettings;

// a star won brings Kado points (SiteSettings::starRewards, App\Services\RunOutcome): turned off for the tests that count
// the points of the contract or of the achievements only (the stars are tested by StarRewardTest)
trait WithoutStarRewards
{
    protected function setUpWithoutStarRewards(): void
    {
        // (before Tests\TestCase::setUp turns the defer off: the realtime event of the saved settings would stay queued and
        // hold back the next ones, App\Support\RealtimeOutbox)
        $this->withoutDefer();
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 0, 'star_reward_orange' => 0, 'star_reward_red' => 0, 'star_reward_purple' => 0]);
    }
}
