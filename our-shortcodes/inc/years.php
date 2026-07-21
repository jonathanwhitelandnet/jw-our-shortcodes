<?php
namespace jw\os;

if ( !defined('ABSPATH') ) {
	exit; // Exit if accessed directly.
}

/*
	-----------------------------------------------------------------------------------------------
	[years] shortcode
	-----------------------------------------------------------------------------------------------

	Displays the number of years since a date, possibly with "lining numerals"

	For example, since a partuclar year:

		[years since=1889]        →  137

	or with a specific date, to the neartest half year (if current date is mid-2026, say):

		[years since=2023-11-21]  →  2½

	Using lining numerals too (by default):

		[years since=1976 lining=yes]  →  50

*/

function shortcode_years_since ($atts=[], $scontent='', $tag='')
{
	if (!($html=dont_render_this($tag))) {

		$atts = shortcode_atts(
			array(
				'since'  => '',
				'lining'  => 'Y',
			),
			$atts,
			'years'
		);

		$atts['lining'] = sanitise_to_boolean($atts['lining']);

		$since_attr = trim($atts['since']);
		$is_date = FALSE;
		$years_since = '';

		// Detect full date formats: YYYY-MM-DD or DD/MM/YYYY
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $since_attr)) {
			$date = \DateTime::createFromFormat('Y-m-d', $since_attr);
			if ($date) {
				$is_date = TRUE;
			}
		} elseif (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $since_attr)) {
			$date = \DateTime::createFromFormat('d/m/Y', $since_attr);
			if ($date) {
				$is_date = TRUE;
			}
		}

		if ($is_date) {
			$date->setTime(0, 0, 0);
			$now = new \DateTime();
			$now->setTime(0, 0, 0);

			if ($date < $now) {
				$interval = $date->diff($now);
				$total_days = $interval->days;
				$years_float = $total_days / 365.2425;

				if ($years_float < 5) {
					// Round to the nearest 0.5
					$rounded = round($years_float * 2) / 2;

					if ($rounded > 0) {
						if (fmod($rounded, 1) == 0.5) {
							$whole = floor($rounded);
							$years_since = ($whole > 0 ? $whole . '&thinsp;' : '') . '&frac12;';
						} else {
							$years_since = (string)$rounded;
						}
					}
				} else {
					// 5 years or more: round to the nearest whole year (up and down)
					$years_since = (string)round($years_float);
				}
			}
		} else {
			// Fallback: Preserve original single-year functionality
			$since_year = intval($since_attr);
			$current_year = intval(date('Y'));

			if ($since_year > 0 and $since_year < $current_year) {
				$years_since = (string)($current_year - $since_year);
			}
		}

		// Final check: Catch-all error mapping for empty/silly/missing values
		if (empty($years_since)) {
			$html = 'several';
		} else {
			if ($atts['lining']) {
				$use_style_value = 'lining-nums';
			} else {
				$use_style_value = 'normal';
			}
			$html = "<span style=\"font-variant-numeric: {$use_style_value};\">{$years_since}</span>";
		}

	}

	return $html;
}
add_shortcode('years', '\jw\os\shortcode_years_since');
