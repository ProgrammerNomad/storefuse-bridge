<?php
defined( 'ABSPATH' ) || exit;

/** Merchant copy only. Configuration, URLs, IDs and secrets are never registered as strings. */
class StoreFuse_Bridge_Multilingual_Strings {
    private const DOMAIN = 'StoreFuse storefront';
    private const KEYS = [
        'announcement_bar_text', 'free_shipping_threshold_label', 'checkout_redirect_label',
        'hero_badge_text', 'hero_headline', 'hero_headline_highlight', 'hero_subheadline',
        'hero_cta_primary_label', 'hero_cta_secondary_label', 'hero_rating_text', 'hero_shipping_text',
        'homepage_best_sellers_heading', 'homepage_new_arrivals_heading', 'homepage_promo_banner_headline',
        'homepage_promo_banner_body', 'homepage_promo_banner_cta_label', 'app_ui_shop_title',
        'app_ui_search_placeholder', 'app_ui_search_trending_terms',
    ];

    public static function init(): void {
        add_action( 'admin_init', [ self::class, 'register_existing' ] );
        add_action( 'update_option_storefuse_bridge_settings', [ self::class, 'register_updated' ], 20, 2 );
    }

    public static function register_existing(): void {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            self::register_updated( [], StoreFuse_Bridge_Settings::all() );
        }
    }

    public static function register_updated( mixed $old, mixed $settings ): void {
        if ( ! StoreFuse_Bridge_Multilingual::available() || ( ! defined( 'WPML_ST_VERSION' ) && ! defined( 'ICL_STRING_TRANSLATION_VERSION' ) ) ) {
            return;
        }
        $strings = self::map( (array) $settings );
        $hash = md5( (string) wp_json_encode( $strings ) );
        if ( get_option( 'sfb_wpml_strings_hash' ) === $hash ) {
            return;
        }
        foreach ( $strings as $key => $value ) {
            if ( $value !== '' ) {
                do_action( 'wpml_register_single_string', self::DOMAIN, $key, $value, false,
                    apply_filters( 'wpml_default_language', null ) );
            }
        }
        update_option( 'sfb_wpml_strings_hash', $hash, false );
        StoreFuse_Bridge_Cache::flush_all();
    }

    private static function map( array $settings ): array {
        $strings = [];
        foreach ( self::KEYS as $key ) {
            if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
                $strings[ $key ] = $settings[ $key ];
            }
        }
        foreach ( StoreFuse_Bridge_Settings_Sanitizer::parse_trust_badges( $settings['trust_badges'] ?? [] ) as $row ) {
            foreach ( [ 'title', 'description' ] as $field ) {
                $strings[ 'trust_' . $field . '_' . md5( $row[ $field ] ) ] = $row[ $field ];
            }
        }
        foreach ( StoreFuse_Bridge_Settings_Sanitizer::parse_featured_categories( $settings['featured_categories'] ?? [] ) as $row ) {
            $strings[ 'featured_category_' . $row['term_id'] ] = $row['label'];
        }
        return $strings;
    }

    private static function translate( string $key, string $text ): string {
        if ( $text === '' ) {
            return '';
        }
        return (string) apply_filters( 'wpml_translate_single_string', $text, self::DOMAIN, $key,
            StoreFuse_Bridge_Multilingual::current_language() );
    }

    public static function settings( array $settings ): array {
        if ( StoreFuse_Bridge_Multilingual::current_language() === null ) {
            return $settings;
        }
        foreach ( self::KEYS as $key ) {
            if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
                $settings[ $key ] = self::translate( $key, $settings[ $key ] );
            }
        }
        $badges = StoreFuse_Bridge_Settings_Sanitizer::parse_trust_badges( $settings['trust_badges'] ?? [] );
        foreach ( $badges as &$row ) {
            foreach ( [ 'title', 'description' ] as $field ) {
                $row[ $field ] = self::translate( 'trust_' . $field . '_' . md5( $row[ $field ] ), $row[ $field ] );
            }
        }
        unset( $row );
        $settings['trust_badges'] = $badges;
        $categories = StoreFuse_Bridge_Settings_Sanitizer::parse_featured_categories( $settings['featured_categories'] ?? [] );
        foreach ( $categories as &$row ) {
            $row['label'] = self::translate( 'featured_category_' . $row['term_id'], $row['label'] );
        }
        unset( $row );
        $settings['featured_categories'] = $categories;
        return $settings;
    }
}
