<?php
namespace jw\os;

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}

/*
	-----------------------------------------------------------------------------------------------
	[if] shortcode
	-----------------------------------------------------------------------------------------------

	Only display content if someone is logged in (or not logged in):

		[if logged_in] ... [/if]
		[if not_logged_in] ... [/if]

	Only display content if the user is logged in AND has these role(s) (or doesn't have the
	role(s)):

		[if role="guest"] ... [/if]
		[if role="guest, seller"] ... [/if]
		[if not_role="customer"] ... [/if]

	Only display the content when on these page(s) (or isn't on these page(s)):

		[if url="privacy-policy"] ... [/if]
		[if url="privacy-policy, cookie-policy"] ... [/if]
		[if not_url="/"] ... [/if]

	Or only if coming from these ip address(es) (or not):

		[if ip="51.6.184.227,51.6.184.230"] ... [/if]
		[if not_ip="127.0.0.1"] ... [/if]

	Also, named IP addresses (like /var/www/ip/<place>.txt):

		[if ip="birmingham"] ... [/if]

	Other key-value tokens are assumed to the GET query args, say ?reason=exists:

		[if reason="exists"] ... [/if]
		[if not_reason="failed"] ... [/if]

	For lone key-only tokens (other than "logged_in/not_logged_in"): first, checked if it's
	a built-in/user-defined function used as the test, for example WordPress'
	is_privacy_policy() page check (or not if function name prefixed with 'not_'):

		[if is_privacy_policy] ... [/if]
		[if not_is_privacy_policy] ... [/if]

	Note: function must be in the global namespace. Its return value is processed into
	boolean (using TRUE and Y[es]/1/X/T[rue]/On as true, everything else false)

	Secondly, checked if it's a global variable:

		[if is_apache] ... [/if]
		[if not_is_phone] ... [/if]

	Thirdly, checked if it's a GET query arg, which allows testing for it's existence/
	nonexistence, like for "/?reason":

		[if reason] ... [/if]

	Only a single function, global variable, or lone GET query arg is supported per set of
	conditions. It's also possible to reference them directly (rather than implictly):

		[if function="is_privacy_policy"] ... [/if]
		[if global="is_apache"] ... [/if]
		[if query="reason"] ... [/if]

	Convenient shorthand supplying both "when matches" content and "when doesn't" in one go:

		[if logged_in] ... | ... [/if]
		[if not_role="guest"] ... | ... [/if]
		[if url="privacy-policy"] ... | ... [/if]

	Combine multiple conditions, default by AND-ing, but OR-ing possible too:

		[if logged_in url="account"] ... [/if]
		[if logged_in and url="account"] ... [/if]
		[if logged_in or url="/"] ... [/if]
		[if reason=failed or not_reason] ... [/if]

	Mixing AND-ing and OR-ing isn't supported (and will result in an error displayed).

	Also: "Block Visibilty" within the page editor.
*/


function shortcode_if ($atts=[], $scontent='', $tag='')
{
	// Normal dont_render_this() but also no point in continuing if there's no content to "if"
	if (!($html=dont_render_this($tag)) and !empty($scontent)) {

		// Evaluate the condition(s), usually returning a TRUE or FALSE result
		$result = evaluate_if_logic($atts);

		/*
			Extract the primary – and possible secondary – content we're "if"-ing.

			Much of the time, there'll only be primary content, and secondary content will be empty.
			But when it is present, then we can use it as a helpful shorthand.
		*/
		list($primary, $secondary) = array_pad(explode('|', $scontent), 2, '');

		if ($result === NULL) {
			// There weren't any conditions?! We had AND and OR?! Let's make it obvious the [if] syntax was messed up.
			$html = "&#x2716;"; // A bold diagonal cross
		} else {
			// We got a valid result from our evaluated conditions
			$selected_content = $result ? $primary : $secondary;
			// On the rare chance our "if"-ed content itself has shortcodes, this'll expand those too
			$html = do_shortcode($selected_content);
		}
	} elseif (!empty($scontent)) {
		$html = $scontent;
	}
	return $html;
}
add_shortcode('if', '\jw\os\shortcode_if');


