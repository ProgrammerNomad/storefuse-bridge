<?php
defined( 'ABSPATH' ) || exit;

/**
 * Settings Module
 *
 * GET /storefuse/v1/settings   - full site identity + store config + nav + social
 * GET /storefuse/v1/navigation - navigation menus only
 * GET /storefuse/v1/homepage   - homepage content block config
 *
 * All three endpoints are public and cached.
 * Cache is auto-invalidated by WC/WP save hooks registered in StoreFuse_Bridge_Cache.
 */
class StoreFuse_Bridge_Module_Settings extends StoreFuse_Bridge_Module {

    protected string $id = 'settings';

    // Cache durations
    private const SETTINGS_TTL  = 3600;  // 1 hour
    private const NAV_TTL       = 3600;  // 1 hour
    private const HOMEPAGE_TTL  = 900;   // 15 minutes

    public function register_routes(): void {
        register_rest_route( $this->namespace, '/settings', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_settings' ],
            'permission_callback' => [ 'StoreFuse_Bridge_Auth', 'public_permission' ],
        ] );

        register_rest_route( $this->namespace, '/navigation', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_navigation' ],
            'permission_callback' => [ 'StoreFuse_Bridge_Auth', 'public_permission' ],
        ] );

        register_rest_route( $this->namespace, '/homepage', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_homepage' ],
            'permission_callback' => [ 'StoreFuse_Bridge_Auth', 'public_permission' ],
        ] );
    }

    // ── GET /settings ────────────────────────────────────────────────────────

    public function get_settings( WP_REST_Request $request ): WP_REST_Response {
        $cached = StoreFuse_Bridge_Cache::get( StoreFuse_Bridge_Cache::settings_key() );

        if ( $cached !== null ) {
            $response = $this->success( $cached, 'storefuse.settings.v1' );
            StoreFuse_Bridge_Response::mark_cache_hit( $response );
            return StoreFuse_Bridge_Response::with_public_cache( $response, self::SETTINGS_TTL );
        }

        $data = [
            'site'         => $this->build_site_identity(),
            'app'          => [
                'primary_color' => StoreFuse_Bridge_Settings::get( 'app_primary_color', '#E85D04' ),
                'locale' => str_replace( '_', '-', get_locale() ),
                'privacy_url' => get_privacy_policy_url(),
                'terms_url' => wc_get_page_permalink( 'terms' ),
                'support_url' => StoreFuse_Bridge_Settings::get( 'app_support_url', '' ),
                'deletion_url' => add_query_arg( 'storefuse_account_deletion', '1', home_url( '/' ) ),
                'ui'          => StoreFuse_Bridge_App_Ui::build(),
            ],
            'store'        => $this->build_store_config(),
            'header'       => $this->build_header_config(),
            'trust_badges' => $this->build_trust_badges(),
            'social_links' => $this->build_social_links(),
            'navigation'   => $this->build_navigation(),
        ];

        /**
         * Filter the full settings response.
         *
         * @param array           $data
         * @param WP_REST_Request $request
         */
        $data = apply_filters( 'storefuse_bridge_settings_response', $data, $request );

        StoreFuse_Bridge_Cache::set( StoreFuse_Bridge_Cache::settings_key(), $data, self::SETTINGS_TTL );

        $response = $this->success( $data, 'storefuse.settings.v1' );
        return StoreFuse_Bridge_Response::with_public_cache( $response, self::SETTINGS_TTL );
    }

    // ── GET /navigation ──────────────────────────────────────────────────────

    public function get_navigation( WP_REST_Request $request ): WP_REST_Response {
        $cached = StoreFuse_Bridge_Cache::get( StoreFuse_Bridge_Cache::navigation_key() );

        if ( $cached !== null ) {
            $response = $this->success( $cached, 'storefuse.navigation.v1' );
            StoreFuse_Bridge_Response::mark_cache_hit( $response );
            return StoreFuse_Bridge_Response::with_public_cache( $response, self::NAV_TTL );
        }

        $data = $this->build_navigation();

        /**
         * Filter the navigation response.
         *
         * @param array           $data
         * @param WP_REST_Request $request
         */
        $data = apply_filters( 'storefuse_bridge_navigation_response', $data, $request );

        StoreFuse_Bridge_Cache::set( StoreFuse_Bridge_Cache::navigation_key(), $data, self::NAV_TTL );

        $response = $this->success( $data, 'storefuse.navigation.v1' );
        return StoreFuse_Bridge_Response::with_public_cache( $response, self::NAV_TTL );
    }

    // ── GET /homepage ────────────────────────────────────────────────────────

    public function get_homepage( WP_REST_Request $request ): WP_REST_Response {
        $cached = StoreFuse_Bridge_Cache::get( StoreFuse_Bridge_Cache::homepage_key() );

        if ( $cached !== null ) {
            $response = $this->success( $cached, 'storefuse.homepage.v1' );
            StoreFuse_Bridge_Response::mark_cache_hit( $response );
            return StoreFuse_Bridge_Response::with_public_cache( $response, self::HOMEPAGE_TTL );
        }

        $data = $this->build_homepage();

        /**
         * Filter the homepage response.
         * Can return a block array for the v2 Layout API format.
         *
         * @param array           $data
         * @param WP_REST_Request $request
         */
        $data = apply_filters( 'storefuse_bridge_homepage_response', $data, $request );

        StoreFuse_Bridge_Cache::set( StoreFuse_Bridge_Cache::homepage_key(), $data, self::HOMEPAGE_TTL );

        $response = $this->success( $data, 'storefuse.homepage.v1' );
        return StoreFuse_Bridge_Response::with_public_cache( $response, self::HOMEPAGE_TTL );
    }

    // ── Data builders ────────────────────────────────────────────────────────

    private function build_site_identity(): array {
        // Custom logo
        $logo_url     = null;
        $custom_logo  = get_theme_mod( 'custom_logo' );
        if ( $custom_logo ) {
            $logo_url = wp_get_attachment_image_url( $custom_logo, 'full' ) ?: null;
        }

        $site = [
            'name'        => get_bloginfo( 'name' ),
            'tagline'     => get_bloginfo( 'description' ),
            'url'         => get_site_url(),
            'logo_url'    => $logo_url,
            'favicon_url' => get_site_icon_url() ?: null,
        ];
        if ( apply_filters( 'storefuse_bridge_expose_admin_email', false ) ) {
            $site['admin_email'] = get_bloginfo( 'admin_email' );
        }
        return $site;
    }

    private function build_store_config(): array {
        // Free shipping threshold - read from WC free shipping method settings
        $free_shipping_threshold = (float) StoreFuse_Bridge_Settings::get( 'free_shipping_threshold_amount', 0 );
        $free_shipping_label     = (string) StoreFuse_Bridge_Settings::get( 'free_shipping_threshold_label', '' );

        // COD enabled - check active payment gateways
        $cod_enabled = false;
        if ( WC()->payment_gateways() ) {
            $gateways    = WC()->payment_gateways()->get_available_payment_gateways();
            $cod_enabled = array_key_exists( 'cod', $gateways );
        }

        return [
            'default_country'           => WC()->countries->get_base_country(),
            'currency'                  => get_woocommerce_currency(),
            'currency_symbol'           => get_woocommerce_currency_symbol(),
            'currency_position'         => get_option( 'woocommerce_currency_pos', 'left' ),
            'price_decimal_separator'   => wc_get_price_decimal_separator(),
            'price_thousand_separator'  => wc_get_price_thousand_separator(),
            'price_decimals'            => wc_get_price_decimals(),
            'prices_include_tax'        => wc_prices_include_tax(),
            'tax_display'               => get_option( 'woocommerce_tax_display_shop', 'excl' ),
            'free_shipping_threshold'   => $free_shipping_threshold,
            'free_shipping_label'       => $free_shipping_label,
            'return_policy_days'        => (int) StoreFuse_Bridge_Settings::get( 'return_policy_days', 7 ),
            'cod_enabled'               => $cod_enabled,
        ];
    }

    private function build_header_config(): array {
        return [
            'announcement_bar_enabled'  => (bool) StoreFuse_Bridge_Settings::get( 'announcement_bar_enabled', false ),
            'announcement_bar_text'     => (string) StoreFuse_Bridge_Settings::get( 'announcement_bar_text', '' ),
            'announcement_bar_bg_color' => (string) StoreFuse_Bridge_Settings::get( 'announcement_bar_bg_color', '#E85D04' ),
            'announcement_bar_link'     => (string) StoreFuse_Bridge_Settings::get( 'announcement_bar_link', '' ),
        ];
    }

    private function build_trust_badges(): array {
        $parsed = StoreFuse_Bridge_Settings_Sanitizer::parse_trust_badges(
            StoreFuse_Bridge_Settings::get( 'trust_badges', [] )
        );
        return array_values( array_filter( $parsed, static function ( array $badge ): bool {
            if ( ! $badge['enabled'] ) {
                return false;
            }
            return $badge['title'] !== '';
        } ) );
    }

    private function build_social_links(): array {
        $whatsapp = (string) StoreFuse_Bridge_Settings::get( 'social_whatsapp', '' );
        $whatsapp = $this->normalize_whatsapp_url( $whatsapp );

        return [
            'instagram' => StoreFuse_Bridge_Settings::get( 'social_instagram' ) ?: null,
            'facebook'  => StoreFuse_Bridge_Settings::get( 'social_facebook' )  ?: null,
            'twitter'   => StoreFuse_Bridge_Settings::get( 'social_twitter' )   ?: null,
            'youtube'   => StoreFuse_Bridge_Settings::get( 'social_youtube' )   ?: null,
            'pinterest' => StoreFuse_Bridge_Settings::get( 'social_pinterest' ) ?: null,
            'whatsapp'  => $whatsapp ?: null,
        ];
    }

    private function normalize_whatsapp_url( string $value ): string {
        $value = trim( $value );
        if ( $value === '' ) {
            return '';
        }
        if ( preg_match( '#^https?://#i', $value ) ) {
            return esc_url_raw( $value );
        }
        $digits = preg_replace( '/\D+/', '', $value );
        if ( $digits === '' ) {
            return '';
        }
        return 'https://wa.me/' . $digits;
    }

    private function build_navigation(): array {
        return [
            'main'       => $this->get_menu_items( 'storefuse-header' ),
            'footer'     => $this->get_menu_items( 'storefuse-footer' ),
            'categories' => $this->get_top_categories(),
        ];
    }

    /**
     * Read items from a registered WordPress nav menu location.
     * Falls back to an empty array if no menu is assigned.
     *
     * @param string $location  Theme menu location slug
     * @return array
     */
    private function get_menu_items( string $location ): array {
        $locations = get_nav_menu_locations();
        if ( empty( $locations[ $location ] ) ) {
            return [];
        }

        $menu_id = StoreFuse_Bridge_Multilingual::object_id( (int) $locations[ $location ], 'nav_menu' );
        if ( ! $menu_id ) {
            return [];
        }
        $menu  = wp_get_nav_menu_object( $menu_id );
        if ( ! $menu ) {
            return [];
        }

        $items = wp_get_nav_menu_items( $menu->term_id );
        if ( ! is_array( $items ) ) {
            return [];
        }

        $result = [];
        foreach ( $items as $item ) {
            $result[] = [
                'id'     => (int) $item->ID,
                'label'  => $item->title,
                'href'   => $this->make_relative_url( $item->url ),
                'target' => $item->target ?: '_self',
                'parent' => $item->menu_item_parent ? (int) $item->menu_item_parent : null,
            ];
        }
        return $result;
    }

    /**
     * Return the top-level product categories for the category navigation bar.
     */
    private function get_top_categories(): array {
        $terms = get_terms( [
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'parent'     => 0,
            'number'     => 12,
            'orderby'    => 'menu_order',
        ] );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return [];
        }

        $result = [];
        foreach ( $terms as $term ) {
            // Skip the WooCommerce built-in "Uncategorized" term
            if ( (int) $term->term_id === StoreFuse_Bridge_Multilingual::object_id( (int) get_option( 'default_product_cat', 0 ), 'product_cat' ) ) {
                continue;
            }

            $thumbnail_id = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
            $result[]     = [
                'id'        => (string) $term->term_id,
                'label'     => $term->name,
                'slug'      => $term->slug,
                'href'      => '/category/' . $term->slug,
                'image_url' => $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'medium' ) : null,
                'icon'      => (string) get_term_meta( $term->term_id, 'storefuse_icon', true ),
            ];
        }
        return $result;
    }

    private function build_homepage(): array {
        $s = StoreFuse_Bridge_Settings::all();

        $payload = [
            'announcement_bar' => [
                'enabled'  => (bool) ( $s['announcement_bar_enabled'] ?? false ),
                'text'     => (string) ( $s['announcement_bar_text'] ?? '' ),
                'bg_color' => (string) ( $s['announcement_bar_bg_color'] ?? '#E85D04' ),
                'link'     => (string) ( $s['announcement_bar_link'] ?? '' ),
            ],
            'hero' => [
                'badge_text'          => (string) ( $s['hero_badge_text'] ?? '' ),
                'headline'            => (string) ( $s['hero_headline'] ?? get_bloginfo( 'name' ) ),
                'headline_highlight'  => (string) ( $s['hero_headline_highlight'] ?? '' ),
                'subheadline'         => (string) ( $s['hero_subheadline'] ?? get_bloginfo( 'description' ) ),
                'cta_primary_label'   => (string) ( $s['hero_cta_primary_label'] ?? 'Shop Now' ),
                'cta_primary_href'    => (string) ( $s['hero_cta_primary_href'] ?? '/shop' ),
                'cta_secondary_label' => (string) ( $s['hero_cta_secondary_label'] ?? '' ),
                'cta_secondary_href'  => (string) ( $s['hero_cta_secondary_href'] ?? '' ),
                'image'               => $this->build_hero_image(),
                'rating_text'         => (string) ( $s['hero_rating_text'] ?? '' ),
                'shipping_text'       => (string) ( $s['hero_shipping_text'] ?? '' ),
            ],
            'featured_categories' => $this->build_featured_categories(),
            'trust_items'         => $this->build_trust_badges(),
            'best_sellers'        => $this->build_best_sellers_section(),
            'new_arrivals'        => $this->build_new_arrivals_section(),
            'promo_banner'        => $this->build_promo_banner_section(),
        ];

        return StoreFuse_Bridge_App_Ui::apply_homepage_layout( $payload );
    }

    private function build_hero_image(): ?array {
        $attachment_id = (int) StoreFuse_Bridge_Settings::get( 'hero_image_id', 0 );
        if ( ! $attachment_id ) {
            return null;
        }
        return StoreFuse_Bridge_Format::image( $attachment_id );
    }

    private function build_featured_categories(): array {
        $parsed = StoreFuse_Bridge_Settings_Sanitizer::parse_featured_categories(
            StoreFuse_Bridge_Settings::get( 'featured_categories', [] )
        );
        if ( $parsed === [] ) {
            return array_slice( $this->get_top_categories(), 0, 6 );
        }

        $result = [];
        foreach ( $parsed as $item ) {
            $term_id = StoreFuse_Bridge_Multilingual::object_id( (int) $item['term_id'], 'product_cat' );
            if ( ! $term_id ) {
                continue;
            }
            $term    = get_term( $term_id, 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) {
                continue;
            }
            $thumbnail_id = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
            $result[]     = [
                'id'        => (string) $term->term_id,
                'label'     => $item['label'] !== '' ? $item['label'] : $term->name,
                'slug'      => $term->slug,
                'href'      => '/category/' . $term->slug,
                'image_url' => $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'medium' ) : null,
                'icon'      => $item['icon'] !== '' ? $item['icon'] : (string) get_term_meta( $term->term_id, 'storefuse_icon', true ),
                'color'     => $item['color'],
            ];
        }

        return $result ?: array_slice( $this->get_top_categories(), 0, 6 );
    }

    private function build_best_sellers_section(): array {
        $s = StoreFuse_Bridge_Settings::all();
        return [
            'heading' => (string) ( $s['homepage_best_sellers_heading'] ?? 'Best Sellers' ),
            'source'  => (string) ( $s['homepage_best_sellers_source'] ?? 'best-selling' ),
            'count'   => (int) ( $s['homepage_best_sellers_count'] ?? 8 ),
            'ids'     => StoreFuse_Bridge_Multilingual::product_ids( array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $s['homepage_best_sellers_ids'] ?? '' ) ) ) ) ) ),
        ];
    }

    private function build_new_arrivals_section(): array {
        $s = StoreFuse_Bridge_Settings::all();
        $category = sanitize_title( (string) ( $s['homepage_new_arrivals_category'] ?? '' ) );
        $count = (int) ( $s['homepage_new_arrivals_count'] ?? 8 );
        if ( $category !== '' && StoreFuse_Bridge_Multilingual::current_language() !== null ) {
            $term = get_term_by( 'slug', $category, 'product_cat' );
            $id = $term ? StoreFuse_Bridge_Multilingual::object_id( (int) $term->term_id, 'product_cat' ) : 0;
            $translated = $id ? get_term( $id, 'product_cat' ) : null;
            if ( $translated && ! is_wp_error( $translated ) ) {
                $category = $translated->slug;
            } else {
                // Missing selected category must not broaden to the full catalog.
                $count = 0;
            }
        }
        return [
            'heading'  => (string) ( $s['homepage_new_arrivals_heading'] ?? 'New Arrivals' ),
            'count'    => $count,
            'category' => $category,
        ];
    }

    private function build_promo_banner_section(): array {
        $s = StoreFuse_Bridge_Settings::all();
        return [
            'enabled'  => (bool) ( $s['homepage_promo_banner_enabled'] ?? false ),
            'headline' => (string) ( $s['homepage_promo_banner_headline'] ?? '' ),
            'body'     => (string) ( $s['homepage_promo_banner_body'] ?? '' ),
            'cta'      => [
                'label' => (string) ( $s['homepage_promo_banner_cta_label'] ?? '' ),
                'href'  => (string) ( $s['homepage_promo_banner_cta_href'] ?? '' ),
            ],
            'bg_color' => (string) ( $s['homepage_promo_banner_bg_color'] ?? '#1e293b' ),
        ];
    }

    // ── URL helpers ──────────────────────────────────────────────────────────

    /**
     * Convert an absolute site URL to a relative path.
     * External URLs are returned unchanged.
     */
    private function make_relative_url( string $url ): string {
        $site_url = get_site_url();
        if ( strpos( $url, $site_url ) === 0 ) {
            return '/' . ltrim( substr( $url, strlen( $site_url ) ), '/' );
        }
        return $url;
    }
}
