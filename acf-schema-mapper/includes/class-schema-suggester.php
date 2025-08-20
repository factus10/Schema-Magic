<?php
/**
 * Smart Schema Suggester
 * 
 * Intelligent schema type suggestions based on CPT analysis
 * 
 * @package ACF_Schema_Mapper
 */

if (!defined('ABSPATH')) {
    exit;
}

class ACF_Schema_Mapper_Schema_Suggester {
    
    /**
     * Instance
     * @var ACF_Schema_Mapper_Schema_Suggester
     */
    private static $instance = null;
    
    /**
     * Schema definition manager
     * @var ACF_Schema_Mapper_Schema_Definition_Manager
     */
    private $definition_manager;
    
    /**
     * CPT discoverer
     * @var ACF_Schema_Mapper_CPT_Discoverer
     */
    private $cpt_discoverer;
    
    /**
     * Suggestion weights
     * @var array
     */
    private $weights = array(
        'name_analysis' => 40,
        'field_analysis' => 30,
        'taxonomy_analysis' => 20,
        'content_analysis' => 10
    );
    
    /**
     * Get instance
     * @return ACF_Schema_Mapper_Schema_Suggester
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
    }
    
    /**
     * Get schema suggestions for a CPT
     * @param string $post_type
     * @param int $limit
     * @return array
     */
    public function suggest_schemas_for_cpt($post_type, $limit = 5) {
        $cpt_data = $this->cpt_discoverer->analyze_cpt($post_type);
        
        if (!$cpt_data) {
            return array();
        }
        
        // Perform different types of analysis
        $name_scores = $this->analyze_cpt_name($cpt_data);
        $field_scores = $this->analyze_cpt_fields($cpt_data);
        $taxonomy_scores = $this->analyze_cpt_taxonomies($cpt_data);
        $content_scores = $this->analyze_cpt_content($cpt_data);
        
        // Combine scores with weights
        $combined_scores = $this->combine_scores(array(
            'name_analysis' => $name_scores,
            'field_analysis' => $field_scores,
            'taxonomy_analysis' => $taxonomy_scores,
            'content_analysis' => $content_scores
        ));
        
        // Sort by confidence and limit results
        arsort($combined_scores);
        $top_suggestions = array_slice($combined_scores, 0, $limit, true);
        
        // Format suggestions with details
        $suggestions = array();
        foreach ($top_suggestions as $schema_type => $confidence) {
            $suggestion = $this->format_suggestion($schema_type, $confidence, array(
                'name_analysis' => isset($name_scores[$schema_type]) ? $name_scores[$schema_type] : 0,
                'field_analysis' => isset($field_scores[$schema_type]) ? $field_scores[$schema_type] : 0,
                'taxonomy_analysis' => isset($taxonomy_scores[$schema_type]) ? $taxonomy_scores[$schema_type] : 0,
                'content_analysis' => isset($content_scores[$schema_type]) ? $content_scores[$schema_type] : 0
            ));
            
            if ($suggestion) {
                $suggestions[] = $suggestion;
            }
        }
        
        return $suggestions;
    }
    
