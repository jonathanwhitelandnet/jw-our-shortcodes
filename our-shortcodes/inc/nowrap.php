<?php
namespace jw\os;

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}

/*
	-----------------------------------------------------------------------------------------------
	[nowrap] shortcode
	-----------------------------------------------------------------------------------------------

	Doesn't seem like there's any great way to prevent certain words/punctuation
	wrapping/line-breaking in WordPress.

	And it's unclear whether the "Formatting Toolbar API" would allow something like this
	https://developer.wordpress.org/block-editor/how-to-guides/format-api/

	So we'll instead add a simple [nowrap] ... [/nowrap] which uses <span> and an
	inline style.

	Example, before (was line-wraping after the ellipsis):

	  preventing "…corrosion from insect infestation

	after:

	  preventing [nowrap]"…corrosion[/nowrap] from insect infestation

	output:

	  preventing <span style='text-wrap: nowrap;'>"…corrosion</span> from insect infestation

*/

function shortcode_nowrap ($atts=[], $scontent='', $tag='')
{
	if (!dont_render_this($tag) and $scontent) {
		$html = "<span style='text-wrap: nowrap;'>" . do_shortcode($scontent) . "</span>";
	} else {
		$html = $scontent;
	}

	return $html;
}
add_shortcode('nowrap', '\jw\os\shortcode_nowrap');
