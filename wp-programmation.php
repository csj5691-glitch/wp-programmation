<?php
/**
 * Plugin Name:       CSJ Programmation
 * Plugin URI:        https://github.com/csj5691-glitch/wp-programmation
 * Description:       Manage your schedule in a MySQL table: admin form, front-end shortcode form, widget, optional local data import, and automatic Paris time calculation.
 * Version:           1.9.37
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Klodd65
 * Copyright:         2026 Klodd65 — CSJ Programmation
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       csj-programmation
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Two copies of this plugin in wp-content/plugins (a leftover folder is common after a
 * manual upload) would redeclare the classes below and raise a fatal error. The classes
 * now use a CSJ_ prefix, so an older copy that still uses the historical
 * WP_Programmation names can no longer collide. Two copies of this version are detected
 * with the constant below: the second one only cleans up at activation, then stands down.
 */
if ( defined( 'CSJ_PROGRAMMATION_LOADED' ) ) {
	register_activation_hook(
		__FILE__,
		static function () {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$self = plugin_basename( __FILE__ );
			foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
				if ( $plugin !== $self && 'wp-programmation.php' === basename( (string) $plugin ) ) {
					deactivate_plugins( $plugin, true );
				}
			}
		}
	);
	return;
}
define( 'CSJ_PROGRAMMATION_LOADED', true );

require_once __DIR__ . '/includes/class-share.php';

final class CSJ_Programmation {

