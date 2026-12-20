{{-- the contracts that the settings of the form give on a game, drawn again in the browser at each key typed
     (App\Filament\Pages\ManageDailyContractSettings). The formulas are those of App\Services\DailyContract: change both. --}}
@php
    $ticks = [0, 1, 2, 3, 4];
    $probabilityColor = '#257de0';
    $pointsColor = '#e76624';
@endphp
{{-- wire:ignore: a save would take away what Alpine wrote in the chart --}}
<div
    wire:ignore
    x-data="{
        games: @js($games),
        gameIndex: 0,
        // the last settings that can be drawn: a field emptied to type another value keeps the curves
        shown: { lambda: 2, exponent: 2.2, min: 1, max: 500 },
        valid: true,
        plot: { left: 60, right: 690, top: 46, bottom: 290 },

        init() {
            Alpine.effect(() => {
                const typed = {
                    lambda: this.typed('daily_contract_lambda'),
                    exponent: this.typed('daily_contract_kado_exponent'),
                    min: this.typed('daily_contract_kado_min'),
                    max: this.typed('daily_contract_kado_max'),
                }
                this.valid = typed.lambda >= 0.01 && typed.exponent >= 0.01 && typed.min >= 1 && typed.max >= typed.min
                    && Number.isInteger(typed.min) && Number.isInteger(typed.max)
                if (this.valid) {
                    this.shown = typed
                }
            })
        },
        typed(name) {
            const value = String(this.$wire.data[name] ?? '').trim().replace(',', '.')
            return value === '' ? NaN : Number(value)
        },

        get game() { return this.games[this.gameIndex] },
        get hasScore1500() { return this.game.score1500 > this.game.stars[2] },
        get top() { return this.hasScore1500 ? 4 : 3 },
        score(d) {
            const [, orange, red] = this.game.stars
            return d <= 3 ? orange + (red - orange) * (d - 2) : red + (this.game.score1500 - red) * (d - 3)
        },
        probability(d) { return Math.exp(-this.shown.lambda * (d - 2)) },
        // the share of the contracts at least as hard
        shareAbove(d) {
            const end = this.probability(this.top)
            return (this.probability(d) - end) / (1 - end)
        },
        points(d) {
            const points = Math.round(this.shown.max ** (((d - 2) / 2) ** this.shown.exponent))
            return Math.min(this.shown.max, Math.max(this.shown.min, points))
        },

        x(score) {
            const from = this.score(2)
            return this.plot.left + (this.plot.right - this.plot.left) * (score - from) / Math.max(1, this.score(this.top) - from)
        },
        y(share) { return this.plot.bottom - (this.plot.bottom - this.plot.top) * share },
        path(share) {
            return Array.from({ length: 201 }, (_, i) => 2 + (this.top - 2) * i / 200)
                .map((d, i) => (i ? 'L' : 'M') + this.x(this.score(d)).toFixed(1) + ' ' + this.y(share(d)).toFixed(1))
                .join('')
        },
        tickScore(tick) { return this.score(2) + (this.score(this.top) - this.score(2)) * tick / 4 },
        integer(value) { return Math.round(value).toLocaleString('fr-FR') },
        percent(value) { return (value * 100).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' %' },
    }"
    style="display: grid; gap: .75rem; max-width: 56rem; font-size: .875rem"
