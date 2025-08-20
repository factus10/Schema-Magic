<?php
/**
 * Schema Type Factory
 * 
 * Dynamically creates schema objects based on schema.org definitions
 * No hardcoded schema classes needed!
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Type_Factory {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Type_Factory
     */
    private static $instance = null;
    
    /**
     * Schema definition manager
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private $definition_manager;
    
    /**
     * Cache for created schema objects
     * @var array
     */
    private $schema_cache = array();
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Type_Factory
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
    }
    
    /**
     * Create a schema object dynamically
     * @param string $schema_type
     * @param array $data
     * @param array $options
     * @return ACF_Schema_Mapper_Schema_Object|null
     */
    public function create_schema($schema_type, $data = array(), $options = array()) {
        // Check if schema type exists
        $all_types = $this->definition_manager->get_all_types();
        if (!isset($all_types[$schema_type])) {
            return null;
        }
        
        // Check cache first
        $cache_key = $schema_type . '_' . md5(serialize($data) . serialize($options));
        if (isset($this->schema_cache[$cache_key])) {
            return $this->schema_cache[$cache_key];
        }
        
        // Get schema definition
        $schema_definition = $all_types[$schema_type];
        $properties = $this->definition_manager->get_type_properties($schema_type);
        $hierarchy = $this->definition_manager->get_type_hierarchy($schema_type);
        
        // Create schema object
        $schema_object = new ACF_Schema_Mapper_Schema_Object($schema_type, $schema_definition, $properties, $hierarchy);
        
        // Set data if provided
        if (!empty($data)) {
            $schema_object->set_data($data);
        }
        
        // Apply options
        if (!empty($options)) {
            $schema_object->set_options($options);
        }
        
        // Cache the object
        $this->schema_cache[$cache_key] = $schema_object;
        
        return $schema_object;
    }
    
    /**
     * Create multiple related schema objects
     * @param array $schemas Array of ['type' => $type, 'data' => $data]
     * @return array
     */
    public function create_multiple_schemas($schemas) {
        $objects = array();
        
        foreach ($schemas as $schema_config) {
            $type = $schema_config['type'] ?? '';
            $data = $schema_config['data'] ?? array();
            $options = $schema_config['options'] ?? array();
            
            if (!empty($type)) {
                $object = $this->create_schema($type, $data, $options);
                if ($object) {
                    $objects[] = $object;
                }
            }
        }
        
        return $objects;
    }
    
    /**
     * Validate schema data against definition
     * @param string $schema_type
     * @param array $data
     * @return array Validation results
     */
    public function validate_schema_data($schema_type, $data) {
        $properties = $this->definition_manager->get_type_properties($schema_type);
        $validation = array(
            'valid' => true,
            'errors' => array(),
            'warnings' => array(),
            'missing_required' => array(),
            'invalid_properties' => array(),
            'type_mismatches' => array()
        );
        
        // Check for invalid properties (not defined in schema)
        foreach ($data as $property => $value) {
            if (!isset($properties[$property]) && !in_array($property, array('@type', '@id', '@context'))) {
                $validation['invalid_properties'][] = $property;
                $validation['warnings'][] = sprintf(
                    __('Property "%s" is not defined for schema type "%s"', 'acf-schema-mapper'),
                    $property,
                    $schema_type
                );
            }
        }
        
        // Check required properties
        $required_properties = $this->get_required_properties($schema_type);
        foreach ($required_properties as $required_prop) {
            if (!isset($data[$required_prop]) || empty($data[$required_prop])) {
                $validation['missing_required'][] = $required_prop;
                $validation['errors'][] = sprintf(
                    __('Required property "%s" is missing for schema type "%s"', 'acf-schema-mapper'),
                    $required_prop,
                    $schema_type
                );
                $validation['valid'] = false;
            }
        }
        
        // Check data types
        foreach ($data as $property => $value) {
            if (isset($properties[$property])) {
                $expected_types = $properties[$property]['expected_types'];
                if (!empty($expected_types) && !$this->validate_property_type($value, $expected_types)) {
                    $validation['type_mismatches'][] = array(
                        'property' => $property,
                        'expected' => $expected_types,
                        'actual' => gettype($value)
                    );
                    $validation['warnings'][] = sprintf(
                        __('Property "%s" type mismatch. Expected: %s', 'acf-schema-mapper'),
                        $property,
                        implode(' or ', $expected_types)
                    );
                }
            }
        }
        
        return $validation;
    }
    
    /**
     * Get required properties for a schema type
     * @param string $schema_type
     * @return array
     */
    public function get_required_properties($schema_type) {
        // Most schema.org types don't have strictly required properties
        // but some have commonly expected ones
        $common_required = array(
            'Article' => array('headline'),
            'Person' => array('name'),
            'Organization' => array('name'),
            'LocalBusiness' => array('name'),
            'Product' => array('name'),
            'Event' => array('name', 'startDate'),
            'Place' => array('name'),
            'Recipe' => array('name'),
            'Course' => array('name'),
            'Book' => array('name'),
            'Movie' => array('name'),
            'Review' => array('reviewBody'),
            'JobPosting' => array('title', 'hiringOrganization')
        );
        
        return $common_required[$schema_type] ?? array();
    }
    
    /**
     * Get recommended properties for a schema type
     * @param string $schema_type
     * @return array
     */
    public function get_recommended_properties($schema_type) {
        $recommended = array(
            'Article' => array('author', 'datePublished', 'description', 'image'),
            'Person' => array('jobTitle', 'email', 'url', 'image'),
            'Organization' => array('url', 'logo', 'contactPoint', 'address'),
            'LocalBusiness' => array('address', 'telephone', 'url', 'image', 'openingHours'),
            'Product' => array('description', 'image', 'offers', 'brand', 'sku'),
            'Event' => array('location', 'description', 'image', 'organizer', 'endDate'),
            'Place' => array('address', 'description', 'image'),
            'Recipe' => array('description', 'image', 'recipeIngredient', 'recipeInstructions', 'cookTime'),
            'Course' => array('description', 'provider', 'courseCode'),
            'Book' => array('author', 'publisher', 'isbn', 'description'),
            'Movie' => array('director', 'dateCreated', 'description', 'duration'),
            'Review' => array('reviewRating', 'author', 'itemReviewed'),
            'JobPosting' => array('description', 'employmentType', 'jobLocation', 'datePosted')
        );
        
        return $recommended[$schema_type] ?? array();
    }
    
    /**
     * Validate property value against expected types
     * @param mixed $value
     * @param array $expected_types
     * @return bool
     */
    private function validate_property_type($value, $expected_types) {
        if (empty($expected_types)) {
            return true; // No type constraints
        }
        
        foreach ($expected_types as $expected_type) {
            switch ($expected_type) {
                case 'Text':
                    if (is_string($value)) return true;
                    break;
                case 'URL':
                    if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) return true;
                    break;
                case 'Number':
                    if (is_numeric($value)) return true;
                    break;
                case 'Integer':
                    if (is_int($value) || (is_string($value) && ctype_digit($value))) return true;
                    break;
                case 'Boolean':
                    if (is_bool($value)) return true;
                    break;
                case 'Date':
                case 'DateTime':
                    if (is_string($value) && strtotime($value) !== false) return true;
                    break;
                default:
                    // For complex types (other schema objects), just check if it's an array or object
                    if (is_array($value) || is_object($value)) return true;
                    break;
            }
        }
        
        return false;
    }
    
    /**
     * Get schema type capabilities (what it can do)
     * @param string $schema_type
     * @return array
     */
    public function get_schema_capabilities($schema_type) {
        $hierarchy = $this->definition_manager->get_type_hierarchy($schema_type);
        $properties = $this->definition_manager->get_type_properties($schema_type);
        
        $capabilities = array(
            'can_embed' => true, // Can be embedded in other schemas
            'can_reference' => true, // Can be referenced via @id
            'supports_context' => true, // Supports @context
            'has_hierarchy' => count($hierarchy) > 1,
            'property_count' => count($properties),
            'supports_nesting' => false,
            'supports_arrays' => false
        );
        
        // Check for properties that support nesting
        foreach ($properties as $property) {
            $expected_types = $property['expected_types'];
            foreach ($expected_types as $type) {
                if (!in_array($type, array('Text', 'URL', 'Number', 'Boolean', 'Date', 'DateTime'))) {
                    $capabilities['supports_nesting'] = true;
                    break 2;
                }
            }
        }
        
        // Check for properties that commonly accept arrays
        $array_properties = array('author', 'keywords', 'genre', 'sameAs', 'image');
        foreach ($array_properties as $array_prop) {
            if (isset($properties[$array_prop])) {
                $capabilities['supports_arrays'] = true;
                break;
            }
        }
        
        return $capabilities;
    }
    
    /**
     * Clear cache
     */
    public function clear_cache() {
        $this->schema_cache = array();
    }
}

