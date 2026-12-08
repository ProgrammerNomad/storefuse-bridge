<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings - thin wrapper around wp_options.
 *
 * All plugin-managed settings live under the 'storefuse_bridge_settings' option key
 * as a single serialised array. Module enabled/disabled flags use the same key.
 */
class StoreFuse_Bridge_Settings {

    private const OPTION_KEY = 'storefuse_bridge_settings';

    /** In-memory cache so we don't hit the DB multiple times per request. */
    private static ?array $cache = null;

    /**
     * Read a setting value.
     *
     * @param string $key     Dot-notation supported (e.g. 'header.announcement_bar_text')
     * @param mixed  $default Returned when key is missing
     */
    public static function get( string $key, mixed $default = null ): mixed {
        $settings = self::all();

        // Support dot-notation
        $parts = explode( '.', $key );
        $value = $settings;
        foreach ( $parts as $part ) {
            if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
                return $default;
            }
            $value = $value[ $part ];
        }
        return $value;
    }

    /**
     * Write one or more settings.
     *
     * @param array $values Flat or nested array of key => value pairs
     */
    public static function set( array $values ): void {
        // Initialize the raw cache, but never persist translated display values.
        self::all();
        $settings = self::$cache;
        foreach ( $values as $key => $value ) {
            $settings[ $key ] = $value;
        }
        update_option( self::OPTION_KEY, $settings );
        self::$cache = $settings;
    }

    /**
     * Return all settings as a flat array.
     */
    public static function all(): array {
        if ( self::$cache === null ) {
            $stored   = (array) get_option( self::OPTION_KEY, [] );
            $settings = array_merge( self::defaults(), $stored );

            // Legacy single "content" toggle → posts + reviews module IDs.
            if ( array_key_exists( 'module_content_enabled', $settings ) ) {
                $legacy = (bool) $settings['module_content_enabled'];
                if ( ! array_key_exists( 'module_posts_enabled', $stored ) ) {
                    $settings['module_posts_enabled'] = $legacy;
                }
                if ( ! array_key_exists( 'module_reviews_enabled', $stored ) ) {
                    $settings['module_reviews_enabled'] = $legacy;
                }
            }

            // Legacy password reset path key → storefront_reset_path.
            if ( ! array_key_exists( 'storefront_reset_path', $stored ) ) {
                if ( array_key_exists( 'password_reset_path', $stored ) ) {
                    $settings['storefront_reset_path'] = $stored['password_reset_path'];
                } elseif ( array_key_exists( 'password_reset_path', $settings ) ) {
                    $settings['storefront_reset_path'] = $settings['password_reset_path'];
                }
            }

            self::$cache = $settings;
        }
        return class_exists( 'StoreFuse_Bridge_Multilingual_Strings' )
            ? StoreFuse_Bridge_Multilingual_Strings::settings( self::$cache ) : self::$cache;
    }

    /**
     * Delete all plugin settings. Called on uninstall.
     */
    public static function delete_all(): void {
        delete_option( self::OPTION_KEY );
        self::$cache = null;
    }

    /**
     * Reset the in-memory cache (used in tests or after direct DB manipulation).
     */
    public static function reset_cache(): void {
        self::$cache = null;
    }

    /**
     * Default values for first-time installs.
     */
    public static function defaults(): array {
        return [
            // Announcement bar
            'announcement_bar_enabled'  => true,
            'announcement_bar_text'     => '',
            'announcement_bar_bg_color' => '#E85D04',
            'announcement_bar_link'     => '',

            // Store policies
            'return_policy_days'             => 7,
            'free_shipping_threshold_label'  => '',
            'free_shipping_threshold_amount' => 0,

            // Trust badges (JSON-encoded array of objects)
            'trust_badges' => [],

            // Social links
            'social_instagram' => '',
            'social_facebook'  => '',
            'social_twitter'   => '',
            'social_youtube'   => '',
            'social_pinterest' => '',
            'social_whatsapp'  => '',

            // Module toggles (all on by default except ISR webhooks)
            'module_settings_enabled'   => true,
            'module_products_enabled'   => true,
            'module_categories_enabled' => true,
            'module_search_enabled'     => true,
            'module_attributes_enabled' => true,
            'module_tags_enabled'       => true,
            'module_cart_enabled'       => true,
            'module_checkout_enabled'   => true,
            'module_account_enabled'    => true,
            'module_orders_enabled'     => true,
            'module_addresses_enabled'  => true,
            'module_wishlist_enabled'   => true,
            'module_reviews_enabled'    => true,
            'module_posts_enabled'      => true,
            'module_utils_enabled'      => true,
            'module_downloads_enabled'  => true,
            'module_webhooks_enabled'   => false,

            // Checkout
            'checkout_mode'            => 'redirect',
            'checkout_redirect_label'  => 'Proceed to Checkout',
            'checkout_page_url'        => '',

            // Storefront connection (for webhooks / ISR)
            'storefront_url'              => '',
            'storefront_reset_path'       => '/reset-password',
            'storefront_revalidate_path'  => '/api/revalidate',
            'revalidation_secret'       => '',
            'primary_client'              => 'other',

            // CORS (browser clients)
            'cors_enabled'          => false,
            'cors_allowed_origins'  => '',

            // Homepage - featured categories (JSON array)
            'featured_categories' => [],

            // Homepage product sections
            'homepage_best_sellers_heading'  => 'Best Sellers',
            'homepage_best_sellers_source' => 'best-selling',
            'homepage_best_sellers_count'  => 8,
            'homepage_best_sellers_ids'    => '',

            'homepage_new_arrivals_heading'   => 'New Arrivals',
            'homepage_new_arrivals_count'     => 8,
            'homepage_new_arrivals_category'  => '',

            'homepage_promo_banner_enabled'  => false,
            'homepage_promo_banner_headline' => '',
            'homepage_promo_banner_body'     => '',
            'homepage_promo_banner_cta_label'  => '',
            'homepage_promo_banner_cta_href'   => '',
            'homepage_promo_banner_bg_color'   => '#1e293b',
        ] + StoreFuse_Bridge_App_Ui::settings_defaults();
    }
}
