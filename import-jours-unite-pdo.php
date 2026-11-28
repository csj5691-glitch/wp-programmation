<?php
/**
 * Import ponctuel des Jours d'unité dans la base MySQL avec PDO.
 *
 * Ce script utilise les constantes fournies par WordPress / Pressable :
 * DB_NAME, DB_USER, DB_PASSWORD, DB_HOST.
 * Aucun identifiant n'est écrit dans ce fichier.
 *
 * Utilisation :
 * 1. Laisser ce fichier dans wp-content/plugins/wp-programmation/.
 * 2. Ouvrir https://TON-SITE/wp-content/plugins/wp-programmation/import-jours-unite-pdo.php
 *    while logged in as administrator.
 * 3. SUPPRIMER le fichier après l'import.
 */

if ( ! file_exists( __DIR__ . '/../../../wp-load.php' ) ) {
	die( 'Impossible de charger WordPress.' );
}

require_once __DIR__ . '/../../../wp-load.php';

if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
	die( 'Accès réservé aux administrateurs.' );
}

$rows = require __DIR__ . '/jours-unite-data.php';
if ( ! is_array( $rows ) ) {
	die( 'Données introuvables.' );
}

$host   = DB_HOST;
$port   = '3306';
$socket = '';
if ( strpos( DB_HOST, ':' ) !== false ) {
	$parts = explode( ':', DB_HOST, 2 );
	if ( isset( $parts[1] ) && is_numeric( $parts[1] ) ) {
		$host = $parts[0];
		$port = $parts[1];
	} else {
		$host   = $parts[0];
		$socket = isset( $parts[1] ) ? $parts[1] : '';
	}
}

$dsn = $socket
	? 'mysql:unix_socket=' . $socket . ';dbname=' . DB_NAME . ';charset=utf8mb4'
	: 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . DB_NAME . ';charset=utf8mb4';

try {
	$pdo = new PDO( $dsn, DB_USER, DB_PASSWORD, array(
		PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
	) );
} catch ( PDOException $e ) {
	die( 'Connexion MySQL impossible : ' . htmlspecialchars( $e->getMessage(), ENT_QUOTES, 'UTF-8' ) );
}

$table  = $wpdb->prefix . 'programmation_evenements';
$find   = $pdo->prepare( "SELECT id FROM {$table} WHERE jour = :jour AND reunion = :reunion AND heure_est = :heure_est LIMIT 1" );
$insert = $pdo->prepare( "INSERT INTO {$table} (reunion, jour, heure_est, heure_paris, thematique, type, salle, lien) VALUES (:reunion, :jour, :heure_est, :heure_paris, :thematique, :type, :salle, :lien)" );
$update = $pdo->prepare( "UPDATE {$table} SET heure_paris = :heure_paris, thematique = :thematique, type = :type, salle = :salle, lien = :lien WHERE id = :id" );

$inserted = 0;
$updated  = 0;

foreach ( $rows as $r ) {
	$params = array(
		':reunion'     => $r['reunion'],
		':jour'        => $r['jour'],
		':heure_est'   => $r['heure_est'],
		':heure_paris' => isset( $r['heure_paris'] ) ? $r['heure_paris'] : '',
		':thematique'  => isset( $r['thematique'] ) ? $r['thematique'] : '',
		':type'        => isset( $r['type'] ) ? $r['type'] : 'Normal',
		':salle'       => isset( $r['salle'] ) ? $r['salle'] : 'Virtuel (Zoom)',
		':lien'        => isset( $r['lien'] ) ? $r['lien'] : 'https://zoom.us/j/2627121212',
	);

	$find->execute( array(
		':jour'      => $params[':jour'],
		':reunion'   => $params[':reunion'],
		':heure_est' => $params[':heure_est'],
	) );
	$id = $find->fetchColumn();

	if ( $id ) {
		$params[':id'] = $id;
		$update->execute( $params );
		$updated++;
	} else {
		$insert->execute( $params );
		$inserted++;
	}
}

echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Import Jours d’unité</title></head><body>';
echo '<h1>Import terminé</h1>';
echo '<p>' . (int) $inserted . ' événement(s) ajouté(s), ' . (int) $updated . ' mis à jour.</p>';
echo '<p style="color:#a00"><strong>Supprime maintenant ce fichier :</strong> wp-content/plugins/wp-programmation/import-jours-unite-pdo.php</p>';
echo '</body></html>';
