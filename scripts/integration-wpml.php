<?php
/** Real WPML acceptance on the disposable StoreFuse development database only. */
if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) { exit(1); }
define( 'REST_REQUEST', true );
define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );
require rtrim( $argv[1], '/\\' ) . '/wp-load.php';
if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== 'storefuse.test' || DB_NAME !== 'storefuse_wpml_dev' ) {
    exit("This script is restricted to the disposable storefuse.test database.\n");
}
add_filter( 'pre_wp_mail', '__return_true' );
function check_wpml( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    echo "PASS $message\n";
}
function request_wpml( string $path, mixed $language = 'en', array $params = [] ): WP_REST_Response {
    $request = new WP_REST_Request( 'GET', '/storefuse/v1/' . $path );
    $request->set_query_params( array_merge( $params, [ 'lang' => $language ] ) );
    return rest_do_request( $request );
}
function homepage_http_wpml(): array {
    // Simulate the end of WPML's admin save request without running unrelated
    // WordPress shutdown callbacks while fixtures are still in use.
    foreach (($GLOBALS['wp_filter']['shutdown']->callbacks ?? []) as $callbacks) {
        foreach ($callbacks as $callback) {
            $fn=$callback['function'];
            if (is_array($fn) && $fn[1]==='process_update_queue_action'
                && $fn[0] instanceof \WPML\ST\TranslationFile\UpdateHooks) {
                call_user_func($fn);
            }
        }
    }
    $response=wp_remote_get('https://storefuse.test/wp-json/storefuse/v1/homepage?lang=ar',['timeout'=>20]);
    check_wpml(!is_wp_error($response) && wp_remote_retrieve_response_code($response)===200,'Arabic homepage over verified HTTPS');
    return json_decode(wp_remote_retrieve_body($response),true)['data'];
}
check_wpml( StoreFuse_Bridge_Multilingual::discovery()['catalog_multilingual'], 'WPML discovery is ready' );
$ids = [];
$terms = [];
$prefix = 'sfb-wpml-' . wp_generate_password( 8, false, false );
$saved_settings = get_option( 'storefuse_bridge_settings', [] );
try {
    foreach ( [ ['English test shirt', 'en', 'publish'], ['قميص تجريبي', 'ar', 'publish'], ['English only', 'en', 'publish'] ] as $index => [$name, $language, $status] ) {
        $product = new WC_Product_Simple();
        $product->set_name( $name );
        $product->set_slug( $prefix . '-' . ( $language === 'ar' ? 'قميص' : $index ) );
        $product->set_status( $status );
        $product->set_regular_price( '25' );
        $ids[] = $product->save();
        $trid = $index === 1 ? apply_filters( 'wpml_element_trid', null, $ids[0], 'post_product' ) : null;
        do_action( 'wpml_set_element_language_details', [ 'element_id' => end($ids), 'element_type' => 'post_product',
            'trid' => $trid, 'language_code' => $language, 'source_language_code' => $index === 1 ? 'en' : null ] );
    }
    StoreFuse_Bridge_Cache::flush_all();
    foreach ( ['en'=>'Clothing test', 'ar'=>'ملابس تجريبية'] as $language=>$name ) {
        $created=wp_insert_term($name,'product_cat',['slug'=>$prefix.'-'.$language]);
        check_wpml(!is_wp_error($created),'Category fixture created');
        $terms[$language]=(int)$created['term_id'];
        $trid=$language==='ar' ? apply_filters('wpml_element_trid',null,get_term($terms['en'])->term_taxonomy_id,'tax_product_cat') : null;
        do_action('wpml_set_element_language_details',['element_id'=>$created['term_taxonomy_id'],'element_type'=>'tax_product_cat',
            'trid'=>$trid,'language_code'=>$language,'source_language_code'=>$language==='ar'?'en':null]);
    }
    $before = apply_filters( 'wpml_current_language', null );
    foreach ( ['en','ar','en','ar'] as $language ) {
        $response = request_wpml( 'products', $language );
        $data = $response->get_data();
        check_wpml( $response->get_status() === 200, "$language catalog responds" );
        $found = array_map('intval', array_column( $data['data']['items'], 'id' ));
        $wanted = $language === 'en' ? $ids[0] : $ids[1];
        $other = $language === 'en' ? $ids[1] : $ids[0];
        check_wpml( in_array($wanted,$found,true) && !in_array($other,$found,true), "$language catalog/cache isolation (wanted $wanted, found " . implode(",",$found) . ")" );
        if ($language === 'ar') { check_wpml(!in_array($ids[2],$found,true), 'Missing Arabic translation is excluded'); }
        check_wpml( apply_filters('wpml_current_language',null) === $before, 'WPML language restored after dispatch' );
    }
    $page=request_wpml('products','ar',['per_page'=>1]);
    check_wpml((int)$page->get_data()['data']['meta']['total']===1,'Arabic pagination counts translated products only');
    $category=request_wpml('categories/'.$prefix.'-en','ar');
    check_wpml((int)($category->get_data()['data']['id']??0)===$terms['ar'],'Category shared slug resolves to Arabic term');
    $search=request_wpml('search','ar',['q'=>'قميص']);
    check_wpml($search->get_status()===200 && !empty($search->get_data()['data']['items']),'Arabic search returns translated product');
    $arabic_slug = get_post_field( 'post_name', $ids[1] );
    $detail = request_wpml( 'products/' . $arabic_slug, 'ar' );
    check_wpml( (int)($detail->get_data()['data']['id']??0) === $ids[1], 'Arabic product slug resolves' );
    $shared = request_wpml( 'products/' . get_post_field('post_name',$ids[0]), 'ar' );
    check_wpml( (int)($shared->get_data()['data']['id']??0) === $ids[1], 'English shared slug resolves to Arabic translation' );
    $missing = request_wpml( 'products', 'ar', ['include'=>(string)$ids[2]] );
    check_wpml( empty($missing->get_data()['data']['items']), 'Missing manual inclusion stays empty' );
    $invalid = request_wpml('products', 'unknown');
    check_wpml( ($invalid->get_headers()['X-StoreFuse-Language']??'') === 'en', 'Unknown language falls back to English' );
    check_wpml(request_wpml('products', ['ar'])->get_status() === 400, 'Array language rejected');
    wp_update_post(['ID'=>$ids[1], 'post_status'=>'draft']);
    $draft = request_wpml('products/'.get_post_field('post_name',$ids[0]),'ar');
    check_wpml($draft->get_status() === 404, 'Draft translation is never served');
    StoreFuse_Bridge_Settings::set(['hero_headline'=>'Integration welcome']);
    $string_id = icl_register_string('StoreFuse storefront','hero_headline','Integration welcome',false,'en');
    $string_id = icl_get_string_id('Integration welcome','StoreFuse storefront','hero_headline');
    check_wpml((bool)$string_id,'Merchant string registered');
    icl_add_string_translation($string_id,'ar','مرحباً بكم',ICL_TM_COMPLETE);
    StoreFuse_Bridge_Cache::flush_all();
    // WPML caches loaded MO domains for the lifetime of a PHP request. Test
    // the customer-facing payload in a fresh request after editing a string.
    $homepage=homepage_http_wpml();
    check_wpml(($homepage['hero']['headline']??'')==='مرحباً بكم','WPML String Translation serves Arabic merchant copy');
    $generation=get_option('sfb_content_generation');
    icl_add_string_translation($string_id,'ar','أهلاً بكم',ICL_TM_COMPLETE);
    check_wpml(get_option('sfb_content_generation')!==$generation,'Translation updates invalidate StoreFuse content cache');
    $homepage=homepage_http_wpml();
    check_wpml(($homepage['hero']['headline']??'')==='أهلاً بكم','Updated translation is visible on next HTTPS request');
    StoreFuse_Bridge_Multilingual::run('ar', static function() { StoreFuse_Bridge_Settings::set(['app_primary_color'=>'#123456']); });
    check_wpml(get_option('storefuse_bridge_settings')['hero_headline'] === 'Integration welcome', 'Localized reads never overwrite source settings');
    try { StoreFuse_Bridge_Multilingual::run('ar', static function() { throw new RuntimeException('scope'); }); } catch(RuntimeException $e) {}
    check_wpml(apply_filters('wpml_current_language',null) === $before && StoreFuse_Bridge_Multilingual::current_language() === null, 'Language restored after exception');
    StoreFuse_Bridge_Multilingual::run('ar', static function() {
        StoreFuse_Bridge_Multilingual::run(null, static function() {
            check_wpml(apply_filters('wpml_current_language',null)==='en','Nested unlocalized callback uses default language');
        });
        check_wpml(apply_filters('wpml_current_language',null)==='ar','Nested callback restores outer Arabic scope');
    });
} finally {
    foreach ($ids as $id) { wp_delete_post($id,true); }
    foreach ($terms as $id) { wp_delete_term($id,'product_cat'); }
    update_option('storefuse_bridge_settings',$saved_settings);
    StoreFuse_Bridge_Settings::reset_cache();
    StoreFuse_Bridge_Cache::flush_all();
}
