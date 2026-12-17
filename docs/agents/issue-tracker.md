# Suivi des issues : GitHub

Les issues et les specs de ce dépôt sont des issues GitHub de `eternaltwin/kadokadeo`. Toutes les opérations passent par la CLI `gh`, **toujours avec `-R eternaltwin/kadokadeo`** : le clone a aussi des remotes de forks (`cornor`, `gary`) et `gh` pourrait en choisir un. Dans les chemins de `gh api`, `<owner>/<repo>` = `eternaltwin/kadokadeo`.

## Langue

Titres, corps et commentaires des issues et des PR **en français**, comme les issues existantes. Restent en anglais : les identifiants du code, les commandes, les messages d'erreur et les logs cités tels quels, et les noms des labels.

## Conventions

- **Créer une issue** : `gh issue create -R eternaltwin/kadokadeo --title "..." --body "..."`. Un heredoc pour un corps de plusieurs lignes.
- **Lire une issue** : `gh issue view <numéro> -R eternaltwin/kadokadeo --json number,title,body,labels,comments`.
- **Lister les issues** : `gh issue list -R eternaltwin/kadokadeo --state open --json number,title,body,labels,comments --jq '[.[] | {number, title, body, labels: [.labels[].name], comments: [.comments[].body]}]'`, avec les filtres `--label` et `--state` voulus.
- **Faire d'une issue la sous-issue d'une autre** : `gh issue create -R eternaltwin/kadokadeo --parent <parent> ...`, ou après coup `gh issue edit <parent> -R eternaltwin/kadokadeo --add-sub-issue <enfant>` (`gh` 2.94+). `gh` plus ancien : `gh api --method POST repos/eternaltwin/kadokadeo/issues/<parent>/sub_issues -F sub_issue_id=<id-base-enfant>` (id de base de données, comme dans **Blocages** plus bas). Sans sous-issues, mettre `Fait partie de #<parent>` en haut du corps de l'enfant.
- **Commenter** : `gh issue comment <numéro> -R eternaltwin/kadokadeo --body "..."`
- **Poser / retirer des labels** : `gh issue edit <numéro> -R eternaltwin/kadokadeo --add-label "..."` / `--remove-label "..."`
- **Fermer** : `gh issue close <numéro> -R eternaltwin/kadokadeo --comment "..."`

## Les pull requests comme demandes à trier

**PR comme surface de demandes : non.** _(Mettre `oui` si ce dépôt traite les PR externes comme des demandes de fonctionnalité ; `/triage` lit ce drapeau.)_

À `oui`, les PR passent par les mêmes labels et états que les issues, avec les équivalents `gh pr` (toujours `-R eternaltwin/kadokadeo`) :

- **Lire une PR** : `gh pr view <numéro> --comments`, et `gh pr diff <numéro>` pour le diff.
- **Lister les PR externes à trier** : `gh api --paginate 'repos/eternaltwin/kadokadeo/pulls?state=open' --jq '.[] | select(.author_association | IN("OWNER","MEMBER","COLLABORATOR") | not) | {number, title, author: .user.login, author_association, labels: [.labels[].name]}'`.
- **Commenter / labelliser / fermer** : `gh pr comment`, `gh pr edit --add-label`/`--remove-label`, `gh pr close`.

GitHub partage une seule numérotation entre issues et PR : un `#42` seul peut être l'une ou l'autre. Essayer `gh pr view 42`, puis `gh issue view 42`.

## Quand une skill dit « publier dans le suivi des issues »

Créer une issue GitHub.

## Quand une skill dit « récupérer le ticket concerné »

Le lire comme dans **Lire une issue** plus haut.

## Opérations de wayfinding

Utilisées par `/wayfinder`. La **carte** est une seule issue, dont les tickets sont des issues **enfants**.

- **Carte** : une seule issue avec le label `wayfinder:map`, dont le corps contient les sections Notes / Décisions jusqu'ici / Brouillard. `gh issue create -R eternaltwin/kadokadeo --label wayfinder:map`.
- **Ticket enfant** : une issue liée à la carte comme sous-issue GitHub (voir **Faire d'une issue la sous-issue d'une autre**). Sans sous-issues, ajouter l'enfant à une liste de tâches dans le corps de la carte et mettre `Fait partie de #<carte>` en haut du corps de l'enfant. Labels : `wayfinder:<type>` (`research`/`prototype`/`grilling`/`task`). Une fois pris, le ticket est assigné au dev qui le mène.
- **Blocages** : les **dépendances natives** des issues GitHub, la représentation canonique, visible dans l'interface. Ajouter un lien avec `gh api --method POST repos/eternaltwin/kadokadeo/issues/<enfant>/dependencies/blocked_by -F issue_id=<id-base-bloquant>`, où `<id-base-bloquant>` est l'**id de base de données** numérique du bloquant (`gh api repos/eternaltwin/kadokadeo/issues/<n> --jq .id`, _pas_ le `#numéro` ni le `node_id`). GitHub donne `issue_dependencies_summary.blocked_by` (les bloquants ouverts seulement, la vraie barrière). Sans dépendances, se rabattre sur une ligne `Bloqué par : #<n>, #<n>` en haut du corps de l'enfant. Un ticket est débloqué quand tous ses bloquants sont fermés.
- **Requête de frontière** : lister les enfants ouverts de la carte (`gh issue list -R eternaltwin/kadokadeo --state open`, limité aux sous-issues / à la liste de tâches de la carte), écarter ceux qui ont un bloquant ouvert (`issue_dependencies_summary.blocked_by > 0`, ou une issue ouverte dans la ligne `Bloqué par`) ou un assigné ; le premier dans l'ordre de la carte l'emporte.
- **Prendre un ticket** : `gh issue edit <n> -R eternaltwin/kadokadeo --add-assignee @me`, première écriture de la session.
- **Résoudre** : `gh issue comment <n> -R eternaltwin/kadokadeo --body "<réponse>"`, puis `gh issue close <n> -R eternaltwin/kadokadeo`, puis ajouter un pointeur de contexte (résumé + lien) aux Décisions jusqu'ici de la carte.
