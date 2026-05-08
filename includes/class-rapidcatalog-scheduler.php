<?php
/**
 * Scheduler / Queue handler for RapidCatalog for WooCommerce.
 *
 * Uses AJAX-driven batch processing instead of WP-Cron for maximum
 * compatibility across all hosting environments (Docker, local, etc.).
 *
 * Flow:
 *  1. Admin clicks "Generate" → AJAX stores queue + sets status to "running"
 *  2. Admin JS polls progress endpoint which also processes the next batch
 *  3. Each poll processes BATCH_SIZE products, then returns updated progress
 *  4. When queue is empty, status is set to "complete"
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_Scheduler {

    /**
     * Batch size — number of products per AJAX tick.
     *
     * @var int
     */
    const BATCH_SIZE = 3;

    /**
     * Initialize the queue for product generation.
     *
     * @param int   $total    Total number of products to generate.
     * @param array $settings Generation settings (categories, prices, etc.).
     * @return bool True on success.
     */
    public function schedule_generation( $total, $settings ) {
        $categories = isset( $settings['categories'] ) ? $settings['categories'] : '';
        $cat_array  = array_map( 'trim', explode( ',', $categories ) );
        $cat_array  = array_filter( $cat_array );

        if ( empty( $cat_array ) ) {
            RapidCatalog_Logger::error( 'No categories configured for generation.' );
            return false;
        }

        // Build queue: distribute products evenly across categories.
        $queue = array();
        for ( $i = 0; $i < $total; $i++ ) {
            $queue[] = array(
                'category' => $cat_array[ $i % count( $cat_array ) ],
                'settings' => $settings,
            );
        }

        // Store queue and progress.
        update_option( 'rapidcatalog_queue', $queue, false );
        update_option( 'rapidcatalog_progress', array(
            'total'     => $total,
            'completed' => 0,
            'status'    => 'running',
        ) );

        RapidCatalog_Logger::info( "Queued generation of {$total} products across " . count( $cat_array ) . ' categories.' );

        return true;
    }

    /**
     * Process the next batch of products from the queue.
     *
     * Called via AJAX on each progress poll.
     *
     * @return array Updated progress data.
     */
    public function process_batch() {
        $queue    = get_option( 'rapidcatalog_queue', array() );
        $progress = get_option( 'rapidcatalog_progress', array() );

        if ( empty( $queue ) || 'running' !== ( $progress['status'] ?? '' ) ) {
            $this->complete_generation();
            return self::get_progress();
        }

        $generator = new RapidCatalog_Product_Generator();
        $batch     = array_splice( $queue, 0, self::BATCH_SIZE );

        foreach ( $batch as $item ) {
            $result = $generator->create_product( $item['category'], $item['settings'] );

            if ( is_wp_error( $result ) ) {
                RapidCatalog_Logger::error( 'Batch item failed: ' . $result->get_error_message() );
            }

            // Update completed count.
            $progress['completed'] = ( $progress['completed'] ?? 0 ) + 1;
            update_option( 'rapidcatalog_progress', $progress );
        }

        // Update remaining queue.
        update_option( 'rapidcatalog_queue', $queue, false );

        // Complete if no more items.
        if ( empty( $queue ) ) {
            $this->complete_generation();
        } else {
            RapidCatalog_Logger::info( sprintf(
                'Batch complete. %d/%d done. %d remaining.',
                $progress['completed'],
                $progress['total'],
                count( $queue )
            ) );
        }

        return self::get_progress();
    }

    /**
     * Mark generation as complete.
     */
    private function complete_generation() {
        $progress           = get_option( 'rapidcatalog_progress', array() );
        $progress['status'] = 'complete';
        update_option( 'rapidcatalog_progress', $progress );
        delete_option( 'rapidcatalog_queue' );

        RapidCatalog_Logger::info( 'Product generation complete. Total: ' . ( $progress['completed'] ?? 0 ) );
    }

    /**
     * Get current generation progress.
     *
     * @return array Progress data.
     */
    public static function get_progress() {
        return get_option( 'rapidcatalog_progress', array(
            'total'     => 0,
            'completed' => 0,
            'status'    => 'idle',
        ) );
    }

    /**
     * Cancel an in-progress generation.
     */
    public static function cancel() {
        delete_option( 'rapidcatalog_queue' );
        update_option( 'rapidcatalog_progress', array(
            'total'     => 0,
            'completed' => 0,
            'status'    => 'idle',
        ) );

        RapidCatalog_Logger::info( 'Product generation cancelled by admin.' );
    }
}
