<?php
/**
 * Turns the collected data into scored indicators.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the report: categories, indicators, scores and recommendations.
 */
class CXSEO_Checks {

	/**
	 * Run state.
	 *
	 * @var array
	 */
	private $s;

	/**
	 * WordPress facts.
	 *
	 * @var array
	 */
	private $f;

	/**
	 * Network results.
	 *
	 * @var array
	 */
	private $net;

	/**
	 * Parsed homepage.
	 *
	 * @var array|null
	 */
	private $home;

	/**
	 * Categories with their checks.
	 *
	 * @var array
	 */
	private $cats = array();

	/**
	 * All crawled pages.
	 *
	 * @var array
	 */
	private $pages = array();

	/**
	 * Crawled HTML pages.
	 *
	 * @var array
	 */
	private $html = array();

	/**
	 * HTML pages that answer 200 and may be indexed.
	 *
	 * @var array
	 */
	private $indexable = array();

	/**
	 * Parsed robots.txt.
	 *
	 * @var CXSEO_Robots|null
	 */
	private $robots = null;

	/**
	 * Category definitions.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'basics'      => array(
				'title'  => __( 'WordPress fundamentals', 'conex-seo-audit' ),
				'desc'   => __( 'Settings that decide whether search engines can find and understand your site.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-wordpress-alt',
				'weight' => 10,
			),
			'indexing'    => array(
				'title'  => __( 'Crawling and indexing', 'conex-seo-audit' ),
				'desc'   => __( 'How Google and Bing access, crawl and index your pages.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-search',
				'weight' => 18,
			),
			'content'     => array(
				'title'  => __( 'Content and on-page SEO', 'conex-seo-audit' ),
				'desc'   => __( 'Titles, descriptions, headings and content of every crawled page.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-media-text',
				'weight' => 16,
			),
			'links'       => array(
				'title'  => __( 'Links', 'conex-seo-audit' ),
				'desc'   => __( 'Broken links, redirects, orphan pages and internal linking.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-admin-links',
				'weight' => 8,
			),
			'images'      => array(
				'title'  => __( 'Images', 'conex-seo-audit' ),
				'desc'   => __( 'Alternative text, formats, weight and loading of images.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-format-image',
				'weight' => 8,
			),
			'performance' => array(
				'title'  => __( 'Speed and Core Web Vitals', 'conex-seo-audit' ),
				'desc'   => __( 'Server response, cache, compression and Google’s Core Web Vitals.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-performance',
				'weight' => 14,
			),
			'schema'      => array(
				'title'  => __( 'Structured data and social', 'conex-seo-audit' ),
				'desc'   => __( 'Schema.org markup for rich results and previews on social networks.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-share',
				'weight' => 8,
			),
			'security'    => array(
				'title'  => __( 'Security and trust', 'conex-seo-audit' ),
				'desc'   => __( 'HTTPS, certificate, visible errors, spam and updates.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-shield',
				'weight' => 8,
			),
			'ecommerce'   => array(
				'title'  => __( 'WooCommerce store', 'conex-seo-audit' ),
				'desc'   => __( 'Products, categories and store pages in search results.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-cart',
				'weight' => 6,
			),
			'ai'          => array(
				'title'  => __( 'AI search engines', 'conex-seo-audit' ),
				'desc'   => __( 'Visibility in ChatGPT, Perplexity, Copilot, Gemini and Google AI Overviews.', 'conex-seo-audit' ),
				'icon'   => 'dashicons-lightbulb',
				'weight' => 4,
			),
		);
	}

	/**
	 * Builds the report from a finished run.
	 *
	 * @param array $state Run state.
	 * @return array
	 */
	public static function build( array $state ) {
		$builder = new self( $state );
		return $builder->run();
	}

	/**
	 * Constructor.
	 *
	 * @param array $state Run state.
	 */
	private function __construct( array $state ) {
		$this->s     = $state;
		$this->f     = isset( $state['facts'] ) ? $state['facts'] : array();
		$this->net   = isset( $state['net'] ) ? $state['net'] : array();
		$this->home  = isset( $state['home_page'] ) && is_array( $state['home_page'] ) ? $state['home_page'] : null;
		$this->pages = isset( $state['pages'] ) ? $state['pages'] : array();
		foreach ( self::categories() as $id => $cat ) {
			$cat['checks']     = array();
			$this->cats[ $id ] = $cat;
		}
		foreach ( $this->pages as $norm => $page ) {
			if ( ! empty( $page['parsed'] ) ) {
				$this->html[ $norm ] = $page;
				if ( 200 === (int) $page['code'] && ! self::is_noindex( $page ) ) {
					$this->indexable[ $norm ] = $page;
				}
			}
		}
		if ( ! empty( $this->net['robots']['body'] ) ) {
			$this->robots = new CXSEO_Robots( $this->net['robots']['body'] );
		}
	}

