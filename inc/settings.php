<?php
namespace jw\os;

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}


// Settings Page and Menu
add_action('admin_menu', function() {
    add_options_page(
        'Block Visibility Settings',
        'Block Visibility',
        'manage_options',
        'block-visibility-settings',
        '\jw\os\render_block_visibility_settings_page'
    );
});


// Register settings
add_action('admin_init', function() {
	// Register the block visibilty settings
    register_setting('jw_os_settings_group', 'jw_os_visibility_mode');
    register_setting('jw_os_settings_group', 'jw_os_visibility_blocks', [
        'sanitize_callback' => '\jw\os\sanitize_block_list'
    ]);
    // Register the named IP path setting
    register_setting('jw_os_settings_group', 'jw_os_named_ip_path', [
        'sanitize_callback' => '\jw\os\sanitize_named_ip_path'
    ]);
});


function render_block_visibility_settings_page ()
{
    ?>
    <div class="wrap">
        <h1>Block Visibility Settings</h1>
        <form method="post" action="options.php">
            <?php settings_fields('jw_os_settings_group'); ?>
            <?php
            	$mode = get_option('jw_os_visibility_mode', 'disabled');

                // Check if we are running in WordPress Studio environment
                $is_studio = (JW_OS_NAMED_IP_BASEPATH === DIRECTORY_SEPARATOR);

                if ($is_studio) {
                    $ip_path = '';
                } else {
                    // Check if an invalid path was just attempted so we can display it to the user
                    $transient_key = 'jw_os_invalid_ip_path_' . get_current_user_id();
                    $invalid_path  = get_transient($transient_key);

                    if ($invalid_path !== false) {
                        $ip_path = $invalid_path;
                        delete_transient($transient_key);
                    } else {
                        $ip_path = get_option('jw_os_named_ip_path', '');
                    }
                }
           ?>

            <table class="form-table">
                <tr>
                    <th scope="row">Visibility Panel</th>
                    <td>
                        <label><input type="radio" name="jw_os_visibility_mode" value="disabled" <?php checked($mode, 'disabled'); ?>> Disabled</label><br><br>
                        <label><input type="radio" name="jw_os_visibility_mode" value="all" <?php checked($mode, 'all'); ?>> Enabled for all block types</label><br><br>
                        <label><input type="radio" name="jw_os_visibility_mode" value="specific" id="mode-specific" <?php checked($mode, 'specific'); ?>> Enabled for these blocks:</label>
                        <div style="margin-top: 10px;">
                            <textarea
                                name="jw_os_visibility_blocks"
                                id="visibility-textarea"
                                rows="3"
                                class="large-text code"
                                placeholder=""
                            ><?php echo esc_textarea(get_option('jw_os_visibility_blocks')); ?></textarea>
                            <p class="description" style="color: #666; font-size: 11px;">
                                Example: <code>core/paragraph, core/list, core/columns</code>
                            </p>
                        </div>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="jw_os_named_ip_path" <?php if ($is_studio) echo 'style="color: #999;"'; ?>>
                            Named IP path
                        </label>
                    </th>
                    <td>
                        <input
                            type="text"
                            name="jw_os_named_ip_path"
                            id="jw_os_named_ip_path"
                            value="<?php echo esc_attr($ip_path); ?>"
                            class="large-text code"
                            <?php disabled($is_studio); ?>
                        >
                        <p class="description" style="color: #666; font-size: 11px;">
                            <?php if ($is_studio): ?>
                                <em>Disabled because we're running in WordPress Studio (and paths are weird).</em>
                            <?php else: ?>
								<?php $dynamic_city = \jw\os\get_local_city_fallback(); ?>
                                Example: <code><?php echo esc_html(JW_OS_NAMED_IP_BASEPATH . 'ip' . DIRECTORY_SEPARATOR); ?></code>
                                containing place files like <code><?php echo esc_html($dynamic_city); ?>.txt</code>
                                each with IP addresses, one per line.
                            <?php endif; ?>
                        </p>
                    </td>
                </tr>
           </table>
            <?php submit_button('Save Settings'); ?>
        </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const textarea = document.getElementById('visibility-textarea');
        const specificRadio = document.getElementById('mode-specific');
        const allRadios = document.querySelectorAll('input[name="jw_os_visibility_mode"]');

        function updateUI() {
            if (!specificRadio.checked) {
                textarea.style.backgroundColor = '#f0f0f0';
                textarea.style.color = '#999';
                textarea.readOnly = true;
            } else {
                textarea.style.backgroundColor = '';
                textarea.style.color = '';
                textarea.readOnly = false;
            }
        }

        textarea.addEventListener('click', () => {
            specificRadio.checked = true;
            updateUI();
        });

        allRadios.forEach(r => r.addEventListener('change', updateUI));
        updateUI();
    });
    </script>
    <?php
}


