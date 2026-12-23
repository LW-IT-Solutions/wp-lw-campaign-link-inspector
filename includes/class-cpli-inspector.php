<?php
/**
 * Pure inspection helpers. Never resolve or fetch a supplied URL.
 *
 * @package CampaignLinkInspector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Campaign-link checks with explicit scope and bounded results. */
class CPLI_Inspector {
	/** Campaign parameters documented by Google Analytics 4 (article 10917952). */
	const KNOWN = array( 'utm_id', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_source_platform', 'utm_term', 'utm_content', 'utm_creative_format', 'utm_marketing_tactic' );

	/** Most anchor text characters kept for the report. */
	const TEXT_MAX = 80;

	/** Human-readable, translatable rule descriptions.
	 * @return array Rule map.
	 */
	public static function rules() {
		return array(
			'duplicate' => __( 'Repeated campaign parameter; receivers may interpret duplicates differently.', 'lw-campaign-link-inspector' ),
			'empty'     => __( 'Empty campaign value.', 'lw-campaign-link-inspector' ),
			'case'      => __( 'Campaign parameter name uses unexpected capitalization.', 'lw-campaign-link-inspector' ),
			'valuecase' => __( 'Source or medium contains uppercase letters. Google Analytics treats values with different capitalization as different values.', 'lw-campaign-link-inspector' ),
			'missing'   => __( 'Consider supplying source, medium and campaign together; one or more are absent.', 'lw-campaign-link-inspector' ),
			'internal'  => __( 'Campaign parameters on a same-host or relative link: review whether this represents a new campaign interaction. GA4 does not start a new session merely because the campaign changes.', 'lw-campaign-link-inspector' ),
			'space'     => __( 'Campaign value contains leading/trailing whitespace or control characters.', 'lw-campaign-link-inspector' ),
			'encoding'  => __( 'Malformed percent encoding in the query string.', 'lw-campaign-link-inspector' ),
			'fragment'  => __( 'Campaign-looking parameters appear in the fragment, not the query string.', 'lw-campaign-link-inspector' ),
			'sensitive' => __( 'Possible email address or sensitive parameter name. Review manually; this is not exhaustive detection.', 'lw-campaign-link-inspector' ),
			'separator' => __( 'Campaign parameters are joined with a wrong separator: a second "?" or an "&" without a preceding "?".', 'lw-campaign-link-inspector' ),
			'entity'    => __( 'A parameter name starts with "amp;": the address contains an HTML entity such as "&amp;amp;" instead of "&".', 'lw-campaign-link-inspector' ),
			'unknown'   => __( 'Parameter name starts with "utm_" but is not one of the campaign parameters documented for Google Analytics; possibly a typo.', 'lw-campaign-link-inspector' ),
			'channel'   => __( 'The medium matches none of the medium rules of the GA4 default channel groups. Unless GA4 recognizes the source, the visits may be reported as "Unassigned".', 'lw-campaign-link-inspector' ),
			'limit'     => __( 'This content item was only partly inspected because a documented safety limit was reached.', 'lw-campaign-link-inspector' ),
		);
	}

	/** Descriptions of the given checks, in the order of the codes: the report pairs them with the fixes by position.
	 * @param array $codes Rule identifiers.
	 * @return array Descriptions.
	 */
	private static function messages( $codes ) {
		$rules = self::rules();
		$out   = array();
		foreach ( $codes as $code ) {
			$out[] = $rules[ $code ];
		}
		return $out;
	}

	/** Short, translatable fix hints per check.
	 * @return array Rule map.
	 */
	public static function fixes() {
		return array(
			'duplicate' => __( 'Keep each campaign parameter once.', 'lw-campaign-link-inspector' ),
			'empty'     => __( 'Enter a value or remove the parameter.', 'lw-campaign-link-inspector' ),
			'case'      => __( 'Write the parameter name in lowercase, for example utm_source.', 'lw-campaign-link-inspector' ),
			'valuecase' => __( 'Use one spelling everywhere, usually lowercase.', 'lw-campaign-link-inspector' ),
			'missing'   => __( 'Add the missing utm_source, utm_medium or utm_campaign.', 'lw-campaign-link-inspector' ),
			'internal'  => __( 'Remove the campaign parameters from internal links unless they are intended.', 'lw-campaign-link-inspector' ),
			'space'     => __( 'Remove spaces and line breaks at the start and end of the value.', 'lw-campaign-link-inspector' ),
			'encoding'  => __( 'Write a literal percent sign as %25.', 'lw-campaign-link-inspector' ),
			'fragment'  => __( 'Move the parameters before the "#".', 'lw-campaign-link-inspector' ),
			'sensitive' => __( 'Remove personal data and secrets from the address.', 'lw-campaign-link-inspector' ),
			'separator' => __( 'Use "?" once before the first parameter and "&" between parameters.', 'lw-campaign-link-inspector' ),
			'entity'    => __( 'Replace "&amp;" in the address with "&" in the code editor.', 'lw-campaign-link-inspector' ),
			'unknown'   => __( 'Check the spelling of the parameter name.', 'lw-campaign-link-inspector' ),
			'channel'   => __( 'Use a medium such as email, social, cpc, display, affiliate or referral, if it fits.', 'lw-campaign-link-inspector' ),
			'limit'     => __( 'Split very long content or review its links by hand.', 'lw-campaign-link-inspector' ),
		);
	}

	/** Short, translatable names of the checks for badges and the chart.
	 * @return array Rule map.
	 */
	public static function labels() {
		return array(
			'duplicate' => __( 'Repeated parameter', 'lw-campaign-link-inspector' ),
			'empty'     => __( 'Empty value', 'lw-campaign-link-inspector' ),
			'case'      => __( 'Parameter name case', 'lw-campaign-link-inspector' ),
			'valuecase' => __( 'Uppercase source/medium', 'lw-campaign-link-inspector' ),
			'missing'   => __( 'Incomplete set', 'lw-campaign-link-inspector' ),
			'internal'  => __( 'Same-host link', 'lw-campaign-link-inspector' ),
			'space'     => __( 'Whitespace', 'lw-campaign-link-inspector' ),
			'encoding'  => __( 'Broken encoding', 'lw-campaign-link-inspector' ),
			'fragment'  => __( 'Parameters in fragment', 'lw-campaign-link-inspector' ),
			'sensitive' => __( 'Possible personal data', 'lw-campaign-link-inspector' ),
			'separator' => __( 'Wrong separator', 'lw-campaign-link-inspector' ),
			'entity'    => __( 'HTML entity in address', 'lw-campaign-link-inspector' ),
			'unknown'   => __( 'Unknown utm_ name', 'lw-campaign-link-inspector' ),
			'channel'   => __( 'Medium without channel', 'lw-campaign-link-inspector' ),
			'limit'     => __( 'Partly inspected', 'lw-campaign-link-inspector' ),
		);
	}

	/** Display group of each check: "check" (likely broken), "review" (naming) or "hint" (recommendation, scope).
	 * Only used for colors and order in the report; the checks themselves are unchanged.
	 * @return array Rule map.
	 */
	public static function kinds() {
		return array(
			'sensitive' => 'check',
			'separator' => 'check',
			'entity'    => 'check',
			'encoding'  => 'check',
			'fragment'  => 'check',
			'duplicate' => 'check',
			'empty'     => 'check',
			'unknown'   => 'review',
			'space'     => 'review',
			'case'      => 'review',
			'valuecase' => 'review',
			'internal'  => 'review',
			'missing'   => 'hint',
			'channel'   => 'hint',
			'limit'     => 'hint',
		);
	}

	/** Inspect a single href.
	 * @param string $href Decoded HTML attribute.
	 * @param string $home Site base URL.
	 * @return array Rule identifiers.
	 */
	public static function link( $href, $home ) {
		$result = self::analyse( $href, $home );
		return $result['codes'];
	}

	/** Split a query string into raw key/value pairs.
	 * @param string $query Query string without "?".
	 * @return array List of array( raw pair, decoded key, decoded value ).
	 */
	private static function pairs( $query ) {
		$out = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$pieces = explode( '=', $pair, 2 );
			$out[]  = array( $pair, urldecode( $pieces[0] ), urldecode( isset( $pieces[1] ) ? $pieces[1] : '' ) );
		}
		return $out;
	}

