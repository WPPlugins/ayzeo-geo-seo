<?php
/**
 * Plugin Name: Ayzeo GEO + SEO
 * Plugin URI: https://ayzeo.com/wordpress
 * Description: WordPress integration for Ayzeo GEO + SEO platform. Analyze your website for traditional SEO and AI readiness, run AI visibility queries, and generate optimized content pages.
 * Version: 1.1.1
 * Author: Ayzeo
 * Author URI: https://ayzeo.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ayzeo-geo-seo
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.4
 *
 * @package AyzeoGeoSeo
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('AYZEO_PLUGIN_VERSION', '1.1.1');
define('AYZEO_PLUGIN_FILE', __FILE__);
define('AYZEO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AYZEO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AYZEO_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('AYZEO_API_BASE_URL', 'https://ayzeo.com/api');

/**
 * Main plugin class
 */
class Ayzeo_GeoSeo_Plugin {
    
    /**
     * Plugin instance
     *
     * @var Ayzeo_GeoSeo_Plugin
     */
    private static $instance = null;
    
    /**
     * Get plugin instance
     *
     * @return Ayzeo_GeoSeo_Plugin
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        require_once AYZEO_PLUGIN_DIR . 'includes/class-ayzeo-api.php';
        require_once AYZEO_PLUGIN_DIR . 'includes/class-ayzeo-admin.php';
        require_once AYZEO_PLUGIN_DIR . 'includes/class-ayzeo-dashboard.php';
        require_once AYZEO_PLUGIN_DIR . 'includes/class-ayzeo-content.php';
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        add_action('init', array($this, 'init'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
        
        // Add Ayzeo scan button to Pages and Posts overview
        add_filter('post_row_actions', array($this, 'add_scan_row_action'), 10, 2);
        add_filter('page_row_actions', array($this, 'add_scan_row_action'), 10, 2);
        // Enqueue JS for scan action
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scan_scripts'));
        // AJAX handler for scan
        add_action('wp_ajax_ayzeo_scan_post', array($this, 'ajax_scan_post'));
        // Add rewrite rule for llms.txt
        add_action('init', array($this, 'add_llms_txt_rewrite_rule'));
        add_action('template_redirect', array($this, 'maybe_serve_llms_txt'));
        // AJAX handler for saving LLMS.txt
        add_action('wp_ajax_ayzeo_save_llms_txt', array($this, 'ajax_save_llms_txt'));
        // Prevent canonical redirect for llms.txt
        add_filter('redirect_canonical', array($this, 'prevent_llms_txt_redirect'), 10, 2);
    }
    
    /**
     * Enqueue scan scripts on post/page listing screens
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_scan_scripts($hook) {
        if ($hook === 'edit.php' || $hook === 'edit-pages.php') {
            wp_enqueue_script('ayzeo-scan-js', AYZEO_PLUGIN_URL . 'assets/js/ayzeo-scan.js', array('jquery'), AYZEO_PLUGIN_VERSION, true);
            wp_localize_script('ayzeo-scan-js', 'ayzeo_ajax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('ayzeo_nonce'),
                'admin_url' => admin_url(),
            ));
        }
    }

    /**
     * AJAX: Scan a post/page URL
     */
    public function ajax_scan_post() {
        check_ajax_referer('ayzeo_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Insufficient permissions', 'ayzeo-geo-seo')));
        }
        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        if (empty($url)) {
            wp_send_json_error(array('message' => esc_html__('Invalid URL', 'ayzeo-geo-seo')));
        }
        $api = new Ayzeo_API();
        $url = $this->normalize_url_to_project($api, $url);
        $result = $api->run_advanced_analysis($url);
        if ($result['success']) {
            wp_send_json_success(array('message' => esc_html__('Scan complete!', 'ayzeo-geo-seo'), 'data' => $result['data']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }

    /**
     * AJAX: Save LLMS.txt content
     */
    public function ajax_save_llms_txt() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Insufficient permissions', 'ayzeo-geo-seo')));
        }
        check_ajax_referer('ayzeo_nonce', 'nonce');
        $llms_txt = isset($_POST['llms_txt']) ? sanitize_textarea_field(wp_unslash($_POST['llms_txt'])) : '';
        update_option('ayzeo_llms_txt_content', $llms_txt);
        wp_send_json_success();
    }

    /**
     * Prevent canonical redirect for llms.txt
     *
     * @param string $redirect_url  The redirect URL.
     * @param string $requested_url The requested URL.
     * @return string|false
     */
    public function prevent_llms_txt_redirect($redirect_url, $requested_url) {
        if (strpos($requested_url, '/llms.txt') !== false) {
            return false;
        }
        return $redirect_url;
    }

    /**
     * Normalize a URL to match the project domain
     *
     * @param Ayzeo_API $api API instance.
     * @param string    $url URL to normalize.
     * @return string
     */
    private function normalize_url_to_project($api, $url) {
        $project_info = $api->get_project_info();
        if ($project_info && !empty($project_info['domain'])) {
            $parsed_url = wp_parse_url($url);
            $parsed_project = wp_parse_url($project_info['domain']);
            if ($parsed_url && $parsed_project) {
                $scheme = isset($parsed_project['scheme']) ? $parsed_project['scheme'] : 'https';
                $host = isset($parsed_project['host']) ? $parsed_project['host'] : $parsed_project['path'];
                $path = isset($parsed_url['path']) ? $parsed_url['path'] : '/';
                $query = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';
                $url = $scheme . '://' . $host . $path . $query;
            }
        }
        return $url;
    }

    /**
     * Plugin activation
     */
    public function activate() {
        // Create default options
        add_option('ayzeo_api_token', '');
        add_option('ayzeo_plugin_version', AYZEO_PLUGIN_VERSION);
        
        // Create database tables if needed
        $this->create_tables();
        
        // Add rewrite rule for llms.txt
        $this->add_llms_txt_rewrite_rule();
        
        // Clear rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
    }
    
    /**
     * Admin initialization
     */
    public function admin_init() {
        // Initialize admin classes
        new Ayzeo_Admin();
        new Ayzeo_Dashboard();
        new Ayzeo_Content();
    }
    
    /**
     * Add admin menu
     */
    public function admin_menu() {
        // Main menu page
        add_menu_page(
            esc_html__('Ayzeo GEO + SEO', 'ayzeo-geo-seo'),
            esc_html__('Ayzeo GEO + SEO', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-dashboard',
            array('Ayzeo_Dashboard', 'dashboard_page'),
            $this->get_menu_icon(),
            30
        );
        
        // Submenu pages
        add_submenu_page(
            'ayzeo-dashboard',
            esc_html__('Dashboard', 'ayzeo-geo-seo'),
            esc_html__('Dashboard', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-dashboard'
        );

        add_submenu_page(
            'ayzeo-dashboard',
            esc_html__('Content Pages', 'ayzeo-geo-seo'),
            esc_html__('Content Pages', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-content',
            array('Ayzeo_Content', 'content_page')
        );

        // Insert LLMS.txt menu item here
        add_submenu_page(
            'ayzeo-dashboard',
            esc_html__('LLMS.txt', 'ayzeo-geo-seo'),
            esc_html__('LLMS.txt', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-llms-txt',
            array('Ayzeo_LlmsTxt', 'llms_txt_page')
        );
        
        add_submenu_page(
            'ayzeo-dashboard',
            esc_html__('Settings', 'ayzeo-geo-seo'),
            esc_html__('Settings', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-settings',
            array('Ayzeo_Admin', 'settings_page')
        );
        
        add_submenu_page(
            'ayzeo-dashboard',
            esc_html__('Help & Support', 'ayzeo-geo-seo'),
            esc_html__('Help & Support', 'ayzeo-geo-seo'),
            'manage_options',
            'ayzeo-help',
            array($this, 'help_page')
        );
    }
    
    /**
     * Add scan action to post/page row actions
     *
     * @param array   $actions Row actions.
     * @param WP_Post $post    Post object.
     * @return array
     */
    public function add_scan_row_action($actions, $post) {
        if (current_user_can('manage_options')) {
            $url = get_permalink($post->ID);
            $actions['ayzeo_scan'] = '<a href="#" class="ayzeo-scan-link" data-id="' . esc_attr($post->ID) . '" data-url="' . esc_url($url) . '">' . esc_html__('Scan with Ayzeo', 'ayzeo-geo-seo') . '</a>';
        }
        return $actions;
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function admin_enqueue_scripts($hook) {
        // Only load on plugin pages
        if (strpos($hook, 'ayzeo') === false) {
            return;
        }

        wp_enqueue_style(
            'ayzeo-admin-css',
            AYZEO_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            AYZEO_PLUGIN_VERSION
        );

        // Enqueue marked.js before admin.js
        wp_enqueue_script(
            'marked',
            AYZEO_PLUGIN_URL . 'assets/js/marked.min.js',
            array(),
            AYZEO_PLUGIN_VERSION,
            true
        );
        wp_enqueue_script(
            'ayzeo-admin-js',
            AYZEO_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery', 'marked'),
            AYZEO_PLUGIN_VERSION,
            true
        );

        // Localize script for AJAX
        wp_localize_script('ayzeo-admin-js', 'ayzeo_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ayzeo_nonce'),
            'api_base_url' => AYZEO_API_BASE_URL,
            'home_url' => home_url('/'),
        ));

        // Add inline script for llms.txt page
        if ($hook === 'ayzeo-dashboard_page_ayzeo-llms-txt') {
            $inline_script = '
            (function($){
                function renderPreview() {
                    var md = $("#ayzeo-llms-raw").val();
                    if (window.marked && typeof window.marked.parse === "function") {
                        $("#ayzeo-llms-preview").html(window.marked.parse(md));
                    } else {
                        $("#ayzeo-llms-preview").text(md);
                    }
                }
                $(document).ready(function(){
                    renderPreview();
                    $("#ayzeo-llms-raw").on("input", renderPreview);
                    $("#ayzeo-llms-form").on("submit", function(e){
                        e.preventDefault();
                        var data = {
                            action: "ayzeo_save_llms_txt",
                            llms_txt: $("#ayzeo-llms-raw").val(),
                            nonce: $("input[name=nonce]").val()
                        };
                        $("#ayzeo-llms-status").text("Saving...");
                        $.post(ajaxurl, data, function(resp){
                            if (resp.success) {
                                $("#ayzeo-llms-status").text("Saved!");
                            } else {
                                $("#ayzeo-llms-status").text(resp.data && resp.data.message ? resp.data.message : "Error");
                            }
                        });
                    });
                    $("#ayzeo-llms-generate").on("click", function(){
                        var data = {
                            action: "ayzeo_run_llms_txt_analysis",
                            nonce: $("input[name=nonce]").val()
                        };
                        $("#ayzeo-llms-status").text("Generating...");
                        $.post(ajaxurl, data, function(resp){
                            if (resp.success && resp.data && resp.data.llms_txt) {
                                $("#ayzeo-llms-raw").val(resp.data.llms_txt);
                                renderPreview();
                                $("#ayzeo-llms-status").text("Generated!");
                                $("#ayzeo-llms-generate").remove();
                            } else {
                                $("#ayzeo-llms-status").text(resp.data && resp.data.message ? resp.data.message : "Error");
                            }
                        });
                    });
                });
            })(jQuery);
            ';
            wp_add_inline_script('ayzeo-admin-js', $inline_script);
        }
    }
    
    /**
     * Get menu icon
     */
    private function get_menu_icon() {
        return 'data:image/svg+xml;base64,' . base64_encode('
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#a7aaad">
                <path d="M12 2L13.09 8.26L20 9L13.09 9.74L12 16L10.91 9.74L4 9L10.91 8.26L12 2Z"/>
                <path d="M19 15L20.05 18.26L23 19L20.05 19.74L19 23L17.95 19.74L15 19L17.95 18.26L19 15Z"/>
                <path d="M5 15L6.05 18.26L9 19L6.05 19.74L5 23L3.95 19.74L1 19L3.95 18.26L5 15Z"/>
            </svg>
        ');
    }
    
    /**
     * Help page content
     */
    public function help_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Help & Support', 'ayzeo-geo-seo'); ?></h1>
            
            <div class="ayzeo-help-content">
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('About Ayzeo GEO + SEO', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Ayzeo is a next-generation website optimization platform that helps you master both traditional SEO and the new frontier of GEO (Generative Engine Optimization).', 'ayzeo-geo-seo'); ?></p>
                    
                    <h3><?php esc_html_e('What is GEO?', 'ayzeo-geo-seo'); ?></h3>
                    <p><?php esc_html_e('Generative Engine Optimization (GEO) focuses on getting your website cited by AI models like ChatGPT, Claude, and Gemini. As AI becomes the primary way people search for information, GEO is becoming as important as traditional SEO.', 'ayzeo-geo-seo'); ?></p>
                    
                    <h3><?php esc_html_e('Key Features', 'ayzeo-geo-seo'); ?></h3>
                    <ul>
                        <li><?php esc_html_e('Advanced website analysis for SEO and AI readiness', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('AI visibility queries to see how often your site is referenced', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('AI-powered content generation optimized for both search engines and AI models', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('Real-time scoring and recommendations', 'ayzeo-geo-seo'); ?></li>
                    </ul>
                </div>
                
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('Getting Started', 'ayzeo-geo-seo'); ?></h2>
                    <ol>
                        <li><?php esc_html_e('Sign up for an Ayzeo account at', 'ayzeo-geo-seo'); ?> <a href="https://ayzeo.com" target="_blank">ayzeo.com</a></li>
                        <li><?php esc_html_e('Create a project for your website', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('Generate an API token in Project Settings > API Tokens', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('Enter your API token in the plugin settings', 'ayzeo-geo-seo'); ?></li>
                        <li><?php esc_html_e('Start analyzing your website and generating content!', 'ayzeo-geo-seo'); ?></li>
                    </ol>
                </div>
                
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('Support', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Need help? Contact our support team:', 'ayzeo-geo-seo'); ?></p>
                    <ul>
                        <li><strong><?php esc_html_e('Email:', 'ayzeo-geo-seo'); ?></strong> hello@ayzeo.com</li>
                        <li><strong><?php esc_html_e('FAQ:', 'ayzeo-geo-seo'); ?></strong> <a href="https://ayzeo.com/faq" target="_blank">ayzeo.com/faq</a></li>
                        <li><strong><?php esc_html_e('Register:', 'ayzeo-geo-seo'); ?></strong> <a href="https://ayzeo.com/auth/register" target="_blank">ayzeo.com/auth/register</a></li>
                    </ul>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Create database tables
     */
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Table for storing analysis results
        $table_analyses = $wpdb->prefix . 'ayzeo_analyses';
        $sql_analyses = "CREATE TABLE $table_analyses (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            ayzeo_id varchar(255) NOT NULL,
            url varchar(255) NOT NULL,
            type varchar(50) NOT NULL,
            score_percent int(3) DEFAULT 0,
            status varchar(50) NOT NULL,
            iframe_url text,
            results longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY ayzeo_id (ayzeo_id)
        ) $charset_collate;";
        
        // Table for storing AI queries
        $table_queries = $wpdb->prefix . 'ayzeo_ai_queries';
        $sql_queries = "CREATE TABLE $table_queries (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            ayzeo_id varchar(255) NOT NULL,
            query text NOT NULL,
            status varchar(50) NOT NULL,
            iframe_url text,
            search_term_used varchar(255),
            chat_result_markdown longtext,
            search_result_links longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY ayzeo_id (ayzeo_id)
        ) $charset_collate;";
        
        // Table for storing content pages
        $table_content = $wpdb->prefix . 'ayzeo_content_pages';
        $sql_content = "CREATE TABLE $table_content (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            ayzeo_id varchar(255) NOT NULL,
            query text NOT NULL,
            iframe_url text,
            content_markdown longtext,
            seo_html longtext,
            advice_markdown longtext,
            search_results longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY ayzeo_id (ayzeo_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_analyses);
        dbDelta($sql_queries);
        dbDelta($sql_content);
    }

    /**
     * Add rewrite rule for llms.txt
     */
    public function add_llms_txt_rewrite_rule() {
        add_rewrite_rule('^llms\.txt$', 'index.php?ayzeo_llms_txt=1', 'top');
        add_rewrite_tag('%ayzeo_llms_txt%', '1');
    }

    /**
     * Serve llms.txt if requested
     */
    public function maybe_serve_llms_txt() {
        if (get_query_var('ayzeo_llms_txt')) {
            $content = get_option('ayzeo_llms_txt_content', '');
            header('Content-Type: text/plain; charset=utf-8');
            echo esc_html($content);
            exit;
        }
    }
}

// Initialize the plugin
Ayzeo_GeoSeo_Plugin::get_instance();

// Add stub for Ayzeo_LlmsTxt class
if (!class_exists('Ayzeo_LlmsTxt')) {
    class Ayzeo_LlmsTxt {
        public static function llms_txt_page() {
            if (!current_user_can('manage_options')) {
                echo '<div class="wrap"><h1>LLMS.txt</h1><p>You do not have permission to access this page.</p></div>';
                return;
            }
            $llms_txt = get_option('ayzeo_llms_txt_content', '');
            $nonce = wp_create_nonce('ayzeo_nonce');
            $marked_js_url = plugin_dir_url(__FILE__) . 'assets/js/marked.min.js';
            // Enqueue marked.min.js if not already enqueued
            if (!wp_script_is('marked', 'enqueued')) {
                wp_enqueue_script('marked', $marked_js_url, array(), AYZEO_PLUGIN_VERSION, true);
            }
            echo '<div class="wrap">
                <h1>LLMS.txt</h1>
                <div style="display:flex;gap:32px;align-items:flex-start;">
                    <div style="flex:1;min-width:320px;">
                        <form id="ayzeo-llms-form" method="post">
                            <textarea id="ayzeo-llms-raw" name="llms_txt" rows="20" style="width:100%;font-family:monospace;font-size:15px;">' . esc_textarea($llms_txt) . '</textarea>
                            <input type="hidden" name="nonce" value="' . esc_attr($nonce) . '" />
                            <div style="margin-top:12px;display:flex;gap:10px;">
                                <button type="submit" class="button button-primary">Save</button>';
            if (empty($llms_txt)) {
                echo '<button type="button" id="ayzeo-llms-generate" class="button">Generate from Analysis</button>';
            }
            echo '          <span id="ayzeo-llms-status" style="margin-left:10px;color:#2271b1;"></span>
                            </div>
                        </form>
                    </div>
                    <div style="flex:1.2;min-width:320px;">
                        <div style="font-weight:600;margin-bottom:8px;">Preview</div>
                        <div id="ayzeo-llms-preview" style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;min-height:320px;max-height:420px;overflow:auto;padding:18px;"></div>
                    </div>
                </div>
            </div>';
        }
    }
} 