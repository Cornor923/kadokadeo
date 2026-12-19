<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RunResource;
use App\Http\Resources\UserLightResource;
use App\Models\Game;
use App\Models\Period;
use App\Models\User;
use App\Services\DailyRankingService;
use App\Services\GameService;
use App\Services\LeagueService;
use App\Services\PoidsPlumeService;
use App\Services\Rankings;
use App\Services\SkinService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class GameScoreController extends Controller implements HasMiddleware
{
    private const COMPETITION_PER_PAGE = 50;

    public static function middleware()
    {
        return [
            new Middleware('auth:sanctum', only: ['index', 'show', 'daily', 'dailyScores', 'dailyStandings', 'siteRecords', 'userRecords', 'userPeriodRecords', 'competition', 'poidsPlumes']),
        ];
    }

    public function index(Game $game, Rankings $rankings, LeagueService $leagueService)
    {
        $currentPeriod = Period::current()->first();
        $league = $currentPeriod ? $leagueService->leagueFor(Auth::user(), $currentPeriod, [$game])[$game->id] : null;
        $scores = $rankings->leaderboard($game, $currentPeriod?->id, $league?->id)->take(10)->get();
        $personalBest = $rankings->bestRun($game, Auth::id());
        $personalBestForPeriod = $rankings->bestRun($game, Auth::id(), $currentPeriod?->id);
        $worldsBest = $rankings->bestRun($game, null);
        // without the promoted players (the arrows of the game list and of the profiles)
        $leaguesScores = $currentPeriod
            ? $rankings->promotions($game, $currentPeriod->id)->map(fn (array $leagueScore) => Arr::except($leagueScore, 'promoted'))
            : collect();
        // nobody played in the league yet: any score with the stars is enough
        if ($league && !$leaguesScores->has($league->id) && $rankings->leagueOpenAlone($game, $currentPeriod->id, $league)) {
            $leaguesScores = $leaguesScores->put($league->id, ['required_score' => null, 'active_players_count' => 0, 'promotion_slots' => 1]);
        }

        return response()->json([
            'scores' => RunResource::collection($scores),
            'worlds_best' => $worldsBest ? RunResource::make($worldsBest) : null,
            'personal_best' => $personalBest ? RunResource::make($personalBest) : null,
            'personal_best_for_period' => $personalBestForPeriod ? RunResource::make($personalBestForPeriod) : null,
            'league' => $league,
            'leagues_scores' => $leaguesScores,
        ]);
    }

    public function siteRecords(Rankings $rankings)
    {
        $games = Game::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $bestRuns = $rankings->recordsByGame($games);
        $records = $games->map(function (Game $game) use ($bestRuns) {
            $bestRun = $bestRuns->get($game->id);

            return [
                'game' => [
                    'id' => $game->id,
                    'name' => $game->name,
                ],
                'record' => $bestRun?->score,
                'run_id' => $bestRun?->id,
                'has_replay' => $bestRun?->has_replay ?? false,
                'user' => $bestRun?->user ? UserLightResource::make($bestRun->user) : null,
            ];
        });

        return response()->json($records);
    }

    // the records of a player (the stats of their profile): by active game, their best score, the one of the current
    // period and their league in it
    public function userRecords(User $user, Rankings $rankings, LeagueService $leagueService)
    {
        $currentPeriod = Period::current()->first();
        $games = Game::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $scores = $rankings->bestScoresByGame($games, $user->id, $currentPeriod?->id);
        $leagues = $currentPeriod ? $leagueService->leagueFor($user, $currentPeriod, $games->all()) : [];
        $records = $games->map(fn (Game $game) => [
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
                'stars' => $game->stars,
            ],
            'score' => $scores[$game->id]['score'] ?? null,
            'current_score' => $currentPeriod === null ? null : ($scores[$game->id]['current_score'] ?? null),
            'league' => $currentPeriod === null ? null : $leagues[$game->id],
        ]);

        return response()->json($records);
    }

    public function userPeriodRecords(Game $game, Rankings $rankings)
    {
        $scoresByPeriod = $rankings->bestScoresByPeriod($game, Auth::id());
        $periods = Period::query()
            ->orderBy('id')
            ->get(['id'])
            ->map(fn (Period $period) => [
                'id' => $period->id,
                'score' => $scoresByPeriod->get($period->id),
            ]);

        return response()->json([
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
            ],
            'periods' => $periods,
        ]);
    }

    // the ranking V1 of a period, COMPETITION_PER_PAGE players a page, and the line of the player wherever they are
    public function competition(Request $request, Rankings $rankings, SkinService $skins)
    {
        $request->validate([
            'period' => 'sometimes|required|integer|exists:periods,id',
            'page' => 'sometimes|required|integer|min:1',
        ]);
        $currentPeriod = Period::current()->first();
        $selectedPeriod = $request->has('period')
            ? Period::findOrFail($request->integer('period'))
            : $currentPeriod;

        // every player is ranked to know the rank of each one: the ranking is kept a minute (an hour for a closed period)
        $periodId = $selectedPeriod?->id;
        $ranking = Cache::remember(
            'competition:'.($periodId ?? 'none'),
            $periodId !== null && $periodId === $currentPeriod?->id ? 60 : 3600,
            fn () => $rankings->leaderboardV1($periodId)->all(),
        );

        $total = count($ranking);
        $lastPage = max(1, (int) ceil($total / self::COMPETITION_PER_PAGE));
        $page = min($request->integer('page', 1), $lastPage);
        $etwinId = $request->user()->etwin_id;

        $me = collect($ranking)->first(fn (array $player) => $player['user']['etwin_id'] === $etwinId);

        // (the skins are out of the cache: they change without the scores)
        return response()->json([
            'data' => $skins->dress(array_slice($ranking, ($page - 1) * self::COMPETITION_PER_PAGE, self::COMPETITION_PER_PAGE)),
            'meta' => ['current_page' => $page, 'last_page' => $lastPage, 'per_page' => self::COMPETITION_PER_PAGE, 'total' => $total],
            'me' => $me ? $skins->dress([$me])[0] : null,
        ]);
    }

    public function poidsPlumes(Request $request, PoidsPlumeService $poidsPlumeService)
    {
        $request->validate([
            'period' => 'sometimes|required|integer|exists:periods,id',
        ]);
        $selectedPeriod = $request->has('period')
            ? Period::findOrFail($request->integer('period'))
            : Period::current()->first();

        return response()->json($poidsPlumeService->getLeaderboardForPeriod($selectedPeriod));
    }

    public function search(Request $request, Game $game, Rankings $rankings)
    {
        Gate::authorize('view', $game);
        $data = $request->validate([
            'period' => 'sometimes|required|integer|min:1|max_digits:6|exists:periods,id',
            'league' => 'sometimes|required|integer|min:1|exists:leagues,id',
        ]);
        $scores = $rankings->leaderboard($game, data_get($data, 'period'), data_get($data, 'league'))->paginate(50);

        return RunResource::collection($scores);
    }

    public function dailyScores(Request $request, GameService $gameService, Rankings $rankings)
    {
        $dailyGame = $gameService->getDailyGame();
        Gate::authorize('view', $dailyGame?->game);

        $dailyGameRuns = $rankings->dailyLeaderboard($dailyGame);
        $myPosition = $rankings->dailyPosition($dailyGame->id, Auth::id());

        return RunResource::collection($dailyGameRuns)
            ->additional([
                'position' => $myPosition,
            ]);
    }

    // the ranking of the daily game over the current period, today's game included (nothing during the close of a period)
    public function dailyStandings(DailyRankingService $dailyRankingService)
    {
        return ['data' => $dailyRankingService->currentStandings()];
    }
}
