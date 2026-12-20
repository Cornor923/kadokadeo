<?php

namespace App\Support;

use App\Models\Achievement;
use App\Models\AchievementLevel;

/**
 * The texts of the achievements, read from resources/lang/<language>/achievements: a file by game (its game_key), common.json
 * for the achievements of every game and site.json for the ones without a game. A text that is not translated is the French
 * one, a text that is nowhere never breaks anything: the key of the achievement shows instead, and the number of the level.
 */
final class AchievementTexts
{
    public const SOURCE_LANGUAGE = 'fr';

    private const COMMON_FILE = 'common';

    private const FILE_WITHOUT_GAME = 'site';

    // (a dot in the other languages)
    private const THOUSANDS_SEPARATORS = ['en' => ','];

    /** @var array<string, array<string, mixed>> the files already read, by path */
    private array $files = [];

    public function __construct(private readonly string $directory) {}

    // what the achievement is about: for the admin, the players read the titles of its levels
    public function name(Achievement $achievement, ?string $language = null): string
    {
        return $this->text($achievement, [$achievement->key, 'name'], $language) ?? $achievement->key;
    }

    public function title(AchievementLevel $level, ?string $language = null): string
    {
        return $this->textOfLevel($level, 'title', $language) ?? "{$level->achievement->key} {$level->level}";
    }

    public function description(AchievementLevel $level, ?string $language = null): string
    {
        return $this->textOfLevel($level, 'description', $language) ?? '';
    }

    private function textOfLevel(AchievementLevel $level, string $field, ?string $language): ?string
    {
        return $this->text($level->achievement, [$level->achievement->key, 'levels', $level->level, $field], $language, $level->target);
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
    private function translation(Achievement $achievement, array $path, string $language, int $target): ?string
    {
        $game = $achievement->game;
        foreach ($game === null ? [self::FILE_WITHOUT_GAME] : [$game->game_key, self::COMMON_FILE] as $file) {
            $text = data_get($this->file($language, $file), $path);
            if (is_string($text) && $text !== '') {
                return strtr($text, [
                    ':target' => number_format($target, 0, '', self::THOUSANDS_SEPARATORS[$language] ?? '.'),
                    ':game' => $game->name ?? '',
                ]);
            }
        }

        return null;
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
