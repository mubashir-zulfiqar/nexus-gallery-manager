<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Bulk add media (Photos & Self-hosted videos) ────────────────────────────────

add_action( 'wp_ajax_ngm_bulk_add_media', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $ids      = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? [] ) ) );
    $cat_id   = intval( $_POST['category'] ?? 0 );

    // Default "All" category
    $all_term = term_exists( 'All', 'nexus_gallery_cat' );
    if ( ! $all_term ) $all_term = wp_insert_term( 'All', 'nexus_gallery_cat' );
    $all_id = is_array( $all_term ) ? $all_term['term_id'] : ( is_object( $all_term ) ? $all_term->term_id ?? 0 : ( is_numeric( $all_term ) ? $all_term : 0 ) );
    
    $term_assign = array_filter( [ $all_id, $cat_id ] );
    
    $created  = [];

    foreach ( $ids as $attachment_id ) {
        $att = get_post( $attachment_id );
        if ( ! $att ) continue;
        
        $is_image = strpos( $att->post_mime_type, 'image/' ) === 0;
        $is_video = strpos( $att->post_mime_type, 'video/' ) === 0;
        
        if ( ! $is_image && ! $is_video ) continue;

        $post_id = wp_insert_post( [
            'post_type'   => 'nexus_gallery_item',
            'post_status' => 'publish',
            'post_title'  => $att->post_title ?: ( $is_image ? "Photo {$attachment_id}" : "Video {$attachment_id}" ),
        ] );

        if ( is_wp_error( $post_id ) ) continue;

        if ( $is_image ) {
            set_post_thumbnail( $post_id, $attachment_id );
            update_post_meta( $post_id, '_nexus_item_type', 'photo' );
            update_post_meta( $post_id, '_nexus_attachment_id', $attachment_id );
            update_post_meta( $post_id, '_nexus_item_alt', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
            $thumb = get_the_post_thumbnail_url( $post_id, 'thumbnail' ) ?: '';
            $type = 'photo';
        } else {
            // It's a self-hosted video
            update_post_meta( $post_id, '_nexus_item_type', 'video' );
            update_post_meta( $post_id, '_nexus_video_provider', 'self_hosted' );
            update_post_meta( $post_id, '_nexus_video_url', wp_get_attachment_url( $attachment_id ) );
            $thumb = ''; // No auto-thumb for self-hosted default, user can set later
            $type = 'video';
        }

        if ( ! empty( $term_assign ) ) {
            wp_set_post_terms( $post_id, array_unique( $term_assign ), 'nexus_gallery_cat' );
        }

        $created[] = [
            'id'    => $post_id,
            'type'  => $type,
            'thumb' => $thumb,
        ];
    }

    wp_send_json_success( [ 'items' => $created ] );
} );

