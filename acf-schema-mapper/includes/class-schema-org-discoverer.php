<?php
/**
 * Schema.org Discovery System
 * 
 * Fetches and processes schema.org definitions dynamically
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Org_Discoverer {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Org_Discoverer
     */
    private static $instance = null;
    
    /**
     * Schema.org API endpoint
     * @var string
     */
    private $schema_api_url = 'https://schema.org/version/latest/schemaorg-current-https.jsonld';
    
    /**
     * Local fallback file
     * @var string
     */
    private $fallback_file;
    
    /**
     * Cache key for schema definitions
     * @var string
     */
    private $cache_key = 'acf_schema_mapper_definitions';
    
    /**
     * Cache duration (7 days)
     * @var int
     */
    private $cache_duration = 7 * DAY_IN_SECONDS;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Org_Discoverer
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
        $this->fallback_file = ACF_SCHEMA_MAPPER_PLUGIN_DIR . 'data/schema-org-definitions.json';
        
        // Hook into cron for automatic updates
        add_action('acf_schema_mapper_update_definitions', array($this, 'update_definitions'));
    }
    
    /**
     * Get all schema.org type definitions
     * @return array
     */
    public function get_definitions() {
        // Try cache first
        $definitions = get_transient($this->cache_key);
        
        if (false === $definitions) {
            // Try fallback file first for reliability
            $definitions = $this->load_fallback_definitions();
            
            if (false === $definitions) {
                // If no fallback, try API
                $definitions = $this->fetch_from_api();
                
                if ($definitions) {
                    // Save as fallback for next time
                    $this->save_fallback_definitions($definitions);
                }
            }
            
            if ($definitions) {
                // Cache for future use
                set_transient($this->cache_key, $definitions, $this->cache_duration);
            } else {
                // Log the issue for debugging
                error_log('ACF Schema Mapper: Unable to load schema definitions from API or fallback file');
            }
        }
        
        return $definitions ? $definitions : array();
    }
    
    /**
     * Get all available schema types
     * @return array
     */
    public function get_all_types() {
        $definitions = $this->get_definitions();
        $types = array();
        
        if (isset($definitions['@graph'])) {
            $total_items = count($definitions['@graph']);
            $processed_count = 0;
            $class_count = 0;
            $schema_org_count = 0;
            
            foreach ($definitions['@graph'] as $item) {
                $processed_count++;
                
                // Debug: Check what we're processing
                if ($processed_count <= 5) {
                    error_log('ACF Schema Mapper: Processing item ' . $processed_count . ': ' . json_encode($item));
                }
                
                if (isset($item['@type']) && 
                    (in_array('rdfs:Class', (array)$item['@type']) || $item['@type'] === 'rdfs:Class')) {
                    $class_count++;
                    
                    if (isset($item['@id'])) {
                        $type_name = '';
                        
                        // Handle full URL format
                        if (strpos($item['@id'], 'https://schema.org/') === 0) {
                            $type_name = str_replace('https://schema.org/', '', $item['@id']);
                            $schema_org_count++;
                        }
                        // Handle schema: prefix format
                        elseif (strpos($item['@id'], 'schema:') === 0) {
                            $type_name = str_replace('schema:', '', $item['@id']);
                            $schema_org_count++;
                        }
                        
                        if (!empty($type_name)) {
                            // Skip certain meta types
                            if (in_array($type_name, array('DataType', 'Boolean', 'Date', 'DateTime', 'Number', 'Text', 'Time', 'URL'))) {
                                continue;
                            }
                            
                            $label = $type_name; // Default fallback
                            if (isset($item['rdfs:label'])) {
                                $label = is_array($item['rdfs:label']) ? $item['rdfs:label'][0] : $item['rdfs:label'];
                            }
                            
                            $description = '';
                            if (isset($item['rdfs:comment'])) {
                                $description = is_array($item['rdfs:comment']) ? $item['rdfs:comment'][0] : $item['rdfs:comment'];
                            }
                            
                            $types[$type_name] = array(
                                'name' => $type_name,
                                'label' => $label,
                                'description' => $description,
                                'parent' => $this->get_parent_type($item),
                                'url' => 'https://schema.org/' . $type_name
                            );
                        }
                    }
                }
            }
            
            error_log('ACF Schema Mapper: Parsing complete - Total: ' . $total_items . ', Classes: ' . $class_count . ', Schema.org: ' . $schema_org_count . ', Final types: ' . count($types));
        }
        
        // Sort alphabetically
        ksort($types);
        
        return $types;
    }
    
    /**
     * Get properties for a specific schema type
     * @param string $type_name
     * @return array
     */
    public function get_type_properties($type_name) {
        $definitions = $this->get_definitions();
        $properties = array();
        
        if (!isset($definitions['@graph'])) {
            return $properties;
        }
        
        // Handle both URL formats for type matching
        $type_url_full = 'https://schema.org/' . $type_name;
        $type_url_prefix = 'schema:' . $type_name;
        
        // Get direct properties
        foreach ($definitions['@graph'] as $item) {
            if (isset($item['@type']) && 
                (in_array('rdf:Property', (array)$item['@type']) || $item['@type'] === 'rdf:Property')) {
                
                // Check for domainIncludes in both formats
                $domain_includes = null;
                if (isset($item['https://schema.org/domainIncludes'])) {
                    $domain_includes = $item['https://schema.org/domainIncludes'];
                } elseif (isset($item['schema:domainIncludes'])) {
                    $domain_includes = $item['schema:domainIncludes'];
                }
                
                if ($domain_includes) {
                    $domains = (array)$domain_includes;
                    foreach ($domains as $domain) {
                        $domain_id = isset($domain['@id']) ? $domain['@id'] : $domain;
                        
                        // Check if this property applies to our type (handle both formats)
                        if ($domain_id === $type_url_full || $domain_id === $type_url_prefix) {
                            // Extract property name from @id (handle both formats)
                            $property_name = '';
                            if (strpos($item['@id'], 'https://schema.org/') === 0) {
                                $property_name = str_replace('https://schema.org/', '', $item['@id']);
                            } elseif (strpos($item['@id'], 'schema:') === 0) {
                                $property_name = str_replace('schema:', '', $item['@id']);
                            } else {
                                continue; // Skip if not a schema.org property
                            }
                            
                            $properties[$property_name] = array(
                                'name' => $property_name,
                                'label' => isset($item['rdfs:label']) ? $item['rdfs:label'] : $property_name,
                                'description' => isset($item['rdfs:comment']) ? $item['rdfs:comment'] : '',
                                'expected_types' => $this->get_expected_types($item),
                                'url' => 'https://schema.org/' . $property_name
                            );
                        }
                    }
                }
            }
        }
        
        // Get inherited properties
        $inherited_properties = $this->get_inherited_properties($type_name);
        $properties = array_merge($inherited_properties, $properties);
        
        // Sort alphabetically
        ksort($properties);
        
        return $properties;
    }
    
    /**
     * Get type hierarchy (inheritance chain)
     * @param string $type_name
     * @return array
     */
    public function get_type_hierarchy($type_name) {
        $hierarchy = array();
        $current_type = $type_name;
        
        while ($current_type) {
            $hierarchy[] = $current_type;
            $current_type = $this->get_parent_type_name($current_type);
            
            // Prevent infinite loops
            if (count($hierarchy) > 10) {
                break;
            }
        }
        
        return $hierarchy;
    }
    
    /**
     * Search schema types by keyword
     * @param string $keyword
     * @param int $limit
     * @return array
     */
    public function search_types($keyword, $limit = 20) {
        $all_types = $this->get_all_types();
        $matches = array();
        $keyword_lower = strtolower($keyword);
        
        foreach ($all_types as $type) {
            $score = 0;
            $type_name_lower = strtolower($type['name']);
            $description_lower = strtolower($type['description']);
            
            // Exact match
            if ($type_name_lower === $keyword_lower) {
                $score = 100;
            }
            // Starts with
            elseif (strpos($type_name_lower, $keyword_lower) === 0) {
                $score = 90;
            }
            // Contains in name
            elseif (strpos($type_name_lower, $keyword_lower) !== false) {
                $score = 80;
            }
            // Contains in description
            elseif (strpos($description_lower, $keyword_lower) !== false) {
                $score = 60;
            }
            // Fuzzy match in name
            elseif (similar_text($keyword_lower, $type_name_lower) / strlen($keyword_lower) > 0.7) {
                $score = 70;
            }
            
            if ($score > 0) {
                $type['score'] = $score;
                $matches[] = $type;
            }
        }
        
        // Sort by score descending
        usort($matches, function($a, $b) {
            return $b['score'] - $a['score'];
        });
        
        return array_slice($matches, 0, $limit);
    }
    
    /**
     * Check if a property is valid for a type
     * @param string $type_name
     * @param string $property_name
     * @return bool
     */
    public function is_valid_property($type_name, $property_name) {
        $properties = $this->get_type_properties($type_name);
        return isset($properties[$property_name]);
    }
    
    /**
     * Update definitions from API
     */
    public function update_definitions() {
        $definitions = $this->fetch_from_api();
        
        if ($definitions) {
            set_transient($this->cache_key, $definitions, $this->cache_duration);
            
            // Also save as fallback file
            $this->save_fallback_definitions($definitions);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Fetch definitions from schema.org API
     * @return array|false
     */
    private function fetch_from_api() {
        $response = wp_remote_get($this->schema_api_url, array(
            'timeout' => 30,
            'headers' => array(
                'Accept' => 'application/ld+json'
            )
        ));
        
        if (is_wp_error($response)) {
            error_log('ACF Schema Mapper: Failed to fetch schema.org definitions: ' . $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $definitions = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('ACF Schema Mapper: Invalid JSON from schema.org API');
            return false;
        }
        
        return $definitions;
    }
    
    /**
     * Load fallback definitions from local file
     * @return array|false
     */
    private function load_fallback_definitions() {
        error_log('ACF Schema Mapper: Attempting to load fallback definitions from: ' . $this->fallback_file);
        
        if (!file_exists($this->fallback_file)) {
            error_log('ACF Schema Mapper: Fallback file not found at: ' . $this->fallback_file);
            return false;
        }
        
        $content = file_get_contents($this->fallback_file);
        if (false === $content) {
            error_log('ACF Schema Mapper: Could not read fallback file');
            return false;
        }
        
        $definitions = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('ACF Schema Mapper: Invalid JSON in fallback file: ' . json_last_error_msg());
            return false;
        }
        
        $type_count = isset($definitions['@graph']) ? count($definitions['@graph']) : 0;
        error_log('ACF Schema Mapper: Successfully loaded fallback definitions with ' . $type_count . ' items');
        
        return $definitions;
    }
    
    /**
     * Save definitions as fallback file
     * @param array $definitions
     */
    private function save_fallback_definitions($definitions) {
        $data_dir = dirname($this->fallback_file);
        
        if (!file_exists($data_dir)) {
            wp_mkdir_p($data_dir);
        }
        
        file_put_contents($this->fallback_file, wp_json_encode($definitions, JSON_PRETTY_PRINT));
    }
    
    /**
     * Get parent type from schema definition
     * @param array $item
     * @return string|null
     */
    private function get_parent_type($item) {
        if (isset($item['rdfs:subClassOf'])) {
            $parent = $item['rdfs:subClassOf'];
            
            if (is_array($parent) && isset($parent['@id'])) {
                $parent_id = $parent['@id'];
            } elseif (is_string($parent)) {
                $parent_id = $parent;
            } else {
                return null;
            }
            
            // Handle full URL format
            if (strpos($parent_id, 'https://schema.org/') === 0) {
                return str_replace('https://schema.org/', '', $parent_id);
            }
            // Handle schema: prefix format
            elseif (strpos($parent_id, 'schema:') === 0) {
                return str_replace('schema:', '', $parent_id);
            }
        }
        
        return null;
    }
    
    /**
     * Get parent type name for a given type
     * @param string $type_name
     * @return string|null
     */
    private function get_parent_type_name($type_name) {
        $definitions = $this->get_definitions();
        
        if (!isset($definitions['@graph'])) {
            return null;
        }
        
        // Handle both URL formats
        $type_url_full = 'https://schema.org/' . $type_name;
        $type_url_prefix = 'schema:' . $type_name;
        
        foreach ($definitions['@graph'] as $item) {
            if (isset($item['@id']) && 
                ($item['@id'] === $type_url_full || $item['@id'] === $type_url_prefix)) {
                return $this->get_parent_type($item);
            }
        }
        
        return null;
    }
    
    /**
     * Get inherited properties from parent types
     * @param string $type_name
     * @return array
     */
    private function get_inherited_properties($type_name) {
        $properties = array();
        $visited_types = array(); // Prevent infinite loops
        
        // Get the full hierarchy
        $hierarchy = $this->get_type_hierarchy($type_name);
        
        // Debug logging
        error_log('ACF Schema Mapper: Getting inherited properties for ' . $type_name);
        error_log('ACF Schema Mapper: Full hierarchy: ' . implode(' -> ', $hierarchy));
        
        // Remove the current type (first item) to only get parent types
        array_shift($hierarchy);
        
        error_log('ACF Schema Mapper: Parent types to check: ' . implode(', ', $hierarchy));
        
        // Get properties from each parent type
        foreach ($hierarchy as $parent_type) {
            if (in_array($parent_type, $visited_types)) {
                continue; // Skip if already processed
            }
            $visited_types[] = $parent_type;
            
            // Get direct properties for this parent type (not recursive to avoid infinite loop)
            $parent_properties = $this->get_direct_type_properties($parent_type);
            error_log('ACF Schema Mapper: Found ' . count($parent_properties) . ' properties for ' . $parent_type);
            
            $properties = array_merge($properties, $parent_properties);
        }
        
        error_log('ACF Schema Mapper: Total inherited properties: ' . count($properties));
        
        return $properties;
    }
    
    /**
     * Get direct properties for a type (without inheritance)
     * @param string $type_name
     * @return array
     */
    private function get_direct_type_properties($type_name) {
        $definitions = $this->get_definitions();
        $properties = array();
        
        if (!isset($definitions['@graph'])) {
            return $properties;
        }
        
        // Handle both URL formats for type matching
        $type_url_full = 'https://schema.org/' . $type_name;
        $type_url_prefix = 'schema:' . $type_name;
        
        // Get direct properties
        foreach ($definitions['@graph'] as $item) {
            if (isset($item['@type']) && 
                (in_array('rdf:Property', (array)$item['@type']) || $item['@type'] === 'rdf:Property')) {
                
                // Check for domainIncludes in both formats
                $domain_includes = null;
                if (isset($item['https://schema.org/domainIncludes'])) {
                    $domain_includes = $item['https://schema.org/domainIncludes'];
                } elseif (isset($item['schema:domainIncludes'])) {
                    $domain_includes = $item['schema:domainIncludes'];
                }
                
                if ($domain_includes) {
                    $domains = (array)$domain_includes;
                    foreach ($domains as $domain) {
                        $domain_id = isset($domain['@id']) ? $domain['@id'] : $domain;
                        
                        // Check if this property applies to our type (handle both formats)
                        if ($domain_id === $type_url_full || $domain_id === $type_url_prefix) {
                            // Extract property name from @id (handle both formats)
                            $property_name = '';
                            if (strpos($item['@id'], 'https://schema.org/') === 0) {
                                $property_name = str_replace('https://schema.org/', '', $item['@id']);
                            } elseif (strpos($item['@id'], 'schema:') === 0) {
                                $property_name = str_replace('schema:', '', $item['@id']);
                            } else {
                                continue; // Skip if not a schema.org property
                            }
                            
                            $properties[$property_name] = array(
                                'name' => $property_name,
                                'label' => isset($item['rdfs:label']) ? $item['rdfs:label'] : $property_name,
                                'description' => isset($item['rdfs:comment']) ? $item['rdfs:comment'] : '',
                                'expected_types' => $this->get_expected_types($item),
                                'url' => 'https://schema.org/' . $property_name
                            );
                        }
                    }
                }
            }
        }
        
        return $properties;
    }
    
    /**
     * Get expected types for a property
     * @param array $property_item
     * @return array
     */
    private function get_expected_types($property_item) {
        $types = array();
        
        // Check for rangeIncludes in both formats
        $range_includes = null;
        if (isset($property_item['https://schema.org/rangeIncludes'])) {
            $range_includes = $property_item['https://schema.org/rangeIncludes'];
        } elseif (isset($property_item['schema:rangeIncludes'])) {
            $range_includes = $property_item['schema:rangeIncludes'];
        }
        
        if ($range_includes) {
            $ranges = (array)$range_includes;
            
            foreach ($ranges as $range) {
                $range_id = isset($range['@id']) ? $range['@id'] : $range;
                
                // Handle both URL formats
                if (strpos($range_id, 'https://schema.org/') === 0) {
                    $types[] = str_replace('https://schema.org/', '', $range_id);
                } elseif (strpos($range_id, 'schema:') === 0) {
                    $types[] = str_replace('schema:', '', $range_id);
                }
            }
        }
        
        return $types;
    }
}