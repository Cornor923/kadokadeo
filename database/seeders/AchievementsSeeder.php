<?php

namespace Database\Seeders;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Models\Achievement;
use App\Models\Game;
use Illuminate\Database\Seeder;

class AchievementsSeeder extends Seeder
{
    /**
     * The skins of the names (config kado.skins) given by a level at its creation, by game_key, achievement and level. Not
     * written again on a level already there: the admins change them (page of a game, tab « Succès »).
     *
     * @var array<string, array<string, array<int, string>>>
     */
    private const FIRST_SKINS = [
        'interwheel' => ['elevation' => [3 => 'encre']],
        'ironchouquette' => ['lapinvincibles_wave' => [1 => 'chouquette']],
        'opalus2' => ['rainbow' => [1 => 'arc-en-ciel']],
        'tubulo' => ['green_paint' => [3 => 'tubulo']],
    ];

    /**
     * The achievements of the site, in how many different games (App\Achievements\Rules\Site): [target, reward]. Their texts
     * are in resources/lang/<language>/achievements/site.json.
     *
     * @var array<string, list<array{int, int}>>
     */
    private const SITE_ACHIEVEMENTS = [
        'green_stars' => [
            [20, 100],
            [60, 500],
            [80, 2000],
        ],
        'orange_stars' => [
            [20, 100],
            [60, 500],
            [80, 2000],
        ],
        'red_stars' => [
            [20, 100],
            [60, 500],
            [80, 2000],
        ],
        'paradise_league' => [
            [10, 500],
            [50, 2000],
            [90, 10000],
        ],
    ];

