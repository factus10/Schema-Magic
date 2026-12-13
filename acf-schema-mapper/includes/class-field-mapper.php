<?php
/**
 * Field Mapper Core
 * 
 * Maps ACF fields to schema.org properties dynamically
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Field_Mapper {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Field_Mapper
     */
    private static $instance = null;
    
    /**
     * Schema definition manager
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private $definition_manager;
    
    /**
     * Schema suggester
     * @var ACF_Schema_Mapper_Schema_Suggester
     */
    private $suggester;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Field_Mapper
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
        $this->suggester = ACF_Schema_Mapper_Schema_Suggester::instance();
    }
    
    /**
     * Map ACF fields to schema properties for a post
     * @param int $post_id
     * @param string $schema_type
     * @param array $field_mappings
     * @return array
     */
    public function map_post_fields($post_id, $schema_type, $field_mappings) {
        $mapped_data = array();
        
        foreach ($field_mappings as $field_key => $mapping_config) {
            $field_value = $this->get_field_value($field_key, $mapping_config['field_type'] ?? '', $post_id);
            $use_fallback = false;
            
            // Check if primary field is empty and fallback is available
            if (($field_value === false || $field_value === null || $field_value === '' || $field_value === array()) &&
                !empty($mapping_config['fallback_field'])) {
                $fallback_type = $this->get_acf_field_type($mapping_config['fallback_field'], $post_id);
                $field_value = $this->get_field_value($mapping_config['fallback_field'], $fallback_type, $post_id);
                $use_fallback = true;
            }
            
            if ($field_value !== false && $field_value !== null && $field_value !== '') {
                $transform_config = $mapping_config;

                if ($use_fallback) {
                    // Transform the fallback with its own field type (e.g. a text name list
                    // standing in for a people taxonomy), not the primary field's type
                    if (!empty($fallback_type)) {
                        $transform_config['field_type'] = $fallback_type;
                    }
                    if (!empty($mapping_config['fallback_transform'])) {
                        $transform_config = array_merge($transform_config, $mapping_config['fallback_transform']);
                    }
                }
                
                $mapped_value = $this->transform_field_value(
                    $field_value,
                    $transform_config,
                    $post_id
                );
                
                if ($mapped_value !== null) {
                    $property = $mapping_config['property'];
                    
                    // Handle nested properties (e.g., 'offers.price')
                    if (strpos($property, '.') !== false) {
                        $this->set_nested_property($mapped_data, $property, $mapped_value);
                    } else {
                        $mapped_data[$property] = $mapped_value;
                    }
                }
            }
        }
        
        return $mapped_data;
    }
    
    /**
     * Get a field value. Date fields are read unformatted (Ymd / Y-m-d H:i:s)
     * so they don't depend on the field's display format (ACF's default d/m/Y
     * isn't parseable by strtotime).
     * @param string $field_key
     * @param string $field_type
     * @param int $post_id
     * @return mixed
     */
    private function get_field_value($field_key, $field_type, $post_id) {
        $raw = in_array($field_type, array('date_picker', 'date_time_picker', 'datetime_picker', 'time_picker'), true);
        return get_field($field_key, $post_id, !$raw);
    }

    /**
     * Look up an ACF field's type by key or name.
     * @param string $field_key
     * @param int $post_id
     * @return string
     */
    private function get_acf_field_type($field_key, $post_id) {
        if (!function_exists('get_field_object')) {
            return '';
        }
        $field = get_field_object($field_key, $post_id, false, false);
        return (is_array($field) && !empty($field['type'])) ? $field['type'] : '';
    }

    /**
     * Normalize transform options. The admin UI saves {type, options: {...}};
     * the transformers read options (return_format, format...) at the top level.
     * @param mixed $transform
     * @return array
     */
    private function normalize_transform_options($transform) {
        if (!is_array($transform)) {
            return array();
        }
        if (isset($transform['options']) && is_array($transform['options'])) {
            $options = $transform['options'];
            unset($transform['options']);
            $transform = array_merge($transform, $options);
        }
        return $transform;
    }

    /**
     * Parse a date value into a DateTimeImmutable in the site's timezone.
     * @param mixed $value
     * @return DateTimeImmutable|null
     */
    private function parse_date($value) {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if ($value instanceof DateTime) {
            return DateTimeImmutable::createFromMutable($value); // PHP 7.4-safe
        }
        if (!is_scalar($value) || $value === '' || $value === false) {
            return null;
        }

        $tz = wp_timezone();
        $value = (string) $value;

        // ACF date_picker raw value
        if (preg_match('/^\d{8}$/', $value)) {
            $date = DateTimeImmutable::createFromFormat('!Ymd', $value, $tz);
            return $date ?: null;
        }

        // Unix timestamp
        if (ctype_digit($value)) {
            return (new DateTimeImmutable('@' . $value))->setTimezone($tz);
        }

        try {
            return new DateTimeImmutable($value, $tz);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Turn a text publication date into an ISO 8601 partial date, keeping only
     * the precision it actually has: "1982" -> "1982", "October 1986" -> "1986-10",
     * "May/June 1986" or "September & October 1984" -> first month of the range.
     * @param mixed $value
     * @return string|null Null when the value isn't a year or month-year text.
     */
    private function normalize_partial_date($value) {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (preg_match('/^\d{4}$/', $value)) {
            return $value;
        }
        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            return $value;
        }

        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
        if (preg_match('/^(' . $months . ')\.?(?:\s*(?:[-\/&]|and)\s*(?:' . $months . ')\.?)?,?\s+(\d{4})$/i', $value, $m)) {
            $month = date_parse($m[1] . ' 1 2000')['month'];
            if ($month) {
                return sprintf('%04d-%02d', $m[2], $month);
            }
        }

        return null;
    }

    /**
     * Whether a value is a date with no time part (Ymd or Y-m-d).
     * @param mixed $value
     * @return bool
     */
    private function is_date_only($value) {
        return is_string($value) && preg_match('/^\d{4}-?\d{2}-?\d{2}$/', $value);
    }

    /**
     * Transform ACF field value to schema.org format
     * @param mixed $value
     * @param array $mapping_config
     * @param int $post_id
     * @return mixed
     */
    public function transform_field_value($value, $mapping_config, $post_id = null) {
        $field_type = $mapping_config['field_type'] ?? '';
        $property = $mapping_config['property'] ?? '';
        $transform_options = $this->normalize_transform_options($mapping_config['transform'] ?? array());
        
        // Apply field type transformations
        if ($field_type === 'taxonomy' && in_array($property, array('author', 'creator', 'contributor', 'editor'), true)) {
            // People taxonomies (e.g. indiv) become Person objects, not bare name strings
            $transformed_value = $this->transform_taxonomy_people($value);
        } elseif (in_array($field_type, array('text', 'textarea'), true) && in_array($property, array('author', 'creator', 'contributor', 'editor'), true) && is_string($value)) {
            // Printed name list ("A Smith; B Jones"), e.g. the fallback when the people field is empty
            $transformed_value = $this->transform_text_people($value);
        } else {
            $transformed_value = $this->transform_by_field_type($value, $field_type, $transform_options, $post_id);
        }
        
        // Apply property-specific transformations
        $transformed_value = $this->transform_by_property($transformed_value, $property, $transform_options);
        
        // Custom transformations come from code, never from saved settings
        // (a stored callback name would let a settings edit call any PHP function)
        $transformed_value = apply_filters('acf_schema_mapper_transform_value', $transformed_value, $mapping_config, $post_id);
        
        return $transformed_value;
    }
    
    /**
     * Transform value based on ACF field type
     * @param mixed $value
     * @param string $field_type
     * @param array $options
     * @param int $post_id
     * @return mixed
     */
    private function transform_by_field_type($value, $field_type, $options, $post_id) {
        switch ($field_type) {
            case 'text':
            case 'textarea':
            case 'wysiwyg':
                return $this->transform_text_field($value, $options);
                
            case 'email':
                return $this->transform_email_field($value);
                
            case 'url':
                return $this->transform_url_field($value);
                
            case 'number':
                return $this->transform_number_field($value, $options);
                
            case 'date_picker':
                return $this->transform_date_field($value, $options);
                
            case 'time_picker':
                return $this->transform_time_field($value);
                
            case 'datetime_picker':
            case 'date_time_picker':
                return $this->transform_datetime_field($value);
                
            case 'image':
                return $this->transform_image_field($value, $options);
                
            case 'gallery':
                return $this->transform_gallery_field($value, $options);
                
            case 'file':
                return $this->transform_file_field($value);
                
            case 'select':
            case 'radio':
                return $this->transform_choice_field($value, $options);
                
            case 'checkbox':
                return $this->transform_checkbox_field($value, $options);
                
            case 'true_false':
                return $this->transform_boolean_field($value);
                
            case 'relationship':
            case 'post_object':
                return $this->transform_relationship_field($value, $options, $post_id);
                
            case 'taxonomy':
                return $this->transform_taxonomy_field($value, $options);
                
            case 'user':
                return $this->transform_user_field($value, $options);
                
            case 'repeater':
                return $this->transform_repeater_field($value, $options, $post_id);
                
            case 'group':
                return $this->transform_group_field($value, $options, $post_id);
                
            case 'flexible_content':
                return $this->transform_flexible_content_field($value, $options, $post_id);
                
            default:
                return $value;
        }
    }
    
    /**
     * Transform text field
     * @param mixed $value
     * @param array $options
     * @return string
     */
    private function transform_text_field($value, $options) {
        if (!is_string($value)) {
            return (string) $value;
        }
        
        // Strip HTML if needed
        if (!empty($options['strip_html'])) {
            $value = wp_strip_all_tags($value);
        }
        
        // Trim whitespace
        $value = trim($value);
        
        // Limit length if specified
        if (!empty($options['max_length']) && strlen($value) > $options['max_length']) {
            $value = wp_trim_words($value, $options['max_length'], '...');
        }
        
        return $value;
    }
    
    /**
     * Transform email field
     * @param mixed $value
     * @return string|null
     */
    private function transform_email_field($value) {
        $email = sanitize_email($value);
        return is_email($email) ? $email : null;
    }
    
    /**
     * Transform URL field
     * @param mixed $value
     * @return string|null
     */
    private function transform_url_field($value) {
        $url = esc_url_raw($value);
        
        // Add protocol if missing
        if (!empty($url) && !preg_match('/^https?:\/\//', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
    
    /**
     * Transform number field
     * @param mixed $value
     * @param array $options
     * @return int|float|null
     */
    private function transform_number_field($value, $options) {
        if (!is_numeric($value)) {
            return null;
        }
        
        $number = (float) $value;
        
        // Format as integer if it's a whole number and no decimal places specified
        if (!isset($options['decimal_places']) && $number == (int) $number) {
            return (int) $number;
        }
        
        // Format decimal places if specified
        if (isset($options['decimal_places'])) {
            return round($number, $options['decimal_places']);
        }
        
        return $number;
    }
    
    /**
     * Transform date field
     * @param mixed $value
     * @param array $options
     * @return string|null
     */
    private function transform_date_field($value, $options) {
        $date = $this->parse_date($value);
        if (!$date) {
            return null;
        }
        
        $format = $options['format'] ?? 'Y-m-d';
        return $date->format($format);
    }
    
    /**
     * Transform time field
     * @param mixed $value
     * @return string|null
     */
    private function transform_time_field($value) {
        if (empty($value)) {
            return null;
        }
        
        // Ensure HH:MM format
        if (preg_match('/^(\d{1,2}):(\d{2})/', $value, $matches)) {
            return sprintf('%02d:%02d', $matches[1], $matches[2]);
        }
        
        return null;
    }
    
    /**
     * Transform datetime field
     * @param mixed $value
     * @return string|null
     */
    private function transform_datetime_field($value) {
        $date = $this->parse_date($value);
        
        return $date ? $date->format('c') : null; // ISO 8601 with the site's offset
    }
    
    /**
     * Transform image field
     * @param mixed $value
     * @param array $options
     * @return array|string|null
     */
    private function transform_image_field($value, $options) {
        if (empty($value)) {
            return null;
        }
        
        $image_data = null;
        
        // Handle different ACF image return formats
        if (is_array($value)) {
            // Array format (with image data)
            $image_data = $value;
        } elseif (is_numeric($value)) {
            // ID format
            $image_data = wp_get_attachment_image_src($value, 'full');
            if ($image_data) {
                $attachment = get_post($value);
                $image_data = array(
                    'url' => $image_data[0],
                    'width' => $image_data[1],
                    'height' => $image_data[2],
                    'alt' => get_post_meta($value, '_wp_attachment_image_alt', true),
                    'title' => $attachment ? $attachment->post_title : '',
                    'description' => $attachment ? $attachment->post_content : ''
                );
            }
        } elseif (is_string($value)) {
            // URL format
            return $value;
        }
        
        if (!$image_data) {
            return null;
        }
        
        // Return format based on options
        $return_format = $options['return_format'] ?? 'url';
        
        switch ($return_format) {
            case 'url':
                return $image_data['url'] ?? $value;
                
            case 'image_object':
                return array(
                    '@type' => 'ImageObject',
                    'url' => $image_data['url'],
                    'width' => $image_data['width'] ?? null,
                    'height' => $image_data['height'] ?? null,
                    'name' => $image_data['title'] ?? null,
                    'alternateName' => $image_data['alt'] ?? null,
                    'description' => $image_data['description'] ?? null
                );
                
            default:
                return $image_data;
        }
    }
    
    /**
     * Transform gallery field
     * @param mixed $value
     * @param array $options
     * @return array|null
     */
    private function transform_gallery_field($value, $options) {
        if (empty($value) || !is_array($value)) {
            return null;
        }
        
        $images = array();
        
        foreach ($value as $image) {
            $transformed_image = $this->transform_image_field($image, $options);
            if ($transformed_image) {
                $images[] = $transformed_image;
            }
        }
        
        return !empty($images) ? $images : null;
    }
    
    /**
     * Transform file field
     * @param mixed $value
     * @return array|string|null
     */
    private function transform_file_field($value) {
        if (empty($value)) {
            return null;
        }
        
        if (is_array($value) && isset($value['url'])) {
            return array(
                '@type' => 'MediaObject',
                'contentUrl' => $value['url'],
                'name' => $value['title'] ?? null,
                'encodingFormat' => $value['mime_type'] ?? null
            );
        }
        
        return is_string($value) ? $value : null;
    }
    
    /**
     * Transform choice field (select/radio)
     * @param mixed $value
     * @param array $options
     * @return mixed
     */
    private function transform_choice_field($value, $options) {
        // Handle choice field mappings
        if (!empty($options['value_mapping']) && isset($options['value_mapping'][$value])) {
            return $options['value_mapping'][$value];
        }
        
        return $value;
    }
    
    /**
     * Transform checkbox field
     * @param mixed $value
     * @param array $options
     * @return array|string|null
     */
    private function transform_checkbox_field($value, $options) {
        if (empty($value)) {
            return null;
        }
        
        if (is_array($value)) {
            // Multiple checkboxes
            if (!empty($options['value_mapping'])) {
                $mapped_values = array();
                foreach ($value as $item) {
                    if (isset($options['value_mapping'][$item])) {
                        $mapped_values[] = $options['value_mapping'][$item];
                    } else {
                        $mapped_values[] = $item;
                    }
                }
                return $mapped_values;
            }
            
            return $value;
        }
        
        return $this->transform_choice_field($value, $options);
    }
    
    /**
     * Transform boolean field
     * @param mixed $value
     * @return bool
     */
    private function transform_boolean_field($value) {
        return (bool) $value;
    }
    
    /**
     * Transform relationship field
     * @param mixed $value
     * @param array $options
     * @param int $post_id
     * @return array|null
     */
    private function transform_relationship_field($value, $options, $post_id) {
        if (empty($value)) {
            return null;
        }
        
        $posts = is_array($value) ? $value : array($value);
        $transformed = array();
        
        foreach ($posts as $post) {
            $post_obj = is_object($post) ? $post : get_post($post);
            
            if (!$post_obj) {
                continue;
            }
            
            $related_data = $this->transform_related_post($post_obj, $options);
            if ($related_data) {
                $transformed[] = $related_data;
            }
        }
        
        if (empty($transformed)) {
            return null;
        }
        
        return count($transformed) === 1 ? $transformed[0] : $transformed;
    }
    
    /**
     * Transform related post to schema object
     * @param WP_Post $post
     * @param array $options
     * @return array|null
     */
    private function transform_related_post($post, $options) {
        $return_format = $options['return_format'] ?? 'reference';
        
        switch ($return_format) {
            case 'reference':
                return array('@id' => get_permalink($post->ID) . '#schema');
                
            case 'embed':
                // Get schema mapping for this post type if it exists
                $mappings = get_option('acf_schema_mapper_mappings', array());
                
                if (isset($mappings[$post->post_type])) {
                    $mapping = $mappings[$post->post_type];
                    $schema_type = $mapping['schema_type'];
                    
                    // Generate basic schema object
                    return array(
                        '@type' => $schema_type,
                        '@id' => get_permalink($post->ID) . '#schema',
                        'name' => $post->post_title,
                        'url' => get_permalink($post->ID)
                    );
                }
                
                // Fallback to basic object
                return array(
                    '@type' => 'Thing',
                    'name' => $post->post_title,
                    'url' => get_permalink($post->ID)
                );
                
            case 'url':
                return get_permalink($post->ID);
                
            default:
                return array(
                    'name' => $post->post_title,
                    'url' => get_permalink($post->ID)
                );
        }
    }
    
    /**
     * Transform a people taxonomy (e.g. indiv) into Person objects
     * @param mixed $value Term IDs or WP_Term objects
     * @return array|null
     */
    private function transform_taxonomy_people($value) {
        if (empty($value)) {
            return null;
        }

        $people = array();
        foreach ((is_array($value) ? $value : array($value)) as $term) {
            $term_obj = is_object($term) ? $term : get_term($term);
            if (!$term_obj || is_wp_error($term_obj)) {
                continue;
            }
            $person = array('@type' => 'Person', 'name' => $term_obj->name);
            $link = get_term_link($term_obj);
            if (!is_wp_error($link)) {
                $person['url'] = $link;
            }
            $people[] = $person;
        }

        if (empty($people)) {
            return null;
        }

        return count($people) === 1 ? $people[0] : $people;
    }

    /**
     * Transform a printed name list ("A Smith; B Jones", "A Smith, B Jones and C Lee")
     * into Person objects. Commas split only when every piece looks like a full name,
     * so "Smith, John" stays one person.
     * @param string $value
     * @return array|null
     */
    private function transform_text_people($value) {
        $text = html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $names = array();
        foreach (preg_split('/\s*(?:;|&|\band\b)\s*/i', $text) as $chunk) {
            $parts = array_map('trim', explode(',', $chunk));
            $all_full_names = count($parts) > 1;
            foreach ($parts as $part) {
                if (count(preg_split('/\s+/', $part, -1, PREG_SPLIT_NO_EMPTY)) < 2) {
                    $all_full_names = false;
                    break;
                }
            }
            $names = array_merge($names, $all_full_names ? $parts : array($chunk));
        }
        $people = array();
        foreach ($names as $name) {
            $name = trim($name);
            if ($name !== '') {
                $people[] = array('@type' => 'Person', 'name' => $name);
            }
        }

        if (empty($people)) {
            return null;
        }

        return count($people) === 1 ? $people[0] : $people;
    }

    /**
     * Transform taxonomy field
     * @param mixed $value
     * @param array $options
     * @return array|string|null
     */
    private function transform_taxonomy_field($value, $options) {
        if (empty($value)) {
            return null;
        }
        
        $terms = is_array($value) ? $value : array($value);
        $transformed = array();
        
        foreach ($terms as $term) {
            $term_obj = is_object($term) ? $term : get_term($term);
            
            if (!$term_obj || is_wp_error($term_obj)) {
                continue;
            }
            
            $return_format = $options['return_format'] ?? 'name';
            
            switch ($return_format) {
                case 'name':
                    $transformed[] = $term_obj->name;
                    break;
                case 'url':
                    $transformed[] = get_term_link($term_obj);
                    break;
                case '@id':
                    $transformed[] = get_term_link($term_obj) . '#term';
                    break;
                case 'object':
                    $transformed[] = array(
                        '@type' => 'Thing',
                        '@id' => get_term_link($term_obj) . '#term',
                        'name' => $term_obj->name,
                        'url' => get_term_link($term_obj),
                        'description' => $term_obj->description
                    );
                    break;
            }
        }
        
        if (empty($transformed)) {
            return null;
        }
        
        return count($transformed) === 1 ? $transformed[0] : $transformed;
    }
    
    /**
     * Transform user field
     * @param mixed $value
     * @param array $options
     * @return array|null
     */
    private function transform_user_field($value, $options) {
        if (empty($value)) {
            return null;
        }
        
        $users = is_array($value) ? $value : array($value);
        $transformed = array();
        
        foreach ($users as $user) {
            $user_obj = is_object($user) ? $user : get_user_by('id', $user);
            
            if (!$user_obj) {
                continue;
            }
            
            $person_data = array(
                '@type' => 'Person',
                'name' => $user_obj->display_name,
                // user_email deliberately omitted: this output is public
                'url' => $user_obj->user_url ?: null
            );
            
            // Remove empty values
            $person_data = array_filter($person_data, function($val) {
                return $val !== null && $val !== '';
            });
            
            $transformed[] = $person_data;
        }
        
        if (empty($transformed)) {
            return null;
        }
        
        return count($transformed) === 1 ? $transformed[0] : $transformed;
    }
    
    /**
     * Transform repeater field
     * @param mixed $value
     * @param array $options
     * @param int $post_id
     * @return array|null
     */
    private function transform_repeater_field($value, $options, $post_id) {
        if (empty($value) || !is_array($value)) {
            return null;
        }
        
        $transformed = array();
        
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            
            $transformed_row = array();
            
            foreach ($row as $sub_field_name => $sub_field_value) {
                // Apply sub-field transformations if configured
                if (isset($options['sub_fields'][$sub_field_name])) {
                    $sub_mapping = $options['sub_fields'][$sub_field_name];
                    $transformed_value = $this->transform_field_value($sub_field_value, $sub_mapping, $post_id);
                    
                    if ($transformed_value !== null) {
                        $property = $sub_mapping['property'] ?? $sub_field_name;
                        $transformed_row[$property] = $transformed_value;
                    }
                } else {
                    $transformed_row[$sub_field_name] = $sub_field_value;
                }
            }
            
            if (!empty($transformed_row)) {
                // Add @type if specified
                if (!empty($options['item_type'])) {
                    $transformed_row['@type'] = $options['item_type'];
                }
                
                $transformed[] = $transformed_row;
            }
        }
        
        return !empty($transformed) ? $transformed : null;
    }
    
    /**
     * Transform group field
     * @param mixed $value
     * @param array $options
     * @param int $post_id
     * @return array|null
     */
    private function transform_group_field($value, $options, $post_id) {
        if (empty($value) || !is_array($value)) {
            return null;
        }
        
        $transformed = array();
        
        foreach ($value as $sub_field_name => $sub_field_value) {
            if (isset($options['sub_fields'][$sub_field_name])) {
                $sub_mapping = $options['sub_fields'][$sub_field_name];
                $transformed_value = $this->transform_field_value($sub_field_value, $sub_mapping, $post_id);
                
                if ($transformed_value !== null) {
                    $property = $sub_mapping['property'] ?? $sub_field_name;
                    $transformed[$property] = $transformed_value;
                }
            } else {
                $transformed[$sub_field_name] = $sub_field_value;
            }
        }
        
        if (!empty($transformed) && !empty($options['group_type'])) {
            $transformed['@type'] = $options['group_type'];
        }
        
        return !empty($transformed) ? $transformed : null;
    }
    
    /**
     * Transform flexible content field
     * @param mixed $value
     * @param array $options
     * @param int $post_id
     * @return array|null
     */
    private function transform_flexible_content_field($value, $options, $post_id) {
        if (empty($value) || !is_array($value)) {
            return null;
        }
        
        $transformed = array();
        
        foreach ($value as $layout) {
            if (!isset($layout['acf_fc_layout'])) {
                continue;
            }
            
            $layout_name = $layout['acf_fc_layout'];
            
            if (!isset($options['layouts'][$layout_name])) {
                continue;
            }
            
            $layout_config = $options['layouts'][$layout_name];
            $layout_data = array();
            
            foreach ($layout as $field_name => $field_value) {
                if ($field_name === 'acf_fc_layout') {
                    continue;
                }
                
                if (isset($layout_config['fields'][$field_name])) {
                    $field_mapping = $layout_config['fields'][$field_name];
                    $transformed_value = $this->transform_field_value($field_value, $field_mapping, $post_id);
                    
                    if ($transformed_value !== null) {
                        $property = $field_mapping['property'] ?? $field_name;
                        $layout_data[$property] = $transformed_value;
                    }
                }
            }
            
            if (!empty($layout_data)) {
                if (!empty($layout_config['type'])) {
                    $layout_data['@type'] = $layout_config['type'];
                }
                
                $transformed[] = $layout_data;
            }
        }
        
        return !empty($transformed) ? $transformed : null;
    }
    
    /**
     * Transform value based on schema property requirements
     * @param mixed $value
     * @param string $property
     * @param array $options
     * @return mixed
     */
    private function transform_by_property($value, $property, $options) {
        switch ($property) {
            case 'url':
            case 'sameAs':
                if (is_array($value)) {
                    // Multiple URLs (sameAs) or an already-built object: clean each string
                    if ($this->is_list($value)) {
                        $urls = array_values(array_filter(array_map(function($item) {
                            return is_string($item) ? $this->transform_url_field($item) : $item;
                        }, $value)));
                        return !empty($urls) ? $urls : null;
                    }
                    return $value;
                }
                return is_string($value) ? $this->transform_url_field($value) : $value;
                
            case 'email':
                return is_string($value) ? $this->transform_email_field($value) : $value;
                
            case 'price':
                if (is_numeric($value)) {
                    return number_format((float) $value, 2, '.', '');
                }
                break;
                
            case 'telephone':
                if (is_string($value)) {
                    // Clean up phone number
                    return preg_replace('/[^\d\+\-\(\)\s]/', '', $value);
                }
                break;
                
            case 'datePublished':
            case 'dateModified':
            case 'startDate':
            case 'endDate':
                $partial = $this->normalize_partial_date($value);
                if ($partial !== null) {
                    return $partial;
                }
                if ($this->is_date_only($value)) {
                    // Keep date-only values as dates rather than inventing midnight
                    return $this->transform_date_field($value, array('format' => 'Y-m-d'));
                }
                return $this->transform_date_field($value, array('format' => $options['format'] ?? 'c'));
                
            case 'keywords':
                if (is_array($value)) {
                    return implode(', ', $value);
                }
                break;
        }
        
        return $value;
    }
    
    /**
     * Whether an array is a sequential list.
     * @param array $value
     * @return bool
     */
    private function is_list($value) {
        return array_keys($value) === range(0, count($value) - 1);
    }

    /**
     * Set nested property value
     * @param array &$data
     * @param string $property
     * @param mixed $value
     */
    private function set_nested_property(&$data, $property, $value) {
        $parts = explode('.', $property);
        $current = &$data;
        
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $part = $parts[$i];
            
            if (!isset($current[$part])) {
                $current[$part] = array();
            }
            
            $current = &$current[$part];
        }
        
        $current[end($parts)] = $value;
    }
    
    /**
     * Get suggested mappings for ACF fields
     * @param string $post_type
     * @param string $schema_type
     * @return array
     */
    public function get_suggested_mappings($post_type, $schema_type) {
        $cpt_discoverer = ACF_Schema_Mapper_CPT_Discoverer::instance();
        $cpt_data = $cpt_discoverer->analyze_cpt($post_type);
        
        if (!$cpt_data || empty($cpt_data['field_groups'])) {
            return array();
        }
        
        $suggestions = array();
        
        foreach ($cpt_data['field_groups'] as $group) {
            foreach ($group['fields'] as $field) {
                $field_suggestions = $this->suggester->suggest_property_mapping($schema_type, $field);
                
                if (!empty($field_suggestions)) {
                    $suggestions[$field['key']] = array(
                        'field' => $field,
                        'suggestions' => $field_suggestions
                    );
                }
            }
        }
        
        return $suggestions;
    }
}