    /**
     * Analyze CPT name for schema suggestions
     * @param array $cpt_data
     * @return array
     */
    private function analyze_cpt_name($cpt_data) {
        $scores = array();
        $post_type_name = strtolower($cpt_data['name']);
        $singular_label = isset($cpt_data['labels']['singular_name']) ? 
            strtolower($cpt_data['labels']['singular_name']) : '';
        $plural_label = strtolower($cpt_data['label']);
        
        // Direct name mappings with confidence scores
        $direct_mappings = array(
            'article' => array('Article' => 100, 'CreativeWork' => 85, 'BlogPosting' => 90),
            'post' => array('Article' => 95, 'BlogPosting' => 100, 'CreativeWork' => 80),
            'blog' => array('BlogPosting' => 100, 'Article' => 90, 'CreativeWork' => 75),
            'news' => array('NewsArticle' => 100, 'Article' => 90, 'CreativeWork' => 75),
            'product' => array('Product' => 100, 'Offer' => 85),
            'service' => array('Service' => 100, 'Offer' => 75, 'Product' => 70),
            'event' => array('Event' => 100),
            'person' => array('Person' => 100),
            'people' => array('Person' => 100),
            'staff' => array('Person' => 95, 'Employee' => 90),
            'team' => array('Person' => 90, 'Organization' => 70),
            'author' => array('Person' => 95, 'Author' => 100),
            'user' => array('Person' => 85),
            'company' => array('Organization' => 95, 'LocalBusiness' => 85, 'Corporation' => 90),
            'business' => array('LocalBusiness' => 95, 'Organization' => 90),
            'organization' => array('Organization' => 100),
            'location' => array('Place' => 95, 'LocalBusiness' => 70),
            'place' => array('Place' => 100),
            'venue' => array('Place' => 90, 'EventVenue' => 95),
            'recipe' => array('Recipe' => 100),
            'course' => array('Course' => 100, 'EducationalOccupationalProgram' => 85),
            'lesson' => array('Course' => 90, 'LearningResource' => 85),
            'book' => array('Book' => 100, 'CreativeWork' => 80),
            'video' => array('VideoObject' => 100, 'CreativeWork' => 75),
            'movie' => array('Movie' => 100, 'VideoObject' => 85, 'CreativeWork' => 70),
            'image' => array('ImageObject' => 100, 'CreativeWork' => 70),
            'photo' => array('ImageObject' => 95, 'Photograph' => 100),
            'review' => array('Review' => 100),
            'job' => array('JobPosting' => 100),
            'faq' => array('FAQPage' => 100, 'Question' => 85),
            'question' => array('Question' => 100, 'FAQPage' => 70)
        );
        
        // Check direct mappings
        foreach ($direct_mappings as $pattern => $schema_scores) {
            if (strpos($post_type_name, $pattern) !== false || 
                strpos($singular_label, $pattern) !== false || 
                strpos($plural_label, $pattern) !== false) {
                
                foreach ($schema_scores as $schema => $base_score) {
                    $confidence = $base_score;
                    
                    // Exact match gets bonus
                    if ($post_type_name === $pattern || $singular_label === $pattern) {
                        $confidence = min(100, $confidence + 10);
                    }
                    
                    $scores[$schema] = max($scores[$schema] ?? 0, $confidence);
                }
            }
        }
        
        // Pattern-based analysis
        $patterns = array(
            '/^(.+)_event$/' => array('Event' => 85),
            '/^(.+)_person$/' => array('Person' => 90),
            '/^(.+)_product$/' => array('Product' => 90),
            '/^(.+)_article$/' => array('Article' => 90),
            '/^(.+)_page$/' => array('WebPage' => 80, 'CreativeWork' => 70),
            '/^(.+)_post$/' => array('Article' => 85, 'BlogPosting' => 80),
        );
        
        foreach ($patterns as $pattern => $schema_scores) {
            if (preg_match($pattern, $post_type_name)) {
                foreach ($schema_scores as $schema => $confidence) {
                    $scores[$schema] = max($scores[$schema] ?? 0, $confidence);
                }
            }
        }
        
        // Semantic similarity check
        $semantic_scores = $this->check_semantic_similarity($post_type_name, $singular_label);
        foreach ($semantic_scores as $schema => $confidence) {
            $scores[$schema] = max($scores[$schema] ?? 0, $confidence);
        }
        
        return $scores;
    }
    
