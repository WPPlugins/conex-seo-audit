<?php
/**
 * Runs the audit in short steps so it never hits PHP time limits.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Step runner. State is kept in a non-autoloaded option per user.
 */
class CXSEO_Auditor {

	/**
	 * Seconds of work per AJAX call.
	 */
	const BUDGET = 12.0;

	/**
	 * Maximum URLs read from sitemaps.
	 */
	const MAX_SITEMAP_URLS = 5000;

	/**
	 * Run state.
	 *
	 * @var array|null
	 */
	private $state;

	/**
	 * Start time of this request.
	 *
	 * @var float
	 */
	private $t0;

	/**
	 * User running the audit.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Constructor.
	 *
	 * @param int $user_id User ID.
	 */
	public function __construct( $user_id ) {
		$this->user_id = (int) $user_id;
		$this->t0      = microtime( true );
	}

	/**
	 * Ordered steps with label and progress weight.
	 *
	 * @return array
	 */
	public static function steps() {
		return array(
			'env'     => array(
				'label'  => __( 'Reading WordPress settings and content', 'conex-seo-audit' ),
				'weight' => 4,
			),
			'site'    => array(
				'label'  => __( 'Analyzing the homepage, HTTPS and server', 'conex-seo-audit' ),
				'weight' => 9,
			),
			'robots'  => array(
				'label'  => __( 'Checking robots.txt and special files', 'conex-seo-audit' ),
				'weight' => 5,
			),
			'sitemap' => array(
				'label'  => __( 'Reading XML sitemaps', 'conex-seo-audit' ),
				'weight' => 6,
			),
			'crawl'   => array(
				'label'  => __( 'Crawling pages like a search engine', 'conex-seo-audit' ),
				'weight' => 56,
			),
			'links'   => array(
				'label'  => __( 'Checking internal links', 'conex-seo-audit' ),
				'weight' => 12,
			),
			'extra'   => array(
				'label'  => __( 'Testing error pages, search and store pages', 'conex-seo-audit' ),
				'weight' => 5,
			),
			'finish'  => array(
				'label'  => __( 'Calculating scores', 'conex-seo-audit' ),
				'weight' => 3,
			),
		);
	}

	/**
	 * Option name of the run state.
	 *
	 * @return string
	 */
	private function key() {
		return 'cxseo_run_' . $this->user_id;
	}

	/**
	 * Pages saved per database row.
	 */
	const CHUNK = 40;

	/**
	 * Writes one option and reports database errors.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	private static function write( $name, $value ) {
		global $wpdb;
		$wpdb->last_error = '';
		update_option( $name, $value, false );
		wp_cache_delete( $name, 'options' );
		return '' === $wpdb->last_error;
	}

	/**
	 * Saves the state in small rows: the main state, the link map and the pages in chunks.
	 *
	 * @return bool False when the database refused a write.
	 */
	private function save() {
		$state  = $this->state;
		$pages  = isset( $state['pages'] ) ? $state['pages'] : array();
		$links  = isset( $state['links'] ) ? $state['links'] : array();
		$chunks = array_chunk( $pages, self::CHUNK, true );
		$saved  = isset( $state['page_chunks'] ) ? (int) $state['page_chunks'] : 0;
		$ok     = true;
		foreach ( $chunks as $i => $chunk ) {
			if ( $i >= $saved - 1 ) {
				$ok = self::write( $this->key() . '_p' . $i, $chunk ) && $ok;
			}
		}
		$state['page_chunks'] = count( $chunks );
		$state['pages']       = array();
		$state['links']       = array();
		$ok                   = self::write( $this->key() . '_l', $links ) && $ok;
		$ok                   = self::write( $this->key(), $state ) && $ok;
		$this->state['page_chunks'] = $state['page_chunks'];
		return $ok;
	}

	/**
	 * Loads the state saved by save().
	 *
	 * @return array|null
	 */
	private function load() {
		$state = get_option( $this->key() );
		if ( ! is_array( $state ) ) {
			return null;
		}
		$pages = array();
		$total = isset( $state['page_chunks'] ) ? (int) $state['page_chunks'] : 0;
		for ( $i = 0; $i < $total; $i++ ) {
			$chunk = get_option( $this->key() . '_p' . $i );
			if ( ! is_array( $chunk ) ) {
				return null;
			}
			$pages += $chunk;
		}
		$links          = get_option( $this->key() . '_l' );
		$state['pages'] = $pages;
		$state['links'] = is_array( $links ) ? $links : array();
		return $state;
	}

	/**
	 * Whether this request already used its time budget.
	 *
	 * @return bool
	 */
	private function over_budget() {
		return ( microtime( true ) - $this->t0 ) > self::BUDGET;
	}