function block_visibility_if ($block_content, $block)
{
    static $mode, $allowed_blocks;

    // Load settings once per page load for performance
    if (!isset($mode)) {
        $mode = get_option('jw_os_visibility_mode', 'disabled');
        $allowed_blocks = array_flip(explode(', ', get_option('jw_os_visibility_blocks', '')));
    }

    // (1) Output the block as-is if Block Visibility is disabled or the condition is empty
    if ($mode === 'disabled' || empty($block['attrs']['visibilityCondition'])) {
        return $block_content;
    }
	// (2) Output the block as-is if we're targetting specific blocks and this isn't one of them
    if ($mode === 'specific' && !isset($allowed_blocks[$block['blockName']])) {
        return $block_content;
    }

	// Parse the UI text string into an $atts array
	$atts = shortcode_parse_atts($block['attrs']['visibilityCondition']);

	// Evaluate using the shared engine (with static caching)
	$is_visible = evaluate_if_logic($atts);

	/*
		* If the condition fails (explicitly returns FALSE) or is NULL (syntax error), hide the block.

		* If it returns TRUE, we show the block
	*/
	if ($is_visible !== TRUE) {
		$block_content = '';
	}

	return $block_content;
}
add_filter('render_block', '\jw\os\block_visibility_if', 10, 2);