    /**
     * Analyze CPT fields for schema suggestions
     * @param array $cpt_data
     * @return array
     */
    private function analyze_cpt_fields($cpt_data) {
        $scores = array();
        
        if (empty($cpt_data['field_groups'])) {
            return $scores;
        }
        
        // Field patterns that suggest specific schemas
        $field_patterns = array(
            // Product/Offer indicators
            'price' => array('Product' => 90, 'Offer' => 95),
            'cost' => array('Product' => 80, 'Offer' => 85),
            'sku' => array('Product' => 95),
            'inventory' => array('Product' => 85),
            'availability' => array('Offer' => 90, 'Product' => 80),
            
            // Event indicators
            'date' => array('Event' => 70, 'Article' => 40),
            'start_date' => array('Event' => 95),
            'end_date' => array('Event' => 90),
            'start_time' => array('Event' => 95),
            'end_time' => array('Event' => 90),
            'duration' => array('Event' => 80, 'Course' => 75, 'Movie' => 70),
            'location' => array('Event' => 85, 'LocalBusiness' => 70),
            'venue' => array('Event' => 90),
            'organizer' => array('Event' => 85),
            
            // Person indicators
            'email' => array('Person' => 70, 'Organization' => 60, 'ContactPoint' => 80),
            'phone' => array('Person' => 70, 'Organization' => 60, 'ContactPoint' => 80),
            'bio' => array('Person' => 90),
            'biography' => array('Person' => 95),
            'job_title' => array('Person' => 85),
            'position' => array('Person' => 80),
            'department' => array('Person' => 75, 'Organization' => 70),
            'first_name' => array('Person' => 95),
            'last_name' => array('Person' => 95),
            
            // Organization indicators
            'address' => array('Organization' => 80, 'LocalBusiness' => 85, 'Place' => 75),
            'website' => array('Organization' => 70, 'Person' => 60),
            'founded' => array('Organization' => 85),
            'employees' => array('Organization' => 80),
            'company' => array('Organization' => 85),
            
            // Article/CreativeWork indicators
            'author' => array('Article' => 85, 'CreativeWork' => 80, 'Book' => 75),
            'content' => array('Article' => 80, 'CreativeWork' => 75),
            'body' => array('Article' => 85, 'CreativeWork' => 80),
            'summary' => array('Article' => 70, 'CreativeWork' => 65),
            'abstract' => array('Article' => 80, 'ScholarlyArticle' => 90),
            'category' => array('Article' => 60, 'CreativeWork' => 55),
            'tags' => array('Article' => 60, 'CreativeWork' => 55),
            'published_date' => array('Article' => 85, 'CreativeWork' => 80),
            
            // Recipe indicators
            'ingredients' => array('Recipe' => 100),
            'instructions' => array('Recipe' => 90, 'HowTo' => 85),
            'cook_time' => array('Recipe' => 95),
            'prep_time' => array('Recipe' => 95),
            'servings' => array('Recipe' => 90),
            'nutrition' => array('Recipe' => 85),
            
            // Course indicators
            'instructor' => array('Course' => 90, 'EducationalOccupationalProgram' => 80),
            'difficulty' => array('Course' => 80),
            'prerequisites' => array('Course' => 85),
            'syllabus' => array('Course' => 90),
            
            // Media indicators
            'video_url' => array('VideoObject' => 90, 'Movie' => 70),
            'image' => array('ImageObject' => 60, 'Article' => 40, 'Product' => 50),
            'gallery' => array('ImageObject' => 80),
            'thumbnail' => array('ImageObject' => 70),
            
            // Review indicators
            'rating' => array('Review' => 90, 'Product' => 60),
            'reviewer' => array('Review' => 85),
            'review_body' => array('Review' => 95),
            
            // Book indicators
            'isbn' => array('Book' => 100),
            'pages' => array('Book' => 85),
            'publisher' => array('Book' => 80, 'CreativeWork' => 60),
            'genre' => array('Book' => 70, 'Movie' => 75, 'CreativeWork' => 50)
        );
        
        // Analyze all fields
        foreach ($cpt_data['field_groups'] as $group) {
            foreach ($group['fields'] as $field) {
                $field_name = strtolower($field['name']);
                $field_type = $field['type'];
                
                // Check field name patterns
                foreach ($field_patterns as $pattern => $schema_scores) {
                    if (strpos($field_name, $pattern) !== false) {
                        foreach ($schema_scores as $schema => $confidence) {
                            $scores[$schema] = ($scores[$schema] ?? 0) + $confidence;
                        }
                    }
                }
                
                // Field type analysis
                $type_scores = $this->analyze_field_type($field_type, $field_name);
                foreach ($type_scores as $schema => $confidence) {
                    $scores[$schema] = ($scores[$schema] ?? 0) + $confidence;
                }
            }
        }
        
        // Normalize scores (divide by number of fields to prevent bias toward CPTs with many fields)
        $total_fields = 0;
        foreach ($cpt_data['field_groups'] as $group) {
            $total_fields += count($group['fields']);
        }
        
        if ($total_fields > 0) {
            foreach ($scores as $schema => $score) {
                $scores[$schema] = min(100, $score / $total_fields * 10); // Scale appropriately
            }
        }
        
        return $scores;
    }
    
