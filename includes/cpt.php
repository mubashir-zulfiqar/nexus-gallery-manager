<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Register CPT ────────────────────────────────────────────────────────────────

function ngm_register_cpt() {
    register_post_type( 'nexus_gallery_item', [
        'labels' => [
            'name'               => esc_html__( 'Gallery Items', 'nexus-gallery-manager' ),
            'singular_name'      => esc_html__( 'Gallery Item', 'nexus-gallery-manager' ),
            'add_new'            => esc_html__( 'Add New', 'nexus-gallery-manager' ),
            'add_new_item'       => esc_html__( 'Add New Gallery Item', 'nexus-gallery-manager' ),
            'edit_item'          => esc_html__( 'Edit Gallery Item', 'nexus-gallery-manager' ),
            'search_items'       => esc_html__( 'Search Gallery Items', 'nexus-gallery-manager' ),
            'not_found'          => esc_html__( 'No gallery items found.', 'nexus-gallery-manager' ),
            'all_items'          => esc_html__( 'All Items', 'nexus-gallery-manager' ),
            'menu_name'          => esc_html__( 'Nexus Gallery', 'nexus-gallery-manager' ),
        ],
        'public'              => false,
        'show_ui'             => true,
        'show_in_menu'        => false, // We register our own menu
        'show_in_rest'        => false,
        'supports'            => [ 'thumbnail' ], // No title UI
        'has_archive'         => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'rewrite'             => false,
    ] );
}
add_action( 'init', 'ngm_register_cpt' );

// ── Register Taxonomy ───────────────────────────────────────────────────────────

function ngm_register_taxonomy() {
    register_taxonomy( 'nexus_gallery_cat', 'nexus_gallery_item', [
        'labels' => [
            'name'              => esc_html__( 'Gallery Categories', 'nexus-gallery-manager' ),
            'singular_name'     => esc_html__( 'Gallery Category', 'nexus-gallery-manager' ),
            'search_items'      => esc_html__( 'Search Categories', 'nexus-gallery-manager' ),
            'all_items'         => esc_html__( 'All Categories', 'nexus-gallery-manager' ),
            'parent_item'       => esc_html__( 'Parent Category', 'nexus-gallery-manager' ),
            'parent_item_colon' => esc_html__( 'Parent Category:', 'nexus-gallery-manager' ),
            'edit_item'         => esc_html__( 'Edit Category', 'nexus-gallery-manager' ),
            'update_item'       => esc_html__( 'Update Category', 'nexus-gallery-manager' ),
            'add_new_item'      => esc_html__( 'Add New Category', 'nexus-gallery-manager' ),
            'new_item_name'     => esc_html__( 'New Category Name', 'nexus-gallery-manager' ),
            'menu_name'         => esc_html__( 'Gallery Categories', 'nexus-gallery-manager' ),
        ],
        'hierarchical'      => true,
        'public'            => false,
        'show_ui'           => true,
        'show_in_menu'      => false, // Attached to our custom menu below
        'show_in_rest'      => false,
        'show_admin_column' => true,
        'rewrite'           => false,
    ] );
}
add_action( 'init', 'ngm_register_taxonomy' );

// ── Custom Admin Menu ───────────────────────────────────────────────────────────

function ngm_register_menu() {
    add_menu_page(
        esc_html__( 'Nexus Gallery', 'nexus-gallery-manager' ),
        esc_html__( 'Nexus Gallery', 'nexus-gallery-manager' ),
        'edit_posts',
        'nexus-gallery',
        'ngm_render_admin_page',
        'dashicons-format-gallery',
        25
    );

    // "All Items" → our custom grid page
    add_submenu_page(
        'nexus-gallery',
        esc_html__( 'All Items', 'nexus-gallery-manager' ),
        esc_html__( 'All Items', 'nexus-gallery-manager' ),
        'edit_posts',
        'nexus-gallery',
        'ngm_render_admin_page'
    );

    // "Gallery Categories" → native WP taxonomy page
    add_submenu_page(
        'nexus-gallery',
        esc_html__( 'Gallery Categories', 'nexus-gallery-manager' ),
        esc_html__( 'Gallery Categories', 'nexus-gallery-manager' ),
        'manage_categories',
        'edit-tags.php?taxonomy=nexus_gallery_cat&post_type=nexus_gallery_item'
    );
}
add_action( 'admin_menu', 'ngm_register_menu' );

// Keep taxonomy submenu highlighted correctly
function ngm_fix_taxonomy_menu( $parent_file ) {
    global $pagenow, $taxnow;
    if ( $taxnow === 'nexus_gallery_cat' ) {
        $parent_file = 'nexus-gallery';
    }
    return $parent_file;
}
add_filter( 'parent_file', 'ngm_fix_taxonomy_menu' );
