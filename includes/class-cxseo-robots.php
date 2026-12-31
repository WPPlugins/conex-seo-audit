<?php
/**
 * robots.txt parser following RFC 9309 (the rules Google and Bing apply).
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers "may this bot crawl this path?".
 */
class CXSEO_Robots {

	/**
	 * Groups of user agents with their rules.
	 *
	 * @var array
	 */
	private $groups = array();

	/**
	 * Sitemap URLs declared in the file.
	 *
	 * @var string[]
	 */
	public $sitemaps = array();

	/**
	 * Number of valid directives.
	 *
	 * @var int
	 */
	public $directives = 0;

	/**
	 * Parses the file.
	 *
	 * @param string $txt robots.txt content.
	 */
	public function __construct( $txt ) {
		$txt            = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $txt );
		$current        = null;
		$last_was_agent = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $txt ) as $line ) {
			$hash = strpos( $line, '#' );
			if ( false !== $hash ) {
				$line = substr( $line, 0, $hash );
			}
			$line  = trim( $line );
			$colon = strpos( $line, ':' );
			if ( '' === $line || false === $colon ) {
				continue;
			}
			$key   = strtolower( trim( substr( $line, 0, $colon ) ) );
			$value = trim( substr( $line, $colon + 1 ) );
			++$this->directives;
			if ( 'user-agent' === $key ) {
				if ( null === $current || ! $last_was_agent ) {
					$this->groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
					$current        = count( $this->groups ) - 1;
				}
				$this->groups[ $current ]['agents'][] = strtolower( $value );
				$last_was_agent                       = true;
			} elseif ( 'allow' === $key || 'disallow' === $key ) {
				if ( null !== $current ) {
					$this->groups[ $current ]['rules'][] = array( $key, $value );
				}
				$last_was_agent = false;
			} elseif ( 'sitemap' === $key ) {
				if ( '' !== $value ) {
					$this->sitemaps[] = $value;
				}
				$last_was_agent = false;
			} else {
				$last_was_agent = false;
			}
		}
		$this->sitemaps = array_values( array_unique( $this->sitemaps ) );
	}

	/**
	 * Whether a crawler may fetch a path.
	 *
	 * @param string $path  Path with query string, e.g. "/shop/?a=1".
	 * @param string $agent Crawler product token, e.g. "Googlebot".
	 * @return bool
	 */
	public function is_allowed( $path, $agent ) {
		$agent = strtolower( $agent );
		$best  = '';
		foreach ( $this->groups as $group ) {
			foreach ( $group['agents'] as $name ) {
				if ( '' !== $name && '*' !== $name && 0 === strpos( $agent, $name ) && strlen( $name ) > strlen( $best ) ) {
					$best = $name;
				}
			}
		}
		$target = '' !== $best ? $best : '*';
		$rules  = array();
		$found  = false;
		foreach ( $this->groups as $group ) {
			if ( in_array( $target, $group['agents'], true ) ) {
				$rules = array_merge( $rules, $group['rules'] );
				$found = true;
			}
		}
		if ( ! $found ) {
			return true;
		}
		$allowed = true;
		$length  = -1;
		foreach ( $rules as $rule ) {
			list( $type, $pattern ) = $rule;
			if ( '' === $pattern || ! self::matches( $pattern, $path ) ) {
				continue;
			}
			$l = strlen( $pattern );
			if ( $l > $length || ( $l === $length && 'allow' === $type ) ) {
				$length  = $l;
				$allowed = ( 'allow' === $type );
			}
		}
		return $allowed;
	}

	/**
	 * Whether the file has a group that names this crawler explicitly.
	 *
	 * @param string $agent Product token.
	 * @return bool
	 */
	public function names_agent( $agent ) {
		$agent = strtolower( $agent );
		foreach ( $this->groups as $group ) {
			if ( in_array( $agent, $group['agents'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Pattern matching with * and $ wildcards.
	 *
	 * @param string $pattern Rule path.
	 * @param string $path    Requested path.
	 * @return bool
	 */
	public static function matches( $pattern, $path ) {
		$anchored = '$' === substr( $pattern, -1 );
		if ( $anchored ) {
			$pattern = substr( $pattern, 0, -1 );
		}
		$regex = str_replace( '\*', '.*', preg_quote( $pattern, '#' ) );
		return 1 === preg_match( '#^' . $regex . ( $anchored ? '$' : '' ) . '#', $path );
	}
}
