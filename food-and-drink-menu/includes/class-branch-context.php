<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Shared read-only branch and order snapshot projection. No routing addresses in public responses. */
final class fdmBranchContext {
	const OPTION = 'fdm-branch-config-v1';
	private static $config = array();

	public static function configuration() {
		$site = get_current_blog_id();
		if ( ! isset( self::$config[ $site ] ) ) {
			$value = get_option( self::OPTION, null );
			self::$config[ $site ] = null === $value
				? array( 'schema_version' => 1, 'revision' => 0, 'enabled' => false, 'branches' => array(), 'menu_assignments' => array() )
				: $value;
		}
		return self::$config[ $site ];
	}

	public static function invalidate() {
		unset( self::$config[ get_current_blog_id() ] );
	}

	public static function enabled() {
		$config = self::configuration();
		// A malformed stored registry must fail closed, not reenlist legacy ordering.
		if ( ! is_array( $config ) || 1 !== ( $config['schema_version'] ?? null ) ) return true;
		return ! empty( $config['enabled'] );
	}

	public static function is_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $id );
	}

	public static function for_menu( $menu_id ) {
		$config = self::configuration();
		if ( ! self::enabled() || 1 !== ( $config['schema_version'] ?? null ) ) return array();
		$menu = get_post( $menu_id );
		if ( ! $menu || FDM_MENU_POST_TYPE !== $menu->post_type || 'publish' !== $menu->post_status || '' !== $menu->post_password ) return array();
		$list = array();
		foreach ( array_slice( (array) ( $config['menu_assignments'][ $menu_id ] ?? array() ), 0, 20 ) as $id ) {
			if ( ! self::is_id( $id ) ) continue;
			$row = $config['branches'][ $id ] ?? null;
			if ( is_array( $row ) && empty( $row['archived'] ) && is_string( $row['name'] ?? null ) ) $list[ $id ] = $row['name'];
		}
		return $list;
	}

	public static function page_menus( $page ) {
		if ( ! $page || 'publish' !== $page->post_status || '' !== $page->post_password ) return array();
		if ( FDM_MENU_POST_TYPE === $page->post_type ) return array( (int) $page->ID );
		$ids = array();
		preg_match_all( '/' . get_shortcode_regex( array( 'fdm-menu' ) ) . '/s', $page->post_content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) continue;
			$atts = shortcode_parse_atts( $match[3] );
			if ( is_array( $atts ) && ! empty( $atts['id'] ) ) $ids[] = absint( $atts['id'] );
		}
		$walk = static function ( $blocks ) use ( &$walk, &$ids ) {
			foreach ( $blocks as $block ) {
				if ( 'food-and-drink-menu/menu' === ( $block['blockName'] ?? '' ) && ! empty( $block['attrs']['id'] ) ) $ids[] = absint( $block['attrs']['id'] );
				if ( ! empty( $block['innerBlocks'] ) ) $walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( $page->post_content ) );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	public static function contains_items( $menu, $items ) {
		$sections = array();
		foreach ( array( 'one', 'two' ) as $col ) {
			$sections = array_merge( $sections, array_map( 'absint', explode( ',', (string) get_post_meta( $menu, 'fdm_menu_column_' . $col, true ) ) ) );
		}
		$sections = array_values( array_filter( array_unique( $sections ) ) );
		if ( ! $sections || ! $items ) return false;
		foreach ( $items as $item ) {
			if ( ! has_term( $sections, 'fdm-menu-section', $item->id ) ) return false;
		}
		return true;
	}

	public static function is_online_draft( $id ) {
		$meta = get_post_meta( $id, 'order_data', true );
		return FDM_ORDER_POST_TYPE === get_post_type( $id ) && 'draft' === get_post_status( $id ) && 'online' === ( $meta['accepted_payment_path'] ?? '' );
	}

	public static function routing_for_order( $order, $channel, $legacy ) {
		$data = get_post_meta( $order->id, 'order_data', true );
		return self::order_projection( $data ) ? (string) ( $data['routing_snapshot'][ $channel ] ?? '' ) : $legacy;
	}

	public static function filter_query( $branch ) {
		if ( null === $branch || '' === $branch ) return array();
		if ( 'legacy' === $branch ) return array( 'key' => '_fdm_order_branch_id', 'compare' => 'NOT EXISTS' );
		$config = self::configuration();
		if ( ! self::is_id( $branch ) || ! isset( $config['branches'][ $branch ] ) ) return new WP_Error( 'fdm_invalid_branch_filter', __( 'Choose a known branch or legacy orders.', 'food-and-drink-menu' ), array( 'status' => 400 ) );
		return array( 'key' => '_fdm_order_branch_id', 'value' => $branch, 'compare' => '=' );
	}

	public static function filter_options( $selected ) {
		echo '<option value="">' . esc_html__( 'All branches', 'food-and-drink-menu' ) . '</option>';
		echo '<option value="legacy" ' . selected( $selected, 'legacy', false ) . '>' . esc_html__( 'Legacy orders — no branch recorded', 'food-and-drink-menu' ) . '</option>';
		$config = self::configuration();
		foreach ( (array) ( $config['branches'] ?? array() ) as $id => $row ) {
			$label = $row['name'] ?? '';
			if ( ! empty( $row['archived'] ) ) $label .= ' — ' . __( 'Archived', 'food-and-drink-menu' );
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $selected, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
	}

	public static function order_projection( $metadata ) {
		if ( ! is_array( $metadata ) || 1 !== ( $metadata['branch_snapshot_version'] ?? null ) || ! self::is_id( $metadata['branch_id'] ?? null ) ) return null;
		return array( 'id' => $metadata['branch_id'], 'label' => sanitize_text_field( $metadata['branch_label'] ?? '' ) );
	}
}
