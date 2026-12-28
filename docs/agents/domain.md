# Docs du domaine

Comment les skills d'ingénierie lisent la documentation du domaine de ce dépôt quand elles explorent le code.

## Avant d'explorer, lire

- **`GLOSSARY.md`** à la racine du dépôt.
- **`docs/adr/`** : les ADR qui touchent la partie où l'on va travailler.

Si ces fichiers n'existent pas, **continuer sans rien dire**. Ne pas signaler leur absence ni proposer de les créer d'avance : la skill `/domain-modeling` (atteinte par `/grill-with-docs` et `/improve-codebase-architecture`) les crée au fur et à mesure, quand un terme ou une décision est vraiment tranché.

## Structure

Dépôt à contexte unique :

```
/
├── GLOSSARY.md
├── docs/adr/
│   ├── 0001-replays-joues-par-leur-version.md
│   └── 0002-....md
└── app/, resources/, ...
```

## Langue

- **ADR et glossaire en français** : titres, contexte, décision, conséquences, définitions. Les noms de fichiers des ADR aussi (`0001-replays-joues-par-leur-version.md`, sans accents).
- Ce qui reste en anglais : les identifiants du code (classes, méthodes, colonnes, clés de config, commandes artisan), cités tels quels entre backticks.

## Employer le vocabulaire du glossaire

Quand ce qu'on écrit nomme un concept du domaine (titre d'issue, proposition de refactor, hypothèse, nom de test), employer le terme défini dans `GLOSSARY.md`. Ne pas glisser vers des synonymes que le glossaire écarte.

Si le concept voulu n'est pas encore dans le glossaire, c'est un signal : soit on invente un vocabulaire que le projet n'emploie pas (reconsidérer), soit il y a un vrai manque (le noter pour `/domain-modeling`).

## Signaler les conflits avec un ADR

Si ce qu'on produit contredit un ADR existant, le dire explicitement plutôt que de passer outre :

> _Contredit l'ADR-0007 (replays joués par leur version), mais mérite d'être rouvert parce que…_
