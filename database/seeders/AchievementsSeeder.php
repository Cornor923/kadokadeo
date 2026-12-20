<?php

namespace Database\Seeders;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Models\Achievement;
use App\Models\Game;
use Illuminate\Database\Seeder;

class AchievementsSeeder extends Seeder
{
    /**
     * The skins of the names (config kado.skins) given by a level at its creation, by game_key, achievement and level. Not
     * written again on a level already there: the admins change them (page of a game, tab « Succès »).
     *
     * @var array<string, array<string, array<int, string>>>
     */
    private const FIRST_SKINS = [
        'interwheel' => ['elevation' => [3 => 'encre']],
        'ironchouquette' => ['lapinvincibles_wave' => [1 => 'chouquette']],
        'opalus2' => ['rainbow' => [1 => 'arc-en-ciel']],
        'tubulo' => ['green_paint' => [3 => 'tubulo']],
    ];

    /**
     * The achievements of each game (by game_key), with their levels: [target, reward, title, description]. Big numbers
     * are written with dots in the descriptions (1.000, 25.000).
     *
     * @var array<string, array<string, list<array{int, int, string, string}>>>
     */
    private const ACHIEVEMENTS = [
        'alchimie' => [
            'transformations' => [
                [500, 40, 'Laborantin', 'Faire 500 transformations.'],
                [5000, 200, 'Maître Alchimiste', 'Faire 5.000 transformations.'],
                [50000, 400, 'Docteur ès Transmutations', 'Faire 50.000 transformations.'],
            ],
            'chain' => [
                [3, 40, 'Apprenti des cascades', 'Faire un enchaînement de 3 transformations.'],
                [4, 200, 'Alchimiste déchaîné', 'Faire un enchaînement de 4 transformations.'],
                [5, 400, 'Maître du grand enchaînement', 'Faire un enchaînement de 5 transformations.'],
            ],
            'pious' => [
                [5, 40, 'Ornithologue amateur', 'Déposer 5 pious.'],
                [20, 200, 'Volailler', 'Déposer 20 pious.'],
                [75, 400, 'Maître piou-kemon', 'Déposer 75 pious.'],
            ],
            'leaf_rush' => [
                [1, 100, 'T\'as la main verte', 'Atteindre la feuille en moins de 10 coups.'],
            ],
            'flasks_screen' => [
                [1, 400, 'Peu importe le flacon pourvu qu\'on ait l\'ivresse', 'Finir une partie avec uniquement des fioles basiques à l\'écran.'],
            ],
            'gold' => [
                [1, 800, 'Orpailleur', 'Atteindre la pépite.'],
            ],
        ],
        'alchimie2' => [
            'transformations' => [
                [500, 40, 'Alchimiste en herbe', 'Faire 500 transformations.'],
                [5000, 200, 'Maître des Réactions', 'Faire 5.000 transformations.'],
                [25000, 400, 'Sorcier de la Fusion', 'Faire 25.000 transformations.'],
            ],
            'rocks' => [
                [10, 40, 'Géologue', 'Faire exploser 10 cailloux.'],
                [100, 200, 'Sculpteur', 'Faire exploser 100 cailloux.'],
                [1000, 400, 'Vétéran du bagne', 'Faire exploser 1.000 cailloux.'],
            ],
            'dynamites' => [
                [3, 40, 'Pro du pétard', 'Utiliser 3 dynamites.'],
                [10, 200, 'Dynamiteur de mine', 'Utiliser 10 dynamites.'],
                [30, 400, 'Artificier', 'Utiliser 30 dynamites.'],
            ],
            'fly' => [
                [1, 100, 'Option mouche à merde', 'Utiliser une mouche.'],
            ],
            'rock_overflow' => [
                [1, 400, 'Les calculs sont pas bons...', 'Faire une colonne de cailloux qui dépasse la ligne.'],
            ],
            'gold' => [
                [1, 800, 'Nicolas Flamel', 'Atteindre la pépite.'],
            ],
        ],
        'atlanteine' => [
            'ghosts_killed' => [
                [1, 40, 'Bouh !', 'Tuer 1 fantôme.'],
                [50, 200, 'Massacre ectoplasmique', 'Tuer 50 fantômes.'],
                [200, 400, 'Chasseur sans tête', 'Tuer 200 fantômes.'],
            ],
            'boxes_moved' => [
                [10, 40, 'Brocanteur', 'Déplacer 10 caisses.'],
                [50, 200, 'Déménageur', 'Déplacer 50 caisses.'],
                [200, 400, 'Transporteur', 'Déplacer 200 caisses.'],
            ],
            'water_deaths' => [
                [10, 40, 'Parachutiste', 'Tomber 10 fois dans l\'eau.'],
                [50, 200, 'Base-jumper', 'Tomber 50 fois dans l\'eau.'],
                [100, 400, 'Baumgartner', 'Tomber 100 fois dans l\'eau.'],
            ],
            'level_reached' => [
                [10, 40, 'Promeneur', 'Atteindre le niveau 10.'],
                [20, 200, 'Randonneur', 'Atteindre le niveau 20.'],
                [30, 400, 'Explorateur', 'Atteindre le niveau 30.'],
            ],
            'bonus_boxes' => [
                [3000, 100, 'On encaisse', 'Récupérer 3.000 points bonus de caisses en un seul niveau.'],
            ],
            'push_box_on_ghost' => [
                [1, 400, 'Prends ça !', 'Pousser une caisse sur un fantôme.'],
            ],
            'ghost_buster' => [
                [3, 800, 'Ghost buster', 'Foncer dans 3 fantômes dans un même niveau puis le réussir.'],
            ],
        ],
        'bactery' => [
            'few_bacteria' => [
                [1, 40, 'Antiseptique', 'Avoir 10 bactéries ou moins sur son plateau à la fin de la partie.'],
                [2, 200, 'Désinfectant', 'Avoir 8 bactéries ou moins sur son plateau à la fin de la partie.'],
                [3, 400, 'Javel', 'Avoir 6 bactéries ou moins sur son plateau à la fin de la partie.'],
            ],
            'total_stars' => [
                [10, 40, 'Admirateur d\'astres', 'Amasser un total de 10 étoiles.'],
                [100, 200, 'Collectionneur de constellations', 'Amasser un total de 100 étoiles.'],
                [1000, 400, 'Adorateur de galaxies', 'Amasser un total de 1.000 étoiles.'],
            ],
            'high_scores' => [
                [1, 40, 'Les F5 ont enfin payé', 'Faire un score d\'au moins 17.000 une fois.'],
                [5, 200, 'Ça devient presque facile...', 'Faire un score d\'au moins 17.000 5 fois.'],
                [10, 400, 'T\'as au moins pris le record du site ?', 'Faire un score d\'au moins 17.000 10 fois.'],
            ],
            'palace' => [
                [1, 100, 'La classe de palace', 'Réussir une partie avec 5 étoiles restantes et aucune bille colorée.'],
            ],
            'stones' => [
                [70, 400, 'Bâtisseur de fondations', 'Obtenir 70 pierres en une partie.'],
            ],
            'tricolor' => [
                [1, 400, 'Drapeau tricolore', 'Finir avec autant de bactéries, pierres et billes colorées.'],
            ],
            'colored_marbles' => [
                [85, 800, 'F5 la prochaine fois...', 'Finir avec au moins 85 boules colorées.'],
            ],
        ],
        'chocomouche' => [
            'discovered_fives' => [
                [5, 40, 'Terrain miné', 'Découvrir 5 cases avec le chiffre 5.'],
                [25, 200, 'Infestation de mouches', 'Découvrir 25 cases avec le chiffre 5.'],
                [50, 400, 'Pentagramme drosophilien', 'Découvrir 50 cases avec le chiffre 5.'],
            ],
            'total_discovered_cells' => [
                [500, 40, 'Le chocolat, sans les mouches', 'Découvrir 500 cases.'],
                [2000, 200, 'Dévoreur cacaoté', 'Découvrir 2.000 cases.'],
                [5000, 400, 'Indigestion de chocolat', 'Découvrir 5.000 cases.'],
            ],
            'level_reached' => [
                [5, 40, 'Pourquoi des mouches dans du chocolat ?', 'Atteindre le niveau 5.'],
                [7, 200, 'Vous avez dit des mouches ?', 'Atteindre le niveau 7.'],
                [9, 400, 'Où ça, des mouches ?', 'Atteindre le niveau 9.'],
            ],
            'level_score' => [
                [45000, 40, 'Démineur amateur', 'Marquer 45.000 points sur un niveau.'],
                [50000, 200, 'Démineur acharné', 'Marquer 50.000 points sur un niveau.'],
                [55000, 400, 'Démineur professionnel', 'Marquer 55.000 points sur un niveau.'],
            ],
            'five_levels_without_life_loss' => [
                [5, 100, 'Oh yeah !', 'Finir 5 niveaux de suite sans perdre de vie.'],
            ],
            'six_adjacent_flies' => [
                [1, 100, 'Chanceux', 'Découvrir une case avec 6 mouches à proximité.'],
            ],
            'three_first_fly_losses' => [
                [1, 400, 'Malchanceux', 'Perdre 3 vies sur les 3 premières cases découvertes d\'une grille.'],
            ],
            'seven_clicks_level' => [
                [1, 400, 'Vite fait bien fait', 'Terminer un niveau avec au maximum 7 cases cliquées.'],
            ],
            'fast_level_one' => [
                [1, 800, 'J\'AI FAIM !', 'Terminer le niveau 1 en moins de 15 secondes.'],
            ],
        ],
        'cosmocrash' => [
            'shuttle_launches' => [
                [25, 40, 'Apollo', 'Faire partir un total de 25 navettes.'],
                [100, 200, 'Discovery', 'Faire partir un total de 100 navettes.'],
                [250, 400, 'Artemis', 'Faire partir un total de 250 navettes.'],
            ],
            'total_astronauts' => [
                [1000, 40, 'Blablacar aérien', 'Déposer un total de 1.000 astronautes sur les plateformes.'],
                [10000, 200, 'G7 interstellaire', 'Déposer un total de 10.000 astronautes sur les plateformes.'],
                [50000, 400, 'Uber de l\'espace', 'Déposer un total de 50.000 astronautes sur les plateformes.'],
            ],
            'shuttles_one_game' => [
                [8, 40, 'Baïkonour', 'Faire décoller 8 navettes en une seule partie.'],
                [10, 200, 'Kourou', 'Faire décoller 10 navettes en une seule partie.'],
                [12, 400, 'Cap Canaveral', 'Faire décoller 12 navettes en une seule partie.'],
            ],
            'out_of_fuel' => [
                [1, 100, 'Surchargé', 'Se retrouver à court de carburant.'],
            ],
            'vip' => [
                [1, 400, 'VIP', 'Faire partir une navette avec au moins un astronaute vert, un bleu et un rouge.'],
            ],
            'full_shuttle' => [
                [1, 800, 'Va chez Total !', 'Déposer 8 astronautes en même temps sur une plateforme.'],
            ],
        ],
        'crepuscud' => [
            'missiles_destroyed' => [
                [500, 40, 'Tirailleur', 'Détruire 500 missiles.'],
                [5000, 200, 'Fusilier', 'Détruire 5.000 missiles.'],
                [20000, 400, 'Sniper', 'Détruire 20.000 missiles.'],
            ],
            'ammo_used' => [
                [500, 40, 'Canonnier', 'Utiliser 500 munitions.'],
                [5000, 200, 'Artilleur', 'Utiliser 5.000 munitions.'],
                [20000, 400, 'Munitionnaire', 'Utiliser 20.000 munitions.'],
            ],
            'missiles_in_one_explosion' => [
                [5, 40, 'Cinq en un', 'Détruire 5 missiles en une explosion.'],
                [6, 200, 'Six en un', 'Détruire 6 missiles en une explosion.'],
                [7, 400, 'Sept en un', 'Détruire 7 missiles en une explosion.'],
            ],
            'machine_gun' => [
                [1, 100, 'Machine Gun', 'Utiliser toutes les munitions puis recharger jusqu\'au maximum.'],
            ],
            'surgical_strike' => [
                [1, 400, 'Frappe chirurgicale', 'Perdre une partie où seulement 3 missiles ont atteint le sol.'],
            ],
            'rainbow' => [
                [1, 800, 'Feux d\'artifice', 'Détruire un missile de chaque couleur en un seul tir.'],
            ],
        ],
        'drakhan' => [
            'black_balls' => [
                [100, 40, 'Black listée', 'Faire tomber un total de 100 boules noires.'],
                [1000, 200, 'Black Friday', 'Faire tomber un total de 1.000 boules noires.'],
                [5000, 400, 'Mo-mo-motus', 'Faire tomber un total de 5.000 boules noires.'],
            ],
            'board_points' => [
                [8000, 40, 'On fait table rase', 'Atteindre le plateau qui donne 8.000 points.'],
                [10000, 200, 'Grand ménage', 'Atteindre le plateau qui donne 10.000 points.'],
                [12000, 400, 'Pro du Kärcher', 'Atteindre le plateau qui donne 12.000 points.'],
            ],
            'combo' => [
                [6, 40, 'Effet domino', 'Atteindre un combo de 6.'],
                [8, 200, 'Combo magique', 'Atteindre un combo de 8.'],
                [10, 400, 'Cascade légendaire', 'Atteindre un combo de 10.'],
            ],
            'clear_board' => [
                [1, 100, 'Tout beau tout propre', 'Vider un plateau.'],
            ],
            'navy_ball' => [
                [1, 400, 'Dernière couleur', 'Poser une boule gelée bleu marine foncé.'],
            ],
            'black_group' => [
                [25, 800, 'Total blackout', 'Faire tomber un groupe de 25 boules noires.'],
            ],
        ],
        'elloninthedark' => [
            'spiders' => [
                [10, 40, 'Menthe poivrée', 'Tuer un total de 10 araignées.'],
                [100, 200, 'Anti-arthropode', 'Tuer un total de 100 araignées.'],
                [500, 400, 'Arachnophobe', 'Tuer un total de 500 araignées.'],
            ],
            'secondary_upgrades' => [
                [5, 40, 'Surplus militaire', 'Attraper un total de 5 améliorations secondaires.'],
                [50, 200, 'Balai survolté', 'Attraper un total de 50 améliorations secondaires.'],
                [500, 400, 'Arsenal maximal', 'Attraper un total de 500 améliorations secondaires.'],
            ],
            'weapon_level' => [
                [1, 40, 'Modèle de base', 'Obtenir le niveau 1 des armes bleues ou violettes en une seule partie.'],
                [2, 200, 'Package en option', 'Obtenir le niveau 2 des armes bleues ou violettes en une seule partie.'],
                [3, 400, 'Tout équipé', 'Obtenir le niveau 3 des armes bleues ou violettes en une seule partie.'],
            ],
            'gum' => [
                [1, 100, 'Gardez le sourire frais', 'Se prendre une boule de chewing-gum.'],
            ],
            'tentacles' => [
                [3, 400, 'Tentaculaire', 'Obtenir les 3 tentacules.'],
            ],
            'charged_head' => [
                [1, 800, 'Dans ta face !', 'Tuer une grosse tête verte avec le tir chargé.'],
            ],
        ],
        'f1champion' => [
            'total_km' => [
                [2000, 40, 'Rodage', 'Parcourir un total cumulé de 2.000 km.'],
                [5000, 200, 'Vidange', 'Parcourir un total cumulé de 5.000 km.'],
                [10000, 400, 'Visite technique', 'Parcourir un total cumulé de 10.000 km.'],
            ],
            'ride_on_oil' => [
                [5, 40, 'J\'ai glissé, chef', 'Rouler sur 5 flaques d\'huile en une partie.'],
                [8, 200, 'Sport de glisse', 'Rouler sur 8 flaques d\'huile en une partie.'],
                [15, 400, 'Passion pour le drift', 'Rouler sur 15 flaques d\'huile en une partie.'],
            ],
            'ride_on_heal' => [
                [2, 40, 'Assuré', 'Récupérer 2 bonus de réparation en une partie.'],
                [5, 200, 'Indemnisé', 'Récupérer 5 bonus de réparation en une partie.'],
                [8, 400, 'Malussé', 'Récupérer 8 bonus de réparation en une partie.'],
            ],
            'risk_taker' => [
                [5, 100, 'Chauffard', 'Sortir 5 fois de la piste sans mourir dans une partie.'],
            ],
            'pilot' => [
                [10, 400, 'Pilote', 'Parcourir 10 km sans une égratignure.'],
            ],
            'autobhan' => [
                [20, 800, 'Autobahn', 'Rouler à plus de 230 km/h pendant au moins 20 secondes d’affilée sans sortir de la piste.'],
            ],
            'second_life' => [
                [1, 800, 'Second life', 'Descendre à moins de 5 % de vie puis remonter au maximum.'],
            ],
        ],
        'flushee' => [
            'total_animals_eliminated' => [
                [100, 40, 'Chasseur en herbe', 'Éliminer un total de 100 animaux.'],
                [750, 200, 'Prédateur confirmé', 'Éliminer un total de 750 animaux.'],
                [3000, 400, 'Tueur de squale', 'Éliminer un total de 3.000 animaux.'],
            ],
            'total_tokens_grabbed' => [
                [10, 40, 'Encore un p\'tit coup', 'Récupérer un total de 10 tokens.'],
                [50, 200, 'Jamais à court', 'Récupérer un total de 50 tokens.'],
                [200, 400, 'Banquier du bonus', 'Récupérer un total de 200 tokens.'],
            ],
            'combo_points' => [
                [2000, 40, 'Joli coup', 'Faire un coup à 2.000 points.'],
                [3500, 200, 'Coup de maître', 'Faire un coup à 3.500 points.'],
                [5000, 400, 'Coup de génie', 'Faire un coup à 5.000 points.'],
            ],
            'violet_animals' => [
                [12, 100, 'Invasion de monstres', 'Avoir 12 animaux violets à l\'écran en même temps.'],
            ],
            'apples_row' => [
                [4, 400, 'Gratuité', 'Pousser 4 pommes sur la même ligne.'],
            ],
            'big_group' => [
                [8, 800, 'Tarif groupé', 'Éliminer 8 animaux d\'une même couleur en un coup.'],
            ],
        ],
        'interwheel' => [
            'total_elevation' => [
                [25000, 40, 'Apprenti grimpeur', 'Monter d\'une hauteur cumulée de 25.000 mètres.'],
                [150000, 200, 'Grimpeur expérimenté', 'Monter d\'une hauteur cumulée de 150.000 mètres.'],
                [1000000, 400, 'Grimpeur légendaire', 'Monter d\'une hauteur cumulée de 1.000.000 mètres.'],
            ],
            'total_jumps' => [
                [2500, 40, 'Enjoué', 'Effectuer un total cumulé de 2.500 sauts.'],
                [10000, 200, 'Hyperactif', 'Effectuer un total cumulé de 10.000 sauts.'],
                [25000, 400, 'Infatigable', 'Effectuer un total cumulé de 25.000 sauts.'],
            ],
            'total_dives' => [
                [5, 40, 'Baptême de plongée', 'Plonger un total cumulé de 5 fois dans l\'eau.'],
                [100, 200, 'N\'oublie pas les bouteilles', 'Plonger un total cumulé de 100 fois dans l\'eau.'],
                [500, 400, 'Sous-marin', 'Plonger un total cumulé de 500 fois dans l\'eau.'],
            ],
            'elevation' => [
                [1500, 40, 'Mont-Blanc', 'Monter d\'une hauteur de 1.500 mètres en une seule ascension.'],
                [2500, 200, 'Kilimanjaro', 'Monter d\'une hauteur de 2.500 mètres en une seule ascension.'],
                [3500, 400, 'Everest', 'Monter d\'une hauteur de 3.500 mètres en une seule ascension.'],
            ],
            'total_pastilles' => [
                [750, 40, 'Amateur', 'Collecter un total cumulé de 750 pastilles.'],
                [5000, 200, 'Collectionneur', 'Collecter un total cumulé de 5.000 pastilles.'],
                [15000, 400, 'Aspirateur', 'Collecter un total cumulé de 15.000 pastilles.'],
            ],
            'total_dodged_enemies' => [
                [100, 40, 'Amis ?', 'Esquiver un total cumulé de 100 mines.'],
                [1000, 200, 'Ennemis...', 'Esquiver un total cumulé de 1.000 mines.'],
                [5000, 400, 'Inoffensifs !', 'Esquiver un total cumulé de 5.000 mines.'],
            ],
            'water_score' => [
                [1000, 100, 'Tout propre !', 'Passer dans l\'eau puis récupérer au moins 1.000 points.'],
            ],
            'max_fall_height' => [
                [500, 400, 'Chute libre', 'Faire une chute ininterrompue de 500 mètres.'],
            ],
            'five_mine_wheel' => [
                [5, 400, 'Salut la compagnie !', 'Atterrir sur une roue avec 5 mines et survivre.'],
            ],
            'bottom_wheel_elevation' => [
                [3500, 800, 'Challenge accepted', 'Toucher la roue du bas puis monter à plus de 3.500 mètres.'],
            ],
        ],
        'invasion' => [
            'monsters_killed' => [
                [1000, 40, 'L\'attaquant', 'Tuer 1.000 ennemis.'],
                [3000, 200, 'Le mercenaire', 'Tuer 3.000 ennemis.'],
                [5000, 400, 'Hitman', 'Tuer 5.000 ennemis.'],
            ],
            'orange_monsters' => [
                [100, 40, 'Orange sanguine', 'Tuer 100 monstres oranges.'],
                [500, 200, 'Pulpe et sang', 'Tuer 500 monstres oranges.'],
                [1000, 400, 'Marmelade de guerre', 'Tuer 1.000 monstres oranges.'],
            ],
            'orange_in_one_game' => [
                [2, 40, 'Orange pressée', 'Tuer au moins 2 monstres oranges en une partie.'],
                [3, 200, 'Presseur confirmé', 'Tuer au moins 3 monstres oranges en une partie.'],
                [5, 400, 'Maître du jus', 'Tuer au moins 5 monstres oranges en une partie.'],
            ],
            'score_without_orange' => [
                [9000, 40, 'Quartier libre', 'Faire un score de 9.000 sans tuer de monstre orange.'],
                [10000, 200, 'Régime sans pulpe', 'Faire un score de 10.000 sans tuer de monstre orange.'],
                [11000, 400, 'Allergique aux agrumes', 'Faire un score de 11.000 sans tuer de monstre orange.'],
            ],
            'clear_board' => [
                [1, 100, 'Ménage de printemps', 'Détruire tous les ennemis d\'une partie.'],
            ],
            'big_kill' => [
                [16, 400, 'Attaque hexadécimale', 'Détruire 16 ennemis en un coup.'],
            ],
            'big_loss' => [
                [16, 400, 'Défaite hexadécimale', 'Se faire détruire 16 soldats en un coup.'],
            ],
            'imperfect' => [
                [1, 800, 'L\'imparfait', 'Tuer tous les ennemis d\'une partie en ayant perdu au moins une unité.'],
            ],
            'triple_jackpot' => [
                [3, 100, 'Triple jackpot', 'Détruire 3 groupes d\'ennemis en une partie.'],
            ],
            'besieged' => [
                [1, 100, 'Assiégés', 'Finir une partie sans jamais avoir laissé plus de 5 ennemis au bord de la carte.'],
            ],
            'good_student' => [
                [1, 400, 'Bon élève', 'Tuer tous les ennemis en ne laissant aucun soldat dans un coin.'],
            ],
            'four_corners' => [
                [1, 800, '4 à la suite', 'Tuer tous les ennemis en terminant par les 4 coins du plateau.'],
            ],
            'symmetry' => [
                [1, 800, 'Maître de la symétrie', 'Remplir toutes les cases du plateau en formant une symétrie.'],
            ],
        ],
        'ironchouquette' => [
            'kill_shield' => [
                [1, 100, 'Tous tes bonus ne m\'atteignent pas', 'Détruire un champ magnétique.'],
            ],
            'kill_total_blocks' => [
                [10, 40, 'Chatouilleur', 'Détruire 10 Blocks cumulés.'],
                [100, 200, 'Killer', 'Détruire 100 Blocks cumulés.'],
                [500, 400, 'Destroyer', 'Détruire 500 Blocks cumulés.'],
            ],
            'kill_storms' => [
                [5, 40, 'Rookie', 'Détruire 5 Storms en une seule partie.'],
                [10, 200, 'Pilote', 'Détruire 10 Storms en une seule partie.'],
                [15, 400, 'Élite', 'Détruire 15 Storms en une seule partie.'],
            ],
            'sacrifices' => [
                [2, 40, 'Question de survie', 'Sacrifier 2 bonus en une seule partie.'],
                [4, 200, 'Question de maladresse', 'Sacrifier 4 bonus en une seule partie.'],
                [6, 400, 'Question de principes', 'Sacrifier 6 bonus en une seule partie.'],
            ],
            'five_empty_slots' => [
                [5, 400, 'Chargeurs vides', 'Avoir 5 emplacements de bonus mais aucun bonus.'],
            ],
            'same_bonus' => [
                [3, 800, 'Pourvu que ça soit pas du rose...', 'Avoir 3 bonus de la même couleur en même temps.'],
            ],
            'six_bonuses' => [
                [6, 800, 'Rainbow Color x15 !', 'Avoir 6 bonus différents dans une partie.'],
            ],
            'surgromphs_killed' => [
                [1, 40, 'Un Surgromph de moins', 'Détruire 1 Surgromph en une seule partie.'],
                [3, 200, 'Surgromph killer', 'Détruire 3 Surgromphs en une seule partie.'],
                [5, 400, 'Les Surgromphs s\'écartent de mon chemin !', 'Détruire 5 Surgromphs en une seule partie.'],
            ],
            'cutty_closed_killed' => [
                [1, 40, 'Cutty vite parti', 'Détruire 1 Cutty avant qu\'il ne s\'ouvre en une seule partie.'],
                [3, 200, 'Cutty cutter', 'Détruire 3 Cuttys avant qu\'ils ne s\'ouvrent en une seule partie.'],
                [10, 400, 'Un Cutty ? Kézako ?', 'Détruire 10 Cuttys avant qu\'ils ne s\'ouvrent en une seule partie.'],
            ],
            'pink_bonus_kills' => [
                [20, 400, 'C\'est pas si mal finalement', 'Détruire 20 ennemis avec le bonus rose dans une seule partie.'],
            ],
            'black_hole_projectiles' => [
                [100, 400, 'Ménage de printemps', 'Aspirer 100 projectiles avec un seul trou noir.'],
            ],
            'lapinvincibles_wave' => [
                [1, 800, 'Ça existe ??', 'Passer la vague des lapinvincibles.'],
            ],
            'max_enemy_shots' => [
                [100, 800, 'J\'y vois plus rien !', 'Avoir au moins 100 projectiles ennemis à l\'écran.'],
            ],
        ],
        'kanji' => [
            'gather_bonus' => [
                [1000, 40, 'Cueilleur', 'Récupérer un total cumulé de 1.000 bonus.'],
                [5000, 200, 'Glaneur', 'Récupérer un total cumulé de 5.000 bonus.'],
                [15000, 400, 'Collectionneur', 'Récupérer un total cumulé de 15.000 bonus.'],
            ],
            'kill_storks' => [
                [500, 40, 'Je déteste la faune', 'Rebondir un total cumulé de 500 fois sur des cigognes.'],
                [2500, 200, 'À mort les zozios !', 'Rebondir un total cumulé de 2.500 fois sur des cigognes.'],
                [5000, 400, 'Hécatombe aviaire', 'Rebondir un total cumulé de 5.000 fois sur des cigognes.'],
            ],
            'wall_jumps' => [
                [50, 40, 'Boing', 'Rebondir un total cumulé de 50 fois sur les murs.'],
                [250, 200, 'Solides ces murs !', 'Rebondir un total cumulé de 250 fois sur les murs.'],
                [750, 400, 'Plâtrier de père en fils', 'Rebondir un total cumulé de 750 fois sur les murs.'],
            ],
            'avoid_boars' => [
                [10, 40, 'Ça sent le cochon, non ?', 'Éviter un total cumulé de 10 marcassins.'],
                [100, 200, 'On n\'a pas gardé les cochons ensemble', 'Éviter un total cumulé de 100 marcassins.'],
                [1000, 400, 'Maître de la harde', 'Éviter un total cumulé de 1.000 marcassins.'],
            ],
            'avoid_boars_short' => [
                [1, 40, 'Pas folle la guêpe', 'Esquiver 1 marcassin avec des mini-sauts en une partie.'],
                [4, 200, 'Allez, salto !', 'Esquiver 4 marcassins avec des mini-sauts en une partie.'],
                [8, 400, 'Ninja 8e dan', 'Esquiver 8 marcassins avec des mini-sauts en une partie.'],
            ],
            'kill_streak' => [
                [5, 40, 'Floor is lava', 'Rebondir sur 5 cigognes sans toucher le sol.'],
                [15, 200, 'Expert de la voltige', 'Rebondir sur 15 cigognes sans toucher le sol.'],
                [25, 400, 'Pilote de la patrouille de France', 'Rebondir sur 25 cigognes sans toucher le sol.'],
            ],
            'no_stork_kill_score' => [
                [15000, 40, 'Amoureux de la faune', 'Atteindre 15.000 points sans tuer de cigognes.'],
                [25000, 200, 'Peace and love', 'Atteindre 25.000 points sans tuer de cigognes.'],
                [35000, 400, 'Vegan', 'Atteindre 35.000 points sans tuer de cigognes.'],
            ],
            'bonus_streak' => [
                [5, 100, 'Regarde comme je saute bien', 'Récupérer 5 bonus en un saut sans rebondir sur des cigognes.'],
            ],
            'last_kill_count' => [
                [15, 400, 'Allez, on arrête de spawn là', 'Tuer la dernière cigogne en vie 15 fois dans la même partie.'],
            ],
            'fly_streak' => [
                [25, 800, 'I believe I can fly', 'Rester 25 secondes en l\'air.'],
            ],
        ],
        'kanjisadventure' => [
            'witches' => [
                [10, 40, 'Vade retro satanas', 'Tuer un total de 10 sorcières.'],
                [100, 200, 'Sorcière ! Au bûcher !', 'Tuer un total de 100 sorcières.'],
                [500, 400, 'Nobody expects the Spanish Inquisition', 'Tuer un total de 500 sorcières.'],
            ],
            'steps' => [
                [1000, 40, 'Marcheur', 'Faire un total de 1.000 pas.'],
                [10000, 200, 'Promeneur', 'Faire un total de 10.000 pas.'],
                [100000, 400, 'Randonneur', 'Faire un total de 100.000 pas.'],
            ],
            'gold_spent' => [
                [1000, 40, 'Dépensier', 'Dépenser un total de 1.000 pièces d\'or.'],
                [10000, 200, 'Dilapideur', 'Dépenser un total de 10.000 pièces d\'or.'],
                [50000, 400, 'Richissime', 'Dépenser un total de 50.000 pièces d\'or.'],
            ],
            'food' => [
                [1000, 100, 'Survivaliste', 'Atteindre 1.000 de nourriture.'],
            ],
            'scrolls' => [
                [4, 400, 'Archimage', 'Obtenir les 4 types de parchemins dans le sac.'],
            ],
            'bear_paws' => [
                [2, 800, 'Grigri en doublon', 'Avoir 2 pattes d\'ours dans son sac.'],
            ],
        ],
        'kanjisnightmare' => [
            'total_blue_turtles_killed' => [
                [25, 40, 'Ninja vs Tortues', 'Tuer un total cumulé de 25 tortues bleues.'],
                [100, 200, 'Extinction bleue', 'Tuer un total cumulé de 100 tortues bleues.'],
                [250, 400, 'Némésis bleue', 'Tuer un total cumulé de 250 tortues bleues.'],
            ],
            'turtles_killed' => [
                [50, 40, 'Tortue luth', 'Tuer 50 tortues en une seule partie.'],
                [100, 200, 'Tortue ninja', 'Tuer 100 tortues en une seule partie.'],
                [150, 400, 'Tortueur', 'Tuer 150 tortues en une seule partie.'],
            ],
            'get_hooks' => [
                [4, 40, 'Bonus hepta-cool !', 'Obtenir 7 grappins permanents en une seule partie.'],
                [5, 200, 'Méthode octo-turbo', 'Obtenir 8 grappins permanents en une seule partie.'],
            ],
            'repair_broken_armor' => [
                [1, 100, 'Lessive terminée !', 'Réparer une armure cassée.'],
            ],
            'get_three_permanent_opts' => [
                [3, 400, 'Opération triforce', 'Obtenir 3 bonus permanents en même temps.'],
            ],
            'get_all_permanent_opts' => [
                [5, 800, 'Équipement militaire', 'Obtenir tous les bonus permanents en même temps.'],
            ],
            'total_graphins_used' => [
                [500, 40, 'Niveau ouistiti', 'Utiliser le grappin 500 fois.'],
                [10000, 200, 'Niveau gibbon', 'Utiliser le grappin 10.000 fois.'],
                [25000, 400, 'Niveau orang-outan', 'Utiliser le grappin 25.000 fois.'],
            ],
        ],
        'kaskade2' => [
            'total_blocks' => [
                [3000, 40, 'Cliqueur', 'Détruire un total cumulé de 3.000 blocs.'],
                [30000, 200, 'Cogneur', 'Détruire un total cumulé de 30.000 blocs.'],
                [250000, 400, 'Kasseur', 'Détruire un total cumulé de 250.000 blocs.'],
            ],
            'mini_score' => [
                [1, 800, 'Premier ! De la fin...', 'Faire un score de 2.000.'],
            ],
            'destroy_fifty_blocks' => [
                [50, 100, 'Boom !', 'Détruire 50 blocs en un seul coup.'],
            ],
            'same_color_clicks' => [
                [8, 40, 'C\'est une stratégie', 'Cliquer 8 fois de suite sur la même couleur.'],
                [10, 200, 'C\'est une erreur', 'Cliquer 10 fois de suite sur la même couleur.'],
                [12, 400, 'C\'est un têtu', 'Cliquer 12 fois de suite sur la même couleur.'],
            ],
            'same_cell_clicks' => [
                [3, 100, 'Il existe d\'autres cases', 'Cliquer trois fois de suite sur la même case.'],
            ],
            'rgb' => [
                [1, 400, 'RGB', 'Atteindre un score de 160.000 en alternant toujours Rouge, Vert, Bleu, Rouge, Vert, Bleu...'],
            ],
            'bicolor' => [
                [1, 800, 'Bicolor', 'Atteindre un score de 200.000 en utilisant seulement 2 couleurs.'],
            ],
        ],
        'kavern' => [
            'legumes' => [
                [100, 40, 'Amateur de pomme de terre', 'Ramasser un total de 100 légumes.'],
                [1000, 200, 'Doryphore', 'Ramasser un total de 1.000 légumes.'],
                [10000, 400, 'Adorateur de la patate dorée', 'Ramasser un total de 10.000 légumes.'],
            ],
            'energies' => [
                [10, 40, 'Sprinteur', 'Ramasser un total de 10 énergies.'],
                [100, 200, 'Coureur de semi-fond', 'Ramasser un total de 100 énergies.'],
                [500, 400, 'Marathonien', 'Ramasser un total de 500 énergies.'],
            ],
            'depth' => [
                [40, 40, 'Fossoyeur', 'Atteindre 40 mètres de profondeur.'],
                [50, 200, 'Mineur de fond', 'Atteindre 50 mètres de profondeur.'],
                [60, 400, 'Into the core', 'Atteindre 60 mètres de profondeur.'],
            ],
            'rock' => [
                [1, 100, 'Tailleur de pierre', 'Détruire un caillou.'],
            ],
            'oxygen' => [
                [1, 400, 'Bouffée d\'air frais', 'Remplir la jauge d\'oxygène à fond.'],
            ],
            'cauliflowers' => [
                [2, 800, 'T\'es chou', 'Ramasser deux choux-fleurs dans un même niveau.'],
            ],
        ],
        'killbulle' => [
            'total_bubbles_popped' => [
                [1500, 40, 'Fragmenteur', 'Éclater 1.500 bulles.'],
                [20000, 200, 'Légende du Pop', 'Éclater 20.000 bulles.'],
                [100000, 400, 'Maître de la division', 'Éclater 100.000 bulles.'],
            ],
            'total_ying_yangs' => [
                [20, 40, 'Calme', 'Récupérer 20 bonus yin-yang.'],
                [100, 200, 'Tranquille', 'Récupérer 100 bonus yin-yang.'],
                [500, 400, 'Zen', 'Récupérer 500 bonus yin-yang.'],
            ],
            'total_time_bonuses' => [
                [20, 40, 'Fan de sieste', 'Utiliser 20 bonus horloge.'],
                [100, 200, 'Maître du tempo', 'Utiliser 100 bonus horloge.'],
                [500, 400, 'Seigneur du temps', 'Utiliser 500 bonus horloge.'],
            ],
            'big_bubbles' => [
                [1, 40, 'Éclateur de baudruche', 'Éclater 1 grosse bulle en une seule partie.'],
                [3, 200, 'Dézingueur de montgolfières', 'Éclater 3 grosses bulles en une seule partie.'],
                [5, 400, 'Massacreur de zeppelins', 'Éclater 5 grosses bulles en une seule partie.'],
            ],
            'ten_with_kunai' => [
                [10, 100, 'Boucher', 'Éclater 10 bulles avec un seul bonus de kunais.'],
            ],
            'ten_with_shuriken' => [
                [10, 400, 'Ninja', 'Éclater 10 bulles avec un seul bonus shuriken.'],
            ],
            'ten_with_time_bonus' => [
                [10, 800, 'Le temps est une bulle', 'Éclater 10 bulles pendant un seul bonus de temps.'],
            ],
        ],
        'kslash' => [
            'voodoo' => [
                [1, 400, 'Voyage initiatique', 'Récolter une poupée vaudou.'],
            ],
            'kill_tankers' => [
                [10, 40, 'Guerrier', 'Tuer un total cumulé de 10 Tankers.'],
                [50, 200, 'Maître', 'Tuer un total cumulé de 50 Tankers.'],
                [1000, 400, 'Ninja', 'Tuer un total cumulé de 1.000 Tankers.'],
            ],
            'soft_kill_turtles' => [
                [50, 40, 'Ça va pas la tête ?!', 'Tuer un total cumulé de 50 Tortues en leur sautant dessus.'],
                [250, 200, 'Assommeur de tortues', 'Tuer un total cumulé de 250 Tortues en leur sautant dessus.'],
                [750, 400, 'Plombier moustachu', 'Tuer un total cumulé de 750 Tortues en leur sautant dessus.'],
            ],
            'soft_kill_bats' => [
                [5, 40, 'Bat-paf', 'Tuer un total cumulé de 5 Chauves-souris en leur sautant dessus.'],
                [20, 200, 'Bat-crêpe', 'Tuer un total cumulé de 20 Chauves-souris en leur sautant dessus.'],
                [50, 400, 'Batman n\'a qu\'à bien se tenir', 'Tuer un total cumulé de 50 Chauves-souris en leur sautant dessus.'],
            ],
            'soft_kill_tankers' => [
                [5, 40, 'Pied de nez', 'Tuer un total cumulé de 5 Tankers en leur sautant dessus.'],
                [25, 200, 'Piétineur', 'Tuer un total cumulé de 25 Tankers en leur sautant dessus.'],
                [150, 400, 'Coup de pied latéral en pleine face', 'Tuer un total cumulé de 150 Tankers en leur sautant dessus.'],
            ],
            'super_star_kills' => [
                [50, 40, 'Plus invincible que le slip de Superman', 'Tuer un total cumulé de 50 monstres avec le bonus étoile.'],
                [150, 200, 'Plus invincible que Benoît Brisefer sous antihistaminiques', 'Tuer un total cumulé de 150 monstres avec le bonus étoile.'],
                [500, 400, 'Plus invincible qu\'Achille cul-de-jatte', 'Tuer un total cumulé de 500 monstres avec le bonus étoile.'],
            ],
            'no_shuriken_score' => [
                [5000, 40, 'Peace & Slash', 'Atteindre un score de 5.000 sans utiliser de shurikens.'],
                [12000, 200, 'Maître d\'armes', 'Atteindre un score de 12.000 sans utiliser de shurikens.'],
                [20000, 400, 'La voie du sabre', 'Atteindre un score de 20.000 sans utiliser de shurikens.'],
            ],
            'shuriken_stock' => [
                [200, 100, 'Réserves', 'Atteindre 200 shurikens en stock.'],
            ],
            'all_bonuses' => [
                [7, 400, 'Je suis increvab...', 'Obtenir les 3 bonus en même temps.'],
            ],
            'diversity' => [
                [1, 400, 'Diversité', 'Tuer un monstre de chaque type en une partie.'],
            ],
            'three_respawns' => [
                [3, 800, 'Plus fort que la mort', 'Réapparaître 3 fois dans une partie.'],
            ],
        ],
        'magmax' => [
            'turrets_killed' => [
                [10, 40, 'Démontage de tourelle', 'Tuer 10 tourelles.'],
                [100, 200, 'Poussière de tourelle', 'Tuer 100 tourelles.'],
                [1000, 400, 'Syndrome de la Tourelle', 'Tuer 1.000 tourelles.'],
            ],
            'gems_collected' => [
                [100, 40, 'Premier collier', 'Obtenir 100 boules de couleur.'],
                [1000, 200, 'Chasseur de perles', 'Obtenir 1.000 boules de couleur.'],
                [10000, 400, 'Parure légendaire', 'Obtenir 10.000 boules de couleur.'],
            ],
            'flowers_one_game' => [
                [5, 40, 'Désherbage express', 'Tuer 5 fleurs en une seule partie.'],
                [10, 200, 'Le beau bouquet', 'Tuer 10 fleurs en une seule partie.'],
                [15, 400, 'Fléau des Pétales', 'Tuer 15 fleurs en une seule partie.'],
            ],
            'magmax' => [
                [1, 100, 'Maximaxeur', 'Faire un Magmax.'],
            ],
            'both_bonuses' => [
                [1, 400, 'Armé jusqu\'aux dents', 'Obtenir les 2 bonus spéciaux en même temps.'],
            ],
            'kill_order' => [
                [1, 800, 'Tri séquentiel', 'Tuer dans l\'ordre goutte, fleur et tourelle dans un même combo.'],
            ],
        ],
        'minirace' => [
            'fast_lap' => [
                [1, 40, 'Pilotage économique', 'Faire un tour en moins de 10 secondes.'],
                [2, 200, 'Pilotage maîtrisé', 'Faire un tour en moins de 9 secondes.'],
                [3, 400, 'Nitro activé', 'Faire un tour en moins de 8 secondes.'],
            ],
            'clean_laps' => [
                [10, 40, 'Droit dans ses bottes', 'Faire 10 tours sans faire de hors-piste.'],
                [100, 200, 'Side is lava', 'Faire 100 tours sans faire de hors-piste.'],
                [300, 400, 'Docteur Maboul', 'Faire 300 tours sans faire de hors-piste.'],
            ],
            'pink_overtakes' => [
                [10, 40, 'Barbie, tu te traînes !', 'Dépasser 10 fois la voiture rose.'],
                [100, 200, 'Dans le rétroviseur', 'Dépasser 100 fois la voiture rose.'],
                [500, 400, 'Chasseur de fuchsia', 'Dépasser 500 fois la voiture rose.'],
            ],
            'exploded' => [
                [1, 100, 'Auto-tamponneuse', 'Faire exploser sa voiture.'],
            ],
            'slow_lap' => [
                [1, 400, 'Hors délai', 'Réussir un tour en plus de 24 secondes.'],
            ],
            'perfect_first_lap' => [
                [1, 800, 'Coup d\'essai, coup de maître', 'Faire un tour n°1 parfait.'],
            ],
        ],
        'opalus2' => [
            'mini_score' => [
                [1, 800, 'Minimaliste', 'Faire un score de 6.750.'],
            ],
            'total_fallen_bubbles' => [
                [100, 40, 'Dégringolade', 'Faire tomber un total cumulé de 100 billes.'],
                [1000, 200, 'Effondrement', 'Faire tomber un total cumulé de 1.000 billes.'],
                [10000, 400, 'Avalanche', 'Faire tomber un total cumulé de 10.000 billes.'],
            ],
            'destroyed_bubbles' => [
                [1000, 40, 'Éclateur de billes', 'Détruire un total cumulé de 1.000 billes.'],
                [10000, 200, 'Destructeur de balles', 'Détruire un total cumulé de 10.000 billes.'],
                [25000, 400, 'Annihilateur d\'exosphères', 'Détruire un total cumulé de 25.000 billes.'],
            ],
            'same_color_destroyed_bubbles' => [
                [15, 40, 'Éclatement', 'Détruire 15 billes d\'une couleur en un seul coup.'],
                [21, 200, 'Massacre', 'Détruire 21 billes d\'une couleur en un seul coup.'],
                [27, 400, 'Strike monochrome', 'Détruire 27 billes d\'une couleur en un seul coup.'],
            ],
            'no_fallen_bubbles' => [
                [1, 100, 'Solide sur les appuis', 'Finir une partie sans une seule bille tombée.'],
            ],
            'fallen_bubbles' => [
                [15, 400, 'Chute dans le peloton', 'Faire tomber 15 billes d\'un coup.'],
            ],
            'magellan' => [
                [1, 800, 'Magellan', 'Atteindre les 4 bords du plateau dans une seule partie.'],
            ],
            'color_blindness' => [
                [1, 800, 'Daltonisme', 'Finir une partie en ne cliquant que sur des billes de 2 couleurs différentes.'],
            ],
            'rainbow' => [
                [7, 800, 'Arc-en-ciel', 'Faire tomber une bille de chaque couleur en un seul coup.'],
            ],
        ],
        'pioupiou' => [
            'total_bubbles' => [
                [1000, 40, 'Bulleur', 'Récupérer un total cumulé de 1.000 bulles.'],
                [10000, 200, 'Bulle popper', 'Récupérer un total cumulé de 10.000 bulles.'],
                [25000, 400, 'Bulle doseur', 'Récupérer un total cumulé de 25.000 bulles.'],
            ],
            'total_elevation' => [
                [500, 40, 'Tropopiou', 'Grimper un total cumulé de 500 m.'],
                [3000, 200, 'Stratopiou', 'Grimper un total cumulé de 3.000 m.'],
                [10000, 400, 'Exopiou', 'Grimper un total cumulé de 10.000 m.'],
            ],
            'elevation' => [
                [30, 40, 'Combo ascendant', 'Atteindre 30 m en une partie.'],
                [50, 200, 'Sky Piouker', 'Atteindre 50 m en une partie.'],
                [70, 400, 'Piou Infinity', 'Atteindre 70 m en une partie.'],
            ],
            'no_bubble' => [
                [15, 40, 'Pas d\'bul', 'Atteindre 15 m sans récolter de points.'],
                [30, 200, 'L\'esquiveur', 'Atteindre 30 m sans récolter de points.'],
                [40, 400, 'L\'invisible', 'Atteindre 40 m sans récolter de points.'],
            ],
            'falling_bubbles' => [
                [30, 100, 'Réceptionneur', 'Récupérer 30 bonus avant qu\'ils ne touchent le sol dans une partie.'],
            ],
            'pink_bubble_popped' => [
                [1, 400, 'Je n\'ai rien pu faire', 'Laisser une bulle rose se faire écraser.'],
            ],
            'climb_height' => [
                [5, 800, 'Déblocage vertical', 'Monter de 5 cases d\'un coup.'],
            ],
        ],
        'pioutch' => [
            'furies_used' => [
                [10, 40, 'Volez petits pious', 'Utiliser 10 fury.'],
                [100, 200, 'Tempête de pious', 'Utiliser 100 fury.'],
                [1000, 400, 'Lévitation pioutesque', 'Utiliser 1.000 fury.'],
            ],
            'saved' => [
                [100, 40, 'Et hop, panier', 'Faire rentrer 100 pious.'],
                [1000, 200, 'Pro du trampo', 'Faire rentrer 1.000 pious.'],
                [10000, 400, 'Tireur d\'élite', 'Faire rentrer 10.000 pious.'],
            ],
            'lost' => [
                [10, 40, 'Atterrissage raté', 'Faire tomber 10 pious.'],
                [100, 200, 'Le sol est dur', 'Faire tomber 100 pious.'],
                [1000, 400, 'Omelette de pioutch', 'Faire tomber 1.000 pious.'],
            ],
            'violet_lost' => [
                [1, 100, 'Colis fragile', 'Faire tomber un violet.'],
            ],
            'clean_score' => [
                [20000, 400, 'Maître du référentiel bondissant', 'Faire 20.000 points sans perdre de vie et sans fury.'],
            ],
            'fury_stock' => [
                [5, 800, 'Folie fury-euse', 'Avoir 5 fury en réserve en même temps.'],
            ],
        ],
        'popcorn' => [
            'total_buble_destroyed' => [
                [1500, 40, 'Ventre vide', 'Manger un total de 1.500 grains.'],
                [7500, 200, 'Petit creux', 'Manger un total de 7.500 grains.'],
                [20000, 400, 'Rassasié', 'Manger un total de 20.000 grains.'],
            ],
            'total_damage_dealt' => [
                [50, 40, 'Recrue', 'Enlever 50 vies au boss Pokepi.'],
                [300, 200, 'Combattant', 'Enlever 300 vies au boss Pokepi.'],
                [700, 400, 'Assassin', 'Enlever 700 vies au boss Pokepi.'],
            ],
            'total_killed_times' => [
                [1, 40, 'Maman, j\'ai réussi', 'Tuer Pokepi 1 fois.'],
                [25, 200, 'Pokedead', 'Tuer Pokepi 25 fois.'],
                [75, 400, 'Pioukepi', 'Tuer Pokepi 75 fois.'],
            ],
            'buble_destroyed_in_a_row' => [
                [30, 40, 'Gourmet', 'Manger 30 grains d\'affilée sans toucher le sol.'],
                [50, 200, 'Gourmand', 'Manger 50 grains d\'affilée sans toucher le sol.'],
                [70, 400, 'Glouton', 'Manger 70 grains d\'affilée sans toucher le sol.'],
            ],
            'combo_500_pts' => [
                [500, 100, 'Sniper', 'Atteindre un combo de 500 points.'],
            ],
            'three_times_outbounds' => [
                [3, 400, 'T\'es sûr qu\'il y a rien là-haut ?', 'Passer tout en haut du monde 3 fois dans une même partie.'],
            ],
            'fastkill_pokepi' => [
                [1, 800, 'Ça, c\'est fait.', 'Tuer Pokepi en moins de 1 minute.'],
            ],
            'perfect_kill' => [
                [1, 800, 'Vivacité', 'Tuer Pokepi sans qu\'aucun grain n\'ait éclaté au sol.'],
            ],
        ],
        'starfang' => [
            'total_levels_finished' => [
                [50, 40, 'Voyons ce qu\'il y a par là', 'Terminer 50 niveaux.'],
                [500, 200, 'Explorateur spatial', 'Terminer 500 niveaux.'],
                [1500, 400, 'Vers l\'infini et au-delà', 'Terminer 1.500 niveaux.'],
            ],
            'total_purple_asteroids_destroyed' => [
                [10, 40, 'Apprenti du mauve', 'Détruire 10 astéroïdes violets.'],
                [75, 200, 'Expert de l\'ultraviolet', 'Détruire 75 astéroïdes violets.'],
                [250, 400, 'Maître de l\'octarine', 'Détruire 250 astéroïdes violets.'],
            ],
            'no_main_weapon_levels' => [
                [1, 40, 'À une main', 'Terminer 1 niveau sans tirer avec l\'arme principale dans une seule partie.'],
                [3, 200, 'À un doigt', 'Terminer 3 niveaux sans tirer avec l\'arme principale dans une seule partie.'],
                [5, 400, 'Sans les mains', 'Terminer 5 niveaux sans tirer avec l\'arme principale dans une seule partie.'],
            ],
            'fast_level' => [
                [1, 40, 'Rapide, l\'ami', 'Finir un niveau en moins de 35 secondes après le niveau 6.'],
                [2, 200, 'Vitesse supersonique', 'Finir un niveau en moins de 25 secondes après le niveau 6.'],
                [3, 400, 'Célérité supraluminique', 'Finir un niveau en moins de 15 secondes après le niveau 6.'],
            ],
            'laser_overkill' => [
                [1, 100, 'Overkill', 'Détruire un astéroïde en terre avec un laser.'],
            ],
            'all_weapon_upgrades' => [
                [1, 400, 'Indécis', 'Obtenir une amélioration d\'arme de chaque type dans une seule partie.'],
            ],
            'same_weapon_upgrades' => [
                [5, 800, 'Puissant', 'Obtenir 5 améliorations d\'armes identiques dans une seule partie.'],
            ],
        ],
        'synapses' => [
            'total_neurons_connected' => [
                [2500, 40, 'Psychologue', 'Connecter un total de 2.500 neurones.'],
                [10000, 200, 'Psychiatre', 'Connecter un total de 10.000 neurones.'],
                [100000, 400, 'Neurochirurgien', 'Connecter un total de 100.000 neurones.'],
            ],
            'level_one_score' => [
                [25000, 40, 'Je valide', 'Atteindre un score de 25.000 au niveau 1.'],
                [30000, 200, 'C\'est OK', 'Atteindre un score de 30.000 au niveau 1.'],
                [35000, 400, 'C\'est nickel', 'Atteindre un score de 35.000 au niveau 1.'],
            ],
            'neuron_score' => [
                [500, 40, 'Bon sens', 'Atteindre un neurone à 500 points.'],
                [600, 200, 'Lucidité', 'Atteindre un neurone à 600 points.'],
                [700, 400, 'Clairvoyance', 'Atteindre un neurone à 700 points.'],
            ],
            'afk' => [
                [1, 100, 'AFK', 'Gagner un niveau sans cliquer.'],
            ],
            'champion' => [
                [40, 400, 'Champion', 'Gagner contre 4 adversaires en même temps avec au moins 40 neurones connectés.'],
            ],
            'tie_win' => [
                [1, 400, 'Arbitre partial', 'Gagner sur une égalité.'],
            ],
            'crushing_victory' => [
                [75, 800, 'Victoire écrasante', 'À partir du niveau 3, gagner avec au moins 75 neurones connectés.'],
            ],
        ],
        'tiananman' => [
            'followers_collected' => [
                [500, 40, 'Viendez les zamis', 'Récupérer 500 manifestants.'],
                [5000, 200, 'On est fâchés tout rouge', 'Récupérer 5.000 manifestants.'],
                [20000, 400, 'Plus on est de fous, moins il y a de riz', 'Récupérer 20.000 manifestants.'],
            ],
            'vehicles_destroyed' => [
                [50, 40, 'Accident de la route', 'Détruire 50 véhicules.'],
                [500, 200, 'Cascadeur', 'Détruire 500 véhicules.'],
                [2000, 400, 'Épaviste', 'Détruire 2.000 véhicules.'],
            ],
            'fevers' => [
                [1, 40, 'Dénonceur', 'Passer en mode frénésie 1 fois en une seule partie.'],
                [2, 200, 'Proclameur', 'Passer en mode frénésie 2 fois en une seule partie.'],
                [3, 400, 'Contestataire', 'Passer en mode frénésie 3 fois en une seule partie.'],
            ],
            'vehicle_diversity' => [
                [5, 100, 'Collectionneur de carcasses', 'Détruire 1 véhicule de chaque type en une partie avec la frénésie.'],
            ],
            'no_follower_lost_fever' => [
                [1, 400, 'Pro de la savonnette', 'Passer en mode frénésie sans avoir perdu un seul manifestant.'],
            ],
            'last_follower_score' => [
                [100000, 800, 'Survivant', 'Gagner 100.000 points en n\'ayant plus qu\'un seul point de vie.'],
            ],
        ],
        'toutcaen' => [
            'golden_fish' => [
                [5, 40, 'Écaille Brillante', 'Attraper 5 poissons dorés.'],
                [50, 200, 'Pêche Dorée', 'Attraper 50 poissons dorés.'],
                [500, 400, 'La Ruée vers l\'Or', 'Attraper 500 poissons dorés.'],
            ],
            'big_combo' => [
                [6, 40, 'Joli coup de bec', 'Attraper 6 poissons d\'un coup.'],
                [8, 200, 'Filet vivant', 'Attraper 8 poissons d\'un coup.'],
                [10, 400, 'En mode chalutier', 'Attraper 10 poissons d\'un coup.'],
            ],
            'dives' => [
                [30, 40, 'Petite Trempette', 'Plonger dans l\'eau 30 fois en une partie.'],
                [40, 200, 'Grand Plongeur', 'Plonger dans l\'eau 40 fois en une partie.'],
                [50, 400, 'Infatigable du Splash', 'Plonger dans l\'eau 50 fois en une partie.'],
            ],
            'solo_golden' => [
                [1, 100, 'Pêche à la ligne', 'Attraper un poisson doré tout seul.'],
            ],
            'fast_level' => [
                [1, 400, 'Pas le temps de niaiser', 'Finir un niveau 10 ou plus en 3 plongeons ou moins.'],
            ],
            'level1_score' => [
                [2450, 800, 'One shot!', 'Faire 2.450 points au niveau 1.'],
            ],
        ],
        'tubulo' => [
            'level_resets' => [
                [25, 40, 'On recommence', 'Redémarrer 25 niveaux.'],
                [150, 200, 'Mauvaise pioche', 'Redémarrer 150 niveaux.'],
                [500, 400, 'Le réinitialiseur', 'Redémarrer 500 niveaux.'],
            ],
            'green_paint' => [
                [1000, 40, 'Peintre écolo', 'Colorer 1.000 tubes en vert.'],
                [10000, 200, 'Greenwashing', 'Colorer 10.000 tubes en vert.'],
                [100000, 400, 'Vert l\'infini et l\'eau verdâtre', 'Colorer 100.000 tubes en vert.'],
            ],
            'reach_level' => [
                [8, 40, 'Octo-huître', 'Atteindre le niveau 8.'],
                [10, 200, 'Déca-bulot', 'Atteindre le niveau 10.'],
                [12, 400, 'Dodéca-moule', 'Atteindre le niveau 12.'],
            ],
            'min_score' => [
                [1, 100, 'T\'as bu l\'eau', 'Finir la partie avec 200 points.'],
            ],
            'level_9_chrono_max' => [
                [1, 400, 'Neuf comme un sou', 'Atteindre le niveau 9 en ayant le chronomètre rempli au max.'],
            ],
            'level_10_without_retry' => [
                [1, 800, 'Dix de der', 'Atteindre le niveau 10 sans avoir redémarré de niveau.'],
            ],
        ],
        'travoltax' => [
            'destroy_lines' => [
                [2000, 40, 'Paragraphe 2000', 'Détruire un total cumulé de 2.000 lignes.'],
                [10000, 200, 'Alinéa 10.000', 'Détruire un total cumulé de 10.000 lignes.'],
                [25000, 400, 'Ligne 25.000', 'Détruire un total cumulé de 25.000 lignes.'],
            ],
            'use_calm' => [
                [1, 40, 'Souffle un coup', 'Utiliser 1 bonus « calme ».'],
                [20, 200, 'Calme raplapla', 'Utiliser un total cumulé de 20 bonus « calme ».'],
                [40, 400, 'Zénitude attitude', 'Utiliser un total cumulé de 40 bonus « calme ».'],
            ],
            'use_psycho' => [
                [1, 40, 'Upside down', 'Utiliser 1 bonus « psycho » en une seule partie.'],
                [3, 200, 'Fou furieux', 'Utiliser 3 bonus « psycho » en une seule partie.'],
                [5, 400, 'The Joker', 'Utiliser 5 bonus « psycho » en une seule partie.'],
            ],
            'destroy_ten_lines' => [
                [10, 800, 'Décimation linéaire', 'Détruire 10 lignes d\'un coup.'],
            ],
            'clear_grid' => [
                [1, 100, 'Total reset', 'Vider entièrement la grille.'],
            ],
            'cold_sweats' => [
                [30, 400, 'Sueurs froides', 'Survivre 30 secondes alors qu\'il y a des pièces jusqu\'au plafond.'],
            ],
            'mafia' => [
                [1, 800, 'Mafieux', 'Réussir un contrat à 8.000 points minimum.'],
            ],
        ],
        'twinspirit' => [
            'ships_killed' => [
                [1000, 40, 'Premier Sang Spatial', 'Tuer 1.000 vaisseaux.'],
                [10000, 200, 'Casseur de Carlingues', 'Tuer 10.000 vaisseaux.'],
                [100000, 400, 'Légende du Ciel', 'Tuer 100.000 vaisseaux.'],
            ],
            'volt_kills' => [
                [5, 40, 'Coup de Jus', 'Tuer 5 boules électriques.'],
                [25, 200, 'Court-Circuit en Chaîne', 'Tuer 25 boules électriques.'],
                [75, 400, 'Expert EDF', 'Tuer 75 boules électriques.'],
            ],
            'max_combo' => [
                [100, 40, 'Premières étincelles', 'Atteindre un combo de 100 en une seule partie.'],
                [200, 200, 'Virtuose du tir', 'Atteindre un combo de 200 en une seule partie.'],
                [300, 400, 'Vous ne passerez paaas !', 'Atteindre un combo de 300 en une seule partie.'],
            ],
            'futuna_first' => [
                [1, 100, 'Si j\'ai besoin de rien, je t\'appelle...', 'Faire mourir Futuna avant Wallis.'],
            ],
            'kill_robert' => [
                [1, 400, 'Vengeaaaance !', 'Tuer Robert.'],
            ],
            'shield_futuna' => [
                [1, 400, 'Garde rapprochée', 'Prendre avec Futuna une balle destinée à Wallis.'],
            ],
            'wallis_score' => [
                [40000, 800, 'Wallis Maverick', 'Faire 40.000 points avec Wallis en une seule partie.'],
            ],
        ],
        'xianxiang' => [
            'total_tiles' => [
                [500, 40, 'Premier nettoyage', 'Détruire 500 tuiles.'],
                [2000, 200, 'Nettoyeur de plateau', 'Détruire 2.000 tuiles.'],
                [10000, 400, 'Apocalypse de tuiles', 'Détruire 10.000 tuiles.'],
            ],
            'perfect_neighbours' => [
                [20, 40, 'Voisins proches', 'Rassembler 20 paires parfaites côte à côte.'],
                [100, 200, 'Collé-serré', 'Rassembler 100 paires parfaites côte à côte.'],
                [400, 400, 'Comité de jumelage', 'Rassembler 400 paires parfaites côte à côte.'],
            ],
            'perfect_pairs' => [
                [10, 40, 'Déca-jonction', 'Rassembler 10 paires parfaites en une seule partie.'],
                [12, 200, 'Dodéca-appairage', 'Rassembler 12 paires parfaites en une seule partie.'],
                [14, 400, 'Tétrakaidéca-paires', 'Rassembler 14 paires parfaites en une seule partie.'],
            ],
            'no_one_point_pair' => [
                [1, 100, 'Oh, un chiffre rond', 'Finir une partie sans paire à 1 point.'],
            ],
            'min_score' => [
                [1, 400, 'Premier (en partant de la fin)', 'Faire un score de 21.'],
            ],
            'perfect_colors' => [
                [2, 800, 'Il y en aura pour tout le monde', 'Effectuer au moins 2 paires parfaites de chaque couleur en une seule partie.'],
            ],
        ],
        'zipzap' => [
            'total_pops' => [
                [1000, 40, 'Éclate-ballons', 'Éclater un total cumulé de 1.000 ballons.'],
                [7500, 200, 'Anti-hélium', 'Éclater un total cumulé de 7.500 ballons.'],
                [25000, 400, 'Terreur des baudruches', 'Éclater un total cumulé de 25.000 ballons.'],
            ],
            'mini_score' => [
                [100, 400, '10.000 tout rond !', 'Finir une partie avec 0 combos.'],
            ],
            'black_balloons_popped' => [
                [1, 40, 'Adorateur de la mort', 'Éclater 1 ballon noir.'],
                [10, 200, 'Bonjour ténèbres', 'Éclater 10 ballons noirs.'],
                [25, 400, 'Noir c\'est noir', 'Éclater 25 ballons noirs.'],
            ],
            'fast_finish' => [
                [1, 400, 'J\'ai pas compris le jeu', 'Finir une partie en moins de 23 coups.'],
            ],
            'empty_shots' => [
                [10, 40, 'Il faut viser les ballons ?', 'Faire 10 coups dans le vide.'],
                [100, 200, 'Oups j\'ai glissé', 'Faire 100 coups dans le vide.'],
                [1000, 400, 'Rahhh, mais pourquoi ça bouge aussi !', 'Faire 1.000 coups dans le vide.'],
            ],
            'five_thousand_combo' => [
                [1, 40, 'Combo !', 'Obtenir 1 ballon à 5.000 points en un coup.'],
                [2, 200, 'Le doublet !', 'Obtenir 2 ballons à 5.000 points en un coup.'],
                [3, 400, 'Brochette de points', 'Obtenir 3 ballons à 5.000 points en un coup.'],
            ],
            'risk_lover' => [
                [1, 800, 'J\'aime le risque', 'Finir une partie sans mourir alors qu\'il y a au moins 3 ballons noirs lorsqu\'il reste au minimum 50 ballons à éclater.'],
            ],
        ],
    ];

