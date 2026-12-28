<?php

namespace Tests\Feature;

use App\Models\Clan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// « Clans » of the admin: its place in the menu and its tabs
class ClansAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_the_clans_are_above_the_achievements_in_the_menu(): void
    {
        $this->get('/admin')->assertOk()
            ->assertSeeInOrder(['href="'.url('/admin/users').'"', 'href="'.url('/admin/clans').'"', 'href="'.url('/admin/achievements').'"'], false)
            // (no longer in « Paramètres » nor in « Modération »)
            ->assertDontSee(url('/admin/clans/settings'))
            ->assertDontSee(url('/admin/clans/list'));
    }

    public function test_the_tabs_in_their_order(): void
    {
        $this->get('/admin/clans')->assertRedirect('/admin/clans/settings');
        $clan = Clan::factory()->create(['name' => 'Les Piou']);

        foreach (['/admin/clans/settings', '/admin/clans/list'] as $page) {
            $this->get($page)->assertOk()
                ->assertSeeInOrder(['href="'.url('/admin/clans/settings').'"', 'href="'.url('/admin/clans/list').'"'], false);
        }
        $this->get('/admin/clans/list')->assertSee('Les Piou');
        // (the page of a clan has no tabs, as every record page of Filament: its breadcrumb goes back to the list)
        $this->get("/admin/clans/list/{$clan->id}/edit")->assertOk()->assertSee('href="'.url('/admin/clans/list').'"', false);
    }
}
