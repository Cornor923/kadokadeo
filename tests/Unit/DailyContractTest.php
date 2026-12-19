<?php

namespace Tests\Unit;

use App\Models\Game;
use App\Services\DailyContract;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DailyContractTest extends TestCase
{
    private function contract(float $lambda = 2, float $exponent = 2.2, int $min = 1, int $max = 500): DailyContract
    {
        return new DailyContract(lambda: $lambda, kadoExponent: $exponent, kadoMin: $min, kadoMax: $max);
    }

    private function game(?int $scoreRankV1, array $stars = [16847, 28881, 34898]): Game
    {
        return new Game(['stars' => $stars, 'score_rankv1' => $scoreRankV1]);
    }

    public function test_the_draw_goes_from_the_orange_star_to_the_score_1500(): void
    {
        $this->assertSame([28881, 1], $this->contract()->draw($this->game(58000), 0));
        $this->assertSame([58000, 500], $this->contract()->draw($this->game(58000), 1));
    }

    // half of the contracts are in the first third of the way to the red star (2.3375 in stars)
    public function test_most_contracts_are_easy(): void
    {
        $this->assertEqualsWithDelta(2.3375, $this->contract()->difficultyAt(0.5, 4), 1e-4);
        $this->assertSame([30912, 1], $this->contract()->draw($this->game(58000), 0.5));
        // a steeper slope: easier contracts
        $this->assertLessThan(2.1, $this->contract(lambda: 10)->difficultyAt(0.5, 4));
    }

    public function test_a_slope_near_zero_is_a_uniform_draw(): void
    {
        foreach ([0, 1e-12] as $lambda) {
            $this->assertEqualsWithDelta(2, $this->contract(lambda: $lambda)->difficultyAt(0, 4), 1e-9);
            $this->assertEqualsWithDelta(2.5, $this->contract(lambda: $lambda)->difficultyAt(0.25, 4), 1e-9);
            $this->assertEqualsWithDelta(4, $this->contract(lambda: $lambda)->difficultyAt(1, 4), 1e-9);
        }
    }

    public function test_a_huge_slope_stays_in_the_range(): void
    {
        $this->assertEqualsWithDelta(2, $this->contract(lambda: 5000)->difficultyAt(0.5, 4), 1e-3);
        $this->assertSame(4.0, $this->contract(lambda: 5000)->difficultyAt(1, 4));
    }

    /** @return array<string, array{?int}> */
    public static function unusableScores(): array
    {
        return ['null' => [null], 'zero' => [0], 'below the red star' => [30000], 'the red star itself' => [34898]];
    }

    #[DataProvider('unusableScores')]
    public function test_without_a_score_1500_the_draw_stops_at_the_red_star(?int $scoreRankV1): void
    {
        $game = $this->game($scoreRankV1);

        $this->assertSame([28881, 1], $this->contract()->draw($game, 0));
        // the points of the red star, half of the way
        $this->assertSame([34898, 4], $this->contract()->draw($game, 1));
        // the range is cut, not the draws beyond it: the red star is not more drawn than the scores just below it
        $this->assertLessThan(34898, $this->contract()->draw($game, 0.99)[0]);
        $this->assertLessThan(34800, $this->contract()->draw($game, 0.95)[0]);
    }

    #[DataProvider('unusableScores')]
    public function test_the_score_never_leaves_its_bounds(?int $scoreRankV1): void
    {
        // the order of the stars in the database does not count
        foreach ([[$this->game($scoreRankV1, [34898, 16847, 28881]), 34898], [$this->game(58000), 58000]] as [$game, $highest]) {
            foreach ([0.01, 0.5, 2, 30] as $lambda) {
                $previous = 28881;
                for ($i = 0; $i <= 100; $i++) {
                    [$score, $points] = $this->contract(lambda: $lambda)->draw($game, $i / 100);
                    $this->assertGreaterThanOrEqual($previous, $score);
                    $this->assertLessThanOrEqual($highest, $score);
                    $this->assertThat($points, $this->logicalAnd($this->greaterThanOrEqual(1), $this->lessThanOrEqual(500)));
                    $previous = $score;
                }
                $this->assertSame($highest, $previous);
            }
        }
    }

    public function test_the_kado_points_go_up_with_the_difficulty(): void
    {
        $contract = $this->contract();

        $this->assertSame([1, 4, 27, 103, 500], array_map($contract->points(...), [2.0, 3.0, 3.5, 3.75, 4.0]));
        // a higher exponent: fewer points between the two ends
        $this->assertSame([1, 500], array_map($this->contract(exponent: 5)->points(...), [2.0, 4.0]));
        $this->assertLessThan(27, $this->contract(exponent: 5)->points(3.5));
    }

    public function test_the_kado_points_stay_between_the_minimum_and_the_maximum(): void
    {
        $this->assertSame([10, 10, 27, 500], array_map($this->contract(min: 10)->points(...), [2.0, 3.0, 3.5, 4.0]));
        $this->assertSame([1, 1], array_map($this->contract(max: 1)->points(...), [2.0, 4.0]));
        foreach ([2, 7, 333, 12345, 1_000_000] as $max) {
            $this->assertSame($max, $this->contract(max: $max)->points(4));
        }
    }
}