function evaluate_if_logic ($atts)
{
	/*
		Core logic to evaluate conditions from an attribute array.
	*/
	static $logic_cache = array();

	$atts = array_change_key_case($atts);
	$cache_key = md5(serialize($atts));
	$final_result = NULL;

	if (isset($logic_cache[$cache_key])) {
		$final_result = $logic_cache[$cache_key];
	} else {

		// 1. Process 'naked' attributes
		foreach ($atts as $key => $value) {
			if (is_int($key)) {
				if (in_array(strtolower($value), ['logged_in', 'not_logged_in', 'and', 'or'])) {
					// We spotted one of the built-in 'naked' attributes
					$atts[$value] = TRUE;
				} elseif (function_exists($value)) {
					// We spotted a named existing function we can call (albeit with no args)
					$atts['function'] = $value;
				} elseif (array_key_exists($value, $GLOBALS)) {
					// Or the name of an existing global variable
					$atts['global'] = $value;
				} elseif (!str_starts_with($value, 'not_')) {
					// Or we assume it's the name of a query arg passed on the URL that has to be present
					$atts['query'] = $value;
				} else {
					// It starts with 'not_'
					$base_name = substr($value, 4);
					if (function_exists($base_name)) {
						/*
							Negating a function's output.

							Any function that actually does begin with "not_" would be picked up by the previous test
							and would therefore be non-negatable (though apparently - according to Gemini - there are
							none in WP core).
						*/
						$atts['not_function'] = $base_name;
					} elseif (array_key_exists($base_name, $GLOBALS)) {
						// Or similarly for negating a global variable (or when it's missing)
						$atts['not_global'] = $base_name;
					} else {
						// Or we assume it's a query arg that mustn't be present
						$atts['not_query'] = $base_name;
					}
				}
			}
		}

		$valid_attributes = [
			'logged_in'		=> FALSE,
			'not_logged_in'	=> FALSE,
			'role'			=> FALSE,
			'not_role'		=> FALSE,
			'url'			=> FALSE,
			'not_url'		=> FALSE,
			'ip'			=> FALSE,
			'not_ip'		=> FALSE,
			'function'		=> FALSE,
			'not_function'	=> FALSE,
			'global'		=> FALSE,
			'not_global'	=> FALSE,
			'query'			=> FALSE,
			'not_query'		=> FALSE,
			'and'			=> FALSE,
			'or'			=> FALSE,
		];

		// 1.1 Get attributes that aren't part of the built-in ones but are GET args
		$get_atts = array();
		$not_get_atts = array();
		// Have we got some potential key-value pairs and any GET args?
		if ($unrecognised_atts=array_diff_key($atts, $valid_attributes) and $get_keys=array_keys($_GET)) {
			foreach ($unrecognised_atts as $key=>$value) {
				if (!is_int($key)) {
					if (in_array($key, $get_keys)) {
						// Our key-value pair's key matches a GET arg
						$get_atts[$key] = $value;
					} elseif (str_starts_with($key, 'not_') and $base_key=substr($key, 4) and in_array($base_key, $get_keys)) {
						// Our key-value pair's key *when its 'not_' is removed* matches a GET arg
						$not_get_atts[$base_key] = $value;
					}
				}
			}
		}

		// 2. Normalize our built-in attributes with defaults
		$atts = shortcode_atts($valid_attributes, $atts, 'if');

		// 3. Evaluate conditions (in the simple case, there'll only be one)
		$seen = 0;
		$met  = 0;

		if ($atts['logged_in'] or $atts['not_logged_in']) {
			$seen++;
			// Either the user is logged in or they're not
			if ($atts['logged_in']) {
				$met += (is_user_logged_in() ? 1 : 0);
			} else {
				$met += (!is_user_logged_in() ? 1 : 0);
			}
		}

		if (($atts['role'] or $atts['not_role']) and is_user_logged_in()) {
			// Only do the role checks if the user is logged in
			$seen++;
			// There may be a list of roles, but user_has_role() handles that
			if ($atts['role']) {
				$met += (user_has_role($atts['role']) ? 1 : 0);
			} else {
				$met += (!user_has_role($atts['not_role']) ? 1 : 0);
			}
		}

		if (($atts['url'] or $atts['not_url']) and get_option('permalink_structure')) {
			// This'll only work if we're using pretty permalinks (silently skip otherwise)
			$seen++;
			// There may be a list of URLs, but is_on_page() handles that
			if ($atts['url']) {
				$met += (is_on_page($atts['url']) ? 1 : 0);
			} else {
				$met += (!is_on_page($atts['not_url']) ? 1 : 0);
			}
		}

		if ($atts['ip'] or $atts['not_ip']) {
			$seen++;
			// The IP address(es) - supplied or client - might be invalid (which will lead to not matching of course)
			if ($atts['ip']) {
				$met += (has_ip_address($atts['ip']) ? 1 : 0);
			} else {
				$met += (!has_ip_address($atts['not_ip']) ? 1 : 0);
			}
		}

		// We're matching against GET arg values (that we know exist)...
		if ($get_atts) {
			foreach ($get_atts as $this_key=>$this_value) {
				$seen++;
				if ($_GET[$this_key]==$this_value) {
					$met += 1;
				}
			}
		}
		//  ...or not matching against them (that we know exist)
		if ($not_get_atts) {
			foreach ($not_get_atts as $this_key=>$this_value) {
				$seen++;
				if ($_GET[$this_key]!=$this_value) {
					$met += 1;
				}
			}
		}

		if ($atts['function'] or $atts['not_function']) {
			$seen++;
			// Call the named function (which ideally needs to return TRUE or FALSE, but we'll coerce it anyway)
			if ($atts['function']) {
				$met += (sanitise_to_boolean($atts['function']()) ? 1 : 0);
			} else {
				$met += (sanitise_to_boolean($atts['not_function']()) ? 0 : 1);
			}
		}

		if ($atts['global'] or $atts['not_global']) {
			$seen++;
			// ...simlarly for globals
			if ($atts['global']) {
				$met += (sanitise_to_boolean($GLOBALS[($atts['global'])]) ? 1 : 0);
			} else {
				$met += (sanitise_to_boolean($GLOBALS[($atts['not_global'])]) ? 0 : 1);
			}
		}

		if ($atts['query'] or $atts['not_query']) {
			$seen++;
			// ...simlarly for the presence or absence of a named query arg (on the URL)
			if ($atts['query']) {
				$met += ( array_key_exists($atts['query'], $_GET) ? 1 : 0);
			} else {
				$met += ( array_key_exists($atts['not_query'], $_GET) ? 0 : 1);
			}
		}

		// 4. Final calculation
		if ($seen === 0 or ($atts['and'] and $atts['or'])) {
			// No valid condition or invalid and+or combo
			$final_result = NULL;
		} else {
			/*
				Condition(s) evaluated as TRUE if:

					* we met _every_ condition that we saw: AND-ing is the default

		  			* we met _at least one_ of the conditions we saw: OR-ing, via the "or" attribute present (somewhere)

				otherwise FALSE.
			*/
			$final_result = ($met > 0 and ((!$atts['or'] and $met == $seen) or $atts['or']));
		}

		$logic_cache[$cache_key] = $final_result;
	}

	return $final_result;
}


