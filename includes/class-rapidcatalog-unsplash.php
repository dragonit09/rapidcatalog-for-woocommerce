<?php
/**
 * Unsplash API service for RapidCatalog for WooCommerce.
 *
 * Implements the Unsplash API per official documentation:
 * https://unsplash.com/documentation
 *
 * Authentication: Public (Client-ID via Authorization header)
 * Endpoints used:
 *   - GET /search/photos     — search by keyword
 *   - GET /photos/random     — get random photo with optional query filter
 *   - GET /photos/:id/download — trigger download tracking (API guideline requirement)
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RapidCatalog_Unsplash {

    /**
     * Unsplash API base URL.
     *
     * @var string
     */
    private const API_BASE = 'https://api.unsplash.com';

    /**
     * API version.
     *
     * @var string
     */
    private const API_VERSION = 'v1';

    /**
     * Application Access Key (Client-ID).
     *
     * @var string
     */
    private $access_key;

    /**
     * Constructor.
     *
     * @param string $access_key Unsplash Application Access Key.
     */
    public function __construct( $access_key = '' ) {
        if ( empty( $access_key ) ) {
            $settings         = get_option( 'rapidcatalog_settings', array() );
            $this->access_key = isset( $settings['unsplash_api_key'] ) ? $settings['unsplash_api_key'] : '';
        } else {
            $this->access_key = $access_key;
        }
    }

    /**
     * Build standard request headers for Unsplash API.
     *
     * Per docs: Authorization via "Client-ID ACCESS_KEY" header
     * and Accept-Version header for API versioning.
     *
     * @return array
     */
    private function get_headers() {
        return array(
            'Authorization'  => 'Client-ID ' . $this->access_key,
            'Accept-Version' => self::API_VERSION,
            'Accept'         => 'application/json',
        );
    }

    /**
     * Make a GET request to the Unsplash API.
     *
     * @param string $endpoint API endpoint path (e.g. "/search/photos").
     * @param array  $params   Query parameters.
     * @return array|WP_Error  Decoded JSON response or WP_Error.
     */
    private function api_get( $endpoint, $params = array() ) {
        if ( empty( $this->access_key ) ) {
            RapidCatalog_Logger::warning( 'Unsplash Access Key is not configured.' );
            return new WP_Error(
                'rapidcatalog_no_api_key',
                __( 'Unsplash Access Key is not configured. Please add your Application Access Key in settings.', 'rapidcatalog-for-woocommerce' )
            );
        }

        $url = add_query_arg( $params, self::API_BASE . $endpoint );

        $response = wp_remote_get( $url, array(
            'timeout' => 30,
            'headers' => $this->get_headers(),
        ) );

        if ( is_wp_error( $response ) ) {
            RapidCatalog_Logger::error( 'Unsplash API request failed: ' . $response->get_error_message() );
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( $code < 200 || $code >= 300 ) {
            $error_data = json_decode( $body, true );
            $error_msg  = '';

            // Unsplash returns errors as { "errors": ["message1", "message2"] }
            if ( isset( $error_data['errors'] ) && is_array( $error_data['errors'] ) ) {
                $error_msg = implode( '; ', $error_data['errors'] );
            } else {
                $error_msg = $body;
            }

            RapidCatalog_Logger::error( "Unsplash API HTTP {$code}: {$error_msg}" );
            return new WP_Error(
                'rapidcatalog_unsplash_error',
                /* translators: 1: HTTP status code, 2: error message */
                sprintf( __( 'Unsplash API error (HTTP %1$d): %2$s', 'rapidcatalog-for-woocommerce' ), $code, $error_msg )
            );
        }

        return json_decode( $body, true );
    }

    /**
     * Search photos by keyword.
     *
     * Uses: GET /search/photos
     *
     * @param string $query       Search query.
     * @param int    $per_page    Results per page (1-30, default 1).
     * @param string $orientation Orientation filter: landscape, portrait, squarish.
     * @return array|WP_Error     Search results or WP_Error.
     */
    public function search_photos( $query, $per_page = 1, $orientation = 'landscape' ) {
        $params = array(
            'query'          => $query,
            'per_page'       => $per_page,
            'orientation'    => $orientation,
            'content_filter' => 'high',
            'order_by'       => 'relevant',
        );

        return $this->api_get( '/search/photos', $params );
    }

    /**
     * Get a random photo, optionally filtered by query.
     *
     * Uses: GET /photos/random
     *
     * @param string $query       Optional search query to filter results.
     * @param string $orientation Orientation: landscape, portrait, squarish.
     * @return array|WP_Error     Photo object or WP_Error.
     */
    public function get_random_photo( $query = '', $orientation = 'landscape' ) {
        $params = array(
            'orientation'    => $orientation,
            'content_filter' => 'high',
        );

        if ( ! empty( $query ) ) {
            $params['query'] = $query;
        }

        return $this->api_get( '/photos/random', $params );
    }

    /**
     * Trigger a download event for a photo.
     *
     * Per API guidelines, you MUST call this endpoint every time your
     * application downloads/uses a photo.
     *
     * Uses: GET /photos/:id/download
     *
     * @param string $photo_id     Photo ID.
     * @param string $download_url Optional. The download_location URL from photo response.
     */
    public function track_download( $photo_id, $download_url = '' ) {
        if ( ! empty( $download_url ) ) {
            // Use the download_location URL directly (as recommended by docs).
            wp_remote_get( $download_url, array(
                'timeout' => 10,
                'headers' => $this->get_headers(),
            ) );
        } else {
            // Fallback: construct the URL.
            $this->api_get( '/photos/' . sanitize_text_field( $photo_id ) . '/download' );
        }

        RapidCatalog_Logger::info( "Tracked download for photo: {$photo_id}" );
    }

    /**
     * Fetch a product image URL from Unsplash.
     *
     * Strategy: Try /photos/random first (better variety), fall back to /search/photos.
     *
     * @param string $query Search query (e.g. "workspace desk").
     * @return array|WP_Error Array with 'url', 'photo_id', 'download_location' on success, WP_Error on failure.
     */
    public function fetch_image( $query ) {
        // Attempt 1: Random photo with query filter.
        $photo = $this->get_random_photo( $query );

        // Attempt 2: Fall back to search if random fails.
        if ( is_wp_error( $photo ) ) {
            RapidCatalog_Logger::info( "Random photo failed for '{$query}', trying search endpoint." );

            $search = $this->search_photos( $query );

            if ( is_wp_error( $search ) ) {
                return $search;
            }

            if ( empty( $search['results'][0] ) ) {
                RapidCatalog_Logger::warning( "No Unsplash results for query: {$query}" );
                /* translators: %s: search query */
                return new WP_Error( 'rapidcatalog_no_results', sprintf( __( 'No images found for "%s".', 'rapidcatalog-for-woocommerce' ), $query ) );
            }

            $photo = $search['results'][0];
        }

        // Extract image URL (prefer 'regular' size — 1080px wide).
        if ( empty( $photo['urls']['regular'] ) ) {
            return new WP_Error( 'rapidcatalog_no_image_url', __( 'Unsplash response missing image URL.', 'rapidcatalog-for-woocommerce' ) );
        }

        $result = array(
            'url'               => $photo['urls']['regular'],
            'photo_id'          => $photo['id'] ?? '',
            'download_location' => $photo['links']['download_location'] ?? '',
            'photographer'      => $photo['user']['name'] ?? '',
            'photographer_url'  => $photo['user']['links']['html'] ?? '',
        );

        RapidCatalog_Logger::info( "Fetched Unsplash image for '{$query}': photo {$result['photo_id']} by {$result['photographer']}" );

        return $result;
    }

    /**
     * Fetch multiple product images from Unsplash at once for gallery.
     *
     * @param string $query Search query.
     * @param int    $count Number of images to fetch.
     * @return array|WP_Error Array of image data arrays on success, WP_Error on failure.
     */
    public function fetch_images_batch( $query, $count ) {
        $count = max( 1, min( 30, (int) $count ) );

        $params = array(
            'orientation'    => 'landscape',
            'content_filter' => 'high',
            'count'          => $count,
        );
        if ( ! empty( $query ) ) {
            $params['query'] = $query;
        }

        $photos = $this->api_get( '/photos/random', $params );

        if ( is_wp_error( $photos ) ) {
            return $photos; // Can't easily fallback to search with multiple random results seamlessly, just return error.
        }

        // Unsplash returns a single object if count=1 occasionally or an array if count>1.
        if ( isset( $photos['id'] ) ) {
            $photos = array( $photos );
        }

        if ( empty( $photos ) || ! is_array( $photos ) ) {
            /* translators: %s: search query */
            return new WP_Error( 'rapidcatalog_no_results', sprintf( __( 'No images found for "%s".', 'rapidcatalog-for-woocommerce' ), $query ) );
        }

        $results = array();
        foreach ( $photos as $photo ) {
            if ( empty( $photo['urls']['regular'] ) ) {
                continue;
            }
            $results[] = array(
                'url'               => $photo['urls']['regular'],
                'photo_id'          => $photo['id'] ?? '',
                'download_location' => $photo['links']['download_location'] ?? '',
                'photographer'      => $photo['user']['name'] ?? '',
                'photographer_url'  => $photo['user']['links']['html'] ?? '',
            );
        }

        RapidCatalog_Logger::info( "Fetched " . count( $results ) . " Unsplash images for '{$query}'" );

        return $results;
    }

    /**
     * Download an image from URL and attach it to a post as featured image.
     *
     * @param string $image_url Remote image URL.
     * @param int    $post_id   Post ID to attach the image to.
     * @param string $alt_text  Optional alt text for the image.
     * @return int|WP_Error Attachment ID on success, WP_Error on failure.
     */
    public function sideload_image( $image_url, $post_id, $alt_text = '' ) {
        // Ensure required functions are available.
        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        // Download temp file.
        $tmp = download_url( $image_url, 60 );
        if ( is_wp_error( $tmp ) ) {
            RapidCatalog_Logger::error( 'Failed to download image: ' . $tmp->get_error_message() );
            return $tmp;
        }

        // Prepare file array.
        $file_array = array(
            'name'     => 'rapidcatalog-product-' . uniqid() . '.jpg',
            'tmp_name' => $tmp,
        );

        // Sideload into media library.
        $attachment_id = media_handle_sideload( $file_array, $post_id );

        // Clean up temp file on failure.
        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $file_array['tmp_name'] ); // phpcs:ignore
            RapidCatalog_Logger::error( 'Failed to sideload image: ' . $attachment_id->get_error_message() );
            return $attachment_id;
        }

        // Set alt text if provided.
        if ( ! empty( $alt_text ) ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt_text ) );
        }

        // Set as featured image.
        set_post_thumbnail( $post_id, $attachment_id );

        RapidCatalog_Logger::info( "Attached image #{$attachment_id} to product #{$post_id}." );
        return $attachment_id;
    }

    /**
     * Fetch, track download, and attach image in one step.
     *
     * This is the main method used by the product generator.
     *
     * @param string $query   Search query for image.
     * @param int    $post_id Post ID to attach image to.
     * @return int|WP_Error Attachment ID or WP_Error.
     */
    public function fetch_and_attach( $query, $post_id ) {
        $image_data = $this->fetch_image( $query );

        if ( is_wp_error( $image_data ) ) {
            return $image_data;
        }

        // Trigger download tracking (required by Unsplash API guidelines).
        if ( ! empty( $image_data['photo_id'] ) ) {
            $this->track_download(
                $image_data['photo_id'],
                $image_data['download_location'] ?? ''
            );
        }

        // Sideload and attach.
        $alt_text = ! empty( $image_data['photographer'] )
            ? sprintf(
                /* translators: %s: photographer name */
                __( 'Photo by %s on Unsplash', 'rapidcatalog-for-woocommerce' ),
                $image_data['photographer']
            )
            : '';

        return $this->sideload_image( $image_data['url'], $post_id, $alt_text );
    }
}
