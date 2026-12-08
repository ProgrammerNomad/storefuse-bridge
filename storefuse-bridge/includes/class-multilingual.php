<?php
defined( 'ABSPATH' ) || exit;

/** WPML catalog adapter. A language scope exists only while a supported callback runs. */
class StoreFuse_Bridge_Multilingual {
    private static ?string $language = null;

    public const ROUTES = [ 'products', 'categories', 'search', 'attributes', 'tags', 'settings', 'homepage', 'navigation' ];

    public static function init(): void {
        add_filter( 'rest_endpoints', [ self::class, 'route_arguments' ] );
        add_action( 'updated_option', [ self::class, 'option_changed' ], 10, 3 );
        foreach ( [ 'wpml_pro_translation_completed', 'wpml_translation_update', 'wpml_set_element_language_details', 'wpml_st_add_string_translation', 'wpml_st_string_updated', 'wpml_st_language_of_strings_changed' ] as $hook ) {
            add_action( $hook, [ StoreFuse_Bridge_Cache::class, 'flush_all' ] );
        }
        add_action( 'save_post_product', [ StoreFuse_Bridge_Cache::class, 'flush_all' ] );
        // WPML writes translation files at shutdown, after the string-save hook.
        add_action( 'wpml_st_translation_file_updated', [ StoreFuse_Bridge_Cache::class, 'flush_all' ] );
        add_action( 'save_post_product_variation', [ StoreFuse_Bridge_Cache::class, 'flush_all' ] );
        add_action( 'edited_term', [ self::class, 'term_changed' ], 10, 3 );
        add_action( 'created_term', [ self::class, 'term_changed' ], 10, 3 );
        add_action( 'delete_term', [ self::class, 'term_changed' ], 10, 3 );
    }

    public static function available(): bool {
        return defined( 'ICL_SITEPRESS_VERSION' ) && is_object( $GLOBALS['sitepress'] ?? null );
    }

