<?php
/**
 * CPT Discovery System
 * 
 * Automatically discovers and analyzes custom post types
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_CPT_Discoverer {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_CPT_Discoverer
     */
    private static $instance = null;
    
    /**
     * Built-in post types to exclude by default
     * @var array
     */
    private $excluded_builtin_types = array(
        'post', 'page', 'attachment', 'revision', 'nav_menu_item',
        'custom_css', 'customize_changeset', 'oembed_cache', 'user_request',
        'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles',
        'wp_navigation'
    );
    
    /**
     * Cache key for discovered CPTs
     * @var string
     */
    private $cache_key = 'acf_schema_mapper_discovered_cpts';
    
    /**
     * Cache duration (1 hour - CPTs don't change often but can during development)
     * @var int
     */
    private $cache_duration = HOUR_IN_SECONDS;
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_CPT_Discoverer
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
        // Clear cache when post types are registered
        add_action('init', array($this, 'maybe_clear_cache'), 999);
    }
    
    /**
     * Get all discoverable custom post types
     * @param bool $force_refresh Force cache refresh
     * @return array
     */
    public function discover_cpts($force_refresh = false) {
        if (!$force_refresh) {
            $cached_cpts = get_transient($this->cache_key);
            if (false !== $cached_cpts) {
                return $cached_cpts;
            }
        }
        
        $all_post_types = get_post_types(array(), 'objects');
        $discovered_cpts = array();
        
        foreach ($all_post_types as $post_type_name => $post_type) {
            // Skip excluded built-in types
            if (in_array($post_type_name, $this->excluded_builtin_types)) {
                continue;
            }
            
            // Skip non-public types unless they have show_ui enabled
            if (!$post_type->public && !$post_type->show_ui) {
                continue;
            }
            
            $cpt_data = $this->analyze_cpt($post_type_name, $post_type);
            if ($cpt_data) {
                $discovered_cpts[$post_type_name] = $cpt_data;
            }
        }
        
        // Cache the results
        set_transient($this->cache_key, $discovered_cpts, $this->cache_duration);
        
        return $discovered_cpts;
    }
    
    /**
     * Analyze a specific custom post type
     * @param string $post_type_name
     * @param WP_Post_Type $post_type
     * @return array|null
     */
    public function analyze_cpt($post_type_name, $post_type = null) {
        if (!$post_type) {
            $post_type = get_post_type_object($post_type_name);
        }
        
        if (!$post_type) {
            return null;
        }
        
        // Get ACF field groups for this CPT
        $field_groups = $this->get_acf_field_groups($post_type_name);
        
        // Get taxonomies
        $taxonomies = $this->get_cpt_taxonomies($post_type_name);
        
        // Get sample posts for content analysis
        $sample_posts = $this->get_sample_posts($post_type_name, 5);
        
        // Analyze content patterns
        $content_analysis = $this->analyze_content_patterns($sample_posts);
        
        return array(
            'name' => $post_type_name,
            'label' => $post_type->label,
            'labels' => (array) $post_type->labels,
            'description' => $post_type->description,
            'public' => $post_type->public,
            'hierarchical' => $post_type->hierarchical,
            'supports' => $post_type->supports,
            'taxonomies' => $taxonomies,
            'field_groups' => $field_groups,
            'sample_posts' => $sample_posts,
            'content_analysis' => $content_analysis,
            'post_count' => wp_count_posts($post_type_name)->publish,
            'analysis_keywords' => $this->extract_analysis_keywords($post_type, $field_groups, $taxonomies, $content_analysis)
        );
    }
    
    /**
     * Get ACF field groups associated with a CPT
     * @param string $post_type
     * @return array
     */
    private function get_acf_field_groups($post_type) {
        if (!function_exists('acf_get_field_groups')) {
            return array();
        }
        
        $field_groups = acf_get_field_groups(array(
            'post_type' => $post_type
        ));
        
        $groups_data = array();
        
        foreach ($field_groups as $group) {
            $fields = acf_get_fields($group['key']);
            
            $group_data = array(
                'key' => $group['key'],
                'title' => $group['title'],
                'fields' => array()
            );
            
            if ($fields) {
                foreach ($fields as $field) {
                    $group_data['fields'][] = array(
                        'key' => $field['key'],
                        'name' => $field['name'],
                        'label' => $field['label'],
                        'type' => $field['type'],
                        'required' => !empty($field['required']),
                        'instructions' => isset($field['instructions']) ? $field['instructions'] : ''
                    );
                }
            }
            
            $groups_data[] = $group_data;
        }
        
        return $groups_data;
    }
    
    /**
     * Get taxonomies associated with a CPT
     * @param string $post_type
     * @return array
     */
    private function get_cpt_taxonomies($post_type) {
        $taxonomies = get_object_taxonomies($post_type, 'objects');
        $taxonomy_data = array();
        
        foreach ($taxonomies as $taxonomy_name => $taxonomy) {
            $taxonomy_data[] = array(
                'name' => $taxonomy_name,
                'label' => $taxonomy->label,
                'hierarchical' => $taxonomy->hierarchical,
                'public' => $taxonomy->public
            );
        }
        
        return $taxonomy_data;
    }
    
    /**
     * Get sample posts for content analysis
     * @param string $post_type
     * @param int $limit
     * @return array
     */
    private function get_sample_posts($post_type, $limit = 5) {
        $posts = get_posts(array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'numberposts' => $limit,
            'orderby' => 'date',
            'order' => 'DESC'
        ));
        
        $sample_data = array();
        
        foreach ($posts as $post) {
            $sample_data[] = array(
                'ID' => $post->ID,
                'title' => $post->post_title,
                'content_excerpt' => wp_trim_words($post->post_content, 50),
                'meta_keys' => $this->get_post_meta_keys($post->ID)
            );
        }
        
        return $sample_data;
    }
    
    /**
     * Get meta keys for a post (useful for detecting custom fields)
     * @param int $post_id
     * @return array
     */
    private function get_post_meta_keys($post_id) {
        global $wpdb;
        
        $meta_keys = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT LIKE '\_%'",
            $post_id
        ));
        
        return $meta_keys ? $meta_keys : array();
    }
    
    /**
     * Analyze content patterns in sample posts
     * @param array $sample_posts
     * @return array
     */
    private function analyze_content_patterns($sample_posts) {
        $patterns = array(
            'common_words' => array(),
            'title_patterns' => array(),
            'meta_patterns' => array(),
            'content_types' => array()
        );
        
        $all_titles = array();
        $all_content = array();
        $all_meta_keys = array();
        
        foreach ($sample_posts as $post) {
            $all_titles[] = strtolower($post['title']);
            $all_content[] = strtolower($post['content_excerpt']);
            $all_meta_keys = array_merge($all_meta_keys, $post['meta_keys']);
        }
        
        // Analyze common words in titles
        $title_words = $this->extract_significant_words(implode(' ', $all_titles));
        $patterns['common_words'] = array_slice($title_words, 0, 10);
        
        // Analyze title patterns
        $patterns['title_patterns'] = $this->detect_title_patterns($all_titles);
        
        // Analyze meta patterns
        $patterns['meta_patterns'] = array_count_values($all_meta_keys);
        arsort($patterns['meta_patterns']);
        $patterns['meta_patterns'] = array_slice($patterns['meta_patterns'], 0, 10, true);
        
        // Detect content types based on patterns
        $patterns['content_types'] = $this->detect_content_types($title_words, $all_meta_keys);
        
        return $patterns;
    }
    
    /**
     * Extract significant words from text
     * @param string $text
     * @return array
     */
    private function extract_significant_words($text) {
        // Common English stop words to exclude
        $stop_words = array(
            'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for',
            'of', 'with', 'by', 'is', 'are', 'was', 'were', 'be', 'been', 'have',
            'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should',
            'this', 'that', 'these', 'those', 'i', 'you', 'he', 'she', 'it', 'we', 'they'
        );
        
        // Clean and split text
        $words = preg_split('/\s+/', preg_replace('/[^\w\s]/', '', $text));
        $word_counts = array();
        
        foreach ($words as $word) {
            $word = trim(strtolower($word));
            
            if (strlen($word) > 2 && !in_array($word, $stop_words) && !is_numeric($word)) {
                $word_counts[$word] = isset($word_counts[$word]) ? $word_counts[$word] + 1 : 1;
            }
        }
        
        arsort($word_counts);
        return $word_counts;
    }
    
    /**
     * Detect patterns in titles
     * @param array $titles
     * @return array
     */
    private function detect_title_patterns($titles) {
        $patterns = array();
        
        // Look for common prefixes/suffixes
        $prefixes = array();
        $suffixes = array();
        
        foreach ($titles as $title) {
            $words = explode(' ', $title);
            
            if (count($words) > 1) {
                $prefixes[] = $words[0];
                $suffixes[] = end($words);
            }
        }
        
        $prefix_counts = array_count_values($prefixes);
        $suffix_counts = array_count_values($suffixes);
        
        arsort($prefix_counts);
        arsort($suffix_counts);
        
        $patterns['common_prefixes'] = array_slice($prefix_counts, 0, 5, true);
        $patterns['common_suffixes'] = array_slice($suffix_counts, 0, 5, true);
        
        return $patterns;
    }
    
    /**
     * Detect likely content types based on analysis
     * @param array $common_words
     * @param array $meta_keys
     * @return array
     */
    private function detect_content_types($common_words, $meta_keys) {
        $content_indicators = array(
            'article' => array('news', 'article', 'post', 'story', 'blog', 'content'),
            'product' => array('product', 'item', 'goods', 'price', 'cost', 'buy', 'sell'),
            'event' => array('event', 'meeting', 'conference', 'workshop', 'seminar', 'date', 'time'),
            'person' => array('person', 'people', 'staff', 'team', 'member', 'author', 'user'),
            'organization' => array('company', 'business', 'organization', 'org', 'corporation', 'agency'),
            'place' => array('place', 'location', 'address', 'city', 'country', 'venue'),
            'recipe' => array('recipe', 'cook', 'ingredient', 'food', 'dish', 'meal'),
            'course' => array('course', 'lesson', 'class', 'training', 'education', 'learning')
        );
        
        $meta_indicators = array(
            'article' => array('author', 'date', 'category', 'tag'),
            'product' => array('price', 'sku', 'inventory', 'category'),
            'event' => array('date', 'time', 'location', 'venue', 'organizer'),
            'person' => array('email', 'phone', 'bio', 'position', 'department'),
            'organization' => array('address', 'phone', 'email', 'website'),
            'place' => array('address', 'latitude', 'longitude', 'country'),
            'recipe' => array('ingredients', 'instructions', 'cook_time', 'servings'),
            'course' => array('duration', 'instructor', 'difficulty', 'prerequisites')
        );
        
        $scores = array();
        
        foreach ($content_indicators as $type => $indicators) {
            $score = 0;
            
            // Check word matches
            foreach ($indicators as $indicator) {
                if (isset($common_words[$indicator])) {
                    $score += $common_words[$indicator] * 2; // Words get double weight
                }
            }
            
            // Check meta key matches
            if (isset($meta_indicators[$type])) {
                foreach ($meta_indicators[$type] as $meta_indicator) {
                    foreach ($meta_keys as $meta_key) {
                        if (strpos(strtolower($meta_key), $meta_indicator) !== false) {
                            $score += 3; // Meta keys get triple weight
                        }
                    }
                }
            }
            
            if ($score > 0) {
                $scores[$type] = $score;
            }
        }
        
        arsort($scores);
        return $scores;
    }
    
    /**
     * Extract keywords for schema analysis
     * @param WP_Post_Type $post_type
     * @param array $field_groups
     * @param array $taxonomies
     * @param array $content_analysis
     * @return array
     */
    private function extract_analysis_keywords($post_type, $field_groups, $taxonomies, $content_analysis) {
        $keywords = array();
        
        // From post type name and labels
        $keywords[] = $post_type->name;
        $keywords[] = strtolower($post_type->label);
        
        if (isset($post_type->labels->singular_name)) {
            $keywords[] = strtolower($post_type->labels->singular_name);
        }
        
        // From field names
        foreach ($field_groups as $group) {
            foreach ($group['fields'] as $field) {
                $keywords[] = $field['name'];
                
                // Extract words from field labels
                $label_words = preg_split('/\s+/', strtolower($field['label']));
                $keywords = array_merge($keywords, $label_words);
            }
        }
        
        // From taxonomy names
        foreach ($taxonomies as $taxonomy) {
            $keywords[] = $taxonomy['name'];
            $keywords[] = strtolower($taxonomy['label']);
        }
        
        // From content analysis
        if (isset($content_analysis['common_words'])) {
            $keywords = array_merge($keywords, array_keys($content_analysis['common_words']));
        }
        
        if (isset($content_analysis['content_types'])) {
            $keywords = array_merge($keywords, array_keys($content_analysis['content_types']));
        }
        
        // Clean and deduplicate
        $keywords = array_unique(array_filter(array_map('trim', $keywords)));
        $keywords = array_filter($keywords, function($keyword) {
            return strlen($keyword) > 2 && !is_numeric($keyword);
        });
        
        return array_values($keywords);
    }
    
    /**
     * Clear cache (useful during development)
     */
    public function clear_cache() {
        delete_transient($this->cache_key);
    }
    
    /**
     * Maybe clear cache when new post types might be registered
     */
    public function maybe_clear_cache() {
        // Clear cache once per day to pick up new CPTs
        $last_clear = get_option('acf_schema_mapper_cpt_cache_cleared', 0);
        
        if (time() - $last_clear > DAY_IN_SECONDS) {
            $this->clear_cache();
            update_option('acf_schema_mapper_cpt_cache_cleared', time());
        }
    }
    
    /**
     * Get detailed analysis for admin interface
     * @param string $post_type
     * @return array
     */
    public function get_detailed_analysis($post_type) {
        $cpts = $this->discover_cpts();
        
        if (!isset($cpts[$post_type])) {
            return null;
        }
        
        $cpt_data = $cpts[$post_type];
        
        // Add more detailed field analysis
        foreach ($cpt_data['field_groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $field['schema_suggestions'] = $this->suggest_schema_properties_for_field($field);
            }
        }
        
        return $cpt_data;
    }
    
    /**
     * Suggest schema properties for an ACF field
     * @param array $field
     * @return array
     */
    private function suggest_schema_properties_for_field($field) {
        $suggestions = array();
        $field_name = strtolower($field['name']);
        $field_type = $field['type'];
        
        // Common field name mappings
        $name_mappings = array(
            'title' => array('name', 'headline'),
            'description' => array('description', 'abstract'),
            'content' => array('text', 'articleBody'),
            'author' => array('author', 'creator'),
            'email' => array('email'),
            'phone' => array('telephone'),
            'website' => array('url', 'sameAs'),
            'address' => array('address'),
            'price' => array('price'),
            'date' => array('datePublished', 'startDate'),
            'image' => array('image'),
            'video' => array('video'),
            'category' => array('category', 'genre'),
            'tag' => array('keywords'),
        );
        
        // Type-based mappings
        $type_mappings = array(
            'email' => array('email'),
            'url' => array('url', 'sameAs'),
            'image' => array('image', 'logo'),
            'textarea' => array('description', 'text'),
            'wysiwyg' => array('description', 'articleBody'),
            'number' => array('price', 'duration'),
            'date_picker' => array('datePublished', 'startDate', 'endDate'),
            'select' => array('category', 'genre'),
            'checkbox' => array('keywords')
        );
        
        // Check name mappings
        foreach ($name_mappings as $pattern => $properties) {
            if (strpos($field_name, $pattern) !== false) {
                $suggestions = array_merge($suggestions, $properties);
            }
        }
        
        // Check type mappings
        if (isset($type_mappings[$field_type])) {
            $suggestions = array_merge($suggestions, $type_mappings[$field_type]);
        }
        
        return array_unique($suggestions);
    }
}