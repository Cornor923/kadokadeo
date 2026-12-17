<?php

namespace Tests\Feature;

use App\Enums\KadoPointReason;
use App\Events\UserCountersChanged;
use App\Exceptions\NotEnoughKadoPointsException;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserPoint;
use App\Services\KadoLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class KadoLedgerTest extends TestCase
{
    use RefreshDatabase;

    private KadoLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(KadoLedger::class);
    }

    public function test_a_credit_changes_the_balance_writes_its_row_and_tells_the_player(): void
    {
        $user = User::factory()->create(['kado_points' => 100]);
        $period = Period::query()->create(['start_at' => now()->startOfDay(), 'end_at' => now()->addDays(13)->endOfDay()]);
        Event::fake([UserCountersChanged::class]);

        $row = $this->ledger->credit($user, 50, KadoPointReason::ACHIEVEMENT, ['achievement_level', 7], $period->id);

        $this->assertSame(150, $user->kado_points);
        $this->assertSame(150, $user->fresh()->kado_points);
        $this->assertSame(['delta' => 50, 'reason' => 'achievement', 'source_type' => 'achievement_level', 'source_id' => '7', 'period_id' => $period->id],
            $row->only(['delta', 'reason', 'source_type', 'source_id', 'period_id']));
        Event::assertDispatchedTimes(UserCountersChanged::class, 1);
    }

    public function test_nothing_is_written_for_0(): void
    {
        $user = User::factory()->create(['kado_points' => 100]);

        $this->assertNull($this->ledger->credit($user, 0, KadoPointReason::ACHIEVEMENT, ['x', 1]));
        $this->assertNull($this->ledger->spend($user, 0, KadoPointReason::THEME_PURCHASE, ['theme', 'karbon']));
        $this->assertSame(0, UserPoint::query()->count());
    }

    public function test_a_reason_paid_once_is_not_paid_again_for_the_same_source(): void
    {
        $user = User::factory()->create(['kado_points' => 0]);

        $first = $this->ledger->credit($user->id, 30, KadoPointReason::LEAGUE_PROMOTION, ['promotion', 1]);
        $again = $this->ledger->credit($user->id, 30, KadoPointReason::LEAGUE_PROMOTION, ['promotion', 1]);
        $this->ledger->credit($user->id, 30, KadoPointReason::LEAGUE_PROMOTION, ['promotion', 2]);

        $this->assertTrue($first->is($again));
        $this->assertSame(60, $user->fresh()->kado_points);

        // an achievement level lost then reached again is paid again
        $this->ledger->credit($user->id, 10, KadoPointReason::ACHIEVEMENT, ['level', 1]);
        $this->ledger->debit($user->id, 10, KadoPointReason::ACHIEVEMENT_TAKEN_BACK, ['level', 1]);
        $this->ledger->credit($user->id, 10, KadoPointReason::ACHIEVEMENT, ['level', 1]);
        $this->assertSame(70, $user->fresh()->kado_points);
    }

    public function test_a_purchase_above_the_balance_is_refused_and_writes_nothing(): void
    {
        $user = User::factory()->create(['kado_points' => 99]);

        try {
            $this->ledger->spend($user, 100, KadoPointReason::THEME_PURCHASE, ['theme', 'karbon']);
            $this->fail('The purchase was accepted.');
        } catch (NotEnoughKadoPointsException $e) {
            $this->assertSame([100, 99], [$e->price, $e->balance]);
            $this->assertSame("Il vous faut 100 points Kado, vous n'en avez que 99.", $e->getMessage());
        }

        $this->assertSame(99, $user->fresh()->kado_points);
        $this->assertSame(0, UserPoint::query()->count());

        $this->ledger->spend($user, 99, KadoPointReason::THEME_PURCHASE, ['theme', 'karbon']);
        $this->assertSame(0, $user->fresh()->kado_points);

        // free: refused below 0 only, nothing written
        $this->assertNull($this->ledger->spend($user, 0, KadoPointReason::THEME_PURCHASE, ['theme', 'kado']));
        $this->ledger->debit($user, 5, KadoPointReason::ADMIN_ADJUSTMENT, ['admin', 1]);
        $this->expectException(NotEnoughKadoPointsException::class);
        $this->ledger->spend($user, 0, KadoPointReason::THEME_PURCHASE, ['theme', 'kado']);
    }

    // a balance already spent: the points taken back go below 0
    public function test_a_source_is_settled_to_what_it_owes_once(): void
    {
        $user = User::factory()->create(['kado_points' => 0]);
        $run = Run::factory()->create(['user_id' => $user->id]);
        $this->ledger->credit($user, 40, KadoPointReason::CONTRACT_COMPLETED, $run);
        $this->ledger->spend($user, 30, KadoPointReason::THEME_PURCHASE, ['theme', 'karbon']);

        $settle = fn (int $owed) => $this->ledger->settle($user, $run, $owed, KadoPointReason::RESTORED_RUN, KadoPointReason::CHEATED_RUN);
        $this->assertSame(-40, $settle(0));
        $this->assertSame(0, $settle(0));
        $this->assertSame(-30, $user->fresh()->kado_points);
        $this->assertSame(-40, $this->ledger->net($user, $run, [KadoPointReason::CHEATED_RUN]));

        $this->assertSame(40, $settle(40));
        $this->assertSame(0, $settle(40));
        $this->assertSame(10, $user->fresh()->kado_points);
        $this->assertSame(40, $this->ledger->net($user, $run, [KadoPointReason::RESTORED_RUN]));
    }
}
