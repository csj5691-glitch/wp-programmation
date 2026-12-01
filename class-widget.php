<?php
/**
 * Widget « Programmation ».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_Programmation_Widget extends WP_Widget {

	/**
	 * Register the widget.
	 */
	public function __construct() {
		parent::__construct(
			'wp_programmation_widget',
			'Programmation',
			array(
				'description' => 'Affiche la programmation, le formulaire d’ajout ou l’événement en cours.',
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args
	 * @param array $instance
	 */
	public function widget( $args, $instance ) {
		$title   = isset( $instance['title'] ) ? $instance['title'] : 'Programmation';
		$display = isset( $instance['display'] ) ? $instance['display'] : 'table';

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		if ( '' !== trim( $title ) ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		}

		if ( 'form' === $display ) {
			echo WP_Programmation::sc_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
				array(
					'access' => isset( $instance['access'] ) ? $instance['access'] : 'admin', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Value validated in update().
				)
			);
		} elseif ( 'current' === $display ) {
			echo WP_Programmation::sc_current( array( 'show_visitor_time' => '1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		} else {
			$atts = array( 'show_visitor_time' => '0' );
			if ( ! empty( $instance['type'] ) ) {
				$atts['type'] = $instance['type'];
			}
			if ( ! empty( $instance['jour'] ) ) {
				$atts['jour'] = $instance['jour'];
			}
			echo WP_Programmation::sc_table( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		}

		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance
	 * @return string
	 */
	public function form( $instance ) {
		$title   = isset( $instance['title'] ) ? $instance['title'] : 'Programmation';
		$display = isset( $instance['display'] ) ? $instance['display'] : 'table';
		$access  = isset( $instance['access'] ) ? $instance['access'] : 'admin';
		$type    = isset( $instance['type'] ) ? $instance['type'] : '';
		$jour    = isset( $instance['jour'] ) ? $instance['jour'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Titre :</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>">Afficher :</label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'display' ) ); ?>">
				<option value="table" <?php selected( 'table', $display ); ?>>La programmation (table)</option>
				<option value="current" <?php selected( 'current', $display ); ?>>L’événement en cours</option>
				<option value="form" <?php selected( 'form', $display ); ?>>Le formulaire d’ajout</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'access' ) ); ?>">Accès au formulaire :</label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'access' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'access' ) ); ?>">
				<option value="admin" <?php selected( 'admin', $access ); ?>>Administrateurs</option>
				<option value="logged" <?php selected( 'logged', $access ); ?>>Utilisateurs connectés</option>
				<option value="public" <?php selected( 'public', $access ); ?>>Tout le monde</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>">Filtre type (facultatif) :</label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'type' ) ); ?>">
				<option value="">Tous</option>
				<option value="normal" <?php selected( 'normal', $type ); ?>>Normal</option>
				<option value="atelier" <?php selected( 'atelier', $type ); ?>>Atélier</option>
				<option value="service" <?php selected( 'service', $type ); ?>>Service</option>
				<option value="groupe de travail" <?php selected( 'groupe de travail', $type ); ?>>Groupe de travail</option>
				<option value="activite" <?php selected( 'activite', $type ); ?>>Activité</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'jour' ) ); ?>">Filtre jour (facultatif) :</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'jour' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'jour' ) ); ?>" type="text" placeholder="2026-12-24 ou 2026-12" value="<?php echo esc_attr( $jour ); ?>" />
		</p>
		<?php
		return '';
	}

	/**
	 * Save widget options.
	 *
	 * @param array $new_instance
	 * @param array $old_instance
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array();
		$instance['title']   = isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';
		$instance['display'] = isset( $new_instance['display'] ) && in_array( $new_instance['display'], array( 'table', 'current', 'form' ), true ) ? $new_instance['display'] : 'table';
		$instance['access']  = isset( $new_instance['access'] ) && in_array( $new_instance['access'], array( 'admin', 'logged', 'public' ), true ) ? $new_instance['access'] : 'admin';
		$instance['type']    = isset( $new_instance['type'] ) && in_array( $new_instance['type'], array( 'normal', 'service' ), true ) ? $new_instance['type'] : '';
		$instance['jour']    = isset( $new_instance['jour'] ) ? sanitize_text_field( $new_instance['jour'] ) : '';
		return $instance;
	}
}