	/**
	 * Runs every check.
	 *
	 * @return array
	 */
	private function run() {
		$this->basics();
		$this->indexing();
		$this->content();
		$this->links();
		$this->images();
		$this->performance();
		$this->schema();
		$this->security();
		if ( ! empty( $this->f['woo'] ) ) {
			$this->ecommerce();
		} else {
			unset( $this->cats['ecommerce'] );
		}
		$this->ai();

		$report = array(
			'version'    => CXSEO_VERSION,
			'time'       => time(),
			'started'    => (int) $this->s['started'],
			'duration'   => max( 1, time() - (int) $this->s['started'] ),
			'home'       => $this->s['home'],
			'crawled'    => count( $this->pages ),
			'crawl_from' => $this->s['crawl_from'],
			'sm_total'   => (int) $this->s['sm_total'],
			'max'        => (int) $this->s['max'],
			'links'      => count( $this->s['link_status'] ) + count( $this->pages ),
			'categories' => $this->cats,
		);

		$psi = get_option( 'cxseo_psi' );
		if ( is_array( $psi ) && ! empty( $psi['time'] ) && ( time() - (int) $psi['time'] ) < 30 * DAY_IN_SECONDS ) {
			return self::apply_psi( $report, $psi );
		}
		return self::finalize( $report );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Adds an indicator.
	 *
	 * @param string $cat  Category.
	 * @param string $id   Check ID.
	 * @param array  $args Check data.
	 */
	private function add( $cat, $id, array $args ) {
		if ( ! isset( $this->cats[ $cat ] ) ) {
			return;
		}
		$check = self::make( $id, $args );
		$this->cats[ $cat ]['checks'][] = $check;
	}

	/**
	 * Normalizes a check.
	 *
	 * @param string $id   ID.
	 * @param array  $args Data.
	 * @return array
	 */
	private static function make( $id, array $args ) {
		$args = array_merge(
			array(
				'title'     => '',
				'score'     => null,
				'status'    => '',
				'weight'    => 1,
				'message'   => '',
				'fix'       => '',
				'fix_url'   => '',
				'fix_label' => '',
				'details'   => array(),
				'cap'       => false,
				'blocker'   => false,
				'ceiling'   => 0,
			),
			$args
		);
		$score  = null === $args['score'] ? null : max( 0, min( 100, (int) round( $args['score'] ) ) );
		$status = $args['status'];
		if ( null !== $score && $args['cap'] ) {
			$score = max( 50, $score );
		}
		if ( '' === $status ) {
			if ( null === $score ) {
				$status = 'na';
			} elseif ( $score >= 80 ) {
				$status = 'good';
			} elseif ( $score >= 50 ) {
				$status = 'warning';
			} else {
				$status = 'critical';
			}
		}
		return array(
			'id'        => $id,
			'title'     => $args['title'],
			'status'    => $status,
			'score'     => in_array( $status, array( 'good', 'warning', 'critical' ), true ) ? (int) $score : null,
			'weight'    => (int) $args['weight'],
			'message'   => $args['message'],
			'fix'       => 'good' === $status ? '' : $args['fix'],
			'fix_url'   => 'good' === $status ? '' : $args['fix_url'],
			'fix_label' => $args['fix_label'],
			'details'   => array_slice( $args['details'], 0, 50 ),
			'more'      => max( 0, count( $args['details'] ) - 50 ),
			'blocker'   => (bool) $args['blocker'],
			'ceiling'   => (int) $args['ceiling'],
		);
	}

	/**
	 * Percentage.
	 *
	 * @param int $ok    Good items.
	 * @param int $total Total items.
	 * @return int
	 */
	private static function pct( $ok, $total ) {
		return $total > 0 ? (int) round( 100 * $ok / $total ) : 100;
	}

	/**
	 * Detail row.
	 *
	 * @param string $url     URL.
	 * @param string $value   Value column.
	 * @param int    $post_id Post ID for the edit link.
	 * @param string $label   Label (defaults to the URL).
	 * @return array
	 */
	private static function row( $url, $value = '', $post_id = 0, $label = '' ) {
		return array(
			'u' => (string) $url,
			'v' => (string) $value,
			'p' => (int) $post_id,
			'l' => (string) $label,
		);
	}

	/**
	 * Detail row for a crawled page.
	 *
	 * @param array  $page  Page.
	 * @param string $value Value.
	 * @return array
	 */
	private static function page_row( $page, $value = '' ) {
		$title = isset( $page['title'] ) && null !== $page['title'] ? $page['title'] : '';
		return self::row( $page['url'], $value, isset( $page['pid'] ) ? (int) $page['pid'] : 0, $title );
	}

	/**
	 * Whether a page carries noindex.
	 *
	 * @param array $page Page.
	 * @return bool
	 */
	private static function is_noindex( $page ) {
		$robots = ( isset( $page['robots'] ) ? $page['robots'] : '' ) . ' ' . ( isset( $page['xr'] ) ? $page['xr'] : '' );
		return (bool) preg_match( '/\b(noindex|none)\b/', $robots );
	}

	/**
	 * String length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function len( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * Median of a list of numbers.
	 *
	 * @param array $values Numbers.
	 * @return float
	 */
	private static function median( $values ) {
		$values = array_values( $values );
		if ( ! $values ) {
			return 0;
		}
		sort( $values );
		$count = count( $values );
		$mid   = (int) floor( $count / 2 );
		return $count % 2 ? $values[ $mid ] : ( $values[ $mid - 1 ] + $values[ $mid ] ) / 2;
	}

	/**
	 * Path (with query) of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function path_of( $url ) {
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return ( '' === $path ? '/' : $path ) . ( '' === $query ? '' : '?' . $query );
	}

	/**
	 * Formats milliseconds.
	 *
	 * @param float $ms Milliseconds.
	 * @return string
	 */
	private static function ms( $ms ) {
		/* translators: %s: number of milliseconds. */
		return sprintf( __( '%s ms', 'conex-seo-audit' ), number_format_i18n( $ms ) );
	}

	/**
	 * Formats seconds.
	 *
	 * @param float $ms Milliseconds.
	 * @return string
	 */
	private static function sec( $ms ) {
		/* translators: %s: number of seconds. */
		return sprintf( __( '%s s', 'conex-seo-audit' ), number_format_i18n( $ms / 1000, 1 ) );
	}

	/**
	 * Comma separated list.
	 *
	 * @param array $items Items.
	 * @return string
	 */
	private static function join( $items ) {
		return implode( ', ', array_map( 'strval', $items ) );
	}

	/* ------------------------------------------------------------------ */
	/* WordPress fundamentals                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Basic settings.
	 */
	private function basics() {
		$f = $this->f;

		$public = 1 === (int) $f['blog_public'];
		$this->add(
			'basics',
			'search_visibility',
			array(
				'title'     => __( 'Search engine visibility', 'conex-seo-audit' ),
				'score'     => $public ? 100 : 0,
				'weight'    => 10,
				'blocker'   => ! $public,
				'message'   => $public
					? __( 'WordPress allows search engines to index the site.', 'conex-seo-audit' )
					: __( 'The option “Discourage search engines from indexing this site” is enabled: Google and Bing are being asked not to index your site.', 'conex-seo-audit' ),
				'fix'       => __( 'Go to Settings → Reading and uncheck “Discourage search engines from indexing this site”.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'options-reading.php' ),
				'fix_label' => __( 'Open Reading settings', 'conex-seo-audit' ),
			)
		);

		$structure = $f['permalink'];
		if ( '' === $structure ) {
			$score   = 0;
			$message = __( 'Your URLs use the plain format (?p=123), which says nothing to visitors or search engines.', 'conex-seo-audit' );
		} elseif ( false !== strpos( $structure, '%postname%' ) ) {
			$score = 100;
			/* translators: %s: permalink structure. */
			$message = sprintf( __( 'Friendly URL structure in use: %s', 'conex-seo-audit' ), $structure );
		} else {
			$score = 60;
			/* translators: %s: permalink structure. */
			$message = sprintf( __( 'URL structure in use: %s. It does not include the post name.', 'conex-seo-audit' ), $structure );
		}
		$this->add(
			'basics',
			'permalinks',
			array(
				'title'     => __( 'Permalink structure', 'conex-seo-audit' ),
				'score'     => $score,
				'weight'    => 6,
				'message'   => $message,
				'fix'       => __( 'Choose “Post name” in Settings → Permalinks. On an existing site, changing it requires 301 redirects from the old URLs.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'options-permalink.php' ),
				'fix_label' => __( 'Open Permalink settings', 'conex-seo-audit' ),
			)
		);

		$name = trim( $f['blogname'] );
		$this->add(
			'basics',
			'site_title',
			array(
				'title'     => __( 'Site title', 'conex-seo-audit' ),
				'score'     => '' === $name ? 0 : ( self::len( $name ) < 3 ? 40 : 100 ),
				'weight'    => 3,
				/* translators: %s: site title. */
				'message'   => '' === $name ? __( 'The site has no title. Google uses it to show your site name in results.', 'conex-seo-audit' ) : sprintf( __( 'Site title: “%s”.', 'conex-seo-audit' ), $name ),
				'fix'       => __( 'Set a clear title with your brand in Settings → General.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'options-general.php' ),
				'fix_label' => __( 'Open General settings', 'conex-seo-audit' ),
			)
		);

		$tagline = trim( $f['tagline'] );
		if ( ! empty( $f['tagline_default'] ) ) {
			$score = 50;
			/* translators: %s: tagline. */
			$message = sprintf( __( 'The tagline is still the WordPress default text (“%s”). Many themes print it in the title and description.', 'conex-seo-audit' ), $tagline );
		} else {
			$score = 100;
			/* translators: %s: tagline. */
			$message = '' === $tagline ? __( 'The tagline is empty, not the WordPress default text.', 'conex-seo-audit' ) : sprintf( __( 'Tagline: “%s”.', 'conex-seo-audit' ), $tagline );
		}
		$this->add(
			'basics',
			'tagline',
			array(
				'title'     => __( 'Tagline', 'conex-seo-audit' ),
				'score'     => $score,
				'weight'    => 2,
				'message'   => $message,
				'fix'       => __( 'Replace it with a short description of your business, or leave it empty.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'options-general.php' ),
				'fix_label' => __( 'Open General settings', 'conex-seo-audit' ),
			)
		);

		$seo = $f['seo_plugins'];
		if ( 1 === count( $seo ) ) {
			$score = 100;
			/* translators: %s: plugin name. */
			$message = sprintf( __( 'Active SEO plugin: %s.', 'conex-seo-audit' ), $seo[0] );
			$fix     = '';
			$url     = '';
		} elseif ( ! $seo ) {
			$score   = 50;
			$message = __( 'No SEO plugin is active. WordPress alone does not create meta descriptions, social tags or complete structured data.', 'conex-seo-audit' );
			$fix     = __( 'Install a single SEO plugin (for example Yoast SEO, Rank Math or All in One SEO) and complete titles and descriptions.', 'conex-seo-audit' );
			$url     = admin_url( 'plugin-install.php?s=seo&tab=search&type=term' );
		} else {
			$score = 25;
			/* translators: %s: list of plugins. */
			$message = sprintf( __( 'Several SEO plugins are active at the same time: %s. They usually print duplicated titles, descriptions and canonical tags.', 'conex-seo-audit' ), self::join( $seo ) );
			$fix     = __( 'Keep only one SEO plugin active.', 'conex-seo-audit' );
			$url     = admin_url( 'plugins.php' );
		}
		$this->add(
			'basics',
			'seo_plugin',
			array(
				'title'     => __( 'SEO plugin', 'conex-seo-audit' ),
				'score'     => $score,
				'weight'    => 4,
				'message'   => $message,
				'fix'       => $fix,
				'fix_url'   => $url,
				'fix_label' => __( 'Open Plugins', 'conex-seo-audit' ),
			)
		);

		$sample  = $f['sample'];
		$details = array();
		foreach ( $sample as $item ) {
			$details[] = self::row( $item['url'], '', $item['id'], $item['title'] );
		}
		$this->add(
			'basics',
			'sample_content',
			array(
				'title'   => __( 'Default WordPress content', 'conex-seo-audit' ),
				'score'   => $sample ? 50 : 100,
				'weight'  => 2,
				'message' => $sample
					/* translators: %d: number of items. */
					? sprintf( _n( '%d default WordPress item is still published.', '%d default WordPress items are still published.', count( $sample ), 'conex-seo-audit' ), count( $sample ) )
					: __( 'The “Hello world!” post and the “Sample page” are not published.', 'conex-seo-audit' ),
				'fix'     => __( 'Delete or rewrite the “Hello world!” post and the “Sample page”: they are thin, duplicated content that Google can index.', 'conex-seo-audit' ),
				'details' => $details,
			)
		);

		if ( ! empty( $f['uncategorized'] ) && ! empty( $f['uncategorized']['default_name'] ) && $f['uncategorized']['count'] > 0 ) {
			$this->add(
				'basics',
				'default_category',
				array(
					'title'     => __( 'Default category', 'conex-seo-audit' ),
					'score'     => 60,
					'weight'    => 1,
					/* translators: 1: category name, 2: number of posts. */
					'message'   => sprintf( _n( 'The default category “%1$s” is used by %2$d post and appears in its URL, breadcrumbs and archive.', 'The default category “%1$s” is used by %2$d posts and appears in their URLs, breadcrumbs and archive.', $f['uncategorized']['count'], 'conex-seo-audit' ), $f['uncategorized']['name'], $f['uncategorized']['count'] ),
					'fix'       => __( 'Rename it to something meaningful (for example “Blog” or “News”) in Posts → Categories.', 'conex-seo-audit' ),
					'fix_url'   => admin_url( 'edit-tags.php?taxonomy=category' ),
					'fix_label' => __( 'Open Categories', 'conex-seo-audit' ),
				)
			);
		} elseif ( ! empty( $f['uncategorized'] ) ) {
			$this->add(
				'basics',
				'default_category',
				array(
					'title'   => __( 'Default category', 'conex-seo-audit' ),
					'score'   => 100,
					'weight'  => 1,
					'message' => __( 'No post uses a default category without a real name.', 'conex-seo-audit' ),
				)
			);
		}

		$icon = ! empty( $f['site_icon'] ) || ( $this->home && $this->home['icon'] );
		$this->add(
			'basics',
			'site_icon',
			array(
				'title'     => __( 'Site icon (favicon)', 'conex-seo-audit' ),
				'score'     => $icon ? 100 : 40,
				'weight'    => 2,
				'message'   => $icon ? __( 'The site has an icon. Google shows it next to your site name in results.', 'conex-seo-audit' ) : __( 'No site icon was found. Google shows it next to your site name in results.', 'conex-seo-audit' ),
				'fix'       => __( 'Upload a square icon of at least 512 × 512 px in Appearance → Customize → Site Identity.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'customize.php?autofocus[section]=title_tagline' ),
				'fix_label' => __( 'Open Site Identity', 'conex-seo-audit' ),
			)
		);

		$counts = $f['counts'];
		$parts  = array();
		/* translators: %d: number of pages. */
		$parts[] = sprintf( _n( '%d page', '%d pages', isset( $counts['page'] ) ? $counts['page'] : 0, 'conex-seo-audit' ), isset( $counts['page'] ) ? $counts['page'] : 0 );
		/* translators: %d: number of posts. */
		$parts[] = sprintf( _n( '%d post', '%d posts', isset( $counts['post'] ) ? $counts['post'] : 0, 'conex-seo-audit' ), isset( $counts['post'] ) ? $counts['post'] : 0 );
		if ( isset( $counts['product'] ) ) {
			/* translators: %d: number of products. */
			$parts[] = sprintf( _n( '%d product', '%d products', $counts['product'], 'conex-seo-audit' ), $counts['product'] );
		}
		/* translators: 1: list of published content, 2: number of posts. */
		$message = sprintf( __( 'Published: %1$s. Posts in the last 90 days: %2$d.', 'conex-seo-audit' ), self::join( $parts ), (int) $f['recent_posts'] );
		if ( ! empty( $f['last_post'] ) ) {
			/* translators: %s: date. */
			$message .= ' ' . sprintf( __( 'Latest post: %s.', 'conex-seo-audit' ), wp_date( get_option( 'date_format' ), (int) $f['last_post'] ) );
		}
		$this->add(
			'basics',
			'publishing',
			array(
				'title'   => __( 'Publishing activity', 'conex-seo-audit' ),
				'status'  => 'info',
				'message' => $message . ' ' . __( 'Publishing useful content regularly helps search engines crawl your site more often.', 'conex-seo-audit' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Crawling and indexing                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Crawlability and indexability.
	 */
	private function indexing() {
		$home = isset( $this->net['home'] ) ? $this->net['home'] : array(
			'ok'    => false,
			'error' => '',
			'code'  => 0,
		);

		if ( ! $home['ok'] ) {
			$this->add(
				'indexing',
				'home_status',
				array(
					'title'   => __( 'Homepage response', 'conex-seo-audit' ),
					'score'   => 0,
					'weight'  => 6,
					/* translators: %s: error message. */
					'message' => sprintf( __( 'The homepage could not be loaded from your own server: %s. Checks that need the live page were skipped.', 'conex-seo-audit' ), $home['error'] ),
					'fix'     => __( 'If the site works in your browser, your hosting may block requests from the server to itself (loopback). Check Tools → Site Health or ask your hosting provider.', 'conex-seo-audit' ),
					'fix_url' => admin_url( 'site-health.php' ),
				)
			);
		} else {
			$hops = max( 0, count( $home['chain'] ) - 1 );
			if ( 200 !== (int) $home['code'] ) {
				$score = 0;
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'The homepage answers with HTTP %d instead of 200 OK.', 'conex-seo-audit' ), $home['code'] );
			} elseif ( 0 === $hops ) {
				$score = 100;
				/* translators: %s: time in milliseconds. */
				$message = sprintf( __( 'The homepage answers 200 OK (%s).', 'conex-seo-audit' ), self::ms( $home['ms'] ) );
			} elseif ( 1 === $hops ) {
				$score = 90;
				/* translators: 1: original URL, 2: final URL. */
				$message = sprintf( __( 'The homepage answers 200 OK after one redirect: %1$s → %2$s.', 'conex-seo-audit' ), $home['chain'][0]['url'], $home['final'] );
			} else {
				$score = 55;
				/* translators: %d: number of redirects. */
				$message = sprintf( __( 'The homepage goes through a chain of %d redirects before loading.', 'conex-seo-audit' ), $hops );
			}
			$details = array();
			foreach ( $home['chain'] as $hop ) {
				$details[] = self::row( $hop['url'], 'HTTP ' . $hop['code'] );
			}
			$this->add(
				'indexing',
				'home_status',
				array(
					'title'   => __( 'Homepage response', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 6,
					'message' => $message,
					'fix'     => __( 'The homepage must load directly with 200 OK. Fix maintenance mode, errors or redirect chains (Settings → General must use the final address).', 'conex-seo-audit' ),
					'details' => $hops > 0 ? $details : array(),
				)
			);
		}

		if ( $this->home ) {
			$xr      = isset( $home['headers']['x-robots-tag'] ) ? strtolower( $home['headers']['x-robots-tag'] ) : '';
			$noindex = self::is_noindex(
				array(
					'robots' => $this->home['robots'],
					'xr'     => $xr,
				)
			);
			$this->add(
				'indexing',
				'home_indexable',
				array(
					'title'   => __( 'Homepage can be indexed', 'conex-seo-audit' ),
					'score'   => $noindex ? 0 : 100,
					'weight'  => 8,
					'blocker' => $noindex,
					/* translators: %s: robots directives. */
					'message' => $noindex ? sprintf( __( 'The homepage has a “noindex” directive (%s). Google will drop it from search results.', 'conex-seo-audit' ), trim( $this->home['robots'] . ' ' . $xr ) ) : __( 'The homepage has no “noindex” directive.', 'conex-seo-audit' ),
					'fix'     => __( 'Remove the noindex from the homepage in your SEO plugin, theme or server headers.', 'conex-seo-audit' ),
				)
			);
		}

		$this->robots_checks();
		$this->sitemap_checks();
		$this->crawl_checks();
		$this->host_checks();
		$this->special_pages_checks();
	}

	/**
	 * robots.txt checks.
	 */
	private function robots_checks() {
		if ( empty( $this->net['robots'] ) ) {
			return;
		}
		$rb   = $this->net['robots'];
		$code = (int) $rb['code'];
		$html = false !== stripos( $rb['type'], 'html' ) || false !== stripos( substr( $rb['body'], 0, 500 ), '<html' );

		if ( ! $rb['ok'] ) {
			$score = null;
			/* translators: %s: error message. */
			$message = sprintf( __( 'robots.txt could not be requested: %s', 'conex-seo-audit' ), $rb['error'] );
		} elseif ( 200 === $code && $html ) {
			$score   = 30;
			$message = __( 'robots.txt returns an HTML page instead of a plain text file.', 'conex-seo-audit' );
		} elseif ( 200 === $code ) {
			$score = 100;
			/* translators: %d: number of directives. */
			$message = sprintf( _n( 'robots.txt found with %d directive.', 'robots.txt found with %d directives.', $this->robots ? $this->robots->directives : 0, 'conex-seo-audit' ), $this->robots ? $this->robots->directives : 0 );
		} elseif ( 429 === $code || $code >= 500 ) {
			$score = 0;
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'robots.txt answers with a server error (HTTP %d). Google stops crawling a site while robots.txt returns server errors.', 'conex-seo-audit' ), $code );
		} else {
			$score = 60;
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'There is no robots.txt file (HTTP %d). Crawlers will access everything, but you cannot declare your sitemap there.', 'conex-seo-audit' ), $code );
		}
		$this->add(
			'indexing',
			'robots_file',
			array(
				'title'   => __( 'robots.txt file', 'conex-seo-audit' ),
				'score'   => $score,
				'weight'  => 3,
				'message' => $message,
				'fix'     => __( 'Serve a plain-text robots.txt at the root of the domain. Most SEO plugins let you edit it.', 'conex-seo-audit' ),
			)
		);

		$home_path = self::path_of( isset( $this->net['home']['final'] ) ? $this->net['home']['final'] : $this->s['home'] );
		if ( $this->robots ) {
			$blocked = array();
			foreach ( array( 'Googlebot', 'Bingbot' ) as $bot ) {
				if ( ! $this->robots->is_allowed( $home_path, $bot ) ) {
					$blocked[] = $bot;
				}
			}
			$this->add(
				'indexing',
				'robots_block',
				array(
					'title'   => __( 'robots.txt lets Google and Bing in', 'conex-seo-audit' ),
					'score'   => $blocked ? 0 : 100,
					'weight'  => 8,
					'blocker' => (bool) $blocked,
					/* translators: %s: list of crawlers. */
					'message' => $blocked ? sprintf( __( 'robots.txt blocks %s from crawling the homepage.', 'conex-seo-audit' ), self::join( $blocked ) ) : __( 'Googlebot and Bingbot are allowed to crawl the site.', 'conex-seo-audit' ),
					'fix'     => __( 'Remove the “Disallow: /” rule that affects these crawlers (in your SEO plugin or the robots.txt file at the root of the site).', 'conex-seo-audit' ),
				)
			);

			$paths = array();
			if ( $this->home && ! empty( $this->home['assets'] ) ) {
				$paths[] = self::path_of( $this->home['assets'][0] );
			}
			$paths[] = self::path_of( get_stylesheet_directory_uri() . '/style.css' );
			$paths[] = self::path_of( includes_url( 'js/jquery/jquery.min.js' ) );
			$paths[] = self::path_of( plugins_url( 'example/script.js' ) );
			$paths[] = self::path_of( content_url( '/uploads/example.jpg' ) );
			$blocked = array();
			foreach ( array_unique( $paths ) as $path ) {
				if ( ! $this->robots->is_allowed( $path, 'Googlebot' ) ) {
					$blocked[] = self::row( $path, __( 'Blocked for Googlebot', 'conex-seo-audit' ) );
				}
			}
			$this->add(
				'indexing',
				'robots_resources',
				array(
					'title'   => __( 'CSS, JavaScript and images not blocked', 'conex-seo-audit' ),
					'score'   => $blocked ? 30 : 100,
					'weight'  => 3,
					'message' => $blocked ? __( 'robots.txt blocks files Google needs to render your pages correctly.', 'conex-seo-audit' ) : __( 'Google can access your CSS, JavaScript and images.', 'conex-seo-audit' ),
					'fix'     => __( 'Remove the Disallow rules for /wp-content/ and /wp-includes/. Google renders pages like a browser and needs those files.', 'conex-seo-audit' ),
					'details' => $blocked,
				)
			);
		} elseif ( $rb['ok'] && 200 !== $code ) {
			$this->add(
				'indexing',
				'robots_block',
				array(
					'title'   => __( 'robots.txt lets Google and Bing in', 'conex-seo-audit' ),
					'score'   => 100,
					'weight'  => 8,
					'message' => __( 'Without a robots.txt file, every crawler is allowed.', 'conex-seo-audit' ),
				)
			);
		}
	}

	/**
	 * Sitemap checks.
	 */
	private function sitemap_checks() {
		$sitemaps = isset( $this->s['sitemaps'] ) ? $this->s['sitemaps'] : array();
		$valid    = 0;
		$errors   = 0;
		$details  = array();
		foreach ( $sitemaps as $sm ) {
			if ( 'index' === $sm['type'] || 'urlset' === $sm['type'] ) {
				++$valid;
				/* translators: %d: number of URLs. */
				$value = 'index' === $sm['type'] ? __( 'Sitemap index', 'conex-seo-audit' ) : sprintf( _n( '%d URL', '%d URLs', $sm['count'], 'conex-seo-audit' ), $sm['count'] );
			} else {
				++$errors;
				/* translators: %d: HTTP status code. */
				$value = 'invalid' === $sm['type'] ? __( 'Invalid XML', 'conex-seo-audit' ) : ( $sm['code'] ? sprintf( __( 'HTTP %d', 'conex-seo-audit' ), $sm['code'] ) : __( 'No response', 'conex-seo-audit' ) );
			}
			$details[] = self::row( $sm['url'], $value );
		}

		if ( 0 === $valid ) {
			$this->add(
				'indexing',
				'sitemap',
				array(
					'title'   => __( 'XML sitemap', 'conex-seo-audit' ),
					'score'   => 20,
					'weight'  => 5,
					'message' => __( 'No XML sitemap was found (robots.txt, /sitemap_index.xml, /wp-sitemap.xml and /sitemap.xml were checked).', 'conex-seo-audit' ),
					'fix'     => __( 'Enable the sitemap of your SEO plugin (or the WordPress core sitemap) and submit it in Google Search Console and Bing Webmaster Tools.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);
		} else {
			$message = sprintf(
				/* translators: 1: number of sitemaps, 2: number of URLs. */
				_n( '%1$d sitemap read with %2$d URLs.', '%1$d sitemaps read with %2$d URLs.', $valid, 'conex-seo-audit' ),
				$valid,
				(int) $this->s['sm_total']
			);
			if ( $errors ) {
				/* translators: %d: number of sitemaps with errors. */
				$message .= ' ' . sprintf( _n( '%d sitemap has errors.', '%d sitemaps have errors.', $errors, 'conex-seo-audit' ), $errors );
			}
			$this->add(
				'indexing',
				'sitemap',
				array(
					'title'   => __( 'XML sitemap', 'conex-seo-audit' ),
					'score'   => $errors ? 60 : 100,
					'weight'  => 5,
					'message' => $message,
					'fix'     => __( 'Every sitemap listed must load with 200 OK and valid XML. Regenerate the sitemaps from your SEO plugin.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);

			if ( ! empty( $this->net['robots'] ) && 200 === (int) $this->net['robots']['code'] ) {
				$declared = isset( $this->net['robots_sitemaps'] ) ? (int) $this->net['robots_sitemaps'] : 0;
				$first    = $sitemaps ? $sitemaps[0]['url'] : '';
				$this->add(
					'indexing',
					'sitemap_in_robots',
					array(
						'title'   => __( 'Sitemap declared in robots.txt', 'conex-seo-audit' ),
						'score'   => $declared ? 100 : 60,
						'weight'  => 1,
						/* translators: %s: sitemap URL. */
						'message' => $declared ? __( 'robots.txt tells every search engine where your sitemap is.', 'conex-seo-audit' ) : sprintf( __( 'robots.txt does not mention the sitemap. Add the line “Sitemap: %s”.', 'conex-seo-audit' ), $first ),
						'fix'     => __( 'Most SEO plugins add this line automatically when the sitemap is enabled.', 'conex-seo-audit' ),
					)
				);
			}

			if ( $this->s['sm_total'] > 0 ) {
				$pct = self::pct( (int) $this->s['sm_lastmod'], (int) $this->s['sm_total'] );
				$this->add(
					'indexing',
					'sitemap_lastmod',
					array(
						'title'   => __( 'Modification dates in the sitemap', 'conex-seo-audit' ),
						'score'   => $pct,
						'weight'  => 1,
						'cap'     => true,
						/* translators: %d: percentage. */
						'message' => sprintf( __( '%d%% of the sitemap URLs include <lastmod>, which helps Google recrawl updated pages sooner.', 'conex-seo-audit' ), $pct ),
						'fix'     => __( 'Use an SEO plugin whose sitemap includes the last modification date.', 'conex-seo-audit' ),
					)
				);
			}
		}

		$in_sitemap = array();
		foreach ( $this->pages as $page ) {
			if ( ! empty( $page['sm'] ) ) {
				$in_sitemap[] = $page;
			}
		}
		if ( $in_sitemap ) {
			$bad = array();
			foreach ( $in_sitemap as $page ) {
				$code = (int) $page['code'];
				if ( $code >= 300 && $code < 400 ) {
					/* translators: 1: HTTP status code, 2: destination URL. */
					$bad[] = self::page_row( $page, sprintf( __( 'Redirects (%1$d) to %2$s', 'conex-seo-audit' ), $code, $page['loc'] ) );
				} elseif ( 200 !== $code ) {
					/* translators: %d: HTTP status code. */
					$bad[] = self::page_row( $page, $code ? sprintf( __( 'HTTP %d', 'conex-seo-audit' ), $code ) : __( 'No response', 'conex-seo-audit' ) );
				} elseif ( ! empty( $page['parsed'] ) && self::is_noindex( $page ) ) {
					$bad[] = self::page_row( $page, __( 'Has noindex', 'conex-seo-audit' ) );
				} elseif ( ! empty( $page['canonical'] ) && CXSEO_Html::normalize( $page['canonical'] ) !== CXSEO_Html::normalize( $page['url'] ) ) {
					/* translators: %s: canonical URL. */
					$bad[] = self::page_row( $page, sprintf( __( 'Canonical points to %s', 'conex-seo-audit' ), $page['canonical'] ) );
				}
			}
			$total = count( $in_sitemap );
			$this->add(
				'indexing',
				'sitemap_clean',
				array(
					'title'   => __( 'Clean sitemap URLs', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $bad ), $total ),
					'weight'  => 4,
					'message' => $bad
						/* translators: 1: problematic URLs, 2: URLs checked. */
						? sprintf( _n( '%1$d of %2$d sitemap URLs checked redirects, fails, has noindex or points its canonical to another URL.', '%1$d of %2$d sitemap URLs checked redirect, fail, have noindex or point their canonical to another URL.', count( $bad ), 'conex-seo-audit' ), count( $bad ), $total )
						/* translators: %d: URLs checked. */
						: sprintf( __( 'All sitemap URLs checked (%d) answer 200 OK, are indexable and canonical.', 'conex-seo-audit' ), $total ),
					'fix'     => __( 'A sitemap should only list final, indexable, canonical URLs. Remove or fix the URLs listed.', 'conex-seo-audit' ),
					'details' => $bad,
				)
			);
		}
	}

	/**
	 * Status codes and canonicals of crawled pages.
	 */
	private function crawl_checks() {
		if ( ! $this->pages ) {
			$this->add(
				'indexing',
				'crawl_failed',
				array(
					'title'   => __( 'Pages crawled', 'conex-seo-audit' ),
					'score'   => 0,
					'weight'  => 8,
					'ceiling' => 40,
					'message' => __( 'No page could be crawled, so content, links and many other indicators could not be evaluated. The overall score is not reliable.', 'conex-seo-audit' ),
					'fix'     => __( 'Run the analysis again. If it happens again, lower the maximum pages to crawl in the settings and check that your security plugin or hosting does not block requests from the server to its own site.', 'conex-seo-audit' ),
					'fix_url' => admin_url( 'site-health.php' ),
				)
			);
			return;
		}
		$errors = array();
		foreach ( $this->pages as $page ) {
			$code = (int) $page['code'];
			if ( $code >= 400 ) {
				/* translators: %d: HTTP status code. */
				$errors[] = self::page_row( $page, sprintf( __( 'HTTP %d', 'conex-seo-audit' ), $code ) );
			} elseif ( 0 === $code ) {
				/* translators: %s: error message. */
				$errors[] = self::page_row( $page, sprintf( __( 'No response: %s', 'conex-seo-audit' ), $page['err'] ) );
			}
		}
		$total = count( $this->pages );
		$this->add(
			'indexing',
			'crawl_errors',
			array(
				'title'   => __( 'Pages with errors (4xx/5xx)', 'conex-seo-audit' ),
				'score'   => $errors ? min( 70, self::pct( $total - count( $errors ), $total ) ) : 100,
				'weight'  => 4,
				'message' => $errors
					/* translators: 1: pages with errors, 2: pages crawled. */
					? sprintf( _n( '%1$d of %2$d crawled URLs answers with an error or did not respond within 8 seconds.', '%1$d of %2$d crawled URLs answer with an error or did not respond within 8 seconds.', count( $errors ), 'conex-seo-audit' ), count( $errors ), $total )
					/* translators: %d: pages crawled. */
					: sprintf( __( 'All crawled URLs answered without errors (%d).', 'conex-seo-audit' ), $total ),
				'fix'     => __( 'Restore or redirect (301) the pages that fail, and remove them from menus and sitemaps.', 'conex-seo-audit' ),
				'details' => $errors,
			)
		);

		if ( $this->indexable ) {
			$missing = array();
			foreach ( $this->indexable as $page ) {
				if ( empty( $page['canonical'] ) ) {
					$missing[] = self::page_row( $page );
				}
			}
			$total = count( $this->indexable );
			$this->add(
				'indexing',
				'canonical',
				array(
					'title'   => __( 'Canonical tag', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $missing ), $total ),
					'weight'  => 2,
					'cap'     => true,
					'message' => $missing
						/* translators: 1: pages without canonical, 2: pages analyzed. */
						? sprintf( _n( '%1$d of %2$d indexable pages has no canonical tag.', '%1$d of %2$d indexable pages have no canonical tag.', count( $missing ), 'conex-seo-audit' ), count( $missing ), $total )
						: __( 'Every indexable page declares its canonical URL.', 'conex-seo-audit' ),
					'fix'     => __( 'The canonical tag tells Google which URL is the original. WordPress and SEO plugins add it automatically on most pages.', 'conex-seo-audit' ),
					'details' => $missing,
				)
			);
		}

		$noindex = array();
		foreach ( $this->html as $page ) {
			if ( 200 === (int) $page['code'] && self::is_noindex( $page ) && empty( $page['sm'] ) ) {
				$noindex[] = self::page_row( $page, trim( $page['robots'] . ' ' . $page['xr'] ) );
			}
		}
		if ( $noindex ) {
			$this->add(
				'indexing',
				'noindex_pages',
				array(
					'title'   => __( 'Pages excluded with noindex', 'conex-seo-audit' ),
					'status'  => 'info',
					/* translators: %d: number of pages. */
					'message' => sprintf( _n( '%d crawled page has noindex. Make sure it is intentional.', '%d crawled pages have noindex. Make sure it is intentional.', count( $noindex ), 'conex-seo-audit' ), count( $noindex ) ),
					'details' => $noindex,
				)
			);
		}
	}

	/**
	 * HTTPS and www canonicalization.
	 */
	private function host_checks() {
		if ( $this->s['https'] && ! empty( $this->net['scheme'] ) ) {
			$n    = $this->net['scheme'];
			$code = (int) $n['code'];
			$to   = 0 === stripos( $n['location'], 'https://' );
			if ( ! $n['ok'] ) {
				$score = null;
				/* translators: %s: error message. */
				$message = sprintf( __( 'The http:// version could not be tested: %s', 'conex-seo-audit' ), $n['error'] );
			} elseif ( in_array( $code, array( 301, 308 ), true ) && $to ) {
				$score = 100;
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'http:// redirects permanently (%d) to https://.', 'conex-seo-audit' ), $code );
			} elseif ( in_array( $code, array( 302, 303, 307 ), true ) && $to ) {
				$score = 60;
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'http:// redirects to https:// with a temporary redirect (%d). It should be a 301.', 'conex-seo-audit' ), $code );
			} elseif ( 200 === $code ) {
				$score   = 0;
				$message = __( 'The http:// version loads without redirecting, so Google sees two copies of every page.', 'conex-seo-audit' );
			} else {
				$score = 40;
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'The http:// version answers HTTP %d without redirecting to https://.', 'conex-seo-audit' ), $code );
			}
			$this->add(
				'indexing',
				'https_redirect',
				array(
					'title'   => __( 'HTTP to HTTPS redirect', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 4,
					'message' => $message,
					'fix'     => __( 'Force HTTPS with a permanent 301 redirect from your hosting panel, .htaccess or cache/security plugin.', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['host'] ) ) {
			$n    = $this->net['host'];
			$code = (int) $n['code'];
			$main = $this->s['host'];
			if ( ! $n['ok'] ) {
				$this->add(
					'indexing',
					'host_redirect',
					array(
						'title'   => __( 'www and non-www versions', 'conex-seo-audit' ),
						'status'  => 'info',
						/* translators: %s: host name. */
						'message' => sprintf( __( '%s does not respond (it may not exist in DNS). There is no duplicate content, but visitors who type that address will get an error.', 'conex-seo-audit' ), $n['alt'] ),
					)
				);
			} else {
				$target_host = strtolower( (string) wp_parse_url( $n['location'], PHP_URL_HOST ) );
				if ( in_array( $code, array( 301, 308 ), true ) && $target_host === $main ) {
					$score = 100;
					/* translators: 1: alternative host, 2: main host. */
					$message = sprintf( __( '%1$s redirects permanently to %2$s.', 'conex-seo-audit' ), $n['alt'], $main );
				} elseif ( $code >= 300 && $code < 400 ) {
					$score = 60;
					/* translators: 1: alternative host, 2: HTTP status code. */
					$message = sprintf( __( '%1$s redirects with code %2$d. Use a permanent 301 redirect to the main version.', 'conex-seo-audit' ), $n['alt'], $code );
				} elseif ( 200 === $code ) {
					$score = 20;
					/* translators: 1: alternative host, 2: main host. */
					$message = sprintf( __( 'Both %1$s and %2$s load the site without redirecting: duplicate content.', 'conex-seo-audit' ), $n['alt'], $main );
				} else {
					$score = 50;
					/* translators: 1: alternative host, 2: HTTP status code. */
					$message = sprintf( __( '%1$s answers HTTP %2$d instead of redirecting to the main version.', 'conex-seo-audit' ), $n['alt'], $code );
				}
				$this->add(
					'indexing',
					'host_redirect',
					array(
						'title'   => __( 'www and non-www versions', 'conex-seo-audit' ),
						'score'   => $score,
						'weight'  => 3,
						'message' => $message,
						'fix'     => __( 'Choose one version and redirect the other with a 301 (hosting panel or .htaccess).', 'conex-seo-audit' ),
					)
				);
			}
		}

		if ( $this->home ) {
			$verify = $this->home['verify'];
			$this->add(
				'indexing',
				'verification',
				array(
					'title'   => __( 'Google Search Console and Bing Webmaster Tools', 'conex-seo-audit' ),
					'status'  => 'info',
					'message' => $verify
						/* translators: %s: list of search engines. */
						? sprintf( __( 'Verification meta tags found: %s.', 'conex-seo-audit' ), self::join( $verify ) )
						: __( 'No verification meta tag was found. If you verified Search Console or Bing Webmaster Tools by DNS, file or Analytics, ignore this. If not, do it: both tools show indexing errors that no plugin can see.', 'conex-seo-audit' ),
				)
			);

			if ( ! empty( $this->f['multilingual'] ) ) {
				$this->add(
					'indexing',
					'hreflang',
					array(
						'title'   => __( 'Language versions (hreflang)', 'conex-seo-audit' ),
						'score'   => $this->home['hreflang'] > 0 ? 100 : 40,
						'weight'  => 2,
						'message' => $this->home['hreflang'] > 0
							/* translators: %d: number of hreflang tags. */
							? sprintf( __( 'Language versions declared with hreflang on the homepage: %d.', 'conex-seo-audit' ), $this->home['hreflang'] )
							/* translators: %s: plugin name. */
							: sprintf( __( 'A multilingual plugin is active (%s) but the homepage has no hreflang tags.', 'conex-seo-audit' ), self::join( $this->f['multilingual'] ) ),
						'fix'     => __( 'Enable hreflang output in your multilingual plugin so each language ranks in its country.', 'conex-seo-audit' ),
					)
				);
			}
		}
	}

	/**
	 * Error page, internal search, attachment and tag archives.
	 */
	private function special_pages_checks() {
		if ( ! empty( $this->net['notfound'] ) && $this->net['notfound']['ok'] ) {
			$n    = $this->net['notfound'];
			$code = (int) $n['code'];
			if ( 404 === $code || 410 === $code ) {
				$score   = 100;
				$message = __( 'Pages that do not exist correctly answer 404.', 'conex-seo-audit' );
			} elseif ( 200 === $code ) {
				$score   = 0;
				$message = __( 'Pages that do not exist answer 200 OK (soft 404): Google can index error pages.', 'conex-seo-audit' );
			} elseif ( $code >= 300 && $code < 400 ) {
				$score = 40;
				/* translators: 1: HTTP status code, 2: destination URL. */
				$message = sprintf( __( 'Pages that do not exist redirect (%1$d) to %2$s. Google treats mass redirects to the homepage as soft 404 errors.', 'conex-seo-audit' ), $code, $n['location'] );
			} else {
				$score = 50;
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'Pages that do not exist answer HTTP %d instead of 404.', 'conex-seo-audit' ), $code );
			}
			$this->add(
				'indexing',
				'not_found',
				array(
					'title'   => __( 'Error pages answer 404', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 3,
					'message' => $message,
					'fix'     => __( 'Return a real 404 status. Only redirect old URLs that have an equivalent page (check redirection plugins and “redirect 404 to home” options).', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['search'] ) && $this->net['search']['ok'] ) {
			$indexable = $this->net['search']['indexable'];
			$this->add(
				'indexing',
				'search_noindex',
				array(
					'title'   => __( 'Internal search results not indexed', 'conex-seo-audit' ),
					'score'   => $indexable ? 50 : 100,
					'weight'  => 2,
					'message' => $indexable ? __( 'Your internal search result pages can be indexed. They are thin content and waste crawl budget.', 'conex-seo-audit' ) : __( 'Internal search result pages are excluded from indexing.', 'conex-seo-audit' ),
					'fix'     => __( 'Add noindex to search results (WordPress does it by default; check your theme or SEO plugin settings).', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['attachment'] ) && $this->net['attachment']['ok'] ) {
			$indexable = $this->net['attachment']['indexable'];
			$this->add(
				'indexing',
				'attachment_pages',
				array(
					'title'   => __( 'Attachment pages', 'conex-seo-audit' ),
					'score'   => $indexable ? 50 : 100,
					'weight'  => 2,
					'message' => $indexable ? __( 'Attachment pages can be indexed: every image has its own almost empty page.', 'conex-seo-audit' ) : __( 'Attachment pages are not indexable (they redirect, are disabled or have noindex).', 'conex-seo-audit' ),
					'fix'     => __( 'Redirect attachment pages to the file or parent post with your SEO plugin (WordPress 6.4+ disables them on new sites).', 'conex-seo-audit' ),
					'details' => $indexable ? array( self::row( $this->f['attachment_pages']['sample'] ) ) : array(),
				)
			);
		}

		$tags = isset( $this->f['thin_tags'] ) ? $this->f['thin_tags'] : array( 'thin' => 0 );
		if ( ! empty( $tags['thin'] ) && ! empty( $this->net['tag'] ) && $this->net['tag']['ok'] ) {
			$indexable = $this->net['tag']['indexable'];
			$this->add(
				'indexing',
				'thin_tags',
				array(
					'title'   => __( 'Thin tag archives', 'conex-seo-audit' ),
					'score'   => $indexable ? self::pct( $tags['total'] - $tags['thin'], $tags['total'] ) : 100,
					'weight'  => 1,
					'cap'     => true,
					'message' => $indexable
						/* translators: 1: thin tags, 2: total tags. */
						? sprintf( _n( '%1$d of %2$d tags has one post or none, and its archive is indexable.', '%1$d of %2$d tags have one post or none, and their archives are indexable.', $tags['thin'], 'conex-seo-audit' ), $tags['thin'], $tags['total'] )
						: __( 'Tag archives with little content are not indexed.', 'conex-seo-audit' ),
					'fix'     => __( 'Merge or delete tags used once, or set tag archives to noindex in your SEO plugin.', 'conex-seo-audit' ),
					'fix_url' => admin_url( 'edit-tags.php?taxonomy=post_tag' ),
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Content and on-page                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Titles, descriptions, headings and content.
	 */
	private function content() {
		$pages = $this->indexable;
		$total = count( $pages );
		if ( 0 === $total ) {
			$this->add(
				'content',
				'no_pages',
				array(
					'title'   => __( 'Crawled pages', 'conex-seo-audit' ),
					'status'  => 'na',
					'message' => __( 'No indexable HTML page could be analyzed.', 'conex-seo-audit' ),
				)
			);
			return;
		}

		$no_title     = array();
		$title_length = array();
		$titles       = array();
		$no_desc      = array();
		$desc_length  = array();
		$descs        = array();
		$no_h1        = array();
		$multi_h1     = array();
		$dupe_tags    = array();
		$thin         = array();
		$bad_urls     = array();
		$words_sum    = 0;
		$words_n      = 0;

		foreach ( $pages as $page ) {
			$title = null === $page['title'] ? '' : $page['title'];
			if ( '' === $title ) {
				$no_title[] = self::page_row( $page );
			} else {
				$len = isset( $page['title_len'] ) ? (int) $page['title_len'] : self::len( $title );
				if ( $len < 30 || $len > 65 ) {
					/* translators: %d: number of characters. */
					$title_length[] = self::page_row( $page, sprintf( _n( '%d character', '%d characters', $len, 'conex-seo-audit' ), $len ) );
				}
				$titles[ ! empty( $page['title_hash'] ) ? $page['title_hash'] : strtolower( $title ) ][] = $page;
			}

			$desc = null === $page['desc'] ? '' : $page['desc'];
			if ( '' === $desc ) {
				$no_desc[] = self::page_row( $page );
			} else {
				$len = isset( $page['desc_len'] ) ? (int) $page['desc_len'] : self::len( $desc );
				if ( $len < 70 || $len > 160 ) {
					/* translators: %d: number of characters. */
					$desc_length[] = self::page_row( $page, sprintf( _n( '%d character', '%d characters', $len, 'conex-seo-audit' ), $len ) );
				}
				$descs[ ! empty( $page['desc_hash'] ) ? $page['desc_hash'] : strtolower( $desc ) ][] = $page;
			}

			if ( 0 === (int) $page['h1'] ) {
				$no_h1[] = self::page_row( $page );
			} elseif ( $page['h1'] > 1 ) {
				/* translators: %d: number of H1 headings. */
				$multi_h1[] = self::page_row( $page, sprintf( __( '%d H1 headings', 'conex-seo-audit' ), $page['h1'] ) );
			}

			$dupes = array();
			if ( $page['title_count'] > 1 ) {
				/* translators: %d: number of tags. */
				$dupes[] = sprintf( __( '%d title tags', 'conex-seo-audit' ), $page['title_count'] );
			}
			if ( $page['desc_count'] > 1 ) {
				/* translators: %d: number of tags. */
				$dupes[] = sprintf( __( '%d meta descriptions', 'conex-seo-audit' ), $page['desc_count'] );
			}
			if ( $page['canon_count'] > 1 ) {
				/* translators: %d: number of tags. */
				$dupes[] = sprintf( __( '%d canonical tags', 'conex-seo-audit' ), $page['canon_count'] );
			}
			if ( $dupes ) {
				$dupe_tags[] = self::page_row( $page, self::join( $dupes ) );
			}

			if ( ! in_array( $page['type'], array( 'archive', 'home' ), true ) ) {
				$words_sum += (int) $page['words'];
				++$words_n;
				if ( $page['words'] < 150 ) {
					/* translators: %d: number of words. */
					$thin[] = self::page_row( $page, sprintf( _n( '%d word', '%d words', $page['words'], 'conex-seo-audit' ), $page['words'] ) );
				}
			}

			$path    = (string) wp_parse_url( $page['url'], PHP_URL_PATH );
			$query   = (string) wp_parse_url( $page['url'], PHP_URL_QUERY );
			$reasons = array();
			if ( self::len( rawurldecode( $path ) ) > 100 ) {
				$reasons[] = __( 'very long', 'conex-seo-audit' );
			}
			if ( preg_match( '/[A-Z]/', $path ) ) {
				$reasons[] = __( 'uppercase letters', 'conex-seo-audit' );
			}
			if ( false !== strpos( $path, '_' ) ) {
				$reasons[] = __( 'underscores', 'conex-seo-audit' );
			}
			if ( preg_match( '/(^|&)(p|page_id|cat|product|post_type)=/', $query ) ) {
				$reasons[] = __( 'ID parameters', 'conex-seo-audit' );
			}
			if ( $reasons ) {
				$bad_urls[] = self::page_row( $page, self::join( $reasons ) );
			}
		}

		$this->add(
			'content',
			'titles_missing',
			array(
				'title'   => __( 'Title tags present', 'conex-seo-audit' ),
				'score'   => self::pct( $total - count( $no_title ), $total ),
				'weight'  => 5,
				'message' => $no_title
					/* translators: 1: pages without title, 2: pages analyzed. */
					? sprintf( _n( '%1$d of %2$d pages has no title tag.', '%1$d of %2$d pages have no title tag.', count( $no_title ), 'conex-seo-audit' ), count( $no_title ), $total )
					/* translators: %d: pages analyzed. */
					: sprintf( __( 'All pages analyzed have a title tag (%d).', 'conex-seo-audit' ), $total ),
				'fix'     => __( 'The title is the blue link in Google. Write a unique title for each page in your SEO plugin.', 'conex-seo-audit' ),
				'details' => $no_title,
			)
		);

		$with_title = $total - count( $no_title );
		if ( $with_title > 0 ) {
			$this->add(
				'content',
				'titles_length',
				array(
					'title'   => __( 'Title length', 'conex-seo-audit' ),
					'score'   => self::pct( $with_title - count( $title_length ), $with_title ),
					'weight'  => 2,
					'cap'     => true,
					'message' => $title_length
						/* translators: 1: pages, 2: pages analyzed. */
						? sprintf( _n( '%1$d of %2$d titles is shorter than 30 or longer than 65 characters.', '%1$d of %2$d titles are shorter than 30 or longer than 65 characters.', count( $title_length ), 'conex-seo-audit' ), count( $title_length ), $with_title )
						: __( 'Every title is between 30 and 65 characters.', 'conex-seo-audit' ),
					'fix'     => __( 'Aim for 30–65 characters: long titles are cut in results and very short ones waste space for keywords.', 'conex-seo-audit' ),
					'details' => $title_length,
				)
			);

			$dupes = $this->duplicates( $titles );
			$this->add(
				'content',
				'titles_duplicate',
				array(
					'title'   => __( 'Unique titles', 'conex-seo-audit' ),
					'score'   => self::pct( $with_title - count( $dupes ), $with_title ),
					'weight'  => 3,
					'message' => $dupes
						/* translators: %d: number of pages. */
						? sprintf( __( '%d pages share their title with another page.', 'conex-seo-audit' ), count( $dupes ) )
						: __( 'No duplicated titles were found.', 'conex-seo-audit' ),
					'fix'     => __( 'Each page should have its own title so Google knows which page to show for each search.', 'conex-seo-audit' ),
					'details' => $dupes,
				)
			);
		}

		$this->add(
			'content',
			'desc_missing',
			array(
				'title'   => __( 'Meta descriptions present', 'conex-seo-audit' ),
				'score'   => self::pct( $total - count( $no_desc ), $total ),
				'weight'  => 3,
				'message' => $no_desc
					/* translators: 1: pages without description, 2: pages analyzed. */
					? sprintf( _n( '%1$d of %2$d pages has no meta description. Google will improvise a snippet.', '%1$d of %2$d pages have no meta description. Google will improvise a snippet.', count( $no_desc ), 'conex-seo-audit' ), count( $no_desc ), $total )
					/* translators: %d: pages analyzed. */
					: sprintf( __( 'All pages analyzed have a meta description (%d).', 'conex-seo-audit' ), $total ),
				'fix'     => __( 'Write a persuasive description (70–160 characters) for each page in your SEO plugin: it is your ad in search results.', 'conex-seo-audit' ),
				'details' => $no_desc,
			)
		);

		$with_desc = $total - count( $no_desc );
		if ( $with_desc > 0 ) {
			$this->add(
				'content',
				'desc_length',
				array(
					'title'   => __( 'Meta description length', 'conex-seo-audit' ),
					'score'   => self::pct( $with_desc - count( $desc_length ), $with_desc ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $desc_length
						/* translators: 1: pages, 2: pages analyzed. */
						? sprintf( _n( '%1$d of %2$d descriptions is shorter than 70 or longer than 160 characters.', '%1$d of %2$d descriptions are shorter than 70 or longer than 160 characters.', count( $desc_length ), 'conex-seo-audit' ), count( $desc_length ), $with_desc )
						: __( 'Every description is between 70 and 160 characters.', 'conex-seo-audit' ),
					'fix'     => __( 'Keep descriptions between 70 and 160 characters so they are not cut on mobile.', 'conex-seo-audit' ),
					'details' => $desc_length,
				)
			);

			$dupes = $this->duplicates( $descs );
			$this->add(
				'content',
				'desc_duplicate',
				array(
					'title'   => __( 'Unique meta descriptions', 'conex-seo-audit' ),
					'score'   => self::pct( $with_desc - count( $dupes ), $with_desc ),
					'weight'  => 2,
					'message' => $dupes
						/* translators: %d: number of pages. */
						? sprintf( __( '%d pages share their meta description with another page.', 'conex-seo-audit' ), count( $dupes ) )
						: __( 'No duplicated descriptions were found.', 'conex-seo-audit' ),
					'fix'     => __( 'Write a different description for each page.', 'conex-seo-audit' ),
					'details' => $dupes,
				)
			);
		}

		$this->add(
			'content',
			'h1_missing',
			array(
				'title'   => __( 'Main heading (H1)', 'conex-seo-audit' ),
				'score'   => self::pct( $total - count( $no_h1 ), $total ),
				'weight'  => 3,
				'message' => $no_h1
					/* translators: 1: pages without H1, 2: pages analyzed. */
					? sprintf( _n( '%1$d of %2$d pages has no H1 heading.', '%1$d of %2$d pages have no H1 heading.', count( $no_h1 ), 'conex-seo-audit' ), count( $no_h1 ), $total )
					: __( 'Every page has an H1 heading.', 'conex-seo-audit' ),
				'fix'     => __( 'Each page needs one visible H1 that says what it is about (in page builders, set the main title as “H1”).', 'conex-seo-audit' ),
				'details' => $no_h1,
			)
		);

		$this->add(
			'content',
			'h1_multiple',
			array(
				'title'   => __( 'Single H1 per page', 'conex-seo-audit' ),
				'score'   => self::pct( $total - count( $multi_h1 ), $total ),
				'weight'  => 1,
				'cap'     => true,
				'message' => $multi_h1
					/* translators: %d: number of pages. */
					? sprintf( _n( '%d page has more than one H1. Google tolerates it, but one clear H1 per page is the recommended practice.', '%d pages have more than one H1. Google tolerates it, but one clear H1 per page is the recommended practice.', count( $multi_h1 ), 'conex-seo-audit' ), count( $multi_h1 ) )
					: __( 'No page has more than one H1.', 'conex-seo-audit' ),
				'fix'     => __( 'Keep one H1 and turn the rest into H2 or H3.', 'conex-seo-audit' ),
				'details' => $multi_h1,
			)
		);

		$this->add(
			'content',
			'duplicate_tags',
			array(
				'title'   => __( 'Duplicated SEO tags', 'conex-seo-audit' ),
				'score'   => self::pct( $total - count( $dupe_tags ), $total ),
				'weight'  => 2,
				'message' => $dupe_tags
					/* translators: %d: number of pages. */
					? sprintf( _n( '%d page prints the title, description or canonical tag more than once.', '%d pages print the title, description or canonical tag more than once.', count( $dupe_tags ), 'conex-seo-audit' ), count( $dupe_tags ) )
					: __( 'No page repeats its title, description or canonical tags.', 'conex-seo-audit' ),
				'fix'     => __( 'This usually happens when two SEO plugins, or the theme and a plugin, print the same tags. Keep only one source.', 'conex-seo-audit' ),
				'details' => $dupe_tags,
			)
		);

		if ( $words_n > 0 ) {
			$avg = (int) round( $words_sum / $words_n );
			$this->add(
				'content',
				'thin_content',
				array(
					'title'   => __( 'Content depth', 'conex-seo-audit' ),
					'score'   => self::pct( $words_n - count( $thin ), $words_n ),
					'weight'  => 2,
					'cap'     => true,
					'message' => $thin
						/* translators: 1: thin pages, 2: pages analyzed, 3: average words. */
						? sprintf( _n( '%1$d of %2$d pages has fewer than 150 words in its main content (average: %3$d words).', '%1$d of %2$d pages have fewer than 150 words in their main content (average: %3$d words).', count( $thin ), 'conex-seo-audit' ), count( $thin ), $words_n, $avg )
						/* translators: %d: average words. */
						: sprintf( __( 'Every page has at least 150 words of main content (average: %d words).', 'conex-seo-audit' ), $avg ),
					'fix'     => __( 'Pages with little text rarely rank. Expand them with useful information, FAQs or details, or merge similar pages.', 'conex-seo-audit' ),
					'details' => $thin,
				)
			);
		}

		if ( $bad_urls || $total ) {
			$this->add(
				'content',
				'url_structure',
				array(
					'title'   => __( 'Friendly URLs', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $bad_urls ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $bad_urls
						/* translators: %d: number of URLs. */
						? sprintf( _n( '%d URL is very long or uses uppercase letters, underscores or ID parameters.', '%d URLs are very long or use uppercase letters, underscores or ID parameters.', count( $bad_urls ), 'conex-seo-audit' ), count( $bad_urls ) )
						: __( 'URLs are short, lowercase and readable.', 'conex-seo-audit' ),
					'fix'     => __( 'Use short lowercase slugs with hyphens. If you change an existing URL, add a 301 redirect.', 'conex-seo-audit' ),
					'details' => $bad_urls,
				)
			);
		}

		if ( $this->home ) {
			$lang = $this->home['lang'];
			$this->add(
				'content',
				'lang_attr',
				array(
					'title'   => __( 'Page language declared', 'conex-seo-audit' ),
					'score'   => '' !== $lang ? 100 : 40,
					'weight'  => 1,
					/* translators: %s: language code. */
					'message' => '' !== $lang ? sprintf( __( 'The page declares its language: lang="%s".', 'conex-seo-audit' ), $lang ) : __( 'The <html> tag has no lang attribute.', 'conex-seo-audit' ),
					'fix'     => __( 'Your theme should print language_attributes() in the <html> tag.', 'conex-seo-audit' ),
				)
			);
			$viewport = '' !== $this->home['viewport'];
			$this->add(
				'content',
				'viewport',
				array(
					'title'   => __( 'Mobile viewport', 'conex-seo-audit' ),
					'score'   => $viewport ? 100 : 0,
					'weight'  => 4,
					'message' => $viewport ? __( 'The page is ready for mobile (viewport meta tag present).', 'conex-seo-audit' ) : __( 'There is no viewport meta tag: on phones the page is shown as a shrunken desktop page. Google indexes the mobile version first.', 'conex-seo-audit' ),
					'fix'     => __( 'Use a responsive theme that includes <meta name="viewport" content="width=device-width, initial-scale=1">.', 'conex-seo-audit' ),
				)
			);
		}

		$outdated = isset( $this->f['outdated'] ) ? $this->f['outdated'] : array( 'count' => 0 );
		if ( ! empty( $outdated['count'] ) ) {
			$details = array();
			foreach ( $outdated['items'] as $item ) {
				$details[] = self::row( $item['url'], wp_date( get_option( 'date_format' ), $item['modified'] ), $item['id'], $item['title'] );
			}
			$this->add(
				'content',
				'outdated',
				array(
					'title'   => __( 'Content freshness', 'conex-seo-audit' ),
					'status'  => 'info',
					/* translators: %d: number of posts. */
					'message' => sprintf( _n( '%d post has not been updated in more than two years. Review whether it is still accurate.', '%d posts have not been updated in more than two years. Review whether they are still accurate.', $outdated['count'], 'conex-seo-audit' ), $outdated['count'] ),
					'details' => $details,
				)
			);
		}
	}

	/**
	 * Pages whose value is shared with another page.
	 *
	 * @param array $groups Value => pages.
	 * @return array Detail rows.
	 */
	private function duplicates( $groups ) {
		$rows = array();
		foreach ( $groups as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			foreach ( $group as $page ) {
				/* translators: %d: number of pages. */
				$rows[] = self::page_row( $page, sprintf( __( 'Shared by %d pages', 'conex-seo-audit' ), count( $group ) ) );
			}
		}
		return $rows;
	}

	/* ------------------------------------------------------------------ */
	/* Links                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Internal links.
	 */
	private function links() {
		$links  = isset( $this->s['links'] ) ? $this->s['links'] : array();
		$status = isset( $this->s['link_status'] ) ? $this->s['link_status'] : array();
		foreach ( $this->pages as $norm => $page ) {
			$status[ $norm ] = (int) $page['code'];
		}

		$broken    = array();
		$redirects = array();
		foreach ( $links as $target => $info ) {
			if ( ! isset( $status[ $target ] ) ) {
				continue;
			}
			$code = (int) $status[ $target ];
			/* translators: 1: HTTP status code, 2: number of pages, 3: example page. */
			$value = sprintf( _n( 'HTTP %1$d · linked from %2$d page, e.g. %3$s', 'HTTP %1$d · linked from %2$d pages, e.g. %3$s', $info['n'], 'conex-seo-audit' ), $code, $info['n'], $info['src'] );
			if ( $code >= 400 ) {
				$broken[] = self::row( $target, $value );
			} elseif ( $code >= 300 ) {
				$redirects[] = self::row( $target, $value );
			}
		}
		$checked = count( $status );
		if ( $checked > 0 ) {
			$n     = count( $broken );
			$score = 0 === $n ? 100 : ( $n <= 2 ? 70 : ( $n < 10 ? 45 : 20 ) );
			$this->add(
				'links',
				'broken_links',
				array(
					'title'   => __( 'Broken internal links', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 4,
					'message' => $n
						/* translators: %d: number of URLs. */
						? sprintf( _n( '%d internal URL linked from your pages is broken (4xx/5xx).', '%d internal URLs linked from your pages are broken (4xx/5xx).', $n, 'conex-seo-audit' ), $n )
						/* translators: %d: number of URLs. */
						: sprintf( __( 'No broken internal links. URLs checked: %d.', 'conex-seo-audit' ), $checked ),
					'fix'     => __( 'Update or remove the links, or redirect (301) the missing URL to its new address.', 'conex-seo-audit' ),
					'details' => $broken,
				)
			);

			$n     = count( $redirects );
			$score = 0 === $n ? 100 : ( $n <= 5 ? 75 : ( $n <= 20 ? 60 : 50 ) );
			$this->add(
				'links',
				'redirect_links',
				array(
					'title'   => __( 'Internal links pointing to redirects', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 1,
					'cap'     => true,
					'message' => $n
						/* translators: %d: number of URLs. */
						? sprintf( _n( '%d internal URL you link to redirects to another address.', '%d internal URLs you link to redirect to another address.', $n, 'conex-seo-audit' ), $n )
						: __( 'Internal links point directly to final URLs.', 'conex-seo-audit' ),
					'fix'     => __( 'Update the links to the final URL (often http:// links or old slugs) to save crawl budget and speed up navigation.', 'conex-seo-audit' ),
					'details' => $redirects,
				)
			);
		}

		$sm_urls = isset( $this->s['sm_urls'] ) ? $this->s['sm_urls'] : array();
		if ( 'sitemap' === $this->s['crawl_from'] && $sm_urls ) {
			$crawled_keys = array();
			foreach ( $this->pages as $page ) {
				$crawled_keys[ CXSEO_Html::key( $page['url'] ) ] = true;
			}
			$covered = 0;
			foreach ( $sm_urls as $key => $one ) {
				if ( isset( $crawled_keys[ $key ] ) ) {
					++$covered;
				}
			}
			$home_norm = CXSEO_Html::normalize( isset( $this->net['home']['final'] ) ? $this->net['home']['final'] : $this->s['home'] );
			if ( $covered >= count( $sm_urls ) && (int) $this->s['sm_total'] <= count( $sm_urls ) ) {
				$orphans = array();
				$checked = 0;
				foreach ( $this->indexable as $norm => $page ) {
					if ( empty( $page['sm'] ) || $norm === $home_norm ) {
						continue;
					}
					++$checked;
					if ( empty( $links[ $norm ]['n'] ) ) {
						$orphans[] = self::page_row( $page );
					}
				}
				if ( $checked ) {
					$this->add(
						'links',
						'orphan_pages',
						array(
							'title'   => __( 'Orphan pages', 'conex-seo-audit' ),
							'score'   => self::pct( $checked - count( $orphans ), $checked ),
							'weight'  => 2,
							'cap'     => true,
							'message' => $orphans
								/* translators: %d: number of pages. */
								? sprintf( _n( '%d page in the sitemap receives no link from any other crawled page.', '%d pages in the sitemap receive no link from any other crawled page.', count( $orphans ), 'conex-seo-audit' ), count( $orphans ) )
								: __( 'Every sitemap page receives at least one internal link.', 'conex-seo-audit' ),
							'fix'     => __( 'Link these pages from menus, related posts or other content: pages without links get little authority and are crawled less.', 'conex-seo-audit' ),
							'details' => $orphans,
						)
					);
				}
			} else {
				$this->add(
					'links',
					'orphan_pages',
					array(
						'title'   => __( 'Orphan pages', 'conex-seo-audit' ),
						'status'  => 'info',
						/* translators: 1: URLs in sitemap, 2: URLs crawled. */
						'message' => sprintf( __( 'The sitemap has %1$d URLs and %2$d were crawled. Increase the crawl limit in the settings below to detect pages without internal links.', 'conex-seo-audit' ), (int) $this->s['sm_total'], count( $this->pages ) ),
					)
				);
			}
		}

		$no_links = array();
		$checked  = 0;
		$empty    = array();
		$nofollow = array();
		foreach ( $this->indexable as $page ) {
			if ( in_array( $page['type'], array( 'post', 'page', 'product', 'single' ), true ) ) {
				++$checked;
				if ( 0 === (int) $page['links_body'] ) {
					$no_links[] = self::page_row( $page );
				}
			}
			if ( $page['empty_a'] > 0 ) {
				/* translators: 1: number of links, 2: example URL. */
				$empty[] = self::page_row( $page, sprintf( _n( '%1$d link, e.g. %2$s', '%1$d links, e.g. %2$s', $page['empty_a'], 'conex-seo-audit' ), $page['empty_a'], $page['empty_a_ex'] ) );
			}
			if ( $page['nofollow'] > 0 ) {
				/* translators: %d: number of links. */
				$nofollow[] = self::page_row( $page, sprintf( _n( '%d link', '%d links', $page['nofollow'], 'conex-seo-audit' ), $page['nofollow'] ) );
			}
		}
		if ( $checked ) {
			$this->add(
				'links',
				'content_links',
				array(
					'title'   => __( 'Internal links inside the content', 'conex-seo-audit' ),
					'score'   => self::pct( $checked - count( $no_links ), $checked ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $no_links
						/* translators: 1: pages, 2: pages analyzed. */
						? sprintf( _n( '%1$d of %2$d pages has no internal links in its main content (only in menus and footer).', '%1$d of %2$d pages have no internal links in their main content (only in menus and footer).', count( $no_links ), 'conex-seo-audit' ), count( $no_links ), $checked )
						: __( 'Every page links to other pages of the site from its content.', 'conex-seo-audit' ),
					'fix'     => __( 'Add contextual links to related pages, products or posts: they distribute authority and help Google discover content.', 'conex-seo-audit' ),
					'details' => $no_links,
				)
			);
		}
		$total = count( $this->indexable );
		if ( $total ) {
			$this->add(
				'links',
				'empty_anchors',
				array(
					'title'   => __( 'Links without text', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $empty ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $empty
						/* translators: %d: number of pages. */
						? sprintf( _n( '%d page contains links without text (for example icons or images without alt text).', '%d pages contain links without text (for example icons or images without alt text).', count( $empty ), 'conex-seo-audit' ), count( $empty ) )
						: __( 'Every link has descriptive text.', 'conex-seo-audit' ),
					'fix'     => __( 'Add text, an aria-label or image alt text to icon links (social networks, logo, cart) so Google and screen readers understand them.', 'conex-seo-audit' ),
					'details' => $empty,
				)
			);
			$this->add(
				'links',
				'nofollow_internal',
				array(
					'title'   => __( 'Internal links with nofollow', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $nofollow ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $nofollow
						/* translators: %d: number of pages. */
						? sprintf( _n( '%d page links to your own content with rel="nofollow".', '%d pages link to your own content with rel="nofollow".', count( $nofollow ), 'conex-seo-audit' ), count( $nofollow ) )
						: __( 'Internal links do not use nofollow.', 'conex-seo-audit' ),
					'fix'     => __( 'Remove nofollow from links to your own pages: it stops authority from flowing to them.', 'conex-seo-audit' ),
					'details' => $nofollow,
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Images                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Images.
	 */
	private function images() {
		$total   = 0;
		$no_alt  = 0;
		$no_dims = 0;
		$alt_rows = array();
		foreach ( $this->html as $page ) {
			$total   += (int) $page['img'];
			$no_alt  += (int) $page['img_no_alt'];
			$no_dims += (int) $page['img_no_dims'];
			if ( $page['img_no_alt'] > 0 ) {
				/* translators: 1: number of images, 2: example image URL. */
				$alt_rows[] = self::page_row( $page, sprintf( _n( '%1$d image, e.g. %2$s', '%1$d images, e.g. %2$s', $page['img_no_alt'], 'conex-seo-audit' ), $page['img_no_alt'], $page['img_alt_ex'] ) );
			}
		}
		if ( $total > 0 ) {
			$this->add(
				'images',
				'img_alt_html',
				array(
					'title'   => __( 'Images with alt attribute', 'conex-seo-audit' ),
					'score'   => self::pct( $total - $no_alt, $total ),
					'weight'  => 2,
					'message' => $no_alt
						/* translators: 1: images without alt, 2: total images. */
						? sprintf( _n( '%1$d of %2$d images on the crawled pages has no alt attribute at all.', '%1$d of %2$d images on the crawled pages have no alt attribute at all.', $no_alt, 'conex-seo-audit' ), $no_alt, $total )
						/* translators: %d: total images. */
						: sprintf( __( 'All images on the crawled pages have an alt attribute (%d).', 'conex-seo-audit' ), $total ),
					'fix'     => __( 'Add alternative text to images (Media Library or the image block). Google Images and screen readers depend on it.', 'conex-seo-audit' ),
					'details' => $alt_rows,
				)
			);
			$this->add(
				'images',
				'img_dims',
				array(
					'title'   => __( 'Image dimensions (layout stability)', 'conex-seo-audit' ),
					'score'   => self::pct( $total - $no_dims, $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $no_dims
						/* translators: 1: images, 2: total images. */
						? sprintf( _n( '%1$d of %2$d images has no width and height attributes, which can cause layout shifts (CLS).', '%1$d of %2$d images have no width and height attributes, which can cause layout shifts (CLS).', $no_dims, 'conex-seo-audit' ), $no_dims, $total )
						: __( 'Images declare their width and height.', 'conex-seo-audit' ),
					'fix'     => __( 'Insert images with WordPress blocks or functions, which add width and height automatically.', 'conex-seo-audit' ),
				)
			);
		}

		$media = isset( $this->f['media'] ) ? $this->f['media'] : null;
		if ( $media && $media['scanned'] > 0 ) {
			$details = array();
			foreach ( $media['no_alt_items'] as $item ) {
				$details[] = self::row( $item['url'], '', $item['id'], $item['title'] );
			}
			$message = $media['no_alt']
				/* translators: 1: images without alt text, 2: images analyzed. */
				? sprintf( _n( '%1$d of %2$d images in the media library has no alternative text.', '%1$d of %2$d images in the media library have no alternative text.', $media['no_alt'], 'conex-seo-audit' ), $media['no_alt'], $media['scanned'] )
				/* translators: %d: images analyzed. */
				: sprintf( __( 'All images in the media library have alternative text (%d).', 'conex-seo-audit' ), $media['scanned'] );
			if ( $media['total'] > $media['scanned'] ) {
				/* translators: %d: number of images. */
				$message .= ' ' . sprintf( __( '(Latest %d images analyzed.)', 'conex-seo-audit' ), $media['scanned'] );
			}
			$this->add(
				'images',
				'media_alt',
				array(
					'title'     => __( 'Alternative text in the media library', 'conex-seo-audit' ),
					'score'     => self::pct( $media['scanned'] - $media['no_alt'], $media['scanned'] ),
					'weight'    => 2,
					'message'   => $message,
					'fix'       => __( 'Describe each image in Media → Library → “Alternative text”. Themes and WooCommerce use that text automatically.', 'conex-seo-audit' ),
					'fix_url'   => admin_url( 'upload.php?mode=list' ),
					'fix_label' => __( 'Open Media Library', 'conex-seo-audit' ),
					'details'   => $details,
				)
			);

			$details = array();
			foreach ( $media['large_items'] as $item ) {
				$details[] = self::row( $item['url'], size_format( $item['size'], 1 ), $item['id'], $item['title'] );
			}
			$this->add(
				'images',
				'media_large',
				array(
					'title'   => __( 'Oversized original files', 'conex-seo-audit' ),
					'score'   => $media['large'] ? max( 50, 100 - $media['large'] ) : 100,
					'weight'  => 1,
					'cap'     => true,
					'message' => $media['large']
						/* translators: %d: number of images. */
						? sprintf( _n( '%d uploaded image weighs more than 1 MB.', '%d uploaded images weigh more than 1 MB.', $media['large'], 'conex-seo-audit' ), $media['large'] )
						: __( 'No uploaded image weighs more than 1 MB.', 'conex-seo-audit' ),
					'fix'     => __( 'Compress images before uploading them (or use an optimization plugin): some themes show the original file.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);
		}

		$images = isset( $this->net['images'] ) ? $this->net['images'] : array();
		$served = array();
		foreach ( $images as $img ) {
			if ( $img['ok'] && 200 === (int) $img['code'] && 0 === strpos( $img['type'], 'image/' ) && false === strpos( $img['type'], 'svg' ) ) {
				$served[] = $img;
			}
		}
		if ( $served ) {
			$modern  = 0;
			$details = array();
			foreach ( $served as $img ) {
				$is_modern = false !== strpos( $img['type'], 'webp' ) || false !== strpos( $img['type'], 'avif' );
				$modern   += $is_modern ? 1 : 0;
				$details[] = self::row( $img['url'], $img['type'] );
			}
			$pct = self::pct( $modern, count( $served ) );
			$this->add(
				'images',
				'img_formats',
				array(
					'title'   => __( 'Modern image formats (WebP/AVIF)', 'conex-seo-audit' ),
					'score'   => $modern ? max( 50, $pct ) : 30,
					'weight'  => 2,
					/* translators: 1: modern images, 2: images tested. */
					'message' => sprintf( _n( '%1$d of %2$d homepage images is delivered as WebP or AVIF to browsers that support it.', '%1$d of %2$d homepage images are delivered as WebP or AVIF to browsers that support them.', $modern, 'conex-seo-audit' ), $modern, count( $served ) ),
					'fix'     => __( 'Enable WebP/AVIF conversion in your optimization or cache plugin (for example LiteSpeed Cache, Converter for Media or EWWW). They weigh 25–50% less.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);

			$heavy   = array();
			$measured = 0;
			foreach ( $served as $img ) {
				if ( null === $img['bytes'] ) {
					continue;
				}
				++$measured;
				if ( $img['bytes'] > 300 * 1024 ) {
					$heavy[] = self::row( $img['url'], size_format( $img['bytes'], 1 ) );
				}
			}
			if ( $measured ) {
				$this->add(
					'images',
					'img_weight',
					array(
						'title'   => __( 'Image weight', 'conex-seo-audit' ),
						'score'   => $heavy ? max( 30, self::pct( $measured - count( $heavy ), $measured ) ) : 100,
						'weight'  => 2,
						'message' => $heavy
							/* translators: 1: heavy images, 2: images measured. */
							? sprintf( _n( '%1$d of %2$d homepage images weighs more than 300 KB.', '%1$d of %2$d homepage images weigh more than 300 KB.', count( $heavy ), 'conex-seo-audit' ), count( $heavy ), $measured )
							/* translators: %d: images measured. */
							: sprintf( __( 'All homepage images measured weigh less than 300 KB (%d).', 'conex-seo-audit' ), $measured ),
						'fix'     => __( 'Resize images to the size they are displayed at and compress them. Heavy images are the main cause of a slow LCP.', 'conex-seo-audit' ),
						'details' => $heavy,
					)
				);
			}
		}

		if ( $this->home && $this->home['img_total'] > 0 ) {
			$many = $this->home['img_total'] > 4;
			$lazy = $this->home['img_lazy'] > 0;
			$this->add(
				'images',
				'img_lazy',
				array(
					'title'   => __( 'Lazy loading of images', 'conex-seo-audit' ),
					'score'   => ( ! $many || $lazy ) ? 100 : 40,
					'weight'  => 1,
					'message' => $lazy
						/* translators: 1: lazy images, 2: total images. */
						? sprintf( _n( '%1$d of %2$d homepage images loads only when it is about to appear on screen.', '%1$d of %2$d homepage images load only when they are about to appear on screen.', $this->home['img_lazy'], 'conex-seo-audit' ), $this->home['img_lazy'], $this->home['img_total'] )
						: ( $many ? __( 'No homepage image uses lazy loading: every image is downloaded on arrival.', 'conex-seo-audit' ) : __( 'The homepage has few images; lazy loading is not needed.', 'conex-seo-audit' ) ),
					'fix'     => __( 'WordPress adds loading="lazy" automatically; check that your theme or optimization plugin is not disabling it.', 'conex-seo-audit' ),
				)
			);
		}

		$thumbs = isset( $this->f['no_thumb'] ) ? $this->f['no_thumb'] : null;
		if ( $thumbs && $thumbs['total'] > 0 ) {
			$details = array();
			foreach ( $thumbs['items'] as $item ) {
				$details[] = self::row( $item['url'], '', $item['id'], $item['title'] );
			}
			$this->add(
				'images',
				'featured',
				array(
					'title'   => __( 'Featured images on posts', 'conex-seo-audit' ),
					'score'   => self::pct( $thumbs['total'] - $thumbs['count'], $thumbs['total'] ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $thumbs['count']
						/* translators: 1: posts without image, 2: total posts. */
						? sprintf( _n( '%1$d of %2$d posts has no featured image (used by Google Discover and when sharing on social networks).', '%1$d of %2$d posts have no featured image (used by Google Discover and when sharing on social networks).', $thumbs['count'], 'conex-seo-audit' ), $thumbs['count'], $thumbs['total'] )
						: __( 'Every post has a featured image.', 'conex-seo-audit' ),
					'fix'     => __( 'Add a featured image of at least 1200 px wide to each post.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Performance                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Speed indicators.
	 */
	private function performance() {
		$home = isset( $this->net['home'] ) ? $this->net['home'] : null;
		if ( $home && $home['ok'] && 200 === (int) $home['code'] ) {
			$ttfb  = (int) round( self::median( $home['times'] ) );
			$score = $ttfb <= 800 ? 100 : ( $ttfb <= 1800 ? 60 : 20 );
			$this->add(
				'performance',
				'ttfb',
				array(
					'title'   => __( 'Server response time (homepage)', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 4,
					/* translators: %s: time. */
					'message' => sprintf( __( 'The homepage was delivered in %s (median of 3 requests made from your own server). Google considers up to 800 ms good.', 'conex-seo-audit' ), self::ms( $ttfb ) ),
					'fix'     => __( 'Enable page cache, use a recent PHP version and reduce heavy plugins. If it stays slow, your hosting plan is probably saturated.', 'conex-seo-audit' ),
				)
			);

			$cache = $this->detect_cache();
			if ( '' !== $cache ) {
				$score = 100;
				/* translators: %s: cache system. */
				$message = sprintf( __( 'Page cache is working (%s).', 'conex-seo-audit' ), $cache );
			} elseif ( ! empty( $this->f['cache_plugins'] ) ) {
				$score = 70;
				/* translators: %s: plugin names. */
				$message = sprintf( __( 'A cache plugin is active (%s) but no cache hit was detected. If you have just cleared the cache, run the analysis again.', 'conex-seo-audit' ), self::join( $this->f['cache_plugins'] ) );
			} else {
				$score   = 40;
				$message = __( 'No page cache was detected: WordPress builds every page from scratch on each visit.', 'conex-seo-audit' );
			}
			$this->add(
				'performance',
				'page_cache',
				array(
					'title'   => __( 'Page cache', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 3,
					'message' => $message,
					'fix'     => __( 'Install a cache plugin compatible with your server (LiteSpeed Cache on LiteSpeed hosting, or WP Super Cache, W3 Total Cache, WP Rocket).', 'conex-seo-audit' ),
				)
			);

			$encoding = isset( $home['headers']['content-encoding'] ) ? strtolower( $home['headers']['content-encoding'] ) : '';
			$this->add(
				'performance',
				'compression',
				array(
					'title'   => __( 'Compression (GZIP/Brotli)', 'conex-seo-audit' ),
					'score'   => '' !== $encoding ? 100 : 30,
					'weight'  => 2,
					/* translators: %s: compression method. */
					'message' => '' !== $encoding ? sprintf( __( 'The HTML is compressed with %s.', 'conex-seo-audit' ), $encoding ) : __( 'The HTML is sent without compression: it weighs 3 to 5 times more than necessary.', 'conex-seo-audit' ),
					'fix'     => __( 'Enable GZIP or Brotli in your hosting panel or cache plugin.', 'conex-seo-audit' ),
				)
			);
		}

		$times = array();
		$slow  = array();
		foreach ( $this->html as $page ) {
			if ( 200 === (int) $page['code'] && $page['ms'] > 0 ) {
				$times[] = (int) $page['ms'];
				if ( $page['ms'] > 1800 ) {
					$slow[] = self::page_row( $page, self::ms( $page['ms'] ) );
				}
			}
		}
		if ( count( $times ) > 1 ) {
			$median = (int) round( self::median( $times ) );
			$this->add(
				'performance',
				'avg_response',
				array(
					'title'   => __( 'Response time of the crawled pages', 'conex-seo-audit' ),
					'score'   => $median <= 800 ? 100 : ( $median <= 1800 ? 60 : 20 ),
					'weight'  => 3,
					'message' => $slow
						/* translators: 1: median time, 2: slow pages. */
						? sprintf( _n( 'Median response time: %1$s. %2$d page took more than 1.8 seconds.', 'Median response time: %1$s. %2$d pages took more than 1.8 seconds.', count( $slow ), 'conex-seo-audit' ), self::ms( $median ), count( $slow ) )
						/* translators: %s: median time. */
						: sprintf( __( 'Median response time: %s. No page took more than 1.8 seconds.', 'conex-seo-audit' ), self::ms( $median ) ),
					'fix'     => __( 'Slow pages usually lack cache (logged-in content, cart, filters) or run heavy queries. Review the plugins used on them.', 'conex-seo-audit' ),
					'details' => $slow,
				)
			);
		}

		if ( $this->home ) {
			$scripts = (int) $this->home['blocking_scripts'];
			$styles  = (int) $this->home['blocking_styles'];
			$penalty = max( 0, $scripts - 1 ) * 8 + max( 0, $styles - 4 ) * 4;
			$this->add(
				'performance',
				'render_blocking',
				array(
					'title'   => __( 'Render-blocking resources', 'conex-seo-audit' ),
					'score'   => max( 20, 100 - $penalty ),
					'weight'  => 2,
					/* translators: 1: number of scripts, 2: number of stylesheets. */
					'message' => sprintf( __( 'Resources that block the first paint in the homepage <head>: scripts: %1$d, stylesheets: %2$d.', 'conex-seo-audit' ), $scripts, $styles ),
					'fix'     => __( 'Defer JavaScript and combine or load non-critical CSS asynchronously with your optimization plugin.', 'conex-seo-audit' ),
				)
			);

			$nodes = (int) $this->home['dom_nodes'];
			$this->add(
				'performance',
				'dom_size',
				array(
					'title'   => __( 'Page complexity (DOM size)', 'conex-seo-audit' ),
					'score'   => $nodes <= 1500 ? 100 : ( $nodes <= 3000 ? 65 : 35 ),
					'weight'  => 1,
					/* translators: %s: number of elements. */
					'message' => sprintf( __( 'The homepage has %s HTML elements. Lighthouse recommends staying under 1,500.', 'conex-seo-audit' ), number_format_i18n( $nodes ) ),
					'fix'     => __( 'Simplify sections, sliders and nested page-builder blocks; avoid hidden duplicated menus.', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['asset'] ) && $this->net['asset']['ok'] && 200 === (int) $this->net['asset']['code'] ) {
			$headers = $this->net['asset']['headers'];
			$max_age = 0;
			if ( isset( $headers['cache-control'] ) && preg_match( '/(?:s-)?max-age=(\d+)/i', $headers['cache-control'], $m ) ) {
				$max_age = (int) $m[1];
			}
			if ( 0 === $max_age && isset( $headers['expires'] ) ) {
				$expires = strtotime( $headers['expires'] );
				$max_age = $expires ? max( 0, $expires - time() ) : 0;
			}
			$no_store = isset( $headers['cache-control'] ) && preg_match( '/no-store|no-cache/i', $headers['cache-control'] );
			$score    = ( ! $no_store && $max_age >= 7 * DAY_IN_SECONDS ) ? 100 : ( $max_age > 0 && ! $no_store ? 60 : 30 );
			$this->add(
				'performance',
				'asset_cache',
				array(
					'title'   => __( 'Browser cache for static files', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 1,
					'message' => $max_age > 0
						/* translators: %s: duration. */
						? sprintf( __( 'CSS and JavaScript files are cached by the browser for %s.', 'conex-seo-audit' ), human_time_diff( 0, $max_age ) )
						: __( 'CSS and JavaScript files do not tell the browser how long to keep them.', 'conex-seo-audit' ),
					'fix'     => __( 'Set long expiration headers (at least 7 days) for CSS, JS and images from your cache plugin or .htaccess.', 'conex-seo-audit' ),
					'details' => array( self::row( $this->net['asset']['url'], isset( $headers['cache-control'] ) ? $headers['cache-control'] : '' ) ),
				)
			);
		}

		if ( isset( $this->f['autoload_bytes'] ) ) {
			$bytes = (int) $this->f['autoload_bytes'];
			$this->add(
				'performance',
				'autoload',
				array(
					'title'   => __( 'Options loaded on every visit', 'conex-seo-audit' ),
					'score'   => $bytes <= 800 * 1024 ? 100 : ( $bytes <= 2 * 1024 * 1024 ? 55 : 25 ),
					'weight'  => 1,
					/* translators: %s: size. */
					'message' => sprintf( __( 'WordPress loads %s of autoloaded options on every request (Site Health recommends less than 800 KB).', 'conex-seo-audit' ), size_format( $bytes, 1 ) ),
					'fix'     => __( 'Remove leftovers from uninstalled plugins with a database cleaning tool, and make a backup first.', 'conex-seo-audit' ),
				)
			);
		}

		if ( isset( $this->f['object_cache'] ) ) {
			$this->add(
				'performance',
				'object_cache',
				array(
					'title'   => __( 'Persistent object cache', 'conex-seo-audit' ),
					'status'  => 'info',
					'message' => $this->f['object_cache'] ? __( 'A persistent object cache (Redis/Memcached) is active.', 'conex-seo-audit' ) : __( 'There is no persistent object cache. On large stores, Redis or Memcached speeds up uncached pages such as cart and account.', 'conex-seo-audit' ),
				)
			);
		}

		$this->add(
			'performance',
			'psi',
			array(
				'title'   => __( 'Core Web Vitals (Google PageSpeed Insights)', 'conex-seo-audit' ),
				'status'  => 'pending',
				'message' => __( 'Measure LCP, INP and CLS with real Chrome user data and a Lighthouse test. Use the “Measure with Google” button: it takes 20–60 seconds.', 'conex-seo-audit' ),
			)
		);
	}

	/**
	 * Cache system detected in the homepage responses.
	 *
	 * @return string
	 */
	private function detect_cache() {
		$home = $this->net['home'];
		if ( ! empty( $home['cache'] ) ) {
			return $home['cache'];
		}
		$responses   = isset( $this->net['home_repeat'] ) ? $this->net['home_repeat'] : array();
		$responses[] = $home['headers'];
		$map         = array(
			'x-litespeed-cache'   => 'LiteSpeed',
			'x-lsadc-cache'       => 'LiteSpeed',
			'x-qc-cache'          => 'QUIC.cloud',
			'cf-cache-status'     => 'Cloudflare',
			'x-sg-cache'          => 'SiteGround',
			'x-kinsta-cache'      => 'Kinsta',
			'x-hcdn-cache-status' => 'Hostinger CDN',
			'x-nitro-cache'       => 'NitroPack',
			'x-proxy-cache'       => 'Proxy',
			'x-cache-status'      => 'Proxy',
			'x-cache'             => 'Proxy/CDN',
		);
		foreach ( $responses as $headers ) {
			foreach ( $map as $header => $name ) {
				if ( isset( $headers[ $header ] ) && preg_match( '/\bhit\b/i', $headers[ $header ] ) ) {
					return $name;
				}
			}
			if ( ! empty( $headers['x-wpe-cached'] ) ) {
				return 'WP Engine';
			}
			if ( isset( $headers['age'] ) && (int) $headers['age'] > 0 ) {
				return __( 'HTTP cache (Age header)', 'conex-seo-audit' );
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Structured data and social                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Schema.org and Open Graph.
	 */
	private function schema() {
		if ( $this->home ) {
			$types = $this->home['schema_types'];
			if ( $types ) {
				$score = 100;
				/* translators: %s: schema types. */
				$message = sprintf( __( 'Structured data found on the homepage: %s.', 'conex-seo-audit' ), self::join( array_slice( $types, 0, 12 ) ) );
			} elseif ( $this->home['schema_errors'] > 0 ) {
				$score   = 30;
				$message = __( 'The homepage has JSON-LD blocks with syntax errors that Google cannot read.', 'conex-seo-audit' );
			} else {
				$score   = 40;
				$message = __( 'The homepage has no structured data.', 'conex-seo-audit' );
			}
			$this->add(
				'schema',
				'schema_home',
				array(
					'title'   => __( 'Structured data on the homepage', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 2,
					'message' => $message,
					'fix'     => __( 'Enable schema in your SEO plugin (WebSite plus Organization or LocalBusiness) and validate it with Google’s Rich Results Test.', 'conex-seo-audit' ),
				)
			);

			$org = $this->home['org'];
			foreach ( $this->html as $page ) {
				$org = $org || ! empty( $page['org'] );
			}
			$logo = $this->home['org_logo'];
			$this->add(
				'schema',
				'schema_identity',
				array(
					'title'   => __( 'Business or brand identity', 'conex-seo-audit' ),
					'score'   => $org ? ( $logo ? 100 : 70 ) : 45,
					'weight'  => 2,
					'message' => $org
						? ( $logo ? __( 'Organization/LocalBusiness markup with logo found: Google can link your brand, logo and profiles.', 'conex-seo-audit' ) : __( 'Organization markup found, but without a logo.', 'conex-seo-audit' ) )
						: __( 'No Organization, LocalBusiness or Person markup was found: Google does not know who is behind the site.', 'conex-seo-audit' ),
					'fix'     => __( 'In your SEO plugin, fill in the business name, logo, address, phone and social profiles (sameAs).', 'conex-seo-audit' ),
				)
			);

			$og      = $this->home['og'];
			$present = 0;
			foreach ( array( 'og:title', 'og:description', 'og:image' ) as $key ) {
				$present += isset( $og[ $key ] ) ? 1 : 0;
			}
			$this->add(
				'schema',
				'og_tags',
				array(
					'title'   => __( 'Open Graph (Facebook, WhatsApp, LinkedIn)', 'conex-seo-audit' ),
					'score'   => 3 === $present ? 100 : ( $present > 0 ? 60 : 20 ),
					'weight'  => 2,
					'message' => 3 === $present
						? __( 'The homepage has title, description and image for social previews.', 'conex-seo-audit' )
						/* translators: %d: number of tags found. */
						: sprintf( __( 'Basic Open Graph tags present: %d of 3 (og:title, og:description, og:image).', 'conex-seo-audit' ), $present ),
					'fix'     => __( 'Enable Open Graph in your SEO plugin and set a default image of 1200 × 630 px.', 'conex-seo-audit' ),
				)
			);

			$this->add(
				'schema',
				'twitter_card',
				array(
					'title'   => __( 'X (Twitter) card', 'conex-seo-audit' ),
					'score'   => '' !== $this->home['twitter'] ? 100 : 60,
					'weight'  => 1,
					'cap'     => true,
					/* translators: %s: card type. */
					'message' => '' !== $this->home['twitter'] ? sprintf( __( 'Card type: %s.', 'conex-seo-audit' ), $this->home['twitter'] ) : __( 'There is no twitter:card tag; links shared on X may show a small preview.', 'conex-seo-audit' ),
					'fix'     => __( 'Enable Twitter/X cards in your SEO plugin (“summary_large_image”).', 'conex-seo-audit' ),
				)
			);
		}

		$with_schema = array();
		$errors      = array();
		foreach ( $this->html as $page ) {
			if ( $page['schema_n'] > 0 ) {
				$with_schema[] = $page;
				if ( $page['schema_err'] > 0 ) {
					/* translators: %d: number of blocks. */
					$errors[] = self::page_row( $page, sprintf( _n( '%d invalid block', '%d invalid blocks', $page['schema_err'], 'conex-seo-audit' ), $page['schema_err'] ) );
				}
			}
		}
		if ( $with_schema ) {
			$total = count( $with_schema );
			$this->add(
				'schema',
				'schema_errors',
				array(
					'title'   => __( 'Structured data without syntax errors', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $errors ), $total ),
					'weight'  => 2,
					'message' => $errors
						/* translators: %d: number of pages. */
						? sprintf( _n( '%d page has JSON-LD that cannot be read (invalid JSON).', '%d pages have JSON-LD that cannot be read (invalid JSON).', count( $errors ), 'conex-seo-audit' ), count( $errors ) )
						: __( 'Every JSON-LD block found is valid JSON.', 'conex-seo-audit' ),
					'fix'     => __( 'Fix or remove the custom code that prints that markup, then validate with the Rich Results Test.', 'conex-seo-audit' ),
					'details' => $errors,
				)
			);
		}

		$posts       = array();
		$no_article  = array();
		$inner       = array();
		$no_crumbs   = array();
		$no_og_image = array();
		foreach ( $this->indexable as $page ) {
			if ( 'post' === $page['type'] ) {
				$posts[] = $page;
				if ( empty( $page['article'] ) ) {
					$no_article[] = self::page_row( $page );
				}
			}
			if ( in_array( $page['type'], array( 'post', 'page', 'product', 'single' ), true ) ) {
				$inner[] = $page;
				if ( empty( $page['breadcrumb'] ) ) {
					$no_crumbs[] = self::page_row( $page );
				}
			}
			if ( empty( $page['og_image'] ) ) {
				$no_og_image[] = self::page_row( $page );
			}
		}
		if ( $posts ) {
			$total = count( $posts );
			$this->add(
				'schema',
				'schema_articles',
				array(
					'title'   => __( 'Article markup on posts', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $no_article ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $no_article
						/* translators: 1: posts without markup, 2: posts. */
						? sprintf( _n( '%1$d of %2$d posts has no Article/BlogPosting markup.', '%1$d of %2$d posts have no Article/BlogPosting markup.', count( $no_article ), 'conex-seo-audit' ), count( $no_article ), $total )
						: __( 'Every post crawled has Article markup (author, dates, image).', 'conex-seo-audit' ),
					'fix'     => __( 'Your SEO plugin can add Article schema to every post automatically.', 'conex-seo-audit' ),
					'details' => $no_article,
				)
			);
		}
		if ( $inner ) {
			$total = count( $inner );
			$this->add(
				'schema',
				'breadcrumbs',
				array(
					'title'   => __( 'Breadcrumbs', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $no_crumbs ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $no_crumbs
						/* translators: 1: pages without breadcrumbs, 2: pages. */
						? sprintf( _n( '%1$d of %2$d inner pages has no BreadcrumbList markup.', '%1$d of %2$d inner pages have no BreadcrumbList markup.', count( $no_crumbs ), 'conex-seo-audit' ), count( $no_crumbs ), $total )
						: __( 'Inner pages have breadcrumb markup, which Google can show in results.', 'conex-seo-audit' ),
					'fix'     => __( 'Enable breadcrumbs in your SEO plugin or theme (WooCommerce adds them on product pages).', 'conex-seo-audit' ),
					'details' => $no_crumbs,
				)
			);
		}
		$total = count( $this->indexable );
		if ( $total ) {
			$this->add(
				'schema',
				'og_coverage',
				array(
					'title'   => __( 'Share image on every page', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $no_og_image ), $total ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $no_og_image
						/* translators: 1: pages, 2: pages analyzed. */
						? sprintf( _n( '%1$d of %2$d pages has no og:image: it is shared without a picture.', '%1$d of %2$d pages have no og:image: they are shared without a picture.', count( $no_og_image ), 'conex-seo-audit' ), count( $no_og_image ), $total )
						: __( 'Every page has an image for social networks.', 'conex-seo-audit' ),
					'fix'     => __( 'Set a default share image in your SEO plugin and a featured image on each page.', 'conex-seo-audit' ),
					'details' => $no_og_image,
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Security and trust                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Security indicators that affect SEO and trust.
	 */
	private function security() {
		$https = $this->s['https'] && 0 === stripos( (string) $this->f['siteurl'], 'https://' );
		$this->add(
			'security',
			'https',
			array(
				'title'     => __( 'HTTPS enabled', 'conex-seo-audit' ),
				'score'     => $https ? 100 : 0,
				'weight'    => 5,
				'ceiling'   => 69,
				'message'   => $https ? __( 'The site address uses HTTPS.', 'conex-seo-audit' ) : __( 'The site address does not use HTTPS. Browsers mark the site as “Not secure” and HTTPS is a Google ranking signal.', 'conex-seo-audit' ),
				'fix'       => __( 'Install an SSL certificate (free with Let’s Encrypt in most hosting panels) and change both addresses to https:// in Settings → General.', 'conex-seo-audit' ),
				'fix_url'   => admin_url( 'options-general.php' ),
				'fix_label' => __( 'Open General settings', 'conex-seo-audit' ),
			)
		);

		if ( $this->s['https'] && array_key_exists( 'ssl', $this->net ) ) {
			$ssl      = $this->net['ssl'];
			$home_err = isset( $this->net['home']['error'] ) ? $this->net['home']['error'] : '';
			$untrust  = '' !== $home_err && preg_match( '/ssl|certificate|tls/i', $home_err );
			$details  = array();
			if ( null === $ssl ) {
				$score   = null;
				$message = __( 'Your server cannot open TLS connections to read the certificate.', 'conex-seo-audit' );
			} elseif ( isset( $ssl['error'] ) ) {
				$score = 0;
				/* translators: %s: error message. */
				$message = sprintf( __( 'The certificate could not be read: %s', 'conex-seo-audit' ), $ssl['error'] );
			} elseif ( $untrust ) {
				$score = 0;
				/* translators: %s: error message. */
				$message = sprintf( __( 'The certificate is not trusted: %s', 'conex-seo-audit' ), $home_err );
			} else {
				$days  = (int) floor( ( $ssl['valid_to'] - time() ) / DAY_IN_SECONDS );
				$score = $days < 0 ? 0 : ( $days <= 3 ? 20 : ( $days <= 10 ? 60 : 100 ) );
				/* translators: 1: issuer, 2: expiry date, 3: days left. */
				$message   = sprintf( _n( 'Certificate issued by %1$s, valid until %2$s (%3$d day left).', 'Certificate issued by %1$s, valid until %2$s (%3$d days left).', max( 0, $days ), 'conex-seo-audit' ), '' !== $ssl['issuer'] ? $ssl['issuer'] : '—', wp_date( get_option( 'date_format' ), $ssl['valid_to'] ), max( 0, $days ) );
				$details[] = self::row( '', str_replace( 'DNS:', '', $ssl['names'] ), 0, __( 'Domains covered', 'conex-seo-audit' ) );
			}
			$this->add(
				'security',
				'ssl_cert',
				array(
					'title'   => __( 'SSL certificate', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 3,
					'message' => $message,
					'fix'     => __( 'Renew the certificate (or enable automatic renewal) from your hosting panel.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);
		}

		if ( $this->s['https'] ) {
			$mixed = array();
			foreach ( $this->html as $page ) {
				if ( $page['mixed'] > 0 ) {
					/* translators: 1: number of resources, 2: example URL. */
					$mixed[] = self::page_row( $page, sprintf( _n( '%1$d resource, e.g. %2$s', '%1$d resources, e.g. %2$s', $page['mixed'], 'conex-seo-audit' ), $page['mixed'], $page['mixed_ex'] ) );
				}
			}
			$total = count( $this->html );
			if ( $total ) {
				$this->add(
					'security',
					'mixed_content',
					array(
						'title'   => __( 'Mixed content', 'conex-seo-audit' ),
						'score'   => self::pct( $total - count( $mixed ), $total ),
						'weight'  => 2,
						'message' => $mixed
							/* translators: %d: number of pages. */
							? sprintf( _n( '%d page loads images, scripts or styles over http://. Browsers block them or remove the padlock.', '%d pages load images, scripts or styles over http://. Browsers block them or remove the padlock.', count( $mixed ), 'conex-seo-audit' ), count( $mixed ) )
							: __( 'Every resource is loaded over HTTPS.', 'conex-seo-audit' ),
						'fix'     => __( 'Replace http:// with https:// in the content and settings (a search-and-replace plugin does it in bulk; make a backup first).', 'conex-seo-audit' ),
						'details' => $mixed,
					)
				);
			}
		}

		$errors = array();
		foreach ( $this->html as $page ) {
			if ( $page['php_errors'] > 0 ) {
				/* translators: %d: number of errors. */
				$errors[] = self::page_row( $page, sprintf( _n( '%d error', '%d errors', $page['php_errors'], 'conex-seo-audit' ), $page['php_errors'] ) );
			}
		}
		if ( $errors ) {
			$score = 0;
			/* translators: %d: number of pages. */
			$message = sprintf( _n( 'PHP error messages are visible on %d page. Search engines index them and they reveal server paths.', 'PHP error messages are visible on %d pages. Search engines index them and they reveal server paths.', count( $errors ), 'conex-seo-audit' ), count( $errors ) );
		} elseif ( ! empty( $this->f['debug_display'] ) ) {
			$score   = 60;
			$message = __( 'WP_DEBUG_DISPLAY is enabled: any PHP error will be shown to visitors and search engines.', 'conex-seo-audit' );
		} else {
			$score   = 100;
			$message = __( 'No PHP errors are visible on the crawled pages.', 'conex-seo-audit' );
		}
		$this->add(
			'security',
			'php_errors',
			array(
				'title'   => __( 'Visible PHP errors', 'conex-seo-audit' ),
				'score'   => $score,
				'weight'  => 2,
				'message' => $message,
				'fix'     => __( 'Set WP_DEBUG_DISPLAY to false in wp-config.php and fix the plugin or theme causing the errors.', 'conex-seo-audit' ),
				'details' => $errors,
			)
		);

		$spam = array();
		foreach ( $this->html as $page ) {
			if ( ! empty( $page['spam'] ) ) {
				$spam[] = self::page_row( $page, self::join( $page['spam'] ) );
			}
		}
		if ( $this->html ) {
			$this->add(
				'security',
				'spam',
				array(
					'title'   => __( 'Signs of SEO spam', 'conex-seo-audit' ),
					'score'   => $spam ? 40 : 100,
					'weight'  => 2,
					'message' => $spam
						/* translators: %d: number of pages. */
						? sprintf( _n( 'Words typical of SEO spam hacks (pharmacy, casino, replicas…) were found on %d page. Check that the content is yours.', 'Words typical of SEO spam hacks (pharmacy, casino, replicas…) were found on %d pages. Check that the content is yours.', count( $spam ), 'conex-seo-audit' ), count( $spam ) )
						: __( 'No typical SEO spam words were found on the crawled pages.', 'conex-seo-audit' ),
					'fix'     => __( 'If you did not write that content, the site may be hacked: scan it with a security plugin, change passwords and check Search Console → Security issues.', 'conex-seo-audit' ),
					'details' => $spam,
				)
			);
		}

		if ( ! empty( $this->net['debuglog'] ) ) {
			$exposed = $this->net['debuglog']['exposed'];
			$this->add(
				'security',
				'debug_log',
				array(
					'title'   => __( 'Public debug log', 'conex-seo-audit' ),
					'score'   => $exposed ? 0 : 100,
					'weight'  => 2,
					'message' => $exposed ? __( 'wp-content/debug.log can be downloaded by anyone. It may expose paths and data, and Google can index it.', 'conex-seo-audit' ) : __( 'wp-content/debug.log is not publicly accessible.', 'conex-seo-audit' ),
					'fix'     => __( 'Delete the file, disable WP_DEBUG_LOG or point it to a private path, and block .log files on the server.', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['uploads'] ) ) {
			$listing = $this->net['uploads']['listing'];
			$this->add(
				'security',
				'dir_listing',
				array(
					'title'   => __( 'Directory listing', 'conex-seo-audit' ),
					'score'   => $listing ? 30 : 100,
					'weight'  => 1,
					'message' => $listing ? __( 'The uploads folder shows a list of its files (“Index of”), which search engines can index.', 'conex-seo-audit' ) : __( 'The uploads folder does not list its files.', 'conex-seo-audit' ),
					'fix'     => __( 'Disable directory listing (“Options -Indexes” in .htaccess) or ask your hosting provider.', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['home']['headers'] ) || ( isset( $this->net['home']['ok'] ) && $this->net['home']['ok'] ) ) {
			$h       = $this->net['home']['headers'];
			$present = array();
			$missing = array();
			$checks  = array(
				'X-Content-Type-Options' => isset( $h['x-content-type-options'] ),
				'X-Frame-Options'        => isset( $h['x-frame-options'] ) || ( isset( $h['content-security-policy'] ) && false !== stripos( $h['content-security-policy'], 'frame-ancestors' ) ),
				'Referrer-Policy'        => isset( $h['referrer-policy'] ),
			);
			if ( $this->s['https'] ) {
				$checks = array( 'Strict-Transport-Security' => isset( $h['strict-transport-security'] ) ) + $checks;
			}
			foreach ( $checks as $name => $ok ) {
				if ( $ok ) {
					$present[] = $name;
				} else {
					$missing[] = $name;
				}
			}
			$this->add(
				'security',
				'security_headers',
				array(
					'title'   => __( 'Security headers', 'conex-seo-audit' ),
					'score'   => self::pct( count( $present ), count( $checks ) ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $missing
						/* translators: %s: list of headers. */
						? sprintf( __( 'Missing: %s. They are not a ranking factor, but they protect visitors and the reputation of the site.', 'conex-seo-audit' ), self::join( $missing ) )
						: __( 'The main security headers are present.', 'conex-seo-audit' ),
					'fix'     => __( 'Add them from your security plugin, cache plugin or .htaccess.', 'conex-seo-audit' ),
				)
			);
		}

		$this->php_version();

		if ( ! empty( $this->f['wp_update'] ) ) {
			$update = $this->f['wp_update'];
			$this->add(
				'security',
				'core_updates',
				array(
					'title'     => __( 'WordPress up to date', 'conex-seo-audit' ),
					'score'     => $update['available'] ? 50 : 100,
					'weight'    => 2,
					'message'   => $update['available']
						/* translators: 1: new version, 2: current version. */
						? sprintf( __( 'WordPress %1$s is available; you are using %2$s.', 'conex-seo-audit' ), $update['version'], $this->f['wp'] )
						/* translators: %s: version. */
						: sprintf( __( 'WordPress %s is up to date.', 'conex-seo-audit' ), $this->f['wp'] ),
					'fix'       => __( 'Update WordPress after making a backup.', 'conex-seo-audit' ),
					'fix_url'   => admin_url( 'update-core.php' ),
					'fix_label' => __( 'Open Updates', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->f['updates'] ) ) {
			$count   = (int) $this->f['updates']['count'];
			$details = array();
			foreach ( $this->f['updates']['names'] as $name ) {
				$details[] = self::row( '', '', 0, $name );
			}
			$this->add(
				'security',
				'plugin_updates',
				array(
					'title'     => __( 'Plugins and themes up to date', 'conex-seo-audit' ),
					'score'     => 0 === $count ? 100 : ( $count <= 2 ? 70 : 40 ),
					'weight'    => 2,
					'message'   => $count
						/* translators: %d: number of updates. */
						? sprintf( _n( '%d plugin or theme has a pending update.', '%d plugins or themes have pending updates.', $count, 'conex-seo-audit' ), $count )
						: __( 'Every plugin and theme is up to date.', 'conex-seo-audit' ),
					'fix'       => __( 'Outdated plugins are the most common way WordPress sites get hacked and filled with spam. Update them after a backup.', 'conex-seo-audit' ),
					'fix_url'   => admin_url( 'update-core.php' ),
					'fix_label' => __( 'Open Updates', 'conex-seo-audit' ),
					'details'   => $details,
				)
			);
		}
	}

	/**
	 * PHP version support.
	 */
	private function php_version() {
		$eol   = array(
			'7.4' => '2022-11-28',
			'8.0' => '2023-11-26',
			'8.1' => '2025-12-31',
			'8.2' => '2026-12-31',
			'8.3' => '2027-12-31',
			'8.4' => '2028-12-31',
			'8.5' => '2029-12-31',
		);
		$parts = explode( '.', (string) $this->f['php'] );
		$minor = $parts[0] . '.' . ( isset( $parts[1] ) ? $parts[1] : '0' );
		if ( isset( $eol[ $minor ] ) ) {
			$end  = strtotime( $eol[ $minor ] . ' 23:59:59 UTC' );
			$date = wp_date( get_option( 'date_format' ), $end );
			if ( $end < time() ) {
				$score = 30;
				/* translators: 1: PHP version, 2: date. */
				$message = sprintf( __( 'PHP %1$s no longer receives security updates (support ended on %2$s).', 'conex-seo-audit' ), $this->f['php'], $date );
			} elseif ( $end - time() < 180 * DAY_IN_SECONDS ) {
				$score = 65;
				/* translators: 1: PHP version, 2: date. */
				$message = sprintf( __( 'PHP %1$s stops receiving security updates on %2$s.', 'conex-seo-audit' ), $this->f['php'], $date );
			} else {
				$score = 100;
				/* translators: 1: PHP version, 2: date. */
				$message = sprintf( __( 'PHP %1$s is supported until %2$s.', 'conex-seo-audit' ), $this->f['php'], $date );
			}
		} elseif ( version_compare( $minor, '7.4', '<' ) ) {
			$score = 10;
			/* translators: %s: PHP version. */
			$message = sprintf( __( 'PHP %s is obsolete and insecure.', 'conex-seo-audit' ), $this->f['php'] );
		} else {
			$score = 100;
			/* translators: %s: PHP version. */
			$message = sprintf( __( 'PHP %s.', 'conex-seo-audit' ), $this->f['php'] );
		}
		$this->add(
			'security',
			'php_version',
			array(
				'title'   => __( 'PHP version', 'conex-seo-audit' ),
				'score'   => $score,
				'weight'  => 2,
				'message' => $message,
				'fix'     => __( 'Switch to a supported PHP version (8.3 or newer) from your hosting panel. It is also faster.', 'conex-seo-audit' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Store checks.
	 */
	private function ecommerce() {
		$woo = $this->f['woo_data'];

		$products = array();
		$no_offer = array();
		$with_ids = 0;
		foreach ( $this->indexable as $page ) {
			if ( 'product' === $page['type'] ) {
				$products[] = $page;
				if ( empty( $page['offer'] ) ) {
					$no_offer[] = self::page_row( $page, empty( $page['product'] ) ? __( 'No Product markup', 'conex-seo-audit' ) : __( 'Product without price', 'conex-seo-audit' ) );
				}
				$with_ids += empty( $page['product_ids'] ) ? 0 : 1;
			}
		}
		if ( $products ) {
			$total = count( $products );
			$this->add(
				'ecommerce',
				'product_schema',
				array(
					'title'   => __( 'Product rich results (price)', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $no_offer ), $total ),
					'weight'  => 3,
					'message' => $no_offer
						/* translators: 1: products, 2: products analyzed. */
						? sprintf( _n( '%1$d of %2$d product pages has no Product markup with a price, so it cannot show price and stock in Google.', '%1$d of %2$d product pages have no Product markup with a price, so they cannot show price and stock in Google.', count( $no_offer ), 'conex-seo-audit' ), count( $no_offer ), $total )
						/* translators: %d: products analyzed. */
						: sprintf( __( 'All product pages crawled have Product markup with price (%d).', 'conex-seo-audit' ), $total ),
					'fix'     => __( 'WooCommerce prints this markup by default; check that your theme or SEO plugin does not remove it, and that every product has a price.', 'conex-seo-audit' ),
					'details' => $no_offer,
				)
			);
			$this->add(
				'ecommerce',
				'product_ids',
				array(
					'title'   => __( 'Brand and product identifiers', 'conex-seo-audit' ),
					'status'  => 'info',
					/* translators: 1: products with identifiers, 2: products analyzed. */
					'message' => sprintf( _n( '%1$d of %2$d product pages includes brand, GTIN, MPN or ISBN. Google recommends them for products that have them (handmade or custom products can skip them).', '%1$d of %2$d product pages include brand, GTIN, MPN or ISBN. Google recommends them for products that have them (handmade or custom products can skip them).', $with_ids, 'conex-seo-audit' ), $with_ids, $total ),
				)
			);
		}

		if ( $woo['scanned'] > 0 ) {
			$details = array();
			foreach ( $woo['short_items'] as $item ) {
				/* translators: %d: number of words. */
				$details[] = self::row( $item['url'], sprintf( _n( '%d word', '%d words', $item['words'], 'conex-seo-audit' ), $item['words'] ), $item['id'], $item['title'] );
			}
			$this->add(
				'ecommerce',
				'product_desc',
				array(
					'title'   => __( 'Product descriptions', 'conex-seo-audit' ),
					'score'   => self::pct( $woo['scanned'] - $woo['short_desc'], $woo['scanned'] ),
					'weight'  => 2,
					'message' => $woo['short_desc']
						/* translators: 1: products, 2: products analyzed. */
						? sprintf( _n( '%1$d of %2$d products has fewer than 50 words of description.', '%1$d of %2$d products have fewer than 50 words of description.', $woo['short_desc'], 'conex-seo-audit' ), $woo['short_desc'], $woo['scanned'] )
						: __( 'Every product has a description of at least 50 words.', 'conex-seo-audit' ),
					'fix'     => __( 'Write original descriptions (use, materials, sizes, delivery). Copying the manufacturer text creates duplicate content.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);

			$details = array();
			foreach ( $woo['no_image_items'] as $item ) {
				$details[] = self::row( $item['url'], '', $item['id'], $item['title'] );
			}
			$this->add(
				'ecommerce',
				'product_images',
				array(
					'title'   => __( 'Product images', 'conex-seo-audit' ),
					'score'   => self::pct( $woo['scanned'] - $woo['no_image'], $woo['scanned'] ),
					'weight'  => 2,
					'message' => $woo['no_image']
						/* translators: 1: products, 2: products analyzed. */
						? sprintf( _n( '%1$d of %2$d products has no main image.', '%1$d of %2$d products have no main image.', $woo['no_image'], 'conex-seo-audit' ), $woo['no_image'], $woo['scanned'] )
						: __( 'Every product has a main image.', 'conex-seo-audit' ),
					'fix'     => __( 'Google Shopping and image results require a product image.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);

			if ( $woo['outofstock'] > 0 ) {
				$this->add(
					'ecommerce',
					'outofstock',
					array(
						'title'   => __( 'Out-of-stock products', 'conex-seo-audit' ),
						'status'  => 'info',
						/* translators: %d: number of products. */
						'message' => sprintf( _n( '%d product is out of stock. If it will not come back, redirect it to a similar product or category instead of leaving an empty page.', '%d products are out of stock. If they will not come back, redirect them to similar products or categories instead of leaving empty pages.', $woo['outofstock'], 'conex-seo-audit' ), $woo['outofstock'] ),
					)
				);
			}
		}

		if ( $woo['cats'] > 0 ) {
			$details = array();
			foreach ( $woo['cats_items'] as $item ) {
				$row         = self::row( $item['url'], '', 0, $item['title'] );
				$row['term'] = $item['term'];
				$details[]   = $row;
			}
			$this->add(
				'ecommerce',
				'product_cat_desc',
				array(
					'title'   => __( 'Product category descriptions', 'conex-seo-audit' ),
					'score'   => self::pct( $woo['cats'] - $woo['cats_no_desc'], $woo['cats'] ),
					'weight'  => 1,
					'cap'     => true,
					'message' => $woo['cats_no_desc']
						/* translators: 1: categories, 2: total categories. */
						? sprintf( _n( '%1$d of %2$d product categories has no description.', '%1$d of %2$d product categories have no description.', $woo['cats_no_desc'], 'conex-seo-audit' ), $woo['cats_no_desc'], $woo['cats'] )
						: __( 'Every product category has a description.', 'conex-seo-audit' ),
					'fix'     => __( 'Category pages compete for the most valuable searches. Add a short introductory text to each one.', 'conex-seo-audit' ),
					'fix_url' => admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ),
					'details' => $details,
				)
			);
		}

		if ( ! empty( $this->net['woo_pages'] ) ) {
			$bad   = array();
			$names = array(
				'cart'      => __( 'Cart', 'conex-seo-audit' ),
				'checkout'  => __( 'Checkout', 'conex-seo-audit' ),
				'myaccount' => __( 'My account', 'conex-seo-audit' ),
			);
			foreach ( $this->net['woo_pages'] as $key => $probe ) {
				$reasons = array();
				if ( $probe['indexable'] ) {
					$reasons[] = __( 'indexable', 'conex-seo-audit' );
				}
				if ( $probe['sm'] ) {
					$reasons[] = __( 'listed in the sitemap', 'conex-seo-audit' );
				}
				if ( $reasons ) {
					$bad[] = self::row( $probe['url'], self::join( $reasons ), 0, isset( $names[ $key ] ) ? $names[ $key ] : $key );
				}
			}
			$this->add(
				'ecommerce',
				'woo_pages',
				array(
					'title'   => __( 'Cart, checkout and account out of the index', 'conex-seo-audit' ),
					'score'   => $bad ? 40 : 100,
					'weight'  => 2,
					'message' => $bad ? __( 'Some private store pages can be indexed or appear in the sitemap.', 'conex-seo-audit' ) : __( 'Cart, checkout and account pages are excluded from indexing.', 'conex-seo-audit' ),
					'fix'     => __( 'Set them to noindex and remove them from the sitemap in your SEO plugin (WooCommerce adds noindex by default).', 'conex-seo-audit' ),
					'details' => $bad,
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* AI search engines                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Readiness for AI search.
	 */
	private function ai() {
		$search_bots = array(
			'Googlebot'        => 'Google (AI Overviews, AI Mode)',
			'Bingbot'          => 'Bing / Copilot',
			'OAI-SearchBot'    => 'ChatGPT Search',
			'ChatGPT-User'     => 'ChatGPT',
			'PerplexityBot'    => 'Perplexity',
			'Claude-SearchBot' => 'Claude',
		);
		$training    = array( 'GPTBot', 'Google-Extended', 'ClaudeBot', 'CCBot', 'Applebot-Extended', 'meta-externalagent' );
		$home_path   = self::path_of( isset( $this->net['home']['final'] ) ? $this->net['home']['final'] : $this->s['home'] );
		$robots_ok   = ! empty( $this->net['robots'] ) && $this->net['robots']['ok'];

		if ( $robots_ok ) {
			$blocked = array();
			$details = array();
			foreach ( $search_bots as $bot => $label ) {
				$allowed   = ! $this->robots || $this->robots->is_allowed( $home_path, $bot );
				$details[] = self::row( '', $allowed ? __( 'Allowed', 'conex-seo-audit' ) : __( 'Blocked', 'conex-seo-audit' ), 0, $bot . ' — ' . $label );
				if ( ! $allowed ) {
					$blocked[] = $bot;
				}
			}
			$total = count( $search_bots );
			$this->add(
				'ai',
				'ai_bots',
				array(
					'title'   => __( 'Access for AI search engines', 'conex-seo-audit' ),
					'score'   => self::pct( $total - count( $blocked ), $total ),
					'weight'  => 3,
					'message' => $blocked
						/* translators: %s: list of crawlers. */
						? sprintf( __( 'robots.txt blocks these search crawlers: %s. Your site cannot be cited in those AI answers.', 'conex-seo-audit' ), self::join( $blocked ) )
						: __( 'Google, Bing, ChatGPT, Perplexity and Claude search crawlers can read your site.', 'conex-seo-audit' ),
					'fix'     => __( 'Remove the Disallow rules for these crawlers in robots.txt if you want to appear in AI answers.', 'conex-seo-audit' ),
					'details' => $details,
				)
			);

			$blocked_training = array();
			foreach ( $training as $bot ) {
				if ( $this->robots && ! $this->robots->is_allowed( $home_path, $bot ) ) {
					$blocked_training[] = $bot;
				}
			}
			$this->add(
				'ai',
				'ai_training',
				array(
					'title'   => __( 'AI training crawlers', 'conex-seo-audit' ),
					'status'  => 'info',
					'message' => $blocked_training
						/* translators: %s: list of crawlers. */
						? sprintf( __( 'Blocked training crawlers: %s. This does not affect your rankings on Google or Bing; it is a business decision.', 'conex-seo-audit' ), self::join( $blocked_training ) )
						: __( 'No AI training crawler is blocked. Blocking them (GPTBot, Google-Extended, ClaudeBot, CCBot…) does not affect your rankings; it is a business decision.', 'conex-seo-audit' ),
				)
			);
		}

		if ( $this->home ) {
			$words = (int) $this->home['words_all'];
			$this->add(
				'ai',
				'ai_text',
				array(
					'title'   => __( 'Content readable without JavaScript', 'conex-seo-audit' ),
					'score'   => $words >= 100 ? 100 : 40,
					'weight'  => 2,
					'cap'     => true,
					/* translators: %d: number of words. */
					'message' => $words >= 100 ? sprintf( __( 'The homepage HTML contains %d words of text that any crawler can read.', 'conex-seo-audit' ), $words ) : sprintf( __( 'The homepage HTML contains only %d words. Most AI crawlers do not run JavaScript, so content loaded by scripts is invisible to them.', 'conex-seo-audit' ), $words ),
					'fix'     => __( 'Make sure the main text is in the HTML (not loaded by sliders, tabs or scripts after the page loads).', 'conex-seo-audit' ),
				)
			);
		}

		if ( ! empty( $this->net['llms'] ) ) {
			$this->add(
				'ai',
				'llms_txt',
				array(
					'title'   => __( 'llms.txt file', 'conex-seo-audit' ),
					'status'  => 'info',
					'message' => $this->net['llms']['exists'] ? __( 'The site publishes an llms.txt file with a guide for language models.', 'conex-seo-audit' ) : __( 'There is no llms.txt file. It is an optional proposal to guide language models; Google does not use it, so it does not affect your score.', 'conex-seo-audit' ),
				)
			);
		}

		$indexnow = isset( $this->f['indexnow'] ) ? $this->f['indexnow'] : array();
		$this->add(
			'ai',
			'indexnow',
			array(
				'title'   => __( 'IndexNow (instant indexing on Bing)', 'conex-seo-audit' ),
				'status'  => 'info',
				'message' => $indexnow
					/* translators: %s: integration name. */
					? sprintf( __( 'IndexNow is active (%s): Bing, Yandex and the engines that use them learn about your changes within minutes.', 'conex-seo-audit' ), self::join( $indexnow ) )
					: __( 'No IndexNow integration was detected. It notifies Bing (which also feeds Copilot and other assistants) as soon as you publish; Rank Math, AIOSEO and the official IndexNow plugin offer it.', 'conex-seo-audit' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* PageSpeed Insights                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Replaces the pending PageSpeed row with real indicators.
	 *
	 * @param array $report Report.
	 * @param array $psi    Sanitized PageSpeed data.
	 * @return array
	 */
	public static function apply_psi( array $report, array $psi ) {
		if ( ! isset( $report['categories']['performance'] ) ) {
			return self::finalize( $report );
		}
		$checks = array();
		$field  = isset( $psi['field'] ) ? $psi['field'] : array();
		$lab    = isset( $psi['lab'] ) ? $psi['lab'] : array();
		$origin = ! empty( $field['source'] ) && 'origin' === $field['source'];
		$fsrc   = $origin ? __( 'real Chrome users, whole site, 75th percentile', 'conex-seo-audit' ) : __( 'real Chrome users of this page, 75th percentile', 'conex-seo-audit' );
		$lsrc   = __( 'Lighthouse lab test on a simulated mobile', 'conex-seo-audit' );

		if ( null !== $psi['perf'] ) {
			$perf     = (int) $psi['perf'];
			$checks[] = self::make(
				'psi_perf',
				array(
					'title'   => __( 'Google Lighthouse performance (mobile)', 'conex-seo-audit' ),
					'score'   => $perf,
					'status'  => $perf >= 90 ? 'good' : ( $perf >= 50 ? 'warning' : 'critical' ),
					'weight'  => 4,
					/* translators: %d: score. */
					'message' => sprintf( __( 'Performance score: %d/100 on mobile.', 'conex-seo-audit' ), $perf ),
					'fix'     => __( 'Prioritize the LCP image, defer JavaScript and remove unused CSS with your optimization plugin.', 'conex-seo-audit' ),
				)
			);
		}

		$lcp = null !== $field['lcp'] ? array( $field['lcp'], $fsrc ) : ( null !== $lab['lcp'] ? array( $lab['lcp'], $lsrc ) : null );
		if ( $lcp ) {
			$score    = $lcp[0] <= 2500 ? 100 : ( $lcp[0] <= 4000 ? 60 : 20 );
			$checks[] = self::make(
				'psi_lcp',
				array(
					'title'   => __( 'Largest Contentful Paint (LCP)', 'conex-seo-audit' ),
					'score'   => $score,
					'weight'  => 3,
					/* translators: 1: time, 2: data source. */
					'message' => sprintf( __( 'LCP: %1$s (%2$s). Good: up to 2.5 s.', 'conex-seo-audit' ), self::sec( $lcp[0] ), $lcp[1] ),
					'fix'     => __( 'Optimize the main image or banner (WebP, correct size, no lazy loading on it) and reduce server response time.', 'conex-seo-audit' ),
				)
			);
		}

		if ( null !== $field['inp'] ) {
			$inp      = (int) $field['inp'];
			$checks[] = self::make(
				'psi_inp',
				array(
					'title'   => __( 'Interaction to Next Paint (INP)', 'conex-seo-audit' ),
					'score'   => $inp <= 200 ? 100 : ( $inp <= 500 ? 60 : 20 ),
					'weight'  => 3,
					/* translators: 1: time, 2: data source. */
					'message' => sprintf( __( 'INP: %1$s (%2$s). Good: up to 200 ms.', 'conex-seo-audit' ), self::ms( $inp ), $fsrc ),
					'fix'     => __( 'Reduce heavy JavaScript (sliders, chats, trackers) and delay third-party scripts until user interaction.', 'conex-seo-audit' ),
				)
			);
		} elseif ( null !== $lab['tbt'] ) {
			$tbt      = (int) $lab['tbt'];
			$checks[] = self::make(
				'psi_tbt',
				array(
					'title'   => __( 'Total Blocking Time (TBT)', 'conex-seo-audit' ),
					'score'   => $tbt <= 200 ? 100 : ( $tbt <= 600 ? 60 : 20 ),
					'weight'  => 3,
					/* translators: 1: time, 2: data source. */
					'message' => sprintf( __( 'TBT: %1$s (%2$s). There is not enough real-user data for INP yet; TBT is its lab equivalent. Good: up to 200 ms.', 'conex-seo-audit' ), self::ms( $tbt ), $lsrc ),
					'fix'     => __( 'Reduce heavy JavaScript (sliders, chats, trackers) and delay third-party scripts until user interaction.', 'conex-seo-audit' ),
				)
			);
		}

		$cls = null !== $field['cls'] ? array( $field['cls'], $fsrc ) : ( null !== $lab['cls'] ? array( $lab['cls'], $lsrc ) : null );
		if ( $cls ) {
			$checks[] = self::make(
				'psi_cls',
				array(
					'title'   => __( 'Cumulative Layout Shift (CLS)', 'conex-seo-audit' ),
					'score'   => $cls[0] <= 0.1 ? 100 : ( $cls[0] <= 0.25 ? 60 : 20 ),
					'weight'  => 3,
					/* translators: 1: CLS value, 2: data source. */
					'message' => sprintf( __( 'CLS: %1$s (%2$s). Good: up to 0.1.', 'conex-seo-audit' ), number_format_i18n( $cls[0], 2 ), $cls[1] ),
					'fix'     => __( 'Reserve space for images, banners and ads (width and height), and avoid fonts or bars that push content after loading.', 'conex-seo-audit' ),
				)
			);
		}

		$extra = array(
			'seo'  => array( 'psi_seo', __( 'Google Lighthouse SEO score', 'conex-seo-audit' ), 2 ),
			'a11y' => array( 'psi_a11y', __( 'Google Lighthouse accessibility', 'conex-seo-audit' ), 1 ),
			'bp'   => array( 'psi_bp', __( 'Google Lighthouse best practices', 'conex-seo-audit' ), 1 ),
		);
		foreach ( $extra as $key => $def ) {
			if ( null === $psi[ $key ] ) {
				continue;
			}
			$value    = (int) $psi[ $key ];
			$checks[] = self::make(
				$def[0],
				array(
					'title'   => $def[1],
					'score'   => $value,
					'status'  => $value >= 90 ? 'good' : ( $value >= 50 ? 'warning' : 'critical' ),
					'weight'  => $def[2],
					/* translators: %d: score. */
					'message' => sprintf( __( 'Score: %d/100.', 'conex-seo-audit' ), $value ),
					'fix'     => __( 'Open the full PageSpeed Insights report to see each item to fix.', 'conex-seo-audit' ),
					'fix_url' => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $psi['url'] ),
				)
			);
		}

		$header = self::make(
			'psi_info',
			array(
				'title'   => __( 'Core Web Vitals (Google PageSpeed Insights)', 'conex-seo-audit' ),
				'status'  => 'info',
				/* translators: 1: date, 2: URL. */
				'message' => sprintf( __( 'Measured on %1$s for %2$s. You can measure again at any time.', 'conex-seo-audit' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $psi['time'] ), $psi['url'] ),
			)
		);
		array_unshift( $checks, $header );

		$list = array();
		foreach ( $report['categories']['performance']['checks'] as $check ) {
			if ( 0 === strpos( $check['id'], 'psi' ) ) {
				continue;
			}
			$list[] = $check;
		}
		$report['categories']['performance']['checks'] = array_merge( $checks, $list );
		$report['psi_time']                            = (int) $psi['time'];
		return self::finalize( $report );
	}

	/* ------------------------------------------------------------------ */
	/* Scores                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Calculates category scores, totals and the overall score.
	 *
	 * @param array $report Report.
	 * @return array
	 */
	public static function finalize( array $report ) {
		$defs    = self::categories();
		$totals  = array(
			'good'     => 0,
			'warning'  => 0,
			'critical' => 0,
			'info'     => 0,
			'ignored'  => 0,
		);
		$ignored = CXSEO_Progress::ignored();
		$sum     = 0;
		$weights = 0;
		$blocker = '';
		$ceiling = 100;
		$limit   = '';
		foreach ( $report['categories'] as $id => $cat ) {
			$points = 0;
			$cw     = 0;
			$counts = array(
				'good'     => 0,
				'warning'  => 0,
				'critical' => 0,
				'info'     => 0,
			);
			foreach ( $cat['checks'] as $k => $check ) {
				$status = $check['status'];
				$skip   = isset( $ignored[ $check['id'] ] ) && ! CXSEO_Progress::is_essential( $check );

				$report['categories'][ $id ]['checks'][ $k ]['ignored'] = $skip;
				if ( $skip ) {
					++$totals['ignored'];
					continue;
				}
				if ( in_array( $status, array( 'good', 'warning', 'critical' ), true ) ) {
					$points += $check['score'] * $check['weight'];
					$cw     += $check['weight'];
					++$counts[ $status ];
					++$totals[ $status ];
					if ( 'critical' === $status && $check['blocker'] && '' === $blocker ) {
						$blocker = $check['title'];
					}
					if ( 'critical' === $status && ! empty( $check['ceiling'] ) && $check['ceiling'] < $ceiling ) {
						$ceiling = (int) $check['ceiling'];
						$limit   = $check['title'];
					}
				} elseif ( 'info' === $status ) {
					++$counts['info'];
					++$totals['info'];
				}
			}
			$report['categories'][ $id ]['score']  = $cw > 0 ? (int) round( $points / $cw ) : null;
			$report['categories'][ $id ]['counts'] = $counts;
			if ( $cw > 0 ) {
				$w        = isset( $defs[ $id ]['weight'] ) ? $defs[ $id ]['weight'] : 5;
				$sum     += $report['categories'][ $id ]['score'] * $w;
				$weights += $w;
			}
		}
		$score = $weights > 0 ? (int) round( $sum / $weights ) : 0;
		if ( '' !== $blocker ) {
			$score = min( $score, 30 );
		} elseif ( '' !== $limit ) {
			$score = min( $score, $ceiling );
		}
		$report['score']   = $score;
		$report['blocker'] = $blocker;
		$report['limit']   = '' === $blocker && '' !== $limit && $score === $ceiling ? array( $limit, $ceiling ) : array();
		$report['totals']  = $totals;
		return $report;
	}
}