function user_has_role ($list_of_user_roles)
{
	$has_role = FALSE;

	if (is_user_logged_in() and $list_of_user_roles=trim($list_of_user_roles)) {
		// Is our current user's role one of the ones listed?
		$these_user_roles = expand_commaed_list($list_of_user_roles);
		if ($these_user_roles) {
			// See: "Role-based Access Control" \jw\rbac\get_current_role() - we might be wanting to masquerade as a different role
			$current_user = wp_get_current_user();
			if (user_can($current_user, 'administrator') and function_exists('\jw\rbac\get_saved_masquerade_role') and $masquerade_role=\jw\rbac\get_saved_masquerade_role()) {
				$their_roles = array($masquerade_role);
			} else {
				$their_roles = ( array ) $current_user->roles;
			}
			// Do they have a role (they must have!) and is their role listed?
			if (isset($their_roles[0]) and in_array($their_roles[0], $these_user_roles)) {
				$has_role = TRUE;
			}
		}
	}

	return $has_role;
}


function is_on_page ($list_of_urls)
{
	$is_on_page = FALSE;

	$these_urls = expand_commaed_list($list_of_urls);
	// Obviously, we need to have at least one URL to check
	if ($these_urls) {
		// Get the current URL
		$current_url = '';
		if (isset($_SERVER['REQUEST_URI'])) {
			$page_url = parse_url($_SERVER['REQUEST_URI']);
			if ($page_url!==FALSE and isset($page_url['path']) and !empty($page_url['path'])) {
				$current_url = $page_url['path'];
				// Normalise to remove any trailing / (simplifying the compaison(s) below), special-casing the home page
				if ($current_url != '/') {
					$current_url = untrailingslashit($current_url);
				}
			}
		}

		// There are ways getting the current URL could fail, so let's check we actually got one
		if ($current_url) {
			// OK, right, so now let's check each URL in turn (likely only one) against the current URL
			foreach ($these_urls as $this_url) {
				// Normalise the supplied URL to always begin with a slash and never end in one
				if ($this_url[0]!='/') {
					$this_url = '/' . $this_url;
				}
				if ($this_url != '/') {
					$this_url = untrailingslashit($this_url);
				}
				// Check it...
				if ($this_url==$current_url) {
					// ...aaaaand we got a match! Stop and skip out.
					$is_on_page = TRUE;
					break;
				}
			}
		}
	}

	return $is_on_page;
}


