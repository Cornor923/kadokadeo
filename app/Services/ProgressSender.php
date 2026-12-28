<?php

namespace App\Services;

use App\Enums\EtwinProgressStatus;
use App\Enums\ProgressResult;
use App\Exceptions\ProgressSendingStopped;
use App\Models\Achievement;
use App\Models\EtwinCatalogState;
use App\Models\EtwinPlayerProgress;
use App\Models\EtwinProgressState;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Settings\EternaltwinSettings;
use App\Settings\SiteSettings;
use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends the progress of the players in the achievements to Eternaltwin, which unlocks the levels on their profile
 * (kado:etwin:send-progress, every minute). Nothing is told by the runs nor by the admin: a pass compares what Eternaltwin may
 * hold (EtwinPlayerProgress) with the progress of now, so that what a pass could not do is left to the next one.
 *
 * Eternaltwin keeps a level once unlocked: a player who lost one, or is banned, is erased there, then sent again unless banned.
 * The levels are told to the player and to their friends, except the ones of a past sent at once (first import, new
 * achievements, player erased or unknown until now...).
 */
class ProgressSender
{
    // the limit of Eternaltwin for a call
    private const MAX_PLAYERS = 100;

    // longer than a call: renewed before each one
    private const LOCK_SECONDS = 300;

    // the nightly pass waits for the one of the minute
    private const LOCK_WAIT_SECONDS = 600;

    // a progress is dated before its transaction ends: the ones of the last pass are read again
    private const OVERLAP_MINUTES = 5;

    // what was not sent for that long is the past
    private const BACKLOG_HOURS = 24;

    private ?Lock $lock = null;

    /** @var array<int, string> the key at Eternaltwin of each achievement */
    private array $keys = [];

    /** @var array<string, list<int>> the targets of the levels of each key */
    private array $targets = [];

    /** @var array<string, int> */
    private array $accepted = [];

    private int $sentCount = 0;

    private int $unknownCount = 0;

    private int $erasedCount = 0;

    /** @var ?array{error: string, details: list<string>} the first call refused */
    private ?array $refusal = null;

    public function __construct(
        private readonly CatalogPublisher $catalog,
        private readonly EtwinActivityApi $api,
        private readonly EternaltwinSettings $settings,
        private readonly SiteSettings $siteSettings,
    ) {}

    /** @param  bool  $everyone  send the players Eternaltwin already has again, to repair what it missed */
    public function send(bool $everyone = false): ProgressResult
    {
        if (!$this->settings->progress_enabled) {
            return ProgressResult::DISABLED;
        }
        $this->lock = $this->lock();
        try {
            if (!$this->lock->get() && (!$everyone || !$this->lock->block(self::LOCK_WAIT_SECONDS))) {
                return ProgressResult::BUSY;
            }
        } catch (LockTimeoutException) {
            return ProgressResult::BUSY;
        }
        try {
            return $this->pass($everyone);
        } finally {
            $this->lock->release();
        }
    }

    // held by a pass, and by what must not run meanwhile
    public function lock(int $seconds = self::LOCK_SECONDS): Lock
    {
        $lock = Cache::lock('kado:etwin:send-progress', $seconds);
        assert($lock instanceof Lock);

        return $lock;
    }

    // before kado:achievements:fill-site, which holds lock(): the levels of years of history are not told at once
    public function importSiteAgain(): void
    {
        $state = EtwinProgressState::current();
        $state->imported_keys = array_values(array_filter($state->imported_keys ?? [], fn (string $key) => !str_starts_with($key, 'site.')));
        $state->save();
    }

