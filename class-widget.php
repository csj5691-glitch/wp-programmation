<?php
/**
 * Widget « Programmation ».
 *
 * @package CSJ_Programmation
 * @author  Klodd65
 * @copyright 2026 Klodd65 — CSJ Programmation
 * @license GPL v2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CSJ_Programmation_Widget extends WP_Widget {

	/**
	 * Register the widget.
	 */
	public function __construct() {
		parent::__construct(
			'wp_programmation_widget',
			__( 'Schedule', 'csj-programmation' ),
			array(
				'description' => __( 'Displays the schedule, the add form, or the current event.', 'csj-programmation' ),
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
		$title   = isset( $instance['title'] ) ? $instance['title'] : __( 'Schedule', 'csj-programmation' );
		$display = isset( $instance['display'] ) ? $instance['display'] : 'table';

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		// In "Current event" mode the title becomes the big centred heading on
		// the first line of the card (see the heading attribute in sc_current()).
		if ( '' !== trim( $title ) && 'current' !== $display ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
		}

		if ( 'form' === $display ) {
			echo CSJ_Programmation::sc_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
				array(
					'access' => isset( $instance['access'] ) ? $instance['access'] : 'admin', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Value validated in update().
				)
			);
		} elseif ( 'current' === $display ) {
			echo CSJ_Programmation::sc_current( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
				array(
					'show_visitor_time' => '1',
					'heading'           => trim( $title ), // Value validated in update() and escaped in sc_current().
					'background'        => isset( $instance['background'] ) ? $instance['background'] : '', // URL validated in update().
				)
			);
		} else {
			$atts = array( 'show_visitor_time' => '0' );
			if ( ! empty( $instance['type'] ) ) {
				$atts['type'] = $instance['type'];
			}
			if ( ! empty( $instance['jour'] ) ) {
				$atts['jour'] = $instance['jour'];
			}
			echo CSJ_Programmation::sc_table( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted shortcode output; already escaped in the shortcode method.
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
		$title   = isset( $instance['title'] ) ? $instance['title'] : __( 'Schedule', 'csj-programmation' );
		$display = isset( $instance['display'] ) ? $instance['display'] : 'table';
		$access  = isset( $instance['access'] ) ? $instance['access'] : 'admin';
		$type    = isset( $instance['type'] ) ? $instance['type'] : '';
		$jour    = isset( $instance['jour'] ) ? $instance['jour'] : '';
		$background = isset( $instance['background'] ) ? $instance['background'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'csj-programmation' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>"><?php esc_html_e( 'Display:', 'csj-programmation' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'display' ) ); ?>">
				<option value="table" <?php selected( 'table', $display ); ?>><?php esc_html_e( 'Schedule (table)', 'csj-programmation' ); ?></option>
				<option value="current" <?php selected( 'current', $display ); ?>><?php esc_html_e( 'Current event', 'csj-programmation' ); ?></option>
				<option value="form" <?php selected( 'form', $display ); ?>><?php esc_html_e( 'Add event form', 'csj-programmation' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'access' ) ); ?>"><?php esc_html_e( 'Form access:', 'csj-programmation' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'access' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'access' ) ); ?>">
				<option value="admin" <?php selected( 'admin', $access ); ?>><?php esc_html_e( 'Administrators', 'csj-programmation' ); ?></option>
				<option value="logged" <?php selected( 'logged', $access ); ?>><?php esc_html_e( 'Logged-in users', 'csj-programmation' ); ?></option>
				<option value="public" <?php selected( 'public', $access ); ?>><?php esc_html_e( 'Everyone', 'csj-programmation' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>"><?php esc_html_e( 'Type filter (optional):', 'csj-programmation' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'type' ) ); ?>">
				<option value=""><?php esc_html_e( 'All', 'csj-programmation' ); ?></option>
				<option value="normal" <?php selected( 'normal', $type ); ?>><?php esc_html_e( 'Normal', 'csj-programmation' ); ?></option>
				<option value="atelier" <?php selected( 'atelier', $type ); ?>><?php esc_html_e( 'Workshop', 'csj-programmation' ); ?></option>
				<option value="service" <?php selected( 'service', $type ); ?>><?php esc_html_e( 'Service', 'csj-programmation' ); ?></option>
				<option value="groupe de travail" <?php selected( 'groupe de travail', $type ); ?>><?php esc_html_e( 'Workgroup', 'csj-programmation' ); ?></option>
				<option value="activite" <?php selected( 'activite', $type ); ?>><?php esc_html_e( 'Activity', 'csj-programmation' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'jour' ) ); ?>"><?php esc_html_e( 'Day filter (optional):', 'csj-programmation' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'jour' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'jour' ) ); ?>" type="text" placeholder="<?php esc_attr_e( '2026-12-24 or 2026-12', 'csj-programmation' ); ?>" value="<?php echo esc_attr( $jour ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'background' ) ); ?>"><?php esc_html_e( 'Background image URL (optional, current event):', 'csj-programmation' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'background' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'background' ) ); ?>" type="url" placeholder="https://…/image.webp" value="<?php echo esc_attr( $background ); ?>" />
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
		$instance['background'] = isset( $new_instance['background'] ) ? esc_url_raw( $new_instance['background'] ) : '';
		return $instance;
	}
}
