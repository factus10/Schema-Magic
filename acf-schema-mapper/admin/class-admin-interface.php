<?php
/**
 * Admin Interface
 * 
 * Manages the WordPress admin interface for the plugin
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Admin_Interface {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Admin_Interface
     */
    private static $instance = null;
    
    /**
     * All plugin components
     */
    private $definition_manager;
    private $cpt_discoverer;
    private $suggester;
    private $field_analyzer;
    private $schema_generator;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Admin_Interface
     */
    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->definition_manager = ACF_Schema_Mapper_Schema_Definition_Manager::instance();
        $this->cpt_discoverer = ACF_Schema_Mapper_CPT_Discoverer::instance();
        $this->suggester = ACF_Schema_Mapper_Schema_Suggester::instance();
        $this->field_analyzer = ACF_Schema_Mapper_ACF_Field_Analyzer::instance();
        $this->schema_generator = ACF_Schema_Mapper_Schema_Generator::instance();
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('admin_init', array($this, 'admin_init'));
        
        // AJAX handlers
        add_action('wp_ajax_acf_schema_mapper_get_cpt_suggestions', array($this, 'ajax_get_cpt_suggestions'));
        add_action('wp_ajax_acf_schema_mapper_analyze_cpt_fields', array($this, 'ajax_analyze_cpt_fields'));
        add_action('wp_ajax_acf_schema_mapper_save_mapping', array($this, 'ajax_save_mapping'));
        add_action('wp_ajax_acf_schema_mapper_get_schema_preview', array($this, 'ajax_get_schema_preview'));
        add_action('wp_ajax_acf_schema_mapper_get_sample_post', array($this, 'ajax_get_sample_post'));
        add_action('wp_ajax_acf_schema_mapper_test_schema', array($this, 'ajax_test_schema'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('ACF Schema Mapper', 'acf-schema-mapper'),
            __('ACF Schema', 'acf-schema-mapper'),
            'manage_options',
            'acf-schema-mapper',
            array($this, 'admin_page_main'),
            'dashicons-networking',
            30
        );
        
        add_submenu_page(
            'acf-schema-mapper',
            __('Schema Mappings', 'acf-schema-mapper'),
            __('Mappings', 'acf-schema-mapper'),
            'manage_options',
            'acf-schema-mapper',
            array($this, 'admin_page_main')
        );
        
        add_submenu_page(
            'acf-schema-mapper',
            __('Schema Browser', 'acf-schema-mapper'),
            __('Schema Browser', 'acf-schema-mapper'),
            'manage_options',
            'acf-schema-browser',
            array($this, 'admin_page_browser')
        );
        
        add_submenu_page(
            'acf-schema-mapper',
            __('Settings', 'acf-schema-mapper'),
            __('Settings', 'acf-schema-mapper'),
            'manage_options',
            'acf-schema-settings',
            array($this, 'admin_page_settings')
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'acf-schema') === false) {
            return;
        }
        
        wp_enqueue_script(
            'acf-schema-mapper-admin',
            ACF_SCHEMA_MAPPER_ASSETS_URL . 'js/admin.js',
            array('jquery', 'wp-util'),
            ACF_SCHEMA_MAPPER_VERSION,
            true
        );
        
        wp_enqueue_style(
            'acf-schema-mapper-admin',
            ACF_SCHEMA_MAPPER_ASSETS_URL . 'css/admin.css',
            array(),
            ACF_SCHEMA_MAPPER_VERSION
        );
        
        // Localize script
        wp_localize_script('acf-schema-mapper-admin', 'acfSchemaMapper', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'adminUrl' => admin_url(),
            'nonce' => wp_create_nonce('acf_schema_mapper_admin'),
            'strings' => array(
                'loading' => __('Loading...', 'acf-schema-mapper'),
                'error' => __('An error occurred', 'acf-schema-mapper'),
                'success' => __('Success!', 'acf-schema-mapper'),
                'confirmDelete' => __('Are you sure you want to delete this mapping?', 'acf-schema-mapper'),
                'noSuggestions' => __('No suggestions found', 'acf-schema-mapper'),
                'validationPassed' => __('Schema validation passed!', 'acf-schema-mapper'),
                'validationFailed' => __('Schema validation failed', 'acf-schema-mapper')
            )
        ));
    }
    
    /**
     * Admin init
     */
    public function admin_init() {
        register_setting('acf_schema_mapper_settings', 'acf_schema_mapper_settings');
        register_setting('acf_schema_mapper_mappings', 'acf_schema_mapper_mappings');
    }
    
    /**
     * Main admin page
     */
    public function admin_page_main() {
        $discovered_cpts = $this->cpt_discoverer->discover_cpts();
        $existing_mappings = get_option('acf_schema_mapper_mappings', array());
        
        ?>
        <div class="wrap">
            <h1><?php _e('ACF Schema Mapper', 'acf-schema-mapper'); ?></h1>
            
            <div class="acf-schema-mapper-admin">
                <div class="asf-main-content">
                    <div class="asf-cpt-list">
                        <h2><?php _e('Custom Post Types', 'acf-schema-mapper'); ?></h2>
                        <p><?php _e('Configure schema mappings for your custom post types.', 'acf-schema-mapper'); ?></p>
                        
                        <?php if (empty($discovered_cpts)): ?>
                            <div class="notice notice-warning">
                                <p><?php _e('No custom post types found. Make sure you have custom post types registered and ACF field groups assigned to them.', 'acf-schema-mapper'); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="asf-cpt-grid">
                                <?php foreach ($discovered_cpts as $post_type => $cpt_data): ?>
                                    <div class="asf-cpt-card" data-post-type="<?php echo esc_attr($post_type); ?>">
                                        <div class="asf-cpt-header">
                                            <h3><?php echo esc_html($cpt_data['label']); ?></h3>
                                            <span class="asf-cpt-name"><?php echo esc_html($post_type); ?></span>
                                        </div>
                                        
                                        <div class="asf-cpt-stats">
                                            <span class="asf-stat">
                                                <strong><?php echo count($cpt_data['field_groups']); ?></strong>
                                                <?php _e('Field Groups', 'acf-schema-mapper'); ?>
                                            </span>
                                            <span class="asf-stat">
                                                <strong><?php echo $cpt_data['post_count']; ?></strong>
                                                <?php _e('Posts', 'acf-schema-mapper'); ?>
                                            </span>
                                        </div>
                                        
                                        <div class="asf-cpt-status">
                                            <?php if (isset($existing_mappings[$post_type])): ?>
                                                <span class="asf-status-mapped">
                                                    ✓ <?php printf(__('Mapped to %s', 'acf-schema-mapper'), $existing_mappings[$post_type]['schema_type']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="asf-status-unmapped">
                                                    <?php _e('Not mapped', 'acf-schema-mapper'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="asf-cpt-actions">
                                            <?php if (isset($existing_mappings[$post_type])): ?>
                                                <button class="button button-primary asf-edit-mapping" data-post-type="<?php echo esc_attr($post_type); ?>">
                                                    <?php _e('Edit Mapping', 'acf-schema-mapper'); ?>
                                                </button>
                                                <button class="button asf-test-schema" data-post-type="<?php echo esc_attr($post_type); ?>">
                                                    <?php _e('Test Schema', 'acf-schema-mapper'); ?>
                                                </button>
                                            <?php else: ?>
                                                <button class="button button-primary asf-create-mapping" data-post-type="<?php echo esc_attr($post_type); ?>">
                                                    <?php _e('Create Mapping', 'acf-schema-mapper'); ?>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="asf-sidebar">
                    <div class="asf-widget">
                        <h3><?php _e('Quick Actions', 'acf-schema-mapper'); ?></h3>
                        <p>
                            <button class="button asf-update-schema-definitions">
                                <?php _e('Update Schema.org Definitions', 'acf-schema-mapper'); ?>
                            </button>
                        </p>
                        <p>
                            <a href="<?php echo admin_url('admin.php?page=acf-schema-browser'); ?>" class="button">
                                <?php _e('Browse Schema Types', 'acf-schema-mapper'); ?>
                            </a>
                        </p>
                    </div>
                    
                    <div class="asf-widget">
                        <h3><?php _e('Schema Status', 'acf-schema-mapper'); ?></h3>
                        <?php $cache_status = $this->definition_manager->get_cache_status(); ?>
                        <p>
                            <strong><?php _e('Schema Types:', 'acf-schema-mapper'); ?></strong>
                            <?php echo $cache_status['total_types']; ?>
                        </p>
                        <p>
                            <strong><?php _e('Last Updated:', 'acf-schema-mapper'); ?></strong>
                            <?php 
                            if ($cache_status['last_updated']) {
                                echo date_i18n(get_option('date_format'), $cache_status['last_updated']);
                            } else {
                                _e('Never', 'acf-schema-mapper');
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Mapping Modal -->
        <div id="asf-mapping-modal" class="asf-modal" style="display: none;">
            <div class="asf-modal-content">
                <div class="asf-modal-header">
                    <h2 id="asf-modal-title"><?php _e('Create Schema Mapping', 'acf-schema-mapper'); ?></h2>
                    <span class="asf-modal-close">&times;</span>
                </div>
                <div class="asf-modal-body">
                    <div id="asf-mapping-content">
                        <!-- Content loaded via AJAX -->
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Schema browser page
     */
    public function admin_page_browser() {
        $all_types = $this->definition_manager->get_all_types();
        $categories = $this->definition_manager->get_types_by_category();
        
        ?>
        <div class="wrap">
            <h1><?php _e('Schema.org Browser', 'acf-schema-mapper'); ?></h1>
            
            <div class="asf-browser">
                <div class="asf-browser-sidebar">
                    <div class="asf-search-box">
                        <input type="text" id="asf-schema-search" placeholder="<?php _e('Search schema types...', 'acf-schema-mapper'); ?>">
                    </div>
                    
                    <div class="asf-categories">
                        <h3><?php _e('Categories', 'acf-schema-mapper'); ?></h3>
                        <?php foreach ($categories as $category => $types): ?>
                            <?php if (!empty($types)): ?>
                                <div class="asf-category">
                                    <h4 class="asf-category-toggle" data-category="<?php echo esc_attr($category); ?>">
                                        <?php echo esc_html($category); ?>
                                        <span class="asf-count">(<?php echo count($types); ?>)</span>
                                    </h4>
                                    <ul class="asf-type-list" style="display: none;">
                                        <?php foreach ($types as $type_name => $type_data): ?>
                                            <li>
                                                <a href="#" class="asf-type-link" data-type="<?php echo esc_attr($type_name); ?>">
                                                    <?php echo esc_html($type_data['label']); ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="asf-browser-main">
                    <div id="asf-type-details">
                        <div class="asf-placeholder">
                            <h3><?php _e('Select a schema type to view details', 'acf-schema-mapper'); ?></h3>
                            <p><?php _e('Choose from the categories on the left or use the search box to find specific schema types.', 'acf-schema-mapper'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Settings page
     */
    public function admin_page_settings() {
        if (isset($_POST['submit'])) {
            check_admin_referer('acf_schema_mapper_settings');
            
            $settings = array(
                'auto_update_definitions' => !empty($_POST['auto_update_definitions']),
                'cache_duration' => intval($_POST['cache_duration']) * DAY_IN_SECONDS,
                'enable_frontend_output' => !empty($_POST['enable_frontend_output']),
                'debug_mode' => !empty($_POST['debug_mode'])
            );
            
            update_option('acf_schema_mapper_settings', $settings);
            
            echo '<div class="notice notice-success"><p>' . __('Settings saved.', 'acf-schema-mapper') . '</p></div>';
        }
        
        $settings = get_option('acf_schema_mapper_settings', array());
        $settings = wp_parse_args($settings, array(
            'auto_update_definitions' => true,
            'cache_duration' => 7 * DAY_IN_SECONDS,
            'enable_frontend_output' => true,
            'debug_mode' => false
        ));
        
        ?>
        <div class="wrap">
            <h1><?php _e('ACF Schema Mapper Settings', 'acf-schema-mapper'); ?></h1>
            
            <form method="post" action="">
                <?php wp_nonce_field('acf_schema_mapper_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Auto-update Schema Definitions', 'acf-schema-mapper'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_update_definitions" value="1" <?php checked($settings['auto_update_definitions']); ?>>
                                <?php _e('Automatically update schema.org definitions weekly', 'acf-schema-mapper'); ?>
                            </label>
                            <p class="description"><?php _e('Keep schema types up to date with the latest from schema.org', 'acf-schema-mapper'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Cache Duration', 'acf-schema-mapper'); ?></th>
                        <td>
                            <select name="cache_duration">
                                <option value="1" <?php selected($settings['cache_duration'], DAY_IN_SECONDS); ?>><?php _e('1 day', 'acf-schema-mapper'); ?></option>
                                <option value="7" <?php selected($settings['cache_duration'], 7 * DAY_IN_SECONDS); ?>><?php _e('1 week', 'acf-schema-mapper'); ?></option>
                                <option value="30" <?php selected($settings['cache_duration'], 30 * DAY_IN_SECONDS); ?>><?php _e('1 month', 'acf-schema-mapper'); ?></option>
                            </select>
                            <p class="description"><?php _e('How long to cache schema.org definitions', 'acf-schema-mapper'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Frontend Output', 'acf-schema-mapper'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_frontend_output" value="1" <?php checked($settings['enable_frontend_output']); ?>>
                                <?php _e('Output schema markup on frontend', 'acf-schema-mapper'); ?>
                            </label>
                            <p class="description"><?php _e('Automatically add JSON-LD schema to page head', 'acf-schema-mapper'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Debug Mode', 'acf-schema-mapper'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="debug_mode" value="1" <?php checked($settings['debug_mode']); ?>>
                                <?php _e('Enable debug mode', 'acf-schema-mapper'); ?>
                            </label>
                            <p class="description"><?php _e('Output pretty-printed JSON and additional debugging information', 'acf-schema-mapper'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * AJAX: Get CPT schema suggestions
     */
    public function ajax_get_cpt_suggestions() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        $suggestions = $this->suggester->suggest_schemas_for_cpt($post_type);
        
        wp_send_json_success($suggestions);
    }
    
    /**
     * AJAX: Analyze CPT fields
     */
    public function ajax_analyze_cpt_fields() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        $schema_type = sanitize_text_field($_POST['schema_type']);
        
        $analysis = $this->field_analyzer->analyze_cpt_fields($post_type, $schema_type);
        
        wp_send_json_success($analysis);
    }
    
    /**
     * AJAX: Save mapping
     */
    public function ajax_save_mapping() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        $schema_type = sanitize_text_field($_POST['schema_type']);
        $field_mappings = $_POST['field_mappings'] ?? array();
        
        // Sanitize field mappings
        $sanitized_mappings = array();
        foreach ($field_mappings as $field_key => $mapping) {
            $sanitized_mappings[sanitize_text_field($field_key)] = array(
                'property' => sanitize_text_field($mapping['property']),
                'field_type' => sanitize_text_field($mapping['field_type']),
                'transform' => $mapping['transform'] ?? array()
            );
        }
        
        // Get existing mappings
        $mappings = get_option('acf_schema_mapper_mappings', array());
        
        // Update mapping for this post type
        $mappings[$post_type] = array(
            'schema_type' => $schema_type,
            'field_mappings' => $sanitized_mappings,
            'created' => current_time('timestamp'),
            'modified' => current_time('timestamp')
        );
        
        // Save mappings
        update_option('acf_schema_mapper_mappings', $mappings);
        
        wp_send_json_success(array(
            'message' => __('Mapping saved successfully', 'acf-schema-mapper')
        ));
    }
    
    /**
     * AJAX: Get schema preview
     */
    public function ajax_get_schema_preview() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_id = intval($_POST['post_id']);
        $schema_type = sanitize_text_field($_POST['schema_type']);
        $field_mappings = $_POST['field_mappings'] ?? array();
        
        $preview = $this->schema_generator->get_schema_preview($post_id, $schema_type, $field_mappings);
        
        wp_send_json_success($preview);
    }
    
    /**
     * AJAX: Get sample post
     */
    public function ajax_get_sample_post() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        
        $posts = get_posts(array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'numberposts' => 1,
            'orderby' => 'date',
            'order' => 'DESC'
        ));
        
        if (empty($posts)) {
            wp_send_json_error(array(
                'message' => __('No published posts found for this post type', 'acf-schema-mapper')
            ));
        }
        
        wp_send_json_success(array(
            'post_id' => $posts[0]->ID,
            'post_title' => $posts[0]->post_title
        ));
    }
    
    /**
     * AJAX: Test schema
     */
    public function ajax_test_schema() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        
        // Get a sample post of this type
        $posts = get_posts(array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'numberposts' => 1,
            'orderby' => 'date',
            'order' => 'DESC'
        ));
        
        if (empty($posts)) {
            wp_send_json_error(array(
                'message' => __('No published posts found for this post type', 'acf-schema-mapper')
            ));
        }
        
        $post = $posts[0];
        $schema = $this->schema_generator->generate_schema($post->ID);
        
        if (!$schema) {
            wp_send_json_error(array(
                'message' => __('Failed to generate schema', 'acf-schema-mapper')
            ));
        }
        
        $validation = $this->schema_generator->validate_schema($schema);
        
        wp_send_json_success(array(
            'schema' => $schema,
            'validation' => $validation,
            'post_title' => $post->post_title,
            'post_url' => get_permalink($post->ID)
        ));
    }
}