// ── Add video ───────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_add_video', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $provider     = sanitize_key( $_POST['provider'] ?? 'youtube' );
    $url          = esc_url_raw( $_POST['url'] ?? '' );
    $duration     = sanitize_text_field( $_POST['duration'] ?? '' );
    $cat_id       = intval( $_POST['category'] ?? 0 );
    $new_cat_name = sanitize_text_field( $_POST['new_cat_name'] ?? '' );
    $attachment_id= intval( $_POST['attachment_id'] ?? 0 ); // for self-hosted

    if ( empty( $url ) ) wp_send_json_error( 'URL is required.' );

    $existing = new WP_Query([
        'post_type'  => 'nexus_gallery_item',
        'meta_key'   => '_nexus_video_url',
        'meta_value' => $url,
        'posts_per_page' => 1,
        'post_status' => 'any',
        'fields'     => 'ids'
    ]);
    if ( $existing->have_posts() ) {
        wp_send_json_error( 'This video already exists in the gallery.' );
    }

    $title = "Video";
    if ( $provider === 'youtube' && preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/', $url, $m ) ) {
        $title = 'YouTube: ' . $m[1];
    } elseif ( $provider === 'vimeo' && preg_match( '/vimeo\.com\/(\d+)/', $url, $m ) ) {
        $title = 'Vimeo: ' . $m[1];
    } elseif ( $provider === 'self_hosted' && $attachment_id ) {
        $att   = get_post( $attachment_id );
        $title = $att ? $att->post_title : 'Self-Hosted Video';
        $url   = wp_get_attachment_url( $attachment_id );
    }

    $post_id = wp_insert_post( [
        'post_type'   => 'nexus_gallery_item',
        'post_status' => 'publish',
        'post_title'  => $title,
    ] );

    if ( is_wp_error( $post_id ) ) wp_send_json_error( $post_id->get_error_message() );

    update_post_meta( $post_id, '_nexus_item_type', 'video' );
    update_post_meta( $post_id, '_nexus_video_provider', $provider );
    update_post_meta( $post_id, '_nexus_video_url', $url );
    update_post_meta( $post_id, '_nexus_video_duration', $duration );

    // Term Assignment
    $term_assign = [];
    $all_term = term_exists( 'All', 'nexus_gallery_cat' );
    if ( ! $all_term ) $all_term = wp_insert_term( 'All', 'nexus_gallery_cat' );
    $all_id = is_array( $all_term ) ? $all_term['term_id'] : ( is_object( $all_term ) ? $all_term->term_id ?? 0 : ( is_numeric( $all_term ) ? $all_term : 0 ) );
    if ( $all_id ) $term_assign[] = $all_id;

    if ( $new_cat_name ) {
        $new_term = term_exists( $new_cat_name, 'nexus_gallery_cat' );
        if ( ! $new_term ) $new_term = wp_insert_term( $new_cat_name, 'nexus_gallery_cat' );
        $new_id = is_array( $new_term ) ? $new_term['term_id'] : ( is_object( $new_term ) ? $new_term->term_id ?? 0 : ( is_numeric( $new_term ) ? $new_term : 0 ) );
        if ( $new_id && ! is_wp_error( $new_id ) ) $term_assign[] = $new_id;
    } elseif ( $cat_id ) {
        $term_assign[] = $cat_id;
    }

    if ( ! empty( $term_assign ) ) {
        wp_set_post_terms( $post_id, array_unique( $term_assign ), 'nexus_gallery_cat' );
    }

    // Auto-thumbnail for YouTube from featured image or auto-detect
    $thumb = '';
    if ( $provider === 'youtube' && isset( $m[1] ) ) {
        $thumb = 'https://img.youtube.com/vi/' . $m[1] . '/mqdefault.jpg';
    } elseif ( $provider === 'vimeo' && isset( $m[1] ) ) {
        $thumb = 'https://vumbnail.com/' . $m[1] . '.jpg';
    }

    wp_send_json_success( [
        'id'    => $post_id,
        'type'  => 'video',
        'thumb' => $thumb,
    ] );
} );

// ── Get item detail (for detail panel) ─────────────────────────────────────────

add_action( 'wp_ajax_ngm_get_item', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $post_id = intval( $_POST['id'] ?? 0 );
    $post    = get_post( $post_id );
    if ( ! $post || $post->post_type !== 'nexus_gallery_item' ) wp_send_json_error( 'Not found.' );

    $type     = get_post_meta( $post_id, '_nexus_item_type', true ) ?: 'photo';
    $provider = get_post_meta( $post_id, '_nexus_video_provider', true );
    $att_id   = get_post_meta( $post_id, '_nexus_attachment_id', true );

    $meta_info = [
        'file_name'   => '',
        'uploaded_on' => get_the_date( 'M j, Y @ H:i', $post ),
        'uploaded_by' => get_the_author_meta( 'display_name', $post->post_author ),
        'file_type'   => $type === 'photo' ? 'Image' : 'Video',
        'file_size'   => '',
        'dimensions'  => '',
        'length'      => '',
    ];

    if ( $type === 'video' && $provider !== 'self_hosted' ) {
        $meta_info['file_type'] = 'External Video (' . ucfirst($provider) . ')';
    }

    if ( ! $att_id && $type === 'video' && $provider === 'self_hosted' ) {
        $url = get_post_meta( $post_id, '_nexus_video_url', true );
        $att_id = attachment_url_to_postid( $url );
    }

    if ( $att_id ) {
        $att_post = get_post( $att_id );
        if ( $att_post ) {
            $meta_info['file_name'] = basename( get_attached_file( $att_id ) ?: '' );
            $meta_info['file_type'] = $att_post->post_mime_type;
            
            $file = get_attached_file( $att_id );
            if ( $file && file_exists( $file ) ) {
                $meta_info['file_size'] = size_format( filesize( $file ) );
            }

            $att_meta = wp_get_attachment_metadata( $att_id );
            if ( ! empty( $att_meta['width'] ) && ! empty( $att_meta['height'] ) ) {
                $meta_info['dimensions'] = $att_meta['width'] . ' × ' . $att_meta['height'] . ' px';
            }
            if ( ! empty( $att_meta['length_formatted'] ) ) {
                $meta_info['length'] = $att_meta['length_formatted'];
            }
        }
    }

    $terms     = get_the_terms( $post_id, 'nexus_gallery_cat' );
    $term_ids  = ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'term_id' ) : [];
    $all_terms = get_terms( [ 'taxonomy' => 'nexus_gallery_cat', 'hide_empty' => false ] );

    $edit_url = get_edit_post_link( $post_id, 'raw' ); // fallback link

    $thumb_url = get_the_post_thumbnail_url( $post_id, 'medium' );
    if ( ! $thumb_url && $type === 'video' ) {
        $raw = get_post_meta( $post_id, '_nexus_video_url', true );
        if ( preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/', $raw, $m ) ) {
            $thumb_url = 'https://img.youtube.com/vi/' . $m[1] . '/mqdefault.jpg';
        } elseif ( preg_match( '/vimeo\.com\/(\d+)/', $raw, $m ) ) {
            $thumb_url = 'https://vumbnail.com/' . $m[1] . '.jpg';
        }
    }

    wp_send_json_success( [
        'id'        => $post_id,
        'type'      => $type,
        'provider'  => $provider,
        'video_url' => get_post_meta( $post_id, '_nexus_video_url', true ),
        'duration'  => get_post_meta( $post_id, '_nexus_video_duration', true ),
        'alt'       => get_post_meta( $post_id, '_nexus_item_alt', true ),
        'thumb_url' => $thumb_url ?: '',
        'thumb_id'  => get_post_thumbnail_id( $post_id ) ?: 0,
        'term_ids'  => $term_ids,
        'all_terms' => array_map( fn( $t ) => [ 'id' => $t->term_id, 'name' => $t->name ], is_wp_error( $all_terms ) ? [] : $all_terms ),
        'edit_url'  => $edit_url,
        'meta_info' => $meta_info,
    ] );
} );

