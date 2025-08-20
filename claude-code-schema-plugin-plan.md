# Claude Code Development Plan: ACF Schema Mapper Plugin

## Project Overview
Build a WordPress plugin that automatically adds schema.org structured data to custom post types using Advanced Custom Fields (ACF) field mappings, with dynamic discovery of both CPTs and schema.org types.

## 🚨 CRITICAL: Build Order
**IMPORTANT: Build the discovery systems (Phase 2) FIRST before implementing any specific schema types. This ensures the flexible, dynamic foundation is in place from the start.**

## Phase 1: Project Setup and Structure

### 1.1 Create Plugin Foundation
```
Task: Create the WordPress plugin directory structure
```
- Create main plugin folder: `acf-schema-mapper/`
- Create main plugin file: `acf-schema-mapper.php` with proper WordPress plugin headers
- Set up directory structure:
  ```
  acf-schema-mapper/
  ├── acf-schema-mapper.php
  ├── includes/
  ├── admin/
  ├── assets/
  │   ├── css/
  │   └── js/
  ├── templates/
  ├── data/
  │   └── schema-org-definitions.json
  └── readme.txt
  ```

### 1.2 Core Class Structure
```
Task: Build the main plugin class with singleton pattern
```
- Create `includes/class-acf-schema-mapper.php` as main controller
- Implement activation/deactivation hooks
- Set up autoloader for classes
- Add ACF dependency check

## Phase 2: Dynamic Discovery Systems [BUILD THIS FIRST!]

### 2.1 Schema.org Discovery System
```
Task: Implement dynamic schema.org type discovery
```
Create `includes/class-schema-org-discoverer.php`:
- Fetch schema.org definitions from https://schema.org/version/latest/schemaorg-current-https.jsonld
- Cache the schema definitions locally for performance
- Parse and index all available schema types
- Extract properties for each schema type (required and optional)
- Build inheritance tree (e.g., Article extends CreativeWork extends Thing)
- Provide methods to:
  - Get all available schema types
  - Get properties for any schema type
  - Get inherited properties through the hierarchy
  - Search/filter schema types by keyword

### 2.2 Schema Definition Manager
```
Task: Manage schema.org definitions dynamically
```
Create `includes/class-schema-definition-manager.php`:
- Load schema.org definitions (from API or local cache)
- Update definitions periodically via WP-Cron
- Fallback to bundled definitions if API unavailable
- Methods:
  ```php
  get_all_types() // Returns all schema.org types
  get_type_properties($type) // Returns properties for a type
  get_type_hierarchy($type) // Returns parent types
  search_types($keyword) // Search schema types
  is_valid_property($type, $property) // Validate property
  ```

### 2.3 CPT Discovery System  
```
Task: Build automatic CPT detection and mapping
```
Create `includes/class-cpt-discoverer.php`:
- Automatically discover all registered CPTs using `get_post_types(['public' => true])`
- Exclude built-in types (post, page, attachment) unless explicitly enabled
- Detect CPT labels and capabilities
- Analyze CPT names to suggest appropriate schema types
- Detect associated ACF field groups automatically
- Support for CPTs registered by other plugins

### 2.4 Smart Schema Suggester
```
Task: Intelligent schema type suggestions based on CPT analysis
```
Create `includes/class-schema-suggester.php`:

**Analysis Points** (gather all available data):
- CPT name and slug
- CPT labels (singular, plural, menu name)
- ACF field names and types
- Taxonomies attached to CPT
- Sample post titles from the CPT
- Sample post content (first 500 chars)
- Meta field patterns

**Suggestion Algorithm**:
1. **Name Analysis** (40% weight):
   - Direct matches: "product" → Product (100% confidence)
   - Partial matches: "company_directory" → Organization (85%)
   - Synonym matching: "staff" → Person (80%)
   - Pattern matching: "*_event" → Event (75%)

2. **Field Analysis** (30% weight):
   - Has price fields → Product or Offer
   - Has date/time fields → Event or Course
   - Has address fields → LocalBusiness or Organization
   - Has author fields → Article or CreativeWork
   - Has ISBN field → Book
   - Has duration field → Movie or VideoObject

