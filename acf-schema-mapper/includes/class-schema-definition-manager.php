<?php
/**
 * Schema Definition Manager
 * 
 * Manages schema.org definitions with caching and fallback support
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Definition_Manager {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private static $instance = null;
    
    /**
     * Schema.org discoverer instance
     * @var ACF_Schema_Mapper_Schema_Org_Discoverer
     */
    private $discoverer;
    
    /**
     * Settings
     * @var array
     */
    private $settings;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Definition_Manager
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
        $this->settings = get_option('acf_schema_mapper_settings', array());
        $this->discoverer = ACF_Schema_Mapper_Schema_Org_Discoverer::instance();
        
        // Admin hooks
        if (is_admin()) {
            add_action('wp_ajax_acf_schema_mapper_update_definitions', array($this, 'ajax_update_definitions'));
            add_action('wp_ajax_acf_schema_mapper_get_schema_types', array($this, 'ajax_get_schema_types'));
            add_action('wp_ajax_acf_schema_mapper_search_schema_types', array($this, 'ajax_search_schema_types'));
            add_action('wp_ajax_acf_schema_mapper_get_type_properties', array($this, 'ajax_get_type_properties'));
        }
    }
    
    /**
     * Get all schema.org types
     * @return array
     */
    public function get_all_types() {
        return $this->discoverer->get_all_types();
    }
    
    /**
     * Get properties for a schema type
     * @param string $type
     * @return array
     */
    public function get_type_properties($type) {
        return $this->discoverer->get_type_properties($type);
    }
    
    /**
     * Get type hierarchy
     * @param string $type
     * @return array
     */
    public function get_type_hierarchy($type) {
        return $this->discoverer->get_type_hierarchy($type);
    }
    
    /**
     * Search schema types
     * @param string $keyword
     * @param int $limit
     * @return array
     */
    public function search_types($keyword, $limit = 20) {
        return $this->discoverer->search_types($keyword, $limit);
    }
    
    /**
     * Validate if property is valid for type
     * @param string $type
     * @param string $property
     * @return bool
     */
    public function is_valid_property($type, $property) {
        return $this->discoverer->is_valid_property($type, $property);
    }
    
    /**
     * Update schema.org definitions
     * @return bool
     */
    public function update_definitions() {
        return $this->discoverer->update_definitions();
    }
    
    /**
     * Get schema type by name with full details
     * @param string $type_name
     * @return array|null
     */
    public function get_type_details($type_name) {
        $all_types = $this->get_all_types();
        
        if (!isset($all_types[$type_name])) {
            return null;
        }
        
        $type = $all_types[$type_name];
        $type['properties'] = $this->get_type_properties($type_name);
        $type['hierarchy'] = $this->get_type_hierarchy($type_name);
        
        return $type;
    }
    
    /**
     * Get schema types by category
     * @return array
     */
    public function get_types_by_category() {
        $all_types = $this->get_all_types();
        $categories = array(
            'Creative Work' => array(),
            'Event' => array(),
            'Organization' => array(),
            'Person' => array(),
            'Place' => array(),
            'Product' => array(),
            'Action' => array(),
            'Medical' => array(),
            'Other' => array()
        );
        
        foreach ($all_types as $type_name => $type) {
            $hierarchy = $this->get_type_hierarchy($type_name);
            $category = $this->determine_category($hierarchy);
            
            if (isset($categories[$category])) {
                $categories[$category][$type_name] = $type;
            } else {
                $categories['Other'][$type_name] = $type;
            }
        }
        
        // Sort each category
        foreach ($categories as $category => $types) {
            ksort($categories[$category]);
        }
        
        return $categories;
    }
    
    /**
     * Get most commonly used schema types
     * @param int $limit
     * @return array
     */
    public function get_popular_types($limit = 20) {
        // Common schema types in order of popularity/usage
        $popular_type_names = array(
            'Article', 'Person', 'Organization', 'LocalBusiness', 'Product', 
            'Event', 'Place', 'CreativeWork', 'WebPage', 'ImageObject',
            'VideoObject', 'Recipe', 'Review', 'Movie', 'Book',
            'Course', 'JobPosting', 'FAQ', 'HowTo', 'SoftwareApplication'
        );
        
        $all_types = $this->get_all_types();
        $popular_types = array();
        
        foreach ($popular_type_names as $type_name) {
            if (isset($all_types[$type_name])) {
                $popular_types[$type_name] = $all_types[$type_name];
                
                if (count($popular_types) >= $limit) {
                    break;
                }
            }
        }
        
        return $popular_types;
    }
    
    /**
     * Get schema type suggestions based on keywords
     * @param array $keywords
     * @param int $limit
     * @return array
     */
    public function suggest_types_by_keywords($keywords, $limit = 10) {
        $suggestions = array();
        
        foreach ($keywords as $keyword) {
            $matches = $this->search_types($keyword, $limit);
            
            foreach ($matches as $match) {
                $type_name = $match['name'];
                
                if (!isset($suggestions[$type_name])) {
                    $suggestions[$type_name] = $match;
                    $suggestions[$type_name]['total_score'] = 0;
                    $suggestions[$type_name]['keyword_matches'] = array();
                }
                
                $suggestions[$type_name]['total_score'] += $match['score'];
                $suggestions[$type_name]['keyword_matches'][] = $keyword;
            }
        }
        
        // Sort by total score
        uasort($suggestions, function($a, $b) {
            return $b['total_score'] - $a['total_score'];
        });
        
        return array_slice($suggestions, 0, $limit, true);
    }
    
    /**
     * Determine category for a type based on its hierarchy
     * @param array $hierarchy
     * @return string
     */
    private function determine_category($hierarchy) {
        $category_mappings = array(
            'CreativeWork' => 'Creative Work',
            'Article' => 'Creative Work',
            'MediaObject' => 'Creative Work',
            'Event' => 'Event',
            'Organization' => 'Organization',
            'LocalBusiness' => 'Organization', 
            'Person' => 'Person',
            'Place' => 'Place',
            'Product' => 'Product',
            'Offer' => 'Product',
            'Action' => 'Action',
            'MedicalEntity' => 'Medical',
            'MedicalCondition' => 'Medical',
            'Drug' => 'Medical'
        );
        
        foreach ($hierarchy as $type) {
            if (isset($category_mappings[$type])) {
                return $category_mappings[$type];
            }
        }
        
        return 'Other';
    }
    
    /**
     * AJAX: Update schema.org definitions
     */
    public function ajax_update_definitions() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        $result = $this->update_definitions();
        
        if ($result) {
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
     * AJAX: Get all schema types
     */
    public function ajax_get_schema_types() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        $category = sanitize_text_field($_POST['category'] ?? '');
        
        if ($category === 'popular') {
            $types = $this->get_popular_types();
        } elseif ($category === 'all') {
            $types = $this->get_all_types();
        } else {
            $categories = $this->get_types_by_category();
            $types = isset($categories[$category]) ? $categories[$category] : array();
        }
        
        wp_send_json_success($types);
    }
    
    /**
     * AJAX: Search schema types
     */
    public function ajax_search_schema_types() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        $query = sanitize_text_field($_POST['query'] ?? '');
        $limit = intval($_POST['limit'] ?? 20);
        
        if (empty($query)) {
            wp_send_json_error(array('message' => __('Search query is required', 'acf-schema-mapper')));
        }
        
        $results = $this->search_types($query, $limit);
        
        wp_send_json_success($results);
    }
    
    /**
     * AJAX: Get type properties
     */
    public function ajax_get_type_properties() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'acf-schema-mapper'));
        }
        
        check_ajax_referer('acf_schema_mapper_admin', 'nonce');
        
        $type = sanitize_text_field($_POST['type'] ?? '');
        
        if (empty($type)) {
            wp_send_json_error(array('message' => __('Type is required', 'acf-schema-mapper')));
        }
        
        $properties = $this->get_type_properties($type);
        $hierarchy = $this->get_type_hierarchy($type);
        
        wp_send_json_success(array(
            'properties' => $properties,
            'hierarchy' => $hierarchy
        ));
    }
    
    /**
     * Get cache status and statistics
     * @return array
     */
    public function get_cache_status() {
        $cache_key = 'acf_schema_mapper_definitions';
        $definitions = get_transient($cache_key);
        
        $status = array(
            'cached' => false !== $definitions,
            'cache_key' => $cache_key,
            'cache_expiry' => false,
            'total_types' => 0,
            'last_updated' => get_option('acf_schema_mapper_last_update', false)
        );
        
        if ($status['cached']) {
            // Get cache expiry time
            $cache_timeout = get_option('_transient_timeout_' . $cache_key);
            if ($cache_timeout) {
                $status['cache_expiry'] = $cache_timeout;
            }
            
            // Count types
            $all_types = $this->get_all_types();
            $status['total_types'] = count($all_types);
        }
        
        return $status;
    }
    
    /**
     * Clear cache
     */
    public function clear_cache() {
        delete_transient('acf_schema_mapper_definitions');
        delete_option('acf_schema_mapper_last_update');
    }
}