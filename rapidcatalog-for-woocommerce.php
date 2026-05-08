<?php
/**
 * Plugin Name:       RapidCatalog for WooCommerce
 * Plugin URI:        https://github.com/dragonit09/rapidcatalog-for-woocommerce
 * Description:       Automatically generate WooCommerce products with dynamic categories and Unsplash images.
 * Version:           1.0.0
 * Author:            dragonit09
 * Author URI:        https://nghiapham.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       rapidcatalog-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 *
 * WC requires at least: 5.0
 * WC tested up to:      8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// ─── Constants ───────────────────────────────────────────────────────────────
define('RAPID_CATALOG_VERSION', '1.0.0');
define('RAPID_CATALOG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RAPID_CATALOG_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RAPID_CATALOG_PLUGIN_BASENAME', plugin_basename(__FILE__));

// ─── Declare WooCommerce feature compatibility ──────────────────────────────
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// ─── Autoload includes ──────────────────────────────────────────────────────
$rapidcatalog_includes = array(
    'includes/class-rapidcatalog-logger.php',
    'includes/class-rapidcatalog-unsplash.php',
    'includes/class-rapidcatalog-product-generator.php',
    'includes/class-rapidcatalog-scheduler.php',
    'includes/class-rapidcatalog-admin.php',
);

foreach ($rapidcatalog_includes as $rapidcatalog_file) {
    $rapidcatalog_filepath = RAPID_CATALOG_PLUGIN_DIR . $rapidcatalog_file;
    if (file_exists($rapidcatalog_filepath)) {
        require_once $rapidcatalog_filepath;
    }
}

// ─── CLI command (only when WP-CLI is available) ─────────────────────────────
if (defined('WP_CLI') && WP_CLI) {
    require_once RAPID_CATALOG_PLUGIN_DIR . 'includes/class-rapidcatalog-cli.php';
}

// ─── Activation ──────────────────────────────────────────────────────────────
register_activation_hook(__FILE__, 'rapidcatalog_activate');

function rapidcatalog_activate()
{
    // Check WooCommerce dependency.
    if (!class_exists('WooCommerce')) {
        deactivate_plugins(RAPID_CATALOG_PLUGIN_BASENAME);
        wp_die(
            esc_html__('RapidCatalog for WooCommerce requires WooCommerce to be installed and active.', 'rapidcatalog-for-woocommerce'),
            'Plugin Activation Error',
            array('back_link' => true)
        );
    }

    // Set default settings if not present.
    if (false === get_option('rapidcatalog_settings')) {
        update_option('rapidcatalog_settings', array(
            'unsplash_api_key' => '',
            'categories' => 'Living Room, Workspace, Accessories, Lighting',
            'num_products' => 10,
            'price_min' => 10,
            'price_max' => 200,
            'product_status' => 'publish',
        ));
    }

    // Initialize progress.
    if (false === get_option('rapidcatalog_progress')) {
        update_option('rapidcatalog_progress', array(
            'total' => 0,
            'completed' => 0,
            'status' => 'idle',
        ));
    }
}

// ─── Deactivation ────────────────────────────────────────────────────────────
register_deactivation_hook(__FILE__, 'rapidcatalog_deactivate');

function rapidcatalog_deactivate()
{
    // Clear any pending queue and progress.
    delete_option('rapidcatalog_queue');
    update_option('rapidcatalog_progress', array(
        'total' => 0,
        'completed' => 0,
        'status' => 'idle',
    ));
}

// ─── Initialize plugin ──────────────────────────────────────────────────────
add_action('plugins_loaded', 'rapidcatalog_init');

function rapidcatalog_init()
{
    // Bail if WooCommerce is not active.
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            esc_html_e('RapidCatalog for WooCommerce requires WooCommerce to be installed and active.', 'rapidcatalog-for-woocommerce');
            echo '</p></div>';
        });
        return;
    }

    // Boot admin.
    if (is_admin()) {
        new RapidCatalog_Admin();
    }
}