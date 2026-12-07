<?php
/**
 * Database tables, activation and the daily clean-up.
 *
 * Every write Sitewire makes is one small row. Clean-up deletes in small batches,
 * because some shared hosts drop the database connection on large writes.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and maintains Sitewire's tables.
 */
final class Installer {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'sitewire_db_version';
	const CRON_HOOK         = 'sitewire_daily_cleanup';
	const BATCH             = 200;

	/**
	 * Table names.
	 *
	 * @param string $name clients|tokens|log.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sitewire_' . $name;
	}

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		if ( Settings::has_code_feature() ) {
			Sandbox::ensure_dir();
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
	}

	/**
	 * Plugin deactivation: stop the cron job. Data stays until uninstall.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Create tables if the stored DB version is old (covers updates without re-activation).
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Create or update the tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$clients = self::table( 'clients' );
		$tokens  = self::table( 'tokens' );
		$log     = self::table( 'log' );

		dbDelta(
			"CREATE TABLE {$clients} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				client_id varchar(191) NOT NULL,
				client_secret_hash char(64) NOT NULL DEFAULT '',
				client_name varchar(200) NOT NULL DEFAULT '',
				redirect_uris text NOT NULL,
				client_type varchar(20) NOT NULL DEFAULT 'dynamic',
				created_at datetime NOT NULL,
				last_used_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY client_id (client_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$tokens} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token_hash char(64) NOT NULL,
				token_type varchar(16) NOT NULL,
				client_id varchar(191) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				scope varchar(100) NOT NULL DEFAULT '',
				resource varchar(255) NOT NULL DEFAULT '',
				code_challenge varchar(128) NOT NULL DEFAULT '',
				redirect_uri varchar(500) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				KEY client_id (client_id),
				KEY expires_at (expires_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				client varchar(191) NOT NULL DEFAULT '',
				ability varchar(191) NOT NULL DEFAULT '',
				status varchar(16) NOT NULL DEFAULT '',
				dry_run tinyint(1) NOT NULL DEFAULT 0,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				input_summary text NOT NULL,
				message varchar(500) NOT NULL DEFAULT '',
				ip varchar(45) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY ability (ability)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Daily clean-up: expired tokens, unused clients, old log rows. Small batches only
	 * (at most 20 batches of self::BATCH rows per table per run).
	 */
	public static function daily_cleanup() {
		global $wpdb;
		$tokens  = self::table( 'tokens' );
		$clients = self::table( 'clients' );
		$log     = self::table( 'log' );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$days    = (int) Settings::get( 'log_retention_days', 30 );
		$old     = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		for ( $i = 0; $i < 20; $i++ ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE expires_at < %s LIMIT %d', $tokens, $now, self::BATCH ) );
			if ( ! self::delete_ids( $tokens, $ids ) ) {
				break;
			}
		}

		// Clients that registered but never finished connecting within a day.
		for ( $i = 0; $i < 20; $i++ ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE last_used_at IS NULL AND created_at < %s AND client_id NOT IN (SELECT client_id FROM %i) LIMIT %d', $clients, $cutoff, $tokens, self::BATCH ) );
			if ( ! self::delete_ids( $clients, $ids ) ) {
				break;
			}
		}

		for ( $i = 0; $i < 20; $i++ ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s LIMIT %d', $log, $old, self::BATCH ) );
			if ( ! self::delete_ids( $log, $ids ) ) {
				break;
			}
		}
		// phpcs:enable

		Rate_Limiter::cleanup();
	}

	/**
	 * Delete rows by ID (one small statement).
	 *
	 * @param string $table Table name.
	 * @param array  $ids   Row IDs.
	 * @return bool False when there was nothing to delete.
	 */
	private static function delete_ids( $table, $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return false;
		}
		$ids          = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is only %d markers.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $ids ) ) );
		return true;
	}
}
