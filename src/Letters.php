<?php
/**
 * The book in which every alert is written down.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

// The own table needs own queries, and what they read has to be fresh.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders

/**
 * One line for each alert and place. It says what waits, what has arrived, and
 * what went wrong.
 */
final class Letters {

	private const VERSION = 1;

	/** A server can stop in the middle. After so many seconds the line is free again. */
	private const STUCK = 600;

	/** Days until a line is thrown away. */
	private const KEPT = 30;

	/**
	 * Name of the table.
	 */
	private static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'order_alerts';
	}

	/**
	 * Makes the table, when it is not there yet.
	 */
	public static function install(): void {
		if ( self::VERSION === (int) get_option( 'order_alerts_table' ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				made int(10) unsigned NOT NULL,
				due int(10) unsigned NOT NULL,
				taken int(10) unsigned NOT NULL DEFAULT 0,
				place varchar(20) NOT NULL,
				rule varchar(20) NOT NULL,
				object_id bigint(20) unsigned NOT NULL,
				state varchar(10) NOT NULL DEFAULT 'waits',
				is_night tinyint(1) NOT NULL DEFAULT 0,
				tries tinyint(3) unsigned NOT NULL DEFAULT 0,
				claim varchar(20) NOT NULL DEFAULT '',
				title varchar(200) NOT NULL DEFAULT '',
				problem varchar(200) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY place_state_due (place, state, due)
			) {$wpdb->get_charset_collate()};"
		);

		update_option( 'order_alerts_table', self::VERSION, true );
	}

	/**
	 * Writes down a new alert.
	 *
	 * @param string $place     For example "slack".
	 * @param string $rule      The rule that rang.
	 * @param int    $object_id Number of the order or the product.
	 * @param int    $due       When it should go.
	 * @param bool   $is_night  Does it wait for the morning?
	 */
	public function add( string $place, string $rule, int $object_id, int $due, bool $is_night ): void {
		global $wpdb;
		self::install();

		$wpdb->insert(
			self::table(),
			array(
				'made'      => Queue::now(),
				'due'       => $due,
				'place'     => $place,
				'rule'      => $rule,
				'object_id' => $object_id,
				'is_night'  => (int) $is_night,
			)
		);
	}

	/**
	 * Takes everything that should go to a place now, and what could not arrive
	 * before: when Slack is back, nobody waits for the next try. Two jobs that
	 * run at the same moment never get the same line.
	 *
	 * @param string $place For example "slack".
	 * @return object[]
	 */
	public function take( string $place ): array {
		global $wpdb;

		$table = self::table();
		$claim = wp_generate_password( 20, false );
		$now   = Queue::now();

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $table SET state = 'goes', claim = %s, taken = %d WHERE place = %s AND (
					( state = 'waits' AND ( due <= %d OR tries > 0 ) ) OR
					( state = 'goes' AND taken <= %d )
				)",
				$claim,
				$now,
				$place,
				$now,
				$now - self::STUCK
			)
		);

		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE claim = %s ORDER BY id", $claim ) );
	}

	/**
	 * When the last message went to a place, or 0.
	 *
	 * @param string $place For example "slack".
	 */
	public function last( string $place ): int {
		global $wpdb;

		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX( taken ) FROM $table WHERE place = %s AND state = 'done'", $place ) );
	}

	/**
	 * Changes one line.
	 *
	 * @param int   $id      Its number.
	 * @param array $changes The new values.
	 */
	public function change( int $id, array $changes ): void {
		global $wpdb;

		$wpdb->update( self::table(), $changes, array( 'id' => $id ) );
	}

	/**
	 * One line.
	 *
	 * @param int $id Its number.
	 */
	public function get( int $id ): ?object {
		global $wpdb;

		$table = self::table();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
	}

	/**
	 * The newest lines.
	 *
	 * @param int $count How many.
	 * @return object[]
	 */
	public function newest( int $count ): array {
		global $wpdb;
		self::install();

		$table = self::table();

		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY id DESC LIMIT %d", $count ) );
	}

	/**
	 * Throws old lines away.
	 */
	public function clean(): void {
		global $wpdb;

		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE made < %d AND state IN ( 'done', 'lost' )", Queue::now() - self::KEPT * DAY_IN_SECONDS ) );
	}
}