	/**
	 * Creates a new run.
	 */
	public function start() {
		$settings = CXSEO_Admin::settings();
		$home     = home_url( '/' );
		$parts    = wp_parse_url( $home );
		$host     = strtolower( isset( $parts['host'] ) ? $parts['host'] : '' );
		$bare     = (string) preg_replace( '/^www\./', '', $host );
		$scheme   = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http';
		$port     = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';

		$this->state = array(
			'started'     => time(),
			'cursor'      => array(),
			'home'        => $home,
			'host'        => $host,
			'hosts'       => array_values( array_unique( array( $host, $bare, 'www.' . $bare ) ) ),
			'origin'      => $scheme . '://' . $host . $port,
			'port'        => $port,
			'https'       => 'https' === $scheme,
			'max'         => (int) $settings['max_urls'],
			'facts'       => array(),
			'net'         => array(),
			'home_page'   => null,
			'sm_queue'    => array(),
			'sitemaps'    => array(),
			'sm_urls'     => array(),
			'sm_groups'   => array(),
			'sm_total'    => 0,
			'sm_lastmod'  => 0,
			'sm_from'     => '',
			'crawl_queue' => array(),
			'crawl_total' => 0,
			'crawl_from'  => '',
			'pages'       => array(),
			'links'       => array(),
			'link_queue'  => null,
			'link_status' => array(),
			'link_total'  => 0,
			'page_chunks' => 0,
		);
		$this->cancel();
		$this->save();
	}

	/**
	 * Deletes the current run.
	 */
	public function cancel() {
		$state = get_option( $this->key() );
		$total = is_array( $state ) && isset( $state['page_chunks'] ) ? (int) $state['page_chunks'] : 0;
		for ( $i = 0; $i < max( $total, 1 ) + 1; $i++ ) {
			delete_option( $this->key() . '_p' . $i );
		}
		delete_option( $this->key() . '_l' );
		delete_option( $this->key() );
	}

	/**
	 * Runs (part of) a step.
	 *
	 * @param string $step Step ID.
	 * @return array|WP_Error
	 */
	public function run( $step ) {
		$state = $this->load();
		if ( ! is_array( $state ) ) {
			return new WP_Error( 'cxseo_expired', __( 'The analysis session was lost. Please start the analysis again.', 'conex-seo-audit' ) );
		}
		$this->state = $state;
		$steps       = self::steps();
		if ( ! isset( $steps[ $step ] ) ) {
			return new WP_Error( 'cxseo_step', __( 'Unknown analysis step.', 'conex-seo-audit' ) );
		}

		$method = 'step_' . $step;
		$result = $this->$method();

		if ( 'finish' !== $step && ! $this->save() ) {
			return new WP_Error( 'cxseo_save', __( 'The analysis progress could not be saved in the database. Lower the maximum pages to crawl in the settings and try again.', 'conex-seo-audit' ) );
		}

		$ids      = array_keys( $steps );
		$position = array_search( $step, $ids, true );
		$total    = 0;
		$done     = 0;
		foreach ( $ids as $i => $id ) {
			$total += $steps[ $id ]['weight'];
			if ( $i < $position ) {
				$done += $steps[ $id ]['weight'];
			}
		}
		$done += $steps[ $step ]['weight'] * ( $result['done'] ? 1 : min( 0.99, max( 0, $result['fraction'] ) ) );

		return array(
			'step'     => $step,
			'done'     => (bool) $result['done'],
			'progress' => (int) floor( 100 * $done / $total ),
			'detail'   => isset( $result['detail'] ) ? $result['detail'] : '',
			'score'    => isset( $result['score'] ) ? $result['score'] : null,
		);
	}