    /**
     * Analyze field type for schema suggestions
     * @param string $field_type
     * @param string $field_name
     * @return array
     */
    private function analyze_field_type($field_type, $field_name) {
        $scores = array();
        
        $type_mappings = array(
            'email' => array('Person' => 60, 'Organization' => 50),
            'url' => array('Organization' => 40, 'Person' => 30),
            'image' => array('ImageObject' => 30, 'Product' => 20, 'Person' => 15),
            'gallery' => array('ImageObject' => 50),
            'file' => array('CreativeWork' => 30),
            'date_picker' => array('Event' => 40, 'Article' => 20),
            'time_picker' => array('Event' => 50),
            'number' => array(),
            'textarea' => array('Article' => 20, 'CreativeWork' => 15),
            'wysiwyg' => array('Article' => 30, 'CreativeWork' => 25),
            'relationship' => array('Article' => 20, 'CreativeWork' => 15),
            'taxonomy' => array('Article' => 20, 'CreativeWork' => 15, 'Product' => 10),
            'select' => array(),
            'checkbox' => array(),
            'radio' => array(),
            'true_false' => array()
        );
        
        if (isset($type_mappings[$field_type])) {
            $scores = $type_mappings[$field_type];
        }
        
        // Special handling for number fields
        if ($field_type === 'number') {
            if (strpos($field_name, 'price') !== false || strpos($field_name, 'cost') !== false) {
                $scores['Product'] = 40;
                $scores['Offer'] = 45;
            } elseif (strpos($field_name, 'rating') !== false) {
                $scores['Review'] = 50;
            } elseif (strpos($field_name, 'duration') !== false) {
                $scores['Event'] = 35;
                $scores['Course'] = 30;
                $scores['Movie'] = 30;
            }
        }
        
        return $scores;
    }
    
    /**
     * Analyze CPT taxonomies for schema suggestions
     * @param array $cpt_data
     * @return array
     */
    private function analyze_cpt_taxonomies($cpt_data) {
        $scores = array();
        
        if (empty($cpt_data['taxonomies'])) {
            return $scores;
        }
        
        $taxonomy_patterns = array(
            'category' => array('Article' => 60, 'CreativeWork' => 50, 'Product' => 40),
            'tag' => array('Article' => 50, 'CreativeWork' => 45),
            'location' => array('Event' => 70, 'LocalBusiness' => 80, 'Place' => 75),
            'genre' => array('CreativeWork' => 70, 'Movie' => 80, 'Book' => 70),
            'department' => array('Person' => 60, 'Organization' => 70),
            'skill' => array('Person' => 70),
            'product_category' => array('Product' => 80),
            'event_type' => array('Event' => 80),
            'author' => array('Article' => 70, 'CreativeWork' => 65, 'Book' => 60)
        );
        
        foreach ($cpt_data['taxonomies'] as $taxonomy) {
            $taxonomy_name = strtolower($taxonomy['name']);
            
            foreach ($taxonomy_patterns as $pattern => $schema_scores) {
                if (strpos($taxonomy_name, $pattern) !== false) {
                    foreach ($schema_scores as $schema => $confidence) {
                        $scores[$schema] = ($scores[$schema] ?? 0) + $confidence;
                    }
                }
            }
        }
        
        return $scores;
    }
    
