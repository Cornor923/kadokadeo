<?php

namespace App\Settings;

use App\Enums\LocalePreference;
use Illuminate\Support\Str;
use Spatie\LaravelSettings\Settings;

class SiteSettings extends Settings
{
    public bool $announcement_enabled;

    public string $announcement_level;

    // [language => text], the languages of the site (LocalePreference::languages()): without the French one, no announcement
    public array $announcement_contents;

    // kado points of the players with the most feathers of a period (shared between the tied ones)
    public int $poids_plume_jackpot;

    // kado points shared equally between the other players with at least 2 feathers
    public int $poids_plume_shared_pool;

    // kado points of a point of the daily ranking, paid at the close of the period (App\Services\DailyRankingService)
    public int $daily_ranking_kado_per_point;

    // the contract of the daily game (App\Services\DailyContract), drawn between the orange star and the "Score 1500" of the
    // game. The slope of the draw: the higher, the more easy contracts
    public float $daily_contract_lambda;

    // its Kado points, from the minimum (orange star) to the maximum ("Score 1500"): the higher the exponent, the fewer
    // points between the two
    public float $daily_contract_kado_exponent;

    public int $daily_contract_kado_min;

    public int $daily_contract_kado_max;

    // kado points of a star of each colour won on a game in a period, paid when the run that wins it ends and taken back
    // with it (App\Services\RunOutcome): a star also brings the points of the colours below it. All at 0: nothing is paid
    public int $star_reward_green;

    public int $star_reward_orange;

    public int $star_reward_red;

    public int $star_reward_purple;

    // the games of a player each day (users.kado_games, App\Console\Commands\ResetDailyGames). -1: unlimited
    public int $games_per_day;

    // the games a player can play in parallel; a run not finished after runs_open_minutes no longer counts (a tab closed
    // during a game sends nothing: the runs left open would refuse every new run)
    public int $runs_max_concurrency;

    public int $runs_open_minutes;

    // off: nothing is evaluated on runs / league changes and nothing is shown to players (the admin stays available)
    public bool $achievements_enabled;

    // versions of the game bundles kept for their replays (App\Support\GameBuilds\GameBuildArchive, written by
    // resources/js/games/build-games.mjs). Off: runs remember no version and every replay is played by the current bundle
    // (the production wipes storage/ at each deploy: the archive is lost)
    public bool $game_builds_enabled;

    // the price in Kado points of the themes of config kado.themes: [key => price] ("base" is free)
    public array $theme_prices;

    // off: the whole site is in French and the choice of the language is hidden
    public bool $i18n_enabled;

    public static function group(): string
    {
        return 'site';
    }

    /**
     * The kado points of a green, orange, red and purple star, by star (GamePeriodStar::star; the paliers of a game
     * page show the first three).
     *
     * @return list<int>
     */
    public function starRewards(): array
    {
        return [$this->star_reward_green, $this->star_reward_orange, $this->star_reward_red, $this->star_reward_purple];
    }

    // the price of a theme of config kado.themes, -1 when there is no such theme
    public function themePrice(string $key): int
    {
        $theme = config("kado.themes.{$key}");
        if (!is_array($theme)) {
            return -1;
        }
        if ($key === 'base') {
            return 0;
        }

        return max(0, (int) ($this->theme_prices[$key] ?? $theme['price']));
    }

    /**
     * Announcement displayed on every page, or null when there is nothing to display.
     *
     * Every language, without the ones with no text: the page shows its own, or the French one. The same answer for
     * every player, publicly cached.
     *
     * @return array{level: string, html: array<string, string>}|null
     */
    public function announcement(): ?array
    {
        $writtenContents = array_filter($this->announcement_contents, fn (?string $content) => !blank($content));
        if (!$this->announcement_enabled || !isset($writtenContents[LocalePreference::FR->value])) {
            return null;
        }

        return [
            'level' => $this->announcement_level,
            'html' => array_map(self::announcementHtml(...), $writtenContents),
        ];
    }

    // Inline markdown only (bold, italic, links): the front renders it inside a <p>.
    // Raw HTML is stripped so the result is safe to inject with v-html.
    private static function announcementHtml(string $content): string
    {
        return Str::inlineMarkdown(trim($content), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br />\n"],
        ]);
    }
}
