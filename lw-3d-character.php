<?php
/**
 * Plugin Name: LaunchWeb 3D Character Manager
 * Description: Upload a ZIP of PNG/WebP frames to swap the 3D scroll-animated character anytime from WP Admin.
 * Version: 1.1
 * Author: Chhaya Thapa
 */

if (!defined('ABSPATH')) exit;

// 1. Admin Menu mein "3D Character" tab add karein
add_action('admin_menu', function () {
    add_menu_page(
        '3D Character',
        '3D Character',
        'manage_options',
        'lw-3d-character',
        'lw_3d_character_admin_page',
        'dashicons-superhero',
        60
    );
});

// 2. Admin Page UI + Safe WordPress ZIP Upload & Extract
function lw_3d_character_admin_page() {
    if (!current_user_can('manage_options')) return;

    $upload_dir = wp_upload_dir();
    $frames_dir = trailingslashit($upload_dir['basedir']) . 'lw-3d-frames/';
    $frames_url = trailingslashit($upload_dir['baseurl']) . 'lw-3d-frames/';
    $message    = '';

    if (isset($_POST['lw_upload_frames']) && check_admin_referer('lw_3d_upload_action', 'lw_3d_nonce')) {
        if (!isset($_FILES['frames_zip']) || $_FILES['frames_zip']['error'] !== UPLOAD_ERR_OK) {
            $err_code = isset($_FILES['frames_zip']['error']) ? $_FILES['frames_zip']['error'] : -1;
            $message = '<div class="notice notice-error"><p>Upload error (code: ' . intval($err_code) . '). File size limit check karein ya WebP/smaller ZIP try karein.</p></div>';
        } else {
            $file_type = wp_check_filetype($_FILES['frames_zip']['name']);

            if (strtolower($file_type['ext']) !== 'zip') {
                $message = '<div class="notice notice-error"><p>Please sirf ek valid <strong>.zip</strong> file upload karein.</p></div>';
            } else {
                @set_time_limit(120);
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();

                // Temp folder bana kar safely extract karein
                $temp_dir = trailingslashit($upload_dir['basedir']) . 'lw-3d-temp/';
                if (file_exists($temp_dir)) {
                    $old_temp = glob($temp_dir . '*');
                    foreach ($old_temp as $f) {
                        if (is_file($f)) @unlink($f);
                    }
                } else {
                    wp_mkdir_p($temp_dir);
                }

                $unzip_result = unzip_file($_FILES['frames_zip']['tmp_name'], $temp_dir);

                if (is_wp_error($unzip_result)) {
                    $message = '<div class="notice notice-error"><p>Unzip fail hua: ' . esc_html($unzip_result->get_error_message()) . '</p></div>';
                } else {
                    // Purane frames delete karein
                    if (file_exists($frames_dir)) {
                        $old_files = glob($frames_dir . '*');
                        foreach ($old_files as $f) {
                            if (is_file($f)) @unlink($f);
                        }
                    } else {
                        wp_mkdir_p($frames_dir);
                    }

                    // Sirf valid images move karein
                    $allowed_ext = ['png', 'webp', 'jpg', 'jpeg'];
                    $extracted_files = [];
                    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp_dir));

                    foreach ($iterator as $file) {
                        if ($file->isFile()) {
                            $base_name = $file->getFilename();
                            $ext = strtolower(pathinfo($base_name, PATHINFO_EXTENSION));
                            if (in_array($ext, $allowed_ext, true) && strpos($file->getPathname(), '__MACOSX') === false) {
                                @rename($file->getPathname(), $frames_dir . $base_name);
                                $extracted_files[] = $base_name;
                            }
                        }
                    }

                    // Temp folder cleanup
                    @array_map('unlink', glob($temp_dir . '*'));
                    @rmdir($temp_dir);

                    if (!empty($extracted_files)) {
                        natsort($extracted_files);
                        $extracted_files = array_values($extracted_files);

                        $frame_urls = array_map(function ($name) use ($frames_url) {
                            return $frames_url . rawurlencode($name);
                        }, $extracted_files);

                        update_option('lw_3d_frame_urls', $frame_urls);
                        $message = '<div class="notice notice-success"><p>Success! <strong>' . count($frame_urls) . ' frames</strong> upload aur set ho gaye hain. Apni site refresh karke dekhein!</p></div>';
                    } else {
                        $message = '<div class="notice notice-error"><p>ZIP mein koi valid PNG/WebP/JPG image nahi mili.</p></div>';
                    }
                }
            }
        }
    }

    $saved_frames = get_option('lw_3d_frame_urls', []);
    ?>
    <div class="wrap">
        <h1>LaunchWeb 3D Character Manager</h1>
        <p>Yahan se aap apni website ka 3D scroll character kabhi bhi badal sakte hain—bas apne PNG/WebP frames ki <strong>.zip</strong> file upload karein.</p>

        <?php echo $message; ?>

        <div style="background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:8px; max-width:600px; margin-top:20px;">
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('lw_3d_upload_action', 'lw_3d_nonce'); ?>
                <p>
                    <label for="frames_zip"><strong>Select Frames ZIP File:</strong></label><br><br>
                    <input type="file" name="frames_zip" id="frames_zip" accept=".zip" required>
                </p>
                <p style="margin-top:20px;">
                    <input type="submit" name="lw_upload_frames" class="button button-primary button-hero" value="Upload &amp; Update Character">
                </p>
            </form>
        </div>

        <div style="margin-top:24px;">
            <h3>Current Active Character:</h3>
            <?php if (!empty($saved_frames)): ?>
                <p><strong>Total Frames:</strong> <?php echo count($saved_frames); ?></p>
                <img src="<?php echo esc_url($saved_frames[0]); ?>" alt="Current Character Preview" style="max-width:260px; border-radius:12px; border:1px solid #ddd; background:#faf9f6;">
            <?php else: ?>
                <p>Abhi theme folder ke default frames use ho rahe hain. Naya character lagane ke liye upar ZIP upload karein.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

// 3. Theme ke main.js ko dynamically saved frames pass karein
add_action('wp_enqueue_scripts', function () {
    $saved_frames = get_option('lw_3d_frame_urls', []);
    if (!empty($saved_frames)) {
        wp_localize_script('launchweb-main', 'LW_3D_DATA', [
            'frames' => $saved_frames
        ]);
    }
}, 20);