3. **Taxonomy Analysis** (20% weight):
   - Has "location" taxonomy → Event or LocalBusiness
   - Has "genre" taxonomy → CreativeWork or Movie
   - Has "department" taxonomy → Person or Employee

4. **Content Analysis** (10% weight):
   - Analyze common words in titles/content
   - Match against schema.org descriptions

**Output**: Return top 5 suggestions with confidence scores:
```php
[
    ['type' => 'Product', 'confidence' => 92, 'reason' => 'Name match + price field'],
    ['type' => 'Offer', 'confidence' => 78, 'reason' => 'Has price and availability'],
    ['type' => 'Service', 'confidence' => 65, 'reason' => 'Related to products'],
    ['type' => 'Thing', 'confidence' => 50, 'reason' => 'Universal fallback'],
    ['type' => 'CreativeWork', 'confidence' => 45, 'reason' => 'Has description']
]
```

## Phase 3: Dynamic Schema Type System

### 3.1 Schema Type Factory
```
Task: Create dynamic schema type generator (no hardcoded types!)
```
Create `includes/class-schema-type-factory.php`:
- Dynamically create schema objects based on schema.org definitions
- No hardcoded schema classes needed!
- Generate schema type on-the-fly from definition
- Handle property validation against schema.org spec
- Support for:
  - All 800+ schema.org types without writing individual classes
  - Automatic inheritance (e.g., Article inherits from CreativeWork)
  - Future schema.org updates without code changes

### 3.2 Schema Renderer
```
Task: Build universal schema renderer
```
Create `includes/class-schema-renderer.php`:
- Render any schema type to valid JSON-LD
- Handle @context and @type automatically
- Support nested objects (e.g., author as Person within Article)
- Validate against schema.org requirements dynamically
- Methods:
  ```php
  render_schema($type, $data) // Render any schema type
  validate_schema($type, $data) // Validate against spec
  get_missing_required_fields($type, $data)
  ```

## Phase 4: Field Mapping System

### 4.1 Field Mapper Core
```
Task: Build flexible field mapping system
```
Create `includes/class-field-mapper.php` with capabilities to:
- Map ACF fields to any schema.org property dynamically
- Handle different ACF field types (text, image, relationship, taxonomy, repeater)
- Support nested schema objects based on schema.org definitions
- Auto-detect property types from schema.org spec
- Transform field values to match schema.org data types

### 4.2 ACF Field Analyzer
```
Task: Analyze ACF fields and suggest schema properties
```
Create `includes/class-acf-field-analyzer.php`:
- Scan all ACF field groups for a CPT
- Analyze field types and names
- Suggest matching schema.org properties based on:
  - Field name similarity (e.g., 'company_email' → 'email')
  - Field type matching (image field → ImageObject properties)
  - Common patterns (price fields → 'offers.price')
- Return ranked suggestions for each ACF field

## Phase 5: Admin Interface

### 5.1 Schema Selection Interface
```
Task: Build intelligent schema selection UI (NOT a dropdown!)
```
Create smart selection interface with:

**Primary UI Component**: Smart suggestion cards
```
┌─────────────────────────────────────────────────┐
│ Select Schema for "company" CPT                  │
├─────────────────────────────────────────────────┤
│ 🎯 Top Suggestions:                              │
│                                                  │
│ ┌──────────────┐ ┌──────────────┐ ┌───────────┐│
│ │ Organization │ │ LocalBusiness│ │Corporation││
│ │ 92% match    │ │ 78% match    │ │ 71% match ││
│ │ ✓ Name match │ │ ✓ Has address│ │ ✓ Related  ││
│ │ ✓ Has email  │ │ ✓ Has phone  │ │   type     ││
│ └──────────────┘ └──────────────┘ └───────────┘│
│                                                  │
│ 🔍 Search all schema types:                      │
│ ┌─────────────────────────────────────────────┐│
│ │ Type to search 800+ schemas...              ││
│ └─────────────────────────────────────────────┘│
│                                                  │
│ 📚 Or browse by category:                       │
│ [Business] [Creative] [Person] [Event] [Place]  │
└─────────────────────────────────────────────────┘
```

