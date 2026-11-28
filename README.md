# Programmation — Jours d'unité

Plugin WordPress autonome qui gère la programmation des réunions dans une **table MySQL** et affiche un formulaire d'ajout par code court.

- Crée une table vide `{préfixe}programmation_evenements` à l'activation.
- Page d'administration **Programmation** : ajout, modification et suppression d'événements.
- Formulaire front-end via `[programmation_form]`.
- Calcul automatique de l'heure de Paris à partir de l'heure de l'Est.
- Données visibles et modifiables dans phpMyAdmin.

## Shortcodes

| Shortcode | Rôle |
|---|---|
| `[programmation_form]` | Formulaire d'ajout dans une page |
| `[programmation]` | Table complète des événements |
| `[programmation_en_cours]` | Événement en cours (rien s'il n'y a rien) |

### Formulaire

```
[programmation_form]
```

Attributs :

- `access="admin"` (défaut) : administrateurs seulement.
- `access="logged"` : utilisateurs connectés.
- `access="public"` : tout le monde (champ anti-spam masqué).
- `title="..."` : titre du formulaire.
- `button="..."` : libellé du bouton.

Exemple :

```
[programmation_form access="logged" title="Proposer une réunion" button="Envoyer"]
```

### Filtres de la table

```
[programmation type="service"]
[programmation jour="2026-12-24"]
[programmation reunion="souper"]
```

## Champs

`réunion`, `jour`, `heure_est`, `heure_paris`, `thématique`, `type` (Normal / Service), `salle`, `lien`, `created_at`.

Toutes les heures de Paris sont calculées avec `America/Toronto` et `Europe/Paris`.

## Installation

1. Téléverser le ZIP dans **Extensions → Ajouter → Téléverser une extension**.
2. Activer le plugin (la table MySQL est créée vide).
3. Insérer `[programmation_form]` ou `[programmation]` dans une page.

## phpMyAdmin

Table : `wp_programmation_evenements` (remplacer `wp_` par le préfixe réel du site).

La désactivation conserve les données. La suppression du plugin supprime la table via `uninstall.php`.

## Import des Jours d'unité 2026-2027

Deux méthodes sont fournies pour charger les 100 réunions (thématiques, types, salles et lien Zoom) :

1. **Recommandé** : dans l’administration, ouvrir **Programmation** et cliquer sur **Importer les 100 réunions des Jours d’unité**. Le plugin utilise `$wpdb`, donc les constantes `DB_NAME`, `DB_USER`, `DB_PASSWORD` et `DB_HOST` déjà fournies par WordPress/Pressable. Aucun identifiant à saisir, et l’import est relançable sans doublon.
2. **Alternative PDO** : `import-jours-unite-pdo.php` utilise directement ces mêmes constantes. À ouvrir une fois dans le navigateur alors que tu es connecté comme administrateur, puis à supprimer.
3. **phpMyAdmin** : le fichier `jours-unite-import.sql` contient les mêmes données. Remplacer `wp_` par le préfixe réel si nécessaire.

## Licence

GPL v2 ou ultérieure.
