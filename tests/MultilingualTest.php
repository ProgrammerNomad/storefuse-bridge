<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class MultilingualTest extends TestCase {
    protected function setUp(): void {
        $GLOBALS['_sfb_filters'] = [];
        $GLOBALS['_sfb_actions'] = [];
        $GLOBALS['_sfb_options'] = [];
        $GLOBALS['_sfb_transients'] = [];
        unset( $GLOBALS['sitepress'], $GLOBALS['woocommerce_wpml'] );
        StoreFuse_Bridge_Settings::reset_cache();
    }

    protected function tearDown(): void {
        unset( $GLOBALS['sitepress'], $GLOBALS['woocommerce_wpml'] );
        $GLOBALS['_sfb_filters'] = [];
        $GLOBALS['_sfb_actions'] = [];
        StoreFuse_Bridge_Settings::reset_cache();
    }

    private function enable(): void {
        if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) { define( 'ICL_SITEPRESS_VERSION', '5.0' ); }
        $GLOBALS['sitepress'] = new class {
            public function get_active_languages(): array {
                return [ 'en' => [ 'native_name' => 'English', 'default_locale' => 'en_US' ],
                    'ar' => [ 'native_name' => 'العربية', 'default_locale' => 'ar' ],
                    'fr' => [ 'native_name' => 'Français' ] ];
            }
        };
        $GLOBALS['woocommerce_wpml'] = new stdClass();
        add_filter( 'wpml_default_language', static fn() => 'en' );
        add_filter( 'wpml_setting', static fn( $value, $key ) => match ( $key ) {
            'hidden_languages' => [ 'fr' ], 'custom_posts_sync_option' => [ 'product' => 1 ], default => $value,
        } );
    }

    public function test_discovery_fails_closed_and_never_exposes_hidden_languages(): void {
        self::assertNull( StoreFuse_Bridge_Multilingual::discovery()['languages'] );
        self::assertNull( StoreFuse_Bridge_Multilingual::resolve( 'ar', StoreFuse_Bridge_Multilingual::discovery() ) );
        $this->enable();
        $data = StoreFuse_Bridge_Multilingual::discovery();
        self::assertTrue( $data['catalog_multilingual'] );
        self::assertSame( [ 'en', 'ar' ], array_column( $data['languages']['items'], 'code' ) );
        self::assertSame( 'rtl', $data['languages']['items'][1]['direction'] );
        foreach ( [ null, '', 'fr', 'all', 'invalid' ] as $input ) {
            self::assertSame( 'en', StoreFuse_Bridge_Multilingual::resolve( $input, $data ) );
        }
        self::assertSame( 'ar', StoreFuse_Bridge_Multilingual::resolve( 'ar', $data ) );
        unset( $GLOBALS['woocommerce_wpml'] );
        self::assertFalse( StoreFuse_Bridge_Multilingual::discovery()['catalog_multilingual'] );
    }

    public function test_scopes_restore_after_nested_exception_and_cache_never_crosses_languages(): void {
        $this->enable();
        StoreFuse_Bridge_Cache::set( 'categories_all', [ 'unscoped' ] );
        StoreFuse_Bridge_Multilingual::run( 'en', static function (): void {
            self::assertNull( StoreFuse_Bridge_Cache::get( 'categories_all' ) );
            StoreFuse_Bridge_Cache::set( 'categories_all', [ 'English' ] );
            try {
                StoreFuse_Bridge_Multilingual::run( 'ar', static function (): void {
                    self::assertNull( StoreFuse_Bridge_Cache::get( 'categories_all' ) );
                    StoreFuse_Bridge_Cache::set( 'categories_all', [ 'Arabic' ] );
                    throw new RuntimeException( 'test' );
                } );
            } catch ( RuntimeException $error ) {
                self::assertSame( 'test', $error->getMessage() );
            }
            self::assertSame( 'en', StoreFuse_Bridge_Multilingual::current_language() );
            self::assertSame( [ 'English' ], StoreFuse_Bridge_Cache::get( 'categories_all' ) );
        } );
        self::assertNull( StoreFuse_Bridge_Multilingual::current_language() );
        self::assertSame( [ 'unscoped' ], StoreFuse_Bridge_Cache::get( 'categories_all' ) );
        StoreFuse_Bridge_Cache::invalidate_settings();
        StoreFuse_Bridge_Multilingual::run( 'ar', static fn() => self::assertNull( StoreFuse_Bridge_Cache::get( 'categories_all' ) ) );
    }

    public function test_cache_normalization_and_unicode_slugs(): void {
        self::assertSame( StoreFuse_Bridge_Cache::products_list_key( [] ), StoreFuse_Bridge_Cache::products_list_key( [ 'lang' => 'garbage' ] ) );
        self::assertNotSame( StoreFuse_Bridge_Cache::product_key( 'حذاء' ), StoreFuse_Bridge_Cache::product_key( 'قميص' ) );
        self::assertSame( StoreFuse_Bridge_Cache::product_key( 'حذاء' ), StoreFuse_Bridge_Cache::product_key( rawurlencode( 'حذاء' ) ) );
    }

    public function test_id_mapping_drops_missing_translations_and_preserves_order(): void {
        $this->enable();
        add_filter( 'wpml_object_id', static fn( $id, $type, $fallback, $lang ) => $lang === 'ar' ? [ 1 => 11, 2 => null, 3 => 13 ][ $id ] : $id );
        StoreFuse_Bridge_Multilingual::run( 'ar', static function (): void {
            self::assertSame( [ 13, 11 ], StoreFuse_Bridge_Multilingual::product_ids( [ 3, 2, 1, 3 ] ) );
            $module = new StoreFuse_Bridge_Module_Products();
            $method = new ReflectionMethod( $module, 'build_query_args' );
            $args = $method->invoke( $module, [ 'include' => '2' ], 10, 1 );
            self::assertSame( [ 0 ], $args['post__in'] );
        } );
    }

    public function test_route_scope_excludes_writes_auth_and_unrelated_apis(): void {
        self::assertTrue( StoreFuse_Bridge_Multilingual::supports( '/storefuse/v1/products/حذاء', 'GET' ) );
        foreach ( [ '/storefuse/v1/cart', '/storefuse/v1/auth/me', '/storefuse/v1/products/shoe/notify', '/wc/v3/products' ] as $route ) {
            self::assertFalse( StoreFuse_Bridge_Multilingual::supports( $route, 'GET' ) );
        }
        self::assertFalse( StoreFuse_Bridge_Multilingual::supports( '/storefuse/v1/products', 'POST' ) );
    }

    public function test_strings_are_localized_without_mutating_saved_settings(): void {
        $this->enable();
        $GLOBALS['_sfb_options']['storefuse_bridge_settings'] = [ 'hero_headline' => 'Welcome', 'revalidation_secret' => 'secret' ];
        add_filter( 'wpml_translate_single_string', static fn( $value ) => 'translated ' . $value );
        StoreFuse_Bridge_Multilingual::run( 'ar', static function (): void {
            self::assertSame( 'translated Welcome', StoreFuse_Bridge_Settings::get( 'hero_headline' ) );
            self::assertSame( 'secret', StoreFuse_Bridge_Settings::get( 'revalidation_secret' ) );
        } );
        self::assertSame( 'Welcome', StoreFuse_Bridge_Settings::get( 'hero_headline' ) );
    }
}
