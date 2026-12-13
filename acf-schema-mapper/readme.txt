=== ACF Schema Mapper ===
Contributors: yourname
Tags: schema, seo, structured-data, acf, custom-fields, json-ld
Requires at least: 5.8
Tested up to: 6.3
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically adds schema.org structured data to custom post types using Advanced Custom Fields (ACF) field mappings.

== Description ==

ACF Schema Mapper is a powerful WordPress plugin that automatically generates schema.org structured data for your custom post types using Advanced Custom Fields (ACF) mappings. Unlike other plugins that require manual configuration for each schema type, this plugin dynamically discovers all available schema.org types and intelligently suggests mappings based on your content structure.

= Key Features =

* **Dynamic Schema Discovery**: Automatically fetches all 800+ schema.org types from the official API
* **Smart Auto-Detection**: Analyzes your CPTs and ACF fields to suggest the most appropriate schema types
* **Intelligent Field Mapping**: Automatically maps ACF fields to schema.org properties with confidence scoring
* **No Hardcoding**: Everything is discovered dynamically - supports new schema.org types as they're added
* **Relationship Support**: Handles complex relationships between custom post types
* **Advanced Mappings**: Support for taxonomy-to-schema mapping and nested objects
* **Performance Optimized**: Caches schema definitions locally for fast loading
* **SEO Ready**: Outputs clean JSON-LD structured data that search engines love

= How It Works =

1. **Discovers Your Content**: Automatically finds all your custom post types and ACF field groups
2. **Suggests Schema Types**: Uses AI-like analysis to suggest the most appropriate schema.org types
3. **Maps Fields Intelligently**: Automatically maps your ACF fields to schema properties
4. **Generates Clean Output**: Creates valid JSON-LD structured data in your page head

= Perfect For =

* Publishers with Article, Person, and Publication schemas
* E-commerce sites with Product and Offer schemas  
* Local businesses with Organization and LocalBusiness schemas
* Event websites with Event and Place schemas
* Any site using custom post types that wants better SEO

= Requirements =

* WordPress 5.8 or higher
* PHP 7.4 or higher
* Advanced Custom Fields (ACF) plugin
* ACF Pro recommended for full relationship support

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/acf-schema-mapper/`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Make sure Advanced Custom Fields is installed and active
4. Go to 'ACF Schema' in your WordPress admin to configure mappings
5. The plugin will automatically start outputting schema data for configured post types

== Frequently Asked Questions ==

= Do I need to manually configure every schema type? =

No! The plugin automatically discovers all schema.org types and intelligently suggests the best matches for your content. You just review and approve the suggestions.

= Will this work with my existing custom post types? =

Yes, the plugin automatically discovers all registered custom post types and can work with any CPT, regardless of how it was created.

= Does this require ACF Pro? =

ACF free version works for basic functionality. ACF Pro is recommended for advanced features like relationship fields and repeater fields.

= How often are schema.org definitions updated? =

The plugin automatically updates schema definitions weekly via WordPress cron. You can also manually update them from the admin interface.

= Will this conflict with other SEO plugins? =

The plugin is designed to work alongside popular SEO plugins like Yoast and RankMath. It only adds structured data and doesn't interfere with other SEO functionality.

== Screenshots ==

1. Smart schema type selection with confidence scoring
2. Intelligent field mapping interface
3. Schema browser with 800+ types
4. Generated JSON-LD output preview
5. CPT discovery and analysis results

== Changelog ==

= 1.0.0 =
* Initial release
* Dynamic schema.org type discovery
* Smart CPT and field analysis
* Intelligent mapping suggestions
* JSON-LD output generation
* Admin interface for configuration

== Upgrade Notice ==

= 1.0.0 =
Initial release of ACF Schema Mapper - the smart way to add structured data to your WordPress site.