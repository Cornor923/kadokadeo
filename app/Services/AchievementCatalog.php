<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Support\AchievementTexts;

/**
 * The catalogue of the achievements, as Eternaltwin wants it: an achievement is a « stat », a level a « goal » known by its
 * target. The ones the site shows, in every language they are translated in, whatever the languages of the site. Always in the
 * same order: the same achievements give the same catalogue.
 */
class AchievementCatalog
{
    // the limits of Eternaltwin
    public const MAX_STATS = 500;

    public const MAX_GOALS = 2000;

    private const MAX_POINTS = 10_000;

    // the languages of Eternaltwin by folder of resources/lang: another folder is not published
    private const LOCALES = [
        'de' => 'de-DE',
        'en' => 'en-US',
        'eo' => 'eo',
        'es' => 'es-SP',
        'fr' => 'fr-FR',
        'it' => 'it-IT',
        'pt' => 'pt-PT',
    ];

    public function __construct(private readonly AchievementTexts $texts) {}

    // never change the key of a published achievement: it would be another one at Eternaltwin
    public static function statKey(Achievement $achievement): string
    {
        return ($achievement->game->game_key ?? 'site').'.'.$achievement->key;
    }

    /** @return list<array<string, mixed>> */
    public function stats(): array
    {
        return Achievement::query()->shown()->with(['game', 'levels'])->get()
            ->map(fn (Achievement $achievement) => [
                'key' => self::statKey($achievement),
                'name' => $this->name($achievement),
                'goals' => $achievement->levels->sortBy('target')->map($this->goal(...))->values()->all(),
            ])
            ->sortBy('key', SORT_STRING)
            ->values()
            ->all();
    }

    /** @return array{stats: int, goals: int} */
    public function size(): array
    {
        return [
            'stats' => Achievement::query()->shown()->count(),
            'goals' => AchievementLevel::query()->whereIn('achievement_id', Achievement::query()->shown()->select('id'))->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function goal(AchievementLevel $level): array
    {
        // (an empty list of languages is refused: no field then)
        return array_filter([
            'score' => (int) $level->target,
            'points' => min((int) $level->reward, self::MAX_POINTS),
            'title' => $this->inEveryLanguage(fn (string $language) => $this->texts->translatedTitle($level, $language)),
            'description' => $this->inEveryLanguage(fn (string $language) => $this->texts->translatedDescription($level, $language)),
            'icon' => $this->icon($level),
        ], fn (mixed $value) => $value !== null && $value !== []);
    }

    /** @return array<string, string> */
    private function name(Achievement $achievement): array
    {
        $names = $this->inEveryLanguage(fn (string $language) => $this->texts->translatedName($achievement, $language))
            // (required by Eternaltwin: an achievement created in the admin has no text yet)
            ?: [self::LOCALES[AchievementTexts::SOURCE_LANGUAGE] => $achievement->key];
        if ($achievement->game === null) {
            return $names;
        }

        return collect($names)
            ->map(fn (string $name, string $locale) => $achievement->game->name.($locale === 'fr-FR' ? ' : ' : ': ').$name)
            ->all();
    }

    /**
     * Only the languages that have the text: Eternaltwin chooses the one to show instead.
     *
     * @param  callable(string): ?string  $text
     * @return array<string, string>
     */
    private function inEveryLanguage(callable $text): array
    {
        $texts = [];
        foreach (self::LOCALES as $language => $locale) {
            $texts[$locale] = $text($language);
        }

        return array_filter($texts, fn (?string $text) => $text !== null);
    }

    // from the url of the site, not of the request (an admin, the cron). Eternaltwin refuses an icon in http, unless it is on the
    // site itself: only a local server sends one
    private function icon(AchievementLevel $level): ?string
    {
        $site = rtrim((string) config('app.url'), '/');
        $host = (string) parse_url($site, PHP_URL_HOST);
        $isLocal = $host === 'localhost' || str_ends_with($host, '.localhost');
        if (!str_starts_with($site, 'https://') && !$isLocal) {
            return null;
        }
        $path = $level->iconPath();

        return $path !== null && is_file(public_path($path)) ? "{$site}/{$path}" : null;
    }
}