    /**
     * The achievements of each game (by game_key), with their levels: [target, reward]. Their texts are in
     * resources/lang/<language>/achievements/<game_key>.json (App\Support\AchievementTexts).
     *
     * @var array<string, array<string, list<array{int, int}>>>
     */
    private const ACHIEVEMENTS = [
        'alchimie' => [
            'transformations' => [
                [500, 40],
                [5000, 200],
                [50000, 400],
            ],
            'chain' => [
                [3, 40],
                [4, 200],
                [5, 400],
            ],
            'pious' => [
                [5, 40],
                [20, 200],
                [75, 400],
            ],
            'leaf_rush' => [
                [1, 100],
            ],
            'flasks_screen' => [
                [1, 400],
            ],
            'gold' => [
                [1, 800],
            ],
        ],
        'alchimie2' => [
            'transformations' => [
                [500, 40],
                [5000, 200],
                [25000, 400],
            ],
            'rocks' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'dynamites' => [
                [3, 40],
                [10, 200],
                [30, 400],
            ],
            'fly' => [
                [1, 100],
            ],
            'rock_overflow' => [
                [1, 400],
            ],
            'gold' => [
                [1, 800],
            ],
        ],
        'atlanteine' => [
            'ghosts_killed' => [
                [1, 40],
                [50, 200],
                [200, 400],
            ],
            'boxes_moved' => [
                [10, 40],
                [50, 200],
                [200, 400],
            ],
            'water_deaths' => [
                [10, 40],
                [50, 200],
                [100, 400],
            ],
            'level_reached' => [
                [10, 40],
                [20, 200],
                [30, 400],
            ],
            'bonus_boxes' => [
                [3000, 100],
            ],
            'push_box_on_ghost' => [
                [1, 400],
            ],
            'ghost_buster' => [
                [3, 800],
            ],
        ],
        'bactery' => [
            'few_bacteria' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'total_stars' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'high_scores' => [
                [1, 40],
                [5, 200],
                [10, 400],
            ],
            'palace' => [
                [1, 100],
            ],
            'stones' => [
                [70, 400],
            ],
            'tricolor' => [
                [1, 400],
            ],
            'colored_marbles' => [
                [85, 800],
            ],
        ],
        'chocomouche' => [
            'discovered_fives' => [
                [5, 40],
                [25, 200],
                [50, 400],
            ],
            'total_discovered_cells' => [
                [500, 40],
                [2000, 200],
                [5000, 400],
            ],
            'level_reached' => [
                [5, 40],
                [7, 200],
                [9, 400],
            ],
            'level_score' => [
                [45000, 40],
                [50000, 200],
                [55000, 400],
            ],
            'five_levels_without_life_loss' => [
                [5, 100],
            ],
            'six_adjacent_flies' => [
                [1, 100],
            ],
            'three_first_fly_losses' => [
                [1, 400],
            ],
            'seven_clicks_level' => [
                [1, 400],
            ],
            'fast_level_one' => [
                [1, 800],
            ],
        ],
        'cosmocrash' => [
            'shuttle_launches' => [
                [25, 40],
                [100, 200],
                [250, 400],
            ],
            'total_astronauts' => [
                [1000, 40],
                [10000, 200],
                [50000, 400],
            ],
            'shuttles_one_game' => [
                [8, 40],
                [10, 200],
                [12, 400],
            ],
            'out_of_fuel' => [
                [1, 100],
            ],
            'vip' => [
                [1, 400],
            ],
            'full_shuttle' => [
                [1, 800],
            ],
        ],
        'crepuscud' => [
            'missiles_destroyed' => [
                [500, 40],
                [5000, 200],
                [20000, 400],
            ],
            'ammo_used' => [
                [500, 40],
                [5000, 200],
                [20000, 400],
            ],
            'missiles_in_one_explosion' => [
                [5, 40],
                [6, 200],
                [7, 400],
            ],
            'machine_gun' => [
                [1, 100],
            ],
            'surgical_strike' => [
                [1, 400],
            ],
            'rainbow' => [
                [1, 800],
            ],
        ],
        'drakhan' => [
            'black_balls' => [
                [100, 40],
                [1000, 200],
                [5000, 400],
            ],
            'board_points' => [
                [8000, 40],
                [10000, 200],
                [12000, 400],
            ],
            'combo' => [
                [6, 40],
                [8, 200],
                [10, 400],
            ],
            'clear_board' => [
                [1, 100],
            ],
            'navy_ball' => [
                [1, 400],
            ],
            'black_group' => [
                [25, 800],
            ],
        ],
        'elloninthedark' => [
            'spiders' => [
                [10, 40],
                [100, 200],
                [500, 400],
            ],
            'secondary_upgrades' => [
                [5, 40],
                [50, 200],
                [500, 400],
            ],
            'weapon_level' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'gum' => [
                [1, 100],
            ],
            'tentacles' => [
                [3, 400],
            ],
            'charged_head' => [
                [1, 800],
            ],
        ],
        'f1champion' => [
            'total_km' => [
                [2000, 40],
                [5000, 200],
                [10000, 400],
            ],
            'ride_on_oil' => [
                [5, 40],
                [8, 200],
                [15, 400],
            ],
            'ride_on_heal' => [
                [2, 40],
                [5, 200],
                [8, 400],
            ],
            'risk_taker' => [
                [5, 100],
            ],
            'pilot' => [
                [10, 400],
            ],
            'autobhan' => [
                [20, 800],
            ],
            'second_life' => [
                [1, 800],
            ],
        ],
        'flushee' => [
            'total_animals_eliminated' => [
                [100, 40],
                [750, 200],
                [3000, 400],
            ],
            'total_tokens_grabbed' => [
                [10, 40],
                [50, 200],
                [200, 400],
            ],
            'combo_points' => [
                [2000, 40],
                [3500, 200],
                [5000, 400],
            ],
            'violet_animals' => [
                [12, 100],
            ],
            'apples_row' => [
                [4, 400],
            ],
            'big_group' => [
                [8, 800],
            ],
        ],
        'interwheel' => [
            'total_elevation' => [
                [25000, 40],
                [150000, 200],
                [1000000, 400],
            ],
            'total_jumps' => [
                [2500, 40],
                [10000, 200],
                [25000, 400],
            ],
            'total_dives' => [
                [5, 40],
                [100, 200],
                [500, 400],
            ],
            'elevation' => [
                [1500, 40],
                [2500, 200],
                [3500, 400],
            ],
            'total_pastilles' => [
                [750, 40],
                [5000, 200],
                [15000, 400],
            ],
            'total_dodged_enemies' => [
                [100, 40],
                [1000, 200],
                [5000, 400],
            ],
            'water_score' => [
                [1000, 100],
            ],
            'max_fall_height' => [
                [500, 400],
            ],
            'five_mine_wheel' => [
                [5, 400],
            ],
            'bottom_wheel_elevation' => [
                [3500, 800],
            ],
        ],
        'invasion' => [
            'monsters_killed' => [
                [1000, 40],
                [3000, 200],
                [5000, 400],
            ],
            'orange_monsters' => [
                [100, 40],
                [500, 200],
                [1000, 400],
            ],
            'orange_in_one_game' => [
                [2, 40],
                [3, 200],
                [5, 400],
            ],
            'score_without_orange' => [
                [9000, 40],
                [10000, 200],
                [11000, 400],
            ],
            'clear_board' => [
                [1, 100],
            ],
            'big_kill' => [
                [16, 400],
            ],
            'big_loss' => [
                [16, 400],
            ],
            'imperfect' => [
                [1, 800],
            ],
            'triple_jackpot' => [
                [3, 100],
            ],
            'besieged' => [
                [1, 100],
            ],
            'good_student' => [
                [1, 400],
            ],
            'four_corners' => [
                [1, 800],
            ],
            'symmetry' => [
                [1, 800],
            ],
        ],
        'ironchouquette' => [
            'kill_shield' => [
                [1, 100],
            ],
            'kill_total_blocks' => [
                [10, 40],
                [100, 200],
                [500, 400],
            ],
            'kill_storms' => [
                [5, 40],
                [10, 200],
                [15, 400],
            ],
            'sacrifices' => [
                [2, 40],
                [4, 200],
                [6, 400],
            ],
            'five_empty_slots' => [
                [5, 400],
            ],
            'same_bonus' => [
                [3, 800],
            ],
            'six_bonuses' => [
                [6, 800],
            ],
            'surgromphs_killed' => [
                [1, 40],
                [3, 200],
                [5, 400],
            ],
            'cutty_closed_killed' => [
                [1, 40],
                [3, 200],
                [10, 400],
            ],
            'pink_bonus_kills' => [
                [20, 400],
            ],
            'black_hole_projectiles' => [
                [100, 400],
            ],
            'lapinvincibles_wave' => [
                [1, 800],
            ],
            'max_enemy_shots' => [
                [100, 800],
            ],
        ],
        'kanji' => [
            'gather_bonus' => [
                [1000, 40],
                [5000, 200],
                [15000, 400],
            ],
            'kill_storks' => [
                [500, 40],
                [2500, 200],
                [5000, 400],
            ],
            'wall_jumps' => [
                [50, 40],
                [250, 200],
                [750, 400],
            ],
            'avoid_boars' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'avoid_boars_short' => [
                [1, 40],
                [4, 200],
                [8, 400],
            ],
            'kill_streak' => [
                [5, 40],
                [15, 200],
                [25, 400],
            ],
            'no_stork_kill_score' => [
                [15000, 40],
                [25000, 200],
                [35000, 400],
            ],
            'bonus_streak' => [
                [5, 100],
            ],
            'last_kill_count' => [
                [15, 400],
            ],
            'fly_streak' => [
                [25, 800],
            ],
        ],
        'kanjisadventure' => [
            'witches' => [
                [10, 40],
                [100, 200],
                [500, 400],
            ],
            'steps' => [
                [1000, 40],
                [10000, 200],
                [100000, 400],
            ],
            'gold_spent' => [
                [1000, 40],
                [10000, 200],
                [50000, 400],
            ],
            'food' => [
                [1000, 100],
            ],
            'scrolls' => [
                [4, 400],
            ],
            'bear_paws' => [
                [2, 800],
            ],
        ],
        'kanjisnightmare' => [
            'total_blue_turtles_killed' => [
                [25, 40],
                [100, 200],
                [250, 400],
            ],
            'turtles_killed' => [
                [50, 40],
                [100, 200],
                [150, 400],
            ],
            'get_hooks' => [
                [4, 40],
                [5, 200],
            ],
            'repair_broken_armor' => [
                [1, 100],
            ],
            'get_three_permanent_opts' => [
                [3, 400],
            ],
            'get_all_permanent_opts' => [
                [5, 800],
            ],
            'total_graphins_used' => [
                [500, 40],
                [10000, 200],
                [25000, 400],
            ],
        ],
        'kaskade2' => [
            'total_blocks' => [
                [3000, 40],
                [30000, 200],
                [250000, 400],
            ],
            'mini_score' => [
                [1, 800],
            ],
            'destroy_fifty_blocks' => [
                [50, 100],
            ],
            'same_color_clicks' => [
                [8, 40],
                [10, 200],
                [12, 400],
            ],
            'same_cell_clicks' => [
                [3, 100],
            ],
            'rgb' => [
                [1, 400],
            ],
            'bicolor' => [
                [1, 800],
            ],
        ],
        'kavern' => [
            'legumes' => [
                [100, 40],
                [1000, 200],
                [10000, 400],
            ],
            'energies' => [
                [10, 40],
                [100, 200],
                [500, 400],
            ],
            'depth' => [
                [40, 40],
                [50, 200],
                [60, 400],
            ],
            'rock' => [
                [1, 100],
            ],
            'oxygen' => [
                [1, 400],
            ],
            'cauliflowers' => [
                [2, 800],
            ],
        ],
        'killbulle' => [
            'total_bubbles_popped' => [
                [1500, 40],
                [20000, 200],
                [100000, 400],
            ],
            'total_ying_yangs' => [
                [20, 40],
                [100, 200],
                [500, 400],
            ],
            'total_time_bonuses' => [
                [20, 40],
                [100, 200],
                [500, 400],
            ],
            'big_bubbles' => [
                [1, 40],
                [3, 200],
                [5, 400],
            ],
            'ten_with_kunai' => [
                [10, 100],
            ],
            'ten_with_shuriken' => [
                [10, 400],
            ],
            'ten_with_time_bonus' => [
                [10, 800],
            ],
        ],
        'kslash' => [
            'voodoo' => [
                [1, 400],
            ],
            'kill_tankers' => [
                [10, 40],
                [50, 200],
                [1000, 400],
            ],
            'soft_kill_turtles' => [
                [50, 40],
                [250, 200],
                [750, 400],
            ],
            'soft_kill_bats' => [
                [5, 40],
                [20, 200],
                [50, 400],
            ],
            'soft_kill_tankers' => [
                [5, 40],
                [25, 200],
                [150, 400],
            ],
            'super_star_kills' => [
                [50, 40],
                [150, 200],
                [500, 400],
            ],
            'no_shuriken_score' => [
                [5000, 40],
                [12000, 200],
                [20000, 400],
            ],
            'shuriken_stock' => [
                [200, 100],
            ],
            'all_bonuses' => [
                [7, 400],
            ],
            'diversity' => [
                [1, 400],
            ],
            'three_respawns' => [
                [3, 800],
            ],
        ],
        'magmax' => [
            'turrets_killed' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'gems_collected' => [
                [100, 40],
                [1000, 200],
                [10000, 400],
            ],
            'flowers_one_game' => [
                [5, 40],
                [10, 200],
                [15, 400],
            ],
            'magmax' => [
                [1, 100],
            ],
            'both_bonuses' => [
                [1, 400],
            ],
            'kill_order' => [
                [1, 800],
            ],
        ],
        'minirace' => [
            'fast_lap' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'clean_laps' => [
                [10, 40],
                [100, 200],
                [300, 400],
            ],
            'pink_overtakes' => [
                [10, 40],
                [100, 200],
                [500, 400],
            ],
            'exploded' => [
                [1, 100],
            ],
            'slow_lap' => [
                [1, 400],
            ],
            'perfect_first_lap' => [
                [1, 800],
            ],
        ],
        'opalus2' => [
            'mini_score' => [
                [1, 800],
            ],
            'total_fallen_bubbles' => [
                [100, 40],
                [1000, 200],
                [10000, 400],
            ],
            'destroyed_bubbles' => [
                [1000, 40],
                [10000, 200],
                [25000, 400],
            ],
            'same_color_destroyed_bubbles' => [
                [15, 40],
                [21, 200],
                [27, 400],
            ],
            'no_fallen_bubbles' => [
                [1, 100],
            ],
            'fallen_bubbles' => [
                [15, 400],
            ],
            'magellan' => [
                [1, 800],
            ],
            'color_blindness' => [
                [1, 800],
            ],
            'rainbow' => [
                [7, 800],
            ],
        ],
        'pioupiou' => [
            'total_bubbles' => [
                [1000, 40],
                [10000, 200],
                [25000, 400],
            ],
            'total_elevation' => [
                [500, 40],
                [3000, 200],
                [10000, 400],
            ],
            'elevation' => [
                [30, 40],
                [50, 200],
                [70, 400],
            ],
            'no_bubble' => [
                [15, 40],
                [30, 200],
                [40, 400],
            ],
            'falling_bubbles' => [
                [30, 100],
            ],
            'pink_bubble_popped' => [
                [1, 400],
            ],
            'climb_height' => [
                [5, 800],
            ],
        ],
        'pioutch' => [
            'furies_used' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'saved' => [
                [100, 40],
                [1000, 200],
                [10000, 400],
            ],
            'lost' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'violet_lost' => [
                [1, 100],
            ],
            'clean_score' => [
                [20000, 400],
            ],
            'fury_stock' => [
                [5, 800],
            ],
        ],
        'popcorn' => [
            'total_buble_destroyed' => [
                [1500, 40],
                [7500, 200],
                [20000, 400],
            ],
            'total_damage_dealt' => [
                [50, 40],
                [300, 200],
                [700, 400],
            ],
            'total_killed_times' => [
                [1, 40],
                [25, 200],
                [75, 400],
            ],
            'buble_destroyed_in_a_row' => [
                [30, 40],
                [50, 200],
                [70, 400],
            ],
            'combo_500_pts' => [
                [500, 100],
            ],
            'three_times_outbounds' => [
                [3, 400],
            ],
            'fastkill_pokepi' => [
                [1, 800],
            ],
            'perfect_kill' => [
                [1, 800],
            ],
        ],
        'starfang' => [
            'total_levels_finished' => [
                [50, 40],
                [500, 200],
                [1500, 400],
            ],
            'total_purple_asteroids_destroyed' => [
                [10, 40],
                [75, 200],
                [250, 400],
            ],
            'no_main_weapon_levels' => [
                [1, 40],
                [3, 200],
                [5, 400],
            ],
            'fast_level' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'laser_overkill' => [
                [1, 100],
            ],
            'all_weapon_upgrades' => [
                [1, 400],
            ],
            'same_weapon_upgrades' => [
                [5, 800],
            ],
        ],
        'synapses' => [
            'total_neurons_connected' => [
                [2500, 40],
                [10000, 200],
                [100000, 400],
            ],
            'level_one_score' => [
                [25000, 40],
                [30000, 200],
                [35000, 400],
            ],
            'neuron_score' => [
                [500, 40],
                [600, 200],
                [700, 400],
            ],
            'afk' => [
                [1, 100],
            ],
            'champion' => [
                [40, 400],
            ],
            'tie_win' => [
                [1, 400],
            ],
            'crushing_victory' => [
                [75, 800],
            ],
        ],
        'tiananman' => [
            'followers_collected' => [
                [500, 40],
                [5000, 200],
                [20000, 400],
            ],
            'vehicles_destroyed' => [
                [50, 40],
                [500, 200],
                [2000, 400],
            ],
            'fevers' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'vehicle_diversity' => [
                [5, 100],
            ],
            'no_follower_lost_fever' => [
                [1, 400],
            ],
            'last_follower_score' => [
                [100000, 800],
            ],
        ],
        'toutcaen' => [
            'golden_fish' => [
                [5, 40],
                [50, 200],
                [500, 400],
            ],
            'big_combo' => [
                [6, 40],
                [8, 200],
                [10, 400],
            ],
            'dives' => [
                [30, 40],
                [40, 200],
                [50, 400],
            ],
            'solo_golden' => [
                [1, 100],
            ],
            'fast_level' => [
                [1, 400],
            ],
            'level1_score' => [
                [2450, 800],
            ],
        ],
        'tubulo' => [
            'level_resets' => [
                [25, 40],
                [150, 200],
                [500, 400],
            ],
            'green_paint' => [
                [1000, 40],
                [10000, 200],
                [100000, 400],
            ],
            'reach_level' => [
                [8, 40],
                [10, 200],
                [12, 400],
            ],
            'min_score' => [
                [1, 100],
            ],
            'level_9_chrono_max' => [
                [1, 400],
            ],
            'level_10_without_retry' => [
                [1, 800],
            ],
        ],
        'travoltax' => [
            'destroy_lines' => [
                [2000, 40],
                [10000, 200],
                [25000, 400],
            ],
            'use_calm' => [
                [1, 40],
                [20, 200],
                [40, 400],
            ],
            'use_psycho' => [
                [1, 40],
                [3, 200],
                [5, 400],
            ],
            'destroy_ten_lines' => [
                [10, 800],
            ],
            'clear_grid' => [
                [1, 100],
            ],
            'cold_sweats' => [
                [30, 400],
            ],
            'mafia' => [
                [1, 800],
            ],
        ],
        'twinspirit' => [
            'ships_killed' => [
                [1000, 40],
                [10000, 200],
                [100000, 400],
            ],
            'volt_kills' => [
                [5, 40],
                [25, 200],
                [75, 400],
            ],
            'max_combo' => [
                [100, 40],
                [200, 200],
                [300, 400],
            ],
            'futuna_first' => [
                [1, 100],
            ],
            'kill_robert' => [
                [1, 400],
            ],
            'shield_futuna' => [
                [1, 400],
            ],
            'wallis_score' => [
                [40000, 800],
            ],
        ],
        'xianxiang' => [
            'total_tiles' => [
                [500, 40],
                [2000, 200],
                [10000, 400],
            ],
            'perfect_neighbours' => [
                [20, 40],
                [100, 200],
                [400, 400],
            ],
            'perfect_pairs' => [
                [10, 40],
                [12, 200],
                [14, 400],
            ],
            'no_one_point_pair' => [
                [1, 100],
            ],
            'min_score' => [
                [1, 400],
            ],
            'perfect_colors' => [
                [2, 800],
            ],
        ],
        'zipzap' => [
            'total_pops' => [
                [1000, 40],
                [7500, 200],
                [25000, 400],
            ],
            'mini_score' => [
                [100, 400],
            ],
            'black_balloons_popped' => [
                [1, 40],
                [10, 200],
                [25, 400],
            ],
            'fast_finish' => [
                [1, 400],
            ],
            'empty_shots' => [
                [10, 40],
                [100, 200],
                [1000, 400],
            ],
            'five_thousand_combo' => [
                [1, 40],
                [2, 200],
                [3, 400],
            ],
            'risk_lover' => [
                [1, 800],
            ],
        ],
    ];