>
    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem">
        <p style="font-weight: 600">Aperçu des contrats, avant d'enregistrer</p>
        <label style="display: flex; align-items: center; gap: .5rem">
            Jeu
            <x-filament::input.wrapper>
                <x-filament::input.select x-model.number="gameIndex">
                    @foreach ($games as $index => $game)
                        <option value="{{ $index }}">{{ $game['name'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
    </div>

    <p x-show="! valid" x-cloak role="status" style="font-weight: 600">
        Réglages incomplets ou refusés : l'aperçu garde les dernières valeurs valides.
    </p>

    <div style="display: flex; flex-wrap: wrap; gap: .25rem 1.5rem">
        <span><span style="display: inline-block; width: 1.25rem; height: 3px; vertical-align: middle; background: {{ $probabilityColor }}"></span> Probabilité relative (axe de gauche)</span>
        <span><span style="display: inline-block; width: 1.25rem; height: 3px; vertical-align: middle; background: {{ $pointsColor }}"></span> Points Kado (axe de droite)</span>
    </div>

    <div style="overflow-x: auto">
        <svg viewBox="0 0 760 340" role="img" aria-label="Probabilité et points Kado d'un contrat selon son score" style="width: 100%; min-width: 34rem; height: auto" fill="currentColor" font-size="12">
            @foreach ($ticks as $tick)
                <line x1="60" x2="690" x-bind:y1="y({{ $tick / 4 }})" x-bind:y2="y({{ $tick / 4 }})" stroke="currentColor" stroke-opacity=".15" />
                <text x="52" x-bind:y="y({{ $tick / 4 }}) + 4" text-anchor="end" opacity=".75">{{ $tick * 25 }} %</text>
                <text x="698" x-bind:y="y({{ $tick / 4 }}) + 4" opacity=".75" x-text="(shown.max * {{ $tick / 4 }}).toLocaleString('fr-FR', { maximumFractionDigits: 1 })"></text>
                <text x-bind:x="x(tickScore({{ $tick }}))" y="310" text-anchor="middle" opacity=".75" x-text="integer(tickScore({{ $tick }}))"></text>
            @endforeach
            <text x="375" y="332" text-anchor="middle" opacity=".75">Score du contrat</text>

            {{-- the red one a line lower: it can be close to the orange one --}}
            @foreach ([['Orange', '2', 16], ['Rouge', '3', 34], ['R+100 %', '4', 16]] as [$label, $difficulty, $labelY])
                <g x-show="top >= {{ $difficulty }}">
                    <line x-bind:x1="x(score({{ $difficulty }}))" x-bind:x2="x(score({{ $difficulty }}))" y1="{{ $labelY + 5 }}" y2="290" stroke="currentColor" stroke-opacity=".6" stroke-dasharray="5 4" />
                    <text x-bind:x="x(score({{ $difficulty }}))" y="{{ $labelY }}" text-anchor="middle" font-weight="600">{{ $label }}</text>
                </g>
            @endforeach

            <path x-bind:d="path((d) => probability(d))" fill="none" stroke="{{ $probabilityColor }}" stroke-width="2.5" stroke-linejoin="round" />
            <path x-bind:d="path((d) => points(d) / shown.max)" fill="none" stroke="{{ $pointsColor }}" stroke-width="2.5" stroke-linejoin="round" />
        </svg>
    </div>

    <table style="width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums">
        <thead>
            <tr style="text-align: left; border-bottom: 1px solid rgba(127, 127, 127, .3)">
                <th style="padding: .25rem .5rem">Difficulté</th>
                <th style="padding: .25rem .5rem">Score</th>
                <th style="padding: .25rem .5rem">Points Kado</th>
                <th style="padding: .25rem .5rem">Contrats au moins aussi difficiles</th>
            </tr>
        </thead>
        <tbody>
            @foreach (['Orange' => '2', 'Orange +50 %' => '2.5', 'Rouge' => '3', 'R+50 %' => '3.5', 'R+100 %' => '4'] as $label => $difficulty)
                <tr x-show="top >= {{ $difficulty }}" style="border-bottom: 1px solid rgba(127, 127, 127, .15)">
                    <td style="padding: .25rem .5rem">{{ $label }}</td>
                    <td style="padding: .25rem .5rem" x-text="integer(score({{ $difficulty }}))"></td>
                    <td style="padding: .25rem .5rem" x-text="integer(points({{ $difficulty }}))"></td>
                    <td style="padding: .25rem .5rem" x-text="percent(shareAbove({{ $difficulty }}))"></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="opacity: .75">
        Sur <span x-text="game.name" style="font-weight: 600"></span>. La probabilité est relative à celle de l'étoile orange (100 %).
        « R+100 % » est le « Score 1500 » du jeu.
        <span x-show="! hasScore1500">Ce jeu n'en a pas : ses contrats s'arrêtent à l'étoile rouge.</span>
    </p>
</div>
