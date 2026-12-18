<x-filament-widgets::widget>
    <x-filament::section>
        <x-filament::button color="danger" icon="heroicon-o-trash" wire:click="resetScores" wire:confirm="Toutes les parties et tous les scores seront supprimés. Continuer ?" wire:loading.attr="disabled"
            wire:target="resetScores">
            Réinitialiser scores / parties
        </x-filament::button>
        <x-filament::button color="danger" icon="heroicon-o-arrow-uturn-left" wire:click="resetLeaguesAndPoints" wire:loading.attr="disabled" wire:target="resetLeaguesAndPoints"
            wire:confirm="Tous les joueurs repartent en ligue débutant, sur tous les jeux, y compris pour les parties déjà jouées pendant la période en cours. Les ligues et les promotions des périodes passées sont supprimées. Tous les soldes de points Kado repassent à 0 (les négatifs aussi) et leur historique est supprimé. Les succès, les thèmes achetés, les parties, les étoiles et les scores ne changent pas. Continuer ?">
            Réinitialiser ligues et points Kado
        </x-filament::button>
        <x-filament::button color="info" icon="heroicon-o-plus" wire:click="prepareNewPeriod" wire:loading.attr="disabled" wire:target="prepareNewPeriod">
            Préparer une nouvelle période
        </x-filament::button>
        <x-filament::button color="info" icon="heroicon-o-arrow-path" wire:click="syncAchievements" wire:loading.attr="disabled" wire:target="syncAchievements">
            Mettre à jour les succès
        </x-filament::button>
        <x-filament::button color="danger" icon="heroicon-o-trash" wire:click="deleteAchievements" wire:loading.attr="disabled" wire:target="deleteAchievements"
            wire:confirm="Tous les succès et toute la progression des joueurs seront supprimés, puis les succès recréés à zéro : les récompenses déjà payées seront payées une seconde fois. Pour mettre à jour les succès, utilisez « Mettre à jour les succès ». Continuer ?">
            Supprimer et recréer les succès
        </x-filament::button>
    </x-filament::section>
</x-filament-widgets::widget>