    /**
     * Run the database seeds. Can be run again at any time: an achievement (its key) or a level (its number) already
     * there is updated, so the progress of the players stays; what is removed from here stays in the database.
     */
    public function run(): void
    {
        $games = Game::all()->keyBy('game_key');

        foreach (self::ACHIEVEMENTS as $gameKey => $achievements) {
            $game = $games->get($gameKey);
            if (!$game) {
                continue;
            }

            foreach ($achievements as $key => $levels) {
                $this->achievement($game, $key, $levels);
            }
        }

        foreach (self::SITE_ACHIEVEMENTS as $key => $levels) {
            $this->achievement(null, $key, $levels);
        }
    }

    /**
     * @param  list<array{int, int}>  $levels  [target, reward]
     */
    private function achievement(?Game $game, string $key, array $levels): void
    {
        $achievement = Achievement::query()->updateOrCreate(['game_id' => $game?->id, 'key' => $key], [
            'category' => $game === null ? AchievementCategory::GLOBAL : AchievementCategory::GAME,
            'progress_scope' => AchievementProgressScope::LIFETIME,
        ]);
        foreach ($levels as $index => [$target, $reward]) {
            $row = $achievement->levels()->updateOrCreate(['level' => $index + 1], ['target' => $target, 'reward' => $reward]);
            $skin = self::FIRST_SKINS[$game->game_key ?? ''][$key][$index + 1] ?? null;
            if ($skin !== null && $row->wasRecentlyCreated) {
                $row->update(['skin' => $skin]);
            }
        }
    }
}
