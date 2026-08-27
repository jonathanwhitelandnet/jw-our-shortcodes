<?php
namespace jw\os;
/*
Plugin Name: Our Shortcodes
Description: Extra shortcodes and their support functions: [copyright], [if], [nowrap], and  [years].
Version: 2.1.2
Author: Jonathan Whiteland
Author URI: http://www.whiteland.net
*/

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}


function dont_render_this ($tag)
{
	/*
		Gutenberg auto-renders our shortcodes while editing, which is unecessary and sometimes seems to fail, and
		(preventing saving/updating).

		Let's detect that we're mid-edit (confusingly "is_admin()" detects we are somewhere in the admin area, not
		that we're logged in as admin) and return an HTML comment to the renderer instead (abandoning the call
		before we've barely begun).
	*/
	if (is_admin() or strpos($_SERVER['REQUEST_URI'], '/wp/v')!==FALSE) {
		return "<!-- [{$tag}] -->\n";
	} else {
		return '';
	}
}


function sanitise_to_boolean ($switch)
{
	/*
		Allow as TRUE (in addition to boolean TRUE itself):

			Y[es]
			1
			X
			T[rue]
			On

		All others (such as "no", or "off", or nothing) default to FALSE
	*/
	if (
        $switch === TRUE ||
        (is_string($switch) && $switch !== '' && (
            in_array(strtolower($switch)[0], ['y', '1', 'x', 't'], true) ||
            str_starts_with(strtolower($switch), 'on')
        ))
    ) {
        return TRUE;
    } else {
        return FALSE;
    }
}


function expand_commaed_list ($commaed_list)
{
	// Split list on combos of spaces or commas or both
	$list_as_array = preg_split("/[,\s]+/", $commaed_list);
	// Ensure there are no NULL entries (shouldn't be, due to the regex)
	$list_as_array = array_filter($list_as_array);

	return $list_as_array;
}



function append_github_row_meta_link( $plugin_meta, $plugin_file ) {
    // Target only your specific plugin
    if (strpos( $plugin_file, 'our-shortcodes.php') !== FALSE ) {
        $github_link = '<a href="https://github.com/jonathanwhitelandnet/jw-our-shortcodes" target="_blank" rel="noopener noreferrer">' . __( 'GitHub', 'jwos' ) . '</a>';
        $plugin_meta[] = $github_link;
    }
    return $plugin_meta;
}
add_filter( 'plugin_row_meta', __NAMESPACE__ . '\append_github_row_meta_link', 10, 2 );


function init ()
{
	/*
		Define the base path (of [if] named IP lists) as the parent directory of WordPress
		installation.

		Will normally be something like:

			/var/www/sites/

		but special case a lone / (as seen in WordPress Studio):

			/
	*/
	$named_ip_basepath = dirname(wp_normalize_path(ABSPATH));
	if ($named_ip_basepath != DIRECTORY_SEPARATOR) {
		$named_ip_basepath .= DIRECTORY_SEPARATOR;
	}
	define( 'JW_OS_NAMED_IP_BASEPATH', $named_ip_basepath );
}

// Define the root path and URL for the plugin (currently used within [if] to construct the js path)
define( 'JW_OS_PATH', plugin_dir_path( __FILE__ ) );
define( 'JW_OS_URL', plugin_dir_url( __FILE__ ) );

// Our "Named IP path" geolocator is for non-commercial use only. Set this to FALSE if commercial.
define( 'JW_OS_GEOLOCATE', TRUE );

// Bring in each of the shortcodes' functionality in turn
foreach (glob(plugin_dir_path(__FILE__) . 'inc/*.php') as $file) {
	require_once $file;
}

add_action('plugins_loaded', __NAMESPACE__ . '\init');