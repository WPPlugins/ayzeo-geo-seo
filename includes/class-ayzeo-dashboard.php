<?php
/**
 * Ayzeo Dashboard
 *
 * @package AyzeoGeoSeo
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ayzeo Dashboard Class
 */
class Ayzeo_Dashboard {
    
    /**
     * API instance
     *
     * @var Ayzeo_API
     */
    private static $api;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_ajax_ayzeo_run_analysis', array($this, 'ajax_run_analysis'));
        add_action('wp_ajax_ayzeo_run_ai_query', array($this, 'ajax_run_ai_query'));
        add_action('wp_ajax_ayzeo_fetch_result', array($this, 'ajax_fetch_result'));
        add_action('wp_ajax_ayzeo_run_llms_txt_analysis', array($this, 'run_llms_txt_analysis'));
    }
    
    /**
     * Get API instance
     */
    private static function get_api() {
        if (self::$api === null) {
            self::$api = new Ayzeo_API();
        }
        return self::$api;
    }
    
    /**
     * Dashboard page
     */
    public static function dashboard_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $api = self::get_api();
        $token = $api->get_token();
        
        if (empty($token)) {
            self::render_setup_notice();
            return;
        }
        
        self::render_dashboard();
    }
    
    /**
     * Render setup notice
     */
    private static function render_setup_notice() {
        ?>
        <div class="wrap">
            <div class="ayzeo-header">
                <div class="ayzeo-logo">
                    <img src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'assets/img/favicon.svg' ); ?>" alt="Ayzeo" width="32" height="32" />
                    <h1><?php esc_html_e('Ayzeo GEO + SEO', 'ayzeo-geo-seo'); ?></h1>
                </div>
            </div>
            
            <div class="ayzeo-setup-notice">
                <div class="notice notice-warning">
                    <h2><?php esc_html_e('Setup Required', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Please configure your Ayzeo API token to get started.', 'ayzeo-geo-seo'); ?></p>
                    <p>
                        <a href="<?php echo esc_url( admin_url('admin.php?page=ayzeo-settings') ); ?>" class="button button-primary">
                            <?php esc_html_e('Go to Settings', 'ayzeo-geo-seo'); ?>
                        </a>
                        <a href="https://ayzeo.com/" target="_blank" class="button button-secondary">
                            <?php esc_html_e('Create Ayzeo Account', 'ayzeo-geo-seo'); ?>
                        </a>
                    </p>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render main dashboard
     */
    private static function render_dashboard() {
        $api = self::get_api();
        $recent_analyses = $api->get_recent_analyses(5);
        $recent_queries = $api->get_recent_ai_queries(5);
        ?>
        <div class="wrap">
            <div class="ayzeo-header">
                <div class="ayzeo-logo">
                    <img src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'assets/img/favicon.svg' ); ?>" alt="Ayzeo" width="32" height="32" />
                    <h1><?php esc_html_e('Ayzeo GEO + SEO Dashboard', 'ayzeo-geo-seo'); ?></h1>
                </div>
                <div class="ayzeo-header-actions">
                    <a href="https://ayzeo.com/dashboard" target="_blank" class="button button-secondary">
                        <?php esc_html_e('Open Ayzeo Dashboard', 'ayzeo-geo-seo'); ?>
                    </a>
                </div>
            </div>
            
            <div class="ayzeo-dashboard-content">
                <!-- Quick Actions -->
                <div class="ayzeo-quick-actions">
                    <div class="ayzeo-card">
                        <h2><?php esc_html_e('Website Analysis', 'ayzeo-geo-seo'); ?></h2>
                        <p><?php esc_html_e('Analyze your website for SEO and AI readiness. Get comprehensive insights and actionable recommendations.', 'ayzeo-geo-seo'); ?></p>
                        <form id="ayzeo-analysis-form" class="ayzeo-action-form">
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Scan Home Page', 'ayzeo-geo-seo'); ?>
                            </button>
                            <div class="ayzeo-loading" style="display: none;">
                                <span class="spinner is-active"></span>
                                <?php esc_html_e('Running analysis...', 'ayzeo-geo-seo'); ?>
                            </div>
                        </form>
                        <p class="description" style="margin-top:10px; color:#646970;">
                            <?php esc_html_e('To scan individual pages, use the scan button in the Pages or Posts overview.', 'ayzeo-geo-seo'); ?>
                        </p>
                        <div id="analysis-result" class="ayzeo-result" style="display: none;"></div>
                    </div>
                    
                    <div class="ayzeo-card">
                        <h2><?php esc_html_e('AI Visibility Query', 'ayzeo-geo-seo'); ?></h2>
                        <p><?php esc_html_e('Test how often your website is referenced in AI-generated answers. Limited to 5 queries per day.', 'ayzeo-geo-seo'); ?></p>
                        
                        <form id="ayzeo-ai-query-form" class="ayzeo-action-form">
                            <div class="form-group">
                                <label for="ai-query"><?php esc_html_e('Your question to AI:', 'ayzeo-geo-seo'); ?></label>
                                <input type="text" 
                                       id="ai-query" 
                                       name="query" 
                                       class="regular-text" 
                                       placeholder="<?php esc_attr_e('e.g., What is the best SEO tool for 2025?', 'ayzeo-geo-seo'); ?>" 
                                       required />
                            </div>
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Run AI Query', 'ayzeo-geo-seo'); ?>
                            </button>
                            <div class="ayzeo-loading" style="display: none;">
                                <span class="spinner is-active"></span>
                                <?php esc_html_e('Running AI query...', 'ayzeo-geo-seo'); ?>
                            </div>
                        </form>
                        
                        <div id="ai-query-result" class="ayzeo-result" style="display: none;"></div>
                    </div>
                </div>
                
                <!-- Recent Results -->
                <div class="ayzeo-recent-results">
                    <div class="ayzeo-card">
                        <h2><?php esc_html_e('Recent Analyses', 'ayzeo-geo-seo'); ?></h2>
                        
                        <?php if (!empty($recent_analyses)): ?>
                            <div class="ayzeo-results-list">
                                <?php foreach ($recent_analyses as $analysis): ?>
                                    <div class="ayzeo-result-item">
                                        <div class="result-info">
                                            <div class="result-url">
                                                <strong><?php echo esc_url($analysis['url']); ?></strong>
                                            </div>
                                            <div class="result-meta">
                                                <span class="score">
                                                    <?php 
                                                    // translators: %d: Score percent.
                                                    echo esc_html( sprintf( __( 'Score: %d%%', 'ayzeo-geo-seo' ), $analysis['score_percent'] ) ); ?>
                                                </span>
                                                <span class="date">
                                                    <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($analysis['created_at']))); ?>
                                                </span>
                                                <span class="status status-<?php echo esc_attr($analysis['status']); ?>">
                                                    <?php echo esc_html(ucfirst($analysis['status'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="result-actions">
                                            <button class="button button-small view-result" 
                                                    data-type="analysis" 
                                                    data-id="<?php echo esc_attr($analysis['ayzeo_id']); ?>"
                                                    data-iframe="<?php echo esc_url($analysis['iframe_url']); ?>">
                                                <?php esc_html_e('View Results', 'ayzeo-geo-seo'); ?>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="no-results"><?php esc_html_e('No analyses yet. Run your first analysis above!', 'ayzeo-geo-seo'); ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="ayzeo-card">
                        <h2><?php esc_html_e('Recent AI Queries', 'ayzeo-geo-seo'); ?></h2>
                        
                        <?php if (!empty($recent_queries)): ?>
                            <div class="ayzeo-results-list">
                                <?php foreach ($recent_queries as $query): ?>
                                    <div class="ayzeo-result-item">
                                        <div class="result-info">
                                            <div class="result-query">
                                                <strong><?php echo esc_html($query['query']); ?></strong>
                                            </div>
                                            <div class="result-meta">
                                                <span class="search-term">
                                                    <?php 
                                                    // translators: %s: Search term used.
                                                    printf( esc_html__('Search term: %s', 'ayzeo-geo-seo'), esc_html($query['search_term_used']) ); ?>
                                                </span>
                                                <span class="date">
                                                    <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($query['created_at']))); ?>
                                                </span>
                                                <span class="status status-<?php echo esc_attr($query['status']); ?>">
                                                    <?php echo esc_html(ucfirst($query['status'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="result-actions">
                                            <button class="button button-small view-result" 
                                                    data-type="ai-query" 
                                                    data-id="<?php echo esc_attr($query['ayzeo_id']); ?>"
                                                    data-iframe="<?php echo esc_url($query['iframe_url']); ?>">
                                                <?php esc_html_e('View Results', 'ayzeo-geo-seo'); ?>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="no-results"><?php esc_html_e('No AI queries yet. Try running a query above!', 'ayzeo-geo-seo'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Modal for viewing results -->
            <div id="ayzeo-result-modal" class="ayzeo-modal" style="display: none;">
                <div class="ayzeo-modal-content">
                    <div class="ayzeo-modal-header">
                        <h3 id="modal-title"><?php esc_html_e('Analysis Results', 'ayzeo-geo-seo'); ?></h3>
                        <button class="ayzeo-modal-close">&times;</button>
                    </div>
                    <div class="ayzeo-modal-body">
                        <iframe id="result-iframe" src="" width="100%" height="600" frameborder="0"></iframe>
                        <div class="ayzeo-modal-fallback" style="display: none;">
                            <p><?php esc_html_e('Unable to load results in frame.', 'ayzeo-geo-seo'); ?></p>
                            <a id="fallback-link" href="" target="_blank" class="button button-primary">
                                <?php esc_html_e('View in Ayzeo Dashboard', 'ayzeo-geo-seo'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * AJAX: Run analysis
     */
    public function ajax_run_analysis() {
        if (!isset($_POST['nonce'])) {
            // translators: Security check failed message.
            wp_send_json_error(array('message' => esc_html__('Security check failed - no nonce', 'ayzeo-geo-seo')));
        }
        
        check_ajax_referer('ayzeo_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        
        if (!isset($_POST['url'])) {
            // translators: URL parameter missing message.
            wp_send_json_error(array('message' => esc_html__('URL parameter missing', 'ayzeo-geo-seo')));
        }
        
        $url = esc_url_raw(wp_unslash($_POST['url']));
        
        if (empty($url)) {
            // translators: Please enter a valid URL message.
            wp_send_json_error(array('message' => esc_html__('Please enter a valid URL', 'ayzeo-geo-seo')));
        }
        
        $api = self::get_api();
        // Normalize URL to match project domain (copied from ayzeo_scan_post in ayzeo-geo-seo.php)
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
        $result = $api->run_advanced_analysis($url);
        
        if ($result['success']) {
            $data = $result['data'];
            // Map backend keys to frontend-expected keys
            $response = array(
                'scorePercent' => isset($data['scorePercent']) ? $data['scorePercent'] : (isset($data['score_percent']) ? $data['score_percent'] : null),
                'status' => isset($data['status']) ? $data['status'] : null,
                'id' => isset($data['id']) ? $data['id'] : (isset($data['ayzeo_id']) ? $data['ayzeo_id'] : null),
                'iframeUrl' => isset($data['iframeUrl']) ? $data['iframeUrl'] : (isset($data['iframe_url']) ? $data['iframe_url'] : null),
            );
            wp_send_json_success(array(
                // translators: Analysis completed successfully message.
                'message' => esc_html__('Analysis completed successfully!', 'ayzeo-geo-seo'),
                'data' => $response
            ));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    /**
     * AJAX: Run AI query
     */
    public function ajax_run_ai_query() {
        if (!isset($_POST['nonce'])) {
            // translators: Security check failed message.
            wp_send_json_error(array('message' => esc_html__('Security check failed - no nonce', 'ayzeo-geo-seo')));
        }
        
        check_ajax_referer('ayzeo_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        
        if (!isset($_POST['query'])) {
            // translators: Query parameter missing message.
            wp_send_json_error(array('message' => esc_html__('Query parameter missing', 'ayzeo-geo-seo')));
        }
        
        $query = sanitize_text_field(wp_unslash($_POST['query']));
        
        if (empty($query)) {
            // translators: Please enter a search query message.
            wp_send_json_error(array('message' => esc_html__('Please enter a search query', 'ayzeo-geo-seo')));
        }
        
        $api = self::get_api();
        $result = $api->run_ai_query($query);
        
        if ($result['success']) {
            wp_send_json_success(array(
                // translators: AI query completed successfully message.
                'message' => esc_html__('AI query completed successfully!', 'ayzeo-geo-seo'),
                'data' => $result['data']
            ));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    /**
     * AJAX: Fetch result
     */
    public function ajax_fetch_result() {
        check_ajax_referer('ayzeo_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        
        $result_id = isset($_POST['result_id']) ? sanitize_text_field(wp_unslash($_POST['result_id'])) : '';
        $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
        
        if (empty($result_id) || empty($type)) {
            // translators: Invalid request message.
            wp_send_json_error(array('message' => esc_html__('Invalid request', 'ayzeo-geo-seo')));
        }
        
        $api = self::get_api();
        $result = $api->fetch_analysis($result_id);
        
        if ($result['success']) {
            wp_send_json_success(array(
                // translators: Result fetched successfully message.
                'message' => esc_html__('Result fetched successfully!', 'ayzeo-geo-seo'),
                'data' => $result['data']
            ));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    /**
     * Run analysis for home page and return suggested_llmstxt_content (for LLMS.txt admin)
     */
    public static function run_llms_txt_analysis() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Insufficient permissions', 'ayzeo-geo-seo')));
        }
        check_ajax_referer('ayzeo_nonce', 'nonce');
        $api = self::get_api();
        $url = home_url('/');
        // Normalize URL to match project domain (same as dashboard)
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
        $result = $api->run_advanced_analysis($url);
        if (
            $result['success'] &&
            isset($result['data']['results']['suggested_llmstxt_content']) &&
            !empty($result['data']['results']['suggested_llmstxt_content'])
        ) {
            $llms_content = $result['data']['results']['suggested_llmstxt_content'];
            // Save to option for serving
            update_option('ayzeo_llms_txt_content', $llms_content);
            wp_send_json_success(array('llms_txt' => $llms_content));
        } elseif ($result['success']) {
            wp_send_json_error(array('message' => esc_html__('Analysis succeeded but no LLMS.txt content found.', 'ayzeo-geo-seo')));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
} 