/**
 * Dynamic Schema Object Class
 * Represents any schema.org type dynamically
 */
class ACF_Schema_Mapper_Schema_Object {
    
    /**
     * Schema type name
     * @var string
     */
    private $type;
    
    /**
     * Schema definition
     * @var array
     */
    private $definition;
    
    /**
     * Available properties
     * @var array
     */
    private $properties;
    
    /**
     * Type hierarchy
     * @var array
     */
    private $hierarchy;
    
    /**
     * Schema data
     * @var array
     */
    private $data;
    
    /**
     * Options
     * @var array
     */
    private $options;
    
    /**
     * Constructor
     * @param string $type
     * @param array $definition
     * @param array $properties
     * @param array $hierarchy
     */
    public function __construct($type, $definition, $properties, $hierarchy) {
        $this->type = $type;
        $this->definition = $definition;
        $this->properties = $properties;
        $this->hierarchy = $hierarchy;
        $this->data = array();
        $this->options = array();
    }
    
    /**
     * Set schema data
     * @param array $data
     */
    public function set_data($data) {
        $this->data = $data;
    }
    
    /**
     * Set options
     * @param array $options
     */
    public function set_options($options) {
        $this->options = $options;
    }
    
    /**
     * Set a property value
     * @param string $property
     * @param mixed $value
     */
    public function set_property($property, $value) {
        $this->data[$property] = $value;
    }
    