// ── Save item detail ────────────────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_save_item', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $post_id = intval( $_POST['id'] ?? 0 );
    $post    = get_post( $post_id );
    if ( ! $post || $post->post_type !== 'nexus_gallery_item' ) wp_send_json_error( 'Not found.' );

    $type        = ( $_POST['type'] ?? '' ) === 'video' ? 'video' : 'photo';
    $provider    = sanitize_key( $_POST['provider'] ?? 'youtube' );
    $video_url   = esc_url_raw( $_POST['video_url'] ?? '' );
    $duration    = sanitize_text_field( $_POST['duration'] ?? '' );
    $alt         = sanitize_text_field( $_POST['alt'] ?? '' );
    $thumb_id    = intval( $_POST['thumb_id'] ?? 0 );
    $cat_ids     = array_filter( array_map( 'intval', (array) ( $_POST['cat_ids'] ?? [] ) ) );

    update_post_meta( $post_id, '_nexus_item_type', $type );
    update_post_meta( $post_id, '_nexus_video_provider', $provider );
    update_post_meta( $post_id, '_nexus_video_url', $video_url );
    update_post_meta( $post_id, '_nexus_video_duration', $duration );
    update_post_meta( $post_id, '_nexus_item_alt', $alt );

    if ( $thumb_id ) {
        set_post_thumbnail( $post_id, $thumb_id );
    }

    wp_set_post_terms( $post_id, $cat_ids, 'nexus_gallery_cat' );

    $new_thumb = get_the_post_thumbnail_url( $post_id, 'medium' ) ?: '';
    if ( ! $new_thumb && $type === 'video' ) {
        if ( preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/', $video_url, $m ) ) {
            $new_thumb = 'https://img.youtube.com/vi/' . $m[1] . '/mqdefault.jpg';
        } elseif ( preg_match( '/vimeo\.com\/(\d+)/', $video_url, $m ) ) {
            $new_thumb = 'https://vumbnail.com/' . $m[1] . '.jpg';
        }
    }

    wp_send_json_success( [ 'thumb' => $new_thumb ] );
} );

// ── Delete item ─────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_delete_item', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'delete_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $post_id = intval( $_POST['id'] ?? 0 );
    $result  = wp_delete_post( $post_id, true );

    if ( $result ) {
        wp_send_json_success();
    } else {
        wp_send_json_error( 'Could not delete item.' );
    }
} );

// ── Bulk delete items ──────────────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_bulk_delete_items', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'delete_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $ids = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? [] ) ) );
    if ( empty( $ids ) ) wp_send_json_error( 'No IDs provided.' );

    $deleted = 0;
    foreach ( $ids as $id ) {
        $post = get_post( $id );
        if ( $post && $post->post_type === 'nexus_gallery_item' ) {
            wp_delete_post( $id, true ); // bypass trash
            $deleted++;
        }
    }

    wp_send_json_success( [ 'deleted' => $deleted ] );
} );