    private function pass(bool $everyone): ProgressResult
    {
        $state = EtwinProgressState::current();
        $startedAt = now();
        if (!$this->siteSettings->achievements_enabled) {
            return $this->finish($state, ProgressResult::ACHIEVEMENTS_DISABLED);
        }
        // (read before the keys: a catalogue accepted meanwhile is seen at the next pass)
        $catalogAcceptedAt = EtwinCatalogState::current()->accepted_at;
        $accepted = $this->catalog->acceptedKeys();
        if ($accepted === []) {
            return $this->finish($state, ProgressResult::NO_CATALOG);
        }

        if ($state->channel !== $this->api->channel()) {
            // another Eternaltwin holds nothing yet
            EtwinPlayerProgress::query()->delete();
            $state->fill(['channel' => $this->api->channel(), 'imported_keys' => [], 'read_until' => null]);
        }
        if ($state->catalog_accepted_at?->getTimestamp() !== $catalogAcceptedAt?->getTimestamp()) {
            EtwinPlayerProgress::query()->where('status', EtwinProgressStatus::REFUSED)->update(['status' => EtwinProgressStatus::PENDING]);
            $state->catalog_accepted_at = $catalogAcceptedAt;
        }
        $state->save();
        $this->readAchievements($accepted);

        try {
            // (an achievement out of the catalogue is new again when it is back)
            $imported = array_values(array_intersect($accepted, $state->imported_keys ?? []));
            $isBacklog = $state->read_until === null || $state->read_until->lt($startedAt->copy()->subHours(self::BACKLOG_HOURS));
            if (!$isBacklog) {
                $this->sendPlayers($this->changedPlayers($state->read_until->copy()->subMinutes(self::OVERLAP_MINUTES)), $imported, silent: false);
                $state->fill(['imported_keys' => $imported, 'read_until' => $startedAt]);
            }
            if ($everyone || $isBacklog || count($imported) < count($accepted)) {
                $this->sendPlayers(User::query()->orderBy('id')->pluck('id'), $accepted, silent: true, evenUnchanged: $everyone);
                $state->fill(['imported_keys' => $accepted, 'read_until' => $startedAt]);
            }
        } catch (ProgressSendingStopped $e) {
            if ($e->result === ProgressResult::UNREACHABLE && $state->result !== $e->result) {
                report($e);
            }

            return $this->finish($state, $e->result, $e->getMessage(), $e->details);
        }
        if ($everyone) {
            $state->all_sent_at = now();
        }
        if ($this->refusal !== null) {
            return $this->finish($state, ProgressResult::REFUSED, $this->refusal['error'], $this->refusal['details']);
        }

        return $this->finish($state, $this->hasSent() ? ProgressResult::SENT : ProgressResult::UNCHANGED);
    }

    /** @param  list<string>  $accepted */
    private function readAchievements(array $accepted): void
    {
        $this->accepted = array_flip($accepted);
        // all of them: a level may be lost in a closed game too
        foreach (Achievement::query()->with(['game', 'levels'])->get() as $achievement) {
            $key = AchievementCatalog::statKey($achievement);
            $this->keys[$achievement->id] = $key;
            $this->targets[$key] = array_map(intval(...), $achievement->levels->pluck('target')->all());
        }
    }