// Named IP lists path sanitiser
function sanitize_named_ip_path($user_path)
{
    $sanitized_path = '';
    $old_path       = get_option('jw_os_named_ip_path', '');

    // Silently enforce an empty value if running in WordPress Studio
    if (JW_OS_NAMED_IP_BASEPATH === DIRECTORY_SEPARATOR) {
        return '';
    }

    if (!empty(trim($user_path))) {
        // 1. Canonicalize the user-provided path (resolves symlinks and '../')
        error_log('|' . wp_normalize_path($user_path) . '| after wp_normalize_path()');
        $real_user_path = realpath(wp_normalize_path($user_path));

        // 2. If the path exists, format it with slashes and verify against the base directory
        if ($real_user_path !== false) {
            $formatted_path = DIRECTORY_SEPARATOR . trim($real_user_path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

            if (str_starts_with($formatted_path, JW_OS_NAMED_IP_BASEPATH)) {
                $sanitized_path = $formatted_path;
            }
        } else {
            error_log("|{$user_path}| failed realpath()");
        }

        // If a path was provided but it failed validation checks, trigger error feedback
        if (empty($sanitized_path)) {
            add_settings_error(
                'jw_os_named_ip_path',
                'invalid_ip_path',
                'The Named IP path is invalid or falls outside the permitted base directory.',
                'error'
            );

            // Cache the bad path temporarily so it remains visible to the user in the UI form
            set_transient('jw_os_invalid_ip_path_' . get_current_user_id(), $user_path, 30);

            // Revert back to the previously saved database option
            return $old_path;
        }
    }

    return $sanitized_path;
}


/**
 * Lightweight IP Geolocator helper using a 24-hour transient cache.
 * Falls back safely to 'xanadu' if offline, localhost, or API limit reached.
 *
 * @return string lowercased city name or 'xanadu' as fallback :-)
 */
function get_local_city_fallback() {
    $cache_key = 'jw_os_geo_city_fallback';
    $city_name = get_transient($cache_key);

    if ($city_name === false) {
        $city_name = 'xanadu'; // Initialize fallback default
        $client_ip = filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP);

        // Run lookup only if it's a valid remote IP and not a local loopback
        if (JW_OS_GEOLOCATE and $client_ip and $client_ip !== '127.0.0.1' and $client_ip !== '::1') {
            $response = wp_remote_get("http://ip-api.com/json/{$client_ip}?fields=status,city", ['timeout' => 2]);

            if (!is_wp_error($response) and wp_remote_retrieve_response_code($response) === 200) {
                $data = json_decode(wp_remote_retrieve_body($response), true);

                if (!empty($data['status']) and $data['status'] === 'success' and !empty($data['city'])) {
                    $city_name = strtolower(preg_replace('/[^a-zA-Z0-9-]/', '', $data['city']));
                }
            }
        }

        set_transient($cache_key, $city_name, DAY_IN_SECONDS);
    }

    return $city_name;
}


// Plugin activation: initilaise settings for Block Visibility
register_activation_hook(__FILE__, function() {
    add_option('jw_os_visibility_mode', 'disabled');
    add_option('jw_os_visibility_blocks', '');
    add_option('jw_os_named_ip_path', '');
});

