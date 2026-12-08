<?php

declare(strict_types=1);

require dirname(__DIR__) . '/tests/wp-stubs.php';
require dirname(__DIR__) . '/vendor/autoload.php';

spl_autoload_register( static function ( string $class ): void {
    if ( ! str_starts_with( $class, 'StoreFuse_Bridge' ) ) {
        return;
    }
    $suffix = strtolower( str_replace( '_', '-', ltrim( substr( $class, strlen( 'StoreFuse_Bridge' ) ), '_' ) ) );
    $file = STOREFUSE_BRIDGE_PATH . 'includes/' . ( str_starts_with( $suffix, 'module-' ) ? 'modules/' : '' ) . 'class-' . ( $suffix ?: 'plugin' ) . '.php';
    if ( file_exists( $file ) ) {
        require_once $file;
    }
} );
