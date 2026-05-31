<?php
/**
 * Plugin Name: Nexus Gallery Manager
 * Description: Addon for Nexus Elements — manage large gallery collections from the WordPress dashboard with search, pagination, and bulk editing.
 * Plugin URI:  https://yourfreelancesite.com/
 * Version:     1.1.0
 * Author:      Mubashir Zulfiqar
 * Text Domain: nexus-gallery-manager
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ngm_check_nexus_elements() {
    if ( ! defined( 'NEXUS_ELEMENTS_VERSION' ) ) {
        add_action( 'admin_notices', 'ngm_notice_missing_nexus_elements' );
        return false;
    }
    return true;
}

function ngm_notice_missing_nexus_elements() {
    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        sprintf(
            esc_html__( '"%1$s" requires "%2$s" to be installed and activated.', 'nexus-gallery-manager' ),
            '<strong>Nexus Gallery Manager</strong>',
            '<strong>Nexus Elements</strong>'
        )
    );
}

function ngm_init() {
    if ( ! ngm_check_nexus_elements() ) return;

    define( 'NEXUS_GALLERY_MANAGER', '1.1.0' );

    require_once __DIR__ . '/includes/cpt.php';
    require_once __DIR__ . '/includes/admin-page.php';
    require_once __DIR__ . '/includes/ajax.php';

    add_action( 'admin_enqueue_scripts', 'ngm_enqueue_admin_assets' );
}
add_action( 'plugins_loaded', 'ngm_init' );

function ngm_enqueue_admin_assets( $hook ) {
    $screen = get_current_screen();
    if ( ! $screen || $screen->post_type !== 'nexus_gallery_item' ) return;
    wp_enqueue_style( 'ngm-admin', plugin_dir_url( __FILE__ ) . 'assets/css/admin.css', [], '1.1.1' );
    wp_enqueue_script( 'ngm-admin', plugin_dir_url( __FILE__ ) . 'assets/js/admin.js', [], '1.1.1', true );
}
