# CSJ Programmation

Plugin WordPress autonome qui gère la programmation des réunions dans une **table MySQL**, avec formulaire d'administration, formulaire par code court et widget.

- Crée une table vide `{préfixe}programmation_evenements` à l'activation.
- Page d'administration **Programmation** : ajout, modification et suppression d'événements.
- Formulaire front-end via `[programmation_form]`, avec date/heure de début et date/heure de fin.
- Un événement peut se terminer un autre jour.
- Calcul automatique de l'heure de Paris à partir de l'heure de l'Est.
- Données visibles et modifiables dans phpMyAdmin.
- Import local facultatif : aucun événement n'est fourni avec le plugin.

## Différenciation

Contrairement à un calendrier d'événements générique, ce plugin affiche systématiquement **l'heure de l'Est et l'heure de Paris** (changement d'heure inclus), ne produit **aucune ligne vide** quand il n'y a rien à montrer, et offre trois points d'entrée (administration, shortcode, widget) sur une seule table.

## Shortcodes

| Shortcode | Rôle |
|---|---|
| `[programmation_form]` | Formulaire d'ajout dans une page |
| `[programmation]` | Table complète des événements |
| `[programmation_en_cours]` | Événement en cours (rien s'il n'y a rien). Attributs : `heading="..."` (gros titre centré), `background="https://…"` (image d'arrière-plan) |

### Utiliser un shortcode dans une page

1. Ouvrir la page à modifier.
2. En mode **Texte/Code** (ou dans un bloc **Shortcode**), saisir par exemple `[programmation type="service"]`.
3. Publier / Mettre à jour.

### Partage (1.7.0)

Cocher **Partage** dans la page d’administration **Programmation** pour ajouter des boutons sur chaque événement et sous la table : copier le lien, Facebook, X, e-mail et fichier calendrier `.ics`. Aucun appel réseau sortant, aucune table supplémentaire — un seul réglage dans `wp_options`, supprimé à la désinstallation.

### Utiliser le widget

1. Aller dans **Apparence → Widgets**.
2. Glisser le widget **Programmation** dans la barre latérale.
3. Choisir l’affichage : table complète, événement en cours ou formulaire d’ajout.
4. Facultatif : filtrer par type (`Normal` / `Service`) ou par jour, définir l’accès au formulaire, et pour l’événement en cours : une URL d’image d’arrière-plan (un voile clair garde le texte lisible).
5. Enregistrer.

### Formulaire

Le formulaire (admin et shortcode) demande deux blocs :

- **Début** : date + heure de l'Est ;
- **Fin** : date + heure de l'Est (peut être un autre jour).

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

`réunion`, `jour` (date de début), `jour_fin` (date de fin), `heure_est` (plage `HH:MM–HH:MM`), `heure_paris`, `thématique`, `type` (Normal, Atélier, Service, Groupe de travail, Activité), `salle` (physique, vidéoconférence, hybride), `lien`, `created_at`.

Toutes les heures de Paris sont calculées avec `America/Toronto` et `Europe/Paris`.

## Installation

1. Téléverser le ZIP dans **Extensions → Ajouter → Téléverser une extension**.
2. Activer le plugin (la table MySQL est créée vide).
3. Insérer `[programmation_form]` ou `[programmation]` dans une page.

## phpMyAdmin

Table : `wp_programmation_evenements` (remplacer `wp_` par le préfixe réel du site).

La désactivation conserve les données. La suppression du plugin supprime la table via `uninstall.php`.

## Import local facultatif

Aucun événement n'est inclus dans le plugin public. Pour importer des données en masse :

1. Déposer un fichier `programmation-import-data.php` dans `wp-content/plugins/csj-programmation/`.
2. Ouvrir le menu **Programmation** : le bouton **Importer les événements (fichier de données)** apparaît.
3. Cliquer sur le bouton. L'import est relançable sans doublon.
4. Supprimer le fichier de données après l'import.

Le plugin utilise `$wpdb` et les constantes `DB_*` fournies par WordPress : aucun identifiant à saisir.

## Créer un nouveau shortcode ou un widget (développement)

Un shortcode s’enregistre avec `add_shortcode()` et sa fonction **retourne** une chaîne HTML.

Un widget s’enregistre avec `widgets_init` et une classe qui étend `WP_Widget` avec `__construct()`, `widget()`, `form()` et `update()`. Voir `wp-programmation.php` et `class-widget.php`.

## Visuels WordPress.org

L’icône `icon-128x128.png` et la bannière `banner-772x250.png` ne font **pas** partie du ZIP du plugin : elles sont conservées dans `wordpress-org-assets\` et seront envoyées séparément dans le dossier SVN `assets/` après approbation, comme l’exige le répertoire.

## Licence et copyright

© 2026 Klodd65 — **CSJ Programmation**. Tous les fichiers de cet ouvrage (PHP, CSS, JavaScript, fichiers de traduction et documentation) sont publiés sous licence **GPL v2 ou ultérieure** (GNU General Public License, version 2 ou toute version ultérieure).
