<?php
/**
 * Ayzeo API Handler
 *
 * @package AyzeoGeoSeo
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ayzeo API Class
 */
class Ayzeo_API {
    
    /**
     * API base URL
     */
    const API_BASE_URL = AYZEO_API_BASE_URL;
    
    /**
     * API token
     *
     * @var string
     */
    private $api_token;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->api_token = get_option('ayzeo_api_token', '');
    }
    
    /**
     * Set API token
     *
     * @param string $token
     */
    public function set_token($token) {
        $this->api_token = sanitize_text_field($token);
        update_option('ayzeo_api_token', $this->api_token);
    }
    
    /**
     * Get API token
     *
     * @return string
     */
    public function get_token() {
        return $this->api_token;
    }
    
    /**
     * Validate API token and fetch project info
     *
     * @return array
     */
    public function validate_token() {
        if (empty($this->api_token)) {
            return array(
                'success' => false,
                'message' => esc_html__('API token is required', 'ayzeo-geo-seo')
            );
        }
        
        // Use the new project-info endpoint to validate token and get project details
        $response = $this->make_request('GET', '/project-info', array());
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if ($status_code === 401 || $status_code === 403) {
            return array(
                'success' => false,
                'message' => esc_html__('Invalid API token', 'ayzeo-geo-seo')
            );
        }
        
        if ($status_code >= 500) {
            return array(
                'success' => false,
                'message' => esc_html__('API server error. Please try again later.', 'ayzeo-geo-seo')
            );
        }
        
        if ($status_code !== 200 || !isset($result['success']) || !$result['success']) {
            $error_message = isset($result['message']) ? $result['message'] : esc_html__('API validation failed', 'ayzeo-geo-seo');
            return array(
                'success' => false,
                'message' => $error_message
            );
        }
        
        // Store project information
        if (isset($result['project'])) {
            $this->store_project_info($result['project']);
        }
        
        return array(
            'success' => true,
            'message' => esc_html__('API token validated successfully', 'ayzeo-geo-seo'),
            'project' => isset($result['project']) ? $result['project'] : null
        );
    }
    
    /**
     * Store project information
     *
     * @param array $project
     */
    private function store_project_info($project) {
        update_option('ayzeo_project_info', array(
            'id' => sanitize_text_field($project['id']),
            'name' => sanitize_text_field($project['name']),
            'domain' => sanitize_text_field($project['domain']),
            'updated_at' => current_time('mysql')
        ));
    }
    
    /**
     * Get stored project information
     *
     * @return array|null
     */
    public function get_project_info() {
        return get_option('ayzeo_project_info', null);
    }
    
    /**
     * Clear stored project information
     */
    public function clear_project_info() {
        delete_option('ayzeo_project_info');
    }
    
    /**
     * Run advanced analysis
     *
     * @param string $url
     * @return array
     */
    public function run_advanced_analysis($url) {
        $data = array('url' => esc_url_raw($url));
        $response = $this->make_request('POST', '/advanced-analysis', $data);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (isset($result['success']) && $result['success'] && isset($result['analysis'])) {
            // Store in database
            $this->store_analysis($result['analysis']);
            
            return array(
                'success' => true,
                'data' => $result['analysis']
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($result['message']) ? $result['message'] : esc_html__('Analysis failed', 'ayzeo-geo-seo')
        );
    }
    
    /**
     * Run AI visibility query
     *
     * @param string $query
     * @return array
     */
    public function run_ai_query($query) {
        $data = array('query' => sanitize_text_field($query));
        $response = $this->make_request('POST', '/ai-query', $data);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (isset($result['success']) && $result['success'] && isset($result['aiQuery'])) {
            // Store in database
            $this->store_ai_query($result['aiQuery']);
            
            return array(
                'success' => true,
                'data' => $result['aiQuery']
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($result['message']) ? $result['message'] : esc_html__('AI query failed', 'ayzeo-geo-seo')
        );
    }
    
    /**
     * Generate content page
     *
     * @param string $query
     * @return array
     */
    public function generate_content_page($query) {
        $data = array('query' => sanitize_text_field($query));
        $response = $this->make_request('POST', '/content-page', $data);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (isset($result['success']) && $result['success'] && isset($result['contentPage'])) {
            // Store in database
            $this->store_content_page($result['contentPage']);
            
            return array(
                'success' => true,
                'data' => $result['contentPage']
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($result['message']) ? $result['message'] : esc_html__('Content generation failed', 'ayzeo-geo-seo')
        );
    }
    
    /**
     * Fetch analysis result
     *
     * @param string $analysis_id
     * @return array
     */
    public function fetch_analysis($analysis_id) {
        $response = $this->make_request('GET', '/analyses/' . sanitize_text_field($analysis_id), array());
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (isset($result['success']) && $result['success']) {
            return array(
                'success' => true,
                'data' => $result
            );
        }
        
        return array(
            'success' => false,
            'message' => esc_html__('Failed to fetch analysis', 'ayzeo-geo-seo')
        );
    }
    
    /**
     * Make API request
     *
     * @param string $method
     * @param string $endpoint
     * @param array $data
     * @return array|WP_Error
     */
    private function make_request($method, $endpoint, $data) {
        if (empty($this->api_token)) {
            return new WP_Error('no_token', esc_html__('API token not configured', 'ayzeo-geo-seo'));
        }
        
        $url = self::API_BASE_URL . $endpoint;
        
        $headers = array(
            'Authorization' => 'Bearer ' . $this->api_token,
            'Content-Type' => 'application/json',
            'User-Agent' => 'Ayzeo WordPress Plugin/' . AYZEO_PLUGIN_VERSION
        );
        
        $args = array(
            'headers' => $headers,
            'timeout' => 300,
            'method' => $method
        );
        
        if ($method === 'POST' && !empty($data)) {
            $args['body'] = wp_json_encode($data);
        }
        
        return wp_remote_request($url, $args);
    }
    
    /**
     * Store analysis in database
     *
     * @param array $analysis
     */
    private function store_analysis($analysis) {
        global $wpdb;

        $table = $wpdb->prefix . 'ayzeo_analyses';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->replace(
            $table,
            array(
                'ayzeo_id' => sanitize_text_field($analysis['id']),
                'url' => esc_url_raw($analysis['url']),
                'type' => sanitize_text_field($analysis['type']),
                'score_percent' => intval($analysis['scorePercent']),
                'status' => sanitize_text_field($analysis['status']),
                'iframe_url' => esc_url_raw($analysis['iframeUrl']),
                'results' => wp_json_encode($analysis['results']),
                'created_at' => current_time('mysql')
            ),
            array(
                '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s'
            )
        );

        wp_cache_delete('ayzeo_recent_analyses_10', 'ayzeo');
    }
    
    /**
     * Store AI query in database
     *
     * @param array $ai_query
     */
    private function store_ai_query($ai_query) {
        global $wpdb;

        $table = $wpdb->prefix . 'ayzeo_ai_queries';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->replace(
            $table,
            array(
                'ayzeo_id' => sanitize_text_field($ai_query['id']),
                'query' => sanitize_text_field($ai_query['query']),
                'status' => sanitize_text_field($ai_query['status']),
                'iframe_url' => esc_url_raw($ai_query['iframeUrl']),
                'search_term_used' => sanitize_text_field($ai_query['searchTermUsed']),
                'chat_result_markdown' => wp_kses_post($ai_query['chatResultMarkdown']),
                'search_result_links' => wp_json_encode($ai_query['searchResultLinks']),
                'created_at' => current_time('mysql')
            ),
            array(
                '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
            )
        );

        wp_cache_delete('ayzeo_recent_ai_queries_10', 'ayzeo');
    }
    
    /**
     * Store content page in database
     *
     * @param array $content_page
     */
    private function store_content_page($content_page) {
        global $wpdb;

        $table = $wpdb->prefix . 'ayzeo_content_pages';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->replace(
            $table,
            array(
                'ayzeo_id' => sanitize_text_field($content_page['id']),
                'query' => sanitize_text_field($content_page['query']),
                'iframe_url' => esc_url_raw($content_page['iframeUrl']),
                'content_markdown' => wp_kses_post($content_page['contentMarkdown']),
                'seo_html' => wp_kses_post($content_page['seoHtml']),
                'advice_markdown' => wp_kses_post($content_page['adviceMarkdown']),
                'search_results' => wp_json_encode($content_page['searchResults']),
                'created_at' => current_time('mysql')
            ),
            array(
                '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
            )
        );

        wp_cache_delete('ayzeo_recent_content_pages_10', 'ayzeo');
    }
    
    /**
     * Get recent analyses
     *
     * @param int $limit
     * @return array
     */
    public function get_recent_analyses($limit = 10) {
        $limit = intval($limit);
        $cache_key = 'ayzeo_recent_analyses_' . $limit;
        $cached = wp_cache_get($cache_key, 'ayzeo');
        if (false !== $cached) {
            return $cached;
        }

        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'ayzeo_analyses');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM `' . $table . '` ORDER BY created_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $limit
            ),
            ARRAY_A
        );

        $results = $results ? $results : array();
        wp_cache_set($cache_key, $results, 'ayzeo', 300);
        return $results;
    }
    
    /**
     * Get recent AI queries
     *
     * @param int $limit
     * @return array
     */
    public function get_recent_ai_queries($limit = 10) {
        $limit = intval($limit);
        $cache_key = 'ayzeo_recent_ai_queries_' . $limit;
        $cached = wp_cache_get($cache_key, 'ayzeo');
        if (false !== $cached) {
            return $cached;
        }

        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'ayzeo_ai_queries');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM `' . $table . '` ORDER BY created_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $limit
            ),
            ARRAY_A
        );

        $results = $results ? $results : array();
        wp_cache_set($cache_key, $results, 'ayzeo', 300);
        return $results;
    }
    
    /**
     * Get recent content pages
     *
     * @param int $limit
     * @return array
     */
    public function get_recent_content_pages($limit = 10) {
        $limit = intval($limit);
        $cache_key = 'ayzeo_recent_content_pages_' . $limit;
        $cached = wp_cache_get($cache_key, 'ayzeo');
        if (false !== $cached) {
            return $cached;
        }

        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'ayzeo_content_pages');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM `' . $table . '` ORDER BY created_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $limit
            ),
            ARRAY_A
        );

        $results = $results ? $results : array();
        wp_cache_set($cache_key, $results, 'ayzeo', 300);
        return $results;
    }
} 