	const VERSION   = '1.9.37';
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
		add_action( 'plugins_loaded', array( __CLASS__, 'load_textdomain' ) );
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		add_action( 'init', array( __CLASS__, 'handle_front_submission' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'deactivate_duplicate_copies' ), 6 );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'defer_script' ), 10, 3 );
		add_shortcode( 'programmation_form', array( __CLASS__, 'sc_form' ) );
		add_shortcode( 'programmation', array( __CLASS__, 'sc_table' ) );
		add_shortcode( 'programmation_en_cours', array( __CLASS__, 'sc_current' ) );
		CSJ_Programmation_Share::init();
	}

	/**
	 * Load plugin text domain.
	 */
	public static function load_textdomain() {
		// Kept on purpose: the plugin also ships local .mo files in /languages for self-hosted installs that have no WordPress.org language pack.
		load_plugin_textdomain( 'csj-programmation', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Intentional: local translations for self-hosted installs.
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
		self::deactivate_duplicate_copies();

		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reunion varchar(255) NOT NULL,
			jour date NOT NULL,
			jour_fin date NULL,
			debut_utc datetime NULL,
			fin_utc datetime NULL,
			thematique text NULL,
			type varchar(30) NOT NULL DEFAULT 'Normal',
			salle varchar(255) NOT NULL DEFAULT '',
			salle_nom varchar(255) NOT NULL DEFAULT '',
			adresse varchar(255) NOT NULL DEFAULT '',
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
	 * Deactivate other copies of this plugin that are still active in wp-content/plugins.
	 *
	 * @return void
	 */
	public static function deactivate_duplicate_copies() {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$self = plugin_basename( __FILE__ );
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			if ( $plugin !== $self && 'wp-programmation.php' === basename( (string) $plugin ) ) {
				deactivate_plugins( $plugin, true );
			}
		}
	}

	/**
	 * Migrate legacy Eastern/Paris columns to UTC, then drop them.
	 *
	 * @return void
	 */
	private static function migrate_legacy_data() {
		global $wpdb;
		$table   = self::table();
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name comes from $wpdb->prefix; no user input.
		if ( ! is_array( $columns ) ) {
			return;
		}

		$legacy = array( 'heure_est', 'heure_est_fin', 'heure_paris', 'heure_paris_fin', 'debut_est', 'fin_est' );
		$has_legacy = false;
		foreach ( $legacy as $column ) {
			if ( in_array( $column, $columns, true ) ) {
				$has_legacy = true;
				break;
			}
		}

		if ( $has_legacy ) {
			$rows = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name comes from $wpdb->prefix; by design.
			$est_tz = new DateTimeZone( 'America/Toronto' );
			$utc_tz = new DateTimeZone( 'UTC' );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					if ( ! empty( $row['debut_utc'] ) ) {
						continue;
					}
					$jour     = isset( $row['jour'] ) ? (string) $row['jour'] : '';
					$jour_fin = self::valid_date( isset( $row['jour_fin'] ) ? $row['jour_fin'] : '' ) ? (string) $row['jour_fin'] : $jour;
					$start    = isset( $row['heure_est'] ) ? (string) $row['heure_est'] : '';
					$end      = isset( $row['heure_est_fin'] ) ? (string) $row['heure_est_fin'] : '';
					if ( '' !== $start && false !== strpos( $start, '–' ) ) {
						$parts = explode( '–', $start );
						$start = trim( $parts[0] );
						if ( '' === $end && isset( $parts[1] ) ) {
							$end = trim( $parts[1] );
						}
					}
					if ( '' === $start ) {
						continue;
					}
					if ( '' === $end ) {
						$end = $start;
					}
					try {
						if ( ! empty( $row['debut_est'] ) ) {
							$s = new DateTimeImmutable( $row['debut_est'], $est_tz );
						} else {
							$s = new DateTimeImmutable( $jour . ' ' . self::normalize_time( $start ), $est_tz );
						}
						if ( ! empty( $row['fin_est'] ) ) {
							$e = new DateTimeImmutable( $row['fin_est'], $est_tz );
						} else {
							$e = new DateTimeImmutable( $jour_fin . ' ' . self::normalize_time( $end ), $est_tz );
						}
						if ( $e <= $s ) {
							$e = $e->modify( '+1 day' );
						}
						$data = array(
							'jour'      => $s->setTimezone( $utc_tz )->format( 'Y-m-d' ),
							'jour_fin'  => $e->setTimezone( $utc_tz )->format( 'Y-m-d' ),
							'debut_utc' => $s->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
							'fin_utc'   => $e->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
						);
						$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
					} catch ( Exception $ex ) {
						continue;
					}
				}
			}
		}

		foreach ( $legacy as $column ) {
			if ( in_array( $column, $columns, true ) ) {
				$wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$column}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name and fixed column names; no user input; intentional one-time legacy column cleanup.
			}
		}
	}

	/**
	 * @return array
	 */
	private static function events() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY jour ASC, debut_utc ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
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
	 * Human-readable room display.
	 *
	 * @param array $event
	 * @return string
	 */
	public static function room_display( $event ) {
		$types = array(
			'physique'        => __( 'In person', 'csj-programmation' ),
			'vidéoconférence' => __( 'Videoconference', 'csj-programmation' ),
			'hybride'         => __( 'Hybrid', 'csj-programmation' ),
		);
		$type = isset( $event['salle'] ) ? (string) $event['salle'] : '';
		$nom  = isset( $event['salle_nom'] ) ? trim( (string) $event['salle_nom'] ) : '';
		$label = isset( $types[ $type ] ) ? $types[ $type ] : $type;
		if ( '' !== $nom && in_array( $type, array( 'physique', 'hybride' ), true ) ) {
			$label .= ' — ' . $nom;
		}
		return $label;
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
		if ( '' === $start_utc || '' === $end_utc ) {
			return array( '', '' );
		}

		try {
			$utc = new DateTimeZone( 'UTC' );
			$s = new DateTimeImmutable( $start_utc, $utc );
			$e = new DateTimeImmutable( $end_utc, $utc );
			if ( $e <= $s ) {
				$e = $e->modify( '+1 day' );
			}
			return array(
				$s->format( 'Y-m-d\TH:i:s\Z' ),
				$e->format( 'Y-m-d\TH:i:s\Z' ),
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
	 * UTC time range label for an event.
	 *
	 * @param array $event
	 * @return string
	 */
	public static function utc_time_label( $event ) {
		if ( empty( $event['debut_utc'] ) ) {
			return '';
		}
		try {
			$utc = new DateTimeZone( 'UTC' );
			$label = ( new DateTimeImmutable( $event['debut_utc'], $utc ) )->format( 'H:i' );
			if ( ! empty( $event['fin_utc'] ) ) {
				$label .= '–' . ( new DateTimeImmutable( $event['fin_utc'], $utc ) )->format( 'H:i' );
			}
			return $label;
		} catch ( Exception $ex ) {
			return '';
		}
	}

	/**
	 * Localised start-date label for an event, e.g. "23 December 2026".
	 *
	 * Falls back to UTC when no visitor timezone cookie is present;
	 * JavaScript converts the date to the visitor timezone (see
	 * .wpprog-visitor-date in programmation.js).
	 *
	 * @param array  $event
	 * @param string $tzid  Visitor timezone identifier, or empty for UTC.
	 * @return string
	 */
	private static function event_date_label( $event, $tzid = '' ) {
		if ( empty( $event['debut_utc'] ) ) {
			return '';
		}
		try {
			$tz = new DateTimeZone( '' !== $tzid ? $tzid : 'UTC' );
			$s  = new DateTimeImmutable( (string) $event['debut_utc'], new DateTimeZone( 'UTC' ) );
			if ( function_exists( 'wp_date' ) ) {
				return wp_date( 'j F Y', $s->getTimestamp(), $tz );
			}
			return $s->setTimezone( $tz )->format( 'j F Y' );
		} catch ( Exception $ex ) {
			return '';
		}
	}

	/**
	 * Whether the meeting link should be active: 15 minutes before start until end.
	 *
	 * @param array              $event
	 * @param DateTimeImmutable|null $now
	 * @return bool
	 */
	public static function is_meeting_link_active( $event, $now = null ) {
		if ( empty( $event['debut_utc'] ) || empty( $event['fin_utc'] ) ) {
			return false;
		}
		try {
			$utc = new DateTimeZone( 'UTC' );
			if ( ! $now ) {
				$now = new DateTimeImmutable( 'now', $utc );
			}
			$s = ( new DateTimeImmutable( $event['debut_utc'], $utc ) )->modify( '-15 minutes' );
			$f = new DateTimeImmutable( $event['fin_utc'], $utc );
			if ( $f <= $s ) {
				$f = $f->modify( '+1 day' );
			}
			return $now >= $s && $now < $f;
		} catch ( Exception $ex ) {
			return false;
		}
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
		register_widget( 'CSJ_Programmation_Widget' );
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
		wp_localize_script(
			'wp-programmation-front',
			'wpprogI18n',
			array(
				'showMyTime' => __( 'Show in my time', 'csj-programmation' ),
				'yourTime'   => __( 'Your time', 'csj-programmation' ),
				'yourTimeLabel' => __( 'Your time:', 'csj-programmation' ),
			)
		);
	}

	/**
	 * Load the front-end script with the defer attribute.
	 *
	 * @param string $tag
	 * @param string $handle
	 * @param string $src
	 * @return string
	 */
	public static function defer_script( $tag, $handle, $src ) {
		if ( 'wp-programmation-front' === $handle && false === strpos( $tag, ' defer' ) ) {
			$tag = str_replace( ' src=', ' defer src=', $tag );
		}
		return $tag;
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
				$salle     = isset( $_POST['salle'] ) ? sanitize_text_field( wp_unslash( $_POST['salle'] ) ) : '';
				$salle_nom = isset( $_POST['salle_nom'] ) ? sanitize_text_field( wp_unslash( $_POST['salle_nom'] ) ) : '';
				$adresse   = isset( $_POST['adresse'] ) ? sanitize_text_field( wp_unslash( $_POST['adresse'] ) ) : '';
				$lien      = isset( $_POST['lien'] ) ? esc_url_raw( wp_unslash( $_POST['lien'] ) ) : '';
				if ( ! in_array( $salle, array( 'physique', 'hybride' ), true ) ) { $salle_nom = ''; $adresse = ''; }
				if ( ! in_array( $salle, array( 'vidéoconférence', 'hybride' ), true ) ) { $lien = ''; }
				$themat = isset( $_POST['thematique'] ) ? sanitize_textarea_field( wp_unslash( $_POST['thematique'] ) ) : '';

				$est_tz = new DateTimeZone( 'America/Toronto' );
				$utc_tz = new DateTimeZone( 'UTC' );
				$s = new DateTimeImmutable( $jour . ' ' . $start, $est_tz );
				$e = new DateTimeImmutable( $jour_fin . ' ' . $end, $est_tz );
				if ( $e <= $s ) {
					$e = $e->modify( '+1 day' );
				}
				$data = array(
					'reunion'          => $reunion,
					'jour'             => $s->setTimezone( $utc_tz )->format( 'Y-m-d' ),
					'jour_fin'         => $e->setTimezone( $utc_tz )->format( 'Y-m-d' ),
					'debut_utc'        => $s->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
					'fin_utc'          => $e->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
					'thematique'  => $themat,
					'type'        => $type,
					'salle'       => $salle,
					'salle_nom'   => $salle_nom,
					'adresse'     => $adresse,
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
				/* translators: 1: number of events added, 2: number of events updated. */
				__( 'Import complete: %1$d event(s) added, %2$d updated.', 'csj-programmation' ),
				isset( $parts[1] ) ? (int) $parts[1] : 0,
				isset( $parts[2] ) ? (int) $parts[2] : 0
			);
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $label ) . '</p></div>';
			return;
		}

		$labels  = array(
			'added'   => __( 'Event added.', 'csj-programmation' ),
			'updated' => __( 'Event updated.', 'csj-programmation' ),
			'deleted' => __( 'Event deleted.', 'csj-programmation' ),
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
			$jour_fin = isset( $r['jour_fin'] ) && self::valid_date( $r['jour_fin'] ) && $r['jour_fin'] >= $r['jour'] ? $r['jour_fin'] : $r['jour'];

			$est_parts = explode( '–', (string) $r['heure_est'] );
			$est_start = self::normalize_time( isset( $est_parts[0] ) ? trim( $est_parts[0] ) : '' );
			$est_end   = self::normalize_time( isset( $est_parts[1] ) ? trim( $est_parts[1] ) : $est_start );

			$est_tz = new DateTimeZone( 'America/Toronto' );
			$utc_tz = new DateTimeZone( 'UTC' );
			try {
				$s = new DateTimeImmutable( $r['jour'] . ' ' . $est_start, $est_tz );
				$e = new DateTimeImmutable( $jour_fin . ' ' . $est_end, $est_tz );
				if ( $e <= $s ) { $e = $e->modify( '+1 day' ); }
				$debut_utc = $s->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' );
				$fin_utc   = $e->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' );
				$jour_utc  = $s->setTimezone( $utc_tz )->format( 'Y-m-d' );
				$jour_fin_utc = $e->setTimezone( $utc_tz )->format( 'Y-m-d' );
			} catch ( Exception $ex ) {
				continue;
			}

			$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name comes from $wpdb->prefix; by design.
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE jour = %s AND reunion = %s AND TIME(debut_utc) = TIME(%s) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; values use %s placeholders.
					$jour_utc,
					$r['reunion'],
					$debut_utc
				)
			);

			$data = array(
				'reunion'          => sanitize_text_field( $r['reunion'] ),
				'jour'             => $jour_utc,
				'jour_fin'         => $jour_fin_utc,
				'debut_utc'        => $debut_utc,
				'fin_utc'          => $fin_utc,
				'thematique'  => sanitize_textarea_field( isset( $r['thematique'] ) ? $r['thematique'] : '' ),
				'type'        => self::allowed_type( isset( $r['type'] ) ? $r['type'] : 'Normal' ),
				'salle'       => sanitize_text_field( isset( $r['salle'] ) ? $r['salle'] : '' ),
				'salle_nom'   => sanitize_text_field( isset( $r['salle_nom'] ) ? $r['salle_nom'] : '' ),
				'adresse'     => sanitize_text_field( isset( $r['adresse'] ) ? $r['adresse'] : '' ),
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
		$edit_jour = '';
		$edit_jour_fin = '';
		if ( $edit && ! empty( $edit['debut_utc'] ) ) {
			try {
				$est = new DateTimeZone( 'America/Toronto' );
				$utc = new DateTimeZone( 'UTC' );
				$s = ( new DateTimeImmutable( $edit['debut_utc'], $utc ) )->setTimezone( $est );
				$e = ( new DateTimeImmutable( $edit['fin_utc'], $utc ) )->setTimezone( $est );
				$edit_jour = $s->format( 'Y-m-d' );
				$edit_jour_fin = $e->format( 'Y-m-d' );
				$start = $s->format( 'H:i:s' );
				$end = $e->format( 'H:i:s' );
			} catch ( Exception $ex ) {
			}
		}
		$end_day = $edit_jour_fin;
		?>
		<div class="wrap wpprog-admin">
			<h1><?php esc_html_e( 'Schedule', 'csj-programmation' ); ?></h1>
			<p><?php
			printf(
				/* translators: %s: database table name. */
				esc_html__( 'Events are stored in the MySQL table %s, visible in phpMyAdmin.', 'csj-programmation' ),
				'<code>' . esc_html( self::table() ) . '</code>'
			);
			?></p>

			<?php if ( file_exists( plugin_dir_path( __FILE__ ) . 'programmation-import-data.php' ) ) : ?>
				<form method="post" action="" class="wpprog-import">
					<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
					<input type="hidden" name="wp_programmation_action" value="import_data" />
					<?php submit_button( __( 'Import events (data file)', 'csj-programmation' ), 'secondary' ); ?>
					<span class="description"><?php esc_html_e( 'Can be rerun without duplicates: existing events are updated.', 'csj-programmation' ); ?></span>
				</form>
			<?php endif; ?>

			<h2><?php echo $edit ? esc_html__( 'Edit event', 'csj-programmation' ) : esc_html__( 'Add event', 'csj-programmation' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
				<input type="hidden" name="wp_programmation_action" value="save" />
				<?php if ( $edit ) : ?>
					<input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>" />
				<?php endif; ?>
				<table class="form-table wpprog-form">
					<tbody>
						<tr>
							<th scope="row"><label for="wpprog_reunion"><?php esc_html_e( 'Meeting', 'csj-programmation' ); ?></label></th>
							<td><input type="text" id="wpprog_reunion" name="reunion" class="regular-text" required value="<?php echo esc_attr( $v( 'reunion' ) ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_jour"><?php esc_html_e( 'Start (Eastern time)', 'csj-programmation' ); ?></label></th>
							<td>
								<input type="date" id="wpprog_jour" name="jour" required value="<?php echo esc_attr( $edit_jour ); ?>" />
								<span class="wpprog-sep"><?php esc_html_e( 'at', 'csj-programmation' ); ?></span>
								<input type="time" id="wpprog_heure_debut" name="heure_debut" required value="<?php echo esc_attr( $start ); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_jour_fin"><?php esc_html_e( 'End (Eastern time)', 'csj-programmation' ); ?></label></th>
							<td>
								<input type="date" id="wpprog_jour_fin" name="jour_fin" required value="<?php echo esc_attr( $end_day ); ?>" />
								<span class="wpprog-sep"><?php esc_html_e( 'at', 'csj-programmation' ); ?></span>
								<input type="time" id="wpprog_heure_fin" name="heure_fin" required value="<?php echo esc_attr( $end ); ?>" />
								<p class="description"><?php esc_html_e( 'The end can be on another day.', 'csj-programmation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_thematique"><?php esc_html_e( 'Theme', 'csj-programmation' ); ?></label></th>
							<td><textarea id="wpprog_thematique" name="thematique" rows="3" class="large-text"><?php echo esc_textarea( $edit && isset( $edit['thematique'] ) ? $edit['thematique'] : '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_type"><?php esc_html_e( 'Type', 'csj-programmation' ); ?></label></th>
							<td>
								<select id="wpprog_type" name="type">
									<option value="Normal" <?php selected( 'Normal', $edit && isset( $edit['type'] ) ? $edit['type'] : 'Normal' ); ?>><?php esc_html_e( 'Normal (regular meeting)', 'csj-programmation' ); ?></option>
									<option value="Atélier" <?php selected( 'Atélier', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>><?php esc_html_e( 'Workshop', 'csj-programmation' ); ?></option>
									<option value="Service" <?php selected( 'Service', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>>Service</option>
									<option value="Groupe de travail" <?php selected( 'Groupe de travail', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>><?php esc_html_e( 'Workgroup', 'csj-programmation' ); ?></option>
									<option value="Activité" <?php selected( 'Activité', $edit && isset( $edit['type'] ) ? $edit['type'] : '' ); ?>><?php esc_html_e( 'Activity', 'csj-programmation' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpprog_salle"><?php esc_html_e( 'Room', 'csj-programmation' ); ?></label></th>
							<td>
								<select id="wpprog_salle" name="salle">
									<option value="" <?php selected( '', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>><?php esc_html_e( '— Select —', 'csj-programmation' ); ?></option>
									<option value="physique" <?php selected( 'physique', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>><?php esc_html_e( 'In person', 'csj-programmation' ); ?></option>
									<option value="vidéoconférence" <?php selected( 'vidéoconférence', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>><?php esc_html_e( 'Videoconference', 'csj-programmation' ); ?></option>
									<option value="hybride" <?php selected( 'hybride', $edit && isset( $edit['salle'] ) ? $edit['salle'] : '' ); ?>><?php esc_html_e( 'Hybrid', 'csj-programmation' ); ?></option>
								</select>
							</td>
						</tr>
						<tr class="wpprog-row-adresse">
							<th scope="row"><label for="wpprog_adresse"><?php esc_html_e( 'Address', 'csj-programmation' ); ?></label></th>
							<td><input type="text" id="wpprog_adresse" name="adresse" class="regular-text" value="<?php echo esc_attr( $v( 'adresse' ) ); ?>" /></td>
						</tr>
						<tr class="wpprog-row-salle-nom">
							<th scope="row"><label for="wpprog_salle_nom"><?php esc_html_e( 'Room name', 'csj-programmation' ); ?></label></th>
							<td><input type="text" id="wpprog_salle_nom" name="salle_nom" class="regular-text" value="<?php echo esc_attr( $v( 'salle_nom' ) ); ?>" /></td>
						</tr>
						<tr class="wpprog-row-lien">
							<th scope="row"><label for="wpprog_lien"><?php esc_html_e( 'Link', 'csj-programmation' ); ?></label></th>
							<td><input type="url" id="wpprog_lien" name="lien" class="regular-text" value="<?php echo esc_attr( $v( 'lien' ) ); ?>" /></td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( $edit ? __( 'Save changes', 'csj-programmation' ) : __( 'Add event', 'csj-programmation' ) ); ?>
				<?php if ( $edit ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">Annuler</a>
				<?php endif; ?>
			</form>

			<h2><?php esc_html_e( 'Saved events', 'csj-programmation' ); ?> <span class="count">(<?php echo count( $events ); ?>)</span></h2>
			<?php if ( empty( $events ) ) : ?>
				<p><?php esc_html_e( 'No events yet.', 'csj-programmation' ); ?></p>
			<?php else : ?>
				<table class="widefat striped wpprog-list">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Meeting', 'csj-programmation' ); ?></th>
							<th><?php esc_html_e( 'Day', 'csj-programmation' ); ?></th>
							<th><?php esc_html_e( 'Time (UTC)', 'csj-programmation' ); ?></th>
							<th><?php esc_html_e( 'Theme', 'csj-programmation' ); ?></th>
							<th>Type</th>
							<th><?php esc_html_e( 'Room', 'csj-programmation' ); ?></th>
							<th><?php esc_html_e( 'Link', 'csj-programmation' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'csj-programmation' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $events as $e ) : ?>
							<?php $id = (int) $e['id']; ?>
							<tr>
								<td><?php echo esc_html( $e['reunion'] ); ?></td>
								<td><?php echo esc_html( self::day_label( $e ) ); ?></td>
								<td><?php echo esc_html( self::utc_time_label( $e ) ); ?></td>
								<td><?php echo esc_html( $e['thematique'] ); ?></td>
								<td><?php echo esc_html( $e['type'] ); ?></td>
								<td><?php echo esc_html( self::room_display( $e ) ); ?></td>
								<td>
									<?php if ( ! empty( $e['lien'] ) ) : ?>
										<a href="<?php echo esc_url( $e['lien'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'csj-programmation' ); ?> ↗</a>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( 'edit', $id, admin_url( 'admin.php?page=' . self::SLUG ) ) ); ?>"><?php esc_html_e( 'Edit', 'csj-programmation' ); ?></a>
									<form method="post" action="" class="wpprog-delete">
										<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
										<input type="hidden" name="wp_programmation_action" value="delete" />
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
										<button type="submit" class="button-link delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this event?', 'csj-programmation' ) ); ?>');"><?php esc_html_e( 'Delete', 'csj-programmation' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php CSJ_Programmation_Share::admin_field(); ?>
		</div>
		<script>
		(function(){
			var sel=document.getElementById('wpprog_salle');
			var rowAdr=document.querySelector('.wpprog-row-adresse');
			var rowNom=document.querySelector('.wpprog-row-salle-nom');
			var rowLien=document.querySelector('.wpprog-row-lien');
			function toggle(){
				var v=sel?sel.value:'';
				var phys=(v==='physique'||v==='hybride');
				if(rowAdr) rowAdr.style.display=phys?'':'none';
				if(rowNom) rowNom.style.display=phys?'':'none';
				if(rowLien) rowLien.style.display=(v==='vidéoconférence'||v==='hybride')?'':'none';
			}
			if(sel){ sel.addEventListener('change',toggle); toggle(); }
		})();
		</script>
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
		$salle     = isset( $_POST['salle'] ) ? sanitize_text_field( wp_unslash( $_POST['salle'] ) ) : '';
		$salle_nom = isset( $_POST['salle_nom'] ) ? sanitize_text_field( wp_unslash( $_POST['salle_nom'] ) ) : '';
		$adresse   = isset( $_POST['adresse'] ) ? sanitize_text_field( wp_unslash( $_POST['adresse'] ) ) : '';
		$lien      = isset( $_POST['lien'] ) ? esc_url_raw( wp_unslash( $_POST['lien'] ) ) : '';
		if ( ! in_array( $salle, array( 'physique', 'hybride' ), true ) ) { $salle_nom = ''; $adresse = ''; }
		if ( ! in_array( $salle, array( 'vidéoconférence', 'hybride' ), true ) ) { $lien = ''; }
		$themat = isset( $_POST['thematique'] ) ? sanitize_textarea_field( wp_unslash( $_POST['thematique'] ) ) : '';

		$est_tz = new DateTimeZone( 'America/Toronto' );
		$utc_tz = new DateTimeZone( 'UTC' );
		$s = new DateTimeImmutable( $jour . ' ' . $start, $est_tz );
		$e = new DateTimeImmutable( $jour_fin . ' ' . $end, $est_tz );
		if ( $e <= $s ) {
			$e = $e->modify( '+1 day' );
		}
		$data = array(
			'reunion'          => $reunion,
			'jour'             => $s->setTimezone( $utc_tz )->format( 'Y-m-d' ),
			'jour_fin'         => $e->setTimezone( $utc_tz )->format( 'Y-m-d' ),
			'debut_utc'        => $s->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
			'fin_utc'          => $e->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' ),
			'thematique'  => $themat,
			'type'        => $type,
			'salle'       => $salle,
			'salle_nom'   => $salle_nom,
			'adresse'     => $adresse,
			'lien'        => $lien,
		);

		$mode = isset( $_POST['wpprog_mode'] ) ? sanitize_key( wp_unslash( $_POST['wpprog_mode'] ) ) : 'add'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		if ( 'edit' === $mode ) {
			if ( $id <= 0 || ! is_user_logged_in() ) {
				self::front_redirect( 'error' );
			}
			$table  = self::table();
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name comes from $wpdb->prefix; the id is prepared. %i requires WP 6.2 and the plugin supports 5.8.
			if ( ! $exists ) {
				self::front_redirect( 'error' );
			}
			$done = $wpdb->update( self::table(), $data, array( 'id' => $id ), array_fill( 0, count( $data ), '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table via $wpdb; by design.
			self::front_redirect( false !== $done ? 'updated' : 'error' );
		}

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
				'title'  => __( 'Add an event', 'csj-programmation' ),
				'button' => __( 'Add event', 'csj-programmation' ),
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
			'added'   => __( 'Event added.', 'csj-programmation' ),
			'updated' => __( 'Event updated.', 'csj-programmation' ),
			'error'   => __( 'Save failed. Check the fields and try again.', 'csj-programmation' ),
		);

		$notice = '';
		if ( isset( $_GET['programmation_notice'], $_GET['programmation_notice_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			$candidate    = sanitize_key( wp_unslash( $_GET['programmation_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			$notice_nonce = sanitize_text_field( wp_unslash( $_GET['programmation_notice_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			if ( isset( $labels[ $candidate ] ) && wp_verify_nonce( $notice_nonce, 'programmation_notice_' . $candidate ) ) {
				$notice = $candidate;
			}
		}

		$can_edit    = is_user_logged_in();
		$events_js   = array();
		if ( $can_edit ) {
			foreach ( self::events() as $ev ) {
				try {
					$est = new DateTimeZone( 'America/Toronto' );
					$utc = new DateTimeZone( 'UTC' );
					$s = ( new DateTimeImmutable( $ev['debut_utc'], $utc ) )->setTimezone( $est );
					$f = ( new DateTimeImmutable( $ev['fin_utc'], $utc ) )->setTimezone( $est );
					$events_js[] = array(
						'id' => (int) $ev['id'],
						'reunion' => $ev['reunion'],
						'jour' => $s->format( 'Y-m-d' ),
						'jour_fin' => $f->format( 'Y-m-d' ),
						'debut' => $s->format( 'H:i' ),
						'fin' => $f->format( 'H:i' ),
						'thematique' => $ev['thematique'],
						'type' => $ev['type'],
						'salle' => $ev['salle'],
						'salle_nom' => isset( $ev['salle_nom'] ) ? $ev['salle_nom'] : '',
						'adresse' => isset( $ev['adresse'] ) ? $ev['adresse'] : '',
						'lien' => $ev['lien'],
					);
				} catch ( Exception $ex ) { /* skip */ }
			}
		}

		ob_start();
		?>
		<div class="wpprog-form-front">
			<?php if ( ! empty( $notice ) && isset( $labels[ $notice ] ) ) : ?>
				<p class="wpprog-form-front__notice wpprog-form-front__notice--<?php echo esc_attr( $notice ); ?>"><?php echo esc_html( $labels[ $notice ] ); ?></p>
			<?php endif; ?>
			<h3 class="wpprog-form-front__title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<form method="post" action="" class="wpprog-front-form-el">
				<?php wp_nonce_field( 'programmation_front_save_' . $access, 'programmation_front_nonce' ); ?>
				<input type="hidden" name="programmation_front_form" value="1" />
				<input type="hidden" name="id" id="wpprog_front_id" value="0" />
				<p class="wpprog-form-front__hp" aria-hidden="true">
					<label><?php esc_html_e( 'Website', 'csj-programmation' ); ?> <input type="text" name="programmation_website" value="" tabindex="-1" autocomplete="off" /></label>
				</p>

				<p>
					<select id="wpprog_front_mode" name="wpprog_mode" aria-label="<?php esc_attr_e( 'Add or edit event', 'csj-programmation' ); ?>">
						<option value="add"><?php esc_html_e( 'Add event', 'csj-programmation' ); ?></option>
						<?php if ( $can_edit ) : ?><option value="edit"><?php esc_html_e( 'Edit event', 'csj-programmation' ); ?></option><?php endif; ?>
					</select>
				</p>
				<?php if ( $can_edit ) : ?>
				<p class="wpprog-front-edit-select" style="display:none;">
					<label for="wpprog_front_event_id"><?php esc_html_e( 'Event to edit', 'csj-programmation' ); ?><br />
					<select id="wpprog_front_event_id">
						<option value="0"><?php esc_html_e( '— Select —', 'csj-programmation' ); ?></option>
						<?php foreach ( $events_js as $ev ) : ?>
							<option value="<?php echo (int) $ev['id']; ?>"><?php echo esc_html( $ev['reunion'] . ' — ' . $ev['jour'] . ' ' . $ev['debut'] ); ?></option>
						<?php endforeach; ?>
					</select></label>
				</p>
				<?php endif; ?>

				<p>
					<label for="wpprog_front_reunion"><?php esc_html_e( 'Meeting', 'csj-programmation' ); ?><br />
					<input type="text" id="wpprog_front_reunion" name="reunion" class="regular-text" required value="" /></label>
				</p>
				<p>
					<span class="wpprog-form-front__label"><?php esc_html_e( 'Start (Eastern time)', 'csj-programmation' ); ?></span><br />
					<input type="date" id="wpprog_front_jour" name="jour" required value="" />
					<span class="wpprog-sep"><?php esc_html_e( 'at', 'csj-programmation' ); ?></span>
					<input type="time" id="wpprog_front_heure_debut" name="heure_debut" required value="" />
				</p>
				<p>
					<span class="wpprog-form-front__label"><?php esc_html_e( 'End (Eastern time)', 'csj-programmation' ); ?></span><br />
					<input type="date" id="wpprog_front_jour_fin" name="jour_fin" required value="" />
					<span class="wpprog-sep"><?php esc_html_e( 'at', 'csj-programmation' ); ?></span>
					<input type="time" id="wpprog_front_heure_fin" name="heure_fin" required value="" />
					<br /><small><?php esc_html_e( 'The end can be on another day.', 'csj-programmation' ); ?></small>
				</p>
				<p>
					<label for="wpprog_front_thematique"><?php esc_html_e( 'Theme', 'csj-programmation' ); ?><br />
					<textarea id="wpprog_front_thematique" name="thematique" rows="3" class="large-text"></textarea></label>
				</p>
				<p>
					<label for="wpprog_front_type"><?php esc_html_e( 'Type', 'csj-programmation' ); ?><br />
					<select id="wpprog_front_type" name="type">
						<option value="Normal"><?php esc_html_e( 'Normal (regular meeting)', 'csj-programmation' ); ?></option>
						<option value="Atélier"><?php esc_html_e( 'Workshop', 'csj-programmation' ); ?></option>
						<option value="Service">Service</option>
						<option value="Groupe de travail"><?php esc_html_e( 'Workgroup', 'csj-programmation' ); ?></option>
						<option value="Activité"><?php esc_html_e( 'Activity', 'csj-programmation' ); ?></option>
					</select></label>
				</p>
				<p>
					<label for="wpprog_front_salle"><?php esc_html_e( 'Room', 'csj-programmation' ); ?><br />
					<select id="wpprog_front_salle" name="salle">
						<option value=""><?php esc_html_e( '— Select —', 'csj-programmation' ); ?></option>
						<option value="physique"><?php esc_html_e( 'In person', 'csj-programmation' ); ?></option>
						<option value="vidéoconférence"><?php esc_html_e( 'Videoconference', 'csj-programmation' ); ?></option>
						<option value="hybride"><?php esc_html_e( 'Hybrid', 'csj-programmation' ); ?></option>
					</select></label>
				</p>
				<p class="wpprog-front-adresse" style="display:none;">
					<label for="wpprog_front_adresse"><?php esc_html_e( 'Address', 'csj-programmation' ); ?><br />
					<input type="text" id="wpprog_front_adresse" name="adresse" class="regular-text" value="" /></label>
				</p>
				<p class="wpprog-front-salle-nom" style="display:none;">
					<label for="wpprog_front_salle_nom"><?php esc_html_e( 'Room name', 'csj-programmation' ); ?><br />
					<input type="text" id="wpprog_front_salle_nom" name="salle_nom" class="regular-text" value="" /></label>
				</p>
				<p class="wpprog-front-lien" style="display:none;">
					<label for="wpprog_front_lien"><?php esc_html_e( 'Link', 'csj-programmation' ); ?><br />
					<input type="url" id="wpprog_front_lien" name="lien" class="regular-text" value="" /></label>
				</p>
				<script>
				(function(){
					var evData=<?php echo wp_json_encode( $events_js ); ?>;
					var mode=document.getElementById('wpprog_front_mode');
					var pickWrap=document.querySelector('.wpprog-front-edit-select');
					var pick=document.getElementById('wpprog_front_event_id');
					var idField=document.getElementById('wpprog_front_id');
					var btn=document.getElementById('wpprog_front_submit');
					var sel=document.getElementById('wpprog_front_salle');
					var adr=document.querySelector('.wpprog-front-adresse');
					var nom=document.querySelector('.wpprog-front-salle-nom');
					var lien=document.querySelector('.wpprog-front-lien');
					var addLabel=<?php echo wp_json_encode( $atts['button'] ); ?>;
					var editLabel=<?php echo wp_json_encode( __( 'Save changes', 'csj-programmation' ) ); ?>;
					function toggle(){
						var v=sel?sel.value:'';
						var phys=(v==='physique'||v==='hybride');
						if(adr) adr.style.display=phys?'':'none';
						if(nom) nom.style.display=phys?'':'none';
						if(lien) lien.style.display=(v==='vidéoconférence'||v==='hybride')?'':'none';
					}
					function setVal(id,val){ var el=document.getElementById(id); if(el) el.value=val||''; }
					function clearForm(){
						setVal('wpprog_front_id','0'); setVal('wpprog_front_reunion',''); setVal('wpprog_front_jour','');
						setVal('wpprog_front_jour_fin',''); setVal('wpprog_front_heure_debut',''); setVal('wpprog_front_heure_fin','');
						setVal('wpprog_front_thematique',''); setVal('wpprog_front_type','Normal'); setVal('wpprog_front_salle','');
						setVal('wpprog_front_salle_nom',''); setVal('wpprog_front_adresse',''); setVal('wpprog_front_lien','');
						if(pick) pick.value='0'; toggle();
					}
					function fillForm(ev){
						setVal('wpprog_front_id', ev.id); setVal('wpprog_front_reunion', ev.reunion);
						setVal('wpprog_front_jour', ev.jour); setVal('wpprog_front_jour_fin', ev.jour_fin);
						setVal('wpprog_front_heure_debut', ev.debut); setVal('wpprog_front_heure_fin', ev.fin);
						setVal('wpprog_front_thematique', ev.thematique); setVal('wpprog_front_type', ev.type);
						setVal('wpprog_front_salle', ev.salle); setVal('wpprog_front_salle_nom', ev.salle_nom);
						setVal('wpprog_front_adresse', ev.adresse); setVal('wpprog_front_lien', ev.lien);
						toggle();
					}
					function onMode(){
						var edit=mode && mode.value==='edit';
						if(pickWrap) pickWrap.style.display=edit?'':'none';
						if(btn) btn.value=edit?editLabel:addLabel;
						if(!edit){ clearForm(); }
					}
					if(sel){ sel.addEventListener('change',toggle); toggle(); }
					if(mode){ mode.addEventListener('change',onMode); onMode(); }
					if(pick){ pick.addEventListener('change',function(){
						var id=parseInt(pick.value,10)||0;
						if(!id){ setVal('wpprog_front_id','0'); return; }
						for(var i=0;i<evData.length;i++){ if(evData[i].id===id){ fillForm(evData[i]); return; } }
					}); }
				})();
				</script>
				<p><input type="submit" id="wpprog_front_submit" class="button button-primary" value="<?php echo esc_attr( $atts['button'] ); ?>" /></p>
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

		$share_enabled = CSJ_Programmation_Share::is_enabled();
		$tzid          = self::visitor_timezone();
		$now           = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );

		ob_start();
		?>
		<div class="wpprog-wrap">
			<table class="wpprog-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Meeting', 'csj-programmation' ); ?></th>
						<th><?php esc_html_e( 'Day', 'csj-programmation' ); ?></th>
						<th class="wpprog-time-heading"><?php esc_html_e( 'Time (UTC)', 'csj-programmation' ); ?></th>
						<th><?php esc_html_e( 'Theme', 'csj-programmation' ); ?></th>
						<th>Type</th>
						<th><?php esc_html_e( 'Room', 'csj-programmation' ); ?></th>
						<th><?php esc_html_e( 'Link', 'csj-programmation' ); ?></th>
						<?php if ( $share_enabled ) : ?>
							<th><?php esc_html_e( 'Share', 'csj-programmation' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $events as $e ) : ?>
						<?php
						$utc     = self::utc_range_event( $e );
						$local   = '' === $tzid ? array( '', '' ) : self::visitor_range_event( $e, $tzid );
						$utc_range = self::utc_time_label( $e );
						$shown   = '' !== $local[0] ? $local[0] . '–' . $local[1] : $utc_range;
						?>
						<tr id="wpprog-event-<?php echo esc_attr( (int) $e['id'] ); ?>">
							<td><?php echo esc_html( $e['reunion'] ); ?></td>
							<td><?php echo esc_html( self::day_label( $e ) ); ?></td>
							<td class="wpprog-visitor-time" data-wpprog-start="<?php echo esc_attr( $utc[0] ); ?>" data-wpprog-end="<?php echo esc_attr( $utc[1] ); ?>" data-wpprog-tz="<?php echo esc_attr( $tzid ); ?>"><?php echo esc_html( $shown ); ?></td>
							<td><?php echo esc_html( $e['thematique'] ); ?></td>
							<td><span class="wpprog-type wpprog-type--<?php echo esc_attr( sanitize_title( $e['type'] ) ); ?>"><?php echo esc_html( $e['type'] ); ?></span></td>
							<td><?php echo esc_html( $e['salle'] ); ?></td>
							<td>
								<?php if ( ! empty( $e['lien'] ) ) : ?>
									<?php if ( self::is_meeting_link_active( $e, $now ) ) : ?>
										<a href="<?php echo esc_url( $e['lien'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'csj-programmation' ); ?> ↗</a>
									<?php else : ?>
										<span class="wpprog-link-inactive"><?php esc_html_e( 'Open', 'csj-programmation' ); ?> ↗</span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<?php if ( $share_enabled ) : ?>
								<td><?php echo CSJ_Programmation_Share::row_actions( $e['id'], $e['reunion'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $share_enabled ) : ?>
				<?php echo CSJ_Programmation_Share::planning_actions(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * REST route used to refresh the current-event card without reloading.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'csj-programmation/v1',
			'/current',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_current' ),
				'permission_callback' => '__return_true', // Public event data, same as the [programmation_en_cours] shortcode.
				'args'                => array(
					'heading'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'background' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Render the current-event card for the refresh script.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function rest_current( $request ) {
		$html     = self::sc_current(
			array(
				'heading'    => (string) $request->get_param( 'heading' ),
				'background' => (string) $request->get_param( 'background' ),
			)
		);
		$response = new WP_REST_Response( array( 'html' => $html ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * [programmation_en_cours] — current event; nothing when empty.
	 *
	 * @return string
	 */
	public static function sc_current( $atts = array() ) {
		$atts          = shortcode_atts( array( 'show_visitor_time' => '1', 'heading' => '', 'background' => '' ), is_array( $atts ) ? $atts : array(), 'programmation_en_cours' );
		$show_visitor  = ! empty( $atts['show_visitor_time'] ) && '0' !== (string) $atts['show_visitor_time' ];
		$heading       = trim( (string) $atts['heading'] );
		$background    = esc_url_raw( trim( (string) $atts['background'] ) );
		// Keep the URL inside the CSS url('...') wrapper of the inline style.
		$background    = str_replace( array( "'", '"', '(', ')', '\\' ), array( '%27', '%22', '%28', '%29', '%5C' ), $background );
		/**
		 * Filter the large centred heading of the current-event card.
		 *
		 * A companion plugin can set its own heading here (for example for a
		 * specific event series); return the heading unchanged otherwise.
		 *
		 * @param string $heading Heading text, '' for none.
		 * @param array  $atts    Shortcode attributes.
		 */
		$heading = trim( (string) apply_filters( 'csj_programmation_current_heading', $heading, $atts ) );
		$events        = self::events();
		if ( empty( $events ) ) {
			return '';
		}

		try {
			$utc = new DateTimeZone( 'UTC' );
			$now = new DateTimeImmutable( 'now', $utc );
		} catch ( Exception $ex ) {
			return '';
		}

		$found = null;
		$next  = null;
		foreach ( $events as $e ) {
			if ( empty( $e['debut_utc'] ) || empty( $e['fin_utc'] ) ) {
				continue;
			}
			try {
				$s = new DateTimeImmutable( $e['debut_utc'], $utc );
				$f = new DateTimeImmutable( $e['fin_utc'], $utc );
				if ( $f <= $s ) {
					$f = $f->modify( '+1 day' );
				}
			} catch ( Exception $ex ) {
				continue;
			}

			if ( ! $found && $now >= $s && $now < $f ) {
				$found = $e;
				continue;
			}
			if ( $s > $now ) {
				$next = $e;
				break;
			}
		}

		if ( ! $found && ! $next ) {
			return '';
		}

		$tzid    = self::visitor_timezone();
		$utc_now = $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'H:i' );

		$visitor_now = $utc_now;
		if ( '' !== $tzid ) {
			try {
				$visitor_now = $now->setTimezone( new DateTimeZone( $tzid ) )->format( 'H:i' );
			} catch ( Exception $ex ) {
				$visitor_now = $utc_now;
			}
		}

		$refresh_url = rest_url( 'csj-programmation/v1/current' );
		if ( '' !== $heading ) {
			$refresh_url = add_query_arg( 'heading', $heading, $refresh_url );
		}
		if ( '' !== $background ) {
			$refresh_url = add_query_arg( 'background', $background, $refresh_url );
		}

		$card_style = '';
		if ( '' !== $background ) {
			$card_style = "background-image: linear-gradient(rgba(244,248,247,.70), rgba(244,248,247,.70)), url('" . $background . "'); background-size: cover; background-position: center;";
		}

		ob_start();
		?>
		<div class="wpprog-current"<?php echo '' !== $card_style ? ' style="' . esc_attr( $card_style ) . '"' : ''; ?> data-wpprog-refresh="<?php echo esc_url( $refresh_url ); ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="wpprog-current__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<?php if ( $found ) : ?>
				<div class="wpprog-current__block wpprog-current__block--now">
					<span class="wpprog-current__eyebrow"><?php esc_html_e( 'Happening now', 'csj-programmation' ); ?></span>
					<h3 class="wpprog-current__title"><?php echo esc_html( $found['reunion'] ); ?></h3>
					<?php if ( ! empty( $found['thematique'] ) ) : ?>
						<p class="wpprog-current__theme"><?php echo esc_html( $found['thematique'] ); ?></p>
					<?php endif; ?>
					<p class="wpprog-current__date"><span class="wpprog-time-label"><?php esc_html_e( 'Date:', 'csj-programmation' ); ?> <strong class="wpprog-visitor-date" data-wpprog-date="<?php echo esc_attr( self::utc_range_event( $found )[0] ); ?>"><?php echo esc_html( self::event_date_label( $found, $tzid ) ); ?></strong></span></p>
					<p class="wpprog-current__times">
						<span class="wpprog-time-label"><span class="wpprog-time-label-text"><?php esc_html_e( 'Time (UTC):', 'csj-programmation' ); ?> </span><strong class="wpprog-visitor-now" data-wpprog-tz="<?php echo esc_attr( $tzid ); ?>"><?php echo esc_html( $visitor_now ); ?></strong></span>
					</p>
					<?php if ( ! empty( $found['lien'] ) ) : ?>
						<p class="wpprog-current__link">
							<?php if ( self::is_meeting_link_active( $found, $now ) ) : ?>
								<a href="<?php echo esc_url( $found['lien'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Join meeting', 'csj-programmation' ); ?> ↗</a>
							<?php else : ?>
								<span class="wpprog-link-inactive"><?php esc_html_e( 'Join meeting', 'csj-programmation' ); ?> ↗</span>
							<?php endif; ?>
						</p>
					<?php endif; ?>
					<?php if ( CSJ_Programmation_Share::is_enabled() ) : ?>
						<?php echo CSJ_Programmation_Share::current_actions( $found ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted markup; all values escaped in the share class. ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $found && $next ) : ?>
				<hr class="wpprog-current__separator" />
			<?php endif; ?>
			<?php if ( $next ) : ?>
				<?php $next_utc = self::utc_range_event( $next ); ?>
				<div class="wpprog-current__block wpprog-current__block--next">
					<span class="wpprog-current__eyebrow"><?php esc_html_e( 'Next event', 'csj-programmation' ); ?></span>
					<h3 class="wpprog-current__title"><?php echo esc_html( $next['reunion'] ); ?></h3>
					<?php if ( ! empty( $next['thematique'] ) ) : ?>
						<p class="wpprog-current__theme"><?php echo esc_html( $next['thematique'] ); ?></p>
					<?php endif; ?>
					<p class="wpprog-current__date"><span class="wpprog-time-label"><?php esc_html_e( 'Date:', 'csj-programmation' ); ?> <strong class="wpprog-visitor-date" data-wpprog-date="<?php echo esc_attr( $next_utc[0] ); ?>"><?php echo esc_html( self::event_date_label( $next, $tzid ) ); ?></strong></span></p>
					<p class="wpprog-current__times">
						<span class="wpprog-time-label"><span class="wpprog-time-label-text"><?php esc_html_e( 'Time (UTC):', 'csj-programmation' ); ?> </span><strong class="wpprog-visitor-time" data-wpprog-start="<?php echo esc_attr( $next_utc[0] ); ?>" data-wpprog-end="<?php echo esc_attr( $next_utc[1] ); ?>" data-wpprog-tz="<?php echo esc_attr( $tzid ); ?>"><?php echo esc_html( self::utc_time_label( $next ) ); ?></strong></span>
					</p>
					<?php if ( ! empty( $next['lien'] ) ) : ?>
						<p class="wpprog-current__link">
							<?php if ( self::is_meeting_link_active( $next, $now ) ) : ?>
								<a href="<?php echo esc_url( $next['lien'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Join meeting', 'csj-programmation' ); ?> ↗</a>
							<?php else : ?>
								<span class="wpprog-link-inactive"><?php esc_html_e( 'Join meeting', 'csj-programmation' ); ?> ↗</span>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}

CSJ_Programmation::boot();