**Autocomplete Search Features**:
- Instant search across all 800+ schema types
- Shows type name + description on hover
- Groups results by inheritance (Article types together)
- Shows breadcrumb: "Article → CreativeWork → Thing"
- Recent/popular schemas at top
- Fuzzy matching for typos

### 5.2 Enhanced Mapping Interface
```
Task: Create intelligent field mapping UI
```
After schema selection, show smart field mapping:

```
┌─────────────────────────────────────────────────┐
│ Mapping Fields for Organization Schema          │
├─────────────────────────────────────────────────┤
│ ✅ Auto-Mapped (90%+ confidence):               │
│ company_name → name                             │
│ company_email → email                           │
│ company_logo → logo                             │
│                                                  │
│ 🤔 Suggested Mappings (review):                 │
│ company_address → [address ▼] (PostalAddress)   │
│ social_links → [sameAs ▼] (array)              │
│                                                  │
│ ➕ Unmapped ACF Fields:                         │
│ company_history → [Select property...]          │
│ team_size → [Select property...]                │
│                                                  │
│ 📋 Available Schema Properties:                 │
│ □ Required: name, url                           │
│ □ Recommended: logo, contactPoint, address      │
│ □ Optional: founder, foundingDate, employees... │
└─────────────────────────────────────────────────┘
```

### 5.3 Schema Browser Modal
```
Task: Built-in schema.org browser
```
Create modal/slide-out panel for exploring schemas:

**Features**:
- Visual hierarchy tree (collapsible)
- Search with filters:
  - By category (Business, Person, Creative, etc.)
  - By features (has location, has price, etc.)
  - By inheritance (extends Article, extends Event)
- Schema details panel:
  - Full description from schema.org
  - Required/optional properties
  - Example JSON-LD
  - Links to schema.org documentation
- "Use this schema" button
- Recently used schemas
- Bookmarked/favorite schemas

### 5.4 Admin UX Enhancements
```
Task: Make the interface intuitive and helpful
```
- **Onboarding wizard** for first-time setup
- **Tooltips** explaining each schema type
- **Validation indicators** (green/yellow/red)
- **Preview panel** showing live JSON-LD
- **Bulk actions** for similar CPTs
- **Templates** for common configurations
- **Undo/Redo** for mapping changes
- **A/B comparison** of different schema options

## Schema.org API Integration Details

### Working with Schema.org Definitions
```
Task: Understand and implement schema.org data structure
```

Schema.org provides machine-readable definitions in multiple formats:
- **JSON-LD**: https://schema.org/version/latest/schemaorg-current-https.jsonld
- **RDF**: https://schema.org/version/latest/schemaorg-current-https.rdf
- **CSV**: Individual type definitions

The plugin will:
1. Fetch and parse the JSON-LD definitions
2. Build an indexed database of:
   - All type definitions (Thing, Person, Article, etc.)
   - Properties for each type
   - Property constraints (expected types, cardinality)
   - Inheritance relationships
3. Cache this data locally for performance
4. Provide UI to browse and search all types

### Schema Definition Structure Example
```json
{
  "@type": "rdfs:Class",
  "@id": "https://schema.org/Article",
  "rdfs:label": "Article",
  "rdfs:comment": "An article, such as a news article or piece of investigative report.",
  "rdfs:subClassOf": {
    "@id": "https://schema.org/CreativeWork"
  },
  "properties": [
    {
      "@id": "https://schema.org/articleBody",
      "rangeIncludes": {"@id": "https://schema.org/Text"},
      "domainIncludes": {"@id": "https://schema.org/Article"}
    }
  ]
}
```

This allows the plugin to:
- Know that Article extends CreativeWork
- Show all inherited properties
- Validate data types (articleBody expects Text)
- Provide helpful descriptions to users

## Phase 6: Schema Generation and Output

