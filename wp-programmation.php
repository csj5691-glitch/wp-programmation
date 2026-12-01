<?php
/**
 * Plugin Name:       CSJ Programmation
 * Plugin URI:        https://github.com/csj5691-glitch/wp-programmation
 * Description:       Gestion de la programmation dans une table MySQL : formulaire d'administration, formulaire par shortcode, widget, import facultatif de données locales et calcul automatique de l'heure de Paris.
 * Version:           1.9.8
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Klodd65
 * License:           GPL v2 or later
 * Text Domain:       csj-programmation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-share.php';

final class WP_Programmation {

	const VERSION   = '1.9.8';
	const SLUG      = 'csj-programmation';
	const CAP       = 'manage_options';
	const NONCE     = 'wp_programmation_nonce';
	const ACTION    = 'wp_programmation_save';
	const ZOOM      = 'https://zoom.us/j/2627121212';
	const TZ_COOKIE = 'wpprog_tz_optin';

	/** @var string|null */
	private static $table = null;


	/**
	 * Register hooks.
	 */
	public static function boot() {
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		add_action( 'init', array( __CLASS__, 'handle_front_submission' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_enqueue' ) );
		add_shortcode( 'programmation_form', array( __CLASS__, 'sc_form' ) );
		add_shortcode( 'programmation', array( __CLASS__, 'sc_table' ) );
		add_shortcode( 'programmation_en_cours', array( __CLASS__, 'sc_current' ) );
		WP_Programmation_Share::init();
	}

	/**
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		if ( null === self::$table ) {
			self::$table = $wpdb->prefix . 'programmation_evenements';
		}
		return self::$table;
	}

	/**
	 * Create the (empty) MySQL table on activation.
	 */
	public static function activate() {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reunion varchar(255) NOT NULL,
			jour date NOT NULL,
			jour_fin date NULL,
			heure_est varchar(10) NOT NULL,
			heure_est_fin varchar(10) NOT NULL DEFAULT '',
			heure_paris varchar(10) NOT NULL,
			heure_paris_fin varchar(10) NOT NULL DEFAULT '',
			debut_est datetime NULL,
			fin_est datetime NULL,
			debut_utc datetime NULL,
			fin_utc datetime NULL,
			thematique text NULL,
			type varchar(30) NOT NULL DEFAULT 'Normal',
			salle varchar(255) NOT NULL DEFAULT '',
			lien varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY jour (jour),
			KEY jour_fin (jour_fin),
			KEY type (type)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		self::migrate_legacy_data();
		update_option( 'wpprog_db_version', self::VERSION );
	}

	/**
	 * Add the end-date column when an existing installation is upgraded.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'wpprog_db_version' ) === self::VERSION ) {
			return;
		}
		self::activate();
	}

	/**
	 * Split the legacy "HH:MM–HH:MM" ranges into separate columns.
	 *
	 * @return void
	 */
	private static function migrate_legacy_data() {
		global $wpdb;
		$table = self::table();

		$wpdb->query( "UPDATE {$table} SET jour_fin = jour WHERE jour_fin IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name comes from $wpdb->prefix; no user input.

		$rows = $wpdb->get_results( "SELECT id, heure_est, heure_paris, heure_est_fin, heure_paris_fin FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$data = array();
			$est_parts = explode( '–', (string) $row['heure_est'] );
			if ( 2 === count( $est_parts ) && '' === (string) $row['heure_est_fin'] ) {
				$data['heure_est']     = self::normalize_time( trim( $est_parts[0] ) );
				$data['heure_est_fin'] = self::normalize_time( trim( $est_parts[1] ) );
			}
			$paris_parts = explode( '–', (string) $row['heure_paris'] );
			if ( 2 === count( $paris_parts ) && '' === (string) $row['heure_paris_fin'] ) {
				$data['heure_paris']     = self::normalize_time( trim( $paris_parts[0] ) );
				$data['heure_paris_fin'] = self::normalize_time( trim( $paris_parts[1] ) );
			}
			if ( empty( $data ) ) {
				continue;
			}
			$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ), array_fill( 0, count( $data ), '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
		}

	// Populate merged datetime columns from the legacy date/time fields.
	global $wpdb;
	$table2 = self::table();
	$rows2 = $wpdb->get_results( "SELECT id, jour, jour_fin, heure_est, heure_est_fin, debut_est FROM {$table2}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
	if ( is_array( $rows2 ) ) {
		$est_tz = new DateTimeZone( 'America/Toronto' );
		$par_tz = new DateTimeZone( 'Europe/Paris' );
		foreach ( $rows2 as $row ) {
			if ( ! empty( $row['debut_est'] ) ) {
				continue;
			}
			$jour = isset( $row['jour'] ) ? (string) $row['jour'] : '';
			$jour_fin = self::valid_date( isset( $row['jour_fin'] ) ? $row['jour_fin'] : '' ) ? (string) $row['jour_fin'] : $jour;
			$start = isset( $row['heure_est'] ) ? (string) $row['heure_est'] : '';
			$end   = isset( $row['heure_est_fin'] ) ? (string) $row['heure_est_fin'] : $start;
			if ( '' === $start ) {
				continue;
			}
			try {
				$s = new DateTimeImmutable( $jour . ' ' . self::normalize_time( $start ), $est_tz );
				$e = new DateTimeImmutable( $jour_fin . ' ' . self::normalize_time( $end ), $est_tz );
				if ( $e <= $s ) {
					$e = $e->modify( '+1 day' );
				}
				$utc_tz = new DateTimeZone( 'UTC' );
				$data = array(
					'debut_est'   => $s->format( 'Y-m-d H:i:s' ),
					'fin_est'     => $e->format( 'Y-m-d H:i:s' ),
					'debut_utc'   => $s->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
					'fin_utc'     => $e->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
				);
				$wpdb->update( $table2, $data, array( 'id' => (int) $row['id'] ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
			} catch ( Exception $ex ) {
				continue;
			}
		}
		}
	}

	/**
	 * @return array
	 */
	private static function events() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY jour ASC, heure_est ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param int $id
	 * @return array|null
	 */
	public static function event( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Accent-insensitive lowercase helper.
	 *
	 * @param string $s
	 * @return string
	 */
	private static function norm( $s ) {
		$s = function_exists( 'remove_accents' ) ? remove_accents( (string) $s ) : (string) $s;
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return trim( $s );
	}

	/**
	 * Compute Paris times from an Eastern range.
	 *
	 * @param string $jour     Start date, YYYY-MM-DD.
	 * @param string $start    HH:MM
	 * @param string $end      HH:MM
	 * @param string $jour_fin End date, YYYY-MM-DD (optional).
	 * @return string
	 */
	private static function paris_range( $jour, $start, $end, $jour_fin = '' ) {
		try {
			$est     = new DateTimeZone( 'America/Toronto' );
			$par     = new DateTimeZone( 'Europe/Paris' );
			$end_day = self::valid_date( $jour_fin ) && $jour_fin > $jour ? $jour_fin : $jour;
			$s       = new DateTimeImmutable( $jour . ' ' . self::normalize_time( $start ), $est );
			$e       = new DateTimeImmutable( $end_day . ' ' . self::normalize_time( $end ), $est );
			if ( $e <= $s ) {
				$e = $e->modify( '+1 day' );
			}
			return $s->setTimezone( $par )->format( 'H:i' ) . '–' . $e->setTimezone( $par )->format( 'H:i' );
		} catch ( Exception $ex ) {
			return '';
		}
	}

	/**
	 * Convert one Eastern wall-clock time to Paris time.
	 *
	 * @param string $jour YYYY-MM-DD
	 * @param string $time HH:MM
	 * @return string
	 */
	private static function paris_time( $jour, $time ) {
		try {
			$est = new DateTimeZone( 'America/Toronto' );
			$par = new DateTimeZone( 'Europe/Paris' );
			$dt  = new DateTimeImmutable( $jour . ' ' . $time . ':00', $est );
			return $dt->setTimezone( $par )->format( 'H:i' );
		} catch ( Exception $ex ) {
			return '';
		}
	}

	/**
	 * Convert an Eastern wall-clock range into two UTC instants.
	 *
	 * The browser then converts those instants into the visitor's own
	 * timezone with the native Intl API (no external service, no IP lookup).
	 *
	 * @param string $jour     Start date, YYYY-MM-DD.
	 * @param string $range    HH:MM–HH:MM
	 * @param string $jour_fin End date, YYYY-MM-DD (optional).
	 * @return array [start ISO-8601 UTC, end ISO-8601 UTC]
	 */
	private static function utc_range( $jour, $range, $jour_fin = '' ) {
		$parts = explode( '–', (string) $range );
		if ( 2 !== count( $parts ) ) {
			return array( '', '' );
		}
		$start   = trim( $parts[0] );
		$end     = trim( $parts[1] );
		$end_day = self::valid_date( $jour_fin ) && $jour_fin > $jour ? $jour_fin : $jour;
		if ( ! self::valid_date( $jour ) || ! self::valid_time( $start ) || ! self::valid_time( $end ) ) {
			return array( '', '' );
		}

		try {
			$est = new DateTimeZone( 'America/Toronto' );
			$utc = new DateTimeZone( 'UTC' );
			$s   = new DateTimeImmutable( $jour . ' ' . self::normalize_time( $start ), $est );
			$e   = new DateTimeImmutable( $end_day . ' ' . self::normalize_time( $end ), $est );
			if ( $e <= $s ) {
				$e = $e->modify( '+1 day' );
			}
			return array(
				$s->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
				$e->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
			);
		} catch ( Exception $ex ) {
			return array( '', '' );
		}
	}

	/**
	 * Read the visitor timezone from the first-party cookie written by the
	 * browser. Only valid IANA identifiers are accepted. No IP lookup, no
	 * external service: the cookie contains nothing but the timezone name.
	 *
	 * @return string Timezone identifier, or an empty string.
	 */
	public static function visitor_timezone() {
		if ( empty( $_COOKIE[ self::TZ_COOKIE ] ) ) {
			return '';
		}

		$tzid = sanitize_text_field( wp_unslash( $_COOKIE[ self::TZ_COOKIE ] ) );
		if ( '' === $tzid || strlen( $tzid ) > 64 || ! preg_match( '#^[A-Za-z0-9_/+:-]+$#', $tzid ) ) {
			return '';
		}

		try {
			new DateTimeZone( $tzid );
			return $tzid;
		} catch ( Exception $ex ) {
			return '';
		}
	}

	/**
	 * Format an Eastern range in the visitor timezone.
	 *
	 * Used server-side when the cookie is already present, so the first paint
	 * is correct. JavaScript performs the same conversion when the cookie is
	 * being created for the first time.
	 *
	 * @param string $jour     Start date, YYYY-MM-DD.
	 * @param string $range    HH:MM–HH:MM
	 * @param string $tzid     Valid IANA timezone.
	 * @param string $jour_fin End date, YYYY-MM-DD (optional).
	 * @return array [start H:i, end H:i]
	 */
	/**
	 * Convert an event's Eastern start/end instants to UTC.
	 *
	 * @param array $event
	 * @return array [start ISO-8601 UTC, end ISO-8601 UTC]
	 */
	private static function utc_range_event( $event ) {
		$start_utc = isset( $event['debut_utc'] ) ? (string) $event['debut_utc'] : '';
		$end_utc   = isset( $event['fin_utc'] ) ? (string) $event['fin_utc'] : '';

		if ( '' !== $start_utc && '' !== $end_utc ) {
			try {
				$s = new DateTimeImmutable( $start_utc, new DateTimeZone( 'UTC' ) );
				$e = new DateTimeImmutable( $end_utc, new DateTimeZone( 'UTC' ) );
				if ( $e <= $s ) {
					$e = $e->modify( '+1 day' );
				}
				return array(
					$s->format( 'Y-m-d\TH:i:s\Z' ),
					$e->format( 'Y-m-d\TH:i:s\Z' ),
				);
			} catch ( Exception $ex ) {
			}
		}

		// Fallback for rows created before 1.9.6.
		$jour     = isset( $event['jour'] ) ? (string) $event['jour'] : '';
		$end_day  = self::end_date( $event );
		$start    = isset( $event['heure_est'] ) ? (string) $event['heure_est'] : '';
		$end      = isset( $event['heure_est_fin'] ) ? (string) $event['heure_est_fin'] : '';
		if ( '' === $end ) {
			$end = $start;
		}
		if ( ! self::valid_date( $jour ) || ! self::valid_time( $start ) || ! self::valid_time( $end ) ) {
			return array( '', '' );
		}

		try {
			$est = new DateTimeZone( 'America/Toronto' );
			$utc = new DateTimeZone( 'UTC' );
			$s   = new DateTimeImmutable( $jour . ' ' . self::normalize_time( $start ), $est );
			$e   = new DateTimeImmutable( $end_day . ' ' . self::normalize_time( $end ), $est );
			if ( $e <= $s ) {
				$e = $e->modify( '+1 day' );
			}
			return array(
				$s->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
				$e->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
			);
		} catch ( Exception $ex ) {
			return array( '', '' );
		}
	}

	/**
	 * Convert an event's Eastern range to the visitor timezone.
	 *
	 * @param array  $event
	 * @param string $tzid
	 * @return array [start H:i, end H:i]
	 */
	private static function visitor_range_event( $event, $tzid ) {
		$utc = self::utc_range_event( $event );
		if ( '' === $utc[0] || '' === $utc[1] ) {
			return array( '', '' );
		}

		try {
			$tz = new DateTimeZone( $tzid );
			$s  = ( new DateTimeImmutable( $utc[0] ) )->setTimezone( $tz );
			$e  = ( new DateTimeImmutable( $utc[1] ) )->setTimezone( $tz );
			return array( $s->format( 'H:i' ), $e->format( 'H:i' ) );
		} catch ( Exception $ex ) {
			return array( '', '' );
		}
	}

	/**
	 * @param string $v
	 * @return bool
	 */
	private static function valid_time( $v ) {
		return (bool) preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $v );
	}

	/**
	 * Normalize a time value to HH:MM:SS.
	 *
	 * @param string $v
	 * @return string
	 */
	private static function normalize_time( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ) {
			$v .= ':00';
		}
		return $v;
	}

	/**
	 * @param string $v
	 * @return bool
	 */
	private static function valid_date( $v ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * End date of an event, with a fallback for rows created before 1.9.0.
	 *
	 * @param array $event
	 * @return string
	 */
	public static function end_date( $event ) {
		$jour = isset( $event['jour'] ) ? (string) $event['jour'] : '';
		$fin  = isset( $event['jour_fin'] ) ? (string) $event['jour_fin'] : '';
		return self::valid_date( $fin ) && $fin > $jour ? $fin : $jour;
	}

	/**
	 * Human-readable day label, showing both dates for a multi-day event.
	 *
	 * @param array $event
	 * @return string
	 */
	public static function day_label( $event ) {
		$jour = isset( $event['jour'] ) ? (string) $event['jour'] : '';
		$fin  = self::end_date( $event );
		return $fin !== $jour ? $jour . ' → ' . $fin : $jour;
	}

	/**
	 * Normalize an arbitrary type value to one of the allowed ones.
	 *
	 * @param string $value
	 * @return string
	 */
	public static function allowed_type( $value ) {
		$map = array(
			'normal'            => 'Normal',
			'atelier'           => 'Atélier',
			'service'           => 'Service',
			'groupe de travail' => 'Groupe de travail',
			'activite'          => 'Activité',
		);
		$key = self::norm( (string) $value );
		return isset( $map[ $key ] ) ? $map[ $key ] : 'Normal';
	}

	/**
	 * Register the « Programmation » widget.
	 */
	public static function register_widget() {
		require_once plugin_dir_path( __FILE__ ) . 'class-widget.php';
		register_widget( 'WP_Programmation_Widget' );
	}

	/**
	 * Register admin page.
	 */
	public static function admin_menu() {
		add_menu_page(
			'Programmation',
			'Programmation',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'admin_page' ),
			'dashicons-calendar-alt',
			30
		);
	}

	/**
	 * @param string $hook
	 */
	public static function admin_enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'wp-programmation-admin', plugins_url( 'css/programmation.css', __FILE__ ), array(), self::VERSION );
	}

	/**
	 * Front-end assets.
	 */
	public static function front_enqueue() {
		wp_enqueue_style( 'wp-programmation-front', plugins_url( 'css/programmation.css', __FILE__ ), array(), self::VERSION );
		wp_enqueue_script( 'wp-programmation-front', plugins_url( 'js/programmation.js', __FILE__ ), array(), self::VERSION, true );
	}

	/**
	 * Handle add / edit / delete.
	 */
	public static function handle_actions() {
		if ( ! isset( $_POST['wp_programmation_action'] ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		check_admin_referer( self::ACTION, self::NONCE );

		global $wpdb;
		$table  = self::table();
		$action = sanitize_key( $_POST['wp_programmation_action'] );
		$notice = 'error';

		if ( 'delete' === $action ) {
			$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
			if ( $id > 0 ) {
				$done = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
				$notice = false !== $done ? 'deleted' : 'error';
			}
		} elseif ( 'import_data' === $action ) {
			$result = self::import_data();
			$notice = false !== $result ? 'imported' : 'error';
			if ( is_array( $result ) ) {
				$notice = 'imported_' . $result['inserted'] . '_' . $result['updated'];
			}
		} else {
			$reunion    = isset( $_POST['reunion'] ) ? sanitize_text_field( wp_unslash( $_POST['reunion'] ) ) : '';
			$jour       = isset( $_POST['jour'] ) ? sanitize_text_field( wp_unslash( $_POST['jour'] ) ) : '';
			$jour_fin_r = isset( $_POST['jour_fin'] ) ? sanitize_text_field( wp_unslash( $_POST['jour_fin'] ) ) : '';
			$start      = self::normalize_time( isset( $_POST['heure_debut'] ) ? sanitize_text_field( wp_unslash( $_POST['heure_debut'] ) ) : '' );
			$end        = self::normalize_time( isset( $_POST['heure_fin'] ) ? sanitize_text_field( wp_unslash( $_POST['heure_fin'] ) ) : '' );
			$jour_fin   = $jour;

			// Older cached forms do not submit jour_fin: default to the start date.
			if ( '' !== $jour_fin_r ) {
				$jour_fin = self::valid_date( $jour_fin_r ) && $jour_fin_r >= $jour ? $jour_fin_r : '';
			}

			if ( '' !== $reunion && self::valid_date( $jour ) && '' !== $jour_fin && self::valid_time( $start ) && self::valid_time( $end ) ) {
				$type_raw = isset( $_POST['type'] ) ? self::norm( sanitize_text_field( wp_unslash( $_POST['type'] ) ) ) : '';
				$allowed_types = array(
					'normal'            => 'Normal',
					'atelier'           => 'Atélier',
					'service'           => 'Service',
					'groupe de travail' => 'Groupe de travail',
					'activite'          => 'Activité',
				);
				$type = isset( $allowed_types[ $type_raw ] ) ? $allowed_types[ $type_raw ] : 'Normal';
				$salle  = isset( $_POST['salle'] ) ? sanitize_text_field( wp_unslash( $_POST['salle'] ) ) : '';
				$lien   = isset( $_POST['lien'] ) ? esc_url_raw( wp_unslash( $_POST['lien'] ) ) : '';
				$themat = isset( $_POST['thematique'] ) ? sanitize_textarea_field( wp_unslash( $_POST['thematique'] ) ) : '';

				$est_tz = new DateTimeZone( 'America/Toronto' );
				$par_tz = new DateTimeZone( 'Europe/Paris' );
				$s = new DateTimeImmutable( $jour . ' ' . $start, $est_tz );
				$e = new DateTimeImmutable( $jour_fin . ' ' . $end, $est_tz );
				if ( $e <= $s ) {
					$e = $e->modify( '+1 day' );
				}
				$data = array(
					'reunion'          => $reunion,
					'jour'             => $jour,
					'jour_fin'         => $jour_fin,
					'heure_est'        => $start,
					'heure_est_fin'    => $end,
					'heure_paris'      => $s->setTimezone( $par_tz )->format( 'H:i:s' ),
					'heure_paris_fin'  => $e->setTimezone( $par_tz )->format( 'H:i:s' ),
					'debut_est'        => $s->format( 'Y-m-d H:i:s' ),
					'fin_est'          => $e->format( 'Y-m-d H:i:s' ),
					'debut_utc'        => $s->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'fin_utc'          => $e->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'thematique'  => $themat,
					'type'        => $type,
					'salle'       => $salle,
					'lien'        => $lien,
				);
				$formats = array_fill( 0, count( $data ), '%s' );
				$id      = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;

				if ( $id > 0 ) {
					$done   = $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
					$notice = false !== $done ? 'updated' : 'error';
				} else {
					$done   = $wpdb->insert( $table, $data, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
					$notice = false !== $done ? 'added' : 'error';
				}
			}
		}

		wp_safe_redirect( add_query_arg( 'wp_programmation_notice', $notice, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Admin notices.
	 */
	public static function notices() {
		if ( ! isset( $_GET['wp_programmation_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag, no state change.
			return;
		}
		$notice  = sanitize_key( $_GET['wp_programmation_notice'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag, no state change.

		if ( 0 === strpos( $notice, 'imported_' ) ) {
			$parts = explode( '_', $notice );
			$label = sprintf(
				'Import terminé : %d événement(s) ajouté(s), %d mis à jour.',
				isset( $parts[1] ) ? (int) $parts[1] : 0,
				isset( $parts[2] ) ? (int) $parts[2] : 0
			);
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $label ) . '</p></div>';
			return;
		}

		$labels  = array(
			'added'   => 'Événement ajouté.',
			'updated' => 'Événement mis à jour.',
			'deleted' => 'Événement supprimé.',
			'error'   => 'Enregistrement impossible : vérifie les champs ou la table MySQL.',
		);
		if ( ! isset( $labels[ $notice ] ) ) {
			return;
		}
		$class = 'error' === $notice ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $labels[ $notice ] ) . '</p></div>';
	}

	/**
	 * Import optional local event data into MySQL.
	 *
	 * The data file is NOT shipped with the public plugin. When present,
	 * it is read from the plugin folder. Uses $wpdb, which reads the DB_*
	 * constants provided by WordPress (no credentials stored in the plugin).
	 *
	 * @return array|false
	 */
	private static function import_data() {
		$file = plugin_dir_path( __FILE__ ) . 'programmation-import-data.php';
		if ( ! file_exists( $file ) ) {
			return false;
		}
		$rows = require $file;
		if ( ! is_array( $rows ) ) {
			return false;
		}

		global $wpdb;
		$table    = self::table();
		$inserted = 0;
		$updated  = 0;

		foreach ( $rows as $r ) {
			if ( ! isset( $r['reunion'], $r['jour'], $r['heure_est'] ) ) {
				continue;
			}
			$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE jour = %s AND reunion = %s AND heure_est = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; values use %s placeholders.
					$r['jour'],
					$r['reunion'],
					$r['heure_est']
				)
			);

			$jour_fin = isset( $r['jour_fin'] ) && self::valid_date( $r['jour_fin'] ) && $r['jour_fin'] >= $r['jour'] ? $r['jour_fin'] : $r['jour'];

			$est_parts = explode( '–', (string) $r['heure_est'] );
			$est_start = self::normalize_time( isset( $est_parts[0] ) ? trim( $est_parts[0] ) : '' );
			$est_end   = self::normalize_time( isset( $est_parts[1] ) ? trim( $est_parts[1] ) : $est_start );

			$paris_parts = explode( '–', isset( $r['heure_paris'] ) ? (string) $r['heure_paris'] : '' );
			$paris_start = self::normalize_time( isset( $paris_parts[0] ) ? trim( $paris_parts[0] ) : '' );
			$paris_end   = self::normalize_time( isset( $paris_parts[1] ) ? trim( $paris_parts[1] ) : $paris_start );

			$est_tz = new DateTimeZone( 'America/Toronto' );
			$par_tz = new DateTimeZone( 'Europe/Paris' );
			try {
				$s = new DateTimeImmutable( $r['jour'] . ' ' . $est_start, $est_tz );
				$e = new DateTimeImmutable( $jour_fin . ' ' . $est_end, $est_tz );
				if ( $e <= $s ) { $e = $e->modify( '+1 day' ); }
				$debut_est   = $s->format( 'Y-m-d H:i:s' );
				$fin_est     = $e->format( 'Y-m-d H:i:s' );
				$debut_paris = $s->setTimezone( $par_tz )->format( 'Y-m-d H:i:s' );
				$fin_paris   = $e->setTimezone( $par_tz )->format( 'Y-m-d H:i:s' );
			} catch ( Exception $ex ) {
				$debut_est = $fin_est = $debut_paris = $fin_paris = '';
			}

			$data = array(
				'reunion'          => sanitize_text_field( $r['reunion'] ),
				'jour'             => sanitize_text_field( $r['jour'] ),
				'jour_fin'         => sanitize_text_field( $jour_fin ),
				'heure_est'        => sanitize_text_field( $est_start ),
				'heure_est_fin'    => sanitize_text_field( $est_end ),
				'heure_paris'      => sanitize_text_field( $paris_start ),
				'heure_paris_fin'  => sanitize_text_field( $paris_end ),
				'debut_est'        => $debut_est,
				'fin_est'          => $fin_est,
				'debut_utc'        => ( '' !== $debut_est ) ? ( new DateTime( $debut_est, new DateTimeZone( 'America/Toronto' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '',
				'fin_utc'          => ( '' !== $fin_est ) ? ( new DateTime( $fin_est, new DateTimeZone( 'America/Toronto' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '',
				'thematique'  => sanitize_textarea_field( isset( $r['thematique'] ) ? $r['thematique'] : '' ),
				'type'        => self::allowed_type( isset( $r['type'] ) ? $r['type'] : 'Normal' ),
				'salle'       => sanitize_text_field( isset( $r['salle'] ) ? $r['salle'] : '' ),
				'lien'        => esc_url_raw( isset( $r['lien'] ) ? $r['lien'] : '' ),
			);
			$formats = array_fill( 0, count( $data ), '%s' );

			if ( $id ) {
				$wpdb->update( $table, $data, array( 'id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
				$updated++;
			} else {
				$wpdb->insert( $table, $data, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
				$inserted++;
			}
		}

		return array( 'inserted' => $inserted, 'updated' => $updated );
	}

	/**
	 * Admin page.
	 */
	public static function admin_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$events = self::events();
		$edit   = null;
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag, no state change.
			$edit = self::event( (int) $_GET['edit'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag, no state change.
		}

		$v = function ( $key, $default = '' ) use ( $edit ) {
			return $edit && isset( $edit[ $key ] ) ? $edit[ $key ] : $default;
		};

		$start = '';
		$end   = '';
		if ( $edit && isset( $edit['heure_est'] ) ) {
			$parts = explode( '–', $edit['heure_est'] );
			$start = isset( $parts[0] ) ? $parts[0] : '';
			$end   = isset( $parts[1] ) ? $parts[1] : '';
		}
		$end_day = $edit ? self::end_date( $edit ) : '';
		?>
		<div class="wrap wpprog-admin">
			<h1>Programmation</h1>
			<p>Les événements sont enregistrés dans la table MySQL <code><?php echo esc_html( self::table() ); ?></code>, visible dans phpMyAdmin.</p>

			<?php if ( file_exists( plugin_dir_path( __FILE__ ) . 'programmation-import-data.php' ) ) : ?>
				<form method="post" action="" class="wpprog-import">
					<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
					<input type="hidden" name="wp_programmation_action" value="import_data" />
					<?php submit_button( 'Importer les événements (fichier de données)', 'secondary' ); ?>
					<span class="description">Relançable sans doublon : les événements déjà présents sont mis à jour.</span>
				</form>
			<?php endif; ?>

			<h2><?php echo $edit ? 'Modifier l’événement' : 'Ajouter un événement'; ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
				<input type="hidden" name="wp_programmation_action" value="save" />
				<?php if ( $edit ) : ?>
					<input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>" />
				<?php endif; ?>
				<table class="form-table wpprog-form">
					<tbody>
						<tr>
							<th scope="row"><label for="wpprog_reunion">Réunion</label></th>
							<td><input type="text" id="wpprog_reunion" name="reunion" class="regular-text" required value="<?php echo esc_attr( $v( 'reunion' ) ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_jour">Début (heure de l’Est)</label></th>
							<td>
								<input type="date" id="wpprog_jour" name="jour" required value="<?php echo esc_attr( $v( 'jour' ) ); ?>" />
								<span class="wpprog-sep">à</span>
								<input type="time" id="wpprog_heure_debut" name="heure_debut" required value="<?php echo esc_attr( $start ); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_jour_fin">Fin (heure de l’Est)</label></th>
							<td>
								<input type="date" id="wpprog_jour_fin" name="jour_fin" required value="<?php echo esc_attr( $end_day ); ?>" />
								<span class="wpprog-sep">à</span>
								<input type="time" id="wpprog_heure_fin" name="heure_fin" required value="<?php echo esc_attr( $end ); ?>" />
								<p class="description">La fin peut être un autre jour.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_thematique">Thématique</label></th>
							<td><textarea id="wpprog_thematique" name="thematique" rows="3" class="large-text"><?php echo esc_textarea( $edit && isset( $edit['thematique'] ) ? $edit['thematique'] : '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_type">Type</label></th>
							<td>
								<select id="wpprog_type" name="type">
									<option value="Normal" <?php selected( 'Normal', $edit && isset( $edit['type'] ) ? $edit['type'] : 'Normal' ); ?>>Normal (réunion régulière)</option>
									<option value="Atélier" <?php selected( 'Atélier', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>>Atélier</option>
									<option value="Service" <?php selected( 'Service', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>>Service</option>
									<option value="Groupe de travail" <?php selected( 'Groupe de travail', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>>Groupe de travail</option>
									<option value="Activité" <?php selected( 'Activité', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>>Activité</option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_salle">Salle</label></th>
							<td>
								<select id="wpprog_salle" name="salle">
									<option value="" <?php selected( '', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>>— Choisir —</option>
									<option value="physique" <?php selected( 'physique', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>>Physique</option>
									<option value="vidéoconférence" <?php selected( 'vidéoconférence', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>>Vidéoconférence</option>
									<option value="hybride" <?php selected( 'hybride', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>>Hybride</option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_lien">Lien</label></th>
							<td><input type="url" id="wpprog_lien" name="lien" class="regular-text" value="<?php echo esc_attr( $v( 'lien' ) ); ?>" /></td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( $edit ? 'Enregistrer les modifications' : 'Ajouter l’événement' ); ?>
				<?php if ( $edit ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">Annuler</a>
				<?php endif; ?>
			</form>

			<h2>Événements enregistrés <span class="count">(<?php echo count( $events ); ?>)</span></h2>
			<?php if ( empty( $events ) ) : ?>
				<p>Aucun événement pour le moment.</p>
			<?php else : ?>
				<table class="widefat striped wpprog-list">
					<thead>
						<tr>
							<th>Réunion</th>
							<th>Jour</th>
							<th>Heure (Est)</th>
							<th>Heure (Paris)</th>
							<th>Thématique</th>
							<th>Type</th>
							<th>Salle</th>
							<th>Lien</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $events as $e ) : ?>
							<?php $id = (int) $e['id']; ?>
							<tr>
								<td><?php echo esc_html( $e['reunion'] ); ?></td>
								<td><?php echo esc_html( self::day_label( $e ) ); ?></td>
								<td><?php echo esc_html( $e['heure_est'] ); ?></td>
								<td><?php echo esc_html( $e['heure_paris'] ); ?></td>
								<td><?php echo esc_html( $e['thematique'] ); ?></td>
								<td><?php echo esc_html( $e['type'] ); ?></td>
								<td><?php echo esc_html( $e['salle'] ); ?></td>
								<td>
									<?php if ( ! empty( $e['lien'] ) ) : ?>
										<a href="<?php echo esc_url( $e['lien'] ); ?>" target="_blank" rel="noopener noreferrer">Ouvrir ↗</a>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( 'edit', $id, admin_url( 'admin.php?page=' . self::SLUG ) ) ); ?>">Modifier</a>
									<form method="post" action="" class="wpprog-delete">
										<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
										<input type="hidden" name="wp_programmation_action" value="delete" />
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
										<button type="submit" class="button-link delete" onclick="return confirm('Supprimer cet événement ?');">Supprimer</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php WP_Programmation_Share::admin_field(); ?>
		</div>
		<?php
	}

	/**
	 * Redirect after a front-end submission.
	 *
	 * @param string $notice
	 */
	private static function front_redirect( $notice ) {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = home_url( '/' );
		}
		$url = add_query_arg(
			array(
				'programmation_notice'       => $notice,
				'programmation_notice_nonce' => wp_create_nonce( 'programmation_notice_' . $notice ),
			),
			$url
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Process the form displayed by [programmation_form].
	 */
	public static function handle_front_submission() {
		if ( ! isset( $_POST['programmation_front_form'] ) ) {
			return;
		}

		$nonce = isset( $_POST['programmation_front_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['programmation_front_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified immediately below with wp_verify_nonce().

		/*
		 * The access level is encoded in the nonce action by sc_form(), so a
		 * submitted request cannot raise its own privileges by changing a
		 * hidden field. The nonce alone is not authorisation: the capability
		 * checks below still apply.
		 */
		$access = '';
		foreach ( array( 'admin', 'logged', 'public' ) as $candidate ) {
			if ( wp_verify_nonce( $nonce, 'programmation_front_save_' . $candidate ) ) {
				$access = $candidate;
				break;
			}
		}
		if ( '' === $access ) {
			self::front_redirect( 'error' );
		}
		if ( 'admin' === $access && ! current_user_can( self::CAP ) ) {
			self::front_redirect( 'error' );
		}
		if ( 'logged' === $access && ! is_user_logged_in() ) {
			self::front_redirect( 'error' );
		}
		$website = isset( $_POST['programmation_website'] ) ? sanitize_text_field( wp_unslash( $_POST['programmation_website'] ) ) : '';
		if ( '' !== $website ) {
			self::front_redirect( 'error' );
		}

		$reunion    = isset( $_POST['reunion'] ) ? sanitize_text_field( wp_unslash( $_POST['reunion'] ) ) : '';
		$jour       = isset( $_POST['jour'] ) ? sanitize_text_field( wp_unslash( $_POST['jour'] ) ) : '';
		$jour_fin_r = isset( $_POST['jour_fin'] ) ? sanitize_text_field( wp_unslash( $_POST['jour_fin'] ) ) : '';
		$start      = self::normalize_time( isset( $_POST['heure_debut'] ) ? sanitize_text_field( wp_unslash( $_POST['heure_debut'] ) ) : '' );
		$end        = self::normalize_time( isset( $_POST['heure_fin'] ) ? sanitize_text_field( wp_unslash( $_POST['heure_fin'] ) ) : '' );
		$jour_fin   = $jour;

		// Older cached forms do not submit jour_fin: default to the start date.
		if ( '' !== $jour_fin_r ) {
			$jour_fin = self::valid_date( $jour_fin_r ) && $jour_fin_r >= $jour ? $jour_fin_r : '';
		}

		if ( '' === $reunion || ! self::valid_date( $jour ) || '' === $jour_fin || ! self::valid_time( $start ) || ! self::valid_time( $end ) ) {
			self::front_redirect( 'error' );
		}

		global $wpdb;
		$type_raw = isset( $_POST['type'] ) ? self::norm( sanitize_text_field( wp_unslash( $_POST['type'] ) ) ) : '';
		$allowed_types = array(
			'normal'            => 'Normal',
			'atelier'           => 'Atélier',
			'service'           => 'Service',
			'groupe de travail' => 'Groupe de travail',
			'activite'          => 'Activité',
		);
		$type = isset( $allowed_types[ $type_raw ] ) ? $allowed_types[ $type_raw ] : 'Normal';
		$salle  = isset( $_POST['salle'] ) ? sanitize_text_field( wp_unslash( $_POST['salle'] ) ) : '';
		$lien   = isset( $_POST['lien'] ) ? esc_url_raw( wp_unslash( $_POST['lien'] ) ) : '';
		$themat = isset( $_POST['thematique'] ) ? sanitize_textarea_field( wp_unslash( $_POST['thematique'] ) ) : '';

		$est_tz = new DateTimeZone( 'America/Toronto' );
		$par_tz = new DateTimeZone( 'Europe/Paris' );
		$s = new DateTimeImmutable( $jour . ' ' . $start, $est_tz );
		$e = new DateTimeImmutable( $jour_fin . ' ' . $end, $est_tz );
		if ( $e <= $s ) {
			$e = $e->modify( '+1 day' );
		}
		$data = array(
			'reunion'          => $reunion,
			'jour'             => $jour,
			'jour_fin'         => $jour_fin,
			'heure_est'        => $start,
			'heure_est_fin'    => $end,
			'heure_paris'      => $s->setTimezone( $par_tz )->format( 'H:i:s' ),
			'heure_paris_fin'  => $e->setTimezone( $par_tz )->format( 'H:i:s' ),
			'debut_est'        => $s->format( 'Y-m-d H:i:s' ),
			'fin_est'          => $e->format( 'Y-m-d H:i:s' ),
			'debut_utc'        => $s->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'fin_utc'          => $e->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'thematique'  => $themat,
			'type'        => $type,
			'salle'       => $salle,
			'lien'        => $lien,
		);

		$done = $wpdb->insert( self::table(), $data, array_fill( 0, count( $data ), '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
		self::front_redirect( false !== $done ? 'added' : 'error' );
	}

	/**
	 * [programmation_form] — front-end form.
	 *
	 * Attributes:
	 *   access="admin|logged|public"  who may submit (default: admin)
	 *   title, button                 labels
	 *
	 * @param array|string $atts
	 * @return string
	 */
	public static function sc_form( $atts ) {
		$atts = shortcode_atts(
			array(
				'access' => 'admin',
				'title'  => 'Ajouter un événement',
				'button' => 'Ajouter l’événement',
			),
			is_array( $atts ) ? $atts : array(),
			'programmation_form'
		);

		$access = in_array( $atts['access'], array( 'admin', 'logged', 'public' ), true ) ? $atts['access'] : 'admin';
		if ( 'admin' === $access && ! current_user_can( self::CAP ) ) {
			return '';
		}
		if ( 'logged' === $access && ! is_user_logged_in() ) {
			return '';
		}

		$labels = array(
			'added' => 'Événement ajouté.',
			'error' => 'L’enregistrement a échoué. Vérifie les champs et réessaie.',
		);

		$notice = '';
		if ( isset( $_GET['programmation_notice'], $_GET['programmation_notice_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			$candidate    = sanitize_key( wp_unslash( $_GET['programmation_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			$notice_nonce = sanitize_text_field( wp_unslash( $_GET['programmation_notice_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			if ( isset( $labels[ $candidate ] ) && wp_verify_nonce( $notice_nonce, 'programmation_notice_' . $candidate ) ) {
				$notice = $candidate;
			}
		}

		ob_start();
		?>
		<div class="wpprog-form-front">
			<?php if ( ! empty( $notice ) && isset( $labels[ $notice ] ) ) : ?>
				<p class="wpprog-form-front__notice wpprog-form-front__notice--<?php echo esc_attr( $notice ); ?>"><?php echo esc_html( $labels[ $notice ] ); ?></p>
			<?php endif; ?>
			<h3 class="wpprog-form-front__title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<form method="post" action="">
				<?php wp_nonce_field( 'programmation_front_save_' . $access, 'programmation_front_nonce' ); ?>
				<input type="hidden" name="programmation_front_form" value="1" />
				<p class="wpprog-form-front__hp" aria-hidden="true">
					<label>Site web <input type="text" name="programmation_website" value="" tabindex="-1" autocomplete="off" /></label>
				</p>

				<p>
					<label for="wpprog_front_reunion">Réunion<br />
					<input type="text" id="wpprog_front_reunion" name="reunion" class="regular-text" required value="" /></label>
				</p>
				<p>
					<span class="wpprog-form-front__label">Début (heure de l’Est)</span><br />
					<input type="date" id="wpprog_front_jour" name="jour" required value="" />
					<span class="wpprog-sep">à</span>
					<input type="time" id="wpprog_front_heure_debut" name="heure_debut" required value="" />
				</p>
				<p>
					<span class="wpprog-form-front__label">Fin (heure de l’Est)</span><br />
					<input type="date" id="wpprog_front_jour_fin" name="jour_fin" required value="" />
					<span class="wpprog-sep">à</span>
					<input type="time" id="wpprog_front_heure_fin" name="heure_fin" required value="" />
					<br /><small>La fin peut être un autre jour.</small>
				</p>
				<p>
					<label for="wpprog_front_thematique">Thématique<br />
					<textarea id="wpprog_front_thematique" name="thematique" rows="3" class="large-text"></textarea></label>
				</p>
				<p>
					<label for="wpprog_front_type">Type<br />
					<select id="wpprog_front_type" name="type">
						<option value="Normal">Normal (réunion régulière)</option>
						<option value="Atélier">Atélier</option>
						<option value="Service">Service</option>
						<option value="Groupe de travail">Groupe de travail</option>
						<option value="Activité">Activité</option>
					</select></label>
				</p>
				<p>
					<label for="wpprog_front_salle">Salle<br />
					<select id="wpprog_front_salle" name="salle">
						<option value="">— Choisir —</option>
						<option value="physique">Physique</option>
						<option value="vidéoconférence">Vidéoconférence</option>
						<option value="hybride">Hybride</option>
					</select></label>
				</p>
				<p>
					<label for="wpprog_front_lien">Lien<br />
					<input type="url" id="wpprog_front_lien" name="lien" class="regular-text" value="" /></label>
				</p>
				<p><input type="submit" class="button button-primary" value="<?php echo esc_attr( $atts['button'] ); ?>" /></p>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * @param array $atts
	 * @return array
	 */
	private static function filter_events( $atts ) {
		$events = self::events();

		$type = self::norm( isset( $atts['type'] ) ? $atts['type'] : '' );
		if ( '' !== $type ) {
			$events = array_values( array_filter( $events, function ( $e ) use ( $type ) { return self::norm( $e['type'] ) === $type; } ) );
		}

		$jour = trim( (string) ( isset( $atts['jour'] ) ? $atts['jour'] : '' ) );
		if ( '' !== $jour ) {
			$events = array_values( array_filter( $events, function ( $e ) use ( $jour ) { return 0 === strpos( $e['jour'], $jour ); } ) );
		}

		$reunion = self::norm( isset( $atts['reunion'] ) ? $atts['reunion'] : '' );
		if ( '' !== $reunion ) {
			$events = array_values( array_filter( $events, function ( $e ) use ( $reunion ) { return false !== strpos( self::norm( $e['reunion'] ), $reunion ); } ) );
		}

		return $events;
	}

	/**
	 * [programmation] — full table; nothing when empty.
	 *
	 * @param array|string $atts
	 * @return string
	 */
	public static function sc_table( $atts ) {
		$atts   = shortcode_atts( array( 'type' => '', 'jour' => '', 'reunion' => '', 'show_visitor_time' => '1' ), is_array( $atts ) ? $atts : array(), 'programmation' );
		$show_visitor = ! empty( $atts['show_visitor_time'] ) && '0' !== (string) $atts['show_visitor_time'];
		$events = self::filter_events( $atts );
		if ( empty( $events ) ) {
			return '';
		}

		$share_enabled = WP_Programmation_Share::is_enabled();
		$tzid          = self::visitor_timezone();

		ob_start();
		?>
		<div class="wpprog-wrap">
			<table class="wpprog-table">
				<thead>
					<tr>
						<th>Réunion</th>
						<th>Jour</th>
						<th>Heure (UTC)</th>
						<?php if ( $show_visitor ) : ?>
						<th title="<?php echo esc_attr__( 'Heure de l’Est si le fuseau du visiteur est inconnu.', 'csj-programmation' ); ?>">Votre heure</th>
						<?php endif; ?>
						<th>Thématique</th>
						<th>Type</th>
						<th>Salle</th>
						<th>Lien</th>
						<?php if ( $share_enabled ) : ?>
							<th>Partager</th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $events as $e ) : ?>
						<?php
						$end_day = self::end_date( $e );
						$utc     = self::utc_range_event( $e );
						$local   = '' === $tzid ? array( '', '' ) : self::visitor_range_event( $e, $tzid );
						$est_range = $e['heure_est'] . ( '' !== $e['heure_est_fin'] && $e['heure_est_fin'] !== $e['heure_est'] ? '–' . $e['heure_est_fin'] : '' );
						$utc_range = '';
						if ( ! empty( $e['debut_utc'] ) ) {
							try {
								$utc_range = ( new DateTimeImmutable( $e['debut_utc'], new DateTimeZone( 'UTC' ) ) )->format( 'H:i' );
								if ( ! empty( $e['fin_utc'] ) ) {
									$utc_range .= '–' . ( new DateTimeImmutable( $e['fin_utc'], new DateTimeZone( 'UTC' ) ) )->format( 'H:i' );
								}
							} catch ( Exception $ex ) {
								$utc_range = $est_range;
							}
						} else {
							$utc_range = $est_range;
						}
						$shown   = '' !== $local[0] ? $local[0] . '–' . $local[1] : $utc_range;
						?>
						<tr id="wpprog-event-<?php echo esc_attr( (int) $e['id'] ); ?>">
							<td><?php echo esc_html( $e['reunion'] ); ?></td>
							<td><?php echo esc_html( self::day_label( $e ) ); ?></td>
							<td><?php echo esc_html( $utc_range ); ?></td>
							<?php if ( $show_visitor ) : ?>
							<td class="wpprog-visitor-time" data-wpprog-start="<?php echo esc_attr( $utc[0] ); ?>" data-wpprog-end="<?php echo esc_attr( $utc[1] ); ?>" data-wpprog-tz="<?php echo esc_attr( $tzid ); ?>"><?php echo esc_html( $shown ); ?></td>
							<?php endif; ?>
							<td><?php echo esc_html( $e['thematique'] ); ?></td>
							<td><span class="wpprog-type wpprog-type--<?php echo esc_attr( sanitize_title( $e['type'] ) ); ?>"><?php echo esc_html( $e['type'] ); ?></span></td>
							<td><?php echo esc_html( $e['salle'] ); ?></td>
							<td>
								<?php if ( ! empty( $e['lien'] ) ) : ?>
									<a href="<?php echo esc_url( $e['lien'] ); ?>" target="_blank" rel="noopener noreferrer">Zoom ↗</a>
								<?php endif; ?>
							</td>
							<?php if ( $share_enabled ) : ?>
								<td><?php echo WP_Programmation_Share::row_actions( $e['id'], $e['reunion'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $share_enabled ) : ?>
				<?php echo WP_Programmation_Share::planning_actions(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * [programmation_en_cours] — current event; nothing when empty.
	 *
	 * @return string
	 */
	public static function sc_current( $atts = array() ) {
		$atts          = shortcode_atts( array( 'show_visitor_time' => '1' ), is_array( $atts ) ? $atts : array(), 'programmation_en_cours' );
		$show_visitor  = ! empty( $atts['show_visitor_time'] ) && '0' !== (string) $atts['show_visitor_time' ];
		$events        = self::events();
		if ( empty( $events ) ) {
			return '';
		}

		try {
			$est = new DateTimeZone( 'America/Toronto' );
			$now = new DateTimeImmutable( 'now', $est );
		} catch ( Exception $ex ) {
			return '';
		}

		$found = null;
		foreach ( $events as $e ) {
			$start = isset( $e['heure_est'] ) ? (string) $e['heure_est'] : '';
			$end   = isset( $e['heure_est_fin'] ) ? (string) $e['heure_est_fin'] : '';
			if ( '' === $start || '' === $end ) {
				continue;
			}

			try {
				$s = new DateTimeImmutable( $e['jour'] . ' ' . $start, $est );
				$f = new DateTimeImmutable( self::end_date( $e ) . ' ' . $end, $est );
				// Backward compatibility: an end time earlier than the start time
				// on the same date means the event ends the following day.
				if ( $f <= $s ) {
					$f = $f->modify( '+1 day' );
				}
			} catch ( Exception $ex ) {
				continue;
			}

			if ( $now >= $s && $now < $f ) {
				$found = $e;
				break;
			}
		}

		if ( ! $found ) {
			return '';
		}

		$tzid    = self::visitor_timezone();

		$visitor_now = $now->format( 'H:i' );
		if ( '' !== $tzid ) {
			try {
				$visitor_now = $now->setTimezone( new DateTimeZone( $tzid ) )->format( 'H:i' );
			} catch ( Exception $ex ) {
				$visitor_now = $now->format( 'H:i' );
			}
		}

		ob_start();
		?>
		<div class="wpprog-current">
			<span class="wpprog-current__eyebrow">En ce moment</span>
			<h3 class="wpprog-current__title"><?php echo esc_html( $found['reunion'] ); ?></h3>
			<?php if ( ! empty( $found['thematique'] ) ) : ?>
				<p class="wpprog-current__theme"><?php echo esc_html( $found['thematique'] ); ?></p>
			<?php endif; ?>
			<p class="wpprog-current__times">
				<span>Heure (UTC) : <strong><?php echo esc_html( $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'H:i' ) ); ?></strong></span>
				<?php if ( $show_visitor ) : ?>
			<span title="<?php echo esc_attr__( 'Heure de l’Est si le fuseau du visiteur est inconnu.', 'csj-programmation' ); ?>">Votre heure : <strong class="wpprog-visitor-now" data-wpprog-tz="<?php echo esc_attr( $tzid ); ?>"><?php echo esc_html( $visitor_now ); ?></strong></span>
			<?php endif; ?>
			</p>
			<?php if ( ! empty( $found['lien'] ) ) : ?>
				<p class="wpprog-current__link">
					<a href="<?php echo esc_url( $found['lien'] ); ?>" target="_blank" rel="noopener noreferrer">Rejoindre la réunion ↗</a>
				</p>
			<?php endif; ?>
			<?php if ( WP_Programmation_Share::is_enabled() ) : ?>
				<?php echo WP_Programmation_Share::current_actions( $found ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}

WP_Programmation::boot();
