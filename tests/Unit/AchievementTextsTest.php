<?php

namespace Tests\Unit;

use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Support\AchievementTexts;
use Tests\TestCase;

// the files of tests/Fixtures/lang
class AchievementTextsTest extends TestCase
{
    private AchievementTexts $texts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->texts = new AchievementTexts(base_path('tests/Fixtures/lang'));
    }

    private function level(int $level, int $target = 5000, string $key = 'transformations', ?string $game = 'Alchimie'): AchievementLevel
    {
        $achievement = (new Achievement(['key' => $key]))->setRelation('game', $game === null ? null : new Game(['name' => $game]));

        return (new AchievementLevel(['level' => $level, 'target' => $target]))->setRelation('achievement', $achievement);
    }

    public function test_a_level_is_read_in_the_language_asked(): void
    {
        $this->assertSame('Laborantin', $this->texts->title($this->level(1), 'fr'));
        $this->assertSame('Lab assistant', $this->texts->title($this->level(1), 'en'));
    }

    public function test_the_language_of_the_request_is_the_default_one(): void
    {
        app()->setLocale('en');
        $this->assertSame('Lab assistant', $this->texts->title($this->level(1)));

        app()->setLocale('fr');
        $this->assertSame('Laborantin', $this->texts->title($this->level(1)));
    }

    public function test_the_target_is_written_as_in_the_language(): void
    {
        $this->assertSame('Faire 1.500.000 transformations.', $this->texts->description($this->level(1, 1500000), 'fr'));
        $this->assertSame('Make 1,500,000 transformations.', $this->texts->description($this->level(1, 1500000), 'en'));
        $this->assertSame('Make 500 transformations.', $this->texts->description($this->level(1, 500), 'en'));
    }

    // text by text, with its number as in French
    public function test_a_text_that_is_not_translated_is_the_french_one(): void
    {
        $this->assertSame('Master Alchemist', $this->texts->title($this->level(2), 'en'));
        $this->assertSame('Faire 5.000 transformations.', $this->texts->description($this->level(2), 'en'));
        $this->assertSame('Docteur', $this->texts->title($this->level(3), 'en'));
        $this->assertSame('Transformations', $this->texts->name($this->level(1)->achievement, 'en'));
        $this->assertSame('Laborantin', $this->texts->title($this->level(1), 'de'));
    }

    public function test_the_achievements_of_every_game_name_the_game(): void
    {
        $level = $this->level(1, 1, 'stars', 'Opalus 2');

        $this->assertSame('Étoiles', $this->texts->name($level->achievement, 'fr'));
        $this->assertSame('Étoile verte Opalus 2', $this->texts->title($level, 'fr'));
        $this->assertSame('Obtenir l\'étoile verte sur Opalus 2.', $this->texts->description($level, 'en'));
    }

    public function test_an_achievement_without_a_game_has_its_texts_too(): void
    {
        $level = $this->level(1, 20, 'green_stars', null);

        $this->assertSame('Premières étoiles', $this->texts->title($level, 'fr'));
        $this->assertSame('Avoir l\'étoile verte sur 20 jeux.', $this->texts->description($level, 'fr'));
    }

    // a level created in the admin, an achievement or a game without texts, a file that can't be read
    public function test_what_has_no_text_shows_its_key_and_its_number(): void
    {
        $levels = [
            $this->level(4),
            $this->level(4, 1, 'unknown'),
            $this->level(4, 1, 'unknown', 'Drakhan'),
            $this->level(4, 1, 'unknown', 'Bactery'),
            $this->level(4, 1, 'unknown', null),
        ];
        foreach ($levels as $level) {
            $this->assertSame("{$level->achievement->key} 4", $this->texts->title($level, 'en'));
            $this->assertSame('', $this->texts->description($level, 'en'));
        }
        $this->assertSame('unknown', $this->texts->name($levels[1]->achievement, 'fr'));
    }
}