    /**
     * Run the database seeds. Can be run again at any time: an achievement (its key) or a level (its number) already
     * there is updated, so the progress of the players stays; what is removed from here stays in the database.
     */
    public function run(): void
    {
        $games = Game::all()->keyBy('game_key');

        foreach (self::ACHIEVEMENTS as $gameKey => $achievements) {
            $game = $games->get($gameKey);
            if (!$game) {
                continue;
            }

            foreach ($achievements as $key => $levels) {
                $this->achievement($game, $key, array_map(fn (array $level) => array_combine(['target', 'reward', 'title', 'description'], $level), $levels));
            }
        }

        // the ones of every game: its stars, and its Paradise league
        foreach ($games as $game) {
            $this->achievement($game, 'stars', [
                ['target' => 1, 'reward' => 0, 'title' => 'Étoile verte '.$game->name, 'description' => 'Obtenir l\'étoile verte sur '.$game->name.'.'],
                ['target' => 2, 'reward' => 0, 'title' => 'Étoile orange '.$game->name, 'description' => 'Obtenir l\'étoile orange sur '.$game->name.'.'],
                ['target' => 3, 'reward' => 0, 'title' => 'Étoile rouge '.$game->name, 'description' => 'Obtenir l\'étoile rouge sur '.$game->name.'.'],
            ]);
            $this->achievement($game, 'paradise_league', [
                ['target' => 1, 'reward' => 0, 'title' => 'Ligue Paradis', 'description' => 'Atteindre la ligue Paradis à '.$game->name.'.'],
            ]);
        }
    }

    /**
     * @param  list<array{target: int, reward: int, title: string, description: string}>  $levels
     */
    private function achievement(Game $game, string $key, array $levels): void
    {
        /** @var Achievement $achievement */
        $achievement = $game->achievements()->updateOrCreate(['key' => $key], ['category' => AchievementCategory::GAME, 'progress_scope' => AchievementProgressScope::LIFETIME]);
        foreach ($levels as $index => $level) {
            $row = $achievement->levels()->updateOrCreate(['level' => $index + 1], $level);
            $skin = self::FIRST_SKINS[$game->game_key][$key][$index + 1] ?? null;
            if ($skin !== null && $row->wasRecentlyCreated) {
                $row->update(['skin' => $skin]);
            }
        }
    }
}
