<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Optional local feedback draft. Nothing is saved or sent by the plugin. */
class fdmDeactivationSurvey {
	public function __construct() {
		add_action( 'current_screen', array( $this, 'maybe_add_survey' ) );
	}

	public function maybe_add_survey( $screen ) {
		if ( ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) return;
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_footer', array( $this, 'render' ) );
	}

	public function enqueue() {
		wp_enqueue_style( 'fdm-deactivation-css', FDM_PLUGIN_URL . '/assets/css/plugin-deactivation.css', array(), FDM_VERSION );
		wp_enqueue_script( 'fdm-deactivation-js', FDM_PLUGIN_URL . '/assets/js/plugin-deactivation.js', array(), FDM_VERSION, true );
	}

	public function render() {
		?>
		<dialog id="fdm-deactivate-survey-restaurant-menu" aria-labelledby="fdm-feedback-title" data-plugin="<?php echo esc_attr( FDM_PLUGIN_FNAME ); ?>">
			<form method="dialog">
				<h2 id="fdm-feedback-title"><?php esc_html_e( 'Optional feedback', 'food-and-drink-menu' ); ?></h2>
				<p><?php esc_html_e( 'You can draft feedback here and copy it to share yourself. Nothing is saved or sent. Avoid adding personal information or license keys.', 'food-and-drink-menu' ); ?></p>
				<label for="fdm-feedback-reason"><?php esc_html_e( 'Reason (optional)', 'food-and-drink-menu' ); ?></label>
				<select id="fdm-feedback-reason">
					<option value=""><?php esc_html_e( 'Choose a reason', 'food-and-drink-menu' ); ?></option>
					<option value="no_longer_needed"><?php esc_html_e( 'I no longer need the plugin', 'food-and-drink-menu' ); ?></option>
					<option value="switching"><?php esc_html_e( 'I am switching plugins', 'food-and-drink-menu' ); ?></option>
					<option value="could_not_use"><?php esc_html_e( 'I could not get it to work', 'food-and-drink-menu' ); ?></option>
					<option value="temporary"><?php esc_html_e( 'This is temporary', 'food-and-drink-menu' ); ?></option>
					<option value="other"><?php esc_html_e( 'Other', 'food-and-drink-menu' ); ?></option>
				</select>
				<p><label for="fdm-feedback-text"><?php esc_html_e( 'Details (optional)', 'food-and-drink-menu' ); ?></label>
					<textarea id="fdm-feedback-text" rows="4" maxlength="1000"></textarea></p>
				<p><button type="button" id="fdm-feedback-copy" class="button"><?php esc_html_e( 'Prepare text to copy', 'food-and-drink-menu' ); ?></button></p>
				<p id="fdm-feedback-preview-wrap" hidden><label for="fdm-feedback-preview"><?php esc_html_e( 'Select and copy this draft', 'food-and-drink-menu' ); ?></label>
					<textarea id="fdm-feedback-preview" readonly rows="4"></textarea></p>
				<div class="fdm-feedback-actions">
					<a class="button button-primary" id="fdm-feedback-deactivate" autofocus><?php esc_html_e( 'Skip and Deactivate', 'food-and-drink-menu' ); ?></a>
					<button class="button" type="submit"><?php esc_html_e( 'Cancel', 'food-and-drink-menu' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}
}
