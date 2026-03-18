<?php
/**
 * Ayzeo Admin Settings
 *
 * @package AyzeoGeoSeo
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ayzeo Admin Class
 */
class Ayzeo_Admin {
    
    /**
     * API instance
     *
     * @var Ayzeo_API
     */
    private $api;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->api = new Ayzeo_API();
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_ajax_ayzeo_save_token', array($this, 'ajax_save_token'));
        add_action('wp_ajax_ayzeo_test_token', array($this, 'ajax_test_token'));
    }
    
    /**
     * Settings page
     */
    public static function settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Handle form submission
        if (isset($_POST['submit']) && isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'ayzeo_settings-options')) {
            $new_token = isset($_POST['ayzeo_api_token']) ? sanitize_text_field(wp_unslash($_POST['ayzeo_api_token'])) : '';
            $old_token = get_option('ayzeo_api_token', '');
            
            // If token changed, clear old project info
            if ($new_token !== $old_token) {
                $api = new Ayzeo_API();
                $api->clear_project_info();
            }
            
            update_option('ayzeo_api_token', $new_token);
            
            $api = new Ayzeo_API();
            $api->set_token($new_token);
            
            // Validate new token and get project info
            if (!empty($new_token)) {
                $validation = $api->validate_token();
                if ($validation['success']) {
                    // translators: Settings saved and API token validated successfully message.
                    echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved and API token validated successfully!', 'ayzeo-geo-seo') . '</p></div>';
                } else {
                    // translators: %s: Validation error message.
                    echo '<div class="notice notice-error"><p>' . sprintf(esc_html__('Settings saved, but API validation failed: %s', 'ayzeo-geo-seo'), esc_html($validation['message'])) . '</p></div>';
                }
            } else {
                // translators: Settings saved message.
                echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved!', 'ayzeo-geo-seo') . '</p></div>';
            }
        }
        
        $current_token = get_option('ayzeo_api_token', '');
        $api = new Ayzeo_API();
        $project_info = $api->get_project_info();
        ?>
        <div class="wrap">
            <div class="ayzeo-header">
                <div class="ayzeo-logo">
                    <img src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'assets/img/favicon.svg' ); ?>" alt="Ayzeo" width="32" height="32" />
                    <h1><?php esc_html_e('Ayzeo GEO + SEO Settings', 'ayzeo-geo-seo'); ?></h1>
                </div>
            </div>
            
            <div class="ayzeo-settings-content">
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('API Configuration', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Configure your Ayzeo API token to connect your WordPress site with your Ayzeo project.', 'ayzeo-geo-seo'); ?></p>
                    
                    <?php if ($project_info && !empty($current_token)): ?>
                        <div class="ayzeo-project-info">
                            <h3><?php esc_html_e('Connected Project', 'ayzeo-geo-seo'); ?></h3>
                            <table class="form-table">
                                <tr>
                                    <th scope="row"><?php esc_html_e('Project Name:', 'ayzeo-geo-seo'); ?></th>
                                    <td><strong><?php echo esc_html($project_info['name']); ?></strong></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e('Domain:', 'ayzeo-geo-seo'); ?></th>
                                    <td><code><?php echo esc_html($project_info['domain']); ?></code></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e('Project ID:', 'ayzeo-geo-seo'); ?></th>
                                    <td><code><?php echo esc_html($project_info['id']); ?></code></td>
                                </tr>
                            </table>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post" action="">
                        <?php wp_nonce_field('ayzeo_settings-options'); ?>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="ayzeo_api_token"><?php esc_html_e('API Token', 'ayzeo-geo-seo'); ?></label>
                                </th>
                                <td>
                                    <?php 
                                    $token = get_option('ayzeo_api_token', '');
                                    $masked_token = $token ? str_repeat('*', 20) . substr($token, -4) : '';
                                    ?>
                                    <div class="ayzeo-token-field">
                                        <input type="password" 
                                               id="ayzeo_api_token" 
                                               name="ayzeo_api_token" 
                                               value="<?php echo esc_attr($token); ?>" 
                                               class="regular-text"
                                               placeholder="<?php esc_attr_e('Enter your Ayzeo API token', 'ayzeo-geo-seo'); ?>" />
                                        <button type="button" id="ayzeo-test-token" class="button button-secondary">
                                            <?php esc_html_e('Test Token', 'ayzeo-geo-seo'); ?>
                                        </button>
                                        <div id="ayzeo-token-status" class="ayzeo-status-message"></div>
                                        
                                        <?php if ($token): ?>
                                            <p class="description">
                                                <?php // translators: %s: Masked token. ?>
                                                <?php printf(esc_html__('Current token: %s', 'ayzeo-geo-seo'), esc_html($masked_token)); ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <p class="description">
                                            <?php esc_html_e('Get your API token from your Ayzeo dashboard: Project Settings > API Tokens', 'ayzeo-geo-seo'); ?>
                                            <br />
                                            <a href="https://ayzeo.com/dashboard" target="_blank"><?php esc_html_e('Open Ayzeo Dashboard', 'ayzeo-geo-seo'); ?></a>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        </table>
                        
                        <div class="ayzeo-form-actions">
                            <?php
                            // translators: Save Settings button.
                            submit_button(esc_html__('Save Settings', 'ayzeo-geo-seo'), 'primary', 'submit', false);
                            ?>
                        </div>
                    </form>
                </div>
                
                <?php if (!empty($current_token)): ?>
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('Quick Actions', 'ayzeo-geo-seo'); ?></h2>
                    <p><?php esc_html_e('Your API token is configured. You can now:', 'ayzeo-geo-seo'); ?></p>
                    <ul>
                        <li><a href="<?php echo esc_url( admin_url('admin.php?page=ayzeo-dashboard') ); ?>"><?php esc_html_e('Go to Dashboard', 'ayzeo-geo-seo'); ?></a></li>
                        <li><a href="<?php echo esc_url( admin_url('admin.php?page=ayzeo-content') ); ?>"><?php esc_html_e('Generate Content', 'ayzeo-geo-seo'); ?></a></li>
                        <li><a href="https://ayzeo.com/dashboard" target="_blank"><?php esc_html_e('Open Ayzeo Dashboard', 'ayzeo-geo-seo'); ?></a></li>
                    </ul>
                </div>
                <?php else: ?>
                <div class="ayzeo-card ayzeo-setup-guide">
                    <h2><?php esc_html_e('Getting Started', 'ayzeo-geo-seo'); ?></h2>
                    <div class="ayzeo-steps">
                        <div class="ayzeo-step">
                            <div class="step-number">1</div>
                            <div class="step-content">
                                <h3><?php esc_html_e('Create an Ayzeo Account', 'ayzeo-geo-seo'); ?></h3>
                                <p><?php esc_html_e('Sign up for a free account at ayzeo.com', 'ayzeo-geo-seo'); ?></p>
                                <a href="https://ayzeo.com/" target="_blank" class="button button-secondary"><?php esc_html_e('Sign Up', 'ayzeo-geo-seo'); ?></a>
                            </div>
                        </div>
                        
                        <div class="ayzeo-step">
                            <div class="step-number">2</div>
                            <div class="step-content">
                                <h3><?php esc_html_e('Create a Project', 'ayzeo-geo-seo'); ?></h3>
                                <p><?php esc_html_e('Add your website as a project in your Ayzeo dashboard.', 'ayzeo-geo-seo'); ?></p>
                            </div>
                        </div>
                        
                        <div class="ayzeo-step">
                            <div class="step-number">3</div>
                            <div class="step-content">
                                <h3><?php esc_html_e('Generate API Token', 'ayzeo-geo-seo'); ?></h3>
                                <p><?php esc_html_e('Go to Project Settings > API Tokens and generate a new token.', 'ayzeo-geo-seo'); ?></p>
                            </div>
                        </div>
                        
                        <div class="ayzeo-step">
                            <div class="step-number">4</div>
                            <div class="step-content">
                                <h3><?php esc_html_e('Enter Token Above', 'ayzeo-geo-seo'); ?></h3>
                                <p><?php esc_html_e('Paste your API token in the field above and save.', 'ayzeo-geo-seo'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="ayzeo-card">
                    <h2><?php esc_html_e('About Ayzeo GEO + SEO', 'ayzeo-geo-seo'); ?></h2>
                    <div class="ayzeo-about-content">
                        <div class="about-text">
                            <p><?php esc_html_e('Ayzeo is the next-generation website optimization platform that helps you master both traditional SEO and the new frontier of GEO (Generative Engine Optimization).', 'ayzeo-geo-seo'); ?></p>
                            
                            <h4><?php esc_html_e('Key Features:', 'ayzeo-geo-seo'); ?></h4>
                            <ul>
                                <li><?php esc_html_e('Advanced website analysis for SEO and AI readiness', 'ayzeo-geo-seo'); ?></li>
                                <li><?php esc_html_e('AI visibility queries to track your AI citations', 'ayzeo-geo-seo'); ?></li>
                                <li><?php esc_html_e('AI-powered content generation optimized for search engines and AI models', 'ayzeo-geo-seo'); ?></li>
                                <li><?php esc_html_e('Real-time scoring and actionable recommendations', 'ayzeo-geo-seo'); ?></li>
                            </ul>
                        </div>
                        
                        <div class="about-links">
                            <a href="https://ayzeo.com" target="_blank" class="button button-primary"><?php esc_html_e('Visit Ayzeo.com', 'ayzeo-geo-seo'); ?></a>
                            <a href="https://ayzeo.com/how-it-works" target="_blank" class="button button-secondary"><?php esc_html_e('Documentation', 'ayzeo-geo-seo'); ?></a>
                            <a href="mailto:hello@ayzeo.com" class="button button-secondary"><?php esc_html_e('Support', 'ayzeo-geo-seo'); ?></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * AJAX: Save API token
     */
    public function ajax_save_token() {
        check_ajax_referer('ayzeo_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        
        if (empty($token)) {
            // translators: Token cannot be empty message.
            wp_send_json_error(array('message' => esc_html__('Token cannot be empty', 'ayzeo-geo-seo')));
        }
        
        $this->api->set_token($token);
        $validation = $this->api->validate_token();
        
        if ($validation['success']) {
            // translators: Token saved and validated successfully message.
            wp_send_json_success(array('message' => esc_html__('Token saved and validated successfully', 'ayzeo-geo-seo')));
        } else {
            wp_send_json_error(array('message' => $validation['message']));
        }
    }
    
    /**
     * AJAX: Test API token
     */
    public function ajax_test_token() {
        check_ajax_referer('ayzeo_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            // translators: Insufficient permissions message.
            wp_die(esc_html__('Insufficient permissions', 'ayzeo-geo-seo'));
        }
        
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        
        if (empty($token)) {
            // translators: Please enter a token to test message.
            wp_send_json_error(array('message' => esc_html__('Please enter a token to test', 'ayzeo-geo-seo')));
        }
        
        // Temporarily set token for testing
        $original_token = $this->api->get_token();
        $this->api->set_token($token);
        
        $validation = $this->api->validate_token();
        
        // Restore original token (don't save the test token permanently)
        $this->api->set_token($original_token);
        
        if ($validation['success']) {
            // translators: Token is valid message.
            $response_data = array('message' => esc_html__('Token is valid!', 'ayzeo-geo-seo'));
            
            // Include project information if available
            if (isset($validation['project']) && $validation['project']) {
                $response_data['project'] = $validation['project'];
            }
            
            wp_send_json_success($response_data);
        } else {
            wp_send_json_error(array('message' => $validation['message']));
        }
    }
} 