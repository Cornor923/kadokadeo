<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameStarImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_api_gives_the_stars_and_the_paradise_league_drawn_for_a_game(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        // (nobody drew the orange star nor the Paradise league of Travoltax)
        $expected = [
            'Kanji' => ['/gfx/stars/kanji/1.png', '/gfx/stars/kanji/2.png', '/gfx/stars/kanji/3.png', '/gfx/leagues/paradise/kanji.png'],
            'Travoltax' => ['/gfx/stars/travoltax/1.png', null, '/gfx/stars/travoltax/3.png', null],
            'Alchimie' => [null, null, null, null],
        ];

        foreach ($expected as $name => [$green, $orange, $red, $paradise]) {
            $game = Game::factory()->create(['name' => $name, 'is_active' => true]);
            $this->getJson("/api/games/{$game->id}")->assertOk()
                ->assertJsonPath('data.star_images', [$green, $orange, $red])
                ->assertJsonPath('data.paradise_image', $paradise);
        }
    }
}
