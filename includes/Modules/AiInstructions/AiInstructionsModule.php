<?php
/**
 * AI instructions page module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\AiInstructions;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Api\ErrorMapper;
use Ayzeo\WP\Module;
use Ayzeo\WP\Modules\Audit\AuditModule;
use Ayzeo\WP\Modules\Audit\Catalogue;
use Ayzeo\WP\Modules\Llms\Visibility;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "AI instructions page" tab on Indexing and Crawlers: a form whose
 * answers become the page text, a page draft in WordPress, and an optional
 * first draft written by Ayzeo (a free Ayzeo account is enough). Nothing is
 * published here.
 *
 * AJAX: ayzeo_ai_page_build (answers), ayzeo_ai_page_save (text, overwrite),
 * ayzeo_ai_page_ayzeo_draft.
 */
final class AiInstructionsModule extends Module {

	const TAB              = 'ai-instructions';
	const THROTTLE         = 'ayzeo_ai_page_throttle';
	const THROTTLE_SECONDS = 15;
	const VIEWS            = __DIR__ . '/views';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'ai_instructions';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'ayzeo_indexing_tabs', array( $this, 'add_tab' ) );
		Ajax::register( 'ayzeo_ai_page_build', array( $this, 'ajax_build' ) );
		Ajax::register( 'ayzeo_ai_page_save', array( $this, 'ajax_save' ) );
		Ajax::register( 'ayzeo_ai_page_ayzeo_draft', array( $this, 'ajax_ayzeo_draft' ) );
	}

	/**
	 * Address of the tab.
	 *
	 * @return string
	 */
	public static function tab_url() {
		return Menu::url( 'ayzeo-indexing', array( 'tab' => self::TAB ) );
	}

	/**
	 * Adds the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[] = array(
			'id'          => self::TAB,
			'label'       => __( 'AI instructions page', 'ayzeo-geo-seo' ),
			'description' => __( 'One public page with the facts about your company that an AI assistant can read and quote.', 'ayzeo-geo-seo' ),
			'priority'    => 12,
			'script'      => 'ai-instructions',
			'deps'        => array( 'ayzeo-marked' ),
			'enqueue'     => array( $this, 'enqueue' ),
			'render'      => array( $this, 'render_tab' ),
		);
		return $tabs;
	}

	/**
	 * Enqueues marked for the preview.
	 *
	 * @return void
	 */
	public function enqueue() {
		$this->plugin->get( Assets::class )->enqueue_vendor( 'marked' );
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public function render_tab() {
		$project = $this->project();
		$store   = $this->answers();
		View::render(
			'ai-instructions-tab',
			array(
				'answers'      => $store->all(),
				'links'        => $store->links(),
				'page'         => $this->page_state(),
				'site_public'  => Visibility::site_is_public(),
				'help_url'     => Catalogue::AI_INSTRUCTIONS_HELP_URL,
				'connected'    => $project->is_connected(),
				'domain'       => $project->domain(),
				'per_day'      => $project->limit( 'aiInstructionsDraftsPerDay' ),
				'limits_text'  => self::limits_text( $project->draft_limits() ),
				'settings_url' => Menu::url( 'ayzeo-settings' ),
				'signup_url'   => $project->deep_link( 'trial' ),
			),
			self::VIEWS
		);
	}

	/* ---------- AJAX ---------- */

	/**
	 * Stores the answers and returns the text built from them.
	 *
	 * @param Request $request Request: answers (JSON).
	 * @return array
	 */
	public function ajax_build( Request $request ) {
		$answers  = $this->answers()->save( $request->json( 'answers' ) );
		$links    = array_filter(
			$this->answers()->links(),
			static function ( array $link ) use ( $answers ) {
				return ! in_array( esc_url_raw( $link['url'] ), $answers['excluded'], true );
			}
		);
		$switched = switch_to_locale( get_locale() ); // The page speaks the language of the site, not of the user.
		$text     = TextBuilder::build( $answers, $links, (string) wp_date( get_option( 'date_format' ) ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( '' === $text ) {
			throw new AjaxError( esc_html__( 'Enter the name and answer at least one question first. Your entries are saved.', 'ayzeo-geo-seo' ) );
		}
		return array(
			'message' => __( 'Answers saved. The page text is ready.', 'ayzeo-geo-seo' ),
			'text'    => $text,
		);
	}

	/**
	 * Creates or updates the page draft.
	 *
	 * @param Request $request Request: text, overwrite.
	 * @return array
	 */
	public function ajax_save( Request $request ) {
		$text = Answers::clean( $request->plain_text( 'text' ) );
		if ( '' === $text ) {
			throw new AjaxError( esc_html__( 'The page text is empty.', 'ayzeo-geo-seo' ) );
		}
		$page = new PageDraft();
		try {
			$created = $page->save( $text, $request->bool( 'overwrite' ) );
		} catch ( AjaxError $error ) {
			if ( 'page_exists' !== $error->error_code() ) {
				throw $error;
			}
			// The page appeared after the tab was opened: the browser updates the state card.
			$card = View::capture( 'ai-instructions-state', $this->page_state(), self::VIEWS );
			throw new AjaxError( $error->getMessage(), $error->error_code(), $error->status(), array( 'html' => $card ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped in PageDraft and in the template.
		}
		$this->answers()->save_text( $text );
		$state = $this->page_state();
		return array(
			'message'  => $created
				? __( 'Page draft created. Read it in WordPress and publish it there.', 'ayzeo-geo-seo' )
				: __( 'Page draft updated.', 'ayzeo-geo-seo' ),
			'state'    => $state['state'],
			'html'     => View::capture( 'ai-instructions-state', $state, self::VIEWS ),
			'edit_url' => $state['edit_url'],
		);
	}

	/**
	 * First draft written by Ayzeo from the home page of the project.
	 *
	 * @return array
	 */
	public function ajax_ayzeo_draft() {
		if ( ! $this->project()->is_connected() ) {
			throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), 'no_token', 400 );
		}
		if ( get_transient( self::THROTTLE ) ) {
			throw new AjaxError( esc_html__( 'This ran a moment ago. Wait 15 seconds before running it again.', 'ayzeo-geo-seo' ), 'rate_limited', 429 );
		}
		set_transient( self::THROTTLE, 1, self::THROTTLE_SECONDS );

		$response = $this->api()->create_ai_instructions_draft();
		$this->project()->store_draft_limits( $response->get( 'limits' ) );
		if ( ! $response->ok ) {
			if ( $response->is( ErrorMapper::PLAN_REQUIRED ) ) {
				// A free account is enough here, so this is no question of the plan: own code, no "See plans" link.
				throw new AjaxError( esc_html__( 'The Ayzeo account or its plan is not active. Check the account on ayzeo.com, then try again.', 'ayzeo-geo-seo' ), 'account_inactive', 402 );
			}
			$limits = $response->get( 'limits' );
			$next   = $response->is( ErrorMapper::DAILY_LIMIT ) ? self::date( $response->get( 'limits.resetsAt' ) ) : '';
			if ( '' !== $next ) {
				/* translators: %s: date and time */
				$message = sprintf( __( 'No new draft is left right now. The next one is possible from %s. You can build the text from your own answers at any time.', 'ayzeo-geo-seo' ), $next );
				if ( self::blocked_by_failures( $limits ) ) {
					$message .= ' ' . __( 'Check that your home page opens without a login or a bot check.', 'ayzeo-geo-seo' );
				}
				throw new AjaxError( esc_html( $message ), 'daily_limit_reached', 429, array( 'limits_text' => esc_html( self::limits_text( $limits ) ) ) );
			}
			Ajax::fail_with( $response );
		}

		$this->api()->cache()->forget_prefix( 'project_info' );
		$markdown = $response->get( 'draft.markdown' );
		$text     = is_string( $markdown ) ? self::clean_draft( $markdown ) : '';
		if ( '' === $text ) {
			throw new AjaxError( esc_html__( 'Ayzeo returned an unexpected response. Try again later.', 'ayzeo-geo-seo' ), 'invalid_response', 502 );
		}

		$message = __( 'The Ayzeo draft is ready. Check every fact before you use it.', 'ayzeo-geo-seo' );
		$written = self::date( $response->get( 'draft.generatedAt' ) );
		if ( true === $response->get( 'draft.cached' ) && '' !== $written ) {
			/* translators: %s: date and time */
			$message = sprintf( __( 'This is the draft Ayzeo wrote on %s. It did not use another one. Check every fact before you use it.', 'ayzeo-geo-seo' ), $written );
		}
		return array(
			'message'     => $message,
			'text'        => $text,
			'limits_text' => self::limits_text( $response->get( 'limits' ) ),
		);
	}

	/* ---------- Helpers ---------- */

	/**
	 * Model output as plain Markdown: no HTML, no images, no code fence
	 * around the whole text.
	 *
	 * @param string $markdown Markdown from the platform.
	 * @return string
	 */
	public static function clean_draft( $markdown ) {
		$text = Answers::clean( $markdown );
		$text = Answers::replace( '/^```[a-z]*\n(.*)\n```$/s', '$1', $text );
		// "!![" too: a single pass would leave an image behind.
		return trim( Answers::replace( '/(?<!!)!+\[/', '[', $text ) );
	}

	/**
	 * Whether a refused draft was stopped by something else than used drafts:
	 * failed page reads, or the attempts of all free projects of the website.
	 *
	 * @param mixed $limits limits object of the platform.
	 * @return bool
	 */
	private static function blocked_by_failures( $limits ) {
		if ( ! isset( $limits['perDay'], $limits['usedToday'] ) || (int) $limits['usedToday'] >= (int) $limits['perDay'] ) {
			return false;
		}
		// A free project can also have used its drafts of the last 30 days.
		return ! isset( $limits['per30Days'], $limits['usedLast30Days'] ) || (int) $limits['usedLast30Days'] < (int) $limits['per30Days'];
	}

	/**
	 * What is left today, in words.
	 *
	 * @param mixed $limits limits object of the platform.
	 * @return string '' when unknown.
	 */
	public static function limits_text( $limits ) {
		if ( ! is_array( $limits ) || ! isset( $limits['remainingToday'] ) || ! is_numeric( $limits['remainingToday'] ) ) {
			return '';
		}
		$left = max( 0, (int) $limits['remainingToday'] );
		if ( $left > 0 ) {
			/* translators: %s: number of drafts */
			return sprintf( _n( '%s new draft left today.', '%s new drafts left today.', $left, 'ayzeo-geo-seo' ), number_format_i18n( $left ) );
		}
		$next = self::date( isset( $limits['resetsAt'] ) ? $limits['resetsAt'] : '' );
		/* translators: %s: date and time */
		return '' !== $next ? sprintf( __( 'No new draft left today. The next one is possible from %s.', 'ayzeo-geo-seo' ), $next ) : __( 'No new draft left today.', 'ayzeo-geo-seo' );
	}

	/**
	 * Date and time in the format and time zone of the site.
	 *
	 * @param mixed $iso ISO 8601 time.
	 * @return string '' when it is not a time.
	 */
	private static function date( $iso ) {
		$time = is_string( $iso ) && '' !== $iso ? strtotime( $iso ) : false;
		return $time ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}

	/**
	 * Answers store.
	 *
	 * @return Answers
	 */
	private function answers() {
		return new Answers( $this->plugin->get( Settings::class ) );
	}

	/**
	 * Everything the state card shows.
	 *
	 * @return array state, own, recognised, pretty, article, edit_url, view_url, can_create, audit, audit_date, audit_url
	 */
	private function page_state() {
		$pages   = new PageDraft();
		$current = $pages->current();
		$post    = $current['post'];
		$edit    = $post ? get_edit_post_link( $post->ID, 'raw' ) : '';
		$view    = PageDraft::PUBLISHED === $current['state'] ? get_permalink( $post ) : '';
		$audit   = array(
			'result' => null,
			'date'   => '',
		);
		if ( PageDraft::PUBLISHED === $current['state'] ) {
			$module = $this->plugin->module( 'audit' );
			if ( $module instanceof AuditModule ) {
				$audit = self::audit_result( $module->store()->site_summary() );
			}
		}
		return array(
			'state'      => $current['state'],
			'own'        => $current['own'],
			'recognised' => $current['recognised'],
			'pretty'     => PageDraft::has_pretty_permalinks(),
			'article'    => $current['article'] ? (string) get_permalink( $current['article'] ) : '',
			'edit_url'   => is_string( $edit ) ? $edit : '',
			'view_url'   => is_string( $view ) ? $view : '',
			'can_create' => PageDraft::user_can_create(),
			'audit'      => $audit['result'],
			'audit_date' => $audit['date'],
			'audit_url'  => Menu::url( 'ayzeo-audit' ),
		);
	}

	/**
	 * Stored Site Audit result of the check.
	 *
	 * @param array $summary Store::site_summary().
	 * @return array result (bool|null when not checked), date
	 */
	public static function audit_result( array $summary ) {
		$checks = isset( $summary['site_checks'] ) && is_array( $summary['site_checks'] ) ? $summary['site_checks'] : array();
		$result = isset( $checks['has_ai_instructions_page'] ) ? $checks['has_ai_instructions_page'] : null;
		$at     = isset( $summary['scanned_at'] ) && '' !== (string) $summary['scanned_at'] ? $summary['scanned_at'] . ' UTC' : '';
		return array(
			'result' => is_bool( $result ) ? $result : null,
			'date'   => self::date( $at ),
		);
	}
}
