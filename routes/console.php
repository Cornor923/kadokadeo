<?php

// use App\Console\Commands\CleanOldRuns;

use App\Console\Commands\ExpireClanMissions;
use App\Console\Commands\KeepGameBuilds;
use App\Console\Commands\PrepareDailyGame;
use App\Console\Commands\PrepareNewPeriod;
use App\Console\Commands\PublishEtwinCatalog;
use App\Console\Commands\ReapVerifierBrowsers;
use App\Console\Commands\ResetDailyGames;
use App\Console\Commands\ResolveClanAttacks;
use App\Console\Commands\SendEtwinProgress;
use App\Console\Commands\UpdateGeoIpDatabase;
use App\Models\ReplayVerification;
use App\Models\SiteVisit;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Schedule;

// (withoutOverlapping: a run still going when the next one starts is not doubled; the lock expires after the minutes
// given, for a run killed before releasing it)
Schedule::command(ResetDailyGames::class)->daily()->withoutOverlapping(60);
Schedule::command(PrepareDailyGame::class)->daily()->withoutOverlapping(60);
// Schedule::command(CleanOldRuns::class)->twiceDailyAt(6, 18);
// every hour: a period is closed once it is over, and a close stopped before its end is done again (PeriodClosure)
Schedule::command(PrepareNewPeriod::class)->hourly()->withoutOverlapping(120);
// the clan attacks not repelled within 12 hours give their points (they are also resolved when the clan pages are read)
Schedule::command(ResolveClanAttacks::class)->everyFiveMinutes()->withoutOverlapping(10);
// the clan missions not finished in time are failed (also when the missions are read): the members are told at once
Schedule::command(ExpireClanMissions::class)->everyFiveMinutes()->withoutOverlapping(10);
// versions of the games still used by replays (the next build removes the others)
Schedule::command(KeepGameBuilds::class)->daily()->withoutOverlapping(60);
// the verifications of replays that went well, after 30 days (App\Models\ReplayVerification); the notifications of the
// players two months after their last change (App\Models\UserNotification); the visits after 90 days (App\Models\SiteVisit)
Schedule::command('model:prune', ['--model' => [ReplayVerification::class, SiteVisit::class, UserNotification::class]])->daily()->withoutOverlapping(60);
// the IP -> country database: back a few minutes after a deploy (storage/ is wiped), then once a month
Schedule::command(UpdateGeoIpDatabase::class)->everyFiveMinutes()->withoutOverlapping(10);
// the browsers of the replay verifier left running by a script killed (each one takes a CPU)
Schedule::command(ReapVerifierBrowsers::class)->everyFiveMinutes()->withoutOverlapping(10);
// the catalogue of the achievements, sent to Eternaltwin when it changed (in the background: a slow Eternaltwin delays no other
// command)
Schedule::command(PublishEtwinCatalog::class)->hourly()->withoutOverlapping(10)->runInBackground();
// the progress of the players that changed, then everything every night (two passes never run at once, but the lock is in
// App\Services\ProgressSender: the nightly one waits for the other, instead of being skipped)
Schedule::command(SendEtwinProgress::class)->everyMinute()->runInBackground();
Schedule::command(SendEtwinProgress::class, ['--all'])->dailyAt('03:30')->runInBackground();
