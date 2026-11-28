=== CSJ Programmation ===
Contributors: csj5691-glitch
Tags: events, calendar, schedule, shortcode, widget
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gère la programmation des réunions dans une table MySQL, avec formulaire d'administration, formulaire par shortcode et widget. Affiche l'heure de l'Est et de Paris.

== Description ==

Ce plugin crée une table MySQL vide à l'activation (`{préfixe}programmation_evenements`) et fournit une page « Programmation » pour ajouter, modifier et supprimer des événements. Il utilise les constantes WordPress `DB_NAME`, `DB_USER`, `DB_PASSWORD` et `DB_HOST` via `$wpdb` : aucun identifiant de base de données n'est stocké dans le plugin.

Champs : réunion, jour, heure de début et de fin (Est), heure de Paris (calculée automatiquement avec `America/Toronto` et `Europe/Paris`), thématique, type (Normal ou Service), salle et lien.

Shortcodes :

* `[programmation_form]` — formulaire d'ajout dans une page.
* `[programmation]` — table complète des événements.
* `[programmation_en_cours]` — événement en cours (ne renvoie **rien** s'il n'y a rien).

Attributs de `[programmation_form]` : `access="admin"` (défaut), `access="logged"`, `access="public"`, `title`, `button`.

Filtres de `[programmation]` : `type="service"`, `type="normal"`, `jour="2026-12-24"`, `jour="2026-12"`, `reunion="souper"`.

Un widget « Programmation » est également disponible : table, événement en cours ou formulaire, avec filtres facultatifs.

= Ce qui distingue ce plugin =

* **Double fuseau horaire** : l'heure de l'Est et l'heure de Paris sont calculées automatiquement, y compris les changements d'heure d'été.
* **Affichage conditionnel** : les shortcodes ne produisent aucun texte, ligne ou valeur inventée quand la base est vide ou qu'aucune réunion n'est en cours.
* **Import local facultatif** : si un fichier de données est déposé dans le dossier du plugin, un bouton d'import apparaît dans l'administration. Ce fichier n'est pas fourni avec le plugin.
* **Trois points d'entrée** : administration, formulaire par code court et widget, tous trois alimentant la même table.

== Installation ==

1. Téléverser le ZIP via Extensions → Ajouter → Téléverser une extension.
2. Activer le plugin.
3. Ouvrir le menu « Programmation » pour saisir des événements.
4. Ajouter `[programmation]` ou `[programmation_form]` dans une page, ou utiliser le widget.

== FAQ ==

= Comment ajouter le formulaire dans une page ? =
Ouvrir la page, passer en mode Texte/Code (ou utiliser un bloc Shortcode), saisir `[programmation_form]`, puis publier.

= Comment ajouter le widget ? =
Apparence → Widgets, glisser « Programmation » dans la barre latérale, choisir l'affichage et enregistrer.

= Où sont les données ? =
Dans la table MySQL `{préfixe}programmation_evenements`, visible dans phpMyAdmin. La désactivation conserve les données ; la suppression du plugin supprime la table.

= Faut-il créer un mot de passe MySQL ? =
Non. Le plugin utilise les constantes fournies par WordPress via `$wpdb`.

= Comment importer des événements en masse ? =
Déposer un fichier `programmation-import-data.php` dans le dossier du plugin. Le bouton d'import apparaît alors dans le menu « Programmation ». L'import est relançable sans créer de doublon. Retirer le fichier après l'import.

= Comment créer un shortcode ou un widget ? =
Un shortcode s'enregistre avec `add_shortcode()` et sa fonction retourne une chaîne HTML. Un widget s'enregistre avec `widgets_init` et une classe étendant `WP_Widget` (`__construct`, `widget`, `form`, `update`). Voir `wp-programmation.php` et `class-widget.php`.

= Où trouver les visuels du plugin ? =
Les fichiers `assets/icon-128x128.png` et `assets/banner-772x250.png` sont fournis dans le dépôt source.

== Changelog ==

= 1.5.0 =
* Nom simplifié : `CSJ Programmation`. Aucune donnée d'événement n'est incluse dans le plugin public.
* Import local facultatif via un fichier de données déposé dans le dossier du plugin, sans identifiant MySQL à saisir.

= 1.4.0 =
* Nom distinctif, domaine de traduction chargé et assainissement renforcé des champs de formulaire.

= 1.3.0 =
* Widget « Programmation » avec affichage table / en cours / formulaire et filtres.

= 1.2.0 =
* Ajout de la table MySQL et du bouton d'import via `$wpdb`.

= 1.1.0 =
* Shortcode `[programmation_form]` avec contrôle d'accès et anti-spam.

= 1.0.0 =
* Version initiale : table MySQL vide, formulaire admin, shortcodes.

== Upgrade Notice ==

= 1.5.0 =
Version publique générique : le nom devient « CSJ Programmation » et aucune donnée privée n'est embarquée. Mise à jour recommandée.
