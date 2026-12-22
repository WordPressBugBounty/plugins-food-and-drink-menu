<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Atomic storage for already authorized and validated configuration. */
final class fdmVersionedOption {
	public static function replace( $name, $revision, $next ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( $wpdb->last_error ) return false;
		$before = null === $raw ? array() : maybe_unserialize( $raw );
		if ( ! is_array( $before ) || (int) ( $before['revision'] ?? 0 ) !== $revision ) return false;
		$next['revision'] = $revision + 1;
		if ( null === $raw ) {
			// add_option uses an upsert in newer WP releases. A losing insert must never overwrite a winner.
			$changed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, maybe_serialize( $next ) ) );
		} else {
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s", maybe_serialize( $next ), $name, $raw ) );
		}
		if ( 1 !== $changed ) return false;
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return true;
	}
}
