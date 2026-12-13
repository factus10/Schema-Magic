<?php
/**
 * Plugin Name: Schema Magic
 * Plugin URI: https://github.com/factus10/Schema-Magic
 * Description: Automatically adds schema.org structured data to custom post types using Advanced Custom Fields (ACF) field mappings, with dynamic discovery of both CPTs and schema.org types.
 * Version: 1.0.0
 * Author: David Anderson
 * Author URI: https://github.com/factus10
 * License: GPL-3.0
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: acf-schema-mapper
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 6.3
 * Requires PHP: 7.4
 * Network: false
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('ACF_SCHEMA_MAPPER_VERSION', '1.0.0');
define('ACF_SCHEMA_MAPPER_PLUGIN_FILE', __FILE__);
define('ACF_SCHEMA_MAPPER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ACF_SCHEMA_MAPPER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ACF_SCHEMA_MAPPER_INCLUDES_DIR', ACF_SCHEMA_MAPPER_PLUGIN_DIR . 'includes/');
define('ACF_SCHEMA_MAPPER_ADMIN_DIR', ACF_SCHEMA_MAPPER_PLUGIN_DIR . 'admin/');
define('ACF_SCHEMA_MAPPER_ASSETS_URL', ACF_SCHEMA_MAPPER_PLUGIN_URL . 'assets/');

/**
 * Main plugin class
 */
class ACF_Schema_Mapper {
    
    /**
     * Plugin instance
     * @var ACF_Schema_Mapper
     */
    private static $instance = null;
    
    /**
     * Get plugin instance (singleton pattern)
     * @return ACF_Schema_Mapper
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
        add_action('plugins_loaded', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Check for ACF dependency
        if (!$this->check_acf_dependency()) {
            add_action('admin_notices', array($this, 'acf_missing_notice'));
            return;
        }
        
        // Load text domain
        load_plugin_textdomain('acf-schema-mapper', false, dirname(plugin_basename(__FILE__)) . '/languages');
        
        // Include required files
        $this->includes();
        
        // Initialize components
        $this->init_components();
        
        // Admin hooks
        if (is_admin()) {
            $this->admin_hooks();
        }
        
        // Frontend hooks
        $this->frontend_hooks();
    }
    
    /**
     * Check if ACF is active
     * @return bool
     */
    private function check_acf_dependency() {
        return class_exists('ACF') || function_exists('get_field');
    }
    
    /**
     * Display ACF missing notice
     */
    public function acf_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php 
                echo sprintf(
                    __('ACF Schema Mapper requires %s to be installed and active.', 'acf-schema-mapper'),
                    '<strong>Advanced Custom Fields</strong>'
                );
                ?>
            </p>
        </div>
        <?php
    }
    
    /**
     * Include required files
     */
    private function includes() {
        // Core classes
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-org-discoverer.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-definition-manager.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-cpt-discoverer.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-suggester.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-type-factory.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-renderer.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-field-mapper.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-acf-field-analyzer.php';
        require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-generator.php';
        
        // Admin classes
        if (is_admin()) {
            require_once ACF_SCHEMA_MAPPER_ADMIN_DIR . 'class-admin-interface.php';
        }
    }
    
    /**
     * Initialize components
     */
    private function init_components() {
        // Initialize core components in proper order
        ACF_Schema_Mapper_Schema_Definition_Manager::instance();
        ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
        ACF_Schema_Mapper_CPT_Discoverer::instance();
        ACF_Schema_Mapper_Schema_Suggester::instance();
        ACF_Schema_Mapper_Schema_Type_Factory::instance();
        ACF_Schema_Mapper_Schema_Renderer::instance();
        ACF_Schema_Mapper_Field_Mapper::instance();
        ACF_Schema_Mapper_ACF_Field_Analyzer::instance();
        ACF_Schema_Mapper_Schema_Generator::instance();
    }
    
    /**
     * Admin hooks
     */
    private function admin_hooks() {
        ACF_Schema_Mapper_Admin_Interface::instance();
    }
    
    /**
     * Frontend hooks
     */
    private function frontend_hooks() {
        add_action('wp_head', array($this, 'output_schema'), 1);
    }
    
    /**
     * Output schema in head
     */
    public function output_schema() {
        if (!is_singular()) {
            return;
        }

        $settings = get_option('acf_schema_mapper_settings', array());
        if (isset($settings['enable_frontend_output']) && !$settings['enable_frontend_output']) {
            return;
        }
        
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return;
        }
        
        // Check if this post type has schema mapping configured
        $schema_mappings = get_option('acf_schema_mapper_mappings', array());
        if (!isset($schema_mappings[$post->post_type])) {
            return;
        }
        
        // Generate and output schema
        $generator = ACF_Schema_Mapper_Schema_Generator::instance();
        $schema = $generator->generate_schema($post->ID);
        
        if (!empty($schema)) {
            echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>' . "\n";
        }
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Create database tables if needed
        $this->create_tables();
        
        // Set default options
        $this->set_default_options();
        
        // Load initial schema definitions
        $this->load_initial_definitions();
        
        // Schedule cron job for schema.org updates
        if (!wp_next_scheduled('acf_schema_mapper_update_definitions')) {
            wp_schedule_event(time(), 'weekly', 'acf_schema_mapper_update_definitions');
        }
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear scheduled cron job
        wp_clear_scheduled_hook('acf_schema_mapper_update_definitions');
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Create database tables if needed
     */
    private function create_tables() {
        // Currently using options table, but could expand to custom tables if needed
        // This is where we'd create custom tables for large datasets
    }
    
    /**
     * Set default plugin options
     */
    private function set_default_options() {
        // Set default mappings (empty initially)
        if (false === get_option('acf_schema_mapper_mappings')) {
            update_option('acf_schema_mapper_mappings', array());
        }
        
        // Set default settings
        if (false === get_option('acf_schema_mapper_settings')) {
            update_option('acf_schema_mapper_settings', array(
                'auto_update_definitions' => true,
                'cache_duration' => 7 * DAY_IN_SECONDS,
                'enable_frontend_output' => true,
                'debug_mode' => false
            ));
        }
    }
    
    /**
     * Load initial schema definitions
     */
    private function load_initial_definitions() {
        // Include the discoverer class
        if (!class_exists('ACF_Schema_Mapper_Schema_Org_Discoverer')) {
            require_once ACF_SCHEMA_MAPPER_INCLUDES_DIR . 'class-schema-org-discoverer.php';
        }
        
        // Try to load definitions
        $discoverer = ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
        $discoverer->update_definitions();
    }
}

// Initialize plugin
ACF_Schema_Mapper::instance();

// The weekly acf_schema_mapper_update_definitions cron event is handled by
// ACF_Schema_Mapper_Schema_Org_Discoverer::cron_update_definitions(), which
// respects the "auto update" setting. (A second handler here ran it twice.)