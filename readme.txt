=== Programmation — Jours d'unité ===
Contributors: NA Yamaska
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Gestion de la programmation des réunions dans une table MySQL, avec formulaire d'administration et shortcodes d'affichage.

== Description ==

Ce plugin crée une table MySQL vide à l'activation (`wp_programmation_evenements`, où `wp_` est le préfixe WordPress) et fournit une page « Programmation » dans l'administration pour ajouter, modifier et supprimer des événements.

Champs : réunion, jour, heure de début et de fin (Est), heure de Paris (calculée automatiquement), thématique, type (Normal ou Service), salle et lien. La table est directement visible et modifiable dans phpMyAdmin.

Toutes les heures de Paris sont calculées avec les fuseaux `America/Toronto` et `Europe/Paris` (heures d'été incluses).

== Utilisation ==

* Page admin : « Programmation » (réservé aux administrateurs).
* Shortcode : `[programmation_form]` — formulaire d'ajout directement dans une page.
* Widget : « Programmation » — table, événement en cours ou formulaire dans une colonne.
* Shortcode : `[programmation]` — table complète.
* Shortcode : `[programmation_en_cours]` — événement en cours, rien si aucun.
* Les shortcodes ne renvoient rien quand la base est vide.

Filtres de `[programmation]` : `type="service"` ou `type="normal"`, `jour="2026-12-24"` (ou `jour="2026-12"`), `reunion="souper"`. Combinaisons possibles.

Attributs de `[programmation_form]` :
* `access="admin"` (défaut) : réservé aux administrateurs.
* `access="logged"` : utilisateurs connectés.
* `access="public"` : tout le monde (avec un champ piège anti-spam).
* `title="..."` et `button="..."` pour personnaliser les libellés.

Exemple : `[programmation_form access="logged" title="Proposer une réunion" button="Envoyer"]`

== Créer un shortcode ou un widget ==

Pour insérer un shortcode dans une page : ouvrir la page, passer en mode Texte/Code (ou utiliser un bloc Shortcode), saisir le code court, puis publier.

Pour ajouter le widget : Apparence → Widgets, glisser « Programmation » dans la barre latérale, choisir l'affichage (table, événement en cours ou formulaire), puis enregistrer.

Côté développement, un shortcode s'enregistre avec `add_shortcode( 'nom', $callback )` et retourne une chaîne HTML. Un widget s'enregistre avec `widgets_init` et une classe étendant `WP_Widget` avec les méthodes `__construct`, `widget`, `form` et `update`. Voir `wp-programmation.php` et `class-widget.php`.

== Installation ==

1. Téléverser `wp-programmation.zip` dans Extensions → Ajouter → Téléverser une extension.
2. Activer le plugin : la table MySQL est créée vide.
3. Ouvrir le menu « Programmation » pour saisir les événements.
4. Ajouter `[programmation]` dans une page pour afficher la programmation.

== Base de données ==

Table : `{préfixe}programmation_evenements`

Colonnes : `id`, `reunion`, `jour`, `heure_est`, `heure_paris`, `thematique`, `type`, `salle`, `lien`, `created_at`.

La désactivation conserve les données. La suppression du plugin supprime la table (fichier `uninstall.php`).

== Changelog ==

= 1.3.0 =
* Widget « Programmation » avec affichage table / en cours / formulaire et filtres.
* Instructions détaillées pour créer un shortcode et un widget.

= 1.2.0 =
* Import des 100 réunions des Jours d'unité depuis l'administration, sans phpMyAdmin ni identifiants à saisir.
* Script PDO facultatif utilisant les constantes DB_* de WordPress/Pressable.

= 1.1.0 =
* Shortcode `[programmation_form]` avec contrôle d'accès et anti-spam.

= 1.0.0 =
* Version initiale : table MySQL vide, formulaire admin, shortcodes.
