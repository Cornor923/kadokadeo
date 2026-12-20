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
        // (nobody drew the Paradise league of Twinspirit, nor anything of Alchimie)
        $expected = [
            'Kanji' => ['/gfx/stars/kanji/1.png', '/gfx/stars/kanji/2.png', '/gfx/stars/kanji/3.png', '/gfx/leagues/paradise/kanji.png'],
            'Twinspirit' => ['/gfx/stars/twinspirit/1.png', '/gfx/stars/twinspirit/2.png', '/gfx/stars/twinspirit/3.png', null],
            'Alchimie' => [null, null, null, null],
        ];
        foreach (array_keys($expected) as $name) {
            Game::factory()->create(['name' => $name, 'is_active' => true]);
        }

        // the list, not the page of a game: that one is refused without the bundle of the game, not built in the CI
        $games = $this->getJson('/api/games')->assertOk()->collect('data')->keyBy('name');

        foreach ($expected as $name => [$green, $orange, $red, $paradise]) {
            $this->assertSame([$green, $orange, $red], $games[$name]['star_images']);
            $this->assertSame($paradise, $games[$name]['paradise_image']);
        }
    }
}
