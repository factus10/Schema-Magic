<?php
/**
 * Schema Renderer
 * 
 * Universal renderer for any schema type to valid JSON-LD
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Renderer {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Renderer
     */
    private static $instance = null;
    
    /**
     * Schema definition manager
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private $definition_manager;
    
    /**
     * Schema type factory
     * @var ACF_Schema_Mapper_Schema_Type_Factory
     */
    private $type_factory;
    
    /**
     * Default context
     * @var string
     */
    private $default_context = 'https://schema.org';
    
    /**
     * Rendering options
     * @var array
     */
    private $default_options = array(
        'validate' => true,
        'include_context' => true,
        'format' => 'json-ld', // json-ld, microdata, rdfa
        'minify' => false,
        'include_null_values' => false,
        'nest_related_objects' => true
    );
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Renderer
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
        $this->type_factory = ACF_Schema_Mapper_Schema_Type_Factory::instance();
    }
    
    /**
     * Render schema object(s) to JSON-LD
     * @param mixed $schemas Single schema object or array of objects
     * @param array $options Rendering options
     * @return array|null
     */
    public function render_schema($schemas, $options = array()) {
        $options = array_merge($this->default_options, $options);
        
        // Handle single schema or array
        if (!is_array($schemas)) {
            $schemas = array($schemas);
        }
        
        $rendered_schemas = array();
        
        foreach ($schemas as $schema) {
            if (!$schema instanceof ACF_Schema_Mapper_Schema_Object) {
                continue;
            }
            
            // Validate if requested
            if ($options['validate']) {
                $validation = $schema->validate();
                if (!$validation['valid'] && !empty($validation['errors']) && defined('WP_DEBUG') && WP_DEBUG) {
                    // Log validation errors but continue rendering
                    error_log('ACF Schema Mapper: Validation errors for ' . $schema->get_type() . ': ' . implode(', ', $validation['errors']));
                }
            }
            
            $rendered = $this->render_single_schema($schema, $options);
            if ($rendered) {
                $rendered_schemas[] = $rendered;
            }
        }
        
        if (empty($rendered_schemas)) {
            return null;
        }
        
        // If single schema, return it directly
        if (count($rendered_schemas) === 1 && !$this->has_multiple_objects($rendered_schemas[0])) {
            $result = $rendered_schemas[0];
        } else {
            // Use @graph for multiple schemas
            $result = array(
                '@graph' => $rendered_schemas
            );
        }
        
        // Add context
        if ($options['include_context']) {
            $result['@context'] = $this->default_context;
        }
        
        return $result;
    }
    
    /**
     * Render a single schema object
     * @param ACF_Schema_Mapper_Schema_Object $schema
     * @param array $options
     * @return array|null
     */
    private function render_single_schema($schema, $options) {
        $data = $schema->get_data();
        $type = $schema->get_type();
        
        // Start with @type
        $rendered = array(
            '@type' => $type
        );
        
        // Add @id if present in options
        $schema_options = method_exists($schema, 'get_options') ? $schema->get_options() : array();
        if (isset($schema_options['@id'])) {
            $rendered['@id'] = $schema_options['@id'];
        }
        
        // Get properties for this schema type
        $properties = $this->definition_manager->get_type_properties($type);
        
        // Render each property
        foreach ($data as $property => $value) {
            // Skip if null/empty and not including null values
            if (!$options['include_null_values'] && $this->is_empty_value($value)) {
                continue;
            }
            
            // Skip internal properties
            if (strpos($property, '_') === 0) {
                continue;
            }
            
            $rendered_value = $this->render_property_value($property, $value, $properties, $options);
            
            if ($rendered_value !== null) {
                $rendered[$property] = $rendered_value;
            }
        }
        
        return $rendered;
    }
    
    /**
     * Render a property value
     * @param string $property
     * @param mixed $value
     * @param array $properties
     * @param array $options
     * @return mixed
     */
    private function render_property_value($property, $value, $properties, $options) {
        // Handle arrays
        if (is_array($value) && !$this->is_associative_array($value)) {
            $rendered_array = array();
            foreach ($value as $item) {
                $rendered_item = $this->render_property_value($property, $item, $properties, $options);
                if ($rendered_item !== null) {
                    $rendered_array[] = $rendered_item;
                }
            }
            return !empty($rendered_array) ? $rendered_array : null;
        }
        
        // Handle nested schema objects
        if ($value instanceof ACF_Schema_Mapper_Schema_Object) {
            if ($options['nest_related_objects']) {
                return $this->render_single_schema($value, $options);
            } else {
                // Return just an @id reference if the object has one
                $value_options = method_exists($value, 'get_options') ? $value->get_options() : array();
                if (isset($value_options['@id'])) {
                    return array('@id' => $value_options['@id']);
                }
                // Otherwise render the full object
                return $this->render_single_schema($value, $options);
            }
        }
        
        // Handle associative arrays (nested objects)
        if (is_array($value) && $this->is_associative_array($value)) {
            return $this->render_nested_object($value, $property, $properties, $options);
        }
        
        // Handle primitive values
        return $this->format_primitive_value($value, $property, $properties);
    }
    
    /**
     * Render nested object
     * @param array $value
     * @param string $property
     * @param array $properties
     * @param array $options
     * @return array
     */
    private function render_nested_object($value, $property, $properties, $options) {
        $rendered = array();
        
        // Check if this object has a @type specified
        if (isset($value['@type'])) {
            $rendered['@type'] = $value['@type'];
        } else {
            // Try to infer type from property definition
            if (isset($properties[$property]['expected_types'])) {
                $expected_types = $properties[$property]['expected_types'];
                if (count($expected_types) === 1) {
                    $rendered['@type'] = $expected_types[0];
                }
            }
        }
        
        // Add @id if present
        if (isset($value['@id'])) {
            $rendered['@id'] = $value['@id'];
        }
        
        // Render other properties
        foreach ($value as $key => $val) {
            if (!in_array($key, array('@type', '@id')) && !$this->is_empty_value($val)) {
                // Recurse so nested objects/lists (publisher.logo, repeater rows) are
                // rendered and their strings entity-decoded too
                $rendered_val = $this->render_property_value($key, $val, array(), $options);
                if ($rendered_val !== null) {
                    $rendered[$key] = $rendered_val;
                }
            }
        }
        
        return $rendered;
    }
    
    /**
     * Format primitive value according to schema.org expectations
     * @param mixed $value
     * @param string $property
     * @param array $properties
     * @return mixed
     */
    private function format_primitive_value($value, $property, $properties) {
        // JSON-LD is not HTML: decode entities from titles, term names and excerpts
        // (&amp; -> &, &hellip; -> …). Output is encoded with JSON_HEX_TAG, so a
        // decoded "<" can't close the script element.
        if (is_string($value) && strpos($value, '&') !== false) {
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // Get expected types for this property
        $expected_types = isset($properties[$property]['expected_types']) ? 
            $properties[$property]['expected_types'] : array();
        
        // Dates: handle Date/DateTime once. Properties like datePublished accept
        // both; applying each in turn truncated every value to midnight UTC.
        $accepts_date = in_array('Date', $expected_types, true);
        $accepts_datetime = in_array('DateTime', $expected_types, true);
        if ($accepts_date || $accepts_datetime) {
            $value = $this->format_date_value($value, $accepts_date, $accepts_datetime);
            $expected_types = array_diff($expected_types, array('Date', 'DateTime'));
        }

        // Handle specific types
        foreach ($expected_types as $type) {
            switch ($type) {
                case 'URL':
                    // Text|URL properties (e.g. keywords) keep plain text: don't force a scheme
                    if (in_array('Text', $expected_types, true)) {
                        break;
                    }
                    if (is_string($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
                        // Try to make it a valid URL
                        if (!preg_match('/^https?:\/\//', $value)) {
                            $value = 'https://' . ltrim($value, '/');
                        }
                    }
                    break;
                    
                case 'Boolean':
                    $value = (bool) $value;
                    break;
                    
                case 'Number':
                case 'Integer':
                    if (is_numeric($value)) {
                        $value = $type === 'Integer' ? (int) $value : (float) $value;
                    }
                    break;
                    
                case 'Text':
                default:
                    if (is_string($value)) {
                        $value = trim($value);
                    }
                    break;
            }
        }
        
        // Special handling for specific properties
        switch ($property) {
            case 'email':
                if (is_string($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return null; // Invalid email
                }
                break;
                
            case 'telephone':
                if (is_string($value)) {
                    // Clean up phone number format
                    $value = preg_replace('/[^\d\+\-\(\)\s]/', '', $value);
                }
                break;
                
            case 'price':
                if (is_numeric($value)) {
                    $value = number_format((float) $value, 2, '.', '');
                }
                break;
        }
        
        return $value;
    }
    
    /**
     * Format a Date/DateTime value. Date-only input stays a date; anything with a
     * time keeps it, with the site's UTC offset (already-ISO strings pass through).
     * @param mixed $value
     * @param bool $accepts_date
     * @param bool $accepts_datetime
     * @return mixed
     */
    private function format_date_value($value, $accepts_date, $accepts_datetime) {
        if (!is_string($value) && !is_int($value)) {
            return $value;
        }

        $string = (string) $value;
        $date_only = (bool) preg_match('/^\d{4}(-\d{2}){0,2}$/', $string); // YYYY, YYYY-MM or YYYY-MM-DD

        if ($date_only && $accepts_date) {
            return $string;
        }

        // Already ISO 8601 with an offset: leave as is when a DateTime is allowed
        if ($accepts_datetime && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $string)) {
            return $string;
        }

        try {
            $date = ctype_digit($string)
                ? (new DateTimeImmutable('@' . $string))->setTimezone(wp_timezone())
                : new DateTimeImmutable($string, wp_timezone());
        } catch (Exception $e) {
            return null; // not a date: leave the property out rather than emit invalid text
        }

        return $accepts_datetime ? $date->format('c') : $date->format('Y-m-d');
    }

    /**
     * Validate rendered schema against Google requirements
     * @param array $schema
     * @return array
     */
    public function validate_for_google($schema) {
        $validation = array(
            'valid' => true,
            'errors' => array(),
            'warnings' => array()
        );
        
        // Check for required @type
        if (!isset($schema['@type'])) {
            $validation['errors'][] = __('Missing @type property', 'acf-schema-mapper');
            $validation['valid'] = false;
        }
        
        $schema_type = $schema['@type'] ?? '';
        
        // Type-specific Google validation
        switch ($schema_type) {
            case 'Article':
                $this->validate_article_for_google($schema, $validation);
                break;
            case 'Product':
                $this->validate_product_for_google($schema, $validation);
                break;
            case 'LocalBusiness':
            case 'Organization':
                $this->validate_business_for_google($schema, $validation);
                break;
            case 'Event':
                $this->validate_event_for_google($schema, $validation);
                break;
            case 'Recipe':
                $this->validate_recipe_for_google($schema, $validation);
                break;
        }
        
        return $validation;
    }
    
    /**
     * Validate Article schema for Google
     * @param array $schema
     * @param array &$validation
     */
    private function validate_article_for_google($schema, &$validation) {
        $required = array('headline', 'author', 'datePublished');
        
        foreach ($required as $prop) {
            if (!isset($schema[$prop]) || empty($schema[$prop])) {
                $validation['errors'][] = sprintf(__('Article missing required property: %s', 'acf-schema-mapper'), $prop);
                $validation['valid'] = false;
            }
        }
        
        if (isset($schema['headline']) && strlen($schema['headline']) > 110) {
            $validation['warnings'][] = __('Article headline should be 110 characters or less', 'acf-schema-mapper');
        }
        
        if (!isset($schema['image'])) {
            $validation['warnings'][] = __('Article should include an image for better rich results', 'acf-schema-mapper');
        }
    }
    
    /**
     * Validate Product schema for Google
     * @param array $schema
     * @param array &$validation
     */
    private function validate_product_for_google($schema, &$validation) {
        if (!isset($schema['name'])) {
            $validation['errors'][] = __('Product missing required property: name', 'acf-schema-mapper');
            $validation['valid'] = false;
        }
        
        if (!isset($schema['offers']) && !isset($schema['review'])) {
            $validation['warnings'][] = __('Product should include offers or reviews for rich results', 'acf-schema-mapper');
        }
    }
    
    /**
     * Validate Business schema for Google
     * @param array $schema
     * @param array &$validation
     */
    private function validate_business_for_google($schema, &$validation) {
        $required = array('name', 'address');
        
        foreach ($required as $prop) {
            if (!isset($schema[$prop])) {
                $validation['errors'][] = sprintf(__('Business missing required property: %s', 'acf-schema-mapper'), $prop);
                $validation['valid'] = false;
            }
        }
    }
    
    /**
     * Validate Event schema for Google
     * @param array $schema
     * @param array &$validation
     */
    private function validate_event_for_google($schema, &$validation) {
        $required = array('name', 'startDate', 'location');
        
        foreach ($required as $prop) {
            if (!isset($schema[$prop])) {
                $validation['errors'][] = sprintf(__('Event missing required property: %s', 'acf-schema-mapper'), $prop);
                $validation['valid'] = false;
            }
        }
    }
    
    /**
     * Validate Recipe schema for Google
     * @param array $schema
     * @param array &$validation
     */
    private function validate_recipe_for_google($schema, &$validation) {
        $required = array('name', 'image', 'author', 'datePublished', 'description');
        
        foreach ($required as $prop) {
            if (!isset($schema[$prop])) {
                $validation['errors'][] = sprintf(__('Recipe missing required property: %s', 'acf-schema-mapper'), $prop);
                $validation['valid'] = false;
            }
        }
        
        if (!isset($schema['recipeIngredient']) || !isset($schema['recipeInstructions'])) {
            $validation['warnings'][] = __('Recipe should include ingredients and instructions', 'acf-schema-mapper');
        }
    }
    
    /**
     * Check if value is empty for rendering purposes
     * @param mixed $value
     * @return bool
     */
    private function is_empty_value($value) {
        if ($value === null || $value === '') {
            return true;
        }
        
        if (is_array($value) && empty($value)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Check if array is associative
     * @param array $array
     * @return bool
     */
    private function is_associative_array($array) {
        if (!is_array($array)) {
            return false;
        }
        
        return array_keys($array) !== range(0, count($array) - 1);
    }
    
    /**
     * Check if result has multiple objects
     * @param array $result
     * @return bool
     */
    private function has_multiple_objects($result) {
        return isset($result['@graph']) || 
               (isset($result['@type']) && is_array($result['@type']));
    }
    
    /**
     * Render to JSON string
     * @param mixed $schemas
     * @param array $options
     * @return string|null
     */
    public function render_to_json($schemas, $options = array()) {
        $rendered = $this->render_schema($schemas, $options);
        
        if (!$rendered) {
            return null;
        }
        
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        
        if (!empty($options['minify'])) {
            // Minified output
            return wp_json_encode($rendered, $flags);
        } else {
            // Pretty printed for development
            return wp_json_encode($rendered, $flags | JSON_PRETTY_PRINT);
        }
    }
    
    /**
     * Render to HTML script tag
     * @param mixed $schemas
     * @param array $options
     * @return string|null
     */
    public function render_to_html_script($schemas, $options = array()) {
        $json = $this->render_to_json($schemas, array_merge($options, array('minify' => true)));
        
        if (!$json) {
            return null;
        }
        
        return '<script type="application/ld+json">' . $json . '</script>';
    }
    
    /**
     * Get missing required fields for Google
     * @param string $schema_type
     * @param array $data
     * @return array
     */
    public function get_missing_required_fields($schema_type, $data) {
        $google_requirements = array(
            'Article' => array('headline', 'author', 'datePublished'),
            'Product' => array('name'),
            'LocalBusiness' => array('name', 'address'),
            'Organization' => array('name'),
            'Event' => array('name', 'startDate', 'location'),
            'Recipe' => array('name', 'image', 'author', 'datePublished', 'description'),
            'Person' => array('name'),
            'Place' => array('name')
        );
        
        $required = $google_requirements[$schema_type] ?? array();
        $missing = array();
        
        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                $missing[] = $field;
            }
        }
        
        return $missing;
    }
}