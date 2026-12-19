<!DOCTYPE html>
<html lang="{{ App\Support\LocaleResolver::forRequest(request()) }}">

<head>
    <meta charset="utf-8" />
    <title>@yield('title', 'KadoKadéo')</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        // (computed here: @json splits its argument on the commas)
        $leagues = App\Models\League::ordered()->get()->map(fn ($l) => [
            'level' => $l->level,
            'promotion_max_slots' => $l->promotion_max_slots,
            'promotion_ratio' => $l->promotion_ratio_divisor ? (int) floor(100 / $l->promotion_ratio_divisor) : null,
            'promotion_min_stars' => $l->promotion_min_stars,
            'promotion_reward' => $l->promotion_reward,
        ]);
    @endphp
    <script type="text/javascript">
        window.Kado = {
            // the language of the page (App\Support\LocaleResolver); the choice of it is shown when the languages are on
            locale: @json(App\Support\LocaleResolver::forRequest(request())),
            i18n_enabled: @json(app(App\Settings\SiteSettings::class)->i18n_enabled),
            locales: @json(array_map(fn (App\Enums\LocalePreference $language) => $language->value, App\Enums\LocalePreference::languages())),
            public_key: '{{ str_replace("\n", "\\n", app(App\Services\RunPayloadDecoder::class)->getPublicKey()) }}',
            achievements_enabled: @json(app(App\Settings\SiteSettings::class)->achievements_enabled),
            // the clans are open (App\Settings\ClanSettings::$enabled), else their pages say "Prochainement disponible"
            clans_enabled: @json((bool) app(App\Settings\ClanSettings::class)->enabled),
            // the skins of the names are open (App\Settings\SkinSettings::$enabled)
            skins_enabled: @json((bool) app(App\Settings\SkinSettings::class)->enabled),
            // the kado points of a point of the daily ranking (App\Services\DailyRankingService)
            daily_kado_per_point: @json(app(App\Settings\SiteSettings::class)->daily_ranking_kado_per_point),
            // the kado points of a green, orange, red, purple star won in a period, paid at the end of the run (App\Services\RunOutcome)
            star_rewards: @json(app(App\Settings\SiteSettings::class)->starRewards()),
            // the leagues of the site (level, promotion slots/ratio/stars, kado reward), from the DB; names are translated client-side
            @php($leagues = App\Models\League::ordered()->get()->map(fn ($l) => [
                'level' => $l->level,
                'promotion_max_slots' => $l->promotion_max_slots,
                'promotion_ratio' => $l->promotion_ratio_divisor ? (int) floor(100 / $l->promotion_ratio_divisor) : null,
                'promotion_min_stars' => $l->promotion_min_stars,
                'promotion_reward' => $l->promotion_reward,
            ]))
            leagues: @json($leagues),
            // the realtime (App\Support\Realtime), null: the pages poll
            reverb: @json(App\Support\Realtime::clientConfig()),
        }
        window.evts = new EventTarget();
        // window.evts.addEventListener('score', console.log);
        // window.evts.addEventListener('gameFinished', console.log);
    </script>

    {{-- PIXI and its filters, served by the site (public/vendor/<package>/<version>); deferred, they still run before
         the modules of Vite below (in the order of the page): main.js and the games find PIXI --}}
    <script defer src="/vendor/pixi.js/6.0.2/pixi.min.js"></script>
    <script defer src="/vendor/pixi-filters/5.0.0/pixi-filters.min.js"></script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/main.js'])
    @endif
</head>

<body>
    @include('components.validation-errors')
    <div id="app" class="w-full"></div>
</body>

</html>