    /** Public languages only, even for logged-in administrators who can view hidden languages. */
    public static function discovery(): array {
        if ( ! self::available() ) {
            return [ 'catalog_multilingual' => false, 'languages' => null ];
        }
        $sitepress = $GLOBALS['sitepress'];
        $default = (string) apply_filters( 'wpml_default_language', null );
        // The public switcher filter can be unavailable before the frontend wp action in REST.
        $raw = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
        if ( ! is_array( $raw ) && is_callable( [ $sitepress, 'get_active_languages' ] ) ) {
            $raw = $sitepress->get_active_languages();
        }
        $hidden = (array) apply_filters( 'wpml_setting', [], 'hidden_languages' );
        $items = [];
        foreach ( is_array( $raw ) ? $raw : [] as $key => $row ) {
            $code = (string) ( $row['language_code'] ?? $row['code'] ?? $key );
            if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,32}$/D', $code ) || $code === 'all' || in_array( $code, $hidden, true ) ) {
                continue;
            }
            $locale = (string) ( $row['default_locale'] ?? $row['locale'] ?? '' );
            if ( $locale === '' && is_callable( [ $sitepress, 'get_locale' ] ) ) {
                $locale = (string) $sitepress->get_locale( $code );
            }
            $locale = str_replace( '_', '-', $locale ?: $code );
            $base = strtolower( explode( '-', $locale )[0] );
            $items[] = [
                'code' => $code,
                'locale' => $locale,
                'native_name' => (string) ( $row['native_name'] ?? $row['translated_name'] ?? $row['english_name'] ?? $code ),
                'direction' => in_array( $base, [ 'ar', 'fa', 'he', 'ur', 'ps', 'sd', 'ug', 'yi' ], true ) ? 'rtl' : 'ltr',
            ];
        }
        $codes = array_column( $items, 'code' );
        $ready = in_array( $default, $codes, true ) && ( defined( 'WCML_VERSION' ) || isset( $GLOBALS['woocommerce_wpml'] ) );
        $reason = $ready ? null : 'wpml_woocommerce_or_languages_missing';
        // Do not silently serve default-language products when WPML fallback mode is configured.
        $post_types = (array) apply_filters( 'wpml_setting', [], 'custom_posts_sync_option' );
        if ( $ready && (int) ( $post_types['product'] ?? 0 ) !== 1 ) {
            $ready = false;
            $reason = 'products_require_translated_only_mode';
        }
        if ( $ready && is_callable( [ $sitepress, 'get_translatable_documents' ] )
            && ! isset( $sitepress->get_translatable_documents()['product'] ) ) {
            $ready = false;
            $reason = 'woocommerce_multilingual_setup_incomplete';
        }
        return [
            'catalog_multilingual' => $ready && count( $items ) > 1,
            'languages' => [ 'provider' => 'wpml', 'default' => $default, 'items' => $items, 'ready' => $ready,
                'reason' => $reason, 'routes' => $ready ? self::ROUTES : [], 'commerce_localized' => false ],
        ];
    }

    public static function supports( string $route, string $method ): bool {
        return in_array( $method, [ 'GET', 'HEAD' ], true )
            && (bool) preg_match( '#^/storefuse/v1/(?:products(?:/[^/]+)?|categories(?:/[^/]+)?|search|attributes|tags|settings|homepage|navigation)$#D', $route );
    }

    public static function route_arguments( array $endpoints ): array {
        foreach ( $endpoints as $route => &$handlers ) {
            if ( ! str_starts_with( $route, '/storefuse/v1/' ) || ! in_array( explode( '/', $route )[3] ?? '', self::ROUTES, true ) ) {
                continue;
            }
            foreach ( $handlers as &$handler ) {
                $methods = is_array( $handler ) ? ( $handler['methods'] ?? [] ) : [];
                $get = is_string( $methods ) ? in_array( 'GET', array_map( 'trim', explode( ',', $methods ) ), true )
                    : ( ! empty( $methods['GET'] ) || in_array( 'GET', $methods, true ) );
                if ( is_array( $handler ) && $get ) {
                    $handler['args']['lang'] = [ 'type' => 'string', 'required' => false, 'maxLength' => 32,
                        'description' => 'Public language code from /status. Unknown codes use the store default.' ];
                }
            }
            unset( $handler );
        }
        unset( $handlers );
        return $endpoints;
    }

    public static function resolve( mixed $requested, array $discovery ): ?string {
        $languages = $discovery['languages'] ?? null;
        if ( empty( $languages['ready'] ) ) {
            return null;
        }
        $codes = array_column( $languages['items'], 'code' );
        return is_string( $requested ) && in_array( $requested, $codes, true ) ? $requested : $languages['default'];
    }

    public static function current_language(): ?string {
        return self::$language;
    }

    /** Every switch is paired, including exceptions and nested internal REST dispatches. */
    public static function run( ?string $language, callable $callback ): mixed {
        $previous = self::$language;
        $wpml_previous = self::available() ? apply_filters( 'wpml_current_language', null ) : null;
        $switched = false;
        $locale_switched = false;
        try {
            self::$language = $language;
            // Nested calls to auth/cart must not inherit a catalog's language.
            $scope_language = $language ?? ( $previous !== null ? apply_filters( 'wpml_default_language', null ) : null );
            if ( $scope_language !== null ) {
                do_action( 'wpml_switch_language', $scope_language );
                $switched = true;
                $sitepress = $GLOBALS['sitepress'] ?? null;
                if ( is_callable( [ $sitepress, 'get_locale' ] ) && function_exists( 'switch_to_locale' ) ) {
                    $locale_switched = switch_to_locale( (string) $sitepress->get_locale( $scope_language ) );
                }
            }
            return $callback();
        } finally {
            if ( $locale_switched ) {
                restore_previous_locale();
            }
            if ( $switched ) {
                // WPML 5 introduced a stack; 4.x restores the saved language explicitly.
                do_action( 'wpml_switch_language', version_compare( ICL_SITEPRESS_VERSION, '5.0', '>=' ) ? null : $wpml_previous );
            }
            self::$language = $previous;
        }
    }

    public static function cache_key( string $key ): string {
        return self::$language === null ? $key : $key . ':lang:' . self::$language . ':currency:' . get_woocommerce_currency();
    }

    public static function object_id( int $id, string $type, ?string $language = null ): int {
        $language ??= self::$language;
        if ( $language === null || $id === 0 ) {
            return $id;
        }
        return (int) apply_filters( 'wpml_object_id', $id, $type, false, $language );
    }

    public static function product_ids( array $ids ): array {
        return array_values( array_unique( array_filter( array_map( static fn( $id ) => self::object_id( (int) $id, 'product' ), $ids ) ) ) );
    }

    public static function product_by_slug( string $slug ): ?WP_Post {
        $query = new WP_Query( [ 'name' => $slug, 'post_type' => 'product', 'post_status' => 'publish',
            'posts_per_page' => 1, 'no_found_rows' => true, 'suppress_filters' => false ] );
        $post = $query->posts[0] ?? null;
        if ( $post || self::$language === null ) {
            return $post;
        }
        // A shared link or an already-open app page may use another language's
        // slug. Resolve its identity, then require a published target translation.
        $source = get_page_by_path( $slug, OBJECT, 'product' );
        $id = $source && $source->post_status === 'publish' ? self::object_id( (int) $source->ID, 'product' ) : 0;
        $translated = $id ? get_post( $id ) : null;
        return $translated && $translated->post_type === 'product' && $translated->post_status === 'publish' ? $translated : null;
    }

    /** Only published translations in public languages are exposed for deep links. */
    public static function product_translations( int $id ): array {
        if ( self::$language === null ) {
            return [];
        }
        $items = self::discovery()['languages']['items'] ?? [];
        $translations = [];
        foreach ( $items as $item ) {
            $translated = self::object_id( $id, 'product', $item['code'] );
            $post = $translated ? get_post( $translated ) : null;
            if ( $post && $post->post_type === 'product' && $post->post_status === 'publish' ) {
                $translations[ $item['code'] ] = [ 'id' => $translated, 'slug' => $post->post_name ];
            }
        }
        return $translations;
    }

    public static function term_changed( int $term_id, int $tt_id, string $taxonomy ): void {
        if ( $taxonomy === 'product_tag' || str_starts_with( $taxonomy, 'pa_' ) ) {
            StoreFuse_Bridge_Cache::flush_all();
        }
    }

    public static function option_changed( string $option, mixed $old, mixed $new ): void {
        if ( in_array( $option, [ 'icl_sitepress_settings', 'icl_admin_texts', 'icl_st_settings', 'woocommerce_currency', 'woocommerce_wpml' ], true ) ) {
            StoreFuse_Bridge_Cache::flush_all();
        }
    }
}