    /**
     * The players whose progress changed, and the ones a pass left unfinished, banned or unbanned since. A progress deleted is
     * only seen by the nightly pass.
     *
     * @return Collection<int, int>
     */
    private function changedPlayers(Carbon $since): Collection
    {
        $unfinished = EtwinPlayerProgress::query()
            ->join('users', 'users.id', '=', 'etwin_player_progress.user_id')
            ->where(fn ($query) => $query
                ->whereIn('status', [EtwinProgressStatus::PENDING, EtwinProgressStatus::TO_ERASE])
                ->orWhere(fn ($query) => $query->where('status', EtwinProgressStatus::ERASED)->whereNull('banned_at'))
                ->orWhere(fn ($query) => $query->where('status', '!=', EtwinProgressStatus::ERASED)->whereNotNull('banned_at')))
            ->pluck('user_id');

        return UserAchievementProgress::query()
            ->where('updated_at', '>=', $since)
            ->where('scope_key', 'lifetime')
            ->distinct()
            ->pluck('user_id')
            ->merge($unfinished)
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * @param  Collection<int, int>  $userIds
     * @param  list<string>  $keys  the achievements to send
     */
    private function sendPlayers(Collection $userIds, array $keys, bool $silent, bool $evenUnchanged = false): void
    {
        foreach ($userIds->chunk(self::MAX_PLAYERS) as $chunk) {
            $this->sendChunk(array_values($chunk->all()), array_flip($keys), $silent, $evenUnchanged);
        }
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, int>  $keys
     */
    private function sendChunk(array $userIds, array $keys, bool $silent, bool $evenUnchanged): void
    {
        $users = User::query()->whereKey($userIds)->orderBy('id')->get(['id', 'etwin_id', 'banned_at'])->filter(fn (User $user) => Str::isUuid($user->etwin_id));
        $rows = EtwinPlayerProgress::query()->whereKey($userIds)->get()->keyBy('user_id');
        $values = $this->valuesOf($userIds);

        $toErase = [];
        $toSend = [];
        foreach ($users as $user) {
            $row = $rows->get($user->id);
            $isSent = $row !== null && $row->status !== EtwinProgressStatus::ERASED;
            if ($isSent && ($user->isBanned() || $row->status === EtwinProgressStatus::TO_ERASE || $this->hasLostLevel($row->stats, $values[$user->id] ?? []))) {
                $row->status = EtwinProgressStatus::TO_ERASE;
                $toErase[$user->etwin_id] = $row;
            }
            if (!$user->isBanned()) {
                $toSend[$user->etwin_id] = $row ?? new EtwinPlayerProgress(['user_id' => $user->id, 'status' => EtwinProgressStatus::PENDING, 'stats' => [], 'is_silent' => false]);
            } elseif ($row === null) {
                // (once unbanned, sent like the others who are)
                $this->save([new EtwinPlayerProgress(['user_id' => $user->id, 'status' => EtwinProgressStatus::ERASED, 'stats' => [], 'is_silent' => true])]);
            }
        }
        $this->erase($toErase);

        $batches = [];
        foreach ($toSend as $etwinId => $row) {
            $stats = $this->statsToSend($row, $values[$row->user_id] ?? [], $keys);
            if ($stats === []) {
                // nothing left of a player erased: their next level is a new one
                if ($row->exists && in_array($row->status, [EtwinProgressStatus::PENDING, EtwinProgressStatus::ERASED], true)) {
                    $this->save([$row->fill(['status' => EtwinProgressStatus::ACCEPTED, 'is_silent' => false])]);
                }

                continue;
            }
            if (array_diff_assoc($stats, $row->stats) !== [] || in_array($row->status, [EtwinProgressStatus::PENDING, EtwinProgressStatus::ERASED], true)) {
                $row->fill(['status' => EtwinProgressStatus::PENDING, 'stats' => [...$row->stats, ...$stats], 'is_silent' => $row->is_silent || $silent]);
                $batches[$row->is_silent][$etwinId] = [$row, $stats];
            } elseif ($evenUnchanged) {
                $batches[true][$etwinId] = [$row, $stats];
            }
        }
        foreach ($batches as $isSilent => $batch) {
            $this->post($batch, (bool) $isSilent);
        }
    }

    /**
     * The progress of these players in all the achievements.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, int>>
     */
    private function valuesOf(array $userIds): array
    {
        $values = [];
        $progresses = UserAchievementProgress::query()->toBase()
            ->whereIn('user_id', $userIds)
            ->where('scope_key', 'lifetime')
            ->get(['user_id', 'achievement_id', 'current_value']);
        foreach ($progresses as $progress) {
            if (isset($this->keys[$progress->achievement_id])) {
                $values[$progress->user_id][$this->keys[$progress->achievement_id]] = max(0, (int) $progress->current_value);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, int>  $sent
     * @param  array<string, int>  $values
     */
    private function hasLostLevel(array $sent, array $values): bool
    {
        foreach ($sent as $key => $value) {
            foreach ($this->targets[$key] ?? [] as $target) {
                if ($value >= $target && ($values[$key] ?? 0) < $target) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, int>  $values
     * @param  array<string, int>  $keys
     * @return array<string, int>
     */
    private function statsToSend(EtwinPlayerProgress $row, array $values, array $keys): array
    {
        $stats = [];
        // (a silent player is sent whole, new achievements included)
        foreach ($row->is_silent ? $this->accepted : $keys as $key => $_) {
            $value = $values[$key] ?? 0;
            if ($value > 0 || isset($row->stats[$key])) {
                $stats[$key] = $value;
            }
        }

        return $stats;
    }

    /** @param  array<string, EtwinPlayerProgress>  $rows  by Eternaltwin id */
    private function erase(array $rows): void
    {
        $this->save(array_values($rows));
        foreach ($rows as $etwinId => $row) {
            $response = $this->call(fn () => $this->api->deleteUser($etwinId));
            if (!$response->noContent()) {
                throw $this->stoppedBy($response);
            }
            $this->save([$row->fill(['status' => EtwinProgressStatus::ERASED, 'stats' => [], 'is_silent' => true])]);
            $this->erasedCount++;
        }
    }

    /** @param  array<string, array{EtwinPlayerProgress, non-empty-array<string, int>}>  $batch  by Eternaltwin id */
    private function post(array $batch, bool $silent): void
    {
        $rows = array_map(fn (array $player) => $player[0], $batch);
        $changed = array_filter($rows, fn (EtwinPlayerProgress $row) => $row->isDirty() || !$row->exists);
        $this->save(array_values($changed));

        $response = $this->call(fn () => $this->api->postStats(array_map(fn (array $player) => $player[1], $batch), $silent));
        // (the other calls may pass)
        if (in_array($response->status(), [413, 422], true)) {
            $this->refusal ??= ['error' => EtwinActivityApi::errorOf($response), 'details' => EtwinActivityApi::detailsOf($response)];
            $this->save(array_map(fn (EtwinPlayerProgress $row) => $row->fill(['status' => EtwinProgressStatus::REFUSED]), array_values($changed)));

            return;
        }
        $items = $response->json('items');
        if ($response->status() !== 200 || !is_array($items)) {
            throw $this->stoppedBy($response);
        }

        $statuses = array_column($items, 'status', 'user_id');
        foreach ($rows as $etwinId => $row) {
            $isKnown = ($statuses[strtolower($etwinId)] ?? null) === 'Ok';
            $row->fill(['status' => $isKnown ? EtwinProgressStatus::ACCEPTED : EtwinProgressStatus::UNKNOWN, 'is_silent' => !$isKnown]);
            $isKnown ? $this->sentCount++ : $this->unknownCount++;
        }
        $this->save(array_values($rows));
    }

    /** @param  Closure(): Response  $request */
    private function call(Closure $request): Response
    {
        if (!$this->lock?->refresh(self::LOCK_SECONDS)) {
            throw new ProgressSendingStopped(ProgressResult::BUSY);
        }
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new ProgressSendingStopped(ProgressResult::UNREACHABLE, $e->getMessage());
        }
        if ($response->serverError()) {
            throw new ProgressSendingStopped(ProgressResult::UNREACHABLE, EtwinActivityApi::errorOf($response));
        }

        return $response;
    }

    // refused whoever the player is: the secret, the address...
    private function stoppedBy(Response $response): ProgressSendingStopped
    {
        return new ProgressSendingStopped(ProgressResult::REFUSED, EtwinActivityApi::errorOf($response), EtwinActivityApi::detailsOf($response));
    }

    /** @param  list<EtwinPlayerProgress>  $rows */
    private function save(array $rows): void
    {
        $changed = array_filter($rows, fn (EtwinPlayerProgress $row) => $row->isDirty() || !$row->exists);
        if ($changed === []) {
            return;
        }
        EtwinPlayerProgress::query()->upsert(array_map(fn (EtwinPlayerProgress $row) => $row->getAttributes(), array_values($changed)), ['user_id'], ['status', 'stats', 'is_silent']);
        foreach ($changed as $row) {
            $row->exists = true;
            $row->syncOriginal();
        }
    }

    private function hasSent(): bool
    {
        return $this->sentCount + $this->unknownCount + $this->erasedCount > 0;
    }

    /** @param  list<string>  $details */
    private function finish(EtwinProgressState $state, ProgressResult $result, ?string $error = null, array $details = []): ProgressResult
    {
        // (UNREACHABLE is reported where it happens; the same refusal is told once, not at each pass)
        if ($result === ProgressResult::REFUSED && $state->result !== $result) {
            Log::warning('The progress of the players was refused by Eternaltwin', ['error' => $error, 'details' => $details]);
        }
        $state->fill(['attempted_at' => now(), 'result' => $result]);
        if ($this->hasSent()) {
            $state->fill(['sent_at' => now(), 'sent_count' => $this->sentCount, 'unknown_count' => $this->unknownCount, 'erased_count' => $this->erasedCount]);
        }
        if ($result->isFailure()) {
            $state->fill(['failed_at' => now(), 'error' => Str::limit((string) $error, 1000), 'details' => $details]);
        } elseif (in_array($result, [ProgressResult::SENT, ProgressResult::UNCHANGED], true)
            && !EtwinPlayerProgress::query()->where('status', EtwinProgressStatus::REFUSED)->exists()) {
            $state->fill(['failed_at' => null, 'error' => null, 'details' => null]);
        }
        $state->save();

        return $result;
    }
}
