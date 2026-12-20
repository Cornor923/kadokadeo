<?php

namespace App\Support;

use App\Models\Achievement;
use App\Models\AchievementLevel;

/**
 * The texts of the achievements, read from resources/lang/<language>/achievements: a file by game (its game_key), site.json for
 * the ones without a game. A text that is not translated is the French one, a text that is nowhere never breaks anything: the
 * key of the achievement shows instead, and the number of the level.
 */
final class AchievementTexts
{
    public const SOURCE_LANGUAGE = 'fr';

    private const FILE_WITHOUT_GAME = 'site';

    // (a dot in the other languages)
    private const THOUSANDS_SEPARATORS = ['en' => ','];

    /** @var array<string, array<string, mixed>> the files already read, by path */
    private array $files = [];

    public function __construct(private readonly string $directory) {}

    // what the achievement is about: for the admin, the players read the titles of its levels
    public function name(Achievement $achievement, ?string $language = null): string
    {
        return $this->text($achievement, self::pathOfName($achievement), $language) ?? $achievement->key;
    }

    public function title(AchievementLevel $level, ?string $language = null): string
    {
        return $this->textOfLevel($level, 'title', $language) ?? "{$level->achievement->key} {$level->level}";
    }

    public function description(AchievementLevel $level, ?string $language = null): string
    {
        return $this->textOfLevel($level, 'description', $language) ?? '';
    }

    // the same texts, null when this language does not have them: what is published says which languages it is really in
    public function translatedName(Achievement $achievement, string $language): ?string
    {
        return $this->translation($achievement, self::pathOfName($achievement), $language);
    }

    public function translatedTitle(AchievementLevel $level, string $language): ?string
    {
        return $this->translation($level->achievement, self::pathOfLevel($level, 'title'), $language, $level->target);
    }

    public function translatedDescription(AchievementLevel $level, string $language): ?string
    {
        return $this->translation($level->achievement, self::pathOfLevel($level, 'description'), $language, $level->target);
    }

    private function textOfLevel(AchievementLevel $level, string $field, ?string $language): ?string
    {
        return $this->text($level->achievement, self::pathOfLevel($level, $field), $language, $level->target);
    }

    /** @return list<int|string> */
    private static function pathOfName(Achievement $achievement): array
    {
        return [$achievement->key, 'name'];
    }

    /** @return list<int|string> */
    private static function pathOfLevel(AchievementLevel $level, string $field): array
    {
        return [$level->achievement->key, 'levels', $level->level, $field];
    }

    /** @param  list<int|string>  $path */
    private function text(Achievement $achievement, array $path, ?string $language, int $target = 0): ?string
    {
        $language ??= app()->getLocale();

        return $this->translation($achievement, $path, $language, $target)
            ?? $this->translation($achievement, $path, self::SOURCE_LANGUAGE, $target);
    }

    /**
     * Null when this language does not have this text.
     *
     * @param  list<int|string>  $path
     */
    private function translation(Achievement $achievement, array $path, string $language, int $target = 0): ?string
    {
        $text = data_get($this->file($language, $achievement->game->game_key ?? self::FILE_WITHOUT_GAME), $path);
        if (!is_string($text) || trim($text) === '') {
            return null;
        }

        return str_replace(':target', number_format($target, 0, '', self::THOUSANDS_SEPARATORS[$language] ?? '.'), $text);
    }

    /** @return array<string, mixed> */
    private function file(string $language, string $name): array
    {
        $path = "{$this->directory}/{$language}/achievements/{$name}.json";
        if (!isset($this->files[$path])) {
            $texts = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            $this->files[$path] = is_array($texts) ? $texts : [];
        }

        return $this->files[$path];
    }
}