### 6.1 Schema Generator
```
Task: Build the schema JSON-LD generator
```
Create `includes/class-schema-generator.php`:
- Generate valid JSON-LD from mapped data
- Use schema.org definitions for validation
- Handle @context and @type dynamically
- Support nested objects based on schema.org spec
- Include error handling for missing required fields
- Add caching layer for performance

### 6.2 Frontend Output
```
Task: Implement schema injection into pages
```
- Hook into `wp_head` to output schema
- Only output on singular CPT pages
- Support multiple schema objects per page
- Minify JSON-LD output in production
- Validate against Google Rich Results requirements

## Phase 7: Advanced Features

### 7.1 Relationship Handling
```
Task: Handle complex ACF relationships
```
Implement support for:
- Post-to-post relationships (e.g., Article → Person author)
- Taxonomy to schema mapping (categories → articleSection)
- Bi-directional relationships
- Multiple schema objects from relationships
- Automatic type detection for related objects

### 7.4 Taxonomy-CPT Hybrid Handling
```
Task: Handle taxonomies that may or may not have CPT associations
```
Create `includes/class-taxonomy-cpt-bridge.php`:

**Author Taxonomy Special Case**:
Your "author" taxonomy presents a unique challenge - some authors are full CPT entries (person post type) while others are just taxonomy terms.

**Detection Strategy**:
```php
class Taxonomy_CPT_Bridge {
    
    public function map_author_taxonomy($post_id) {
        $authors = [];
        $author_terms = wp_get_post_terms($post_id, 'author');
        
        foreach ($author_terms as $term) {
            // Check for linked Person CPT
            $person_id = get_term_meta($term->term_id, 'person_cpt_id', true);
            
            if (!$person_id) {
                // Try to find by matching name
                $person_id = $this->find_person_by_name($term->name);
            }
            
            if ($person_id && get_post_status($person_id) === 'publish') {
                // Use @id reference to Person CPT
                $authors[] = [
                    '@id' => get_permalink($person_id) . '#schema'
                ];
                $this->queue_person_schema($person_id);
            } else {
                // Use taxonomy data directly
                $authors[] = $this->build_person_from_term($term);
            }
        }
        
        // Check for fallback field if no taxonomy authors
        if (empty($authors) && $fallback = get_field('author_fallback', $post_id)) {
            $authors = $this->parse_fallback_authors($fallback);
        }
        
        return $authors;
    }
    
    private function build_person_from_term($term) {
        return [
            '@type' => 'Person',
            'name' => $term->name,
            'url' => get_term_link($term),
            'description' => $term->description,
            // Pull any additional term meta
            'affiliation' => get_term_meta($term->term_id, 'affiliation', true),
            'jobTitle' => get_term_meta($term->term_id, 'job_title', true)
        ];
    }
}
```

**Admin Configuration for Taxonomy Bridges**:
```
┌─────────────────────────────────────────────────┐
│ Taxonomy-CPT Bridge Configuration                │
├─────────────────────────────────────────────────┤
│ Author Taxonomy → Person CPT                     │
│                                                  │
│ Linking Method:                                  │
│ ◉ Term Meta Field: person_cpt_id                │
│ ○ Name Matching (fuzzy)                         │
│ ○ Custom callback function                      │
│                                                  │
│ When No CPT Link Exists:                        │
│ ◉ Use taxonomy data as Person object            │
│ ○ Skip this author                              │
│ ○ Use fallback field: author_fallback           │
│                                                  │
│ Additional Term Meta to Include:                 │
│ ☑ affiliation → affiliation                     │
│ ☑ job_title → jobTitle                          │
│ ☑ orcid → identifier                            │
└─────────────────────────────────────────────────┘
```

### 7.5 Mixed-Mode Output Examples

