<?php
/**
 * Sharing buttons for CSJ Programmation events.
 *
 * Links are built locally: no external request, no API key.
 *
 * @package CSJ_Programmation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_Programmation_Share {

	const OPTION = 'wpprog_share_settings';

	/**
	 * Register hooks.
	 */
	public static function init() {
		register_setting(
			'wpprog_share',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array( 'enabled' => 0 ),
			)
		);

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpprog_ics', array( __CLASS__, 'serve_ics' ) );
		add_action( 'wp_ajax_nopriv_wpprog_ics', array( __CLASS__, 'serve_ics' ) );
	}

	/**
	 * @param mixed $input
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		return array(
			'enabled' => ! empty( $input['enabled'] ) ? 1 : 0,
		);
	}

	/**
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( self::OPTION, array() );
		return is_array( $settings ) && ! empty( $settings['enabled'] );
	}

	/**
	 * Checkbox in the Plugin administration page.
	 */
	public static function admin_field() {
		$checked = self::is_enabled();
		?>
		<h2>Partage</h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'wpprog_share' ); ?>
			<label for="wpprog_share_enabled">
				<input type="checkbox" id="wpprog_share_enabled" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" <?php checked( $checked ); ?> />
				Afficher les boutons de partage (copier le lien, Facebook, X, e-mail, fichier .ics)
			</label>
			<?php submit_button( 'Enregistrer le réglage de partage' ); ?>
		</form>
		<?php
	}

	/**
	 * Load assets only when a shortcode can display buttons.
	 */
	public static function enqueue_assets() {
		if ( is_admin() || ! self::is_enabled() ) {
			return;
		}

		$load = false;
		global $post;
		if ( $post instanceof WP_Post ) {
			$load = has_shortcode( $post->post_content, 'programmation' )
				|| has_shortcode( $post->post_content, 'programmation_en_cours' );
		}

		if ( ! $load ) {
			$text_widgets = get_option( 'widget_text', array() );
			foreach ( (array) $text_widgets as $widget ) {
				if ( is_array( $widget ) && ! empty( $widget['text'] )
					&& ( has_shortcode( $widget['text'], 'programmation' ) || has_shortcode( $widget['text'], 'programmation_en_cours' ) ) ) {
					$load = true;
					break;
				}
			}
		}

		if ( ! $load ) {
			$widgets = get_option( 'widget_wp_programmation_widget', array() );
			foreach ( (array) $widgets as $widget ) {
				$display = is_array( $widget ) && isset( $widget['display'] ) ? $widget['display'] : '';
				if ( in_array( $display, array( 'table', 'current' ), true ) ) {
					$load = true;
					break;
				}
			}
		}

		if ( apply_filters( 'wpprog_share_load_assets', false ) ) {
			$load = true;
		}

		if ( ! $load ) {
			return;
		}

		wp_enqueue_style(
			'wpprog-share',
			plugins_url( 'css/wpprog-share.css', dirname( __DIR__ ) . '/wp-programmation.php' ),
			array(),
			WP_Programmation::VERSION,
			'all'
		);
		wp_enqueue_script(
			'wpprog-share',
			plugins_url( 'js/wpprog-share.js', dirname( __DIR__ ) . '/wp-programmation.php' ),
			array(),
			WP_Programmation::VERSION,
			true
		);
	}

	/**
	 * Share buttons for one row of [programmation].
	 *
	 * @param int    $id
	 * @param string $title
	 * @return string
	 */
	public static function row_actions( $id, $title = '' ) {
		$id    = (int) $id;
		$title = $title ?: self::event_title( $id );
		return self::buttons( $id, $title, self::event_url( $id ), true );
	}

	/**
	 * Share buttons for [programmation_en_cours].
	 *
	 * @param array $event
	 * @return string
	 */
	public static function current_actions( $event ) {
		$id = isset( $event['id'] ) ? (int) $event['id'] : 0;
		$title = isset( $event['reunion'] ) ? $event['reunion'] : '';
		return '<div class="wpprog-share wpprog-share--current">'
			. '<span class="wpprog-share__label">Partager</span>'
			. self::buttons( $id, $title, self::event_url( $id ), true )
			. '</div>';
	}

	/**
	 * Share buttons for the whole table.
	 *
	 * @return string
	 */
	public static function planning_actions() {
		$url = self::current_url();
		return '<div class="wpprog-share wpprog-share--planning">'
			. '<span class="wpprog-share__label">Partager cette programmation</span>'
			. self::buttons( 0, get_bloginfo( 'name' ), $url, false )
			. '</div>';
	}

	/**
	 * @param int    $id
	 * @param string $title
	 * @param string $url
	 * @param bool   $with_ics
	 * @return string
	 */
	private static function buttons( $id, $title, $url, $with_ics ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return '';
		}

		$title = wp_strip_all_tags( (string) $title );
		$enc_url   = rawurlencode( $url );
		$enc_title = rawurlencode( $title );

		$html = '<span class="wpprog-share__buttons">';

		$html .= '<button type="button" class="wpprog-share__btn wpprog-share__copy" data-wpprog-share-copy="' . esc_url( $url ) . '">'
			. esc_html__( 'Copier le lien', 'csj-programmation' )
			. '</button>';

		$html .= '<a class="wpprog-share__btn" target="_blank" rel="noopener noreferrer" href="'
			. esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . $enc_url )
			. '">Facebook</a>';

		$html .= '<a class="wpprog-share__btn" target="_blank" rel="noopener noreferrer" href="'
			. esc_url( 'https://twitter.com/intent/tweet?url=' . $enc_url . '&text=' . $enc_title )
			. '">X</a>';

		$html .= '<a class="wpprog-share__btn" href="'
			. esc_url( 'mailto:?subject=' . $enc_title . '&body=' . rawurlencode( $url ) )
			. '">E-mail</a>';

		if ( $with_ics && $id > 0 ) {
			$html .= '<a class="wpprog-share__btn" target="_blank" rel="noopener noreferrer" href="'
				. esc_url( self::ics_url( $id ) )
				. '">.ics</a>';
		}

		$html .= '</span>';
		return $html;
	}

	/**
	 * @return string
	 */
	private static function current_url() {
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with esc_url_raw.
		return home_url( $uri );
	}

	/**
	 * @param int $id
	 * @return string
	 */
	private static function event_url( $id ) {
		return self::current_url() . '#wpprog-event-' . (int) $id;
	}

	/**
	 * @param int $id
	 * @return string
	 */
	private static function event_title( $id ) {
		$event = WP_Programmation::event( $id );
		return $event && isset( $event['reunion'] ) ? $event['reunion'] : '';
	}

	/**
	 * @param int $id
	 * @return string
	 */
	private static function ics_url( $id ) {
		return add_query_arg(
			array(
				'action' => 'wpprog_ics',
				'id'     => (int) $id,
				'nonce'  => wp_create_nonce( 'wpprog_ics_' . (int) $id ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Serve a minimal ICS file for one programmed event.
	 */
	public static function serve_ics() {
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! $id || ! wp_verify_nonce( $nonce, 'wpprog_ics_' . $id ) ) {
			status_header( 403 );
			exit;
		}

		$event = WP_Programmation::event( $id );
		if ( ! $event ) {
			status_header( 404 );
			exit;
		}

		$out = self::build_ics( $event );

		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wpprog-event-' . $id . '.ics"' );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ICS payload escaped above.
		exit;
	}

	/**
	 * @param array $event
	 * @return string
	 */
	public static function build_ics( $event ) {
		$title = html_entity_decode( isset( $event['reunion'] ) ? $event['reunion'] : '', ENT_QUOTES, 'UTF-8' );
		$date  = isset( $event['jour'] ) ? (string) $event['jour'] : '';
		$end_date = isset( $event['jour_fin'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $event['jour_fin'] )
			? (string) $event['jour_fin']
			: $date;
		$start_time = isset( $event['heure_est'] ) ? (string) $event['heure_est'] : '';
		$end_time   = isset( $event['heure_est_fin'] ) ? (string) $event['heure_est_fin'] : '';
		if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $start_time ) ) {
			$start_time .= ':00';
		}
		if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $end_time ) ) {
			$end_time .= ':00';
		}
		$tz    = new DateTimeZone( 'America/Toronto' );

		$start = '';
		$end   = '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && '' !== $start_time && '' !== $end_time ) {
			try {
				$s = new DateTimeImmutable( $date . ' ' . $start_time, $tz );
				$e = new DateTimeImmutable( $end_date . ' ' . $end_time, $tz );
				if ( $e <= $s ) {
					$e = $e->modify( '+1 day' );
				}
				$start = 'DTSTART;TZID=America/Toronto:' . $s->format( 'Ymd\THis' ) . "\r\n";
				$end   = 'DTEND;TZID=America/Toronto:' . $e->format( 'Ymd\THis' ) . "\r\n";
			} catch ( Exception $ex ) {
				$start = '';
				$end   = '';
			}
		}

		$out  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//CSJ Programmation//FR\r\nCALSCALE:GREGORIAN\r\n";
		$out .= "BEGIN:VEVENT\r\n";
		$out .= 'UID:wpprog-' . (int) $event['id'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST ) . "\r\n";
		$out .= 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ) . "\r\n";
		$out .= $start . $end;
		$out .= 'SUMMARY:' . self::ics_escape( $title ) . "\r\n";
		if ( ! empty( $event['lien'] ) ) {
			$out .= 'URL:' . esc_url_raw( $event['lien'] ) . "\r\n";
		}
		$out .= "END:VEVENT\r\nEND:VCALENDAR\r\n";
		return $out;
	}

	/**
	 * @param string $value
	 * @return string
	 */
	private static function ics_escape( $value ) {
		$value = str_replace( array( "\r\n", "\n", "\r" ), '\\n', (string) $value );
		return str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), $value );
	}
}
