<?php
/**
 * Product Generator service for RapidCatalog for WooCommerce.
 *
 * Creates WooCommerce simple products with auto-generated content.
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_Product_Generator {

    /**
     * Unsplash service instance.
     *
     * @var RapidCatalog_Unsplash
     */
    private $unsplash;

    /**
     * Adjective pool for product name generation.
     *
     * @var array
     */
    private static $adjectives = array(
        'Modern', 'Minimalist', 'Elegant', 'Premium', 'Rustic',
        'Contemporary', 'Vintage', 'Luxurious', 'Compact', 'Artisan',
        'Handcrafted', 'Industrial', 'Scandinavian', 'Bohemian', 'Classic',
        'Organic', 'Sleek', 'Refined', 'Geometric', 'Natural',
    );

    /**
     * Noun pool per generic category type.
     *
     * @var array
     */
    private static $nouns = array(
        'Living Room'  => array( 'Sofa', 'Coffee Table', 'Armchair', 'Bookshelf', 'Side Table', 'Ottoman', 'Console', 'Rug', 'Throw Pillow', 'TV Stand' ),
        'Workspace'    => array( 'Desk', 'Office Chair', 'Monitor Stand', 'Desk Lamp', 'File Cabinet', 'Keyboard Tray', 'Standing Desk', 'Desk Organizer', 'Whiteboard', 'Desk Mat' ),
        'Accessories'  => array( 'Vase', 'Clock', 'Mirror', 'Candle Holder', 'Picture Frame', 'Tray', 'Sculpture', 'Coaster Set', 'Jewelry Box', 'Decorative Bowl' ),
        'Lighting'     => array( 'Floor Lamp', 'Pendant Light', 'Table Lamp', 'Wall Sconce', 'Chandelier', 'LED Strip', 'Desk Light', 'Lantern', 'Spotlight', 'String Lights' ),
        'Bedroom'      => array( 'Bed Frame', 'Nightstand', 'Dresser', 'Wardrobe', 'Vanity Set', 'Bedside Lamp', 'Throw Blanket', 'Pillow Set', 'Storage Bench', 'Headboard' ),
        'Kitchen'      => array( 'Cutting Board', 'Knife Set', 'Mixing Bowl', 'Spice Rack', 'Utensil Holder', 'Serving Tray', 'Storage Jar', 'Tea Set', 'Wine Rack', 'Bar Cart' ),
        'Outdoor'      => array( 'Patio Chair', 'Garden Table', 'Planter', 'Fire Pit', 'Hammock', 'Outdoor Rug', 'Umbrella', 'String Lights', 'Bird Feeder', 'Wind Chime' ),
        '_default'     => array( 'Item', 'Piece', 'Set', 'Collection', 'Design', 'Creation', 'Accent', 'Element', 'Object', 'Fixture' ),
    );

    /**
     * Feature descriptions for bullet points.
     *
     * @var array
     */
    private static $features = array(
        'Crafted from high-quality, sustainably sourced materials',
        'Designed to complement any interior style',
        'Easy assembly with included hardware and instructions',
        'Durable construction built for everyday use',
        'Available in multiple finish options',
        'Compact footprint ideal for small and large spaces alike',
        'Smooth, scratch-resistant surface treatment',
        'Weight-tested for safety and reliability',
        'Modern design with timeless appeal',
        'Eco-friendly packaging and carbon-neutral shipping',
        'Hand-finished details for a premium look',
        'Ergonomically shaped for maximum comfort',
        'Stain-resistant and easy to clean',
        'UV-resistant finish prevents fading',
        'Anti-slip base for added stability',
        'Multi-functional design for versatile use',
    );

    /**
     * Description intro templates.
     *
     * @var array
     */
    private static $intros = array(
        'Elevate your %s with this %s %s. Designed with both form and function in mind, this piece brings a refined touch to any space.',
        'Introducing the %s %s — a statement piece that transforms your %s into a curated sanctuary of style and comfort.',
        'Discover the perfect blend of aesthetics and practicality with this %s %s. Ideal for any %s setting, it delivers on both design and durability.',
        'Bring effortless sophistication to your %s with this beautifully crafted %s %s. Every detail has been thoughtfully considered.',
        'Make a lasting impression with this %s %s. Perfect for your %s, it combines premium materials with contemporary design sensibilities.',
    );

    /**
     * Constructor.
     */
    public function __construct() {
        $this->unsplash = new RapidCatalog_Unsplash();
    }

    /**
     * Create a single WooCommerce product.
     *
     * @param string $category Category name.
     * @param array  $settings Generation settings.
     * @return int|WP_Error Product ID on success, WP_Error on failure.
     */
    public function create_product( $category, $settings ) {
        // Generate product name.
        $adjective    = self::$adjectives[ array_rand( self::$adjectives ) ];
        $nouns_pool   = isset( self::$nouns[ $category ] ) ? self::$nouns[ $category ] : self::$nouns['_default'];
        $noun         = $nouns_pool[ array_rand( $nouns_pool ) ];
        $product_name = sprintf( '%s %s %s', $adjective, $category, $noun );

        // Generate description.
        $description = $this->generate_description( $category, $adjective, $noun );

        // Price.
        $price_min = isset( $settings['price_min'] ) ? floatval( $settings['price_min'] ) : 10;
        $price_max = isset( $settings['price_max'] ) ? floatval( $settings['price_max'] ) : 200;
        $base_price = round( wp_rand( (int) ( $price_min * 100 ), (int) ( $price_max * 100 ) ) / 100, 2 );

        // Product status and type.
        $status = $settings['product_status'] ?? 'publish';
        $type_setting = $settings['product_type'] ?? 'mixed';
        
        $is_variable = false;
        if ( 'variable' === $type_setting ) {
            $is_variable = true;
        } elseif ( 'mixed' === $type_setting ) {
            $is_variable = ( wp_rand( 0, 1 ) === 1 ); // 50/50 chance
        }

        try {
            if ( $is_variable ) {
                $product = new WC_Product_Variable();
            } else {
                $product = new WC_Product_Simple();
            }

            $product->set_name( $product_name );
            $product->set_description( $description );
            $product->set_short_description( sprintf(
                '%s %s — a %s addition to your %s.',
                $adjective,
                $noun,
                strtolower( $adjective ),
                strtolower( $category )
            ) );
            
            if ( ! $is_variable ) {
                $product->set_regular_price( (string) $base_price );
            }
            
            $product->set_sku( 'rapidcatalog-' . uniqid() );
            $product->set_status( $status );
            $product->set_catalog_visibility( 'visible' );
            $product->set_manage_stock( false );
            $product->set_stock_status( 'instock' );

            if ( $is_variable ) {
                // Determine attributes
                $colors = array( 'Black', 'White', 'Gray', 'Navy' );
                $sizes = array( 'S', 'M', 'L', 'XL' );
                
                shuffle( $colors );
                $selected_colors = array_slice( $colors, 0, wp_rand( 2, 3 ) );
                
                shuffle( $sizes );
                $selected_sizes = array_slice( $sizes, 0, wp_rand( 2, 3 ) );
                
                $attributes = array();

                $attr_color = new WC_Product_Attribute();
                $attr_color->set_id( 0 ); // Local attribute
                $attr_color->set_name( 'Color' );
                $attr_color->set_options( $selected_colors );
                $attr_color->set_visible( true );
                $attr_color->set_variation( true );
                $attributes['color'] = $attr_color;

                $attr_size = new WC_Product_Attribute();
                $attr_size->set_id( 0 );
                $attr_size->set_name( 'Size' );
                $attr_size->set_options( $selected_sizes );
                $attr_size->set_visible( true );
                $attr_size->set_variation( true );
                $attributes['size'] = $attr_size;

                $product->set_attributes( $attributes );
            }

            $product_id = $product->save();

            if ( ! $product_id ) {
                RapidCatalog_Logger::error( 'Failed to save product: ' . $product_name );
                return new WP_Error( 'rapidcatalog_save_failed', __( 'Failed to save product.', 'rapidcatalog-for-woocommerce' ) );
            }

            if ( $is_variable ) {
                // Create variations
                foreach ( $selected_colors as $color ) {
                    foreach ( $selected_sizes as $size ) {
                        $variation = new WC_Product_Variation();
                        $variation->set_parent_id( $product_id );
                        $variation->set_attributes( array(
                            'color' => $color,
                            'size'  => $size,
                        ) );
                        
                        // Slightly vary price for realism
                        $var_price = $base_price + wp_rand( -2, 5 );
                        
                        $variation->set_regular_price( (string) $var_price );
                        $variation->set_manage_stock( false );
                        $variation->set_stock_status( 'instock' );
                        $variation->save();
                    }
                }
            }

            RapidCatalog_Logger::info( "Created " . ( $is_variable ? 'variable' : 'simple' ) . " product #{$product_id}: {$product_name}" );

            // Assign category.
            $this->assign_category( $product_id, $category );

            // Fetch and attach Unsplash images (Featured + Gallery).
            $image_query = strtolower( $category . ' ' . $noun );
            $gallery_count = isset( $settings['gallery_images_count'] ) ? intval( $settings['gallery_images_count'] ) : 2;
            $images_to_fetch = max( 1, $gallery_count + 1 ); // 1 featured + N gallery

            $image_results = $this->unsplash->fetch_images_batch( $image_query, $images_to_fetch );

            if ( is_wp_error( $image_results ) ) {
                RapidCatalog_Logger::warning( "Product #{$product_id} created without images: " . $image_results->get_error_message() );
            } else {
                $gallery_ids = array();
                
                foreach ( $image_results as $index => $image_data ) {
                    // Track download
                    if ( ! empty( $image_data['photo_id'] ) ) {
                         $this->unsplash->track_download( $image_data['photo_id'], $image_data['download_location'] );
                    }
                    
                    $alt_text = ! empty( $image_data['photographer'] ) ? sprintf( 
                        /* translators: %s: photographer name */
                        __( 'Photo by %s on Unsplash', 'rapidcatalog-for-woocommerce' ), 
                        $image_data['photographer'] 
                    ) : '';
                    $attach_id = $this->unsplash->sideload_image( $image_data['url'], $product_id, $alt_text );
                     
                    if ( ! is_wp_error( $attach_id ) ) {
                        if ( $index === 0 ) {
                            set_post_thumbnail( $product_id, $attach_id );
                        } else {
                            $gallery_ids[] = $attach_id;
                        }
                    }
                }
                
                if ( ! empty( $gallery_ids ) ) {
                    $product = wc_get_product( $product_id );
                    $product->set_gallery_image_ids( $gallery_ids );
                    $product->save();
                }
            }

            return $product_id;

        } catch ( Exception $e ) {
            RapidCatalog_Logger::error( 'Exception creating product: ' . $e->getMessage() );
            return new WP_Error( 'rapidcatalog_exception', $e->getMessage() );
        }
    }

    /**
     * Assign a product to a WooCommerce category, creating it if needed.
     *
     * @param int    $product_id Product ID.
     * @param string $category   Category name.
     */
    private function assign_category( $product_id, $category ) {
        $term = term_exists( $category, 'product_cat' );

        if ( ! $term ) {
            $term = wp_insert_term( $category, 'product_cat', array(
                'slug' => sanitize_title( $category ),
            ) );

            if ( is_wp_error( $term ) ) {
                RapidCatalog_Logger::error( "Failed to create category '{$category}': " . $term->get_error_message() );
                return;
            }

            RapidCatalog_Logger::info( "Created product category: {$category}" );
        }

        $term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
        wp_set_object_terms( $product_id, $term_id, 'product_cat' );
    }

    /**
     * Generate a structured HTML product description.
     *
     * @param string $category  Category name.
     * @param string $adjective Adjective used in name.
     * @param string $noun      Noun used in name.
     * @return string HTML description.
     */
    private function generate_description( $category, $adjective, $noun ) {
        // Pick a random intro template.
        $intro_template = self::$intros[ array_rand( self::$intros ) ];
        $intro          = sprintf( $intro_template, strtolower( $category ), $adjective, $noun );

        // Pick 4-6 random features.
        $shuffled = self::$features;
        shuffle( $shuffled );
        $selected_features = array_slice( $shuffled, 0, wp_rand( 4, 6 ) );

        // Build HTML.
        $html  = '<p>' . esc_html( $intro ) . '</p>' . "\n\n";
        $html .= '<h4>Key Features</h4>' . "\n";
        $html .= '<ul>' . "\n";
        foreach ( $selected_features as $feature ) {
            $html .= '  <li>' . esc_html( $feature ) . '</li>' . "\n";
        }
        $html .= '</ul>' . "\n\n";

        // Add a closing paragraph.
        $closings = array(
            sprintf( 'Whether you&#8217;re refreshing your %s or starting from scratch, the %s %s is the perfect foundation for a space that feels both curated and comfortable.', strtolower( $category ), $adjective, $noun ),
            sprintf( 'This %s %s pairs beautifully with a range of styles, making it a versatile choice for any %s.', $adjective, $noun, strtolower( $category ) ),
            sprintf( 'Add a touch of %s elegance to your %s with this thoughtfully designed %s.', strtolower( $adjective ), strtolower( $category ), $noun ),
        );

        $html .= '<p>' . $closings[ array_rand( $closings ) ] . '</p>';

        return $html;
    }
}
