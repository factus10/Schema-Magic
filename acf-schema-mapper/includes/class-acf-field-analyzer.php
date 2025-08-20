<?php
/**
 * ACF Field Analyzer
 * 
 * Analyzes ACF fields and suggests schema properties
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_ACF_Field_Analyzer {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_ACF_Field_Analyzer
     */
    private static $instance = null;
    
    /**
     * Schema definition manager
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private $definition_manager;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_ACF_Field_Analyzer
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
     * Analyze all ACF fields for a CPT and suggest mappings
     * @param string $post_type
     * @param string $schema_type
     * @return array
     */
    public function analyze_cpt_fields($post_type, $schema_type) {
        if (!function_exists('acf_get_field_groups')) {
            return array();
        }
        
        $field_groups = acf_get_field_groups(array('post_type' => $post_type));
        $analysis = array(
            'total_fields' => 0,
            'mappable_fields' => 0,
            'field_analysis' => array(),
            'recommendations' => array()
        );
        
        $schema_properties = $this->definition_manager->get_type_properties($schema_type);
        
        foreach ($field_groups as $group) {
            $fields = acf_get_fields($group['key']);
            
            if (!$fields) {
                continue;
            }
            
            foreach ($fields as $field) {
                $analysis['total_fields']++;
                
                $field_analysis = $this->analyze_single_field($field, $schema_properties);
                
                if (!empty($field_analysis['suggestions'])) {
                    $analysis['mappable_fields']++;
                }
                
                $analysis['field_analysis'][$field['key']] = $field_analysis;
            }
        }
        
        // Generate overall recommendations
        $analysis['recommendations'] = $this->generate_recommendations($analysis['field_analysis'], $schema_properties);
        
        return $analysis;
    }
    
    /**
     * Analyze a single ACF field
     * @param array $field
     * @param array $schema_properties
     * @return array
     */
    public function analyze_single_field($field, $schema_properties) {
        $analysis = array(
            'field_key' => isset($field['key']) ? $field['key'] : '',
            'field_name' => is_array($field['name']) ? '' : $field['name'],
            'field_label' => is_array($field['label']) ? '' : $field['label'],
            'field_type' => isset($field['type']) ? $field['type'] : '',
            'required' => !empty($field['required']),
            'suggestions' => array(),
            'compatibility_score' => 0,
            'data_type_matches' => array(),
            'semantic_matches' => array()
        );
        
        // Get suggestions for this field
        $suggestions = $this->get_property_suggestions($field, $schema_properties);
        $analysis['suggestions'] = $suggestions;
        
        if (!empty($suggestions)) {
            $analysis['compatibility_score'] = $suggestions[0]['confidence'];
        }
        
        return $analysis;
    }
    
    /**
     * Get property suggestions for a field
     * @param array $field
     * @param array $schema_properties
     * @return array
     */
    private function get_property_suggestions($field, $schema_properties) {
        $suggestions = array();
        $field_name = strtolower(is_array($field['name']) ? '' : $field['name']);
        $field_label = strtolower(is_array($field['label']) ? '' : $field['label']);
        $field_type = $field['type'];
        
        foreach ($schema_properties as $property_name => $property_data) {
            $confidence = $this->calculate_mapping_confidence($field, $property_name, $property_data);
            
            if ($confidence > 30) { // Only include suggestions with reasonable confidence
                $suggestions[] = array(
                    'property' => $property_name,
                    'confidence' => $confidence,
                    'label' => $property_data['label'],
                    'description' => $property_data['description'],
                    'expected_types' => $property_data['expected_types'],
                    'match_reasons' => $this->get_match_reasons($field, $property_name, $property_data, $confidence)
                );
            }
        }
        
        // Sort by confidence
        usort($suggestions, function($a, $b) {
            return $b['confidence'] - $a['confidence'];
        });
        
        return array_slice($suggestions, 0, 5); // Return top 5 suggestions
    }
    
    /**
     * Calculate mapping confidence between field and property
     * @param array $field
     * @param string $property_name
     * @param array $property_data
     * @return int
     */
    private function calculate_mapping_confidence($field, $property_name, $property_data) {
        $confidence = 0;
        $field_name = strtolower(is_array($field['name']) ? '' : $field['name']);
        $field_label = strtolower(is_array($field['label']) ? '' : $field['label']);
        $field_type = $field['type'];
        $property_name_lower = strtolower($property_name);
        $property_label_lower = strtolower(is_array($property_data['label']) ? '' : $property_data['label']);
        
        // 1. Exact name match (highest confidence)
        if ($field_name === $property_name_lower) {
            $confidence += 100;
        }
        // 2. Field name contains property name
        elseif (strpos($field_name, $property_name_lower) !== false) {
            $confidence += 80;
        }
        // 3. Property name contains field name
        elseif (strpos($property_name_lower, $field_name) !== false) {
            $confidence += 75;
        }
        // 4. Similar names (using Levenshtein distance)
        else {
            $similarity = $this->calculate_string_similarity($field_name, $property_name_lower);
            if ($similarity > 0.7) {
                $confidence += (int) ($similarity * 70);
            }
        }
        
        // 5. Label similarity
        $label_similarity = $this->calculate_string_similarity($field_label, $property_label_lower);
        if ($label_similarity > 0.6) {
            $confidence += (int) ($label_similarity * 30);
        }
        
        // 6. Field type compatibility
        $type_bonus = $this->get_field_type_compatibility($field_type, $property_data['expected_types']);
        $confidence += $type_bonus;
        
        // 7. Common pattern matches
        $pattern_bonus = $this->get_pattern_match_bonus($field_name, $field_type, $property_name_lower);
        $confidence += $pattern_bonus;
        
        // 8. Required field bonus
        if (!empty($field['required'])) {
            $confidence += 5;
        }
        
        return min(100, $confidence); // Cap at 100%
    }
    
    /**
     * Calculate string similarity
     * @param string $str1
     * @param string $str2
     * @return float
     */
    private function calculate_string_similarity($str1, $str2) {
        $max_length = max(strlen($str1), strlen($str2));
        if ($max_length === 0) {
            return 1.0;
        }
        
        $distance = levenshtein($str1, $str2);
        return 1 - ($distance / $max_length);
    }
    
    /**
     * Get field type compatibility score
     * @param string $field_type
     * @param array $expected_types
     * @return int
     */
    private function get_field_type_compatibility($field_type, $expected_types) {
        if (empty($expected_types)) {
            return 5; // Small bonus for no type constraints
        }
        
        $compatibility_map = array(
            'text' => array('Text' => 25),
            'textarea' => array('Text' => 25),
            'wysiwyg' => array('Text' => 25),
            'email' => array('Text' => 20, 'ContactPoint' => 15),
            'url' => array('URL' => 25, 'Text' => 15),
            'number' => array('Number' => 25, 'Integer' => 20),
            'date_picker' => array('Date' => 25, 'DateTime' => 20),
            'time_picker' => array('Time' => 25, 'DateTime' => 20),
            'datetime_picker' => array('DateTime' => 25, 'Date' => 15),
            'image' => array('ImageObject' => 25, 'URL' => 15),
            'file' => array('MediaObject' => 25, 'URL' => 15),
            'true_false' => array('Boolean' => 25),
            'select' => array('Text' => 15),
            'checkbox' => array('Text' => 10),
            'relationship' => array('Thing' => 20, 'Person' => 15, 'Organization' => 15),
            'post_object' => array('Thing' => 20, 'Article' => 15, 'CreativeWork' => 15),
            'taxonomy' => array('Text' => 15),
            'user' => array('Person' => 25),
            'repeater' => array('Text' => 5),
            'group' => array('Thing' => 10)
        );
        
        $bonus = 0;
        
        if (isset($compatibility_map[$field_type])) {
            foreach ($expected_types as $expected_type) {
                if (isset($compatibility_map[$field_type][$expected_type])) {
                    $bonus = max($bonus, $compatibility_map[$field_type][$expected_type]);
                }
            }
        }
        
        return $bonus;
    }
    
    /**
     * Get pattern match bonus for common field-property patterns
     * @param string $field_name
     * @param string $field_type
     * @param string $property_name
     * @return int
     */
    private function get_pattern_match_bonus($field_name, $field_type, $property_name) {
        $patterns = array(
            // Common field name patterns
            array('field_pattern' => 'title', 'property_pattern' => 'name', 'bonus' => 30),
            array('field_pattern' => 'title', 'property_pattern' => 'headline', 'bonus' => 30),
            array('field_pattern' => 'content', 'property_pattern' => 'text', 'bonus' => 25),
            array('field_pattern' => 'content', 'property_pattern' => 'articlebody', 'bonus' => 30),
            array('field_pattern' => 'description', 'property_pattern' => 'description', 'bonus' => 35),
            array('field_pattern' => 'summary', 'property_pattern' => 'abstract', 'bonus' => 25),
            array('field_pattern' => 'author', 'property_pattern' => 'author', 'bonus' => 35),
            array('field_pattern' => 'email', 'property_pattern' => 'email', 'bonus' => 35),
            array('field_pattern' => 'phone', 'property_pattern' => 'telephone', 'bonus' => 30),
            array('field_pattern' => 'website', 'property_pattern' => 'url', 'bonus' => 25),
            array('field_pattern' => 'price', 'property_pattern' => 'price', 'bonus' => 35),
            array('field_pattern' => 'cost', 'property_pattern' => 'price', 'bonus' => 30),
            array('field_pattern' => 'image', 'property_pattern' => 'image', 'bonus' => 30),
            array('field_pattern' => 'photo', 'property_pattern' => 'image', 'bonus' => 25),
            array('field_pattern' => 'video', 'property_pattern' => 'video', 'bonus' => 35),
            array('field_pattern' => 'date', 'property_pattern' => 'datepublished', 'bonus' => 25),
            array('field_pattern' => 'published', 'property_pattern' => 'datepublished', 'bonus' => 30),
            array('field_pattern' => 'start_date', 'property_pattern' => 'startdate', 'bonus' => 35),
            array('field_pattern' => 'end_date', 'property_pattern' => 'enddate', 'bonus' => 35),
            array('field_pattern' => 'location', 'property_pattern' => 'location', 'bonus' => 30),
            array('field_pattern' => 'address', 'property_pattern' => 'address', 'bonus' => 35),
            array('field_pattern' => 'category', 'property_pattern' => 'category', 'bonus' => 25),
            array('field_pattern' => 'tag', 'property_pattern' => 'keywords', 'bonus' => 20),
            array('field_pattern' => 'rating', 'property_pattern' => 'ratingvalue', 'bonus' => 30),
            array('field_pattern' => 'review', 'property_pattern' => 'reviewbody', 'bonus' => 25),
            
            // Type-based patterns
            array('field_type' => 'email', 'property_pattern' => 'email', 'bonus' => 20),
            array('field_type' => 'url', 'property_pattern' => 'url', 'bonus' => 20),
            array('field_type' => 'url', 'property_pattern' => 'sameas', 'bonus' => 15),
            array('field_type' => 'image', 'property_pattern' => 'image', 'bonus' => 20),
            array('field_type' => 'image', 'property_pattern' => 'logo', 'bonus' => 15),
            array('field_type' => 'date_picker', 'property_pattern' => 'datepublished', 'bonus' => 15),
            array('field_type' => 'user', 'property_pattern' => 'author', 'bonus' => 20),
            array('field_type' => 'relationship', 'property_pattern' => 'author', 'bonus' => 15),
            array('field_type' => 'true_false', 'property_pattern' => 'isfamilyfriendly', 'bonus' => 10)
        );
        
        $bonus = 0;
        
        foreach ($patterns as $pattern) {
            $match = false;
            
            if (isset($pattern['field_pattern']) && strpos($field_name, $pattern['field_pattern']) !== false) {
                if (strpos($property_name, $pattern['property_pattern']) !== false) {
                    $match = true;
                }
            } elseif (isset($pattern['field_type']) && $field_type === $pattern['field_type']) {
                if (strpos($property_name, $pattern['property_pattern']) !== false) {
                    $match = true;
                }
            }
            
            if ($match) {
                $bonus = max($bonus, $pattern['bonus']);
            }
        }
        
        return $bonus;
    }
    
    /**
     * Get match reasons for a field-property mapping
     * @param array $field
     * @param string $property_name
     * @param array $property_data
     * @param int $confidence
     * @return array
     */
    private function get_match_reasons($field, $property_name, $property_data, $confidence) {
        $reasons = array();
        $field_name = strtolower(is_array($field['name']) ? '' : $field['name']);
        $field_label = strtolower(is_array($field['label']) ? '' : $field['label']);
        $field_type = $field['type'];
        $property_name_lower = strtolower($property_name);
        
        // Name-based reasons
        if ($field_name === $property_name_lower) {
            $reasons[] = __('Exact name match', 'acf-schema-mapper');
        } elseif (strpos($field_name, $property_name_lower) !== false) {
            $reasons[] = __('Field name contains property name', 'acf-schema-mapper');
        } elseif (strpos($property_name_lower, $field_name) !== false) {
            $reasons[] = __('Property name contains field name', 'acf-schema-mapper');
        }
        
        // Type compatibility
        $type_bonus = $this->get_field_type_compatibility($field_type, $property_data['expected_types']);
        if ($type_bonus > 15) {
            $reasons[] = sprintf(__('Compatible field type (%s)', 'acf-schema-mapper'), $field_type);
        }
        
        // Pattern matches
        $pattern_bonus = $this->get_pattern_match_bonus($field_name, $field_type, $property_name_lower);
        if ($pattern_bonus > 20) {
            $reasons[] = __('Common naming pattern', 'acf-schema-mapper');
        }
        
        // Required field
        if (!empty($field['required'])) {
            $reasons[] = __('Required field', 'acf-schema-mapper');
        }
        
        // High confidence
        if ($confidence > 80) {
            $reasons[] = __('High confidence match', 'acf-schema-mapper');
        } elseif ($confidence > 60) {
            $reasons[] = __('Good confidence match', 'acf-schema-mapper');
        }
        
        return $reasons;
    }
    
    /**
     * Generate overall recommendations
     * @param array $field_analysis
     * @param array $schema_properties
     * @return array
     */
    private function generate_recommendations($field_analysis, $schema_properties) {
        $recommendations = array(
            'auto_mappable' => array(),
            'review_needed' => array(),
            'missing_fields' => array(),
            'quality_score' => 0
        );
        
        $total_confidence = 0;
        $mapped_count = 0;
        
        foreach ($field_analysis as $field_key => $analysis) {
            if (!empty($analysis['suggestions'])) {
                $top_suggestion = $analysis['suggestions'][0];
                
                if ($top_suggestion['confidence'] > 80) {
                    $recommendations['auto_mappable'][] = array(
                        'field_key' => $field_key,
                        'field_name' => $analysis['field_name'],
                        'property' => $top_suggestion['property'],
                        'confidence' => $top_suggestion['confidence']
                    );
                } elseif ($top_suggestion['confidence'] > 50) {
                    $recommendations['review_needed'][] = array(
                        'field_key' => $field_key,
                        'field_name' => $analysis['field_name'],
                        'suggestions' => array_slice($analysis['suggestions'], 0, 3)
                    );
                }
                
                $total_confidence += $top_suggestion['confidence'];
                $mapped_count++;
            }
        }
        
        // Calculate quality score
        if ($mapped_count > 0) {
            $recommendations['quality_score'] = (int) ($total_confidence / $mapped_count);
        }
        
        // Check for important missing fields
        $recommendations['missing_fields'] = $this->find_missing_important_fields($field_analysis, $schema_properties);
        
        return $recommendations;
    }
    
    /**
     * Find important schema properties that don't have field mappings
     * @param array $field_analysis
     * @param array $schema_properties
     * @return array
     */
    private function find_missing_important_fields($field_analysis, $schema_properties) {
        $important_properties = array(
            'name', 'headline', 'description', 'image', 'url', 'author', 
            'datePublished', 'startDate', 'location', 'price', 'email'
        );
        
        $mapped_properties = array();
        
        foreach ($field_analysis as $analysis) {
            if (!empty($analysis['suggestions'])) {
                $mapped_properties[] = $analysis['suggestions'][0]['property'];
            }
        }
        
        $missing = array();
        
        foreach ($important_properties as $property) {
            if (isset($schema_properties[$property]) && !in_array($property, $mapped_properties)) {
                $missing[] = array(
                    'property' => $property,
                    'label' => $schema_properties[$property]['label'],
                    'description' => $schema_properties[$property]['description']
                );
            }
        }
        
        return $missing;
    }
    
    /**
     * Get field transformation suggestions
     * @param array $field
     * @param string $property_name
     * @param array $property_data
     * @return array
     */
    public function get_transformation_suggestions($field, $property_name, $property_data) {
        $suggestions = array(
            'recommended_transforms' => array(),
            'options' => array()
        );
        
        $field_type = $field['type'];
        $expected_types = $property_data['expected_types'];
        
        switch ($field_type) {
            case 'image':
                if (in_array('ImageObject', $expected_types)) {
                    $suggestions['recommended_transforms'][] = 'image_object';
                    $suggestions['options']['return_format'] = array('url', 'image_object', 'array');
                } else {
                    $suggestions['options']['return_format'] = array('url');
                }
                break;
                
            case 'relationship':
            case 'post_object':
                $suggestions['options']['return_format'] = array('reference', 'embed', 'url', 'basic');
                break;
                
            case 'date_picker':
                if (in_array('DateTime', $expected_types)) {
                    $suggestions['recommended_transforms'][] = 'iso_datetime';
                    $suggestions['options']['format'] = array('c', 'Y-m-d\\TH:i:s', 'Y-m-d');
                } else {
                    $suggestions['options']['format'] = array('Y-m-d', 'c');
                }
                break;
                
            case 'number':
                if ($property_name === 'price') {
                    $suggestions['recommended_transforms'][] = 'currency_format';
                    $suggestions['options']['decimal_places'] = array(2, 0);
                }
                break;
                
            case 'textarea':
            case 'wysiwyg':
                if (strlen($property_data['description']) > 200) {
                    $suggestions['options']['strip_html'] = array(true, false);
                    $suggestions['options']['max_length'] = array(160, 300, 500);
                }
                break;
        }
        
        return $suggestions;
    }
}