    /**
     * Get a property value
     * @param string $property
     * @return mixed
     */
    public function get_property($property) {
        return $this->data[$property] ?? null;
    }
    
    /**
     * Get all data
     * @return array
     */
    public function get_data() {
        return $this->data;
    }
    
    /**
     * Get schema type
     * @return string
     */
    public function get_type() {
        return $this->type;
    }
    
    /**
     * Get schema definition
     * @return array
     */
    public function get_definition() {
        return $this->definition;
    }
    
    /**
     * Get available properties
     * @return array
     */
    public function get_properties() {
        return $this->properties;
    }
    
    /**
     * Get type hierarchy
     * @return array
     */
    public function get_hierarchy() {
        return $this->hierarchy;
    }
    
    /**
     * Check if property exists
     * @param string $property
     * @return bool
     */
    public function has_property($property) {
        return isset($this->properties[$property]);
    }
    
    /**
     * Check if property is set
     * @param string $property
     * @return bool
     */
    public function is_property_set($property) {
        return isset($this->data[$property]);
    }
    
    /**
     * Remove a property
     * @param string $property
     */
    public function remove_property($property) {
        unset($this->data[$property]);
    }
    
    /**
     * Get missing required properties
     * @return array
     */
    public function get_missing_required_properties() {
        $factory = ACF_Schema_Mapper_Schema_Type_Factory::instance();
        $required = $factory->get_required_properties($this->type);
        $missing = array();
        
        foreach ($required as $prop) {
            if (!$this->is_property_set($prop) || empty($this->data[$prop])) {
                $missing[] = $prop;
            }
        }
        
        return $missing;
    }
    
    /**
     * Validate this schema object
     * @return array
     */
    public function validate() {
        $factory = ACF_Schema_Mapper_Schema_Type_Factory::instance();
        return $factory->validate_schema_data($this->type, $this->data);
    }
    
    /**
     * Convert to JSON-LD array
     * @return array
     */
    public function to_jsonld() {
        $jsonld = array(
            '@type' => $this->type
        );
        
        // Add @id if specified in options
        if (isset($this->options['@id'])) {
            $jsonld['@id'] = $this->options['@id'];
        }
        
        // Add all set properties
        foreach ($this->data as $property => $value) {
            if (!empty($value) || $value === 0 || $value === false) {
                $jsonld[$property] = $value;
            }
        }
        
        return $jsonld;
    }
    
    /**
     * Convert to JSON string
     * @param bool $pretty_print
     * @return string
     */
    public function to_json($pretty_print = false) {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($pretty_print) {
            $flags |= JSON_PRETTY_PRINT;
        }
        
        return wp_json_encode($this->to_jsonld(), $flags);
    }
    
    /**
     * Get schema URL
     * @return string
     */
    public function get_schema_url() {
        return 'https://schema.org/' . $this->type;
    }
    
    /**
     * Get human-readable description
     * @return string
     */
    public function get_description() {
        return $this->definition['description'] ?? '';
    }
    
    /**
     * Clone this object with new data
     * @param array $new_data
     * @return ACF_Schema_Mapper_Schema_Object
     */
    public function clone_with_data($new_data) {
        $clone = new self($this->type, $this->definition, $this->properties, $this->hierarchy);
        $clone->set_data(array_merge($this->data, $new_data));
        $clone->set_options($this->options);
        return $clone;
    }
}