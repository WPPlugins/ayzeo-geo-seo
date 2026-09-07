<?php
/**
 * WordPress Dashboard widget rows.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Api\Client;
use Ayzeo\WP\Api\ProjectInfo;
use Ayzeo\WP\Modules\Analysis\AnalysisModule;
use Ayzeo\WP\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rows for the plugin's Dashboard widget: the site score (local audit when
 * the Audit module is installed, otherwise the latest deep scan) and, for
 * Pro projects, the four KPIs with a link to the Overview.
 *
 * Rows are rendered on the ayzeo_dashboard_widget_rows action so every
 * module contributes to ONE widget (the IndexNow module's "Ayzeo" widget,
 * id ayzeo_dashboard_widget, fires it inside its .ayzeo-widget__rows list;
 * rows are <div class="ayzeo-widget__row"> with a __label and a __value).
 * When no widget whose id starts with "ayzeo" exists, this class registers
 * its own widget (id ayzeo_overview) with the same markup and action.
 *
 * The KPI rows never call the platform during the dashboard request: they
 * read the summary transient and, when it is cold, leave placeholders that
 * assets/js/overview.js fills through ayzeo_overview_summary.
 */
final class DashboardWidget {

	const WIDGET_ID     = 'ayzeo_overview';
	const WIDGET_PREFIX = 'ayzeo';
	const ACTION_ROWS   = 'ayzeo_dashboard_widget_rows';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::ACTION_ROWS, array( $this, 'render_rows' ), 20 );
		add_action( 'wp_dashboard_setup', array( $this, 'maybe_register_widget' ), 99 );
	}

	/**
	 * Registers the fallback widget when no other module registered "ayzeo".
	 *
	 * @return void
	 */
	public function maybe_register_widget() {
		if ( ! current_user_can( Ajax::capability() ) || self::widget_exists( self::WIDGET_PREFIX ) ) {
			return;
		}
		wp_add_dashboard_widget( self::WIDGET_ID, __( 'Ayzeo GEO + SEO', 'ayzeo-geo-seo' ), array( $this, 'render_widget' ) );
	}

	/**
	 * Fallback widget body: the rows list plus the Overview footer link.
	 *
	 * @return void
	 */
	public function render_widget() {
		View::render( 'dashboard-widget-shell', array( 'overview_url' => Menu::url( 'ayzeo-overview' ) ), __DIR__ . '/views' );
	}

	/**
	 * Echoes the rows.
	 *
	 * @param array $context Context from the widget owner (overview_url), unused.
	 * @return void
	 */
	public function render_rows( $context = array() ) {
		unset( $context );
		View::render( 'dashboard-widget', $this->rows_data(), __DIR__ . '/views' );
	}

	/**
	 * Data for the rows template.
	 *
	 * @return array
	 */
	public function rows_data() {
		$project   = $this->plugin->get( ProjectInfo::class );
		$connected = $project->is_connected();
		$pro       = $connected && $project->is_pro();
		$kpis      = null;
		if ( $pro ) {
			$kpis = $this->cached_kpis( $project );
		}
		return array(
			'site_score'   => $this->site_score(),
			'connected'    => $connected,
			'pro'          => $pro,
			'knows_plan'   => $project->knows_plan(),
			'kpis'         => $kpis,
			'placeholder'  => $pro && null === $kpis,
			'kpi_labels'   => array(
				'visibility' => __( 'Visibility share', 'ayzeo-geo-seo' ),
				'mention'    => __( 'Mention rate', 'ayzeo-geo-seo' ),
				'citation'   => __( 'Citation rate', 'ayzeo-geo-seo' ),
				'position'   => __( 'Avg. position', 'ayzeo-geo-seo' ),
			),
			'overview_url' => Menu::url( 'ayzeo-overview' ),
			'audit_url'    => Menu::url( 'ayzeo-audit' ),
			'settings_url' => Menu::url( 'ayzeo-settings' ),
			'billing_url'  => $project->deep_link( 'billing' ),
		);
	}

	/**
	 * KPI tiles from the summary transient, null when the cache is cold.
	 *
	 * @param ProjectInfo $project Project info.
	 * @return array|null
	 */
	private function cached_kpis( ProjectInfo $project ) {
		$client = $this->plugin->get( Client::class );
		$hit    = $client->cache()->get( 'summary:' . OverviewModule::DEFAULT_RANGE );
		if ( ! is_array( $hit ) || ! isset( $hit['data'] ) || ! is_array( $hit['data'] ) ) {
			return null;
		}
		$model = Summary::from_payload( $hit['data'], array( 'deep_links' => $project->deep_links() ) );
		return $model['kpis'];
	}

	/**
	 * Site score: the local audit when its module is present, otherwise the
	 * latest deep scan on Ayzeo.
	 *
	 * @return array|null { score, label, meta, url }
	 */
	private function site_score() {
		$audit = $this->audit_score();
		if ( null !== $audit ) {
			return $audit;
		}
		$analysis = $this->plugin->module( 'analysis' );
		if ( $analysis instanceof AnalysisModule ) {
			$latest = $analysis->store()->latest();
			if ( is_array( $latest ) ) {
				return array(
					'score' => '' === (string) $latest['score_percent'] ? null : (int) $latest['score_percent'],
					'label' => __( 'Technical score', 'ayzeo-geo-seo' ),
					/* translators: %s: date */
					'meta'  => sprintf( __( 'Deep scan on Ayzeo, %s', 'ayzeo-geo-seo' ), date_i18n( get_option( 'date_format' ), strtotime( $latest['created_at'] ) ) ),
					'url'   => Menu::url( 'ayzeo-overview' ),
				);
			}
		}
		return null;
	}

	/**
	 * Score of the local Site Audit when the Audit module exists: its store's
	 * site_summary() (score, pages, scanned_at), with generic accessors as a
	 * fallback. Every call is guarded so the widget never fatals while the
	 * Audit module evolves.
	 *
	 * @return array|null
	 */
	private function audit_score() {
		$module = $this->plugin->module( 'audit' );
		if ( ! is_object( $module ) ) {
			return null;
		}
		$store = method_exists( $module, 'store' ) ? $module->store() : null;
		if ( is_object( $store ) && method_exists( $store, 'site_summary' ) ) {
			$summary = $store->site_summary();
			$score   = self::extract_score( $summary );
			if ( null !== $score ) {
				$pages = isset( $summary['pages'] ) ? (int) $summary['pages'] : 0;
				$when  = isset( $summary['scanned_at'] ) && '' !== (string) $summary['scanned_at'] ? date_i18n( get_option( 'date_format' ), strtotime( (string) $summary['scanned_at'] ) ) : '';
				/* translators: 1: number of pages, 2: date */
				$meta = '' !== $when ? sprintf( _n( '%1$s page audited on %2$s', '%1$s pages audited on %2$s', $pages, 'ayzeo-geo-seo' ), number_format_i18n( $pages ), $when ) : __( 'Local site audit', 'ayzeo-geo-seo' );
				return array(
					'score' => $score,
					'label' => __( 'Site score', 'ayzeo-geo-seo' ),
					'meta'  => $meta,
					'url'   => Menu::url( 'ayzeo-audit' ),
				);
			}
			return null;
		}
		$sources = array( $module );
		if ( is_object( $store ) ) {
			$sources[] = $store;
		}
		foreach ( $sources as $source ) {
			foreach ( array( 'site_score', 'latest_score', 'summary' ) as $method ) {
				if ( ! method_exists( $source, $method ) ) {
					continue;
				}
				$score = self::extract_score( call_user_func( array( $source, $method ) ) );
				if ( null !== $score ) {
					return array(
						'score' => $score,
						'label' => __( 'Site score', 'ayzeo-geo-seo' ),
						'meta'  => __( 'Local site audit', 'ayzeo-geo-seo' ),
						'url'   => Menu::url( 'ayzeo-audit' ),
					);
				}
			}
		}
		return null;
	}

	/**
	 * Reads a 0 to 100 score from a number, an array or an object.
	 *
	 * @param mixed $result Accessor result.
	 * @return int|null
	 */
	private static function extract_score( $result ) {
		if ( is_numeric( $result ) ) {
			return max( 0, min( 100, (int) round( (float) $result ) ) );
		}
		if ( is_object( $result ) ) {
			foreach ( array( 'score', 'site_score', 'scorePercent', 'score_percent' ) as $key ) {
				if ( isset( $result->$key ) && is_numeric( $result->$key ) ) {
					return max( 0, min( 100, (int) round( (float) $result->$key ) ) );
				}
				if ( method_exists( $result, $key ) && is_numeric( $result->$key() ) ) {
					return max( 0, min( 100, (int) round( (float) $result->$key() ) ) );
				}
			}
			return null;
		}
		if ( is_array( $result ) ) {
			foreach ( array( 'score', 'site_score', 'scorePercent', 'score_percent' ) as $key ) {
				if ( isset( $result[ $key ] ) && is_numeric( $result[ $key ] ) ) {
					return max( 0, min( 100, (int) round( (float) $result[ $key ] ) ) );
				}
			}
		}
		return null;
	}

	/**
	 * Whether a dashboard widget whose id starts with the prefix is registered
	 * in any context.
	 *
	 * @param string $prefix Widget id prefix.
	 * @return bool
	 */
	private static function widget_exists( $prefix ) {
		global $wp_meta_boxes;
		if ( empty( $wp_meta_boxes['dashboard'] ) || ! is_array( $wp_meta_boxes['dashboard'] ) ) {
			return false;
		}
		foreach ( $wp_meta_boxes['dashboard'] as $context ) {
			if ( ! is_array( $context ) ) {
				continue;
			}
			foreach ( $context as $priority ) {
				if ( ! is_array( $priority ) ) {
					continue;
				}
				foreach ( array_keys( $priority ) as $id ) {
					if ( 0 === strpos( (string) $id, $prefix ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}
