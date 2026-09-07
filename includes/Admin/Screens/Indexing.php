<?php
/**
 * Indexing and Crawlers screen.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Screen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabbed screen. Tabs come from the ayzeo_indexing_tabs filter:
 *   array( 'id' => 'llms', 'label' => 'llms.txt', 'render' => callable, 'priority' => 10,
 *          'script' => 'llms', 'deps' => array( 'ayzeo-marked' ), 'enqueue' => callable|null, 'description' => '' )
 * render( Screen $screen ) echoes the panel; script names assets/js/<script>.js
 * for the active tab; enqueue runs on admin_enqueue_scripts for the active tab.
 */
final class Indexing extends Screen {

	/**
	 * Resolved tabs.
	 *
	 * @var array|null
	 */
	private $tabs = null;

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-indexing';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Indexing and Crawlers', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'How search engines and AI crawlers discover and read your site.', 'ayzeo-geo-seo' );
	}

	/**
	 * Tabs sorted by priority.
	 *
	 * @return array
	 */
	public function tabs() {
		if ( null === $this->tabs ) {
			/**
			 * Filters the tabs of the Indexing and Crawlers screen.
			 *
			 * @param array  $tabs   Tab definitions, see class docblock.
			 * @param Screen $screen This screen.
			 */
			$tabs = apply_filters( 'ayzeo_indexing_tabs', array(), $this );
			$list = array();
			foreach ( (array) $tabs as $tab ) {
				if ( ! is_array( $tab ) || empty( $tab['id'] ) || empty( $tab['render'] ) || ! is_callable( $tab['render'] ) ) {
					continue;
				}
				$id          = sanitize_key( $tab['id'] );
				$list[ $id ] = array(
					'id'          => $id,
					'label'       => isset( $tab['label'] ) ? (string) $tab['label'] : $id,
					'description' => isset( $tab['description'] ) ? (string) $tab['description'] : '',
					'render'      => $tab['render'],
					'priority'    => isset( $tab['priority'] ) ? (int) $tab['priority'] : 10,
					'script'      => isset( $tab['script'] ) ? sanitize_key( $tab['script'] ) : '',
					'deps'        => isset( $tab['deps'] ) && is_array( $tab['deps'] ) ? array_map( 'sanitize_key', $tab['deps'] ) : array(),
					'enqueue'     => isset( $tab['enqueue'] ) && is_callable( $tab['enqueue'] ) ? $tab['enqueue'] : null,
				);
			}
			uasort(
				$list,
				function ( $a, $b ) {
					return $a['priority'] - $b['priority'];
				}
			);
			$this->tabs = $list;
		}
		return $this->tabs;
	}

	/**
	 * Active tab id from the URL, defaults to the first tab.
	 *
	 * @return string
	 */
	public function active_tab() {
		$tabs = $this->tabs();
		if ( empty( $tabs ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( '' !== $requested && isset( $tabs[ $requested ] ) ) {
			return $requested;
		}
		reset( $tabs );
		return (string) key( $tabs );
	}

	/**
	 * Script of the active tab.
	 *
	 * @return string
	 */
	public function script() {
		$tabs   = $this->tabs();
		$active = $this->active_tab();
		return isset( $tabs[ $active ] ) ? $tabs[ $active ]['script'] : '';
	}

	/**
	 * Script dependencies of the active tab.
	 *
	 * @return string[]
	 */
	public function script_deps() {
		$tabs   = $this->tabs();
		$active = $this->active_tab();
		return isset( $tabs[ $active ] ) ? $tabs[ $active ]['deps'] : array();
	}

	/**
	 * Enqueue callback of the active tab.
	 *
	 * @return void
	 */
	public function enqueue() {
		$tabs   = $this->tabs();
		$active = $this->active_tab();
		if ( isset( $tabs[ $active ] ) && null !== $tabs[ $active ]['enqueue'] ) {
			call_user_func( $tabs[ $active ]['enqueue'], $this );
		}
	}

	/**
	 * Script config.
	 *
	 * @return array
	 */
	public function script_config() {
		return array( 'indexingTab' => $this->active_tab() );
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $id Tab id.
	 * @return string
	 */
	public function tab_url( $id ) {
		return $this->url( array( 'tab' => sanitize_key( $id ) ) );
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		return array(
			'tabs'   => $this->tabs(),
			'active' => $this->active_tab(),
			'screen' => $this,
		);
	}
}
