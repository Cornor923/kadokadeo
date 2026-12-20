<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameStarImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_api_gives_the_stars_drawn_for_a_game(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        // (nobody drew the orange star of Travoltax)
        $expected = [
            'Kanji' => ['/gfx/stars/kanji/1.png', '/gfx/stars/kanji/2.png', '/gfx/stars/kanji/3.png'],
            'Travoltax' => ['/gfx/stars/travoltax/1.png', null, '/gfx/stars/travoltax/3.png'],
            'Alchimie' => [null, null, null],
        ];

        foreach ($expected as $name => $images) {
            $game = Game::factory()->create(['name' => $name, 'is_active' => true]);
            $this->getJson("/api/games/{$game->id}")->assertOk()->assertJsonPath('data.star_images', $images);
        }
    }
}