    /**
     * Analyze CPT content for schema suggestions
     * @param array $cpt_data
     * @return array
     */
    private function analyze_cpt_content($cpt_data) {
        $scores = array();
        
        if (empty($cpt_data['content_analysis']['content_types'])) {
            return $scores;
        }
        
        $content_type_mappings = array(
            'article' => array('Article' => 80, 'CreativeWork' => 70),
            'product' => array('Product' => 80, 'Offer' => 70),
            'event' => array('Event' => 80),
            'person' => array('Person' => 80),
            'organization' => array('Organization' => 80),
            'place' => array('Place' => 80),
            'recipe' => array('Recipe' => 80),
            'course' => array('Course' => 80)
        );
        
        foreach ($cpt_data['content_analysis']['content_types'] as $content_type => $type_score) {
            if (isset($content_type_mappings[$content_type])) {
                foreach ($content_type_mappings[$content_type] as $schema => $base_confidence) {
                    // Use content analysis score to boost confidence
                    $confidence = min(100, $base_confidence * ($type_score / 10));
                    $scores[$schema] = ($scores[$schema] ?? 0) + $confidence;
                }
            }
        }
        
        return $scores;
    }
    
    /**
     * Check semantic similarity with schema type names
     * @param string $post_type_name
     * @param string $singular_label
     * @return array
     */
    private function check_semantic_similarity($post_type_name, $singular_label) {
        $scores = array();
        $all_types = $this->definition_manager->get_all_types();
        
        $terms_to_check = array_filter(array($post_type_name, $singular_label));
        
        foreach ($terms_to_check as $term) {
            foreach ($all_types as $schema_name => $schema_data) {
                $schema_name_lower = strtolower($schema_name);
                $similarity = similar_text($term, $schema_name_lower);
                $max_length = max(strlen($term), strlen($schema_name_lower));
                
                if ($max_length > 0) {
                    $similarity_percentage = ($similarity / $max_length) * 100;
                    
                    if ($similarity_percentage > 70) {
                        $confidence = min(100, $similarity_percentage);
                        $scores[$schema_name] = max($scores[$schema_name] ?? 0, $confidence);
                    }
                }
            }
        }
        
        return $scores;
    }
    
    /**
     * Combine scores from different analysis types
     * @param array $analysis_scores
     * @return array
     */
    private function combine_scores($analysis_scores) {
        $combined = array();
        
        foreach ($analysis_scores as $analysis_type => $scores) {
            $weight = $this->weights[$analysis_type] / 100;
            
            foreach ($scores as $schema => $score) {
                $weighted_score = $score * $weight;
                $combined[$schema] = ($combined[$schema] ?? 0) + $weighted_score;
            }
        }
        
        return $combined;
    }
    
    /**
     * Format suggestion with details
     * @param string $schema_type
     * @param float $confidence
     * @param array $breakdown
     * @return array|null
     */
    private function format_suggestion($schema_type, $confidence, $breakdown) {
        $all_types = $this->definition_manager->get_all_types();
        
        if (!isset($all_types[$schema_type])) {
            return null;
        }
        
        $schema_data = $all_types[$schema_type];
        
        // Generate reason text
        $reasons = array();
        foreach ($breakdown as $analysis_type => $score) {
            if ($score > 20) { // Only include significant contributors
                $reasons[] = $this->get_reason_text($analysis_type, $score);
            }
        }
        
        return array(
            'type' => $schema_type,
            'confidence' => round($confidence, 1),
            'label' => $schema_data['label'],
            'description' => $schema_data['description'],
            'url' => $schema_data['url'],
            'reason' => implode(' + ', $reasons),
            'breakdown' => $breakdown,
            'hierarchy' => $this->definition_manager->get_type_hierarchy($schema_type)
        );
    }
    
