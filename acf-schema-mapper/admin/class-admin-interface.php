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
        add_action('wp_ajax_acf_schema_mapper_get_existing_mapping', array($this, 'ajax_get_existing_mapping'));
        add_action('wp_ajax_acf_schema_mapper_analyze_cpt_fields', array($this, 'ajax_analyze_cpt_fields'));
        add_action('wp_ajax_acf_schema_mapper_save_mapping', array($this, 'ajax_save_mapping'));
        add_action('wp_ajax_acf_schema_mapper_get_schema_preview', array($this, 'ajax_get_schema_preview'));
        add_action('wp_ajax_acf_schema_mapper_get_sample_post', array($this, 'ajax_get_sample_post'));
        add_action('wp_ajax_acf_schema_mapper_test_schema', array($this, 'ajax_test_schema'));
        add_action('wp_ajax_acf_schema_mapper_clear_mapping', array($this, 'ajax_clear_mapping'));
        add_action('wp_ajax_acf_schema_mapper_search_schema_types', array($this, 'ajax_search_schema_types'));
        add_action('wp_ajax_acf_schema_mapper_get_type_properties', array($this, 'ajax_get_type_properties'));
        add_action('wp_ajax_acf_schema_mapper_update_definitions', array($this, 'ajax_update_definitions'));
        add_action('wp_ajax_acf_schema_mapper_clear_cache', array($this, 'ajax_clear_cache'));
        add_action('wp_ajax_acf_schema_mapper_test_fallback', array($this, 'ajax_test_fallback'));
        add_action('wp_ajax_acf_schema_mapper_test_api', array($this, 'ajax_test_api'));
        add_action('wp_ajax_acf_schema_mapper_test_inheritance', array($this, 'ajax_test_inheritance'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Schema Magic', 'acf-schema-mapper'),
            __('Schema Magic', 'acf-schema-mapper'),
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
                'validationFailed' => __('Schema validation failed', 'acf-schema-mapper'),
                'updating' => __('Updating...', 'acf-schema-mapper'),
                'hierarchy' => __('Hierarchy', 'acf-schema-mapper'),
                'properties' => __('Properties', 'acf-schema-mapper'),
                'expectedTypes' => __('Expected Types', 'acf-schema-mapper'),
                'andMore' => __('and', 'acf-schema-mapper'),
                'moreProperties' => __('more properties', 'acf-schema-mapper'),
                'clearing' => __('Clearing...', 'acf-schema-mapper'),
                'clearCache' => __('Clear Cache & Reload', 'acf-schema-mapper'),
                'createMapping' => __('Create Schema Mapping', 'acf-schema-mapper'),
                'editMapping' => __('Edit Schema Mapping', 'acf-schema-mapper'),
                'currentMapping' => __('Current Schema Type', 'acf-schema-mapper'),
                'current' => __('Current', 'acf-schema-mapper'),
                'topSuggestions' => __('Top Suggestions', 'acf-schema-mapper'),
                'selectSchemaType' => __('Select Schema Type', 'acf-schema-mapper'),
                'reason' => __('Reason', 'acf-schema-mapper'),
                'or' => __('or', 'acf-schema-mapper'),
                'editingExistingMapping' => __('Editing existing mapping', 'acf-schema-mapper'),
                'fieldMappings' => __('Field Mappings', 'acf-schema-mapper'),
                'mapToProperty' => __('Map to Property', 'acf-schema-mapper'),
                'selectProperty' => __('Select Property', 'acf-schema-mapper'),
                'customProperty' => __('Custom Property', 'acf-schema-mapper'),
                'customPropertyName' => __('Custom Property Name', 'acf-schema-mapper'),
                'saveMapping' => __('Save Mapping', 'acf-schema-mapper'),
                'confirmSchemaChange' => __('You are changing the schema type from "{original}" to "{new}". This will clear your existing field mappings. Continue?', 'acf-schema-mapper'),
                'schemaChangedNotice' => __('Schema type changed. Your existing field mappings have been cleared. Please map fields for the new schema type.', 'acf-schema-mapper'),
                'analysisResults' => __('Analysis Results', 'acf-schema-mapper'),
                'totalFields' => __('total fields', 'acf-schema-mapper'),
                'mappableFields' => __('mappable fields', 'acf-schema-mapper'),
                'qualityScore' => __('Quality Score', 'acf-schema-mapper'),
                'mapThisField' => __('Map this field', 'acf-schema-mapper'),
                'suggestedProperties' => __('Suggested Properties', 'acf-schema-mapper'),
                'allProperties' => __('All Properties', 'acf-schema-mapper'),
                'transformOptions' => __('Transform Options', 'acf-schema-mapper'),
                'defaultTransform' => __('Default (no transform)', 'acf-schema-mapper'),
                'fallbackField' => __('Fallback Field', 'acf-schema-mapper'),
                'noFallback' => __('No fallback', 'acf-schema-mapper'),
                'fallbackFieldDesc' => __('Field to use when the primary field is empty', 'acf-schema-mapper'),
                'clearMapping' => __('Clear Mapping', 'acf-schema-mapper'),
                'confirmClearMapping' => __('Are you sure you want to clear the schema mapping for "{post_type}"? This action cannot be undone.', 'acf-schema-mapper')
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
                        
                        <?php
                        // Show filtered CPTs info
                        $filtered_cpts = $this->cpt_discoverer->get_filtered_cpts();
                        if (!empty($filtered_cpts)):
                        ?>
                            <div class="asf-filtered-info">
                                <p>
                                    <strong><?php printf(__('%d post types were filtered out', 'acf-schema-mapper'), count($filtered_cpts)); ?></strong>
                                    <button type="button" class="button button-small asf-toggle-filtered" style="margin-left: 10px;">
                                        <?php _e('Show Details', 'acf-schema-mapper'); ?>
                                    </button>
                                </p>
                                <div class="asf-filtered-details" style="display: none;">
                                    <p><em><?php _e('These post types were automatically excluded because they appear to be plugin-generated or built-in types:', 'acf-schema-mapper'); ?></em></p>
                                    <div class="asf-filtered-list">
                                        <?php foreach ($filtered_cpts as $cpt): ?>
                                            <div class="asf-filtered-item">
                                                <strong><?php echo esc_html($cpt['label']); ?></strong>
                                                <code><?php echo esc_html($cpt['name']); ?></code>
                                                <span class="asf-filter-reason">(<?php echo esc_html($cpt['reason']); ?>)</span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <p><em><?php _e('If you need to include any of these, contact your developer to configure the plugin settings.', 'acf-schema-mapper'); ?></em></p>
                                </div>
                            </div>
                        <?php endif; ?>
                        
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
                                                <button class="button button-secondary asf-clear-mapping" data-post-type="<?php echo esc_attr($post_type); ?>">
                                                    <?php _e('Clear Mapping', 'acf-schema-mapper'); ?>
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
                            <button class="button asf-clear-cache">
                                <?php _e('Clear Cache & Reload', 'acf-schema-mapper'); ?>
                            </button>
                        </p>
                        <p>
                            <button class="button asf-test-fallback">
                                <?php _e('Test Fallback File', 'acf-schema-mapper'); ?>
                            </button>
                        </p>
                        <p>
                            <button class="button asf-test-api">
                                <?php _e('Test Schema.org API', 'acf-schema-mapper'); ?>
                            </button>
                        </p>
                        <p>
                            <button class="button asf-test-inheritance">
                                <?php _e('Test Property Inheritance', 'acf-schema-mapper'); ?>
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
                        <?php 
                        $cache_status = $this->definition_manager->get_cache_status();
                        $all_types = $this->definition_manager->get_all_types();
                        $actual_count = count($all_types);
                        ?>
                        <p>
                            <strong><?php _e('Schema Types:', 'acf-schema-mapper'); ?></strong>
                            <?php echo $actual_count; ?> (cached: <?php echo $cache_status['total_types']; ?>)
                        </p>
                        <p>
                            <strong><?php _e('Fallback File:', 'acf-schema-mapper'); ?></strong>
                            <?php 
                            $fallback_file = ACF_SCHEMA_MAPPER_PLUGIN_DIR . 'data/schema-org-definitions.json';
                            echo file_exists($fallback_file) ? '✓ Found' : '✗ Missing';
                            ?>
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
        
        // Debug: Check if we can discover the CPT
        $cpt_data = $this->cpt_discoverer->analyze_cpt($post_type);
        if (!$cpt_data) {
            wp_send_json_error(array(
                'message' => sprintf(__('Could not analyze CPT: %s', 'acf-schema-mapper'), $post_type)
            ));
        }
        
        // Debug: Check if we have schema definitions
        $all_types = $this->definition_manager->get_all_types();
        if (empty($all_types)) {
            wp_send_json_error(array(
                'message' => __('No schema definitions available. Try updating schema definitions.', 'acf-schema-mapper')
            ));
        }
        
        $suggestions = $this->suggester->suggest_schemas_for_cpt($post_type);
        
        wp_send_json_success($suggestions);
    }
    
    /**
     * AJAX: Get existing mapping for editing
     */
    public function ajax_get_existing_mapping() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        
        // Get existing mappings
        $mappings = get_option('acf_schema_mapper_mappings', array());
        
        if (!isset($mappings[$post_type])) {
            wp_send_json_error(array(
                'message' => __('No existing mapping found for this post type.', 'acf-schema-mapper')
            ));
        }
        
        $existing_mapping = $mappings[$post_type];
        
        // Get schema type details
        $schema_type = $existing_mapping['schema_type'];
        $all_types = $this->definition_manager->get_all_types();
        
        if (!isset($all_types[$schema_type])) {
            wp_send_json_error(array(
                'message' => __('Schema type no longer exists.', 'acf-schema-mapper')
            ));
        }
        
        // Get properties for the schema type
        $properties = $this->definition_manager->get_type_properties($schema_type);
        
        // Get fresh field analysis for proper field display
        $field_analysis = null;
        try {
            $field_analysis = $this->field_analyzer->analyze_cpt_fields($post_type, $schema_type);
        } catch (Exception $e) {
            error_log('Error getting field analysis for edit mode: ' . $e->getMessage());
        }
        
        // Format the response to match what renderMappingInterface expects
        $response_data = array(
            'schema_type' => $schema_type,
            'schema_details' => $all_types[$schema_type],
            'properties' => $properties,
            'field_mappings' => $existing_mapping['field_mappings'] ?? array(),
            'field_analysis' => $field_analysis,
            'existing_mapping' => true
        );
        
        wp_send_json_success($response_data);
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
        
        try {
            $analysis = $this->field_analyzer->analyze_cpt_fields($post_type, $schema_type);
            wp_send_json_success($analysis);
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => 'Field analysis failed: ' . $e->getMessage()
            ));
        } catch (Error $e) {
            wp_send_json_error(array(
                'message' => 'PHP Error in field analysis: ' . $e->getMessage()
            ));
        }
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
        $field_mappings = wp_unslash($_POST['field_mappings'] ?? array());
        
        $sanitized_mappings = $this->sanitize_field_mappings($field_mappings);
        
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
     * Sanitize field mappings posted from the mapping UI.
     *
     * @param mixed $field_mappings
     * @return array
     */
    private function sanitize_field_mappings($field_mappings) {
        $sanitized_mappings = array();

        if (!is_array($field_mappings)) {
            return $sanitized_mappings;
        }

        foreach ($field_mappings as $field_key => $mapping) {
            if (!is_array($mapping) || empty($mapping['property'])) {
                continue;
            }

            $sanitized = array(
                'property' => sanitize_text_field($mapping['property']),
                'field_type' => sanitize_text_field($mapping['field_type'] ?? ''),
                'transform' => $this->sanitize_transform($mapping['transform'] ?? array())
            );

            if (!empty($mapping['fallback_field'])) {
                $sanitized['fallback_field'] = sanitize_text_field($mapping['fallback_field']);
            }

            $sanitized_mappings[sanitize_text_field($field_key)] = $sanitized;
        }

        return $sanitized_mappings;
    }

    /**
     * Sanitize a transform config.
     *
     * The UI posts {type, options: {...}}; the field mapper reads options such as
     * return_format and format at the top level, so they are flattened here.
     * custom_callback is never accepted from a request: it would let anyone who can
     * save a mapping call an arbitrary PHP function.
     *
     * @param mixed $transform
     * @return array
     */
    private function sanitize_transform($transform) {
        if (!is_array($transform)) {
            return array();
        }

        $flat = array();
        if (isset($transform['options']) && is_array($transform['options'])) {
            $flat = $transform['options'];
        }
        unset($transform['options']);
        $flat = array_merge($transform, $flat);

        return $this->sanitize_transform_values($flat);
    }

    /**
     * Recursively sanitize transform values, dropping callbacks.
     *
     * @param array $values
     * @return array
     */
    private function sanitize_transform_values($values) {
        $clean = array();
        foreach ($values as $key => $value) {
            if ($key === 'custom_callback') {
                continue;
            }
            $key = is_int($key) ? $key : sanitize_text_field($key);
            if (is_array($value)) {
                $clean[$key] = $this->sanitize_transform_values($value);
            } elseif (is_bool($value) || is_int($value) || is_float($value)) {
                $clean[$key] = $value;
            } elseif ($value === 'true' || $value === 'false') {
                $clean[$key] = $value === 'true';
            } elseif (is_numeric($value)) {
                $clean[$key] = $value + 0;
            } else {
                $clean[$key] = sanitize_text_field((string) $value);
            }
        }
        return $clean;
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
        $field_mappings = $this->sanitize_field_mappings(wp_unslash($_POST['field_mappings'] ?? array()));
        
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
    
    /**
     * AJAX: Clear mapping
     */
    public function ajax_clear_mapping() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $post_type = sanitize_text_field($_POST['post_type']);
        
        if (empty($post_type)) {
            wp_send_json_error(array('message' => __('Post type is required', 'acf-schema-mapper')));
        }
        
        // Get current mappings
        $mappings = get_option('acf_schema_mapper_mappings', array());
        
        // Check if mapping exists
        if (!isset($mappings[$post_type])) {
            wp_send_json_error(array('message' => __('No mapping found for this post type', 'acf-schema-mapper')));
        }
        
        // Remove the mapping
        unset($mappings[$post_type]);
        
        // Save updated mappings
        update_option('acf_schema_mapper_mappings', $mappings);
        
        wp_send_json_success(array(
            'message' => sprintf(__('Mapping for %s has been cleared', 'acf-schema-mapper'), $post_type)
        ));
    }
    
    /**
     * AJAX: Search schema types
     */
    public function ajax_search_schema_types() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $query = sanitize_text_field($_POST['query'] ?? '');
        $limit = intval($_POST['limit'] ?? 10);
        
        if (empty($query)) {
            wp_send_json_error(array('message' => __('Search query is required', 'acf-schema-mapper')));
        }
        
        $results = $this->definition_manager->search_types($query, $limit);
        
        wp_send_json_success($results);
    }
    
    /**
     * AJAX: Get type properties
     */
    public function ajax_get_type_properties() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $type = sanitize_text_field($_POST['type']);
        
        $type_details = $this->definition_manager->get_type_details($type);
        
        if (!$type_details) {
            wp_send_json_error(array(
                'message' => __('Schema type not found', 'acf-schema-mapper')
            ));
        }
        
        wp_send_json_success($type_details);
    }
    
    /**
     * AJAX: Update schema definitions
     */
    public function ajax_update_definitions() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $success = $this->definition_manager->update_definitions();
        
        if ($success) {
            wp_send_json_success(array(
                'message' => __('Schema.org definitions updated successfully', 'acf-schema-mapper')
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Failed to update schema.org definitions', 'acf-schema-mapper')
            ));
        }
    }
    
    /**
     * AJAX: Clear cache and reload definitions
     */
    public function ajax_clear_cache() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        // Clear all related caches
        delete_transient('acf_schema_mapper_definitions');
        delete_transient('acf_schema_mapper_types');
        delete_transient('acf_schema_mapper_discovered_cpts');
        
        // Force reload definitions
        $success = $this->definition_manager->update_definitions();
        
        // Get fresh count
        $all_types = $this->definition_manager->get_all_types();
        $count = count($all_types);
        
        if ($success && $count > 0) {
            wp_send_json_success(array(
                'message' => sprintf(__('Cache cleared and %d schema types loaded successfully', 'acf-schema-mapper'), $count)
            ));
        } else {
            wp_send_json_error(array(
                'message' => sprintf(__('Cache cleared but only %d schema types loaded', 'acf-schema-mapper'), $count)
            ));
        }
    }
    
    /**
     * AJAX: Test fallback file loading
     */
    public function ajax_test_fallback() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $fallback_file = ACF_SCHEMA_MAPPER_PLUGIN_DIR . 'data/schema-org-definitions.json';
        
        $debug_info = array(
            'file_path' => $fallback_file,
            'file_exists' => file_exists($fallback_file),
            'file_readable' => is_readable($fallback_file),
            'plugin_dir_constant' => ACF_SCHEMA_MAPPER_PLUGIN_DIR,
            'file_size' => file_exists($fallback_file) ? filesize($fallback_file) : 0
        );
        
        if (file_exists($fallback_file) && is_readable($fallback_file)) {
            $content = file_get_contents($fallback_file);
            if ($content !== false) {
                $json = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $debug_info['json_valid'] = true;
                    $debug_info['graph_items'] = isset($json['@graph']) ? count($json['@graph']) : 0;
                    
                    // Test the discoverer directly
                    $discoverer = ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
                    $all_types = $discoverer->get_all_types();
                    $debug_info['parsed_types'] = count($all_types);
                    
                    // Show first few parsed types for verification
                    if (!empty($all_types)) {
                        $debug_info['sample_types'] = array_keys(array_slice($all_types, 0, 5));
                    } else {
                        // If no types parsed, let's check the raw structure
                        $debug_info['first_graph_item'] = isset($json['@graph'][0]) ? $json['@graph'][0] : 'No graph items';
                        $debug_info['second_graph_item'] = isset($json['@graph'][1]) ? $json['@graph'][1] : 'No second item';
                    }
                    
                } else {
                    $debug_info['json_valid'] = false;
                    $debug_info['json_error'] = json_last_error_msg();
                }
            } else {
                $debug_info['read_error'] = 'Could not read file content';
            }
        }
        
        wp_send_json_success($debug_info);
    }
    
    /**
     * AJAX: Test Schema.org API directly
     */
    public function ajax_test_api() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $discoverer = ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
        
        // Test API fetch directly
        $api_url = 'https://schema.org/version/latest/schemaorg-current-https.jsonld';
        
        $start_time = microtime(true);
        $response = wp_remote_get($api_url, array(
            'timeout' => 30,
            'headers' => array(
                'Accept' => 'application/ld+json'
            )
        ));
        $end_time = microtime(true);
        $request_time = round(($end_time - $start_time) * 1000, 2);
        
        $debug_info = array(
            'api_url' => $api_url,
            'request_time_ms' => $request_time,
            'response_code' => wp_remote_retrieve_response_code($response),
            'is_error' => is_wp_error($response)
        );
        
        if (is_wp_error($response)) {
            $debug_info['error_message'] = $response->get_error_message();
            $debug_info['success'] = false;
        } else {
            $body = wp_remote_retrieve_body($response);
            $debug_info['response_size'] = strlen($body);
            
            if ($debug_info['response_code'] === 200) {
                $json = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $debug_info['json_valid'] = true;
                    $debug_info['graph_items'] = isset($json['@graph']) ? count($json['@graph']) : 0;
                    $debug_info['success'] = true;
                    
                    // Test parsing the API data
                    if (isset($json['@graph']) && count($json['@graph']) > 0) {
                        $sample_item = $json['@graph'][0];
                        $debug_info['first_api_item'] = $sample_item;
                    }
                } else {
                    $debug_info['json_valid'] = false;
                    $debug_info['json_error'] = json_last_error_msg();
                    $debug_info['success'] = false;
                }
            } else {
                $debug_info['success'] = false;
            }
        }
        
        wp_send_json_success($debug_info);
    }
    
    /**
     * AJAX: Test property inheritance for Article schema
     */
    public function ajax_test_inheritance() {
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        $discoverer = ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
        
        // Test Article schema inheritance
        $type_name = 'Article';
        
        $debug_info = array(
            'type_tested' => $type_name
        );
        
        // Get hierarchy
        $hierarchy = $discoverer->get_type_hierarchy($type_name);
        $debug_info['hierarchy'] = $hierarchy;
        
        // Get direct properties for Article
        $direct_properties = $discoverer->get_type_properties($type_name);
        $debug_info['direct_properties_count'] = count($direct_properties);
        $debug_info['sample_direct_properties'] = array_keys(array_slice($direct_properties, 0, 5));
        
        // Manually test getting properties for parent types
        $parent_tests = array();
        foreach ($hierarchy as $parent_type) {
            if ($parent_type !== $type_name) { // Skip the Article itself
                $parent_properties = $discoverer->get_type_properties($parent_type);
                $parent_tests[$parent_type] = array(
                    'property_count' => count($parent_properties),
                    'sample_properties' => array_keys(array_slice($parent_properties, 0, 5))
                );
            }
        }
        $debug_info['parent_properties'] = $parent_tests;
        
        // Check if publisher is in CreativeWork properties
        if (isset($parent_tests['CreativeWork'])) {
            $creativework_properties = $discoverer->get_type_properties('CreativeWork');
            $debug_info['publisher_in_creativework'] = isset($creativework_properties['publisher']);
            if (isset($creativework_properties['publisher'])) {
                $debug_info['publisher_details'] = $creativework_properties['publisher'];
            }
        }
        
        wp_send_json_success($debug_info);
    }
}