<?php
/**
 * Plugin Name: DanceMoves
 * Plugin URI: https://kieransimkin.co.uk/danceflow/dancemoves/
 * Description: BPM-synchronised web motion, effects and media clocks for JavaScript, React, Next.js and WordPress. https://kieransimkin.co.uk/
 * Version: 3.8.2
 * Author: Kieran Simkin
 * Author URI: https://kieransimkin.co.uk/
 * Requires at least: 6.7
 * Requires PHP: 8.0
 * Text Domain: dancemoves
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

define('DANCE_MOVES_VERSION', '3.8.2');
define('KS_EPK_ORIENTATION_VERSION', DANCE_MOVES_VERSION);

define('DANCE_MOVES_META_BPM', '_dance_moves_bpm');
define('DANCE_MOVES_META_LYRIC_TIMING', '_dance_moves_lyric_timing_id');
define('DANCE_MOVES_META_CUE_TIMING', '_dance_moves_cue_timing_id');
define('DANCE_MOVES_META_LYRIC_POPUPS', '_dance_moves_lyric_popups_enabled');
define('DANCE_MOVES_META_MASTER_DURATION', '_dance_moves_master_duration_ms');
define('DANCE_MOVES_META_EFFECT', '_dance_moves_effect');
define('DANCE_MOVES_CLAY_STARS_PAGE_ID', 252);

require_once __DIR__ . '/dance-moves-rudiments.php';
require_once __DIR__ . '/dance-moves-beat-alignment.php';
require_once __DIR__ . '/dance-moves-beat-timeline.php';
require_once __DIR__ . '/dance-moves-spectrum.php';
require_once __DIR__ . '/dance-moves-visualisers.php';
require_once __DIR__ . '/dance-moves-song-collection.php';

define('DANCE_MOVES_DOWNLOAD_QUERY_VAR', 'dance_moves_download');
define('DANCE_MOVES_DOWNLOAD_SIGNATURE_QUERY_VAR', 'dance_moves_download_signature');

function dance_moves_epk_download_mime_type($path) {
    return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'mp3' => 'audio/mpeg',
        'mp4' => 'video/mp4',
        default => '',
    };
}

function dance_moves_epk_download_normalize_relative_path($relative_path) {
    if (!is_string($relative_path)) {
        return '';
    }

    $relative_path = rawurldecode(trim(str_replace('\\', '/', $relative_path)));
    if (
        '' === $relative_path ||
        str_starts_with($relative_path, '/') ||
        str_contains($relative_path, ':') ||
        preg_match('/[\x00-\x1F\x7F]/', $relative_path) ||
        '' === dance_moves_epk_download_mime_type($relative_path)
    ) {
        return '';
    }

    $segments = explode('/', $relative_path);
    foreach ($segments as $segment) {
        if ('' === $segment || '.' === $segment || '..' === $segment) {
            return '';
        }
    }

    return implode('/', $segments);
}

function dance_moves_epk_download_relative_path_from_url($url) {
    if (!is_string($url) || '' === trim($url)) {
        return '';
    }

    $uploads = wp_get_upload_dir();
    if (!empty($uploads['error']) || empty($uploads['baseurl'])) {
        return '';
    }

    $url_parts = wp_parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $base_parts = wp_parse_url($uploads['baseurl']);
    if (!is_array($url_parts) || !is_array($base_parts) || empty($url_parts['path']) || empty($base_parts['path'])) {
        return '';
    }

    if (!empty($url_parts['host']) && strtolower($url_parts['host']) !== strtolower($base_parts['host'] ?? '')) {
        return '';
    }
    if (!empty($url_parts['scheme']) && strtolower($url_parts['scheme']) !== strtolower($base_parts['scheme'] ?? '')) {
        return '';
    }
    if (isset($url_parts['port']) && (int) $url_parts['port'] !== (int) ($base_parts['port'] ?? 0)) {
        return '';
    }

    $base_path = rtrim(rawurldecode($base_parts['path']), '/');
    $url_path = rawurldecode($url_parts['path']);
    if (!str_starts_with($url_path, $base_path . '/')) {
        return '';
    }

    return dance_moves_epk_download_normalize_relative_path(substr($url_path, strlen($base_path) + 1));
}

function dance_moves_epk_download_signature($relative_path) {
    return hash_hmac('sha256', $relative_path, wp_salt('auth'));
}

function dance_moves_epk_download_url($relative_path) {
    $relative_path = dance_moves_epk_download_normalize_relative_path($relative_path);
    if ('' === $relative_path) {
        return '';
    }

    return add_query_arg(
        array(
            DANCE_MOVES_DOWNLOAD_QUERY_VAR => $relative_path,
            DANCE_MOVES_DOWNLOAD_SIGNATURE_QUERY_VAR => dance_moves_epk_download_signature($relative_path),
        ),
        home_url('/')
    );
}

function dance_moves_epk_download_query_vars($query_vars) {
    $query_vars[] = DANCE_MOVES_DOWNLOAD_QUERY_VAR;
    $query_vars[] = DANCE_MOVES_DOWNLOAD_SIGNATURE_QUERY_VAR;
    return array_values(array_unique($query_vars));
}
add_filter('query_vars', 'dance_moves_epk_download_query_vars');

function dance_moves_epk_download_filter_content($content) {
    if (
        is_admin() ||
        !is_singular('page') ||
        !in_the_loop() ||
        !is_main_query() ||
        !class_exists('WP_HTML_Tag_Processor')
    ) {
        return $content;
    }

    $processor = new WP_HTML_Tag_Processor($content);
    $changed = false;

    while ($processor->next_tag('A')) {
        if (null === $processor->get_attribute('download')) {
            continue;
        }

        $relative_path = dance_moves_epk_download_relative_path_from_url($processor->get_attribute('href'));
        if ('' === $relative_path) {
            continue;
        }

        $download_url = dance_moves_epk_download_url($relative_path);
        if ('' !== $download_url) {
            $processor->set_attribute('href', $download_url);
            $changed = true;
        }
    }

    return $changed ? $processor->get_updated_html() : $content;
}
add_filter('the_content', 'dance_moves_epk_download_filter_content', 30);

function dance_moves_epk_download_not_found() {
    status_header(404);
    nocache_headers();
    exit;
}

function dance_moves_epk_download_serve() {
    $relative_path = dance_moves_epk_download_normalize_relative_path(
        (string) get_query_var(DANCE_MOVES_DOWNLOAD_QUERY_VAR, '')
    );
    if ('' === $relative_path) {
        return;
    }

    $signature = (string) get_query_var(DANCE_MOVES_DOWNLOAD_SIGNATURE_QUERY_VAR, '');
    if ('' === $signature || !hash_equals(dance_moves_epk_download_signature($relative_path), $signature)) {
        dance_moves_epk_download_not_found();
    }

    $uploads = wp_get_upload_dir();
    $base_directory = !empty($uploads['basedir']) ? realpath($uploads['basedir']) : false;
    $file_path = false !== $base_directory
        ? realpath($base_directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path))
        : false;
    $base_prefix = false !== $base_directory ? rtrim($base_directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : '';
    $mime_type = dance_moves_epk_download_mime_type($relative_path);

    if (
        false === $file_path ||
        '' === $base_prefix ||
        !str_starts_with($file_path, $base_prefix) ||
        !is_file($file_path) ||
        !is_readable($file_path) ||
        $mime_type !== dance_moves_epk_download_mime_type($file_path)
    ) {
        dance_moves_epk_download_not_found();
    }

    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    if (!in_array($method, array('GET', 'HEAD'), true)) {
        status_header(405);
        header('Allow: GET, HEAD');
        nocache_headers();
        exit;
    }

    $filename = wp_basename($file_path);
    $fallback_filename = sanitize_file_name(remove_accents($filename));
    if ('' === $fallback_filename) {
        $fallback_filename = 'video/mp4' === $mime_type ? 'epk-video.mp4' : 'epk-audio.mp3';
    }
    $fallback_filename = addcslashes($fallback_filename, "\\\"");
    $size = filesize($file_path);
    if (false === $size || $size < 0) {
        dance_moves_epk_download_not_found();
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    status_header(200);
    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mime_type);
    header('Content-Disposition: attachment; filename="' . $fallback_filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('Content-Length: ' . (string) $size);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    if ('video/mp4' === $mime_type) {
        // Avoid spooling large videos into nginx FastCGI temporary files.
        header('X-Accel-Buffering: no');
    }

    if ('HEAD' !== $method) {
        // Stream the already validated local media without loading it into memory.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- WP_Filesystem has no equivalent bounded binary download stream.
        readfile($file_path);
    }
    exit;
}
add_action('template_redirect', 'dance_moves_epk_download_serve', 0);

function dance_moves_orientation_adapters() {
    return array(
        130 => 'dying-for-a-diagnosis',
        140 => 'light-will-win',
        243 => 'presents-and-chocolate',
        252 => 'clay-stars',
        268 => 'fully-nocturnal',
        270 => 'amnesty-honestly',
        276 => 'walk-with-me',
        298 => 'dmitri-my-talisman',
        839 => 'california-screamin',
        1359 => 'a-whole-new-christmas',
    );
}

function dance_moves_shared_control_pages() {
    return array(
        250, 254, 260, 262, 264, 266, 272, 274, 278, 280,
        282, 284, 286, 288, 290, 292, 294, 296, 300, 302,
        304, 306, 308, 312, 314, 316, 318, 320, 322, 1359,
    );
}

function dance_moves_lyric_disclosure_ticks($page_id) {
    if (130 === (int) $page_id) {
        return 5;
    }
    if (243 === (int) $page_id) {
        return 7;
    }
    return 6;
}

function dance_moves_attachment_url($attachment_id) {
    $attachment_id = absint($attachment_id);
    if (!$attachment_id) {
        return '';
    }
    $url = wp_get_attachment_url($attachment_id);
    return is_string($url) ? esc_url_raw($url) : '';
}

function dance_moves_get_page_config($page_id) {
    $stored_bpm = get_post_meta($page_id, DANCE_MOVES_META_BPM, true);
    $bpm = is_numeric($stored_bpm) ? (float) $stored_bpm : 120.0;
    $source = is_numeric($stored_bpm) ? 'explicit' : 'fallback';
    if (!is_finite($bpm) || $bpm < 20 || $bpm > 400) {
        $bpm = 120.0;
        $source = 'fallback';
    }

    $alignment = dance_moves_resolve_beat_alignment(
        (string) get_post_meta($page_id, DANCE_MOVES_META_BEAT_ALIGNMENT, true),
        get_post_meta($page_id, DANCE_MOVES_META_ALIGNMENT_AUDIO, true),
        $source === 'explicit' ? $bpm : ''
    );
    $alignment_status = is_wp_error($alignment) ? 'invalid' : ($alignment ? $alignment['phase_status'] : 'unconfigured');
    if (is_wp_error($alignment)) { $alignment = null; }
    if ($alignment) {
        $bpm = $alignment['bpm'];
        if ($source !== 'explicit') { $source = 'analysis'; }
    }

    $timeline_enabled = '1' === (string)get_post_meta($page_id,DANCE_MOVES_META_USE_BEAT_TIMELINE,true);
    $timeline = $timeline_enabled ? dance_moves_resolve_beat_timeline(
        (string)get_post_meta($page_id,DANCE_MOVES_META_BEAT_TIMELINE,true),
        get_post_meta($page_id,DANCE_MOVES_META_ALIGNMENT_AUDIO,true)) : null;
    $timeline_status = !$timeline_enabled ? 'disabled' : (is_wp_error($timeline) || !$timeline ? 'invalid' : $timeline['review_status']);
    if (is_wp_error($timeline)) { $timeline=null; }
    if ($timeline && $source !== 'explicit' && !$alignment) {
        // A variable map has no single canonical BPM. This is only the initial
        // *nominal* UI value; audio-driven effects use its actual local tempo.
        $anchors=$timeline['beats'];
        $first=$anchors[0];$second=$anchors[1];
        $initial=60.0*$timeline['source_audio']['sample_rate']*($second['beat']-$first['beat'])/($second['frame']-$first['frame']);
        $bpm=max(20.0,min(400.0,$initial));$source='analysis';
    }

    $master_duration = get_post_meta($page_id, DANCE_MOVES_META_MASTER_DURATION, true);
    $master_duration = is_numeric($master_duration) && (float) $master_duration > 0 ? (float) $master_duration : 0.0;
    $spectrum = dance_moves_spectrum_page_config($page_id);
    $visualiser = dance_moves_visualiser_page_config($page_id);

    return array(
        'pageId' => absint($page_id),
        'version' => DANCE_MOVES_VERSION,
        'bpm' => $bpm,
        'bpmSource' => $source,
        'beatAlignment' => $alignment,
        'beatAlignmentStatus' => $alignment_status,
        'beatTimeline' => $timeline,
        'beatTimelineStatus' => $timeline_status,
        'fallbackBpm' => 120,
        'lyricTimingUrl' => dance_moves_attachment_url(get_post_meta($page_id, DANCE_MOVES_META_LYRIC_TIMING, true)),
        'wordTimingUrl' => dance_moves_attachment_url(get_post_meta($page_id, DANCE_MOVES_META_WORD_TIMING, true)),
        'spectrumRecordingUrl' => $spectrum['spectrumRecordingUrl'],
        'spectrumRenderer' => $spectrum['spectrumRenderer'],
        'visualiserRecordingUrl' => $visualiser['visualiserRecordingUrl'],
        'visualiserRenderer' => $visualiser['visualiserRenderer'],
        'visualiserRudiment' => $visualiser['visualiserRudiment'],
        'visualiserAxes' => $visualiser['visualiserAxes'],
        'visualiserSpriteTheme' => $visualiser['visualiserSpriteTheme'],
        'visualiserTerrainSource' => $visualiser['visualiserTerrainSource'],
        'visualiserSpectralDeform' => $visualiser['visualiserSpectralDeform'],
        'lyricPopupsEnabled' => '1' === (string) get_post_meta($page_id, DANCE_MOVES_META_LYRIC_POPUPS, true),
        'cueTimingUrl' => dance_moves_attachment_url(get_post_meta($page_id, DANCE_MOVES_META_CUE_TIMING, true)),
        'songCollectionEnabled' => get_post_meta($page_id,DANCE_MOVES_META_SONG_PAGE_TYPE,true)==='collection',
        'songs' => (function($report){return is_array($report)?$report['songs']:array();})(dance_moves_song_collection_config($page_id)),
        'masterDurationMilliseconds' => $master_duration,
        'tickDefinition' => 'sixteenth-of-beat',
        'ticksPerBeat' => 16,
        'longDurationQuantumTicks' => 16,
        'sharedControlTicks' => in_array((int) $page_id, dance_moves_shared_control_pages(), true) ? 8 : 0,
        'lyricDisclosureTicks' => dance_moves_lyric_disclosure_ticks($page_id),
        'effect' => dance_moves_sanitize_effect(get_post_meta($page_id, DANCE_MOVES_META_EFFECT, true)),
    );
}

function ks_epk_orientation_enqueue_runtime() {
    $page_id = get_queried_object_id();
    if (!$page_id || !is_page($page_id)) {
        return;
    }

    $adapters = dance_moves_orientation_adapters();
    $base_url = plugin_dir_url(__FILE__) . 'lib/';
    $config = dance_moves_get_page_config($page_id);
    // The WordPress build imports the shared JavaScript library. These values
    // select its controllers; aliases below never enqueue another engine.
    $config['orientationAdapter'] = $adapters[$page_id] ?? '';
    $config['clayEnabled'] = DANCE_MOVES_CLAY_STARS_PAGE_ID === (int) $page_id && !defined('KS_CLAY_STARS_EFFECTS_VERSION');
    $config['atlasUrl'] = $base_url . 'assets/paper-dreams-plane-atlas.png';
    $config['visualiserAssetBaseUrl'] = $base_url . 'assets/visualiser-sprites/';

    wp_enqueue_style(
        'dance-moves-core',
        $base_url . 'styles/dance-moves-core.css',
        array(),
        DANCE_MOVES_VERSION
    );
    $has_spectrum = !empty($config['spectrumRecordingUrl']);
    foreach ($config['songs'] as $song) {
        if (!empty($song['spectrumRecordingUrl'])) { $has_spectrum = true; break; }
    }
    if ($has_spectrum) {
        wp_enqueue_style('dance-moves-spectrum', $base_url . 'styles/spectrum.css', array('dance-moves-core'), DANCE_MOVES_VERSION);
    }
    $has_visualiser = !empty($config['visualiserRecordingUrl']) || !empty($config['visualiserRudiment']);
    foreach ($config['songs'] as $song) {
        if (!empty($song['visualiserRecordingUrl']) || !empty($song['visualiserRudiment'])) { $has_visualiser = true; break; }
    }
    if ($has_visualiser) {
        wp_enqueue_style('dance-moves-visualisers', $base_url . 'styles/visualisers.css', array('dance-moves-core'), DANCE_MOVES_VERSION);
    }

    wp_enqueue_script(
        'dance-moves-core',
        $base_url . 'wordpress.js',
        array(),
        DANCE_MOVES_VERSION,
        true
    );
    wp_localize_script('dance-moves-core', 'danceMovesConfig', $config);

    wp_enqueue_script(
        'dance-moves-effects',
        false,
        array('dance-moves-core'),
        DANCE_MOVES_VERSION,
        true
    );

    wp_enqueue_script(
        'dance-moves-catalogue-timing',
        false,
        array('dance-moves-core', 'dance-moves-effects'),
        DANCE_MOVES_VERSION,
        true
    );

    if (DANCE_MOVES_CLAY_STARS_PAGE_ID === (int) $page_id && !defined('KS_CLAY_STARS_EFFECTS_VERSION')) {
        wp_enqueue_style(
            'dance-moves-clay-stars',
            $base_url . 'styles/clay-stars-effects.css',
            array(),
            DANCE_MOVES_VERSION
        );
        wp_enqueue_script(
            'dance-moves-clay-stars',
            false,
            array('dance-moves-core'),
            DANCE_MOVES_VERSION,
            true
        );
    }

    if ('paper-planes' === $config['effect']) {
        wp_enqueue_style(
            'dance-moves-paper-dreams',
            $base_url . 'styles/paper-dreams-flight.css',
            array('dance-moves-core'),
            DANCE_MOVES_VERSION
        );
        wp_enqueue_script(
            'dance-moves-paper-dreams',
            false,
            array('dance-moves-core'),
            DANCE_MOVES_VERSION,
            true
        );
        wp_localize_script(
            'dance-moves-paper-dreams',
            'danceMovesPaperDreamsConfig',
            array(
                'effect' => $config['effect'],
                'atlasUrl' => $config['atlasUrl'],
                'planeCount' => 12,
                'compactPlaneCount' => 5,
                'bpm' => $config['bpm'],
                'effectBounds' => 'hero',
            )
        );
    }

    if (!isset($adapters[$page_id])) {
        return;
    }

    wp_enqueue_style(
        'ks-epk-device-orientation',
        $base_url . 'styles/ks-epk-device-orientation.css',
        array(),
        KS_EPK_ORIENTATION_VERSION
    );

    wp_enqueue_script(
        'ks-epk-device-orientation-core',
        false,
        array('dance-moves-core'),
        KS_EPK_ORIENTATION_VERSION,
        true
    );

    $orientation_dependencies = array('ks-epk-device-orientation-core', 'dance-moves-core');
    if (DANCE_MOVES_CLAY_STARS_PAGE_ID === (int) $page_id && !defined('KS_CLAY_STARS_EFFECTS_VERSION')) {
        $orientation_dependencies[] = 'dance-moves-clay-stars';
    }

    wp_enqueue_script(
        'ks-epk-device-orientation',
        false,
        $orientation_dependencies,
        KS_EPK_ORIENTATION_VERSION,
        true
    );

    wp_localize_script(
        'ks-epk-device-orientation',
        'ksEpkOrientationConfig',
        array(
            'adapter' => $adapters[$page_id],
            'pageId' => $page_id,
            'version' => KS_EPK_ORIENTATION_VERSION,
            'bpm' => $config['bpm'],
            'bpmSource' => $config['bpmSource'],
            'ticksPerBeat' => $config['ticksPerBeat'],
            'transitionTargetTicks' => 2,
        )
    );
}
add_action('wp_enqueue_scripts', 'ks_epk_orientation_enqueue_runtime', 20);

function ks_epk_motion_register_capture_type() {
    register_post_type('ks_motion_capture', array(
        'labels' => array(
            'name' => 'Motion Captures',
            'singular_name' => 'Motion Capture',
        ),
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => 'tools.php',
        'show_in_rest' => false,
        'supports' => array('title', 'editor'),
        'capabilities' => array_fill_keys(array(
            'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
            'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
            'edit_published_posts', 'create_posts', 'read',
        ), 'manage_options'),
        'map_meta_cap' => false,
    ));
}
add_action('init', 'ks_epk_motion_register_capture_type');

function ks_epk_motion_capture_permission(WP_REST_Request $request) {
    // WordPress authenticates the request (including cookie REST nonces) first.
    // A value distributed in plugin source must never authorize private writes.
    if (!current_user_can('manage_options')) {
        return new WP_Error('ks_motion_forbidden', 'Administrator authorization is required for motion capture.', array('status' => rest_authorization_required_code()));
    }

    $origin = get_http_origin();
    if ($origin && untrailingslashit($origin) !== untrailingslashit(home_url())) {
        return new WP_Error('ks_motion_origin', 'Motion captures must come from this site.', array('status' => 403));
    }

    $rate_key = 'ks_motion_user_' . get_current_user_id();
    $attempts = (int) get_transient($rate_key);
    if ($attempts >= 8) {
        return new WP_Error('ks_motion_rate', 'Too many motion captures. Try again later.', array('status' => 429));
    }
    set_transient($rate_key, $attempts + 1, 10 * MINUTE_IN_SECONDS);
    return true;
}

function ks_epk_motion_finite_number($value, $minimum, $maximum) {
    if (!is_numeric($value)) {
        return null;
    }
    $number = (float) $value;
    if (!is_finite($number) || $number < $minimum || $number > $maximum) {
        return null;
    }
    return $number;
}

function ks_epk_motion_store_capture(WP_REST_Request $request) {
    $payload = $request->get_json_params();
    if (!is_array($payload) || ($payload['schema'] ?? '') !== 'ks-epk-motion-recording/v1') {
        return new WP_Error('ks_motion_schema', 'Unsupported motion-capture schema.', array('status' => 400));
    }

    $samples = $payload['samples'] ?? null;
    if (!is_array($samples) || count($samples) < 1 || count($samples) > 500) {
        return new WP_Error('ks_motion_samples', 'A capture must contain between 1 and 500 samples.', array('status' => 400));
    }

    $clean_samples = array();
    foreach ($samples as $sample) {
        if (!is_array($sample)) {
            continue;
        }
        $milliseconds = ks_epk_motion_finite_number($sample['milliseconds'] ?? null, 0, 120000);
        $beta = ks_epk_motion_finite_number($sample['beta'] ?? null, -180, 180);
        $gamma = ks_epk_motion_finite_number($sample['gamma'] ?? null, -90, 90);
        if ($milliseconds === null || $beta === null || $gamma === null) {
            continue;
        }
        $alpha = $sample['alpha'] ?? null;
        $alpha = $alpha === null ? null : ks_epk_motion_finite_number($alpha, 0, 360);
        $clean_samples[] = array(
            'milliseconds' => $milliseconds,
            'alpha' => $alpha,
            'beta' => $beta,
            'gamma' => $gamma,
            'absolute' => !empty($sample['absolute']),
            'screenAngle' => ks_epk_motion_finite_number($sample['screenAngle'] ?? 0, -360, 360),
            'nativeTrusted' => !empty($sample['nativeTrusted']),
            'simulatedTrusted' => !empty($sample['simulatedTrusted']),
            'fieldParity' => !empty($sample['fieldParity']),
            'dispatchParity' => !empty($sample['dispatchParity']),
            'mapperParity' => !empty($sample['mapperParity']),
        );
    }
    if (count($clean_samples) !== count($samples)) {
        return new WP_Error('ks_motion_invalid_samples', 'One or more motion samples were invalid.', array('status' => 400));
    }

    $clean_failures = array();
    if (is_array($payload['failures'] ?? null)) {
        foreach (array_slice($payload['failures'], 0, 100) as $failure) {
            if (!is_array($failure)) {
                continue;
            }
            $clean_failures[] = array(
                'type' => sanitize_key((string) ($failure['type'] ?? 'unknown')),
                'sample' => isset($failure['sample']) ? absint($failure['sample']) : null,
                'validPairs' => isset($failure['validPairs']) ? absint($failure['validPairs']) : null,
            );
        }
    }

    $clean_payload = array(
        'schema' => 'ks-epk-motion-recording/v1',
        'capturedAt' => sanitize_text_field((string) ($payload['capturedAt'] ?? '')),
        'userAgent' => sanitize_text_field((string) ($payload['userAgent'] ?? '')),
        'screenAngle' => ks_epk_motion_finite_number($payload['screenAngle'] ?? 0, -360, 360),
        'targetDurationMilliseconds' => ks_epk_motion_finite_number($payload['targetDurationMilliseconds'] ?? 0, 0, 120000),
        'captureDurationMilliseconds' => ks_epk_motion_finite_number($payload['captureDurationMilliseconds'] ?? 0, 0, 120000),
        'sampledDurationMilliseconds' => ks_epk_motion_finite_number($payload['sampledDurationMilliseconds'] ?? 0, 0, 120000),
        'processedPairCount' => min(100000, absint($payload['processedPairCount'] ?? count($clean_samples))),
        'storedSampleCount' => count($clean_samples),
        'storageIntervalMilliseconds' => ks_epk_motion_finite_number($payload['storageIntervalMilliseconds'] ?? 0, 0, 120000),
        'sampleStrategy' => sanitize_key((string) ($payload['sampleStrategy'] ?? 'legacy')),
        'fullWindowObserved' => !empty($payload['fullWindowObserved']),
        'expectedDifference' => sanitize_text_field((string) ($payload['expectedDifference'] ?? '')),
        'passed' => !empty($payload['passed']),
        'failureCount' => min(100000, absint($payload['failureCount'] ?? count($clean_failures))),
        'failures' => $clean_failures,
        'samples' => $clean_samples,
    );
    $encoded = wp_json_encode($clean_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded) || strlen($encoded) > 262144) {
        return new WP_Error('ks_motion_size', 'The motion capture is too large.', array('status' => 413));
    }

    $post_id = wp_insert_post(array(
        'post_type' => 'ks_motion_capture',
        'post_status' => 'private',
        'post_author' => get_current_user_id(),
        'post_title' => 'Phone motion capture ' . current_time('Y-m-d H:i:s'),
        'post_content' => $encoded,
    ), true);
    if (is_wp_error($post_id)) {
        return $post_id;
    }
    update_post_meta($post_id, '_ks_motion_passed', !empty($clean_payload['passed']) ? '1' : '0');
    update_post_meta($post_id, '_ks_motion_sample_count', count($clean_samples));
    update_post_meta($post_id, '_ks_motion_sha256', hash('sha256', $encoded));

    return rest_ensure_response(array(
        'captureId' => $post_id,
        'sampleCount' => count($clean_samples),
        'storedPrivately' => true,
    ));
}

function ks_epk_motion_register_rest_route() {
    register_rest_route('ks-epk-motion/v1', '/capture', array(
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => 'ks_epk_motion_store_capture',
        'permission_callback' => 'ks_epk_motion_capture_permission',
    ));
}
add_action('rest_api_init', 'ks_epk_motion_register_rest_route');

function dance_moves_sanitize_bpm($value) {
    if ($value === '' || $value === null) {
        return '';
    }
    if (!is_numeric($value)) {
        return '';
    }
    $number = (float) $value;
    if (!is_finite($number) || $number < 20 || $number > 400) {
        return '';
    }
    return round($number, 3);
}

function dance_moves_sanitize_attachment_id($value) {
    return absint($value);
}

function dance_moves_sanitize_duration($value) {
    if (!is_numeric($value)) {
        return 0;
    }
    $number = (float) $value;
    return is_finite($number) && $number > 0 && $number <= DAY_IN_SECONDS * 1000 ? round($number, 3) : 0;
}

function dance_moves_sanitize_effect($value) {
    $value = sanitize_key((string) $value);
    return in_array($value, array('', 'paper-planes'), true) ? $value : '';
}

function dance_moves_meta_auth($allowed, $meta_key, $post_id) {
    return current_user_can('edit_post', $post_id);
}

function dance_moves_register_page_meta() {
    register_post_meta('page', DANCE_MOVES_META_BEAT_TIMELINE, array(
        'type'=>'string','single'=>true,'default'=>'',
        'sanitize_callback'=>'dance_moves_sanitize_beat_timeline','auth_callback'=>'dance_moves_meta_auth',
        'show_in_rest'=>true,'revisions_enabled'=>true,
    ));
    register_post_meta('page', DANCE_MOVES_META_USE_BEAT_TIMELINE, array(
        'type'=>'boolean','single'=>true,'default'=>false,
        'sanitize_callback'=>'rest_sanitize_boolean','auth_callback'=>'dance_moves_meta_auth',
        'show_in_rest'=>true,'revisions_enabled'=>true,
    ));
    register_post_meta('page', DANCE_MOVES_META_BEAT_ALIGNMENT, array(
        'type' => 'string', 'single' => true, 'default' => '',
        'sanitize_callback' => 'dance_moves_sanitize_beat_alignment', 'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true, 'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_ALIGNMENT_AUDIO, array(
        'type' => 'integer', 'single' => true, 'default' => 0,
        'sanitize_callback' => 'dance_moves_sanitize_attachment_id', 'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true, 'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_BPM, array(
        'type' => 'number',
        'single' => true,
        'default' => 0,
        'sanitize_callback' => 'dance_moves_sanitize_bpm',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true,
        'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_LYRIC_TIMING, array(
        'type' => 'integer',
        'single' => true,
        'default' => 0,
        'sanitize_callback' => 'dance_moves_sanitize_attachment_id',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true,
        'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_CUE_TIMING, array(
        'type' => 'integer',
        'single' => true,
        'default' => 0,
        'sanitize_callback' => 'dance_moves_sanitize_attachment_id',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true,
        'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_LYRIC_POPUPS, array(
        'type' => 'boolean',
        'single' => true,
        'default' => false,
        'sanitize_callback' => 'rest_sanitize_boolean',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true,
        'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_MASTER_DURATION, array(
        'type' => 'number',
        'single' => true,
        'default' => 0,
        'sanitize_callback' => 'dance_moves_sanitize_duration',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => false,
        'revisions_enabled' => true,
    ));
    register_post_meta('page', DANCE_MOVES_META_EFFECT, array(
        'type' => 'string',
        'single' => true,
        'default' => '',
        'sanitize_callback' => 'dance_moves_sanitize_effect',
        'auth_callback' => 'dance_moves_meta_auth',
        'show_in_rest' => true,
        'revisions_enabled' => true,
    ));
}
add_action('init', 'dance_moves_register_page_meta');

function dance_moves_revision_meta_keys($keys) {
    return array_values(array_unique(array_merge($keys, array(
        DANCE_MOVES_META_BPM,
        DANCE_MOVES_META_BEAT_ALIGNMENT,
        DANCE_MOVES_META_BEAT_TIMELINE,
        DANCE_MOVES_META_USE_BEAT_TIMELINE,
        DANCE_MOVES_META_ALIGNMENT_AUDIO,
        DANCE_MOVES_META_LYRIC_TIMING,
        DANCE_MOVES_META_CUE_TIMING,
        DANCE_MOVES_META_LYRIC_POPUPS,
        DANCE_MOVES_META_MASTER_DURATION,
        DANCE_MOVES_META_EFFECT,
    ))));
}
add_filter('wp_post_revision_meta_keys', 'dance_moves_revision_meta_keys');

function dance_moves_add_meta_box() {
    add_meta_box(
        'dance-moves-epk-timing',
        'EPK Timing',
        'dance_moves_render_meta_box',
        'page',
        'side',
        'default'
    );
}
add_action('add_meta_boxes_page', 'dance_moves_add_meta_box');

function dance_moves_file_field($post_id, $label, $field_name, $meta_key, $allowed_extensions) {
    $attachment_id = absint(get_post_meta($post_id, $meta_key, true));
    $url = dance_moves_attachment_url($attachment_id);
    $filename = $attachment_id ? basename((string) get_attached_file($attachment_id)) : '';
    ?>
    <div class="dance-moves-file-field" data-allowed-extensions="<?php echo esc_attr(implode(',', $allowed_extensions)); ?>">
        <label for="<?php echo esc_attr($field_name); ?>"><strong><?php echo esc_html($label); ?></strong></label>
        <input type="hidden" id="<?php echo esc_attr($field_name); ?>" name="<?php echo esc_attr($field_name); ?>" value="<?php echo esc_attr($attachment_id); ?>">
        <p class="dance-moves-file-name" aria-live="polite"><?php echo $filename ? esc_html($filename) : 'No file selected'; ?></p>
        <?php if ($url) : ?>
            <p><a class="dance-moves-file-url" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">View timing file</a></p>
        <?php else : ?>
            <p><a class="dance-moves-file-url" href="#" target="_blank" rel="noopener noreferrer" hidden>View timing file</a></p>
        <?php endif; ?>
        <p>
            <button type="button" class="button dance-moves-select-file">Choose file</button>
            <button type="button" class="button-link-delete dance-moves-clear-file"<?php echo $attachment_id ? '' : ' hidden'; ?>>Clear</button>
        </p>
    </div>
    <?php
}

function dance_moves_render_meta_box($post) {
    wp_nonce_field('dance_moves_save_epk_timing', 'dance_moves_epk_timing_nonce');
    $stored_bpm = get_post_meta($post->ID, DANCE_MOVES_META_BPM, true);
    $display_bpm = is_numeric($stored_bpm) && (float) $stored_bpm >= 20 && (float) $stored_bpm <= 400 ? $stored_bpm : '';
    $clock_config = dance_moves_get_page_config($post->ID);
    $bpm_description = $display_bpm === '' ? 'Unknown; DanceMoves currently uses the 120 BPM fallback.' : 'Stored as the page BPM property.';
    if ($display_bpm === '' && $clock_config['bpmSource'] === 'analysis') {
        $bpm_description = sprintf('Canonical BPM unknown; using the source-bound analysis estimate %.7f BPM.', $clock_config['bpm']);
    }
    ?>
    <p>
        <label for="dance_moves_bpm"><strong>BPM</strong></label>
        <input class="widefat" type="number" min="20" max="400" step="0.001" id="dance_moves_bpm" name="dance_moves_bpm" value="<?php echo esc_attr($display_bpm); ?>" placeholder="120">
        <span class="description"><?php echo esc_html($bpm_description); ?></span>
    </p>
    <?php
    $alignment_json = (string) get_post_meta($post->ID, DANCE_MOVES_META_BEAT_ALIGNMENT, true);
    ?>
    <p>
        <label for="dance_moves_beat_alignment"><strong>Beat alignment reading (StemLab JSON)</strong></label>
        <textarea class="widefat" rows="7" id="dance_moves_beat_alignment" name="dance_moves_beat_alignment" aria-describedby="dance-moves-alignment-help"><?php echo esc_textarea($alignment_json); ?></textarea>
        <span class="description" id="dance-moves-alignment-help">Paste beat-alignment.json exported with --audio. Retains fractional signed pips (64 per beat), selected BPM, first beat, detector, source hashes and authority. Estimated phase remains estimated. Blank means unverified phase, not a confirmed zero offset. Lyrics and cues keep their original timestamps.</span>
    </p>
    <?php
    dance_moves_file_field($post->ID, 'Analysed Master Audio', 'dance_moves_alignment_audio_id', DANCE_MOVES_META_ALIGNMENT_AUDIO, array('mp3', 'wav', 'flac', 'm4a', 'ogg'));
    $timeline_json=(string)get_post_meta($post->ID,DANCE_MOVES_META_BEAT_TIMELINE,true);
    $timeline_enabled='1'===(string)get_post_meta($post->ID,DANCE_MOVES_META_USE_BEAT_TIMELINE,true);
    ?>
    <p><label><input type="checkbox" name="dance_moves_use_beat_timeline" value="1"<?php checked($timeline_enabled); ?>>
      <strong>Use corrected variable-tempo beat map (optional)</strong></label>
      <span class="description">Overrides fixed-BPM motion timing only for the matching verified master. Leave unchecked for the existing BPM/offset behaviour.</span></p>
    <p><label for="dance_moves_beat_timeline"><strong>StemLab full beat timeline JSON</strong></label>
      <textarea class="widefat" rows="7" id="dance_moves_beat_timeline" name="dance_moves_beat_timeline" aria-describedby="dance-moves-timeline-help"><?php echo esc_textarea($timeline_json); ?></textarea>
      <span class="description" id="dance-moves-timeline-help">Paste the complete beat-timeline.v1 JSON from StemLab. Uses the same Analysed Master Audio attachment; validates its SHA-256. Beat 1, variable BPM and sync phase are reconstructed from precise source frames. Uncheck to use the original fixed BPM and offset.</span></p>
    <?php
    if ($clock_config['beatTimelineStatus']==='invalid') {
        echo '<p class="description">The selected variable-tempo map is invalid; it will not be applied. Fixed BPM timing remains available.</p>';
    } elseif ($clock_config['beatTimeline']) {
        $map=$clock_config['beatTimeline'];
        echo '<p class="description">Variable tempo active: '.esc_html((string)count($map['beats'])).
            ' beat anchors; Beat 1 #'.esc_html((string)$map['origin_beat']).'; '.
            esc_html($map['review_status']).'. Original fixed-BPM reading retained.</p>';
    }
    $reading = $clock_config['beatAlignment'];
    if ($reading) {
        echo '<p class="description">' . esc_html(sprintf('%.7f BPM; first beat %.7f s; %s pips; %s / %s; phase %s.', $reading['bpm'], $reading['first_beat_seconds'], $reading['exact_offset_pips'], $reading['bpm_basis'], $reading['analysis_id'], $reading['phase_status'])) . '</p>';
    } elseif ($clock_config['beatAlignmentStatus'] === 'invalid') {
        echo '<p class="description">The saved reading cannot be applied: its values or selected master no longer validate. Existing timing metadata is retained.</p>';
    }
    dance_moves_file_field($post->ID, 'Lyric Timing File', 'dance_moves_lyric_timing_id', DANCE_MOVES_META_LYRIC_TIMING, array('lrc'));
    dance_moves_file_field($post->ID, 'Cue Timing File', 'dance_moves_cue_timing_id', DANCE_MOVES_META_CUE_TIMING, array('lrc', 'cue'));
    dance_moves_file_field($post->ID, 'Per-word Lyric Timing File', 'dance_moves_word_timing_id', DANCE_MOVES_META_WORD_TIMING, array('lrc','tsv','json'));
    $lyric_popups_enabled = '1' === (string) get_post_meta($post->ID, DANCE_MOVES_META_LYRIC_POPUPS, true);
    $effect = dance_moves_sanitize_effect(get_post_meta($post->ID, DANCE_MOVES_META_EFFECT, true));
    ?>
    <p>
        <label>
            <input type="checkbox" name="dance_moves_lyric_popups_enabled" value="1"<?php checked($lyric_popups_enabled); ?>>
            <strong>Timed lyric pop-ups</strong>
        </label>
        <span class="description">Opt in only after the EPK has a song-specific lyric treatment based on its visual-language record. DanceMoves supplies the timing and neutral fallback; the page supplies the art direction.</span>
    </p>
    <p>
        <label for="dance_moves_effect"><strong>Ambient effect</strong></label>
        <select class="widefat" id="dance_moves_effect" name="dance_moves_effect">
            <option value=""<?php selected($effect, ''); ?>>None</option>
            <option value="paper-planes"<?php selected($effect, 'paper-planes'); ?>>Paper planes</option>
        </select>
        <span class="description">Page property only. The effect uses this page's BPM and does not identify a release by ID or title.</span>
    </p>
    <?php
}

function dance_moves_admin_assets($hook) {
    if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }
    $screen = get_current_screen();
    if (!$screen || 'page' !== $screen->post_type) {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script(
        'dance-moves-admin',
        plugin_dir_url(__FILE__) . 'lib/admin.min.js',
        array('jquery'),
        DANCE_MOVES_VERSION,
        true
    );
}
add_action('admin_enqueue_scripts', 'dance_moves_admin_assets');

function dance_moves_timing_upload_mimes($mimes) {
    $mimes['lrc'] = 'text/plain';
    $mimes['cue'] = 'text/plain';
    return $mimes;
}
add_filter('upload_mimes', 'dance_moves_timing_upload_mimes');

function dance_moves_timing_filetype($data, $file, $filename, $mimes) {
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($extension, array('lrc', 'cue'), true)) {
        return $data;
    }
    $size = is_readable($file) ? filesize($file) : false;
    $contents = is_int($size) && $size <= 1048576 ? file_get_contents($file) : false;
    if (!is_string($contents) || strpos($contents, "\0") !== false || !preg_match('//u', $contents)) {
        return $data;
    }
    $data['ext'] = $extension;
    $data['type'] = 'text/plain';
    $data['proper_filename'] = $filename;
    return $data;
}
add_filter('wp_check_filetype_and_ext', 'dance_moves_timing_filetype', 10, 4);

function dance_moves_validate_timing_attachment($attachment_id, $kind) {
    $attachment_id = absint($attachment_id);
    if (!$attachment_id) {
        return true;
    }
    if ('attachment' !== get_post_type($attachment_id)) {
        return new WP_Error('dance_moves_attachment', 'The selected timing file is not a Media Library attachment.');
    }
    $path = get_attached_file($attachment_id);
    if (!$path || !is_readable($path) || filesize($path) > 1048576) {
        return new WP_Error('dance_moves_file', 'The timing file is missing, unreadable, or larger than 1 MiB.');
    }
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $allowed = 'lyric' === $kind ? array('lrc') : array('lrc', 'cue');
    if (!in_array($extension, $allowed, true)) {
        return new WP_Error('dance_moves_extension', 'The selected file extension is not valid for this field.');
    }
    $contents = file_get_contents($path);
    if (!is_string($contents) || strpos($contents, "\0") !== false || strpos($contents, "\xEF\xBF\xBD") !== false || !preg_match('//u', $contents)) {
        return new WP_Error('dance_moves_utf8', 'Timing files must be valid UTF-8 with no replacement or null characters.');
    }
    preg_match_all('/\[(\d{1,3}):(\d{2})(?:[\.:](\d{1,3}))?\]/', $contents, $matches, PREG_SET_ORDER);
    if (!$matches) {
        return new WP_Error('dance_moves_timestamps', 'The timing file must contain at least one LRC or CUE timestamp.');
    }
    $previous = -1.0;
    foreach ($matches as $match) {
        $fraction = isset($match[3]) ? (float) ('0.' . str_pad($match[3], 3, '0')) : 0.0;
        $seconds = ((int) $match[1] * 60) + (int) $match[2] + $fraction;
        if ($seconds < $previous) {
            return new WP_Error('dance_moves_order', 'Timing-file timestamps must be monotonic.');
        }
        $previous = $seconds;
    }
    return true;
}

function dance_moves_queue_admin_error($message) {
    set_transient('dance_moves_admin_error_' . get_current_user_id(), sanitize_text_field($message), 60);
}

function dance_moves_admin_notice() {
    $key = 'dance_moves_admin_error_' . get_current_user_id();
    $message = get_transient($key);
    if (!$message) {
        return;
    }
    delete_transient($key);
    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($message) . '</p></div>';
}
add_action('admin_notices', 'dance_moves_admin_notice');

function dance_moves_save_page_meta($post_id) {
    if (!isset($_POST['dance_moves_epk_timing_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dance_moves_epk_timing_nonce'])), 'dance_moves_save_epk_timing')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (isset($_POST['dance_moves_word_timing_id'])) {
        $word_check=dance_moves_validate_word_timing_attachment(absint($_POST['dance_moves_word_timing_id']));
        if (is_wp_error($word_check)) {dance_moves_queue_admin_error($word_check->get_error_message().' Previous EPK timing metadata was preserved.');return;}
    }
    $raw_bpm = isset($_POST['dance_moves_bpm']) ? trim((string) wp_unslash($_POST['dance_moves_bpm'])) : '';
    $timeline_enabled=isset($_POST['dance_moves_use_beat_timeline']);
    $timeline_json=isset($_POST['dance_moves_beat_timeline']) ? (string)wp_unslash($_POST['dance_moves_beat_timeline'])
        : (string)get_post_meta($post_id,DANCE_MOVES_META_BEAT_TIMELINE,true);
    $timeline_audio=isset($_POST['dance_moves_alignment_audio_id']) ? absint($_POST['dance_moves_alignment_audio_id'])
        : absint(get_post_meta($post_id,DANCE_MOVES_META_ALIGNMENT_AUDIO,true));
    // Verify BEFORE modifying any page timing metadata; errors preserve prior state.
    $timeline_check=dance_moves_resolve_beat_timeline($timeline_json,$timeline_audio);
    // Disabled maps are not active: permit disabling a stale/invalid map.
    if (!$timeline_enabled && is_wp_error($timeline_check)) { $timeline_check=null; $timeline_json=''; }
    if (is_wp_error($timeline_check) || ($timeline_enabled && !$timeline_check)) {
        $message=is_wp_error($timeline_check) ? $timeline_check->get_error_message() : 'Enable variable tempo only with a valid map.';
        dance_moves_queue_admin_error($message . ' Previous EPK timing metadata was preserved.');
        return;
    }
    if (isset($_POST['dance_moves_beat_alignment'])) {
        $alignment_json = (string) wp_unslash($_POST['dance_moves_beat_alignment']);
        $alignment_audio = isset($_POST['dance_moves_alignment_audio_id']) ? absint($_POST['dance_moves_alignment_audio_id']) : 0;
        $alignment = dance_moves_resolve_beat_alignment($alignment_json, $alignment_audio,
            $timeline_enabled && $timeline_check ? '' : $raw_bpm);
        if (is_wp_error($alignment)) {
            dance_moves_queue_admin_error($alignment->get_error_message() . ' Previous EPK timing metadata was preserved.');
            return;
        }
        if ($alignment) {
            update_post_meta($post_id, DANCE_MOVES_META_BEAT_ALIGNMENT, dance_moves_sanitize_beat_alignment($alignment_json));
            update_post_meta($post_id, DANCE_MOVES_META_ALIGNMENT_AUDIO, $alignment_audio);
        } else {
            delete_post_meta($post_id, DANCE_MOVES_META_BEAT_ALIGNMENT);
            delete_post_meta($post_id, DANCE_MOVES_META_ALIGNMENT_AUDIO);
        }
    }
    // Save the opt-in map separately; never overwrite the v1 constant-tempo reading.
    if ($timeline_check) {
        update_post_meta($post_id,DANCE_MOVES_META_BEAT_TIMELINE,dance_moves_sanitize_beat_timeline($timeline_json));
        update_post_meta($post_id,DANCE_MOVES_META_ALIGNMENT_AUDIO,$timeline_audio);
    } else {
        delete_post_meta($post_id,DANCE_MOVES_META_BEAT_TIMELINE);
    }
    update_post_meta($post_id,DANCE_MOVES_META_USE_BEAT_TIMELINE,$timeline_enabled ? '1' : '0');
    if ($raw_bpm === '') {
        delete_post_meta($post_id, DANCE_MOVES_META_BPM);
    } else {
        $bpm = dance_moves_sanitize_bpm($raw_bpm);
        if ($bpm === '') {
            dance_moves_queue_admin_error('BPM must be a finite number from 20 to 400. The previous value was preserved.');
        } else {
            update_post_meta($post_id, DANCE_MOVES_META_BPM, $bpm);
        }
    }

    $fields = array(
        'dance_moves_lyric_timing_id' => array(DANCE_MOVES_META_LYRIC_TIMING, 'lyric'),
        'dance_moves_cue_timing_id' => array(DANCE_MOVES_META_CUE_TIMING, 'cue'),
        'dance_moves_word_timing_id' => array(DANCE_MOVES_META_WORD_TIMING, 'word'),
    );
    foreach ($fields as $field => $definition) {
        $attachment_id = isset($_POST[$field]) ? absint($_POST[$field]) : 0;
        if (!$attachment_id) {
            delete_post_meta($post_id, $definition[0]);
            continue;
        }
        $valid = $definition[1] === 'word' ? dance_moves_validate_word_timing_attachment($attachment_id) : dance_moves_validate_timing_attachment($attachment_id, $definition[1]);
        if (is_wp_error($valid)) {
            dance_moves_queue_admin_error($valid->get_error_message() . ' The previous timing-file selection was preserved.');
            continue;
        }
        update_post_meta($post_id, $definition[0], $attachment_id);
    }

    if (isset($_POST['dance_moves_lyric_popups_enabled'])) {
        update_post_meta($post_id, DANCE_MOVES_META_LYRIC_POPUPS, '1');
    } else {
        delete_post_meta($post_id, DANCE_MOVES_META_LYRIC_POPUPS);
    }

    $effect = isset($_POST['dance_moves_effect']) ? dance_moves_sanitize_effect(wp_unslash($_POST['dance_moves_effect'])) : '';
    if ('' === $effect) {
        delete_post_meta($post_id, DANCE_MOVES_META_EFFECT);
    } else {
        update_post_meta($post_id, DANCE_MOVES_META_EFFECT, $effect);
    }
}
add_action('save_post_page', 'dance_moves_save_page_meta');

function dance_moves_clay_stars_is_target() {
    return is_page(DANCE_MOVES_CLAY_STARS_PAGE_ID);
}

function dance_moves_clay_stars_filter_content($content) {
    if (defined('KS_CLAY_STARS_EFFECTS_VERSION') || is_admin() || !dance_moves_clay_stars_is_target() || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    if (false === strpos($content, 'ks-clay-stars-v2')) {
        return $content;
    }
    if (false === strpos($content, 'ks-warm-bloom')) {
        $content = preg_replace(
            '/<div class="epk-cover-wrap">/',
            '<div class="epk-cover-wrap"><span class="ks-warm-bloom" aria-hidden="true"></span><span class="ks-lens-flare" aria-hidden="true"></span><span class="ks-specular-sweep" aria-hidden="true"></span>',
            $content,
            1
        );
    }
    if (false === strpos($content, 'ks-cloud-field')) {
        $content = preg_replace(
            '/(<div class="epk-atmosphere"[^>]*aria-hidden="true"><\/div>)/',
            '$1' . "\n  " . '<span class="ks-cloud-field" aria-hidden="true"></span>',
            $content,
            1
        );
    }
    $content = preg_replace('#<script id="ks-clay-stars-v2-script">.*?</script>#s', '', $content, 1);
    return is_string($content) ? $content : '';
}
add_filter('the_content', 'dance_moves_clay_stars_filter_content', 20);
