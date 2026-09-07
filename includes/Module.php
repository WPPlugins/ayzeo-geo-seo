<?php
/**
 * Base class for plugin modules.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A module owns a feature end to end: hooks, AJAX actions, tables, cron events
 * and the cards, tabs, columns or settings sections it contributes to screens.
 *
 * Lifecycle:
 * - register()       runs on every request as soon as the plugin boots. Add hooks
 *                    here (also AJAX actions through Admin\Ajax::register()).
 *                    Never translate strings or touch the database in register().
 * - install_tables() returns CREATE TABLE statements; Upgrade runs them through
 *                    dbDelta() on activation and whenever the plugin version changes.
 * - cron_events()    returns hook => recurrence pairs that Upgrade schedules once
 *                    and deactivate() clears. Hooks must start with "ayzeo_".
 * - activate()       runs on plugin activation after the tables exist.
 * - deactivate()     runs on plugin deactivation (cron events are cleared for you).
 */
abstract class Module {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Unique module id, lowercase, e.g. "indexnow".
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Adds hooks. Called once per request during boot.
	 *
	 * @return void
	 */
	public function register() {}

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public function activate() {}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public function deactivate() {}

	/**
	 * CREATE TABLE statements in dbDelta() format.
	 *
	 * @return string[]
	 */
	public function install_tables() {
		return array();
	}

	/**
	 * Table names owned by this module, without the WordPress prefix.
	 *
	 * @return string[]
	 */
	public function table_names() {
		return array();
	}

	/**
	 * Recurring cron events as hook => recurrence ("hourly", "twicedaily", "daily", "weekly").
	 *
	 * @return array<string,string>
	 */
	public function cron_events() {
		return array();
	}

	/**
	 * API client shortcut.
	 *
	 * @return Api\Client
	 */
	protected function api() {
		return $this->plugin->get( Api\Client::class );
	}

	/**
	 * Project info shortcut.
	 *
	 * @return Api\ProjectInfo
	 */
	protected function project() {
		return $this->plugin->get( Api\ProjectInfo::class );
	}

	/**
	 * Full table name with the WordPress prefix.
	 *
	 * @param string $name Table name without prefix.
	 * @return string
	 */
	protected function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . $name;
	}
}
