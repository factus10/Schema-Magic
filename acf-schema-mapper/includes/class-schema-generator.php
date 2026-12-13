<?php
/**
 * Schema Generator
 * 
 * Generates valid JSON-LD from mapped data
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Generator {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Generator
     */
    private static $instance = null;
    
    /**
     * Schema type factory
     * @var ACF_Schema_Mapper_Schema_Type_Factory
     */
    private $type_factory;
    
    /**
     * Schema renderer
     * @var ACF_Schema_Mapper_Schema_Renderer
     */
    private $renderer;
    
    /**
     * Field mapper
     * @var ACF_Schema_Mapper_Field_Mapper
     */
    private $field_mapper;
    
    /**
     * Cache for generated schemas
     * @var array
     */
    private $schema_cache = array();
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Generator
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
        $this->type_factory = ACF_Schema_Mapper_Schema_Type_Factory::instance();
        $this->renderer = ACF_Schema_Mapper_Schema_Renderer::instance();
        $this->field_mapper = ACF_Schema_Mapper_Field_Mapper::instance();
        
        // Hook into post save to clear cache
        add_action('save_post', array($this, 'clear_post_cache'));
        add_action('acf/save_post', array($this, 'clear_post_cache'));
    }
    
    /**
     * Generate schema for a post
     * @param int $post_id
     * @param array $options
     * @return array|null
     */
    public function generate_schema($post_id, $options = array()) {
        $post = get_post($post_id);
        
        if (!$post || $post->post_status !== 'publish') {
            return null;
        }
        
        // Check cache first
        $cache_key = $this->get_cache_key($post_id, $options);
        if (isset($this->schema_cache[$cache_key])) {
            return $this->schema_cache[$cache_key];
        }
        
        // Get schema mapping for this post type
        $mappings = get_option('acf_schema_mapper_mappings', array());
        
        if (!isset($mappings[$post->post_type])) {
            return null;
        }
        
        $mapping_config = $mappings[$post->post_type];
        $schema_type = $mapping_config['schema_type'];
        $field_mappings = $mapping_config['field_mappings'] ?? array();
        
        // Generate primary schema object
        $primary_schema = $this->generate_primary_schema($post, $schema_type, $field_mappings, $options);
        
        if (!$primary_schema) {
            return null;
        }
        
        // Generate related schemas
        $related_schemas = $this->generate_related_schemas($post, $mapping_config, $options);
        
        // Combine schemas
        $all_schemas = array_merge(array($primary_schema), $related_schemas);
        
        // Render to JSON-LD
        $rendered_schema = $this->renderer->render_schema($all_schemas, array_merge(array(
            'validate' => true,
            'include_context' => true,
            'minify' => !WP_DEBUG
        ), $options));
        
        // Cache the result
        $this->schema_cache[$cache_key] = $rendered_schema;
        
        return $rendered_schema;
    }
    
    /**
     * Generate primary schema object for a post
     * @param WP_Post $post
     * @param string $schema_type
     * @param array $field_mappings
     * @param array $options
     * @return ACF_Schema_Mapper_Schema_Object|null
     */
    private function generate_primary_schema($post, $schema_type, $field_mappings, $options) {
        // Create schema object
        $schema_object = $this->type_factory->create_schema($schema_type);
        
        if (!$schema_object) {
            return null;
        }
        
        // Set @id
        $schema_id = get_permalink($post->ID) . '#schema';
        $schema_object->set_options(array('@id' => $schema_id));
        
        // Map basic post data (avoid properties that will be mapped by ACF fields)
        $mapped_properties = !empty($field_mappings) ? array_column($field_mappings, 'property') : array();
        $basic_data = $this->get_basic_post_data($post, $schema_type, $mapped_properties);
        $schema_object->set_data($basic_data);
        
        // Map ACF fields (these take precedence over basic data)
        if (!empty($field_mappings)) {
            $mapped_data = $this->field_mapper->map_post_fields($post->ID, $schema_type, $field_mappings);
            
            // Merge with ACF data taking precedence
            $current_data = $schema_object->get_data();
            $schema_object->set_data(array_merge($current_data, $mapped_data));
        }
        
        // Apply schema-specific enhancements
        $this->apply_schema_enhancements($schema_object, $post, $options, $mapped_properties);
        
        return $schema_object;
    }
    
    /**
     * Get basic post data mapped to schema properties
     * @param WP_Post $post
     * @param string $schema_type
     * @param array $skip_properties Properties to skip because they'll be mapped by ACF fields
     * @return array
     */
    private function get_basic_post_data($post, $schema_type, $skip_properties = array()) {
        $data = array();
        
        // Common mappings for all schema types (skip if will be mapped by ACF fields)
        if (!in_array('name', $skip_properties)) {
            $data['name'] = $post->post_title;
        }
        if (!in_array('url', $skip_properties)) {
            $data['url'] = get_permalink($post->ID);
        }
        
        if (!in_array('description', $skip_properties)) {
            if (!empty($post->post_excerpt)) {
                $data['description'] = $post->post_excerpt;
            } elseif (!empty($post->post_content)) {
                $data['description'] = wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 25);
            }
        }
        
        // Date mappings (skip if will be mapped by ACF fields)
        if (!in_array('datePublished', $skip_properties)) {
            $data['datePublished'] = get_the_date('c', $post->ID);
        }
        if (!in_array('dateModified', $skip_properties)) {
            $data['dateModified'] = get_the_modified_date('c', $post->ID);
        }
        
        // Schema-specific mappings
        switch ($schema_type) {
            case 'Article':
            case 'BlogPosting':
            case 'NewsArticle':
                if (!in_array('headline', $skip_properties)) {
                    $data['headline'] = $post->post_title;
                }
                // articleBody deliberately omitted: raw post_content (block comments, HTML)
                // doubled page weight and isn't used by search engines; wordCount is kept.
                
                // Author (skip if will be mapped by ACF field)
                if (!in_array('author', $skip_properties)) {
                    $author_id = $post->post_author;
                    $author = get_user_by('id', $author_id);
                    if ($author) {
                        $data['author'] = array(
                            '@type' => 'Person',
                            'name' => $author->display_name,
                            'url' => get_author_posts_url($author_id)
                        );
                    }
                }
                
                // Categories as articleSection
                $categories = get_the_category($post->ID);
                if (!empty($categories)) {
                    $data['articleSection'] = array_map(function($cat) {
                        return $cat->name;
                    }, $categories);
                }
                
                // Tags as keywords
                $tags = get_the_tags($post->ID);
                if (!empty($tags)) {
                    $data['keywords'] = implode(', ', array_map(function($tag) {
                        return $tag->name;
                    }, $tags));
                }
                break;
                
            case 'Organization':
            case 'LocalBusiness':
                // Remove article-specific fields
                unset($data['datePublished'], $data['dateModified']);
                break;
                
            case 'Person':
                // For person posts, name might be in a custom field
                // This will be overridden by field mappings if configured
                break;
                
            case 'Event':
                // Events typically have start/end dates in custom fields. The post date
                // is only a fallback when startDate isn't mapped: an empty mapped date
                // field must not turn into the publish date.
                if (!in_array('startDate', $skip_properties)) {
                    $data['startDate'] = get_the_date('c', $post->ID);
                }
                break;
                
            case 'Product':
                // Products typically have price in custom fields
                // Description is important for products
                if (empty($data['description']) && !empty($post->post_content)) {
                    $data['description'] = wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 50);
                }
                break;
        }
        
        return $data;
    }
    
    /**
     * Generate related schemas (e.g., referenced objects)
     * @param WP_Post $post
     * @param array $mapping_config
     * @param array $options
     * @return array
     */
    private function generate_related_schemas($post, $mapping_config, $options) {
        $related_schemas = array();
        
        // Check if we should generate related schemas
        if (empty($options['include_related']) || $options['include_related'] === false) {
            return $related_schemas;
        }
        
        $field_mappings = $mapping_config['field_mappings'] ?? array();
        
        foreach ($field_mappings as $field_key => $field_mapping) {
            $field_value = get_field($field_key, $post->ID);
            
            if (empty($field_value)) {
                continue;
            }
            
            // Check if this field references other posts that should have their own schemas
            if (in_array($field_mapping['field_type'], array('relationship', 'post_object'))) {
                $related_posts = is_array($field_value) ? $field_value : array($field_value);
                
                foreach ($related_posts as $related_post) {
                    $related_post_obj = is_object($related_post) ? $related_post : get_post($related_post);
                    
                    if (!$related_post_obj) {
                        continue;
                    }
                    
                    // Check if the related post type has schema mapping
                    $mappings = get_option('acf_schema_mapper_mappings', array());
                    
                    if (isset($mappings[$related_post_obj->post_type])) {
                        $related_schema = $this->generate_schema($related_post_obj->ID, array_merge($options, array(
                            'include_related' => false // Prevent infinite recursion
                        )));
                        
                        if ($related_schema) {
                            // Extract schema objects from @graph if present
                            if (isset($related_schema['@graph'])) {
                                $related_schemas = array_merge($related_schemas, $related_schema['@graph']);
                            } else {
                                $related_schemas[] = $related_schema;
                            }
                        }
                    }
                }
            }
        }
        
        return $related_schemas;
    }
    
    /**
     * Apply schema-specific enhancements
     * @param ACF_Schema_Mapper_Schema_Object $schema_object
     * @param WP_Post $post
     * @param array $options
     * @param array $mapped_properties Properties that were mapped by ACF fields (to avoid fallbacks)
     */
    private function apply_schema_enhancements($schema_object, $post, $options, $mapped_properties = array()) {
        $schema_type = $schema_object->get_type();
        $data = $schema_object->get_data();
        
        // Add featured image if not already set
        if (!isset($data['image']) && has_post_thumbnail($post->ID)) {
            $thumbnail_id = get_post_thumbnail_id($post->ID);
            $thumbnail_data = wp_get_attachment_image_src($thumbnail_id, 'full');
            
            if ($thumbnail_data) {
                $data['image'] = array(
                    '@type' => 'ImageObject',
                    'url' => $thumbnail_data[0],
                    'width' => $thumbnail_data[1],
                    'height' => $thumbnail_data[2]
                );
            }
        }
        
        // Schema-specific enhancements
        switch ($schema_type) {
            case 'Article':
            case 'BlogPosting':
            case 'NewsArticle':
                $this->enhance_article_schema($data, $post, $mapped_properties);
                break;
                
            case 'Organization':
            case 'LocalBusiness':
                $this->enhance_organization_schema($data, $post, $mapped_properties);
                break;
                
            case 'Product':
                $this->enhance_product_schema($data, $post, $mapped_properties);
                break;
                
            case 'Event':
                $this->enhance_event_schema($data, $post, $mapped_properties);
                break;
        }
        
        // Apply WordPress-specific enhancements
        $this->apply_wordpress_enhancements($data, $post, $schema_type);
        
        $schema_object->set_data($data);
    }
    
    /**
     * Enhance Article schema
     * @param array &$data
     * @param WP_Post $post
     * @param array $mapped_properties Properties that were mapped by ACF fields
     */
    private function enhance_article_schema(&$data, $post, $mapped_properties = array()) {
        // Add publisher information (only if not already set AND not mapped by ACF field)
        if (!isset($data['publisher']) && !in_array('publisher', $mapped_properties)) {
            $data['publisher'] = array(
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => home_url()
            );
            
            // Add logo if available
            $custom_logo_id = get_theme_mod('custom_logo');
            if ($custom_logo_id) {
                $logo_data = wp_get_attachment_image_src($custom_logo_id, 'full');
                if ($logo_data) {
                    $data['publisher']['logo'] = array(
                        '@type' => 'ImageObject',
                        'url' => $logo_data[0]
                    );
                }
            }
        }
        
        // Add mainEntityOfPage (only if not already set AND not mapped by ACF field)
        if (!isset($data['mainEntityOfPage']) && !in_array('mainEntityOfPage', $mapped_properties)) {
            $data['mainEntityOfPage'] = array(
                '@type' => 'WebPage',
                '@id' => get_permalink($post->ID)
            );
        }
        
        // Word count (only if not already set)
        if (!isset($data['wordCount'])) {
            $word_count = str_word_count(strip_tags($post->post_content));
            if ($word_count > 0) {
                $data['wordCount'] = $word_count;
            }
        }
    }
    
    /**
     * Enhance Organization schema
     * @param array &$data
     * @param WP_Post $post
     * @param array $mapped_properties Properties that were mapped by ACF fields
     */
    private function enhance_organization_schema(&$data, $post, $mapped_properties = array()) {
        // Add founder if author information is available
        $author_id = $post->post_author;
        $author = get_user_by('id', $author_id);
        
        if ($author && !isset($data['founder']) && !in_array('founder', $mapped_properties)) {
            $data['founder'] = array(
                '@type' => 'Person',
                'name' => $author->display_name
            );
        }
    }
    
    /**
     * Enhance Product schema
     * @param array &$data
     * @param WP_Post $post
     * @param array $mapped_properties Properties that were mapped by ACF fields
     */
    private function enhance_product_schema(&$data, $post, $mapped_properties = array()) {
        // Add brand if not set AND not mapped by ACF field
        if (!isset($data['brand']) && !in_array('brand', $mapped_properties)) {
            $data['brand'] = array(
                '@type' => 'Brand',
                'name' => get_bloginfo('name')
            );
        }
        
        // Add category from post categories (only if not mapped by ACF field)
        $categories = get_the_category($post->ID);
        if (!empty($categories) && !isset($data['category']) && !in_array('category', $mapped_properties)) {
            $data['category'] = $categories[0]->name;
        }
    }
    
    /**
     * Enhance Event schema
     * @param array &$data
     * @param WP_Post $post
     * @param array $mapped_properties Properties that were mapped by ACF fields
     */
    private function enhance_event_schema(&$data, $post, $mapped_properties = array()) {
        // Add organizer if not set AND not mapped by ACF field
        if (!isset($data['organizer']) && !in_array('organizer', $mapped_properties)) {
            $data['organizer'] = array(
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => home_url()
            );
        }
        
        // Add eventStatus if not set AND not mapped by ACF field
        if (!isset($data['eventStatus']) && !in_array('eventStatus', $mapped_properties)) {
            $data['eventStatus'] = 'https://schema.org/EventScheduled';
        }
    }
    
    /**
     * Apply WordPress-specific enhancements
     * @param array &$data
     * @param WP_Post $post
     */
    private function apply_wordpress_enhancements(&$data, $post, $schema_type = '') {
        // Only add properties the schema type actually has (Person, Organization and
        // Product have none of these; validators flag them as unknown)
        $properties = $schema_type ? ACF_Schema_Mapper_Schema_Definition_Manager::instance()->get_type_properties($schema_type) : array();
        $supports = function($property) use ($properties) {
            return empty($properties) ? false : isset($properties[$property]);
        };

        // Add comment count if significant
        $comment_count = (int) get_comments_number($post->ID);
        if ($comment_count > 0 && !isset($data['commentCount']) && $supports('commentCount')) {
            $data['commentCount'] = $comment_count;
        }
        
        // Add inLanguage (BCP 47, e.g. en-US)
        if (!isset($data['inLanguage']) && $supports('inLanguage')) {
            $data['inLanguage'] = str_replace('_', '-', get_locale());
        }
        
        // Add isAccessibleForFree (assume true for WordPress posts)
        if (!isset($data['isAccessibleForFree']) && $supports('isAccessibleForFree')) {
            $data['isAccessibleForFree'] = true;
        }
    }
    
    /**
     * Generate schema for multiple posts
     * @param array $post_ids
     * @param array $options
     * @return array
     */
    public function generate_multiple_schemas($post_ids, $options = array()) {
        $schemas = array();
        
        foreach ($post_ids as $post_id) {
            $schema = $this->generate_schema($post_id, $options);
            if ($schema) {
                $schemas[] = $schema;
            }
        }
        
        return $schemas;
    }
    
    /**
     * Generate schema for archive pages
     * @param string $archive_type
     * @param mixed $archive_object
     * @return array|null
     */
    public function generate_archive_schema($archive_type, $archive_object = null) {
        $schema = array(
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage'
        );
        
        switch ($archive_type) {
            case 'category':
                $category = $archive_object ?: get_queried_object();
                if ($category) {
                    $schema['name'] = sprintf(__('Posts in %s', 'acf-schema-mapper'), $category->name);
                    $schema['description'] = $category->description ?: sprintf(__('Archive of posts in the %s category', 'acf-schema-mapper'), $category->name);
                    $schema['url'] = get_category_link($category->term_id);
                }
                break;
                
            case 'tag':
                $tag = $archive_object ?: get_queried_object();
                if ($tag) {
                    $schema['name'] = sprintf(__('Posts tagged %s', 'acf-schema-mapper'), $tag->name);
                    $schema['description'] = $tag->description ?: sprintf(__('Archive of posts tagged with %s', 'acf-schema-mapper'), $tag->name);
                    $schema['url'] = get_tag_link($tag->term_id);
                }
                break;
                
            case 'author':
                $author = $archive_object ?: get_queried_object();
                if ($author) {
                    $schema['@type'] = 'ProfilePage';
                    $schema['name'] = sprintf(__('Posts by %s', 'acf-schema-mapper'), $author->display_name);
                    $schema['description'] = sprintf(__('Archive of posts written by %s', 'acf-schema-mapper'), $author->display_name);
                    $schema['url'] = get_author_posts_url($author->ID);
                    
                    $schema['mainEntity'] = array(
                        '@type' => 'Person',
                        'name' => $author->display_name,
                        'url' => get_author_posts_url($author->ID)
                    );
                }
                break;
                
            case 'date':
                $year = get_query_var('year');
                $month = get_query_var('monthnum');
                $day = get_query_var('day');
                
                if ($day) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $schema['name'] = sprintf(__('Posts from %s', 'acf-schema-mapper'), date('F j, Y', strtotime($date)));
                } elseif ($month) {
                    $date = sprintf('%04d-%02d', $year, $month);
                    $schema['name'] = sprintf(__('Posts from %s', 'acf-schema-mapper'), date('F Y', strtotime($date . '-01')));
                } else {
                    $schema['name'] = sprintf(__('Posts from %d', 'acf-schema-mapper'), $year);
                }
                
                $schema['url'] = get_year_link($year) . ($month ? sprintf('%02d/', $month) : '') . ($day ? sprintf('%02d/', $day) : '');
                break;
        }
        
        return $schema;
    }
    
    /**
     * Get cache key for a post schema
     * @param int $post_id
     * @param array $options
     * @return string
     */
    private function get_cache_key($post_id, $options) {
        $post = get_post($post_id);
        $modified_time = $post ? $post->post_modified : '';
        
        return 'schema_' . $post_id . '_' . md5($modified_time . serialize($options));
    }
    
    /**
     * Clear cache for a specific post
     * @param int $post_id
     */
    public function clear_post_cache($post_id) {
        foreach ($this->schema_cache as $key => $value) {
            if (strpos($key, 'schema_' . $post_id . '_') === 0) {
                unset($this->schema_cache[$key]);
            }
        }
    }
    
    /**
     * Clear all cache
     */
    public function clear_all_cache() {
        $this->schema_cache = array();
    }
    
    /**
     * Validate generated schema
     * @param array $schema
     * @return array
     */
    public function validate_schema($schema) {
        return $this->renderer->validate_for_google($schema);
    }
    
    /**
     * Get schema preview for admin
     * @param int $post_id
     * @param string $schema_type
     * @param array $field_mappings
     * @return array|null
     */
    public function get_schema_preview($post_id, $schema_type, $field_mappings) {
        $post = get_post($post_id);
        
        if (!$post) {
            return null;
        }
        
        // Generate preview schema
        $schema_object = $this->generate_primary_schema($post, $schema_type, $field_mappings, array());
        
        if (!$schema_object) {
            return null;
        }
        
        // Render to array
        $rendered = $this->renderer->render_schema($schema_object, array(
            'validate' => true,
            'include_context' => true,
            'minify' => false
        ));
        
        // Add validation results
        $validation = $this->validate_schema($rendered);
        
        return array(
            'schema' => $rendered,
            'validation' => $validation,
            'json' => wp_json_encode($rendered, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }
}