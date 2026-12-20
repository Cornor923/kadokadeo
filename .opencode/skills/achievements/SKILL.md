---
name: achievements
description: Expliquer et implementer les achievements d'un jeu KadoKadeo a partir des stats envoyees par le jeu et du Google Sheet du projet.
---

Tu travailles sur un projet Laravel + Haxe KadoKadeo.

## Objectif

Creer ou modifier les regles serveur d'achievements pour un jeu, puis ajouter les achievements correspondants dans le seeder.

Les sources Haxe des jeux sont dans `resources/hx/games/`.
Les rules serveur sont dans `app/Achievements/Rules/Games/`.
Les achievements seedes (objectifs et recompenses) sont dans `database/seeders/AchievementsSeeder.php`.
Leurs textes sont dans `resources/lang/<langue>/achievements/<game_key>.json`, lus par `App\Support\AchievementTexts`.

## Entrees attendues

La liste des succes est dans le Google Sheet du projet, lisible sans connexion et en lecture seule: https://docs.google.com/spreadsheets/d/1L0VNwws3ZDsALiZrvNQ13Gc1rjZleYc9tUAGoPc5Avc/edit

- Premier onglet: legende et etat de chaque jeu.
- Un onglet par jeu, a son nom affiche: titres par niveau, description, seuils, recompenses, regles speciales.
- Lire un onglet en CSV (le nom encode dans l'URL, par exemple `Xian-Xiang`):

```sh
curl -sSL "https://docs.google.com/spreadsheets/d/1L0VNwws3ZDsALiZrvNQ13Gc1rjZleYc9tUAGoPc5Avc/gviz/tq?tqx=out:csv&sheet=<Nom%20du%20jeu>"
```

- Colonne `Developpe ?`: `to review` et `new` sont des idees pas encore validees, a confirmer avant de les creer.
- Ignorer les lignes `Etoile` et `Ligue Paradis`: ces succes n'existent plus par jeu, les succes du site les remplacent (voir « Succes du site »).

L'utilisateur peut aussi donner directement le jeu, les variables de stats et les validations attendues.

Si une information est ambigue, manquante ou contradictoire, demander confirmation avant d'implementer. Ne pas deviner une regle metier.

## Principes importants

- Chaque jeu envoie des stats en fin de partie; les achievements ne doivent faire confiance qu'aux stats validees cote serveur.
- La rule principale du jeu doit verifier uniquement les variables demandees par l'utilisateur.
- Ne pas recalculer le score ou la coherence complete de la partie sauf demande explicite: certains scores sont trop complexes a recalculer.
- Les rules specifiques d'achievement doivent suivre les conventions existantes du dossier du jeu.
- Les textes d'un succes s'ecrivent dans les fichiers de traduction, en francais et en anglais, jamais dans le seeder ni dans la base (voir « Textes d'un succes »).
- Ne pas modifier les fichiers generes Haxe/JS pour les achievements serveur sauf si l'utilisateur demande explicitement d'ajouter de nouvelles stats cote jeu.

## Workflow recommande

1. Identifier le jeu

- Trouver le dossier Haxe: `resources/hx/games/<game>`.
- Trouver ou creer le dossier de rules: `app/Achievements/Rules/Games/<GameName>/`.
- Verifier le mapping `game_key` utilise dans `AchievementsSeeder.php` avec les exemples existants.

2. Analyser les rules existantes

- Lire la rule principale du jeu si elle existe, par exemple `KSlashRule.php`.
- Lire quelques rules specifiques du meme jeu pour respecter le style de validation et de calcul de progression.
- Lire une section proche dans `database/seeders/AchievementsSeeder.php` pour conserver le style du seeder.

3. Implementer ou modifier la rule principale

- La rule principale `<GameName>Rule` est abstraite, etend `App\Achievements\GameRule` et donne le jeu (`protected const GAME = '<game_key>';`): categorie, `supports` et garde viennent de `GameRule`.
- La fonction `validate` doit retourner `true` si les stats necessaires sont considerees valides, sinon `false`. `GameRule` l'appelle une fois par partie pour toutes les rules du jeu: une stat refusee ne fait progresser aucun succes du jeu.
- Recuperer les stats avec `data_get`, par exemple:

```php
$bads = data_get($event->stats, 'bads', []);
```

- Valider uniquement ce qui a ete specifie par l'utilisateur: types, bornes, valeurs autorisees, structure de tableaux, compteurs non negatifs, etc.
- Valider avec `App\Achievements\Stats` (`isCount`, `isCounts`, `isRows`, `isList`), pas avec `is_array` / `count`: un joueur peut envoyer n'importe quoi, et un objet de la bonne taille passe `count()` puis fait planter `$stats[0]`. `is_numeric` laisse passer des chaines et des flottants: les jeux envoient des entiers.
- Refuser les stats invalides ou inattendues quand elles concernent les variables utilisees par les achievements.
- Ne pas ajouter de validation speculative basee sur le score, la duree ou des mecanismes internes non demandes.

4. Creer les rules d'achievements

- Creer une classe par achievement dans `app/Achievements/Rules/Games/<GameName>/` si le repo suit deja ce modele pour le jeu.
- Nommer les classes selon les conventions existantes: `<GameName><AchievementName>Rule`.
- Chaque rule donne sa cle (`achievementKey()`) et sa progression (`protected function progress(GameRunCompleted $event, UserAchievementProgress $progress): AchievementRuleResult`), appelee seulement sur des stats validees: elle ne revalide pas.
- Utiliser les stats deja validees par la rule principale.
- Retourner la valeur/progression attendue selon les patterns existants du projet.
- Pour les achievements cumulatifs, suivre les exemples existants avec `AchievementProgressScope::LIFETIME` dans le seeder.
- Pour les achievements en une partie, suivre aussi les exemples existants: le scope reste souvent `LIFETIME`, mais la rule retourne une progression issue d'une seule run.
- Un nombre a atteindre en une partie (par exemple avoir 70 pierres) ne compte pas en oui/non: la progression suit la vraie valeur. Le `target` du seeder est le seuil (70, pas 1) et la rule garde le meilleur resultat: avec 59 pierres la progression passe a 59, et elle reste a 59 si la partie d'apres en donne 57.

```php
return $this->best($progress, data_get($event->stats, 'w'));
```

- Un seuil a ne pas depasser (10 bacteries ou moins) ne peut pas suivre sa valeur, puisque plus bas est mieux: il garde des paliers 1, 2, 3, comme `BacteryFewBacteriaRule`.

5. Ajouter les achievements au seeder

- Ajouter le jeu (son `game_key`) et ses succes dans la table `ACHIEVEMENTS` de `database/seeders/AchievementsSeeder.php`: un succes par cle, ses paliers dans l'ordre `[target, reward]`. Les succes du site sont dans `SITE_ACHIEVEMENTS`.

```php
'bactery' => [
    'total_stars' => [
        [10, 40],
        [100, 200],
    ],
],
```

- Le seeder se relance sur une base existante (admin, « Succès > Paramètres », bouton « Mettre à jour les succès », ou `php artisan db:seed --class=AchievementsSeeder --force`) : il ajoute ce qui manque et met à jour seuils et récompenses, sans toucher à la progression des joueurs. Il écrase donc ce qui a été modifié à la main dans l'admin : le seeder est la référence.
- Il ne supprime rien : un succès ou un palier retiré du seeder reste en base. Renommer une `key` crée un nouveau succès, la progression ne suit pas.
- Skins de pseudo: le seeder ne connait que les premiers liens (`FIRST_SKINS`), poses a la creation du palier et jamais reecrits: un admin les change ensuite (voir « Skins donnes par un palier »).
- Deux paliers d'un même succès ne peuvent pas avoir le même `target` (contrainte unique), même le temps d'un échange.

- Utiliser les targets et rewards du Sheet. Si une valeur est illisible ou incertaine, demander confirmation.

6. Ecrire les textes, en francais **et** en anglais (voir « Textes d'un succes »)

## Textes d'un succes

Les fichiers `resources/lang/<langue>/achievements/<game_key>.json` sont leur seule source: rien dans la base, rien de modifiable dans l'admin, qui les montre en francais. Les succes du site sont dans `site.json`.

```json
{
  "total_stars": {
    "name": "Étoiles amassées",
    "levels": {
      "1": { "title": "Admirateur d'astres", "description": "Amasser un total de :target étoiles." }
    }
  }
}
```

- `name` nomme le succes lui-meme (« Étoiles amassées »), pour l'admin et le catalogue Eternaltwin: les joueurs ne le voient pas sur le site. Court, sans variable, different des autres succes du jeu, avec les mots de `GLOSSARY.md` (« en une run », pas « en une partie »).
- `:target` est l'objectif du palier, ecrit selon la langue (`3.500` en francais, `3,500` en anglais). L'utiliser partout ou le nombre est l'objectif, et nulle part ailleurs: « Finir une partie en moins de 23 coups » a pour objectif 1, son 23 reste en dur (avec un point ou une virgule selon la langue s'il est grand).
- Aucune autre variable.
- Francais: partir du Sheet, en corrigeant orthographe, accents, espace avant `!` `?` `:` `;` et avant les unites (`500 m`), guillemets « ». Garder les jeux de mots, l'argot voulu et les titres en anglais tels quels.
- Anglais: a fournir avec chaque nouveau succes (un test le verifie). Orthographe britannique (colour, metres), « run » pour une partie. Adapter les jeux de mots plutot que les traduire mot a mot: « Tubu-low » pour « T'as bu l'eau », « Krusher » pour « Kasseur ». Reprendre les mots des catalogues du jeu (`resources/lang/en/games/`).
- Un texte sans traduction s'affiche en francais. Un palier sans texte s'affiche avec la cle du succes et son numero.
- Au plus 100 caracteres pour un titre, 500 pour une description (limites d'Eternaltwin).
- Cote PHP: `$level->title` et `$level->description` sont dans la langue de la requete; ailleurs, `App\Support\AchievementTexts` avec une langue.

Verifier avec `node scripts/lint-i18n.mjs`, `node --test scripts/lint-i18n.test.mjs` et `AchievementLanguageTest` (chaque succes et palier du seeder a son texte, aucun texte ne vise un palier inexistant).

## Succes du site

Un succes sans jeu (`game_id` null, categorie `GLOBAL`), qui compte les jeux differents ou le joueur a obtenu quelque chose. Il est en tete des succes du profil, et se regle dans l'admin, « Succès > Succès du site » (meme formulaire que l'onglet « Succès » d'un jeu: `App\Filament\Concerns\ManagesAchievements`).

En ajouter un:

1. Une rule dans `app/Achievements/Rules/Site/`, qui etend `App\Achievements\SiteRule` et donne `achievementKey()`, `supports()` (l'evenement qui fait avancer: fin de run, promotion) et `history()`: les lignes de la base qui disent quels jeux comptent, avec leur `game_id` (exemple: `ParadiseLeagueRule`). Une nouvelle etoile etend `StarsRule`. Un index doit commencer par `user_id`: l'historique est lu a la fin des runs.
2. Si une run trichee doit faire perdre son jeu, `losesGameWith(Run $run)`. Par defaut rien n'est repris (ligue Paradis: la promotion reste).
3. Ses paliers dans `SITE_ACHIEVEMENTS` du seeder, ses textes dans `site.json` (fr et en), ses icones `public/gfx/achievements/levels/site/<key>-<palier>.png` (70 x 70, fond transparent).
4. Le seeder, puis `php artisan kado:achievements:fill-site` pour les joueurs qui ont deja l'historique (README « Site achievements »). La commande ne parcourt que les joueurs qui ont une etoile ou une promotion: l'elargir si l'historique est ailleurs.

Les jeux comptes sont gardes dans `user_achievement_progress.state` (`{game_id: 1}`), en plus de l'historique: « Réinitialiser ligues et points Kado » l'efface sans faire perdre un palier atteint. Ne jamais recalculer la progression avec l'historique seul.

## Catalogue Eternaltwin

Les succes montres par le site (`Achievement::shown()`) sont publies chaque heure aupres d'Eternaltwin s'ils ont change: `App\Services\AchievementCatalog` (contenu), `CatalogPublisher` (envoi), page admin « Succès > Eternaltwin », eteint par defaut. Un succes y est une « stat » `<game_key>.<key>` (ou `site.<key>`, 64 caracteres au plus), un palier un « goal » identifie par son objectif.

- Ne jamais renommer une `key` publiee, ni un jeu (sa `game_key` vient de son nom): Eternaltwin y verrait un autre succes.
- Changer l'objectif d'un palier y cree un autre palier: l'ancien reste a ceux qui l'ont, sans ses points. Le faire avant la publication, ou en connaissance de cause.
- Le nom est precede du jeu (« Alchimie : Transformations »): 100 caracteres au plus en tout, dans chaque langue. `CatalogPublisherTest` verifie le vrai catalogue avec les regles d'Eternaltwin, car une seule erreur le fait refuser en entier.
- Limites: 500 succes et 2 000 paliers. La page admin previent a 90 %; au-dela, rien n'est envoye.
- Une nouvelle langue est publiee si elle est dans `AchievementCatalog::LOCALES` (les langues d'Eternaltwin).

## Progression envoyee a Eternaltwin

`App\Services\ProgressSender` envoie la progression des joueurs (`current_value`, des totaux) dans les succes du dernier catalogue accepte: chaque minute les joueurs dont une progression a change, chaque nuit tous (`kado:etwin:send-progress`, `--all`). Eteint par defaut, meme page admin. Une rule n'a rien a faire.

- Rien n'est signale par les runs: chaque passage compare la progression a `etwin_player_progress`, ce qu'Eternaltwin peut avoir (ecrit avant chaque appel). Ce qui a rate est donc refait au passage suivant.
- Chez Eternaltwin un palier debloque reste. Palier perdu (valeur envoyee au-dessus d'un objectif, valeur actuelle en dessous) ou joueur banni: ses donnees y sont effacees, puis renvoyees sans annonce s'il n'est pas banni. Une run recomptee (`correctRunStats`) qui garde le palier n'efface rien.
- Les paliers sont annonces au joueur et a ses amis, sauf un passe envoye d'un coup: premier envoi, succes nouveaux dans le catalogue, joueur efface ou inconnu jusque-la, envoi de nuit, `kado:achievements:fill-site`, plus de 24 heures sans envoi.
- Une progression modifiee sans Eloquent (`DB::table`) doit mettre `updated_at` a jour; une progression supprimee n'est vue que la nuit.

## Ajouter des stats a un jeu

Quand un succes demande une stat que le jeu n'envoie pas encore, il faut modifier le jeu sans changer son comportement: un replay doit donner exactement le meme resultat.

- Regarder d'abord ce que le jeu envoie deja: l'argument de `KadoKadeoManager.kkm.gameOver(...)`, stocke dans `runs.score_details`. Il peut suffire.
- Prendre la reference des replays **avant** de toucher au jeu (voir ci-dessous).
- N'ajouter que des compteurs qui lisent l'etat du jeu: pas de `Seed.rand()` / `Seed.random()`, pas d'ecriture dans ce que la logique lit, aucun changement d'ordre des appels. Un champ de plus sur une classe reste sans effet sur les prototypes geles.
- Ne pas renommer ce que lit un analyseur de coups (`resources/js/replay-verifier/analyzers/<game_key>.mjs`).
- Envoyer un objet a cles courtes (`{c: ..., p: ..., n: ...}`). `validate` refuse l'ancien format: une partie lancee avec l'ancien bundle ne fait simplement pas progresser les succes.
- Valider dans la rule principale les invariants certains du jeu (nombre de paires, sommes coherentes), en les confirmant sur les vraies parties.
- Une stat « la premiere fois que » s'initialise a `-1` et se teste contre `-1`: `0` est une vraie valeur (un score de 0, le niveau 0). `no_bubble` et `no_shuriken_score` ont eu ce bug, et la rule traite `-1` comme « jamais ».

## Comparer les replays avant / apres

`php artisan kado:replays:compare` rejoue les parties d'un jeu avec le bundle de `public/gamesdata`, comme le verificateur de replays du serveur (Node 22 + Chrome, dans `kadokadeo_app`). Il ne modifie pas la base.

```sh
# compiler un seul jeu: `make compile-games` utilise compile-dev.hxml, qui n'a pas tous les jeux
docker exec -u dev kadokadeo_app haxe -L pixijs -L crypto -L jsImport -cp ./resources/hx/lib -cp ./resources/hx/games -js ./resources/js/games/<game>.js <game>.Game
docker exec -u node -e GAME_BUILDS=off -w /www kadokadeo_front yarn games:bundle

# 1. AVANT le changement: compiler le code actuel, puis enregistrer la reference
docker exec kadokadeo_app php artisan kado:replays:compare <game_key> --baseline

# 2. modifier le jeu, recompiler avec les deux commandes ci-dessus

# 3. APRES: rejouer les memes parties et comparer
docker exec kadokadeo_app php artisan kado:replays:compare <game_key>
```

- Options: `--limit=1000` (les parties les plus recentes, a l'etape 1), `--parallel=4`. Compter environ 3 s par replay et par processus pour un jeu court.
- `--baseline` dit combien de replays redonnent le score et les stats de la base. Un ecart a ce stade existe deja: une partie differente de la base reste comparee a elle-meme (les replays d'avant la v5 peuvent diverger sur une autre machine: faire les deux etapes sur la meme machine).
- Comparaison: un score, un nombre de frames ou une erreur differente fait echouer la commande (code de sortie 1, 20 parties montrees). Si des parties different, relancer sans rien changer pour distinguer un jeu qui ne rejoue pas de facon stable d'une vraie regression.
- Des stats differentes sont signalees sans echec: c'est le but quand on ajoute des stats. Regarder l'exemple affiche.
- « Le bundle est le meme »: le jeu n'a pas ete recompile, la comparaison ne prouve rien.
- Les resultats sont dans `storage/app/replay-compare/<game_key>.json` (reference) et `<game_key>.compare.json` (apres), avec les stats de chaque partie.

Le passage de cette commande ne prouve pas que les nouvelles stats sont justes. A faire en plus:

- Passer les stats de `<game_key>.compare.json` dans les rules du jeu (par exemple avec `tinker`): `validate` doit accepter 100 % des parties, sinon le succes ne progressera jamais et rien ne le signalera.
- Si une stat existait deja (`score_details`), la comparer a l'ancienne valeur.
- Recalculer une nouvelle stat d'une autre facon que le compteur, par exemple en observant le plateau a chaque frame sur l'ancien build.
- Tester au moins une vraie partie sur le site local jusqu'a la fin: stats recues par le serveur, progression des succes, `ac` a 0, `is_cheat` faux, et replay de cette partie.

## Parties qui ne comptent plus

Les parties comptees sont dans `achievement_events`. `AchievementService::takeBackRun` les rejoue avec et sans la partie retiree et ne reprend que la difference, paliers et recompenses compris: une rule de jeu doit donc pouvoir etre rejouee depuis zero, avec `evaluate` et ses seules stats (rien d'autre dans `$progress` que `current_value` et `state`).

Les succes du site ne sont pas rejoues: une run trichee ou supprimee retire son jeu si aucune autre etoile du joueur sur ce jeu ne le garde. Retablie, elle le redonne.

- `RunOutcome::markCheated` et `delete` reprennent, `clearCheat` et `restore` recomptent. `deleteScores` (ban) garde, comme les points de contrat.
- `VerifyRunReplay` compare ce que les rules tirent des stats envoyees et de celles du replay (pas les stats brutes: Tubulo envoie des temps reels que le replay ne redonne pas). Ecart: la partie est recomptee avec les stats du replay et va dans « Runs suspectes », sans sanction.
- Une partie qui n'a pas compte (une rule a plante): `php artisan kado:achievements:catch-up --since=<date> --dry-run`. `--since` est obligatoire: les parties d'avant l'activation des succes paieraient leurs recompenses.
- Reglage `verifier_achievements` (« Parametres > Anti-triche »): verifie aussi les parties qui debloquent un palier recompense. Eteint par defaut: une partie dont le replay finit sur un autre score est marquee comme triche, donc mettre d'abord les jeux dont les replays divergent dans `verifier_untrusted_games`.

## Skins donnes par un palier

Un palier peut donner un skin de pseudo (`achievement_levels.skin`, cle de `kado.skins`) avec ses points. Les rules n'en savent rien: `AchievementService` le donne et le reprend avec `SkinService` (`grant` / `takeBack`, une fois par palier), dans ses transactions.

- Les progressions sont verrouillees avant le joueur: garder cet ordre. Les skins sont repris en dernier, seulement pour les paliers que le joueur n'a plus: une partie recomptee (`correctRunStats`) qui garde le palier garde le skin porte, sans deuxieme notification.
- Partie marquee trichee: le skin du palier perdu est repris et n'est plus porte, sauf s'il vient aussi d'ailleurs (autre palier, achat, don). Retablie: il est redonne avec une notification, mais pas reporte.
- Skin retire par un admin: sa ligne reste (`revoked_at`), meme si le palier est perdu puis repris: ce palier ne le redonne pas.
- Succes par periode (`PER_PERIOD`): le skin est donne une fois, a la premiere periode qui atteint le palier. `takeBackRun` ne reprend rien a ces succes, ni points ni skin.
- Lier un skin a un palier deja atteint: le formulaire annonce le nombre de joueurs (`SkinService::receivers`), puis `App\Jobs\GiveLevelSkin` le donne par paquets de 200. Un job en echec se relance (`queue:retry`); sinon enlever le lien, enregistrer, le remettre: le nombre annonce est celui des joueurs qui restent. Changer le numero ou l'objectif d'un palier ne donne rien.
- Un palier qui donne un skin sans points compte comme recompense pour `verifier_achievements`.

## Points d'attention

- Les noms de dossiers rules utilisent le casing PHP existant (`KSlash`, `F1Champion`, `Opalus2`, etc.).
- Les dossiers Haxe utilisent un nom minuscule (`kslash`, `f1champion`, `opalus2`).
- Les classes PHP doivent avoir le bon namespace `App\Achievements\Rules\Games\<GameName>`.
- Ne pas creer de compatibilite retroactive inutile.
- Ne pas renommer des keys d'achievements existantes sans demande explicite.

## Verification

Un nouveau jeu avec des succes ajoute une vraie partie dans `tests/Fixtures/achievement-stats.json`: `AchievementRulesRobustnessTest` echoue sans elle, puis casse ces stats de toutes les facons pour verifier qu'aucune rule ne plante.

```sh
docker exec -w /www kadokadeo_app php -d memory_limit=2G vendor/bin/phpunit --no-coverage --filter AchievementRulesRobustnessTest
```

La verification minimale attendue est de controler que les fichiers PHP modifies sont syntaxiquement valides:

```sh
php -l app/Achievements/Rules/Games/<GameName>/<Rule>.php
php -l database/seeders/AchievementsSeeder.php
node scripts/lint-i18n.mjs
```

Si `php` n'est pas disponible localement, indiquer que la verification syntaxique n'a pas pu etre lancee.

Si le jeu a ete modifie, la section « Comparer les replays avant / apres » est obligatoire.