	/**
	 * Runs named tasks sequentially until the budget is spent.
	 *
	 * @param string $step  Step ID.
	 * @param array  $tasks Method names; a task returns false when it needs another call.
	 * @return array
	 */
	private function run_tasks( $step, $tasks ) {
		$i     = isset( $this->state['cursor'][ $step ] ) ? (int) $this->state['cursor'][ $step ] : 0;
		$count = count( $tasks );
		$first = true;
		while ( $i < $count ) {
			if ( ! $first && $this->over_budget() ) {
				break;
			}
			$first    = false;
			$complete = $this->{$tasks[ $i ]}();
			if ( false === $complete ) {
				break;
			}
			++$i;
		}
		$this->state['cursor'][ $step ] = $i;
		return array(
			'done'     => $i >= $count,
			'fraction' => $count ? $i / $count : 1,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Step: environment                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * WordPress settings and database facts.
	 *
	 * @return array
	 */
	private function step_env() {
		$this->state['facts'] = CXSEO_Collector::environment();
		return array(
			'done'     => true,
			'fraction' => 1,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Step: site                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Homepage, redirects, certificate, static files and images.
	 *
	 * @return array
	 */
	private function step_site() {
		return $this->run_tasks( 'site', array( 'task_home', 'task_home_repeat', 'task_scheme', 'task_host', 'task_ssl', 'task_assets', 'task_images' ) );
	}

	/**
	 * Fetches and parses the homepage.
	 *
	 * @return bool
	 */
	private function task_home() {
		$r = CXSEO_Http::follow( $this->state['home'] );

		$this->state['net']['home'] = array(
			'ok'       => $r['ok'],
			'error'    => CXSEO_Html::cut( $r['error'], 300 ),
			'code'     => $r['code'],
			'ms'       => $r['ms'],
			'chain'    => $r['chain'],
			'final'    => $r['final_url'],
			'too_many' => ! empty( $r['too_many'] ),
			'headers'  => CXSEO_Http::pick_headers( $r['headers'] ),
			'bytes'    => strlen( $r['body'] ),
			'times'    => array( $r['ms'] ),
			'cache'    => self::cache_signature( $r['body'] ),
		);
		if ( $r['ok'] && 200 === $r['code'] && CXSEO_Http::is_html( $r ) ) {
			$this->state['home_page'] = CXSEO_Html::parse( $r['body'], $r['final_url'], $this->state['hosts'] );
		}
		return true;
	}

	/**
	 * Name of the cache plugin that signed the HTML, if any.
	 *
	 * @param string $body HTML.
	 * @return string
	 */
	private static function cache_signature( $body ) {
		$tail       = substr( $body, -3000 );
		$signatures = array(
			'WP Super Cache'    => 'Cached page generated by WP-Super-Cache',
			'WP Rocket'         => 'This website is like a Rocket',
			'W3 Total Cache'    => 'Performance optimized by W3 Total Cache',
			'WP Fastest Cache'  => 'WP Fastest Cache file was created',
			'Cache Enabler'     => 'Cache Enabler by KeyCDN',
			'LiteSpeed Cache'   => 'Page generated by LiteSpeed Cache',
			'Hummingbird'       => 'Hummingbird cache file was created',
			'Breeze'            => 'Cache served by breeze',
			'SiteGround'        => 'SiteGround Optimizer',
			'Comet Cache'       => 'Comet Cache is Fully Functional',
			'Swift Performance' => 'Cached with Swift Performance',
		);
		foreach ( $signatures as $name => $needle ) {
			if ( false !== stripos( $tail, $needle ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Two more homepage requests: response time median and cache hits.
	 *
	 * @return bool
	 */
	private function task_home_repeat() {
		$home = $this->state['net']['home'];
		if ( ! $home['ok'] || 200 !== $home['code'] ) {
			return true;
		}
		$repeat = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$r = CXSEO_Http::request( $home['final'] );
			if ( $r['ok'] ) {
				$this->state['net']['home']['times'][] = $r['ms'];
				$repeat[]                              = CXSEO_Http::pick_headers( $r['headers'] );
			}
		}
		$this->state['net']['home_repeat'] = $repeat;
		return true;
	}

	/**
	 * http:// to https:// redirect.
	 *
	 * @return bool
	 */
	private function task_scheme() {
		if ( ! $this->state['https'] ) {
			return true;
		}
		$r = CXSEO_Http::request( 'http://' . $this->state['host'] . '/' );

		$this->state['net']['scheme'] = array(
			'ok'       => $r['ok'],
			'code'     => $r['code'],
			'location' => isset( $r['headers']['location'] ) ? CXSEO_Html::absolute( $r['headers']['location'], 'http://' . $this->state['host'] . '/' ) : '',
			'error'    => CXSEO_Html::cut( $r['error'], 200 ),
		);
		return true;
	}

	/**
	 * www and non-www versions.
	 *
	 * @return bool
	 */
	private function task_host() {
		$host = $this->state['host'];
		if ( '' === $host || false === strpos( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return true;
		}
		$alt    = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		$scheme = $this->state['https'] ? 'https' : 'http';
		$url    = $scheme . '://' . $alt . $this->state['port'] . '/';
		$r      = CXSEO_Http::request( $url );

		$this->state['net']['host'] = array(
			'alt'      => $alt,
			'ok'       => $r['ok'],
			'code'     => $r['code'],
			'location' => isset( $r['headers']['location'] ) ? CXSEO_Html::absolute( $r['headers']['location'], $url ) : '',
			'error'    => CXSEO_Html::cut( $r['error'], 200 ),
		);
		return true;
	}

	/**
	 * TLS certificate.
	 *
	 * @return bool
	 */
	private function task_ssl() {
		if ( ! $this->state['https'] ) {
			return true;
		}
		$port = '' !== $this->state['port'] ? (int) ltrim( $this->state['port'], ':' ) : 443;

		$this->state['net']['ssl'] = CXSEO_Http::ssl_info( $this->state['host'], $port );
		return true;
	}

	/**
	 * Cache headers of a static CSS/JS file.
	 *
	 * @return bool
	 */
	private function task_assets() {
		$page = $this->state['home_page'];
		if ( empty( $page['assets'] ) ) {
			return true;
		}
		$url = $page['assets'][0];
		$r   = CXSEO_Http::request( $url, 'GET', array( 'limit_response_size' => 4096 ) );

		$this->state['net']['asset'] = array(
			'url'     => $url,
			'ok'      => $r['ok'],
			'code'    => $r['code'],
			'headers' => CXSEO_Http::pick_headers( $r['headers'] ),
		);
		return true;
	}

	/**
	 * Format and weight of homepage images as a modern browser receives them.
	 *
	 * @return bool
	 */
	private function task_images() {
		$page = $this->state['home_page'];
		if ( empty( $page['img_srcs'] ) ) {
			return true;
		}
		$list = array_slice( $page['img_srcs'], 0, 8 );
		if ( ! isset( $this->state['net']['images'] ) ) {
			$this->state['net']['images'] = array();
		}
		$i     = count( $this->state['net']['images'] );
		$first = true;
		while ( $i < count( $list ) ) {
			if ( ! $first && $this->over_budget() ) {
				return false;
			}
			$first = false;
			$r     = CXSEO_Http::request(
				$list[ $i ],
				'GET',
				array(
					'limit_response_size' => 8192,
					'headers'             => array( 'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8' ),
				)
			);

			$this->state['net']['images'][] = array(
				'url'   => $list[ $i ],
				'ok'    => $r['ok'],
				'code'  => $r['code'],
				'type'  => isset( $r['headers']['content-type'] ) ? strtolower( $r['headers']['content-type'] ) : '',
				'bytes' => isset( $r['headers']['content-length'] ) ? (int) $r['headers']['content-length'] : null,
			);
			++$i;
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Step: robots and special files                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * robots.txt, sitemap discovery, llms.txt, debug log and uploads listing.
	 *
	 * @return array
	 */
	private function step_robots() {
		return $this->run_tasks( 'robots', array( 'task_robots', 'task_sitemap_discover', 'task_llms', 'task_debuglog', 'task_uploads' ) );
	}

	/**
	 * Downloads robots.txt.
	 *
	 * @return bool
	 */
	private function task_robots() {
		$r = CXSEO_Http::follow( $this->state['origin'] . '/robots.txt', 4, array( 'headers' => array( 'Accept' => 'text/plain,*/*;q=0.5' ) ) );

		$this->state['net']['robots'] = array(
			'ok'    => $r['ok'],
			'code'  => $r['code'],
			'error' => CXSEO_Html::cut( $r['error'], 200 ),
			'type'  => isset( $r['headers']['content-type'] ) ? $r['headers']['content-type'] : '',
			'body'  => ( $r['ok'] && 200 === $r['code'] ) ? CXSEO_Html::cut( $r['body'], 65536 ) : '',
			'size'  => strlen( $r['body'] ),
			'final' => $r['final_url'],
		);
		return true;
	}

	/**
	 * Queues the sitemaps declared in robots.txt, or common locations.
	 *
	 * @return bool
	 */
	private function task_sitemap_discover() {
		$declared = array();
		if ( '' !== $this->state['net']['robots']['body'] ) {
			$robots = new CXSEO_Robots( $this->state['net']['robots']['body'] );
			foreach ( $robots->sitemaps as $url ) {
				if ( $this->is_own( $url ) ) {
					$declared[] = $url;
				}
			}
		}
		$this->state['net']['robots_sitemaps'] = count( $declared );
		$queue                                 = array();
		if ( $declared ) {
			$this->state['sm_from'] = 'robots';
			foreach ( array_slice( $declared, 0, 10 ) as $url ) {
				$queue[] = array(
					'url'   => $url,
					'probe' => false,
					'depth' => 0,
				);
			}
		} else {
			$this->state['sm_from'] = 'probe';
			foreach ( array( '/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml' ) as $path ) {
				$queue[] = array(
					'url'   => $this->state['origin'] . $path,
					'probe' => true,
					'depth' => 0,
				);
			}
		}
		$this->state['sm_queue'] = $queue;
		return true;
	}

	/**
	 * llms.txt file.
	 *
	 * @return bool
	 */
	private function task_llms() {
		$r = CXSEO_Http::follow( $this->state['origin'] . '/llms.txt', 2, array( 'limit_response_size' => 4096 ) );

		$type = isset( $r['headers']['content-type'] ) ? strtolower( $r['headers']['content-type'] ) : '';

		$this->state['net']['llms'] = array(
			'code'   => $r['code'],
			'exists' => $r['ok'] && 200 === $r['code'] && false === strpos( $type, 'html' ) && '' !== trim( $r['body'] ),
		);
		return true;
	}

	/**
	 * Publicly readable wp-content/debug.log.
	 *
	 * @return bool
	 */
	private function task_debuglog() {
		$r    = CXSEO_Http::request( content_url( '/debug.log' ), 'GET', array( 'limit_response_size' => 2048 ) );
		$type = isset( $r['headers']['content-type'] ) ? strtolower( $r['headers']['content-type'] ) : '';

		$this->state['net']['debuglog'] = array(
			'code'    => $r['code'],
			'exposed' => $r['ok'] && 200 === $r['code'] && false === strpos( $type, 'html' ) && '' !== trim( $r['body'] ) && false === stripos( $r['body'], '<html' ),
		);
		return true;
	}

	/**
	 * Directory listing of the uploads folder.
	 *
	 * @return bool
	 */
	private function task_uploads() {
		$url = isset( $this->state['facts']['uploads_url'] ) ? $this->state['facts']['uploads_url'] : '';
		if ( '' === $url || ! $this->is_own( $url ) ) {
			return true;
		}
		$r = CXSEO_Http::request( trailingslashit( $url ), 'GET', array( 'limit_response_size' => 65536 ) );

		$this->state['net']['uploads'] = array(
			'code'    => $r['code'],
			'listing' => $r['ok'] && 200 === $r['code'] && (bool) preg_match( '#<title>\s*Index of\b#i', $r['body'] ),
		);
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Step: sitemaps                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Reads sitemap indexes and URL sets.
	 *
	 * @return array
	 */
	private function step_sitemap() {
		$processed = 0;
		while ( ! empty( $this->state['sm_queue'] ) ) {
			if ( $processed > 0 && $this->over_budget() ) {
				return array(
					'done'     => false,
					'fraction' => 0.5,
					/* translators: %d: number of sitemaps read. */
					'detail'   => sprintf( __( 'Sitemaps read: %d', 'conex-seo-audit' ), count( $this->state['sitemaps'] ) ),
				);
			}
			++$processed;
			$item   = array_shift( $this->state['sm_queue'] );
			$r      = CXSEO_Http::follow( $item['url'], 3, array( 'headers' => array( 'Accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.5' ) ) );
			$parsed = ( $r['ok'] && 200 === $r['code'] ) ? self::parse_sitemap( $r['body'] ) : null;

			if ( $item['probe'] ) {
				if ( ! $parsed || 'invalid' === $parsed['type'] ) {
					continue;
				}
				$this->state['sm_queue'] = array();
			}

			$record = array(
				'url'   => $item['url'],
				'code'  => $r['code'],
				'error' => CXSEO_Html::cut( $r['error'], 200 ),
				'type'  => $parsed ? $parsed['type'] : 'error',
				'count' => $parsed ? count( $parsed['locs'] ) : 0,
			);

			$this->state['sitemaps'][] = $record;
			if ( ! $parsed ) {
				continue;
			}

			if ( 'index' === $parsed['type'] && $item['depth'] < 2 ) {
				foreach ( $parsed['locs'] as $loc ) {
					if ( count( $this->state['sitemaps'] ) + count( $this->state['sm_queue'] ) >= 80 ) {
						break;
					}
					if ( $this->is_own( $loc ) ) {
						$this->state['sm_queue'][] = array(
							'url'   => $loc,
							'probe' => false,
							'depth' => $item['depth'] + 1,
						);
					}
				}
			} elseif ( 'urlset' === $parsed['type'] ) {
				$group = count( $this->state['sitemaps'] ) - 1;
				foreach ( $parsed['locs'] as $j => $loc ) {
					if ( ! $this->is_own( $loc ) ) {
						continue;
					}
					++$this->state['sm_total'];
					if ( ! empty( $parsed['lastmod'][ $j ] ) ) {
						++$this->state['sm_lastmod'];
					}
					$key = CXSEO_Html::key( $loc );
					if ( count( $this->state['sm_urls'] ) < self::MAX_SITEMAP_URLS && ! isset( $this->state['sm_urls'][ $key ] ) ) {
						$this->state['sm_urls'][ $key ] = 1;
						if ( ! isset( $this->state['sm_groups'][ $group ] ) || count( $this->state['sm_groups'][ $group ] ) < (int) $this->state['max'] ) {
							$this->state['sm_groups'][ $group ][] = $loc;
						}
					}
				}
			}
		}
		$this->build_crawl_queue();
		return array(
			'done'     => true,
			'fraction' => 1,
		);
	}

	/**
	 * Parses a sitemap document.
	 *
	 * @param string $body XML (optionally gzipped).
	 * @return array{type:string,locs:array,lastmod:array}
	 */
	public static function parse_sitemap( $body ) {
		$out = array(
			'type'    => 'invalid',
			'locs'    => array(),
			'lastmod' => array(),
		);
		if ( "\x1f\x8b" === substr( $body, 0, 2 ) && function_exists( 'gzdecode' ) ) {
			$decoded = gzdecode( $body );
			$body    = false === $decoded ? '' : $decoded;
		}
		$body = trim( $body );
		if ( '' === $body || ! class_exists( 'DOMDocument' ) ) {
			return $out;
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadXML( $body, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $dom->documentElement ) {
			return $out;
		}
		$root = strtolower( $dom->documentElement->localName );
		if ( 'sitemapindex' === $root ) {
			$out['type'] = 'index';
			$item_tag    = 'sitemap';
		} elseif ( 'urlset' === $root ) {
			$out['type'] = 'urlset';
			$item_tag    = 'url';
		} else {
			return $out;
		}
		foreach ( $dom->documentElement->childNodes as $child ) {
			if ( ! $child instanceof DOMElement || strtolower( $child->localName ) !== $item_tag ) {
				continue;
			}
			$loc     = '';
			$lastmod = false;
			foreach ( $child->childNodes as $node ) {
				if ( ! $node instanceof DOMElement ) {
					continue;
				}
				$name = strtolower( $node->localName );
				if ( 'loc' === $name ) {
					$loc = trim( $node->textContent );
				} elseif ( 'lastmod' === $name && '' !== trim( $node->textContent ) ) {
					$lastmod = true;
				}
			}
			if ( '' !== $loc ) {
				$out['locs'][]    = $loc;
				$out['lastmod'][] = $lastmod;
			}
		}
		return $out;
	}

	/**
	 * Picks the URLs to crawl: homepage first, then sitemap URLs spread across sitemaps.
	 */
	private function build_crawl_queue() {
		$max   = max( 5, (int) $this->state['max'] );
		$home  = isset( $this->state['net']['home']['final'] ) ? $this->state['net']['home']['final'] : $this->state['home'];
		$queue = array( CXSEO_Html::normalize( $home ) => $home );

		$groups = array_values( $this->state['sm_groups'] );
		if ( $groups ) {
			$this->state['crawl_from'] = 'sitemap';
			$index                     = 0;
			$added                     = true;
			while ( count( $queue ) < $max && $added ) {
				$added = false;
				foreach ( $groups as $group ) {
					if ( isset( $group[ $index ] ) ) {
						$added = true;
						$queue[ CXSEO_Html::normalize( $group[ $index ] ) ] = $group[ $index ];
						if ( count( $queue ) >= $max ) {
							break;
						}
					}
				}
				++$index;
			}
		} else {
			$this->state['crawl_from'] = 'wordpress';
			foreach ( CXSEO_Collector::fallback_urls( $max ) as $url ) {
				if ( count( $queue ) >= $max ) {
					break;
				}
				$queue[ CXSEO_Html::normalize( $url ) ] = $url;
			}
		}
		$this->state['crawl_queue'] = array_values( $queue );
		$this->state['crawl_total'] = count( $queue );
	}

	/* ------------------------------------------------------------------ */
	/* Step: crawl                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Crawls the queued URLs.
	 *
	 * @return array
	 */
	private function step_crawl() {
		$first = true;
		while ( ! empty( $this->state['crawl_queue'] ) ) {
			if ( ! $first && $this->over_budget() ) {
				break;
			}
			$first = false;
			$this->crawl_one( array_shift( $this->state['crawl_queue'] ) );
		}
		$total = max( 1, (int) $this->state['crawl_total'] );
		$done  = count( $this->state['pages'] );
		return array(
			'done'     => empty( $this->state['crawl_queue'] ),
			'fraction' => $done / $total,
			/* translators: 1: pages crawled, 2: total pages to crawl. */
			'detail'   => sprintf( __( '%1$d of %2$d pages', 'conex-seo-audit' ), $done, $total ),
		);
	}

	/**
	 * Crawls a single URL.
	 *
	 * @param string $url URL.
	 */
	private function crawl_one( $url ) {
		$norm      = CXSEO_Html::normalize( $url );
		$home      = $this->state['net']['home'];
		$home_norm = CXSEO_Html::normalize( isset( $home['final'] ) ? $home['final'] : '' );
		$record    = array(
			'url'  => $url,
			'sm'   => isset( $this->state['sm_urls'][ CXSEO_Html::key( $url ) ] ),
			'code' => 0,
			'ms'   => 0,
			'err'  => '',
			'loc'  => '',
			'xr'   => '',
		);

		if ( $norm === $home_norm && is_array( $this->state['home_page'] ) ) {
			$times          = $home['times'];
			$record['code'] = 200;
			$record['ms']   = (int) $times[ (int) floor( count( $times ) / 2 ) ];
			$record['xr']   = isset( $home['headers']['x-robots-tag'] ) ? strtolower( $home['headers']['x-robots-tag'] ) : '';
			$page           = $this->state['home_page'];
		} else {
			$r              = CXSEO_Http::request( $url );
			$record['code'] = $r['code'];
			$record['ms']   = $r['ms'];
			$record['err']  = CXSEO_Html::cut( $r['error'], 160 );
			$record['xr']   = isset( $r['headers']['x-robots-tag'] ) ? strtolower( $r['headers']['x-robots-tag'] ) : '';
			if ( $r['code'] >= 300 && $r['code'] < 400 && ! empty( $r['headers']['location'] ) ) {
				$record['loc'] = CXSEO_Html::absolute( $r['headers']['location'], $url );
			}
			$page = ( $r['ok'] && 200 === $r['code'] && CXSEO_Http::is_html( $r ) ) ? CXSEO_Html::parse( $r['body'], $url, $this->state['hosts'] ) : null;
		}

		if ( is_array( $page ) ) {
			$record = array_merge( $record, self::compact( $page ) );
			foreach ( $page['links_internal'] as $target ) {
				if ( $target === $norm ) {
					continue;
				}
				if ( ! isset( $this->state['links'][ $target ] ) ) {
					if ( count( $this->state['links'] ) >= 2000 ) {
						continue;
					}
					$this->state['links'][ $target ] = array(
						'n'   => 0,
						'src' => $url,
					);
				}
				++$this->state['links'][ $target ]['n'];
			}
		}
		$this->state['pages'][ $norm ] = $record;
	}

	/**
	 * Keeps the per-page data the checks need.
	 *
	 * @param array $p Parsed page.
	 * @return array
	 */
	private static function compact( $p ) {
		return array(
			'parsed'      => true,
			'title'       => null === $p['title'] ? null : CXSEO_Html::cut( $p['title'], 150 ),
			'title_len'   => null === $p['title'] ? 0 : ( function_exists( 'mb_strlen' ) ? mb_strlen( $p['title'], 'UTF-8' ) : strlen( $p['title'] ) ),
			'title_hash'  => null === $p['title'] ? '' : substr( md5( strtolower( $p['title'] ) ), 0, 12 ),
			'title_count' => $p['title_count'],
			'desc'        => null === $p['desc'] ? null : CXSEO_Html::cut( $p['desc'], 60 ),
			'desc_len'    => null === $p['desc'] ? 0 : ( function_exists( 'mb_strlen' ) ? mb_strlen( $p['desc'], 'UTF-8' ) : strlen( $p['desc'] ) ),
			'desc_hash'   => null === $p['desc'] ? '' : substr( md5( strtolower( $p['desc'] ) ), 0, 12 ),
			'desc_count'  => $p['desc_count'],
			'robots'      => CXSEO_Html::cut( $p['robots'], 120 ),
			'canonical'   => CXSEO_Html::cut( $p['canonical'], 400 ),
			'canon_count' => $p['canonical_count'],
			'h1'          => count( $p['h1'] ),
			'words'       => $p['words'],
			'img'         => $p['img_total'],
			'img_no_alt'  => $p['img_no_alt'],
			'img_alt_ex'  => isset( $p['img_no_alt_src'][0] ) ? CXSEO_Html::cut( $p['img_no_alt_src'][0], 200 ) : '',
			'img_no_dims' => $p['img_no_dims'],
			'links_body'  => $p['links_content_int'],
			'nofollow'    => $p['links_nofollow'],
			'empty_a'     => $p['empty_anchor'],
			'empty_a_ex'  => CXSEO_Html::cut( $p['empty_anchor_ex'], 200 ),
			'schema_err'  => $p['schema_errors'],
			'schema_n'    => $p['schema_blocks'],
			'product'     => $p['product'],
			'offer'       => $p['product_offer'],
			'product_ids' => $p['product_ids'],
			'org'         => $p['org'],
			'article'     => $p['article'],
			'breadcrumb'  => $p['breadcrumb'],
			'og_image'    => isset( $p['og']['og:image'] ),
			'mixed'       => $p['mixed'],
			'mixed_ex'    => CXSEO_Html::cut( $p['mixed_ex'], 200 ),
			'php_errors'  => $p['php_errors'],
			'spam'        => $p['spam'],
			'type'        => $p['type'],
			'pid'         => $p['post_id'],
		);
	}

	/* ------------------------------------------------------------------ */
	/* Step: links                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Checks internal link targets that were not crawled.
	 *
	 * @return array
	 */
	private function step_links() {
		if ( null === $this->state['link_queue'] ) {
			$limit   = (int) min( 300, max( 100, $this->state['max'] * 1.5 ) );
			$targets = array();
			foreach ( $this->state['links'] as $target => $info ) {
				if ( isset( $this->state['pages'][ $target ] ) || self::skip_link( $target ) ) {
					continue;
				}
				$targets[ $target ] = $info['n'];
			}
			arsort( $targets );
			$this->state['link_queue'] = array_slice( array_keys( $targets ), 0, $limit );
			$this->state['link_total'] = count( $this->state['link_queue'] );
		}
		$first = true;
		while ( ! empty( $this->state['link_queue'] ) ) {
			if ( ! $first && $this->over_budget() ) {
				break;
			}
			$first  = false;
			$target = array_shift( $this->state['link_queue'] );
			$r      = CXSEO_Http::request( $target, 'HEAD' );
			if ( $r['ok'] && in_array( $r['code'], array( 403, 405, 501 ), true ) ) {
				$r = CXSEO_Http::request( $target, 'GET', array( 'limit_response_size' => 65536 ) );
			}
			$this->state['link_status'][ $target ] = $r['ok'] ? $r['code'] : 0;
		}
		$total = max( 1, (int) $this->state['link_total'] );
		$done  = $total - count( $this->state['link_queue'] );
		return array(
			'done'     => empty( $this->state['link_queue'] ),
			'fraction' => $done / $total,
			/* translators: 1: links checked, 2: total links to check. */
			'detail'   => sprintf( __( '%1$d of %2$d links', 'conex-seo-audit' ), min( $done, (int) $this->state['link_total'] ), (int) $this->state['link_total'] ),
		);
	}

	/**
	 * Links that are actions, not pages.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function skip_link( $url ) {
		return CXSEO_Html::is_action_url( $url );
	}

	/* ------------------------------------------------------------------ */
	/* Step: extra checks                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * 404 handling, internal search, attachment and tag pages, store pages.
	 *
	 * @return array
	 */
	private function step_extra() {
		return $this->run_tasks( 'extra', array( 'task_404', 'task_search', 'task_attachment', 'task_tag', 'task_woo_pages' ) );
	}

	/**
	 * A page that does not exist must answer 404.
	 *
	 * @return bool
	 */
	private function task_404() {
		$url = trailingslashit( $this->state['home'] ) . 'cxseo-' . strtolower( wp_generate_password( 10, false ) ) . '-check/';
		$r   = CXSEO_Http::request( $url );

		$this->state['net']['notfound'] = array(
			'ok'       => $r['ok'],
			'code'     => $r['code'],
			'location' => isset( $r['headers']['location'] ) ? CXSEO_Html::absolute( $r['headers']['location'], $url ) : '',
		);
		return true;
	}

	/**
	 * Internal search results.
	 *
	 * @return bool
	 */
	private function task_search() {
		$this->state['net']['search'] = $this->probe_indexable( add_query_arg( 's', 'cxseoaudit', $this->state['home'] ) );
		return true;
	}

	/**
	 * A sample attachment page.
	 *
	 * @return bool
	 */
	private function task_attachment() {
		$facts = $this->state['facts'];
		if ( empty( $facts['attachment_pages']['sample'] ) ) {
			return true;
		}
		$this->state['net']['attachment'] = $this->probe_indexable( $facts['attachment_pages']['sample'] );
		return true;
	}

	/**
	 * A sample thin tag archive.
	 *
	 * @return bool
	 */
	private function task_tag() {
		$facts = $this->state['facts'];
		if ( empty( $facts['thin_tags']['sample'] ) ) {
			return true;
		}
		$this->state['net']['tag'] = $this->probe_indexable( $facts['thin_tags']['sample'] );
		return true;
	}

	/**
	 * Cart, checkout and account pages.
	 *
	 * @return bool
	 */
	private function task_woo_pages() {
		$facts = $this->state['facts'];
		if ( empty( $facts['woo_data']['pages'] ) ) {
			return true;
		}
		$out = array();
		foreach ( $facts['woo_data']['pages'] as $key => $url ) {
			$probe        = $this->probe_indexable( $url );
			$probe['url'] = $url;
			$probe['sm']  = isset( $this->state['sm_urls'][ CXSEO_Html::key( $url ) ] );
			$out[ $key ]  = $probe;
		}
		$this->state['net']['woo_pages'] = $out;
		return true;
	}

	/**
	 * Requests a URL and reports whether search engines may index it.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function probe_indexable( $url ) {
		$r       = CXSEO_Http::request( $url );
		$robots  = isset( $r['headers']['x-robots-tag'] ) ? strtolower( $r['headers']['x-robots-tag'] ) : '';
		$is_html = $r['ok'] && 200 === $r['code'] && CXSEO_Http::is_html( $r );
		if ( $is_html ) {
			$page    = CXSEO_Html::parse( $r['body'], $url, $this->state['hosts'] );
			$robots .= ' ' . $page['robots'];
		}
		$noindex = false !== strpos( $robots, 'noindex' ) || false !== strpos( $robots, 'none' );
		return array(
			'ok'        => $r['ok'],
			'code'      => $r['code'],
			'html'      => $is_html,
			'noindex'   => $noindex,
			'indexable' => $is_html && ! $noindex,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Step: finish                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Builds and stores the report.
	 *
	 * @return array
	 */
	private function step_finish() {
		$previous = get_option( 'cxseo_report' );
		$report   = CXSEO_Checks::build( $this->state );

		$report['auto'] = 0 === $this->user_id;
		update_option( 'cxseo_report', $report, false );
		CXSEO_Progress::add( $report, $previous );
		CXSEO_Progress::verify_done( $report );

		$history = get_option( 'cxseo_history', array() );
		$history = is_array( $history ) ? $history : array();

		$history[] = array(
			't' => (int) $report['time'],
			's' => (int) $report['score'],
		);
		update_option( 'cxseo_history', array_slice( $history, -20 ), false );
		$this->cancel();

		return array(
			'done'     => true,
			'fraction' => 1,
			'score'    => (int) $report['score'],
		);
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_own( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '' !== $host && in_array( $host, $this->state['hosts'], true );
	}
}
