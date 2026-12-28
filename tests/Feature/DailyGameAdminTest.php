<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageDailyContractSettings;
use App\Filament\Pages\ManageDailyRankingSettings;
use App\Filament\Pages\ManageSiteSettings;
use App\Models\DailyGame;
use App\Models\Game;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Services\DailyRankingService;
use App\Settings\SiteSettings;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

// « Paramètres > Jeu du jour » of the admin: its tabs, « Classement » and « Contrats »
class DailyGameAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_the_daily_game_is_in_the_settings_of_the_menu(): void
    {
        $this->get('/admin')->assertOk()
            ->assertSeeInOrder(['Paramètres', 'href="'.url('/admin/daily-game').'"'], false)
            ->assertDontSee(url('/admin/daily-game/ranking'))
            ->assertDontSee(url('/admin/daily-game/contracts'));
    }

    public function test_the_tabs_in_their_order(): void
    {
        $this->get('/admin/daily-game')->assertRedirect('/admin/daily-game/ranking');

        foreach (['/admin/daily-game/ranking', '/admin/daily-game/contracts'] as $page) {
            $this->get($page)->assertOk()
                ->assertSeeInOrder(['href="'.url('/admin/daily-game/ranking').'"', 'href="'.url('/admin/daily-game/contracts').'"'], false);
        }
    }

    public function test_the_settings_of_the_site_no_longer_hold_the_ones_of_the_daily_game(): void
    {
        $this->setSettings(SiteSettings::class, ['daily_ranking_kado_per_point' => 7, 'daily_contract_kado_max' => 800]);

        Livewire::test(ManageSiteSettings::class)
            ->assertFormFieldDoesNotExist('daily_ranking_kado_per_point')
            ->assertFormFieldDoesNotExist('daily_contract_lambda')
            ->set('data.games_per_day', 25)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame([25, 7, 800], [$settings->games_per_day, $settings->daily_ranking_kado_per_point, $settings->daily_contract_kado_max]);
    }

    public function test_the_admin_sets_the_kado_points_of_a_ranking_point(): void
    {
        Livewire::test(ManageDailyRankingSettings::class)
            ->set('data.daily_ranking_kado_per_point', -1)
            ->call('save')
            ->assertHasErrors(['data.daily_ranking_kado_per_point'])
            ->set('data.daily_ranking_kado_per_point', 7)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(7, app(SiteSettings::class)->refresh()->daily_ranking_kado_per_point);
    }

    public function test_the_ranking_of_the_period_is_under_its_settings(): void
    {
        $this->setSettings(SiteSettings::class, ['daily_ranking_kado_per_point' => 10]);
        Period::factory()->create(['start_at' => today()->subDays(3), 'end_at' => today()->addDays(10)->endOfDay()]);
        [$first, $second] = [User::factory()->create(['display_name' => 'Piou']), User::factory()->create(['display_name' => 'Mandapomme'])];
        $this->dailyScores(today()->subDay(), [[$first, 200], [$second, 100]]);
        $this->dailyScores(today(), [[$first, 200], [$second, 100]]);

        $this->get('/admin/daily-game/ranking')->assertOk()
            ->assertSeeInOrder(['Points Kado par point de classement', 'Classement de la période', 'Piou', 'Mandapomme']);

        Livewire::test(ManageDailyRankingSettings::class)
            ->assertTableColumnStateSet('rank', 1, (string) $first->id)
            ->assertTableColumnStateSet('points', 20, (string) $first->id)
            ->assertTableColumnStateSet('wins', 2, (string) $first->id)
            ->assertTableColumnStateSet('reward', 200, (string) $first->id)
            ->assertTableColumnStateSet('points', 18, (string) $second->id)
            ->assertTableColumnStateSet('reward', 180, (string) $second->id)
            // the Kado points follow the settings as soon as they are saved
            ->set('data.daily_ranking_kado_per_point', 7)
            ->call('save')
            ->assertTableColumnStateSet('reward', 140, (string) $first->id);
    }

    public function test_the_ranking_goes_on_over_several_pages(): void
    {
        Period::factory()->create(['start_at' => today()->subDays(3), 'end_at' => today()->addDays(10)->endOfDay()]);
        foreach ([2, 1, 0] as $daysAgo) {
            $this->dailyScores(today()->subDays($daysAgo), User::factory()->count(10)->create()->map(fn (User $user, int $index) => [$user, 100 - $index])->all());
        }

        Livewire::test(ManageDailyRankingSettings::class)
            ->set('tableRecordsPerPage', 25)
            ->assertCountTableRecords(30)
            ->call('gotoPage', 2)
            ->assertSee('Affichage de 26 à 30 sur 30');
    }

    public function test_the_ranking_of_a_closed_period_is_the_one_that_was_paid(): void
    {
        $this->setSettings(SiteSettings::class, ['daily_ranking_kado_per_point' => 10]);
        $closed = Period::factory()->create(['start_at' => today()->subDays(20), 'end_at' => today()->subDays(7)->endOfDay()]);
        // (closed without a point: nothing to show, not in the list)
        Period::factory()->create(['start_at' => today()->subDays(40), 'end_at' => today()->subDays(27)->endOfDay()]);
        [$before, $now] = [User::factory()->create(), User::factory()->create()];
        $this->dailyScores(today()->subDays(10), [[$before, 200]]);
        app(DailyRankingService::class)->closePeriod($closed);
        $this->setSettings(SiteSettings::class, ['daily_ranking_kado_per_point' => 7]);

        // between two periods: the last one closed
        Livewire::test(ManageDailyRankingSettings::class)->assertTableColumnStateSet('reward', 100, (string) $before->id);

        $current = Period::factory()->create(['start_at' => today()->subDays(6), 'end_at' => today()->addDays(7)->endOfDay()]);
        $this->dailyScores(today(), [[$now, 200]]);

        Livewire::test(ManageDailyRankingSettings::class)
            ->assertTableFilterExists('period', fn (SelectFilter $filter) => array_keys($filter->getOptions()) === [$current->id, $closed->id])
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet('reward', 70, (string) $now->id)
            ->assertTableColumnVisible('wins')
            ->filterTable('period', $closed->id)
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet('rank', 1, (string) $before->id)
            ->assertTableColumnStateSet('points', 10, (string) $before->id)
            ->assertTableColumnStateSet('reward', 100, (string) $before->id)
            // (not kept at the close)
            ->assertTableColumnHidden('wins');
    }

    public function test_the_ranking_is_empty_without_a_period_or_without_points(): void
    {
        $this->get('/admin/daily-game/ranking')->assertOk()->assertSee('Aucune période en cours');

        Period::factory()->create(['start_at' => today()->subDays(3), 'end_at' => today()->addDays(10)->endOfDay()]);
        $this->get('/admin/daily-game/ranking')->assertOk()->assertSee('Aucun point de classement')->assertDontSee('Aucune période en cours');
    }

    public function test_the_admin_sets_the_contract_of_the_daily_game(): void
    {
        Game::factory()->create(['name' => 'Interwheel', 'stars' => [16847, 28881, 34898], 'score_rankv1' => 58000]);
        $this->get('/admin/daily-game/contracts')->assertOk()->assertSee('Interwheel');

        Livewire::test(ManageDailyContractSettings::class)
            ->assertSet('data.daily_contract_lambda', 2)
            ->assertSet('data.daily_contract_kado_exponent', 2.2)
            ->assertSet('data.daily_contract_kado_min', 1)
            ->assertSet('data.daily_contract_kado_max', 500)
            ->set('data.daily_contract_lambda', '1.5')
            ->set('data.daily_contract_kado_exponent', '3')
            ->set('data.daily_contract_kado_min', '9')
            ->set('data.daily_contract_kado_max', '1000')
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame(1.5, $settings->daily_contract_lambda);
        $this->assertSame(3.0, $settings->daily_contract_kado_exponent);
        $this->assertSame([9, 1000], [$settings->daily_contract_kado_min, $settings->daily_contract_kado_max]);
    }

    public function test_the_contract_of_the_daily_game_refuses_what_gives_no_curve(): void
    {
        Livewire::test(ManageDailyContractSettings::class)
            ->set('data.daily_contract_lambda', 0)
            ->set('data.daily_contract_kado_exponent', -1)
            ->set('data.daily_contract_kado_min', 0)
            ->set('data.daily_contract_kado_max', 1.5)
            ->call('save')
            ->assertHasErrors(['data.daily_contract_lambda', 'data.daily_contract_kado_exponent', 'data.daily_contract_kado_min', 'data.daily_contract_kado_max']);

        // the maximum below the minimum
        Livewire::test(ManageDailyContractSettings::class)
            ->set('data.daily_contract_kado_min', '10')
            ->set('data.daily_contract_kado_max', '9')
            ->call('save')
            ->assertHasErrors(['data.daily_contract_kado_max']);
    }

    /** @param list<array{User, int}> $scores */
    private function dailyScores(Carbon $day, array $scores): void
    {
        $game = Game::factory()->create();
        $dailyGame = DailyGame::query()->create([
            'day' => $day->toDateString(),
            'game_id' => $game->id,
            'seed' => 'seed',
            'contract_score' => 100,
            'contract_points' => 10,
        ]);
        foreach ($scores as [$user, $score]) {
            Run::factory()->for($game)->for($user)->create(['period_id' => null, 'daily_game_id' => $dailyGame->id, 'score' => $score]);
        }
    }
}
