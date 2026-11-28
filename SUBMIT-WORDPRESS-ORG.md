# Déposer « CSJ Programmation Jours d'unité » sur WordPress.org

Je ne peux pas faire la soumission à ta place : elle exige un compte wordpress.org et une validation par e-mail. Le plugin est préparé pour cela, mais **trois points restent de ta responsabilité** avant de cocher les cases du formulaire.

## 1. Vérifications préparées côté plugin

- `wp-programmation/readme.txt` est au format WordPress.org (sections standard, `Stable tag: 1.4.0`, licence GPLv2).
- Nom distinctif : `CSJ Programmation Jours d'unité` — le préfixe `CSJ` correspond à ton compte (`csj5691-glitch`), ce qui évite un nom générique et toute implication de marque tiers.
- Slug attendu d'après le nom : `csj-programmation-jours-unite` (recherche WordPress.org : 0 résultat pour « csj programmation » et « programmation jours unite »).
- Auteur du header : `csj5691-glitch` (pas de nom d'organisation tiers).
- Version cohérente : `1.4.0` dans `wp-programmation.php` et `Stable tag`.
- Code source public : https://github.com/csj5691-glitch/wp-programmation
- Domaine de traduction chargé et identique au slug.
- Toutes les entrées POST/GET utilisées sont assainies ; les actions admin utilisent nonce + `current_user_can('manage_options')` ; le formulaire public utilise nonce, contrôle d'accès et champ piège.
- Le script PDO autonome a été **retiré** : seul l'import via `$wpdb` reste, conformément aux pratiques WordPress.
- Icône et bannière générées depuis ton image, dans `assets/`.

## 2. Ce que tu dois encore faire (je ne peux pas le faire à ta place)

1. **Exécuter le plugin Plugin Check** sur un WordPress de test, corriger les erreurs éventuelles, puis cocher la case correspondante. Je n'ai pas d'environnement WordPress/PHP local : je ne peux pas affirmer que ce test a été fait.
2. **Prendre 1 à 3 captures d'écran** depuis un vrai site (menu Programmation, formulaire, table). Facultatif mais recommandé.
3. **Confirmer personnellement** les cases d'ownership et de conformité : elles engagent ton compte `csj5691@gmail.com`.

Si Plugin Check signale des « chaînes non traduites », ce sont des avertissements de style, pas des erreurs de sécurité ; tu peux les considérer comme des faux positifs pour un plugin monolangue, ou me demander de internationaliser les chaînes.

## 3. Soumission

Formulaire : https://wordpress.org/plugins/developers/add/

- **Name** : `CSJ Programmation Jours d'unité`
- **Slug** : `csj-programmation-jours-unite` (si WordPress propose un `-2`, tente la modification avant la revue)
- **Short description / Description** : voir `readme.txt`
- **License** : GPLv2 or later
- **ZIP** : `C:\Users\cs-je\jours-unite-wp\csj-programmation-jours-unite.zip`

## 4. Après approbation (SVN)

```bash
svn co https://plugins.svn.wordpress.org/csj-programmation-jours-unite/ csj-programmation-jours-unite-svn
cd csj-programmation-jours-unite-svn

cp -R /chemin/vers/csj-programmation-jours-unite/* trunk/

mkdir -p assets
# copier icon-128x128.png, banner-772x250.png et les captures dans assets/

svn add trunk/* assets/*
svn commit -m "Initial upload 1.4.0"

svn copy trunk tags/1.4.0
svn add tags
svn commit -m "Tag 1.4.0"
```

Le répertoire publie automatiquement le `trunk` à la version indiquée par `Stable tag`.

## 5. Mises à jour futures

1. Incrémenter `Version:` et `Stable tag:`.
2. Copier les fichiers dans `trunk/`, committer.
3. `svn copy trunk tags/<nouvelle-version>`, committer.

## 6. Points d'attention pour la revue

- Accès base via `$wpdb` et constantes WordPress : conforme.
- Aucune restriction de fonctionnalités, aucun éditeur de code, aucun téléchargement de code exécutable : conforme.
- Le fichier `jours-unite-import.sql` et `jours-unite-data.php` sont des exemples de données ; ils peuvent rester ou être retirés si les relecteurs le demandent.
- Différenciation à mettre en avant : double fuseau Est/Paris, absence de sortie vide, import reproductible, trois points d'entrée (admin/shortcode/widget) sur une seule table.
