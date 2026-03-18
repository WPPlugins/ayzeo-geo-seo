<?php
/**
 * Ayzeo Content Generator
 *
 * @package AyzeoGeoSeo
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ayzeo Content Class
 */
class Ayzeo_Content {
    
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
        add_action('wp_ajax_ayzeo_generate_content', array($this, 'ajax_generate_content'));
        add_action('wp_ajax_ayzeo_create_post', array($this, 'ajax_create_post'));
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
     * Content page
     */
    public static function content_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $api = self::get_api();
        $token = $api->get_token();
        
        if (empty($token)) {
            self::render_setup_notice();
            return;
        }
        
        self::render_content_page();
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
                    <h1><?php esc_html_e('Ayzeo GEO + SEO Content', 'ayzeo-geo-seo'); ?></h1>
                </div>
            </div>
            
            <div class="ayzeo-setup-notice">
                <div class="notice notice-warning">
                    <h2><?php esc_html_e('Setup Required', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Please configure your Ayzeo API token to generate content.', 'ayzeo-geo-seo'); ?></p>
                    <p>
                        <a href="<?php echo esc_url( admin_url('admin.php?page=ayzeo-settings') ); ?>" class="button button-primary">
                            <?php esc_html_e('Go to Settings', 'ayzeo-geo-seo'); ?>
                        </a>
                    </p>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render content page
     */
    private static function render_content_page() {
        $api = self::get_api();
        $recent_content = $api->get_recent_content_pages(10);
        ?>
        <div class="wrap">
            <div class="ayzeo-header">
                <div class="ayzeo-logo">
                    <img src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'assets/img/favicon.svg' ); ?>" alt="Ayzeo" width="32" height="32" />
                    <h1><?php esc_html_e('Ayzeo GEO + SEO Content', 'ayzeo-geo-seo'); ?></h1>
                </div>
            </div>
            
            <div class="ayzeo-content-generator">
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('Generate AI-Optimized Content', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Create SEO and AI-optimized content pages. Limited to 3 content pages per day.', 'ayzeo-geo-seo'); ?></p>
                    
                    <form id="ayzeo-content-form" class="ayzeo-action-form">
                        <div class="form-group">
                            <label for="content-query"><?php esc_html_e('Content Topic/Keywords:', 'ayzeo-geo-seo'); ?></label>
                            <input type="text" 
                                   id="content-query" 
                                   name="query" 
                                   class="regular-text" 
                                   placeholder="<?php esc_attr_e('e.g., best WordPress plugins 2025', 'ayzeo-geo-seo'); ?>" 
                                   required />
                            <p class="description"><?php esc_html_e('Enter the topic or keywords you want to create content about.', 'ayzeo-geo-seo'); ?></p>
                        </div>
                        
                        <button type="submit" class="button button-primary">
                            <?php esc_html_e('Generate Content', 'ayzeo-geo-seo'); ?>
                        </button>
                        
                        <div class="ayzeo-loading" style="display: none;">
                            <span class="spinner is-active"></span>
                            <?php esc_html_e('Generating content...', 'ayzeo-geo-seo'); ?>
                        </div>
                    </form>
                    
                    <div id="content-result" class="ayzeo-content-result" style="display: none;">
                        <!-- Generated content will be displayed here -->
                    </div>
                </div>
                
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('Recent Content Pages', 'ayzeo-geo-seo'); ?></h2>
                    
                    <?php if (!empty($recent_content)): ?>
                        <div class="ayzeo-content-list">
                            <?php foreach ($recent_content as $content): ?>
                                <div class="ayzeo-content-item">
                                    <div class="content-info">
                                        <div class="content-query">
                                            <strong><?php echo esc_html($content['query']); ?></strong>
                                        </div>
                                        <div class="content-meta">
                                            <span class="date">
                                                <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($content['created_at']))); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="content-actions">
                                        <?php 
                                        // Prepare content data for the modal
                                        $content_data = array(
                                            'id' => $content['ayzeo_id'],
                                            'query' => $content['query'],
                                            'contentMarkdown' => $content['content_markdown'],
                                            'seoHtml' => $content['seo_html'],
                                            'adviceMarkdown' => $content['advice_markdown'],
                                            'iframeUrl' => $content['iframe_url']
                                        );
                                        ?>
                                        <button class="button button-small view-content" 
                                                data-id="<?php echo esc_attr($content['ayzeo_id']); ?>"
                                                data-iframe="<?php echo esc_url($content['iframe_url']); ?>"
                                                data-content="<?php echo esc_attr(wp_json_encode($content_data)); ?>">
                                            <?php esc_html_e('View Details', 'ayzeo-geo-seo'); ?>
                                        </button>
                                        <button class="button button-small copy-content" 
                                                data-markdown="<?php echo esc_attr($content['content_markdown']); ?>">
                                            <?php esc_html_e('Copy Markdown', 'ayzeo-geo-seo'); ?>
                                        </button>
                                        <button class="button button-small create-post" 
                                                data-id="<?php echo esc_attr($content['ayzeo_id']); ?>"
                                                data-query="<?php echo esc_attr($content['query']); ?>"
                                                data-content="<?php echo esc_attr($content['content_markdown']); ?>">
                                            <?php esc_html_e('Create Post', 'ayzeo-geo-seo'); ?>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="no-results"><?php esc_html_e('No content generated yet. Create your first content page above!', 'ayzeo-geo-seo'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Modal for viewing content details -->
            <div id="ayzeo-content-modal" class="ayzeo-modal" style="display: none;">
                <div class="ayzeo-modal-content">
                    <div class="ayzeo-modal-header">
                        <h3 id="content-modal-title"><?php esc_html_e('Content Details', 'ayzeo-geo-seo'); ?></h3>
                        <button class="ayzeo-modal-close">&times;</button>
                    </div>
                    <div class="ayzeo-modal-body">
                        <div class="ayzeo-tabs">
                            <button class="ayzeo-tab-button" data-tab="markdown"><?php esc_html_e('Markdown', 'ayzeo-geo-seo'); ?></button>
                            <button class="ayzeo-tab-button" data-tab="seo"><?php esc_html_e('SEO Tags', 'ayzeo-geo-seo'); ?></button>
                            <button class="ayzeo-tab-button" data-tab="advice"><?php esc_html_e('Advice', 'ayzeo-geo-seo'); ?></button>
                        </div>
                        
                        <div class="ayzeo-tab-content">
                            <div id="tab-markdown" class="tab-panel">
                                <textarea id="content-markdown" readonly></textarea>
                                <button class="button copy-to-clipboard" data-target="content-markdown"><?php esc_html_e('Copy Markdown', 'ayzeo-geo-seo'); ?></button>
                            </div>
                            <div id="tab-seo" class="tab-panel">
                                <div id="content-seo"></div>
                                <button class="button copy-to-clipboard" data-target="content-seo"><?php esc_html_e('Copy SEO Tags', 'ayzeo-geo-seo'); ?></button>
                            </div>
                            <div id="tab-advice" class="tab-panel">
                                <div id="content-advice"></div>
                            </div>
                        </div>
                        
                        <div class="ayzeo-modal-footer">
                            <button id="create-wp-post" class="button button-primary"><?php esc_html_e('Create Post', 'ayzeo-geo-seo'); ?></button>
                            <button type="button" class="button button-secondary view-on-ayzeo" style="margin-right:10px;">
                                <?php esc_html_e('View Page on Ayzeo', 'ayzeo-geo-seo'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Modal for creating WordPress post -->
            <div id="ayzeo-post-modal" class="ayzeo-modal" style="display: none;">
                <div class="ayzeo-modal-content" style="max-width:900px;min-height:500px;">
                    <div class="ayzeo-modal-header" style="border-bottom:1px solid #eee;display:flex;align-items:center;justify-content:space-between;">
                        <h3 style="margin:0;font-size:20px;"><?php esc_html_e('Create Post', 'ayzeo-geo-seo'); ?></h3>
                        <button class="ayzeo-modal-close" style="font-size:28px;line-height:1;">&times;</button>
                    </div>
                    <div class="ayzeo-modal-body" style="display:flex;gap:32px;padding:32px 24px 24px 24px;">
                        <!-- Left: Settings -->
                        <div style="flex:1;min-width:280px;max-width:340px;">
                            <form id="create-post-form">
                                <div style="margin-bottom:24px;">
                                    <label for="post-title" style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Post Title', 'ayzeo-geo-seo'); ?></label>
                                    <input type="text" id="post-title" name="title" class="regular-text" style="width:100%;font-size:16px;padding:8px;" required />
                                </div>
                                <div style="margin-bottom:18px;">
                                    <label for="post-status" style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Post Status', 'ayzeo-geo-seo'); ?></label>
                                    <select id="post-status" name="status" style="width:100%;padding:8px;">
                                        <option value="draft"><?php esc_html_e('Draft', 'ayzeo-geo-seo'); ?></option>
                                        <option value="publish"><?php esc_html_e('Publish', 'ayzeo-geo-seo'); ?></option>
                                    </select>
                                </div>
                                <div style="margin-bottom:18px;">
                                    <label for="post-type" style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('Post Type', 'ayzeo-geo-seo'); ?></label>
                                    <select id="post-type" name="post_type" style="width:100%;padding:8px;">
                                        <option value="post"><?php esc_html_e('Post', 'ayzeo-geo-seo'); ?></option>
                                        <option value="page"><?php esc_html_e('Page', 'ayzeo-geo-seo'); ?></option>
                                    </select>
                                </div>
                                <div style="margin-bottom:18px;">
                                    <label style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e('SEO Meta Tags', 'ayzeo-geo-seo'); ?></label>
                                    <label style="display:flex;align-items:center;gap:8px;">
                                        <input type="checkbox" id="include-seo" name="include_seo" checked style="margin:0;" />
                                        <?php esc_html_e('Include generated SEO meta tags', 'ayzeo-geo-seo'); ?>
                                    </label>
                                </div>
                                <div style="margin-bottom:24px;padding:12px 16px;background:#f6f7f7;border-radius:6px;font-size:13px;color:#646970;">
                                    <strong><?php esc_html_e('Summary', 'ayzeo-geo-seo'); ?>:</strong><br />
                                    <span id="ayzeo-post-summary">
                                        <?php esc_html_e('A new post or page will be created with the above settings. You can edit it after creation.', 'ayzeo-geo-seo'); ?>
                                    </span>
                                </div>
                                <input type="hidden" id="content-id" name="content_id" />
                                <input type="hidden" id="content-data" name="content" />
                                <button type="submit" class="button button-primary" style="width:100%;font-size:16px;padding:12px 0;margin-bottom:12px;">
                                    <?php esc_html_e('Create Post', 'ayzeo-geo-seo'); ?>
                                </button>
                                <button type="button" class="button ayzeo-modal-close" style="width:100%;background:#f6f7f7;color:#23282d;">
                                    <?php esc_html_e('Cancel', 'ayzeo-geo-seo'); ?>
                                </button>
                            </form>
                        </div>
                        <!-- Right: Live Preview -->
                        <div style="flex:2;min-width:0;">
                            <div style="font-weight:600;font-size:15px;margin-bottom:10px;"><?php esc_html_e('Content Preview', 'ayzeo-geo-seo'); ?></div>
                            <div id="ayzeo-post-preview" class="ayzeo-rendered-content" style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;min-height:320px;max-height:420px;overflow:auto;padding:18px;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * AJAX: Generate content
     */
    public function ajax_generate_content() {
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
            // translators: Please enter a content topic message.
            wp_send_json_error(array('message' => esc_html__('Please enter a content topic', 'ayzeo-geo-seo')));
        }
        
        $api = self::get_api();
        $result = $api->generate_content_page($query);
        
        if ($result['success']) {
            // translators: Content generated successfully message.
            wp_send_json_success(array(
                'message' => esc_html__('Content generated successfully!', 'ayzeo-geo-seo'),
                'data' => $result['data']
            ));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    /**
     * AJAX: Create WordPress post
     */
    public function ajax_create_post() {
        check_ajax_referer('ayzeo_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'draft';
        $post_type = isset($_POST['post_type']) ? sanitize_text_field(wp_unslash($_POST['post_type'])) : 'post';
        $include_seo = isset($_POST['include_seo']) && sanitize_text_field(wp_unslash($_POST['include_seo'])) === 'true';
        // Use HTML from client if provided
        $content_html = isset($_POST['content_html']) ? wp_kses_post(wp_unslash($_POST['content_html'])) : null;
        if (empty($title) || empty($content)) {
            // translators: Title and content are required message.
            wp_send_json_error(array('message' => esc_html__('Title and content are required', 'ayzeo-geo-seo')));
        }
        // Use client HTML if available, else fallback to PHP conversion
        if ($content_html) {
            $final_content = $content_html;
        } else {
            $final_content = $this->markdown_to_html($content);
        }
        $post_data = array(
            'post_title' => $title,
            'post_content' => $final_content,
            'post_status' => in_array($status, array('draft', 'publish')) ? $status : 'draft',
            'post_type' => in_array($post_type, array('post', 'page')) ? $post_type : 'post',
            'meta_input' => array(
                '_ayzeo_generated' => true,
                '_ayzeo_content_id' => isset($_POST['content_id']) ? sanitize_text_field(wp_unslash($_POST['content_id'])) : ''
            )
        );
        $post_id = wp_insert_post($post_data);
        if (is_wp_error($post_id)) {
            wp_send_json_error(array('message' => $post_id->get_error_message()));
        }
        if ($post_id && $include_seo && !empty($_POST['seo_html'])) {
            // Store SEO data as meta
            update_post_meta($post_id, '_ayzeo_seo_html', wp_kses_post(wp_unslash($_POST['seo_html'])));
        }
        $edit_url = get_edit_post_link($post_id, 'raw');
        $view_url = get_permalink($post_id);        
        wp_send_json_success(array(
            // translators: %d: Post ID.
            'message' => sprintf(esc_html__('Post created successfully! Post ID: %d', 'ayzeo-geo-seo'), $post_id),
            'post_id' => $post_id,
            'edit_url' => $edit_url,
            'view_url' => $view_url
        ));
    }
    
    /**
     * Convert markdown to HTML (basic implementation)
     *
     * @param string $markdown
     * @return string
     */
    private function markdown_to_html($markdown) {
        // Basic markdown to HTML conversion
        $html = $markdown;
        
        // Headers
        $html = preg_replace('/^### (.+)$/m', '<h3>$1</h3>', $html);
        $html = preg_replace('/^## (.+)$/m', '<h2>$1</h2>', $html);
        $html = preg_replace('/^# (.+)$/m', '<h1>$1</h1>', $html);
        
        // Bold and italic
        $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $html);
        
        // Links
        $html = preg_replace('/\[(.+?)\]\((.+?)\)/', '<a href="$2">$1</a>', $html);
        
        // Lists
        $html = preg_replace('/^\- (.+)$/m', '<li>$1</li>', $html);
        $html = preg_replace('/(<li>.*<\/li>)/s', '<ul>$1</ul>', $html);
        
        // Paragraphs
        $html = preg_replace('/\n\n/', '</p><p>', $html);
        $html = '<p>' . $html . '</p>';
        
        // Clean up
        $html = str_replace('<p></p>', '', $html);
        
        return $html;
    }
} 