# CSJ Programmation Jours d'unité

Plugin WordPress autonome qui gère la programmation des réunions dans une **table MySQL** et affiche un formulaire d'ajout par code court.

- Crée une table vide `{préfixe}programmation_evenements` à l'activation.
- Page d'administration **Programmation** : ajout, modification et suppression d'événements.
- Formulaire front-end via `[programmation_form]`.
- Calcul automatique de l'heure de Paris à partir de l'heure de l'Est.
- Données visibles et modifiables dans phpMyAdmin.

## Différenciation

Contrairement à un calendrier d'événements générique, ce plugin affiche systématiquement **l'heure de l'Est et l'heure de Paris** (changement d'heure inclus), ne produit **aucune ligne vide** quand il n'y a rien à montrer, et fournit un import reproductible d'un programme de 100 réunions. Administration, shortcode et widget alimentent la même table MySQL.

## Shortcodes

| Shortcode | Rôle |
|---|---|
| `[programmation_form]` | Formulaire d'ajout dans une page |
| `[programmation]` | Table complète des événements |
| `[programmation_en_cours]` | Événement en cours (rien s'il n'y a rien) |

### Utiliser un shortcode dans une page

1. Ouvrir la page à modifier.
2. En mode **Texte/Code** (ou dans un bloc **Shortcode** en éditeur par blocs), saisir par exemple :
   ```
   [programmation type="service"]
   ```
3. Publier / Mettre à jour.

### Utiliser le widget

1. Aller dans **Apparence → Widgets**.
2. Glisser le widget **Programmation** dans la barre latérale (ou un autre emplacement de widget).
3. Choisir l’affichage : table complète, événement en cours ou formulaire d’ajout.
4. Facultatif : filtrer par type (`Normal` / `Service`) ou par jour, et définir l’accès au formulaire.
5. Enregistrer.

Le widget accepte les mêmes données que les shortcodes : la table, l’événement en cours et le formulaire.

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

1. **Recommandé** : dans l’administration, ouvrir **Programmation** et cliquer sur **Importer les 100 réunions des Jours d’unité**. Le plugin utilise `$wpdb`, donc les constantes `DB_NAME`, `DB_USER`, `DB_PASSWORD` et `DB_HOST` déjà fournies par WordPress. Aucun identifiant à saisir, et l’import est relançable sans doublon.
2. **phpMyAdmin** : le fichier `jours-unite-import.sql` contient les mêmes données. Remplacer `wp_` par le préfixe réel si nécessaire.

## Créer un nouveau shortcode ou un widget (développement)

Dans WordPress, un shortcode s’enregistre avec `add_shortcode()` :

```php
add_shortcode( 'mon_code', array( 'Ma_Classe', 'rendre' ) );
```

La fonction de rendu reçoit les attributs et **retourne** une chaîne HTML (elle ne doit pas faire d’`echo` direct).

Un widget s’enregistre avec `widgets_init` et une classe qui étend `WP_Widget` :

```php
add_action( 'widgets_init', function () {
    register_widget( 'Mon_Widget' );
} );
```

La classe doit définir `__construct()`, `widget()` (affichage), `form()` (réglages admin) et `update()` (sauvegarde). C’est exactement le modèle utilisé ici dans `wp-programmation.php` et `class-widget.php`.

## Visuels WordPress.org

Le dossier `assets/` contient l’icône `icon-128x128.png` et la bannière `banner-772x250.png` générées à partir de l’image fournie. Voir `SUBMIT-WORDPRESS-ORG.md` pour la soumission.

## Licence

GPL v2 ou ultérieure.
