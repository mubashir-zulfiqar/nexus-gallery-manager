<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Add meta box ────────────────────────────────────────────────────────────────

function ngm_add_meta_boxes() {
    add_meta_box(
        'ngm_item_settings',
        esc_html__( 'Gallery Item Settings', 'nexus-gallery-manager' ),
        'ngm_render_meta_box',
        'nexus_gallery_item',
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes', 'ngm_add_meta_boxes' );

// ── Render meta box ─────────────────────────────────────────────────────────────

function ngm_render_meta_box( $post ) {
    wp_nonce_field( 'ngm_save_meta', 'ngm_meta_nonce' );

    $type     = get_post_meta( $post->ID, '_nexus_item_type', true )         ?: 'photo';
    $provider = get_post_meta( $post->ID, '_nexus_video_provider', true )    ?: 'youtube';
    $video_url= get_post_meta( $post->ID, '_nexus_video_url', true )         ?: '';
    $duration = get_post_meta( $post->ID, '_nexus_video_duration', true )    ?: '';
    $alt      = get_post_meta( $post->ID, '_nexus_item_alt', true )          ?: '';
    ?>
    <div class="ngm-meta-box">

        <!-- Item Type -->
        <div class="ngm-field">
            <label class="ngm-label"><?php esc_html_e( 'Item Type', 'nexus-gallery-manager' ); ?></label>
            <div class="ngm-radio-group">
                <label class="ngm-radio-label">
                    <input type="radio" name="ngm_item_type" value="photo" <?php checked( $type, 'photo' ); ?>>
                    <?php esc_html_e( 'Photo', 'nexus-gallery-manager' ); ?>
                </label>
                <label class="ngm-radio-label">
                    <input type="radio" name="ngm_item_type" value="video" <?php checked( $type, 'video' ); ?>>
                    <?php esc_html_e( 'Video', 'nexus-gallery-manager' ); ?>
                </label>
            </div>
            <p class="ngm-desc"><?php esc_html_e( 'Use the Featured Image box (on the right) to set the display image or video thumbnail.', 'nexus-gallery-manager' ); ?></p>
        </div>

        <!-- Photo fields -->
        <div class="ngm-photo-fields" <?php echo $type === 'video' ? 'style="display:none"' : ''; ?>>
            <div class="ngm-field">
                <label class="ngm-label" for="ngm_item_alt"><?php esc_html_e( 'Alt Text', 'nexus-gallery-manager' ); ?></label>
                <input type="text" id="ngm_item_alt" name="ngm_item_alt"
                       value="<?php echo esc_attr( $alt ); ?>"
                       class="ngm-input" placeholder="<?php esc_attr_e( 'Describe the image for screen readers and SEO', 'nexus-gallery-manager' ); ?>">
            </div>
        </div>

        <!-- Video fields -->
        <div class="ngm-video-fields" <?php echo $type === 'photo' ? 'style="display:none"' : ''; ?>>

            <div class="ngm-field">
                <label class="ngm-label" for="ngm_video_provider"><?php esc_html_e( 'Video Provider', 'nexus-gallery-manager' ); ?></label>
                <select id="ngm_video_provider" name="ngm_video_provider" class="ngm-select">
                    <option value="youtube"     <?php selected( $provider, 'youtube' ); ?>>YouTube</option>
                    <option value="vimeo"       <?php selected( $provider, 'vimeo' ); ?>>Vimeo</option>
                    <option value="dailymotion" <?php selected( $provider, 'dailymotion' ); ?>>Dailymotion</option>
                    <option value="videopress"  <?php selected( $provider, 'videopress' ); ?>>VideoPress</option>
                    <option value="self_hosted" <?php selected( $provider, 'self_hosted' ); ?>><?php esc_html_e( 'Self-Hosted', 'nexus-gallery-manager' ); ?></option>
                </select>
            </div>

            <div class="ngm-field">
                <label class="ngm-label" for="ngm_video_url"><?php esc_html_e( 'Video URL', 'nexus-gallery-manager' ); ?></label>
                <input type="url" id="ngm_video_url" name="ngm_video_url"
                       value="<?php echo esc_attr( $video_url ); ?>"
                       class="ngm-input" placeholder="https://www.youtube.com/watch?v=...">
                <p class="ngm-desc"><?php esc_html_e( 'Full URL of the video. YouTube thumbnails are auto-detected if no Featured Image is set.', 'nexus-gallery-manager' ); ?></p>
            </div>

            <div class="ngm-field">
                <label class="ngm-label" for="ngm_video_duration"><?php esc_html_e( 'Duration Badge', 'nexus-gallery-manager' ); ?></label>
                <input type="text" id="ngm_video_duration" name="ngm_video_duration"
                       value="<?php echo esc_attr( $duration ); ?>"
                       class="ngm-input ngm-input-short" placeholder="3:42">
                <p class="ngm-desc"><?php esc_html_e( 'Optional. Shown as a badge on the thumbnail.', 'nexus-gallery-manager' ); ?></p>
            </div>

        </div>
    </div>
    <?php
}

// ── Save meta box data ──────────────────────────────────────────────────────────

function ngm_save_meta_box( $post_id ) {
    if ( ! isset( $_POST['ngm_meta_nonce'] ) ) return;
    if ( ! wp_verify_nonce( sanitize_key( $_POST['ngm_meta_nonce'] ), 'ngm_save_meta' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    $type = isset( $_POST['ngm_item_type'] ) && $_POST['ngm_item_type'] === 'video' ? 'video' : 'photo';
    update_post_meta( $post_id, '_nexus_item_type', $type );

    update_post_meta( $post_id, '_nexus_video_provider', sanitize_key( $_POST['ngm_video_provider'] ?? 'youtube' ) );
    update_post_meta( $post_id, '_nexus_video_url',      esc_url_raw( $_POST['ngm_video_url'] ?? '' ) );
    update_post_meta( $post_id, '_nexus_video_duration', sanitize_text_field( $_POST['ngm_video_duration'] ?? '' ) );
    update_post_meta( $post_id, '_nexus_item_alt',       sanitize_text_field( $_POST['ngm_item_alt'] ?? '' ) );
}
add_action( 'save_post_nexus_gallery_item', 'ngm_save_meta_box' );
