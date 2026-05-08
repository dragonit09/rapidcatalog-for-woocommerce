<?php
/**
 * Admin UI for RapidCatalog for WooCommerce.
 *
 * Registers settings page, handles AJAX actions for generation and progress.
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_Admin {

    /**
     * Settings option key.
     *
     * @var string
     */
    const OPTION_KEY = 'rapidcatalog_settings';

    /**
     * Constructor — registers hooks.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

        // AJAX handlers.
        add_action( 'wp_ajax_rapidcatalog_save_settings', array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_rapidcatalog_generate', array( $this, 'ajax_generate' ) );
        add_action( 'wp_ajax_rapidcatalog_progress', array( $this, 'ajax_progress' ) );
        add_action( 'wp_ajax_rapidcatalog_cancel', array( $this, 'ajax_cancel' ) );
    }

    /**
     * Register submenu page under WooCommerce.
     */
    public function register_menu() {
        add_submenu_page(
            'woocommerce',
            __( 'Product Generator', 'rapidcatalog-for-woocommerce' ),
            __( 'Product Generator', 'rapidcatalog-for-woocommerce' ),
            'manage_woocommerce',
            'rapidcatalog-generator',
            array( $this, 'render_page' )
        );
    }

    /**
     * Enqueue admin assets only on our page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( $hook ) {
        if ( 'woocommerce_page_rapidcatalog-generator' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'rapidcatalog-admin',
            RAPID_CATALOG_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            RAPID_CATALOG_VERSION
        );

        wp_enqueue_script(
            'rapidcatalog-admin',
            RAPID_CATALOG_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            RAPID_CATALOG_VERSION,
            true
        );

        wp_localize_script( 'rapidcatalog-admin', 'rapidcatalogAdmin', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'rapidcatalog_admin_nonce' ),
            'i18n'     => array(
                'saving'     => __( 'Saving…', 'rapidcatalog-for-woocommerce' ),
                'saved'      => __( 'Settings saved!', 'rapidcatalog-for-woocommerce' ),
                'generating' => __( 'Generating…', 'rapidcatalog-for-woocommerce' ),
                'complete'   => __( 'Generation complete!', 'rapidcatalog-for-woocommerce' ),
                'cancelled'  => __( 'Generation cancelled.', 'rapidcatalog-for-woocommerce' ),
                'error'      => __( 'An error occurred.', 'rapidcatalog-for-woocommerce' ),
                'confirm'    => __( 'Start generating products?', 'rapidcatalog-for-woocommerce' ),
            ),
        ) );
    }

    /**
     * Get current settings with defaults.
     *
     * @return array
     */
    private function get_settings() {
        return wp_parse_args( get_option( self::OPTION_KEY, array() ), array(
            'unsplash_api_key' => '',
            'categories'       => 'Living Room, Workspace, Accessories, Lighting',
            'num_products'         => 10,
            'price_min'            => 10,
            'price_max'            => 200,
            'product_status'       => 'publish',
            'product_type'         => 'mixed',
            'gallery_images_count' => 2,
        ) );
    }

    /**
     * Render the admin settings page.
     */
    public function render_page() {
        $settings = $this->get_settings();
        $progress = RapidCatalog_Scheduler::get_progress();
        ?>
        <div class="wrap rapidcatalog-wrap">
            <div class="rapidcatalog-header">
                <h1>
                    <span class="rapidcatalog-icon">🤖</span>
                    <?php esc_html_e( 'RapidCatalog for WooCommerce', 'rapidcatalog-for-woocommerce' ); ?>
                </h1>
                <p class="rapidcatalog-subtitle"><?php esc_html_e( 'Automatically generate beautiful WooCommerce products with Unsplash images.', 'rapidcatalog-for-woocommerce' ); ?></p>
            </div>

            <div class="rapidcatalog-grid">
                <!-- Settings Card -->
                <div class="rapidcatalog-card">
                    <div class="rapidcatalog-card-header">
                        <h2><?php esc_html_e( 'Settings', 'rapidcatalog-for-woocommerce' ); ?></h2>
                    </div>
                    <form id="rapidcatalog-settings-form" class="rapidcatalog-form">
                        <div class="rapidcatalog-field">
                            <label for="rapidcatalog-api-key"><?php esc_html_e( 'Unsplash App Access Key', 'rapidcatalog-for-woocommerce' ); ?></label>
                            <input type="password" id="rapidcatalog-api-key" name="unsplash_api_key"
                                   value="<?php echo esc_attr( $settings['unsplash_api_key'] ); ?>"
                                   placeholder="<?php esc_attr_e( 'Paste your Application Access Key here', 'rapidcatalog-for-woocommerce' ); ?>" />
                            <div class="rapidcatalog-help">
                                <p><?php esc_html_e( 'To get your Access Key:', 'rapidcatalog-for-woocommerce' ); ?></p>
                                <ol>
                                <li>
                                    <?php
                                    echo wp_kses(
                                        sprintf(
                                            /* translators: %s: URL to Unsplash developer applications page */
                                            __( 'Go to %s and log in', 'rapidcatalog-for-woocommerce' ),
                                            '<a href="https://unsplash.com/oauth/applications" target="_blank" rel="noopener">unsplash.com/oauth/applications</a>'
                                        ),
                                        array(
                                            'a' => array(
                                                'href'   => array(),
                                                'target' => array(),
                                                'rel'    => array(),
                                            ),
                                        )
                                    );
                                    ?>
                                </li>
                                    <li><?php esc_html_e( 'Click "New Application" and accept the API guidelines', 'rapidcatalog-for-woocommerce' ); ?></li>
                                    <li><?php esc_html_e( 'Copy the "Access Key" from your app\'s settings page', 'rapidcatalog-for-woocommerce' ); ?></li>
                                </ol>
                                <p class="rapidcatalog-help-note"><?php esc_html_e( '⚠️ Demo apps are limited to 50 requests/hour. Apply for Production to increase limits.', 'rapidcatalog-for-woocommerce' ); ?></p>
                            </div>
                        </div>

                        <div class="rapidcatalog-field">
                            <label for="rapidcatalog-categories"><?php esc_html_e( 'Categories', 'rapidcatalog-for-woocommerce' ); ?></label>
                            <input type="text" id="rapidcatalog-categories" name="categories"
                                   value="<?php echo esc_attr( $settings['categories'] ); ?>"
                                   placeholder="<?php esc_attr_e( 'Living Room, Workspace, Accessories, Lighting', 'rapidcatalog-for-woocommerce' ); ?>" />
                            <p class="rapidcatalog-help"><?php esc_html_e( 'Comma-separated list. Categories will be auto-created if they don\'t exist.', 'rapidcatalog-for-woocommerce' ); ?></p>
                        </div>

                        <div class="rapidcatalog-field-row">
                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-num-products"><?php esc_html_e( 'Number of Products', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <input type="number" id="rapidcatalog-num-products" name="num_products"
                                       value="<?php echo esc_attr( $settings['num_products'] ); ?>"
                                       min="1" max="500" />
                            </div>

                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-product-status"><?php esc_html_e( 'Product Status', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <select id="rapidcatalog-product-status" name="product_status">
                                    <option value="publish" <?php selected( $settings['product_status'], 'publish' ); ?>>
                                        <?php esc_html_e( 'Published', 'rapidcatalog-for-woocommerce' ); ?>
                                    </option>
                                    <option value="draft" <?php selected( $settings['product_status'], 'draft' ); ?>>
                                        <?php esc_html_e( 'Draft', 'rapidcatalog-for-woocommerce' ); ?>
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="rapidcatalog-field-row">
                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-product-type"><?php esc_html_e( 'Product Type', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <select id="rapidcatalog-product-type" name="product_type">
                                    <option value="mixed" <?php selected( $settings['product_type'], 'mixed' ); ?>><?php esc_html_e( 'Mixed (Variable & Simple)', 'rapidcatalog-for-woocommerce' ); ?></option>
                                    <option value="simple" <?php selected( $settings['product_type'], 'simple' ); ?>><?php esc_html_e( 'Simple Only', 'rapidcatalog-for-woocommerce' ); ?></option>
                                    <option value="variable" <?php selected( $settings['product_type'], 'variable' ); ?>><?php esc_html_e( 'Variable Only', 'rapidcatalog-for-woocommerce' ); ?></option>
                                </select>
                            </div>

                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-gallery-images"><?php esc_html_e( 'Gallery Images', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <input type="number" id="rapidcatalog-gallery-images" name="gallery_images_count"
                                       value="<?php echo esc_attr( $settings['gallery_images_count'] ); ?>"
                                       min="0" max="10" />
                                <p class="rapidcatalog-help" style="margin-top: 5px;"><?php esc_html_e( 'Add extra images to product gallery.', 'rapidcatalog-for-woocommerce' ); ?></p>
                            </div>
                        </div>

                        <div class="rapidcatalog-field-row">
                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-price-min"><?php esc_html_e( 'Min Price ($)', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <input type="number" id="rapidcatalog-price-min" name="price_min"
                                       value="<?php echo esc_attr( $settings['price_min'] ); ?>"
                                       min="0" step="0.01" />
                            </div>

                            <div class="rapidcatalog-field">
                                <label for="rapidcatalog-price-max"><?php esc_html_e( 'Max Price ($)', 'rapidcatalog-for-woocommerce' ); ?></label>
                                <input type="number" id="rapidcatalog-price-max" name="price_max"
                                       value="<?php echo esc_attr( $settings['price_max'] ); ?>"
                                       min="0" step="0.01" />
                            </div>
                        </div>

                        <div class="rapidcatalog-actions">
                            <button type="submit" class="button button-primary rapidcatalog-btn" id="rapidcatalog-save-btn">
                                <?php esc_html_e( 'Save Settings', 'rapidcatalog-for-woocommerce' ); ?>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Generator Card -->
                <div class="rapidcatalog-card">
                    <div class="rapidcatalog-card-header">
                        <h2><?php esc_html_e( 'Generate Products', 'rapidcatalog-for-woocommerce' ); ?></h2>
                    </div>
                    <div class="rapidcatalog-generator">
                        <div class="rapidcatalog-progress-section" id="rapidcatalog-progress-section" style="display: none;">
                            <div class="rapidcatalog-progress-bar-wrap">
                                <div class="rapidcatalog-progress-bar" id="rapidcatalog-progress-bar" style="width: 0%;">
                                    <span id="rapidcatalog-progress-text">0%</span>
                                </div>
                            </div>
                            <p class="rapidcatalog-progress-info" id="rapidcatalog-progress-info"></p>
                        </div>

                        <div class="rapidcatalog-status-message" id="rapidcatalog-status-message" style="display: none;"></div>

                        <div class="rapidcatalog-actions">
                            <button type="button" class="button button-primary button-hero rapidcatalog-btn rapidcatalog-btn-generate" id="rapidcatalog-generate-btn">
                                <span class="dashicons dashicons-admin-generic rapidcatalog-spin" style="display:none;"></span>
                                <?php esc_html_e( '🚀 Generate Products', 'rapidcatalog-for-woocommerce' ); ?>
                            </button>
                            <button type="button" class="button button-secondary rapidcatalog-btn" id="rapidcatalog-cancel-btn" style="display: none;">
                                <?php esc_html_e( 'Cancel', 'rapidcatalog-for-woocommerce' ); ?>
                            </button>
                        </div>

                        <div class="rapidcatalog-info-box">
                            <p><strong><?php esc_html_e( 'How it works:', 'rapidcatalog-for-woocommerce' ); ?></strong></p>
                            <ol>
                                <li><?php esc_html_e( 'Configure your settings and save them first.', 'rapidcatalog-for-woocommerce' ); ?></li>
                                <li><?php esc_html_e( 'Click "Generate Products" to start background generation.', 'rapidcatalog-for-woocommerce' ); ?></li>
                                <li><?php esc_html_e( 'Products are created in batches of 5 to avoid timeouts.', 'rapidcatalog-for-woocommerce' ); ?></li>
                                <li><?php esc_html_e( 'Images are fetched from Unsplash based on category names.', 'rapidcatalog-for-woocommerce' ); ?></li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    // ─── AJAX Handlers ───────────────────────────────────────────────────────

    /**
     * AJAX: Save settings.
     */
    public function ajax_save_settings() {
        check_ajax_referer( 'rapidcatalog_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        $settings = array(
            'unsplash_api_key' => sanitize_text_field( wp_unslash( $_POST['unsplash_api_key'] ?? '' ) ),
            'categories'       => sanitize_text_field( wp_unslash( $_POST['categories'] ?? '' ) ),
            'num_products'         => absint( wp_unslash( $_POST['num_products'] ?? 10 ) ),
            'price_min'            => floatval( wp_unslash( $_POST['price_min'] ?? 10 ) ),
            'price_max'            => floatval( wp_unslash( $_POST['price_max'] ?? 200 ) ),
            'product_status'       => in_array( wp_unslash( $_POST['product_status'] ?? '' ), array( 'publish', 'draft' ), true )
                                        ? sanitize_text_field( wp_unslash( $_POST['product_status'] ) ) : 'publish',
            'product_type'         => in_array( wp_unslash( $_POST['product_type'] ?? '' ), array( 'mixed', 'simple', 'variable' ), true )
                                        ? sanitize_text_field( wp_unslash( $_POST['product_type'] ) ) : 'mixed',
            'gallery_images_count' => absint( wp_unslash( $_POST['gallery_images_count'] ?? 2 ) ),
        );

        // Validate price range.
        if ( $settings['price_min'] > $settings['price_max'] ) {
            $tmp                   = $settings['price_min'];
            $settings['price_min'] = $settings['price_max'];
            $settings['price_max'] = $tmp;
        }

        update_option( self::OPTION_KEY, $settings );

        RapidCatalog_Logger::info( 'Settings saved by admin.' );

        wp_send_json_success( array( 'message' => __( 'Settings saved successfully.', 'rapidcatalog-for-woocommerce' ) ) );
    }

    /**
     * AJAX: Start product generation.
     */
    public function ajax_generate() {
        check_ajax_referer( 'rapidcatalog_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        // Check if already running.
        $progress = RapidCatalog_Scheduler::get_progress();
        if ( 'running' === ( $progress['status'] ?? '' ) ) {
            wp_send_json_error( array( 'message' => __( 'Generation is already in progress.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        $settings = $this->get_settings();

        if ( empty( $settings['categories'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Please configure categories first.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        $scheduler = new RapidCatalog_Scheduler();
        $result    = $scheduler->schedule_generation( $settings['num_products'], $settings );

        if ( ! $result ) {
            wp_send_json_error( array( 'message' => __( 'Failed to start generation.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        wp_send_json_success( array(
            'message'  => __( 'Product generation started!', 'rapidcatalog-for-woocommerce' ),
            'progress' => RapidCatalog_Scheduler::get_progress(),
        ) );
    }

    /**
     * AJAX: Get generation progress (and process next batch if running).
     *
     * This endpoint serves double duty: it returns progress AND processes
     * the next batch of products when generation is active. This eliminates
     * the need for WP-Cron, which is unreliable in many environments.
     */
    public function ajax_progress() {
        check_ajax_referer( 'rapidcatalog_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        $progress = RapidCatalog_Scheduler::get_progress();

        // If generation is running, process the next batch.
        if ( 'running' === ( $progress['status'] ?? '' ) ) {
            $scheduler = new RapidCatalog_Scheduler();
            $progress  = $scheduler->process_batch();
        }

        wp_send_json_success( $progress );
    }

    /**
     * AJAX: Cancel generation.
     */
    public function ajax_cancel() {
        check_ajax_referer( 'rapidcatalog_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rapidcatalog-for-woocommerce' ) ) );
        }

        RapidCatalog_Scheduler::cancel();

        wp_send_json_success( array( 'message' => __( 'Generation cancelled.', 'rapidcatalog-for-woocommerce' ) ) );
    }
}
