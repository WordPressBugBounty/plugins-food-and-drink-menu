<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Optional navigation between published pages. No booking data or RTB permissions. */
final class fdmReservationLinks {
	const OPTION = 'fdm-reservation-links-v1';
	const SLUG = 'fdm-reservation-links';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register' ) );
		add_action( 'admin_post_fdm_save_reservation_link', array( $this, 'save' ) );
	}
	public static function admin_url() {
		return admin_url( 'edit.php?post_type=fdm-menu&page=' . self::SLUG );
	}
	public function register() {
		add_submenu_page( 'edit.php?post_type=fdm-menu', __( 'Reservation links', 'food-and-drink-menu' ), __( 'Reservation links', 'food-and-drink-menu' ), 'manage_options', self::SLUG, array( $this, 'settings' ) );
	}
	private static function data() {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}
	public static function public_page( $id ) {
		$page = $id ? get_post( $id ) : null;
		return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? $page : null;
	}
	private static function destination_usable( $page, $standalone ) {
		if ( ! $page ) return false;
		if ( $standalone ) return true;
		if ( ! shortcode_exists( 'booking-form' ) ) {
			preg_match_all( '/' . get_shortcode_regex( array( 'booking-form' ) ) . '/s', $page->post_content, $forms, PREG_SET_ORDER );
			foreach ( $forms as $form ) if ( '[' !== $form[1] || ']' !== $form[6] ) return false;
		}
		if ( has_block( 'restaurant-reservations/booking-form', $page ) && ! WP_Block_Type_Registry::get_instance()->is_registered( 'restaurant-reservations/booking-form' ) ) return false;
		return true;
	}
	public static function resolve( $menu_id, $branch = '' ) {
		$data = self::data();
		$key = $branch && isset( fdmBranchContext::for_menu( $menu_id )[ $branch ] ) && isset( $data['links'][ $menu_id . ':' . $branch ] )
			? $menu_id . ':' . $branch : ( isset( $data['links'][ $menu_id ] ) ? $menu_id : 'default' );
		$row = $data['links'][ $key ] ?? array();
		$page = self::public_page( $row['page'] ?? 0 );
		return self::destination_usable( $page, ! empty( $row['standalone'] ) ) ? get_permalink( $page ) : false;
	}
	public static function render( $menu_id, $branch_hint = '' ) {
		$branches = fdmBranchContext::for_menu( $menu_id );
		if ( $branch_hint && isset( $branches[ $branch_hint ] ) ) $branches = array( $branch_hint => $branches[ $branch_hint ] );
		if ( ! $branches ) $branches = array( '' => '' );
		$links = array();
		foreach ( $branches as $id => $label ) {
			$url = self::resolve( $menu_id, $id );
			if ( ! $url ) continue;
			/* translators: %s: branch name */
			$name = $label && count( $branches ) > 1 ? sprintf( __( 'Book a table at %s', 'food-and-drink-menu' ), $label ) : __( 'Book a table', 'food-and-drink-menu' );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
		}
		if ( $links ) echo '<p class="fdm-reservation-links">' . implode( ' · ', $links ) . '</p>'; // Each link is escaped above.
	}
	public function save() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Reservation links cannot be changed by this account.', 'food-and-drink-menu' ), '', array( 'response' => 403 ) );
		check_admin_referer( 'fdm_save_reservation_link' );
		$menu = isset( $_POST['menu'] ) && is_scalar( $_POST['menu'] ) ? absint( $_POST['menu'] ) : 0;
		$branch = isset( $_POST['branch'] ) && is_string( $_POST['branch'] ) ? sanitize_key( wp_unslash( $_POST['branch'] ) ) : '';
		$page = isset( $_POST['page_id'] ) && is_scalar( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
		$revision = isset( $_POST['revision'] ) && is_scalar( $_POST['revision'] ) ? absint( $_POST['revision'] ) : 0;
		if ( ( $menu && ( FDM_MENU_POST_TYPE !== get_post_type( $menu ) || 'publish' !== get_post_status( $menu ) ) )
			|| ( '' !== $branch && ( ! $menu || ! isset( fdmBranchContext::for_menu( $menu )[ $branch ] ) ) )
			|| ( $page && ! self::public_page( $page ) ) ) wp_die( esc_html__( 'Choose a published menu and public reservation page, and a branch assigned to the menu if applicable.', 'food-and-drink-menu' ), '', array( 'response' => 400 ) );
		$key = $menu ? ( $branch ? $menu . ':' . $branch : $menu ) : 'default';
		$data = self::data();
		$data['schema_version'] = 1;
		if ( $page ) $data['links'][ $key ] = array( 'page' => $page, 'standalone' => ! empty( $_POST['standalone'] ) );
		else unset( $data['links'][ $key ] );
		if ( ! fdmVersionedOption::replace( self::OPTION, $revision, $data ) ) wp_die( esc_html__( 'Reservation links changed or could not be saved. Reload before trying again.', 'food-and-drink-menu' ), '', array( 'response' => 409 ) );
		wp_safe_redirect( self::admin_url() );
		exit;
	}
	public function settings() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$data = self::data();
		$menus = get_posts( array( 'post_type' => FDM_MENU_POST_TYPE, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Reservation links', 'food-and-drink-menu' ); ?></h1>
			<p><?php esc_html_e( 'Optionally add a booking link to your menus. Use your site navigation or a WordPress Buttons block on the reservation page to add a “View menu” link back.', 'food-and-drink-menu' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fdm_save_reservation_link">
				<input type="hidden" name="revision" value="<?php echo esc_attr( $data['revision'] ?? 0 ); ?>">
				<?php wp_nonce_field( 'fdm_save_reservation_link' ); ?>
				<p><label for="fdm-rsv-menu"><?php esc_html_e( 'Menu', 'food-and-drink-menu' ); ?></label>
				<select name="menu" id="fdm-rsv-menu"><option value="0"><?php esc_html_e( 'Site default', 'food-and-drink-menu' ); ?></option>
					<?php foreach ( $menus as $menu ) : ?><option value="<?php echo esc_attr( $menu->ID ); ?>"><?php echo esc_html( $menu->post_title ); ?></option><?php endforeach; ?>
				</select></p>
				<p><label for="fdm-rsv-branch"><?php esc_html_e( 'Branch override (optional)', 'food-and-drink-menu' ); ?></label>
				<select name="branch" id="fdm-rsv-branch"><option value=""><?php esc_html_e( 'All branches for this menu', 'food-and-drink-menu' ); ?></option>
					<?php $config = fdmBranchContext::configuration(); foreach ( (array) ( $config['branches'] ?? array() ) as $id => $row ) : if ( ! empty( $row['archived'] ) ) continue; ?>
						<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row['name'] ); ?></option>
					<?php endforeach; ?>
				</select></p>
				<p><label for="fdm-rsv-page"><?php esc_html_e( 'Reservation page', 'food-and-drink-menu' ); ?></label>
				<?php wp_dropdown_pages( array( 'name' => 'page_id', 'id' => 'fdm-rsv-page', 'show_option_none' => __( 'None (remove this link)', 'food-and-drink-menu' ), 'option_none_value' => 0, 'post_status' => 'publish' ) ); ?></p>
				<p><label><input type="checkbox" name="standalone" value="1"> <?php esc_html_e( 'This page is useful without the Restaurant Reservations booking form.', 'food-and-drink-menu' ); ?></label></p>
				<?php submit_button( __( 'Save reservation link', 'food-and-drink-menu' ) ); ?>
			</form>
			<h2><?php esc_html_e( 'Saved destinations', 'food-and-drink-menu' ); ?></h2>
			<?php if ( empty( $data['links'] ) ) : ?><p><?php esc_html_e( 'No reservation links have been set.', 'food-and-drink-menu' ); ?></p><?php endif; ?>
			<ul class="ul-disc">
				<?php foreach ( (array) ( $data['links'] ?? array() ) as $key => $row ) :
					$parts = explode( ':', (string) $key );
					$title = 'default' === $key ? __( 'Site default', 'food-and-drink-menu' ) : get_the_title( (int) $key );
					if ( isset( $parts[1] ) ) $title .= ' — ' . ( $config['branches'][ $parts[1] ]['name'] ?? $parts[1] );
					$page = self::public_page( $row['page'] ?? 0 ); ?>
					<li><?php echo esc_html( $title ); ?>:
						<?php if ( self::destination_usable( $page, ! empty( $row['standalone'] ) ) ) : ?>
							<a href="<?php echo esc_url( get_permalink( $page ) ); ?>"><?php echo esc_html( get_the_title( $page ) ); ?></a>
						<?php else : esc_html_e( 'Unavailable. Select a public page or restore its booking form.', 'food-and-drink-menu' ); endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