	/** Query string to inspect, with wrong separators repaired for the analysis only.
	 * @param array $parts Result of wp_parse_url().
	 * @return array Query string and whether a wrong separator was found.
	 */
	private static function query_of( $parts ) {
		$query     = isset( $parts['query'] ) ? $parts['query'] : '';
		$separator = false;
		if ( false !== strpos( $query, '?' ) && preg_match( '/\?(?:amp;)?utm_[a-z_]*=/i', $query ) ) {
			$separator = true;
			$query     = str_replace( '?', '&', $query );
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		if ( '' === $query && preg_match( '/[&;](utm_[a-z_]*=.*)$/is', $path, $match ) ) {
			$separator = true;
			$query     = $match[1];
		}
		// A double-encoded "&#038;" leaves "&#038;" in the address, which starts a fragment "038;utm_…".
		$entity = false;
		if ( isset( $parts['fragment'] ) && preg_match( '/^0?38;(.*)$/s', $parts['fragment'], $match ) ) {
			$entity = true;
			$query .= ( '' === $query ? '' : '&' ) . $match[1];
		}
		return array( $query, $separator, $entity );
	}

	/** Same host, also when only one side starts with "www." or ends with a dot.
	 * @param string $a Host.
	 * @param string $b Host.
	 * @return bool Same site.
	 */
	private static function same_host( $a, $b ) {
		$norm = static function ( $host ) {
			$host = strtolower( rtrim( (string) $host, '.' ) );
			return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		};
		return '' !== $norm( $a ) && $norm( $a ) === $norm( $b );
	}

	/** Whether a medium matches a medium rule of the GA4 default channel groups (article 9756891).
	 * @param string $medium Lowercase medium.
	 * @return bool Recognized.
	 */
	private static function channel_medium( $medium ) {
		$lists = array( 'display', 'banner', 'expandable', 'interstitial', 'cpm', 'social', 'social-network', 'social-media', 'sm', 'social network', 'social media', 'organic', 'referral', 'app', 'link', 'email', 'e-mail', 'e_mail', 'e mail', 'affiliate', 'audio', 'sms', '(none)', '(not set)' );
		if ( in_array( $medium, $lists, true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(?:.*cp.*|ppc|retargeting|paid.*|.*video.*|.*push|.*mobile.*|.*notification.*)$/', $medium );
	}

	/** Closest documented campaign parameter for a misspelled name.
	 * @param string $name Lowercase parameter name.
	 * @return string Suggestion or empty string.
	 */
	private static function suggestion( $name ) {
		$best = '';
		$dist = 4;
		foreach ( self::KNOWN as $known ) {
			$d = levenshtein( substr( $name, 0, 60 ), $known );
			if ( $d < $dist ) {
				$best = $known;
				$dist = $d;
			}
		}
		return $best;
	}

	/** Inspect a single href with details for the report.
	 * @param string $href Decoded HTML attribute.
	 * @param string $home Site base URL.
	 * @return array Codes and suggestions for misspelled parameter names (names only, never values).
	 */
	public static function analyse( $href, $home ) {
		$none  = array(
			'codes'   => array(),
			'suggest' => array(),
		);
		$parts = wp_parse_url( trim( $href ) );
		if ( false === $parts || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) {
			return $none;
		}
		$issues  = array();
		$suggest = array();
		$params  = array();
		$utm     = false;

		list( $query, $separator, $entity ) = self::query_of( $parts );

		if ( $entity ) {
			$issues[] = 'entity';
		} elseif ( preg_match( '/(?:^|[?&])utm_[a-z_]+=/i', isset( $parts['fragment'] ) ? $parts['fragment'] : '' ) ) {
			$issues[] = 'fragment';
		}
		foreach ( self::pairs( $query ) as $pair ) {
			list( $raw, $key, $value ) = $pair;
			if ( preg_match( '/^(?:amp;|#0?38;)(utm_.*)$/i', $key, $match ) ) {
				$issues[] = 'entity';
				$key      = $match[1];
			}
			$lower = strtolower( $key );
			if ( preg_match( '/(?:email|e-mail|password|passwd|token|secret|authorization|api[_-]?key)/i', $key ) || preg_match( '/[^\s@]+@[^\s@]+\.[^\s@]+/u', $value ) ) {
				$issues[] = 'sensitive';
			}
			if ( 0 !== strpos( $lower, 'utm_' ) ) {
				continue;
			}
			$utm = true;
			if ( ! in_array( $lower, self::KNOWN, true ) ) {
				$issues[] = 'unknown';
				$guess    = self::suggestion( $lower );
				if ( '' !== $guess && count( $suggest ) < 5 ) {
					$suggest[ substr( $lower, 0, 60 ) ] = $guess;
				}
			}
			if ( array_key_exists( $lower, $params ) ) {
				$issues[] = 'duplicate';
			}
			$params[ $lower ] = $value;
			if ( $key !== $lower ) {
				$issues[] = 'case';
			}
			if ( '' === trim( $value ) ) {
				$issues[] = 'empty';
			}
			if ( trim( $value ) !== $value || preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
				$issues[] = 'space';
			}
			if ( in_array( $lower, array( 'utm_source', 'utm_medium' ), true ) && ! preg_match( '/%(?![0-9a-f]{2})/i', $raw ) && preg_match( '/[A-Z]/', $value ) ) {
				$issues[] = 'valuecase';
			}
		}
		if ( $utm ) {
			if ( $separator ) {
				$issues[] = 'separator';
			}
			if ( preg_match( '/%(?![0-9a-f]{2})/i', $query ) ) {
				$issues[] = 'encoding';
			}
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $required ) {
				if ( ! isset( $params[ $required ] ) || '' === trim( $params[ $required ] ) ) {
					$issues[] = 'missing';
					break;
				}
			}
			$medium = isset( $params['utm_medium'] ) ? strtolower( trim( $params['utm_medium'] ) ) : '';
			$source = isset( $params['utm_source'] ) ? strtolower( trim( $params['utm_source'] ) ) : '';
			$name   = isset( $params['utm_campaign'] ) ? strtolower( $params['utm_campaign'] ) : '';
			if ( '' !== $medium && ! self::channel_medium( $medium )
				&& ! in_array( $source, array( 'email', 'e-mail', 'e_mail', 'e mail', 'sms', 'firebase' ), true )
				&& false === strpos( $name, 'cross-network' ) && ! preg_match( '/(?:[^a-df-z]|^)shop|shopping/', $name ) ) {
				$issues[] = 'channel';
			}
			$site_host = wp_parse_url( $home, PHP_URL_HOST );
			if ( empty( $parts['host'] ) || ( $site_host && self::same_host( $parts['host'], $site_host ) ) ) {
				$issues[] = 'internal';
			}
		}
		$codes = array_values( array_unique( $issues ) );
		return array(
			'codes'   => $codes,
			'suggest' => $codes ? $suggest : array(),
		);
	}

	/** State of the five standard UTM fields of a link, for the field matrix of the report.
	 * Only states are returned, never parameter values.
	 * @param string $href Decoded HTML attribute.
	 * @return array Field name => "ok", "empty", "missing" or "issue"; empty when the link has no UTM parameter.
	 */
	public static function fields( $href ) {
		$parts = wp_parse_url( trim( $href ) );
		if ( false === $parts ) {
			return array();
		}
		list( $query ) = self::query_of( $parts );
		if ( '' === $query ) {
			return array();
		}
		$seen = array();
		foreach ( self::pairs( $query ) as $pair ) {
			list( $raw, $key, $value ) = $pair;
			$key                       = preg_replace( '/^(?:amp;|#0?38;)(?=utm_)/i', '', $key );
			$lower                     = strtolower( $key );
			if ( 0 !== strpos( $lower, 'utm_' ) ) {
				continue;
			}
			$name  = substr( $lower, 4 );
			$state = '' === trim( $value ) ? 'empty' : 'ok';
			if ( 'ok' === $state && ( $key !== $lower || trim( $value ) !== $value || preg_match( '/[\x00-\x1f\x7f]/', $value ) || preg_match( '/%(?![0-9a-f]{2})/i', $raw ) || ( in_array( $name, array( 'source', 'medium' ), true ) && preg_match( '/[A-Z]/', $value ) ) ) ) {
				$state = 'issue';
			}
			// A repeated parameter is an issue of that field, whatever its values are.
			$seen[ $name ] = isset( $seen[ $name ] ) ? 'issue' : $state;
		}
		if ( ! $seen ) {
			return array();
		}
		$out = array();
		foreach ( array( 'source', 'medium', 'campaign', 'term', 'content' ) as $name ) {
			$out[ $name ] = isset( $seen[ $name ] ) ? $seen[ $name ] : 'missing';
		}
		return $out;
	}

	/** Remove every query value, userinfo and fragment from the report URL.
	 * Parameter names and separators stay visible (at most 20 names, each at most 40 characters), so wrong
	 * separators and entities can be seen; values are replaced by "…".
	 * @param string $href Source URL.
	 * @return string Non-clickable display value; path may still be sensitive.
	 */
	public static function report_url( $href ) {
		$parts = wp_parse_url( trim( $href ) );
		if ( false === $parts ) {
			return __( '[unparseable URL]', 'lw-campaign-link-inspector' );
		}
		$out = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '';
		if ( isset( $parts['host'] ) ) {
			$out .= ( '' === $out ? '//' : '' ) . $parts['host'];
			$out .= isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		}
		$path  = isset( $parts['path'] ) ? $parts['path'] : '';
		$cut   = strcspn( $path, '&;' );
		$names = 0;
		$out  .= substr( $path, 0, $cut ) . self::elide( (string) substr( $path, $cut ), $names );
		if ( isset( $parts['query'] ) ) {
			$query = self::elide( $parts['query'], $names );
			$out  .= '?' . ( '' === $query ? __( '[values omitted]', 'lw-campaign-link-inspector' ) : $query );
		}
		return $out;
	}

	/** Replace parameter values by "…" and hide names that look like data, keeping the separators.
	 * @param string $text  Query-like text.
	 * @param int    $count Names written so far (shared between path and query).
	 * @return string Elided text.
	 */
	private static function elide( $text, &$count ) {
		$out = '';
		foreach ( preg_split( '/([&?;])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
			if ( '&' === $piece || '?' === $piece || ';' === $piece ) {
				$out .= $piece;
				continue;
			}
			if ( '' === $piece ) {
				continue;
			}
			if ( $count >= 20 ) {
				$out .= '…';
				break;
			}
			++$count;
			$pieces = explode( '=', $piece, 2 );
			$name   = trim( urldecode( $pieces[0] ) );
			if ( '' === $name || preg_match( '/[@\s\x00-\x1f\x7f]/', $name ) || strlen( $name ) > 40 ) {
				$name = '…';
			}
			$out .= $name . ( isset( $pieces[1] ) ? '=…' : '' );
		}
		return $out;
	}

	/** Plain anchor text, shortened.
	 * @param string $text Collected text.
	 * @return string Text for the report.
	 */
	private static function short_text( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > self::TEXT_MAX ) {
			return rtrim( mb_substr( $text, 0, self::TEXT_MAX - 1, 'UTF-8' ) ) . '…';
		}
		if ( strlen( $text ) > self::TEXT_MAX * 4 ) {
			return substr( $text, 0, self::TEXT_MAX * 4 ) . '…';
		}
		return $text;
	}

	/** Inspect stored HTML without rendering blocks or executing shortcodes.
	 * @param string $html Stored content.
	 * @param string $home Site URL.
	 * @return array Rows, link count and completeness.
	 */
	public static function content( $html, $home ) {
		$result = array(
			'rows'    => array(),
			'links'   => 0,
			'limited' => false,
		);
		if ( strlen( $html ) > 2 * 1024 * 1024 ) {
			$result['limited'] = true;
		} else {
			$processor = new WP_HTML_Tag_Processor( $html );
			$open      = null;
			$text      = '';
			while ( $processor->next_token() ) {
				$type = $processor->get_token_type();
				if ( '#text' === $type ) {
					if ( null !== $open && strlen( $text ) < self::TEXT_MAX * 8 ) {
						$text .= $processor->get_modifiable_text();
					}
					continue;
				}
				if ( '#tag' !== $type || 'A' !== $processor->get_tag() ) {
					continue;
				}
				if ( null !== $open ) {
					$result['rows'][ $open ]['text'] = self::short_text( $text );
					$open                            = null;
				}
				if ( $processor->is_tag_closer() ) {
					continue;
				}
				if ( $result['links'] >= 5000 || count( $result['rows'] ) >= 100 ) {
					$result['limited'] = true;
					break;
				}
				++$result['links'];
				$href = $processor->get_attribute( 'href' );
				if ( ! is_string( $href ) ) {
					continue;
				}
				$found = self::analyse( $href, $home );
				if ( $found['codes'] ) {
					$result['rows'][] = array(
						'position' => $result['links'],
						'url'      => self::report_url( $href ),
						'text'     => '',
						'fields'   => self::fields( $href ),
						'codes'    => $found['codes'],
						'suggest'  => $found['suggest'],
						'messages' => self::messages( $found['codes'] ),
					);
					$open             = count( $result['rows'] ) - 1;
					$text             = '';
				}
			}
			if ( null !== $open ) {
				$result['rows'][ $open ]['text'] = self::short_text( $text );
			}
		}
		if ( $result['limited'] ) {
			$rules            = self::rules();
			$result['rows'][] = array(
				'position' => 0,
				'url'      => '',
				'text'     => '',
				'fields'   => array(),
				'codes'    => array( 'limit' ),
				'suggest'  => array(),
				'messages' => array( $rules['limit'] ),
			);
		}
		return $result;
	}
}
