<?php
namespace jw\os;

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}

/*
	-----------------------------------------------------------------------------------------------
	[copyright] shortcode
	-----------------------------------------------------------------------------------------------

	Displays a copyright message including:

		* copyright symbol
		* optional text
		* the current year (or range)

	Examples:

		[copyright]  →  © 2026

		[copyright]Whiteland Services[/copyright]  →  © Whiteland Services 2026

		[copyright since='2020']Jonathan Whiteland,[/copyright]  →  © Jonathan Whiteland, 2020-2026

	Also with lining numbers (lining='Y') if preferred (for non-lining fonts).
*/

function shortcode_copyright ($atts=[], $scontent='', $tag='')
{
	if (!($html=dont_render_this($tag))) {

		$atts = shortcode_atts(
			array(
				'lining' => 'Y',
				'since'  => '',
			),
			$atts,
			'copyright'
		);

		$atts['lining'] = sanitise_to_boolean($atts['lining']);

		$current_year = intval(date('Y'));
		$since_year = intval($atts['since']);

		if ($since_year and $since_year!=$current_year) {
			$year_text = "{$since_year}&ndash;{$current_year}";
		} else {
			$year_text = $current_year;
		}

		if ($atts['lining']) {
			$use_style_value = 'lining-nums';
		} else {
			$use_style_value = 'normal';
		}

		$html = "<span style=\"font-variant-numeric: {$use_style_value};\">&copy; {$scontent} {$year_text}</span>";

	} elseif (!empty($scontent)) {
		$html = $scontent;
	}

	return $html;
}
add_shortcode('copyright', '\jw\os\shortcode_copyright');