    /**
     * Get human-readable reason text
     * @param string $analysis_type
     * @param float $score
     * @return string
     */
    private function get_reason_text($analysis_type, $score) {
        $reason_texts = array(
            'name_analysis' => __('Name match', 'acf-schema-mapper'),
            'field_analysis' => __('Field compatibility', 'acf-schema-mapper'),
            'taxonomy_analysis' => __('Taxonomy alignment', 'acf-schema-mapper'),
            'content_analysis' => __('Content patterns', 'acf-schema-mapper')
        );
        
        return isset($reason_texts[$analysis_type]) ? $reason_texts[$analysis_type] : $analysis_type;
    }
    
    /**
     * Get suggestion for specific field mapping
     * @param string $schema_type
     * @param array $field
     * @return array
     */
    public function suggest_property_mapping($schema_type, $field) {
        $properties = $this->definition_manager->get_type_properties($schema_type);
        $suggestions = array();
        
        $field_name = strtolower($field['name']);
        $field_type = $field['type'];
        $field_label = strtolower($field['label']);
        
        foreach ($properties as $property_name => $property_data) {
            $property_name_lower = strtolower($property_name);
            $property_label_lower = strtolower($property_data['label']);
            
            $confidence = 0;
            
            // Exact name match
            if ($field_name === $property_name_lower) {
                $confidence = 100;
            }
            // Field name contains property name
            elseif (strpos($field_name, $property_name_lower) !== false) {
                $confidence = 90;
            }
            // Property name contains field name
            elseif (strpos($property_name_lower, $field_name) !== false) {
                $confidence = 85;
            }
            // Label similarity
            elseif (similar_text($field_label, $property_label_lower) / max(strlen($field_label), strlen($property_label_lower)) > 0.8) {
                $confidence = 80;
            }
            // Common patterns
            else {
                $confidence = $this->check_field_property_patterns($field_name, $field_type, $property_name_lower);
            }
            
            if ($confidence > 50) {
                $suggestions[] = array(
                    'property' => $property_name,
                    'confidence' => $confidence,
                    'label' => $property_data['label'],
                    'description' => $property_data['description'],
                    'expected_types' => $property_data['expected_types']
                );
            }
        }
        
        // Sort by confidence
        usort($suggestions, function($a, $b) {
            return $b['confidence'] - $a['confidence'];
        });
        
        return array_slice($suggestions, 0, 5);
    }
    
    /**
     * Check common field-to-property patterns
     * @param string $field_name
     * @param string $field_type
     * @param string $property_name
     * @return int
     */
    private function check_field_property_patterns($field_name, $field_type, $property_name) {
        $patterns = array(
            'title' => array('name', 'headline'),
            'content' => array('text', 'articlebody', 'description'),
            'summary' => array('abstract', 'description'),
            'author' => array('author', 'creator'),
            'email' => array('email'),
            'phone' => array('telephone'),
            'website' => array('url', 'sameas'),
            'price' => array('price'),
            'image' => array('image', 'logo'),
            'video' => array('video'),
            'date' => array('datepublished', 'startdate', 'enddate'),
            'address' => array('address'),
            'location' => array('location'),
        );
        
        foreach ($patterns as $field_pattern => $property_patterns) {
            if (strpos($field_name, $field_pattern) !== false) {
                foreach ($property_patterns as $prop_pattern) {
                    if (strpos($property_name, $prop_pattern) !== false) {
                        return 75;
                    }
                }
            }
        }
        
        return 0;
    }
}