function has_ip_address ($list_of_ip_addresses)
{
	static $cached_named_ips;

	$has_ip_address = FALSE;

	$expanded_list = expand_commaed_list($list_of_ip_addresses);
	/*
		Check for literal IP address(es), or IP address sets (like "/var/www/ip/<place>.txt")
		and expand, or a combination of both.
	*/
	$these_ip_addresses = array();
	foreach ($expanded_list as $this_item) {
		if (preg_match('/^[a-z-]+$/i', $this_item)) {

			// Retrieve the secure configured named IP base folder
			$configured_path = get_option('jw_os_named_ip_path', '');
			// If there's no configured path set up in settings, skip named lists entirely
			if (empty($configured_path)) {
				continue;
			}

			$named_ips = substr(strtolower($this_item), 0, 32);

			// Looking for and reading a file is costly: lets cache the result internally
			if (!isset($cached_named_ips)) {
				$cached_named_ips = array();
			}

			// Do we have a cached named list of IP addresses? Seems not...
			if (!isset($cached_named_ips[$named_ips])) {
				$valid_ips = array();
				$file_path = $configured_path . "{$named_ips}.txt";
				if (file_exists($file_path)) {
					// Read in the file (chopping off any traling line endings)
					$ips = file($file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
					// Reduce the array to only valid IP addresses (they shoudl be)
					$valid_ips = array_filter($ips, function($ip) {
						return filter_var(trim($ip), FILTER_VALIDATE_IP);
					});
					// Re-index the array from 0 (probably unnecessary)
					$valid_ips = array_values($valid_ips);
				}
				// Cache the result (even if it's an empty list)
				$cached_named_ips[$named_ips] = $valid_ips;
			}
			// If we've got some IP addresses, add them to the list we're gonna check
			if ($cached_named_ips[$named_ips]) {
				$these_ip_addresses = array_merge($these_ip_addresses,$cached_named_ips[$named_ips]);
			}
		} elseif (filter_var($this_item, FILTER_VALIDATE_IP) ) {
			// This is a literal IP address, just add itto the list we're gonna check (if its valid)
			$these_ip_addresses[] = $this_item;
		}
	}

	// OK, so now check each of the IP address we have (likely one) against a valid client IP address
	if ($these_ip_addresses and $client_ip_address=filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP)) {
		foreach ($these_ip_addresses as $this_ip_address) {
			if ($this_ip_address==$client_ip_address) {
				$has_ip_address = TRUE;
				break;
			}
		}
	}

	return $has_ip_address;
}


// Block name sanitiser
function sanitize_block_list ($input)
{
    $blocks = array_filter(array_map('trim', explode(',', strtolower($input))));
    $registered = \WP_Block_Type_Registry::get_instance()->get_all_registered();

    $valid = [];
    foreach ($blocks as $name) {
        // Ensure names like 'paragraph' become 'core/paragraph'
        $full_name = (strpos($name, '/') === false) ? "core/$name" : $name;
        if (isset($registered[$full_name])) {
            $valid[] = $full_name;
        }
    }

    sort($valid);
    return implode(', ', array_unique($valid));
}


/**
 * Enqueue the block editor assets and pass global settings.
 */
function enqueue_block_editor_assets()
{
	$js_relative_path = 'js/block-visibility.js';
	$script_url = JW_OS_URL . $js_relative_path;
	$full_path  = JW_OS_PATH . $js_relative_path;

	$dependencies = [
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-compose',
		'wp-hooks',
        'wp-api-fetch',
	];

	wp_enqueue_script(
		'our-shortcodes-visibility-js',
		$script_url,
		$dependencies,
		filemtime($full_path),
		true
	);

    wp_localize_script('our-shortcodes-visibility-js', 'jwVisibilitySettings', [
        'mode'   => get_option('jw_os_visibility_mode', 'disabled'),
        'blocks' => explode(', ', get_option('jw_os_visibility_blocks', ''))
    ]);

	return;
}
add_action('enqueue_block_editor_assets', '\jw\os\enqueue_block_editor_assets');


/**
 * Register REST API endpoint for live visibility updates from the editor.
 */
add_action('rest_api_init', function () {
    register_rest_route('jw-os/v1', '/update-visibility-blocks', [
        'methods'             => 'POST',
        'callback'            => '\jw\os\rest_update_visibility_blocks',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);
});


/**
 * Callback to add a block type to the allowed list and return the updated list.
 */
function rest_update_visibility_blocks($request) {
    $new_block = $request->get_param('block_name');
    if (!$new_block) return new \WP_Error('no_block', 'Missing block name', ['status' => 400]);

    $current_list = get_option('jw_os_visibility_blocks', '');

    // Append the new block and use the existing sanitizer to clean/sort it
    $updated_list = sanitize_block_list($current_list . ',' . $new_block);
    update_option('jw_os_visibility_blocks', $updated_list);

    return rest_ensure_response([
        'success' => true,
        'blocks'  => explode(', ', $updated_list)
    ]);
}


