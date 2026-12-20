# Summary

- Kadokadeo
    - [Configuration](#configuration)
    - [Project commands](#project-commands)
    - [Updating games](#installing--updating-games)
    - [Installing with Docker](#installing-with-docker)
        - [Windows Users](#windows-users)
        - [Install build tools and Docker](#install-build-tools-and-docker)
        - [Install the project](#install-the-project)
        - [Troubleshooting](#troubleshooting)
    - [Some useful commands](#some-useful-commands)

# Kadokadéo

## Configuration

Go to [Install the project](#install-the-project) if you need to install the project first.

Here are the configuration variables specific to the project (the standard Laravel ones, `APP_*`, `DB_*`, `QUEUE_*`..., are not listed). Most of the `KADO_*` ones are read in [`config/kado.php`](config/kado.php), whose comments give more details. They only hold what depends on the server (paths, binaries, queues): the settings of the site (games per day, anti-cheat, replays, clans...) are in the `settings` table (`App\Settings\*`, [spatie/laravel-settings](https://github.com/spatie/laravel-settings)), changed in the admin, « Paramètres », with their default values in [`database/settings`](database/settings).

### Settings of the admin

| Page                      | Class                           | What                                                                                       |
| ------------------------- | ------------------------------- | ------------------------------------------------------------------------------------------ |
| « Paramètres > Site »       | `App\Settings\SiteSettings`      | Announcement, games per day (`-1`: unlimited), games in parallel, versions of the games for the replays, Poids plume |
| « Paramètres > Jeu du jour » | `App\Settings\SiteSettings`     | Tab « Classement »: the Kado points of a ranking point, the ranking of the current period or of a closed one; tab « Contrats »: the draw of the contracts and their Kado points, with a preview |
| « Paramètres > Anti-triche » | `App\Settings\AntiCheatSettings` | What the replays must hold, the detections of the game (marked as cheated / to examine / ignored), the queue « Runs suspectes », the replay verifier, the analyzers of the moves and their thresholds by game |
| « Paramètres > Replays »    | `App\Settings\ReplaySettings`    | Comments, views, longest replay accepted                                                    |
| « Clans > Paramètres »      | `App\Settings\ClanSettings`      | All the rules of the clans (see [Clans](#clans))                                            |
| « Paramètres > Boutique »   | `App\Settings\SiteSettings`, `App\Settings\SkinSettings` | Tab « Thèmes »: the prices of the themes of the site; tab « Skins de pseudo »: the skins of the names on/off, their prices, the ones for sale |
| « Succès > Paramètres »    | `App\Settings\SiteSettings`      | The achievements on/off, « Mettre à jour les succès » (the seeder), « Supprimer et recréer les succès » |
| « Succès > Eternaltwin »   | `App\Settings\EternaltwinSettings` | The catalogue of the achievements and the progress of the players sent to Eternaltwin: on/off, « Publier le catalogue », the results of the last sendings |

The settings that were variables of the env until 2026-10 (`KADO_GAMES_PER_DAY`, `KADO_REPLAY_VERIFIER`...) take their first value from them when their migration runs (`kado.legacy` in [`config/kado.php`](config/kado.php)); then the variables can be removed.

### General

| Variable                    | Description                                                                         | Default                 |
| --------------------------- | ----------------------------------------------------------------------------------- | ----------------------- |
| `SELF_URL`                  | Public URL of the site (Laravel `app.url`)                                          | `http://localhost`      |
| `KADO_GAME_BUILDS_PATH`     | Folder of the archive of the old game bundles (written by `build-games.mjs`, used once « Paramètres > Site » turns the versions of the games on: off for now, the production wipes `storage/` at each deploy) | `storage/app/game-builds` |
| `KADO_DEBUG_TOOLS`          | Tools to try the clans alone (`/clans/debug`), never in production                  | `false`                 |

### Themes

The players can change the look of the site on the page « Kado »: the KadoKado theme for everyone, the Karbon theme (the second theme of KadoKado, `resources/css/themes/karbon.css`, images in `public/gfx/themes/karbon`) bought once with Kado points (`kado.themes` in [`config/kado.php`](config/kado.php), its price in « Paramètres > Boutique > Thèmes »).

### Clans

The tournament of the clans lasts a period (`App\Services\ClanService`), with two rankings at the same time as on KadoKado since 2011: the attacks (the score of a run becomes an attack, the attacked clan has some hours to beat it) and the missions (a series of games to complete in a given time, more games in a bigger clan, harder scores with each mission: a completed mission gives points and opens the next one, a mission not finished in time loses a point by game not completed, minus one). Clan runs of missions are free, attacks and defenses have their own free games each day (given again by `kado:reset-daily-games`), then a paid clan game (bought by packs with Kado points, which their owner uses or gives to his clan, distributed by the leader and the right hands). The scores, the missions and the options start again from 0 on the first day of the next period (the clans and their members stay). It is closed with the period by `kado:prepare-new-period`, and `kado:clans:resolve-attacks` (scheduled every 5 minutes) gives their points to the attacks not repelled in time, `kado:clans:expire-missions` (every 5 minutes too) fails the missions not finished in time.

All the rules (durations, points, steps, options, packs of paid games, rewards...) are settings of `App\Settings\ClanSettings` changed in the admin, « Clans > Paramètres », with their default values in [`database/settings`](database/settings). The help page shows them as they are set (`GET /api/clans/overview`, `rules`).

### Security and anti-cheat

| Variable                    | Description                                                                         | Default                           |
| --------------------------- | ----------------------------------------------------------------------------------- | --------------------------------- |
| `KADO_RSA_PRIVATE_KEY_PATH` | Private RSA key path of the server. Should be kept **private**.                     | `storage/app/private/privkey.pem` |
| `KADO_RSA_PUBLIC_KEY_PATH`  | Public key path associated with the private key                                     | `storage/app/private/pubkey.pem`  |

The rest of the anti-cheat is set in « Paramètres > Anti-triche »: a replay outside the daily game must have its RNG stirred by the frames and inputs, and the time of the inputs in their frame (replay v4), otherwise the run is marked as cheated (turn them on a day or two after deploying the games that record them); the bits of the client mask (`App\Enums\AntiCheatBit`) that only send the run to the queue « Runs suspectes » or are ignored; the evaluation of every finished run for that queue (`App\Services\SuspicionService`, nothing is sanctioned automatically).

### Replay verifier

The replays of the runs that count (personal best, contract, daily game, clan) are played again on the server in a headless Chrome (`App\Jobs\VerifyRunReplay`, needs Node 22+ and Chrome or its system libraries). It is turned on, with its timeout and the games whose replays are not trusted, in « Paramètres > Anti-triche ».

| Variable                               | Description                                                                         | Default                         |
| -------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------- |
| `KADO_REPLAY_VERIFIER_NODE`            | Node binary used to run `resources/js/replay-verifier/verify.mjs`                  | `node`                          |
| `KADO_REPLAY_VERIFIER_BROWSER`         | Path of Chrome / Chromium. Empty: looked for at the usual places, then a chrome-headless-shell is downloaded | (auto)  |
| `KADO_VERIFIER_CACHE`                  | Cache folder of the Node scripts (downloaded browser)                               | `storage/app/replay-verifier`   |

### Replay analysis

Per-game analyzers of the moves (`resources/js/replay-verifier/analyzers/<game_key>.mjs`), run by the replay verifier. Turned on, with their thresholds by game, in « Paramètres > Anti-triche » (« Analyse des coups »). Calibrate the thresholds with `php artisan kado:replays:analyze <game>` before turning on « Signaler les parties suspectes ».

| Variable                           | Description                                                                         | Default   |
| ---------------------------------- | ----------------------------------------------------------------------------------- | --------- |
| `KADO_REPLAY_ANALYSIS_QUEUE`       | Queue of these analysis jobs                                                        | `default` |

### Audience stats

The admin page « Fréquentation » shows who is on the site, the visitors per day, the devices, the browsers and the countries (`App\Services\VisitService`), read from what the site does anyway: an ad blocker has nothing to block. Only logged in players are counted, once a day by device, browser and country (`site_visits`, pruned after 90 days, the IP is never kept). The countries come from [DB-IP Lite](https://db-ip.com/db/download/ip-to-country-lite) (CC BY 4.0: the widget links back to it), downloaded by `php artisan kado:geoip:update` (scheduled: back a few minutes after a deploy, then once a month), read locally.

| Variable                 | Description                                                                                                              | Default                        |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------ |
| `KADO_GEOIP_PATH`        | Where the IP database is kept                                                                                            | `storage/app/geoip/country.mmdb` |
| `KADO_TRUSTED_PROXIES`   | The proxies in front of PHP, whose `X-Forwarded-For` gives the IP of the player (addresses separated by commas, or `*`). Needed when `sessions.ip_address` shows the proxy: the countries would be the one of the proxy | (empty: `REMOTE_ADDR`) |

### Realtime (Reverb)

The pages are kept up to date by events sent to [Laravel Reverb](https://reverb.laravel.com) (`App\Support\Realtime::send`, after the transaction and the response, never queued: a Reverb down or slow never makes an action fail, the error is reported). The browsers listen with Laravel Echo (`resources/js/stores/realtime.js`, `useChannel` in `resources/js/composables/useRealtime.js`) and reload what they show when the socket connects again; without Reverb (`BROADCAST_CONNECTION=log` / `null`) or while it is cut, they poll as before. What is sent: the announcement, the private messages and the notifications of the player (`App\Services\NotificationService`: comments, answers and likes of the replays, applications to the clan, `user_notifications` pruned after 2 months), his Kado points and games, the clans (feats of the members in toasts, their pages and forum), the comments, answers and likes of the replay being watched, the leaderboards of a game (a run in the top 10 of its league or a record) and of the daily game, a new period, the daily game. The channels are in [`routes/channels.php`](routes/channels.php), authorized by `POST /api/broadcasting/auth` with the session of the site.

Reverb is started by `kado:worker` (with the queue) and listens on `REVERB_SERVER_HOST:WS_PORT` (`0.0.0.0:8080`; `WS_PORT` is given by Katal in production, `REVERB_SERVER_PORT` without it); PHP needs the `pcntl` extension. Without the `uv` extension (`apt install libuv1-dev && pecl install uv-beta`, then `extension=uv.so` for the CLI) Reverb waits on its sockets with `stream_select`, limited to 1024 files: install it before raising `REVERB_APP_MAX_CONNECTIONS` above 1000, and give the service the files it needs (`LimitNOFILE=65536` in its systemd unit, each browser tab is a socket). The events of a request are sent after its response (`App\Support\RealtimeOutbox`, each once); after a failure nothing is sent for 30 seconds. The web server sends the WebSocket paths to it:

```nginx
location ~ ^/(app|apps)/ {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 120s;
}
```

| Variable                    | Description                                                                         | Default                 |
| --------------------------- | ----------------------------------------------------------------------------------- | ----------------------- |
| `BROADCAST_CONNECTION`      | `reverb`, or `log` / `null` to turn the realtime off                                | `null`                  |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | The application of Reverb (random strings, the key is public)   |                         |
| `WS_PORT`                   | Where Reverb listens (given by Katal in production; `REVERB_SERVER_PORT` without it) | `8080`                 |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Where Laravel sends the events (Reverb on the same machine: `localhost`, `WS_PORT`, `http`) | `REVERB_PORT`: `WS_PORT` |
| `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT`, `REVERB_PUBLIC_SCHEME` | Where the browsers connect (`window.Kado.reverb`), through the web server | the host, port (443) and scheme of the page |
| `REVERB_ALLOWED_ORIGINS`    | Hosts of the pages allowed to connect, separated by commas (`*.example.org`, `*` for any) | the host of `SELF_URL` |
| `REVERB_APP_MAX_CONNECTIONS` | Sockets at most (the others poll): above 1000 only with `ext-uv`                    | `1000`                  |
| `REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS`, `REVERB_APP_RATE_LIMIT_DECAY_SECONDS` | Messages of a socket at most (subscriptions, pings) in that many seconds, then it is cut (`REVERB_APP_RATE_LIMITING_ENABLED=false`: no limit) | `120`, `60` |

### External services

| Variable                    | Description                                         | Default                             |
| --------------------------- | --------------------------------------------------- | ----------------------------------- |
| `ETERNALTWIN_URL`           | URL of Eternaltwin (OAuth login)                    | `https://eternaltwin.com/`          |
| `ETERNALTWIN_CLIENT_ID`     | OAuth client id of the site on Eternaltwin          |                                     |
| `ETERNALTWIN_CLIENT_SECRET` | OAuth client secret                                 |                                     |
| `DISCORD_WEBHOOK`           | Webhook url for error reporting                     |                                     |
| `DISCORD_SCORE`             | Webhook url for daily score recap                   |                                     |
| `DISCORD_ALERT_QUEUE`       | Queue of the Discord messages                       | `default`                           |

### Build

Read by `npm run build` / `make compile-games`, not by Laravel.

| Variable      | Description                                                                              | Default |
| ------------- | ---------------------------------------------------------------------------------------- | ------- |
| `GAME_BUILDS` | `off`: the build does not archive the previous version of the game bundles               | (on)    |

You can generate keys with :

```bash
openssl genrsa -out keypair.pem
openssl rsa -in keypair.pem -pubout -out public.pem
```

## Project commands

> [!NOTE]
> All the below commands are meant to be ran on docker, with :
>
> `docker exec -u dev -it kadokadeo_app php artisan`
>
> Example: `docker exec -u dev -it kadokadeo_app php artisan migrate`

| Command                                          | Description                                                                                                                                                          | Ran in CRON                                                    |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| `migrate`                                        | Synchronises the database                                                                                                                                            | ❌                                                             |
| `kado:prepare-new-period`                        | Close current period and begin a new one.                                                                                                                            | ✅ Every hour: closes a period once it is over, gives again a reward that failed (`PeriodClosure`) |
| `kado:reset-daily-games`                         | Resets the daily games for every user to the configured value (« Paramètres > Site »)                                                                                 | ✅ Everyday at 00:00                                           |
| `kado:prepare-daily-game`                        | Picks the daily game of today (a random active game, its seed and contract). Does nothing if it already exists                                                       | ✅ Everyday at 00:00                                           |
| `kado:game-builds:keep`                          | Lists the game versions still used by replays in `storage/app/game-builds/keep.json`: the next build removes the others (see « Paramètres > Site »)              | ✅ Everyday at 00:00                                           |
| `model:prune --model="App\Models\ReplayVerification" --model="App\Models\UserNotification"` | Removes the replay verifications that went well after 30 days, the notifications of the players two months after their last change | ✅ Everyday at 00:00 |
| `kado:clans:expire-missions`                     | Fails the clan missions not finished in time: their members are told a new mission is available (it is made when one of them opens the missions) | ✅ Every 5 minutes |
| `kado:achievements:catch-up --since=`             | Counts for the achievements the finished runs that gave them nothing (a rule failed, the error was reported). `--since=` is required: older runs were not counted either and would pay their rewards. Option: `--dry-run` | ❌                                                             |
| `kado:achievements:fill-site`                    | Fills the achievements of the site from the stars and the promotions of the players, and pays their levels without a notification. Refused while the achievements are off; run again, it only adds what is missing. Option: `--dry-run` | ❌ (see « Site achievements »)                                 |
| `kado:achievements:remove-common`                | ⚠️ Deletes the old « stars » and « paradise_league » achievements of each game and the progress of the players. Refused while a player is not filled, or when one of their levels has a reward or a skin (listed). Option: `--dry-run` | ❌ (see « Site achievements »)                                 |
| `kado:etwin:publish-catalog`                     | Publishes the catalogue of the achievements to Eternaltwin when it changed (« Succès > Eternaltwin », off by default). Option: `--force` sends it even unchanged | ✅ Every hour                                                  |
| `kado:etwin:send-progress`                       | Sends the progress of the players that changed to Eternaltwin, and erases there who lost a level or is banned (« Succès > Eternaltwin », off by default). Option: `--all` sends every player again, silently | ✅ Every minute, and `--all` everyday at 03:30                 |
| `kado:replays:analyze {game}`                    | Runs the move analyzer of a game on the replays of its runs and shows its metrics, to calibrate the thresholds (nothing is stored). Options: `--since=`, `--limit=50`, `--user=` | ❌                                                             |
| `kado:replays:compare {game}`                    | Compares the replays of a game before and after changing it: `--baseline` records the reference, then without it the same runs are played by the rebuilt bundle and a score or frame count changed fails (the database is not changed). Options: `--limit=1000`, `--parallel=4` | ❌                                                             |
| `kado:clean-old-runs`                            | Deletes for good the runs older than two months without a score                                                                                                       | ❌ (disabled in `routes/console.php`)                          |
| `kado:reset-scores {gameId?}`                    | ⚠️ Soft-deletes the runs of every game, or of one game, and erases their replays                                                                                                | ❌                                                             |
| `kado:worker`                                    | The only worker of the production: runs `queue:work` and `reverb:start` as children and starts again the one that stops. Options: `--queue-args=`, `--reverb-args=` | ❌ (a systemd service)                                         |

The schedule is defined in [`routes/console.php`](routes/console.php) and run by the cron of the app container ([`docker/app/conf/crontab`](docker/app/conf/crontab): `artisan schedule:run` every minute). Times are in UTC.

### Site achievements

They replace the « stars » and « paradise_league » achievements of each game, which the migration hides. Once, in this order:

1. Deploy and run `migrate`.
2. Admin, « Succès > Paramètres »: « Mettre à jour les succès » (or `db:seed --class=AchievementsSeeder --force`) creates the four achievements of the site. The seeder never creates the old ones again.
3. Turn the achievements on (« Succès > Paramètres ») when they are off: nothing is filled nor paid before.
4. `php artisan kado:achievements:fill-site --dry-run`, then without the option.
5. `php artisan kado:achievements:remove-common --dry-run`, then without the option. It refuses by itself when step 4 is not complete.

« Réinitialiser ligues et points Kado » deletes the promotions the fill reads: run the fill before it. Run the fill again when the achievements have been off for a while: the stars won meanwhile are counted then.

## Installing / Updating games

To update/compile every game (resources/hx):

```
make compile-games
```

## Installing with Docker

### Install the project

Everything in one copy/paste :

```bash
git clone git@gitlab.com:eternaltwin/kadokadeo/kadokadeo.git
cd kadokadeo
git checkout main
make
```

If everything goes well you should be able to access to :

- KadoKadéo on http://kadokadeo.localhost/
- Eternaltwin on http://localhost:50320

> [!WARNING]  
> When logging in for the first time, you should create a local EternalTwin account.
> But the redirect URL is something like http://kadokadeo-eternaltwin:50320/....
> You need to manually replace by http://localhost:50320/...

## Some useful commands

- `make docker-watch` : Start the project with logs
- `make docker-start` : Start the project in the background
- `make bash-app` : Enter the application container to run `composer` or `php` commands
- `make reset-database` : Reset the database
- `make sync-database` : Update the database with the migrations

Please see more commands in the [`Makefile`](Makefile) or the [`composer.json`](composer.json#L56-L66) file.

## Porting a game

Some useful documents are located in `.opencode/skills` folder, depending or what you are trying to achieve.
Please read them.