// ── Bulk assign category ───────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_bulk_assign_category', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $ids          = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? [] ) ) );
    $cat_id       = intval( $_POST['category'] ?? 0 );
    $new_cat_name = sanitize_text_field( $_POST['new_cat_name'] ?? '' );
    $mode         = sanitize_key( $_POST['mode'] ?? 'append' ); // 'append' or 'replace'

    if ( empty( $ids ) ) wp_send_json_error( 'No items selected.' );

    // Resolve the category to assign
    $assign_id = 0;

    if ( $new_cat_name ) {
        $existing = term_exists( $new_cat_name, 'nexus_gallery_cat' );
        if ( $existing ) {
            $assign_id = is_array( $existing ) ? intval( $existing['term_id'] ) : intval( $existing );
        } else {
            $new_term = wp_insert_term( $new_cat_name, 'nexus_gallery_cat' );
            if ( ! is_wp_error( $new_term ) ) {
                $assign_id = intval( $new_term['term_id'] );
            }
        }
    } elseif ( $cat_id ) {
        $assign_id = $cat_id;
    }

    if ( ! $assign_id ) wp_send_json_error( 'Please select or create a category.' );

    $updated = 0;
    foreach ( $ids as $id ) {
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== 'nexus_gallery_item' ) continue;

        if ( $mode === 'replace' ) {
            // Replace: set only this category
            wp_set_post_terms( $id, [ $assign_id ], 'nexus_gallery_cat' );
        } else {
            // Append: add to existing categories
            wp_set_post_terms( $id, [ $assign_id ], 'nexus_gallery_cat', true );
        }
        $updated++;
    }

    // Get the term name for the success message
    $term = get_term( $assign_id, 'nexus_gallery_cat' );
    $term_name = ( $term && ! is_wp_error( $term ) ) ? $term->name : '';

    wp_send_json_success( [
        'updated'   => $updated,
        'term_id'   => $assign_id,
        'term_name' => $term_name,
    ] );
} );

// ── Load more items ────────────────────────────────────────────────────────────

add_action( 'wp_ajax_ngm_load_more', function () {
    check_ajax_referer( 'ngm_ajax', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

    $page = intval( $_POST['page_num'] ?? 1 );
    if ( $page < 1 ) $page = 1;

    $args = [
        'post_type'      => 'nexus_gallery_item',
        'post_status'    => 'publish',
        'posts_per_page' => 50,
        'paged'          => $page,
    ];

    if ( ! empty( $_POST['type'] ) ) {
        $args['meta_key']   = '_nexus_item_type';
        $args['meta_value'] = sanitize_text_field( $_POST['type'] );
    }

    if ( ! empty( $_POST['cat'] ) ) {
        $args['tax_query'] = [
            [
                'taxonomy' => 'nexus_gallery_cat',
                'field'    => 'slug',
                'terms'    => sanitize_text_field( $_POST['cat'] ),
            ]
        ];
    }

    if ( ! empty( $_POST['s'] ) ) {
        $args['s'] = sanitize_text_field( $_POST['s'] );
    }

    $q = new WP_Query( $args );
    ob_start();

    if ( $q->have_posts() ) {
        while ( $q->have_posts() ) {
            $q->the_post();
            $pid   = get_the_ID();
            $type  = get_post_meta( $pid, '_nexus_item_type', true ) ?: 'photo';
            $thumb = get_the_post_thumbnail_url( $pid, 'thumbnail' );
            if ( ! $thumb && $type === 'video' ) {
                $raw = get_post_meta( $pid, '_nexus_video_url', true );
                if ( preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/', $raw, $m ) ) {
                    $thumb = 'https://img.youtube.com/vi/' . $m[1] . '/mqdefault.jpg';
                } elseif ( preg_match( '/vimeo\.com\/(\d+)/', $raw, $m ) ) {
                    $thumb = 'https://vumbnail.com/' . $m[1] . '.jpg';
                }
            }
            ?>
            <div class="ngm-grid-item" data-id="<?php echo esc_attr( $pid ); ?>" data-type="<?php echo esc_attr( $type ); ?>">
                <?php if ( $thumb ) : ?>
                <img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy">
                <?php else : ?>
                <div class="ngm-grid-item-placeholder"></div>
                <?php endif; ?>
                <?php if ( $type === 'video' ) : ?>
                <span class="ngm-grid-item-badge">▶</span>
                <?php endif; ?>
            </div>
            <?php
        }
    }
    
    $html = ob_get_clean();
    wp_send_json_success( [ 'html' => $html ] );
} );