**Example with Mixed Author Sources**:
```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Article",
      "@id": "https://site.com/article-123#schema",
      "headline": "Research Article",
      "author": [
        {
          "@id": "https://site.com/person/jane-doe#schema"
        },
        {
          "@type": "Person",
          "name": "John External",
          "affiliation": "Guest University"
        },
        {
          "@type": "Person",
          "name": "Sarah Taxonomy-Only",
          "url": "https://site.com/author/sarah-taxonomy/",
          "jobTitle": "Researcher"
        }
      ]
    },
    {
      "@type": "Person",
      "@id": "https://site.com/person/jane-doe#schema",
      "name": "Dr. Jane Doe",
      "url": "https://site.com/person/jane-doe/",
      "jobTitle": "Professor",
      "affiliation": {
        "@type": "Organization",
        "name": "Main University"
      }
    }
  ]
}
```

**Priority Resolution Order**:
1. CPT with full schema (strongest) - use @id
2. Taxonomy with linked CPT - use @id
3. Taxonomy with metadata - embed as Person
4. Fallback field data - embed as Person
5. Plain text field - use as simple name string

## Phase 8: Database and Storage

### 8.1 Settings Storage
```
Task: Implement persistent storage for mappings
```
- Store CPT → Schema type mappings
- Store field mappings per CPT
- Cache schema.org definitions
- Import/export functionality for settings
- Multisite compatibility

## Phase 9: Testing and Polish

### 9.1 Performance Optimization
```
Task: Optimize for production use
```
- Cache schema.org definitions locally
- Lazy load schema generation
- Minimize API calls to schema.org
- Add WP-Cron for definition updates

### 9.2 Documentation
```
Task: Create comprehensive documentation
```
- README.txt for WordPress.org
- In-plugin help with schema.org links
- Mapping examples for common scenarios
- Video tutorials for complex mappings

## Implementation Order for Claude Code

### 🚨 CRITICAL BUILD ORDER:
1. **Phase 2 FIRST**: Build discovery systems (schema.org & CPT discovery)
2. **Then Phase 3**: Dynamic schema type system (factory pattern, no hardcoding)
3. **Then Phase 4**: Field mapping with smart suggestions
4. **Then Phase 6**: Schema generation and output
5. **Then Phase 5**: Admin interface (UI depends on discovery being complete)
6. **Finally Phase 7-9**: Advanced features and polish

## Key Technical Decisions

1. **Use WordPress Coding Standards**
2. **Require ACF Pro for full functionality** (but basic ACF should work)
3. **Target WordPress 5.8+ and PHP 7.4+**
4. **Use WordPress REST API for admin AJAX**
5. **Follow schema.org JSON-LD format strictly**
6. **NO HARDCODED SCHEMAS** - Pull from schema.org dynamically
7. **NO HARDCODED CPTs** - Everything discovered at runtime
8. **Cache schema.org definitions** - Update via WP-Cron weekly
9. **Extensible via hooks** - Allow custom schemas and mappings
10. **Auto-detection** - Smart defaults based on analysis

## Dynamic Schema.org Integration

### Schema.org Data Sources
```php
// Primary: Live schema.org API
$schema_api = 'https://schema.org/version/latest/schemaorg-current-https.jsonld';

// Fallback: Bundled definitions
$local_schema = plugin_dir_path(__FILE__) . 'data/schema-org-definitions.json';

// Cache for 7 days, update via WP-Cron
set_transient('asm_schema_definitions', $definitions, 7 * DAY_IN_SECONDS);
```

### Available Schema Types (Examples from 800+ types)
The plugin dynamically discovers ALL types including:
- Standard types: Article, Person, Organization, Product, Event
- Specialized types: MedicalEntity, ScholarlyArticle, Dataset
- New types: Added automatically when schema.org updates

### Smart Property Mapping
```php
// System analyzes ACF field and suggests schema properties
$suggestions = $field_analyzer->suggest_properties(
    'company_email',           // ACF field name
    'email',                   // ACF field type
    'Organization'             // Selected schema type
);
// Returns: ['email' => 95%, 'contactPoint.email' => 70%]
```

## Testing Checklist

