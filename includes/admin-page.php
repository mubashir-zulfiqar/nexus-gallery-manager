<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function ngm_render_admin_page() {
    $type_filter = isset( $_GET['ngm_type'] ) ? sanitize_text_field( $_GET['ngm_type'] ) : '';
    $cat_filter  = isset( $_GET['ngm_cat'] ) ? sanitize_text_field( $_GET['ngm_cat'] ) : '';
    $search      = isset( $_GET['ngm_s'] ) ? sanitize_text_field( $_GET['ngm_s'] ) : '';

    $args = [
        'post_type'      => 'nexus_gallery_item',
        'post_status'    => 'publish',
        'posts_per_page' => 50,
        'paged'          => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'no_found_rows'  => false,
    ];

    if ( $type_filter ) {
        $args['meta_query'] = [ [ 'key' => '_nexus_item_type', 'value' => $type_filter ] ];
    }
    if ( $cat_filter ) {
        $args['tax_query'] = [ [ 'taxonomy' => 'nexus_gallery_cat', 'field' => 'slug', 'terms' => $cat_filter ] ];
    }
    if ( $search ) {
        $args['s'] = $search;
    }

    $query      = new WP_Query( $args );
    $total      = $query->found_posts;
    $categories = get_terms( [ 'taxonomy' => 'nexus_gallery_cat', 'hide_empty' => false ] );

    wp_enqueue_media();
    wp_enqueue_script( 'ngm-gallery', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/admin-gallery.js', [ 'jquery' ], '1.1.0', true );
    wp_enqueue_style( 'ngm-gallery', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/admin-gallery.css', [], '1.1.0' );
    wp_localize_script( 'ngm-gallery', 'NGM', [
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'ngm_ajax' ),
        'strings'  => [
            'select_media'  => esc_html__( 'Select Media (Photos & Videos)', 'nexus-gallery-manager' ),
            'use_media'     => esc_html__( 'Add to Gallery', 'nexus-gallery-manager' ),
            'add_media'     => esc_html__( 'Add Media', 'nexus-gallery-manager' ),
            'select_video'  => esc_html__( 'Select Video File', 'nexus-gallery-manager' ),
            'use_video'     => esc_html__( 'Use This Video', 'nexus-gallery-manager' ),
            'saving'        => esc_html__( 'Saving…', 'nexus-gallery-manager' ),
            'saved'         => esc_html__( 'Saved!', 'nexus-gallery-manager' ),
            'deleting'      => esc_html__( 'Deleting…', 'nexus-gallery-manager' ),
            'confirm_del'   => esc_html__( 'Delete this item? This cannot be undone.', 'nexus-gallery-manager' ),
            'adding'        => esc_html__( 'Adding…', 'nexus-gallery-manager' ),
        ],
        'categories' => array_map( fn( $t ) => [ 'slug' => $t->slug, 'name' => $t->name ], is_wp_error( $categories ) ? [] : $categories ),
    ] );
    ?>
    <div class="wrap ngm-page">
        <div class="ngm-page-header">
            <h1><?php esc_html_e( 'Nexus Gallery', 'nexus-gallery-manager' ); ?></h1>
            <div class="ngm-header-actions">
                <button id="ngm-btn-add-photos" class="button button-primary ngm-btn-icon">
                    <span class="dashicons dashicons-format-gallery"></span> <?php esc_html_e( 'Add Media', 'nexus-gallery-manager' ); ?>
                </button>
                <button id="ngm-btn-add-video" class="button ngm-btn-icon">
                    <span class="dashicons dashicons-video-alt3"></span> <?php esc_html_e( 'Add External Video', 'nexus-gallery-manager' ); ?>
                </button>
                <button class="button" id="ngm-btn-bulk-mode"><?php esc_html_e( 'Bulk Select', 'nexus-gallery-manager' ); ?></button>
                <button class="button button-link-delete" id="ngm-btn-bulk-delete" style="display:none; color:#d63638;"><?php esc_html_e( 'Delete Selected (0)', 'nexus-gallery-manager' ); ?></button>
                <button class="button ngm-btn-icon" id="ngm-btn-bulk-assign-cat" style="display:none;">
                    <span class="dashicons dashicons-category"></span> <?php esc_html_e( 'Assign Category', 'nexus-gallery-manager' ); ?>
                </button>
            </div>
        </div>

        <!-- Bulk Assign Category Panel (hidden by default) -->
        <div id="ngm-bulk-cat-panel" class="ngm-bulk-cat-panel" style="display:none;">
            <h3><?php esc_html_e( 'Assign Category to Selected Items', 'nexus-gallery-manager' ); ?></h3>
            <div class="ngm-bulk-cat-row">
                <div class="ngm-vf-col">
                    <label><?php esc_html_e( 'Category', 'nexus-gallery-manager' ); ?></label>
                    <select id="ngm-bulk-cat-select">
                        <option value=""><?php esc_html_e( '— Select Category —', 'nexus-gallery-manager' ); ?></option>
                        <?php if ( ! is_wp_error( $categories ) ) : foreach ( $categories as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
                        <?php endforeach; endif; ?>
                        <option value="new" style="font-weight:bold;"><?php esc_html_e( '+ Create New Category...', 'nexus-gallery-manager' ); ?></option>
                    </select>
                </div>
                <div class="ngm-vf-col" id="ngm-bulk-new-cat" style="display:none;">
                    <label><?php esc_html_e( 'New Category Name', 'nexus-gallery-manager' ); ?></label>
                    <input type="text" id="ngm-bulk-new-cat-name" placeholder="<?php esc_attr_e( 'e.g. Summer 2026', 'nexus-gallery-manager' ); ?>">
                </div>
                <div class="ngm-vf-col">
                    <label><?php esc_html_e( 'Mode', 'nexus-gallery-manager' ); ?></label>
                    <select id="ngm-bulk-cat-mode">
                        <option value="append"><?php esc_html_e( 'Add to existing categories', 'nexus-gallery-manager' ); ?></option>
                        <option value="replace"><?php esc_html_e( 'Replace all categories', 'nexus-gallery-manager' ); ?></option>
                    </select>
                </div>
                <div class="ngm-vf-col ngm-vf-actions">
                    <button type="button" id="ngm-bulk-cat-apply" class="button button-primary"><?php esc_html_e( 'Apply to Selected', 'nexus-gallery-manager' ); ?></button>
                    <button type="button" id="ngm-bulk-cat-cancel" class="button"><?php esc_html_e( 'Cancel', 'nexus-gallery-manager' ); ?></button>
                </div>
            </div>
            <p class="ngm-vf-desc"><?php esc_html_e( 'Select a category and click "Apply" to assign it to all selected items. Use "Replace" mode to remove existing categories first.', 'nexus-gallery-manager' ); ?></p>
        </div>

        <!-- Filters & Search -->
        <div class="ngm-filters" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:20px; margin-bottom:15px;">
            <div style="display:flex; align-items:center; gap:20px; flex-wrap:wrap;">
                <div class="ngm-type-filters" style="display:flex; gap:10px;">
                    <a href="<?php echo esc_url( add_query_arg( [ 'ngm_type' => false, 'ngm_s' => false ] ) ); ?>" class="ngm-filter-link <?php echo ! $type_filter ? 'active' : ''; ?>"><?php esc_html_e( 'All Items', 'nexus-gallery-manager' ); ?> (<?php echo intval( $total ); ?>)</a>
                    <a href="<?php echo esc_url( add_query_arg( [ 'ngm_type' => 'photo' ] ) ); ?>" class="ngm-filter-link <?php echo $type_filter === 'photo' ? 'active' : ''; ?>">📷 <?php esc_html_e( 'Photos', 'nexus-gallery-manager' ); ?></a>
                    <a href="<?php echo esc_url( add_query_arg( [ 'ngm_type' => 'video' ] ) ); ?>" class="ngm-filter-link <?php echo $type_filter === 'video' ? 'active' : ''; ?>">▶ <?php esc_html_e( 'Videos', 'nexus-gallery-manager' ); ?></a>
                </div>
                
                <div class="ngm-cat-filter" style="display:flex; align-items:center; gap:8px;">
                    <label for="ngm-category-filter" style="font-weight:600; font-size:13px; color:#50575e;"><?php esc_html_e( 'Category:', 'nexus-gallery-manager' ); ?></label>
                    <select id="ngm-category-filter" style="min-width: 180px;">
                        <option value=""><?php esc_html_e( '— All Categories —', 'nexus-gallery-manager' ); ?></option>
                        <?php if ( ! is_wp_error( $categories ) ) : foreach ( $categories as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $cat_filter, $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
                        <?php endforeach; endif; ?>
                    </select>
                </div>
            </div>
            
            <div class="ngm-search" style="display:flex; align-items:center; gap:5px;">
                <input type="search" id="ngm-search-input" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_html_e('Search items...', 'nexus-gallery-manager'); ?>">
                <button class="button" id="ngm-btn-search"><?php esc_html_e('Search', 'nexus-gallery-manager'); ?></button>
            </div>
            
            <script>
            document.getElementById('ngm-category-filter').addEventListener('change', function() {
                var url = new URL(window.location.href);
                if (this.value) { url.searchParams.set('ngm_cat', this.value); } 
                else { url.searchParams.delete('ngm_cat'); }
                window.location.href = url.href;
            });
            document.getElementById('ngm-btn-search').addEventListener('click', function() {
                var url = new URL(window.location.href);
                var s = document.getElementById('ngm-search-input').value;
                if(s) url.searchParams.set('ngm_s', s); else url.searchParams.delete('ngm_s');
                window.location.href = url.href;
            });
            document.getElementById('ngm-search-input').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') document.getElementById('ngm-btn-search').click();
            });
            </script>
        </div>

        <!-- Add Video Form (hidden by default) -->
        <div id="ngm-video-form" class="ngm-video-form" style="display:none;">
            <h3><?php esc_html_e( 'Add External Video', 'nexus-gallery-manager' ); ?></h3>
            <div class="ngm-video-form-row">
                <div class="ngm-vf-col">
                    <label><?php esc_html_e( 'Provider', 'nexus-gallery-manager' ); ?></label>
                    <select id="ngm-vf-provider">
                        <option value="youtube">YouTube</option>
                        <option value="vimeo">Vimeo</option>
                        <option value="dailymotion">Dailymotion</option>
                        <option value="videopress">VideoPress</option>
                    </select>
                </div>
                <div class="ngm-vf-col ngm-vf-url-col">
                    <label><?php esc_html_e( 'Video URL', 'nexus-gallery-manager' ); ?></label>
                    <div class="ngm-vf-url-row">
                        <input type="url" id="ngm-vf-url" placeholder="https://...">
                    </div>
                </div>

                <div class="ngm-vf-col">
                    <label><?php esc_html_e( 'Category', 'nexus-gallery-manager' ); ?></label>
                    <select id="ngm-vf-category">
                        <option value=""><?php esc_html_e( '— Default (All) —', 'nexus-gallery-manager' ); ?></option>
                        <?php if ( ! is_wp_error( $categories ) ) : foreach ( $categories as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
                        <?php endforeach; endif; ?>
                        <option value="new" style="font-weight:bold;"><?php esc_html_e( '+ Create New Category...', 'nexus-gallery-manager' ); ?></option>
                    </select>
                </div>
                <div class="ngm-vf-col" id="ngm-vf-new-cat" style="display:none;">
                    <label><?php esc_html_e( 'New Category Name', 'nexus-gallery-manager' ); ?></label>
                    <input type="text" id="ngm-vf-new-cat-name" placeholder="Summer 2026...">
                </div>
                <div class="ngm-vf-col ngm-vf-actions">
                    <button type="button" id="ngm-vf-submit" class="button button-primary"><?php esc_html_e( 'Add Video', 'nexus-gallery-manager' ); ?></button>
                    <button type="button" id="ngm-vf-cancel" class="button"><?php esc_html_e( 'Cancel', 'nexus-gallery-manager' ); ?></button>
                </div>
            </div>
            <p class="ngm-vf-desc"><?php esc_html_e( 'Thumbnail auto-detected for YouTube/Vimeo. Set a custom thumbnail from the item detail panel after adding.', 'nexus-gallery-manager' ); ?></p>
        </div>

        <p class="ngm-instruction" style="margin-top:0; margin-bottom:15px; font-size:13px; font-weight:600; color:#50575e;">
            <?php esc_html_e( 'For external videos use the button. Photos and self-hosted videos can be added using the media library (drag and drop supported).', 'nexus-gallery-manager' ); ?>
        </p>

        <!-- Main layout: Grid + Detail Panel -->
        <div class="ngm-manager" id="ngm-manager">

            <div class="ngm-grid-area" id="ngm-grid-area">
                <div class="ngm-item-grid" id="ngm-item-grid">
                    <?php if ( $query->have_posts() ) : while ( $query->have_posts() ) : $query->the_post();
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
                    <?php endwhile; wp_reset_postdata(); else : ?>
                    <div class="ngm-empty-state">
                        <span class="dashicons dashicons-format-gallery"></span>
                        <p><?php esc_html_e( 'Drag and drop photos/videos onto the Media Library or click "Add Media" to get started.', 'nexus-gallery-manager' ); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if ( $total > 50 ) : ?>
                <div id="ngm-load-more-wrap" style="text-align:center; padding:20px 0; border-top:1px solid #c3c4c7; margin-top:20px;">
                    <p style="color:#646970; font-size:13px; margin-bottom:15px; font-weight:500;">
                        <?php printf( esc_html__( 'Showing %s of %s media items', 'nexus-gallery-manager' ), '<span id="ngm-shown-count">' . esc_html($query->post_count) . '</span>', '<span id="ngm-total-count">' . esc_html($total) . '</span>' ); ?>
                    </p>
                    <button class="button button-large" id="ngm-btn-load-more" data-total="<?php echo esc_attr($total); ?>" data-page="1">
                        <?php esc_html_e( 'Load More', 'nexus-gallery-manager' ); ?>
                    </button>
                    <span class="spinner" id="ngm-load-spinner" style="float:none; margin-top:0;"></span>
                </div>
                <?php endif; ?>
            </div>

            <!-- Detail Panel -->
            <div class="ngm-detail-panel" id="ngm-detail-panel" style="display:none;">
                <div class="ngm-detail-inner" id="ngm-detail-inner">
                    <p class="ngm-detail-loading"><?php esc_html_e( 'Loading…', 'nexus-gallery-manager' ); ?></p>
                </div>
            </div>

        </div>
    </div>
    <?php
    wp_reset_postdata();
}
