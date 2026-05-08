<?php
/**
 * Logger utility for RapidCatalog for WooCommerce.
 *
 * Writes log entries to wp-content/uploads/rapidcatalog-logs/rapidcatalog-{date}.log
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_Logger {

    /**
     * Log directory path.
     *
     * @var string
     */
    private static $log_dir = '';

    /**
     * Get the log directory path, creating it if necessary.
     *
     * @return string
     */
    private static function get_log_dir() {
        if ( empty( self::$log_dir ) ) {
            $upload_dir   = wp_upload_dir();
            self::$log_dir = trailingslashit( $upload_dir['basedir'] ) . 'rapidcatalog-logs';
        }

        if ( ! file_exists( self::$log_dir ) ) {
            wp_mkdir_p( self::$log_dir );

            // Protect log directory with .htaccess.
            $htaccess = self::$log_dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                file_put_contents( $htaccess, 'deny from all' ); // phpcs:ignore
            }
        }

        return self::$log_dir;
    }

    /**
     * Write a log entry.
     *
     * @param string $message Log message.
     * @param string $level   Log level: info, warning, error.
     */
    public static function log( $message, $level = 'info' ) {
        $log_dir  = self::get_log_dir();
        $log_file = $log_dir . '/rapidcatalog-' . gmdate( 'Y-m-d' ) . '.log';

        $timestamp = gmdate( 'Y-m-d H:i:s' );
        $level     = strtoupper( $level );
        $entry     = sprintf( "[%s] [%s] %s\n", $timestamp, $level, $message );

        file_put_contents( $log_file, $entry, FILE_APPEND | LOCK_EX ); // phpcs:ignore
    }

    /**
     * Shortcut: log info-level message.
     *
     * @param string $message Log message.
     */
    public static function info( $message ) {
        self::log( $message, 'info' );
    }

    /**
     * Shortcut: log warning-level message.
     *
     * @param string $message Log message.
     */
    public static function warning( $message ) {
        self::log( $message, 'warning' );
    }

    /**
     * Shortcut: log error-level message.
     *
     * @param string $message Log message.
     */
    public static function error( $message ) {
        self::log( $message, 'error' );
    }
}