- [ ] Schema.org definitions load and cache properly
- [ ] All 800+ schema types appear in admin dropdown
- [ ] All CPTs are discovered automatically (no hardcoding)
- [ ] ACF fields are detected and analyzed correctly
- [ ] Smart suggestions work (field name → schema property)
- [ ] Schema validates in Google Rich Results Test
- [ ] Relationships map correctly between CPTs
- [ ] Nested schema objects generate properly
- [ ] Performance is acceptable (< 50ms generation time)
- [ ] Cache updates via WP-Cron work
- [ ] Works with popular SEO plugins (Yoast, RankMath)
- [ ] Multisite compatible
- [ ] No PHP errors or warnings
- [ ] Handles schema.org API downtime gracefully (fallback)

## Real-World Example: Your Article/Periodical/Author Setup

### How Your Specific CPTs Would Work Together

**Scenario 1: Complete Relationship Chain**
Article has authors (2 in system, 1 guest), published in Issue #3 of Science Journal:

```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Article",
      "@id": "https://site.com/articles/climate-study#schema",
      "headline": "Climate Study 2025",
      "author": [
        {"@id": "https://site.com/person/dr-smith#schema"},
        {"@id": "https://site.com/person/dr-jones#schema"},
        {
          "@type": "Person",
          "name": "Dr. External Guest",
          "affiliation": "Outside University"
        }
      ],
      "isPartOf": {
        "@id": "https://site.com/issue/science-journal-vol5-3#schema"
      },
      "articleSection": ["Climate Science", "Research"]
    },
    {
      "@type": "Person",
      "@id": "https://site.com/person/dr-smith#schema",
      "name": "Dr. Jane Smith",
      "jobTitle": "Senior Researcher"
    },
    {
      "@type": "Person", 
      "@id": "https://site.com/person/dr-jones#schema",
      "name": "Dr. Bob Jones",
      "jobTitle": "Associate Professor"
    },
    {
      "@type": "PublicationIssue",
      "@id": "https://site.com/issue/science-journal-vol5-3#schema",
      "issueNumber": "3",
      "volumeNumber": "5",
      "isPartOf": {
        "@id": "https://site.com/periodical/science-journal#schema"
      }
    },
    {
      "@type": "Periodical",
      "@id": "https://site.com/periodical/science-journal#schema",
      "name": "Science Journal",
      "issn": "1234-5678"
    }
  ]
}
```

**Scenario 2: Using Fallback Fields**
One-off article with external publication info (no Issue/Periodical CPTs created):

```json
{
  "@context": "https://schema.org",
  "@type": "Article",
  "@id": "https://site.com/articles/guest-article#schema",
  "headline": "Guest Article Title",
  "author": [
    {
      "@type": "Person",
      "name": "External Author 1"
    },
    {
      "@type": "Person", 
      "name": "External Author 2"
    }
  ],
  "isPartOf": {
    "@type": "PublicationIssue",
    "name": "External Journal, Vol 12, Issue 4",
    "issueNumber": "4",
    "volumeNumber": "12",
    "isPartOf": {
      "@type": "Periodical",
      "name": "External Journal",
      "issn": "9876-5432"
    }
  }
}
```

### Plugin Configuration for This Setup

**Article CPT Mapping**:
- `article_authors` (relationship) → author
  - Primary: Links to person CPT (@id reference)
  - Fallback: `author_names` (repeater field with name, affiliation)
- `published_in_issue` (post_object) → isPartOf
  - Primary: Links to periodical_issue CPT (@id reference)  
  - Fallback: `publication_info` (group field with journal, volume, issue)
- `categories` (taxonomy) → articleSection

**Person CPT Mapping**:
- Outputs as separate Person schema with @id
- Referenced by Article schemas
- Can also exist standalone for author pages

**Periodical Issue CPT Mapping**:
- `issue_number` → issueNumber
- `volume_number` → volumeNumber
- `parent_periodical` (post_object) → isPartOf (@id to Periodical)

**Smart Handling**:
- If author taxonomy term has linked person CPT → use @id
- If author taxonomy term has no CPT → use term data as Person object
- If article has both relationship and fallback data → merge them
- If publication chain is incomplete → use available data in nested format