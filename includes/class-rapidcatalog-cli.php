<?php
/**
 * WP-CLI command for RapidCatalog for WooCommerce.
 *
 * Usage: wp rapidcatalog-generate [--count=10] [--category=Workspace] [--status=publish]
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_CLI {

    /**
     * Generate WooCommerce products.
     *
     * ## OPTIONS
     *
     * [--count=<number>]
     * : Number of products to generate (default: 10).
     *
     * [--category=<category>]
     * : Specific category to use. If omitted, uses configured categories.
     *
     * [--status=<status>]
     * : Product status: publish or draft (default: publish).
     *
     * [--type=<type>]
     * : Product type: mixed, simple, or variable (default: mixed).
     *
     * [--gallery=<number>]
     * : Number of gallery images to add per product (default: 2).
     *
     * ## EXAMPLES
     *
     *     wp rapidcatalog-generate
     *     wp rapidcatalog-generate --count=20
     *     wp rapidcatalog-generate --count=5 --category="Living Room" --status=draft
     *
     * @param array $args       Positional arguments.
     * @param array $assoc_args Named arguments.
     */
    public function __invoke( $args, $assoc_args ) {
        // Check WooCommerce.
        if ( ! class_exists( 'WooCommerce' ) ) {
            WP_CLI::error( 'WooCommerce is not active.' );
        }

        $settings = wp_parse_args( get_option( 'rapidcatalog_settings', array() ), array(
            'categories'           => 'Living Room, Workspace, Accessories, Lighting',
            'price_min'            => 10,
            'price_max'            => 200,
            'product_status'       => 'publish',
            'product_type'         => 'mixed',
            'gallery_images_count' => 2,
        ) );

        $count   = (int) ( $assoc_args['count'] ?? $settings['num_products'] ?? 10 );
        $status  = $assoc_args['status'] ?? $settings['product_status'];
        $type    = $assoc_args['type'] ?? $settings['product_type'];
        $gallery = isset( $assoc_args['gallery'] ) ? (int) $assoc_args['gallery'] : $settings['gallery_images_count'];

        // Validate status.
        if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
            WP_CLI::error( 'Status must be "publish" or "draft".' );
        }
        
        // Validate type.
        if ( ! in_array( $type, array( 'mixed', 'simple', 'variable' ), true ) ) {
            WP_CLI::error( 'Type must be "mixed", "simple", or "variable".' );
        }

        // Determine categories.
        if ( ! empty( $assoc_args['category'] ) ) {
            $categories = array( trim( $assoc_args['category'] ) );
        } else {
            $categories = array_map( 'trim', explode( ',', $settings['categories'] ) );
            $categories = array_filter( $categories );
        }

        if ( empty( $categories ) ) {
            WP_CLI::error( 'No categories configured. Set them in the admin or use --category.' );
        }

        WP_CLI::log( sprintf( 'Generating %d products across %d categories…', $count, count( $categories ) ) );
        WP_CLI::log( 'Categories: ' . implode( ', ', $categories ) );
        WP_CLI::log( sprintf( 'Price range: $%.2f – $%.2f', $settings['price_min'], $settings['price_max'] ) );
        WP_CLI::log( 'Status: ' . $status );
        WP_CLI::log( 'Type: ' . $type );
        WP_CLI::log( 'Gallery images per product: ' . $gallery );
        WP_CLI::log( '' );

        $generator = new RapidCatalog_Product_Generator();
        $progress  = \WP_CLI\Utils\make_progress_bar( 'Creating products', $count );

        $settings['product_status']       = $status;
        $settings['product_type']         = $type;
        $settings['gallery_images_count'] = $gallery;
        
        $success = 0;
        $errors  = 0;

        for ( $i = 0; $i < $count; $i++ ) {
            $category = $categories[ $i % count( $categories ) ];
            $result   = $generator->create_product( $category, $settings );

            if ( is_wp_error( $result ) ) {
                WP_CLI::warning( "Failed: {$category} — " . $result->get_error_message() );
                $errors++;
            } else {
                $success++;
            }

            $progress->tick();
        }

        $progress->finish();

        WP_CLI::log( '' );
        WP_CLI::success( sprintf( 'Done! %d products created, %d errors.', $success, $errors ) );
    }
}

// Register the command.
WP_CLI::add_command( 'rapidcatalog-generate', 'RapidCatalog_CLI' );
