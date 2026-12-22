<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Site-local persistence, never calls adapters or initiates payments. */
final class fdmOrderEventStore {
	private const SCHEMA = 'fdm-order-events-schema';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fdm_order_events';
	}

	public static function available() {
		return 1 === (int) get_option( self::SCHEMA );
	}

	public static function ensure() {
		global $wpdb;
		if ( self::available() ) return true;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta( "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id char(36) NOT NULL,
			order_id bigint(20) unsigned NOT NULL,
			logical_key varchar(32) NOT NULL,
			request_id varchar(80) NOT NULL,
			source_revision bigint(20) unsigned NOT NULL,
			payload text NOT NULL,
			state varchar(16) NOT NULL,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			next_at bigint(20) unsigned NOT NULL DEFAULT 0,
			lease_until bigint(20) unsigned NOT NULL DEFAULT 0,
			owner varchar(36) NOT NULL DEFAULT '',
			delivered_at bigint(20) unsigned NOT NULL DEFAULT 0,
			last_error varchar(32) NOT NULL DEFAULT '',
			replay_actor bigint(20) unsigned NOT NULL DEFAULT 0,
			replay_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY event_id (event_id),
			UNIQUE KEY logical_order (order_id,logical_key),
			KEY due (state,next_at,id),
			KEY retention (state,delivered_at)
		) " . $wpdb->get_charset_collate() . ';' );
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) return false;
		update_option( self::SCHEMA, 1, false );
		return self::available();
	}

	public static function prepare( $order_id, $journal, $intent ) {
		global $wpdb;
		if ( ! self::available() ) return false;
		$table = self::table();
		return 1 === $wpdb->insert( $table, array(
			'event_id' => $intent['payload']['event_id'],
			'order_id' => $order_id,
			'logical_key' => $intent['kind'],
			'request_id' => $journal['request_id'],
			'source_revision' => $journal['revision'],
			'payload' => wp_json_encode( $intent['payload'] ),
			'state' => 'pending',
		) );
	}

	public static function reconcile( $id, $journal, $committed ) {
		global $wpdb;
		$event = $journal['completion']['event'] ?? null;
		if ( ! $event ) return true;
		if ( ! self::available() ) return false;
		$table = self::table();
		$where = array(
			'order_id' => $id, 'event_id' => $event['payload']['event_id'], 'request_id' => $journal['request_id'],
			'source_revision' => $journal['revision'], 'state' => 'pending',
		);
		if ( ! $committed ) return false !== $wpdb->delete( $table, $where );
		$changed = $wpdb->update( $table, array( 'state' => 'queued', 'next_at' => time() ), $where );
		if ( 1 === $changed ) return true;
		$state = $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $table WHERE order_id = %d AND event_id = %s AND request_id = %s AND source_revision = %d", $id, $where['event_id'], $where['request_id'], $where['source_revision'] ) );
		return in_array( $state, array( 'queued', 'delivered', 'failed' ), true );
	}

	public static function erase( $id ) {
		global $wpdb;
		if ( self::available() ) $wpdb->delete( self::table(), array( 'order_id' => $id ) );
	}
}
