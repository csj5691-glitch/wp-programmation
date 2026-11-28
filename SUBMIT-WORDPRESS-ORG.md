# Déposer « Programmation » sur le répertoire WordPress.org

Je ne peux pas faire la soumission à ta place : elle exige un compte wordpress.org et une validation par e-mail. En revanche, le plugin est préparé pour cela.

## 1. Vérifications faites

- `wp-programmation/readme.txt` est au format WordPress.org (sections standard, `Stable tag: 1.3.0`, licence GPLv2).
- Le slug `wp-programmation` semble disponible (aucun plugin portant ce slug dans le répertoire).
- Version du plugin : **1.3.0** (`const VERSION` et `Stable tag` cohérents).
- Code source public : https://github.com/csj5691-glitch/wp-programmation

## 2. Ce qu’il te faut

1. Un compte sur https://login.wordpress.org/register.php
2. Le formulaire de soumission : https://wordpress.org/plugins/developers/add/
3. Une icône de plugin (PNG 128×128) et idéalement une bannière 772×250 et 1–3 captures d’écran.

**Déjà générées à partir de ton image** (`C:\Users\cs-je\Downloads\wp-programmation.png`), dans le dossier `assets/` du dépôt :

- `assets/icon-128x128.png` (128×128) — icône obligatoire.
- `assets/banner-772x250.png` (772×250) — bannière suivie d’une version nette au centre.

Les captures d’écran restent à faire depuis un vrai site WordPress (menu Programmation, formulaire, table). Elles sont facultatives pour la soumission.

## 3. Soumission

Remplir le formulaire avec :

- **Name** : `Programmation — Jours d'unité`
- **Slug** : `wp-programmation`
- **Short description** : celle du `readme.txt`
- **Description** : section `== Description ==` du `readme.txt`
- **License** : GPLv2 or later
- **SVN URL** : elle te sera donnée après approbation, vraisemblablement
  `https://plugins.svn.wordpress.org/wp-programmation/`

## 4. Après approbation (SVN)

```bash
svn co https://plugins.svn.wordpress.org/wp-programmation/ wp-programmation-svn
cd wp-programmation-svn

# Copier le contenu du plugin dans trunk/
cp -R /chemin/vers/wp-programmation/* trunk/

# Ajouter les visuels dans assets/ (icon-128x128.png, banner-772x250.png, screenshot-1.png…)
mkdir -p assets

svn add trunk/* assets/*
svn commit -m "Initial upload 1.3.0"

# Créer le tag de version
svn copy trunk tags/1.3.0
svn add tags
svn commit -m "Tag 1.3.0"
```

Le répertoire WordPress.org publie automatiquement le `trunk` à la version indiquée par `Stable tag`.

## 5. Mises à jour futures

1. Incrémenter `Version:` dans `wp-programmation.php` et `Stable tag:` dans `readme.txt`.
2. Copier les fichiers dans `trunk/`, committer.
3. `svn copy trunk tags/<nouvelle-version>`, committer.

## 6. Points d’attention pour la revue

- Le plugin accède à la base via `$wpdb` (constants WordPress) : conforme.
- Le script `import-jours-unite-pdo.php` utilise PDO avec les mêmes constantes et exige un administrateur connecté. Si la revue le demande, tu peux le retirer de `trunk/` ; le bouton d’import dans l’administration suffit.
- Le SQL d’import et les données des Jours d’unité sont fournis à titre d’exemple ; ils peuvent rester ou être retirés selon la réponse des relecteurs.
