<?php
/**
 * Reads WordPress settings and content from the database.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collects the facts that do not need HTTP requests.
 */
class CXSEO_Collector {

	/**
	 * All environment facts.
	 *
	 * @return array
	 */
	public static function environment() {
		$uploads = wp_upload_dir( null, false );

		$facts = array(
			'blog_public'      => (int) get_option( 'blog_public', 1 ),
			'permalink'        => (string) get_option( 'permalink_structure' ),
			'blogname'         => (string) get_bloginfo( 'name' ),
			'tagline'          => (string) get_bloginfo( 'description' ),
			'home'             => home_url( '/' ),
			'siteurl'          => site_url( '/' ),
			'site_icon'        => has_site_icon(),
			'php'              => PHP_VERSION,
			'wp'               => (string) get_bloginfo( 'version' ),
			'wp_update'        => self::core_update(),
			'updates'          => self::extension_updates(),
			'seo_plugins'      => self::active_from( self::seo_plugins() ),
			'cache_plugins'    => self::active_from( self::cache_plugins() ),
			'multilingual'     => self::active_from( self::multilingual_plugins() ),
			'indexnow'         => self::indexnow(),
			'woo'              => class_exists( 'WooCommerce' ),
			'debug_display'    => self::debug_display(),
			'autoload_bytes'   => self::autoload_size(),
			'object_cache'     => (bool) wp_using_ext_object_cache(),
			'sample'           => self::sample_content(),
			'uncategorized'    => self::uncategorized(),
			'counts'           => self::counts(),
			'recent_posts'     => self::recent_posts(),
			'last_post'        => self::last_post_time(),
			'outdated'         => self::outdated_posts(),
			'media'            => self::media(),
			'no_thumb'         => self::posts_without_thumbnail(),
			'thin_tags'        => self::thin_tags(),
			'attachment_pages' => self::attachment_pages(),
			'uploads_url'      => isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '',
			'woo_data'         => null,
		);
		$facts['tagline_default'] = self::is_default_tagline( $facts['tagline'] );
		if ( $facts['woo'] ) {
			$facts['woo_data'] = self::woocommerce();
		}
		return $facts;
	}

	/**
	 * SEO plugins we recognise.
	 *
	 * @return array
	 */
	private static function seo_plugins() {
		return array(
			'wordpress-seo/wp-seo.php'                      => 'Yoast SEO',
			'seo-by-rank-math/rank-math.php'                => 'Rank Math SEO',
			'all-in-one-seo-pack/all_in_one_seo_pack.php'   => 'All in One SEO',
			'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
			'wp-seopress/seopress.php'                      => 'SEOPress',
			'autodescription/autodescription.php'           => 'The SEO Framework',
			'squirrly-seo/squirrly.php'                     => 'Squirrly SEO',
			'slim-seo/slim-seo.php'                         => 'Slim SEO',
			'wp-meta-seo/wp-meta-seo.php'                   => 'WP Meta SEO',
			'smartcrawl-seo/wpmu-dev-seo.php'               => 'SmartCrawl',
		);
	}

	/**
	 * Page cache plugins we recognise.
	 *
	 * @return array
	 */
	private static function cache_plugins() {
		return array(
			'litespeed-cache/litespeed-cache.php'           => 'LiteSpeed Cache',
			'wp-rocket/wp-rocket.php'                       => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'             => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                   => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'           => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'               => 'SiteGround Speed Optimizer',
			'breeze/breeze.php'                             => 'Breeze',
			'cache-enabler/cache-enabler.php'               => 'Cache Enabler',
			'hummingbird-performance/wp-hummingbird.php'    => 'Hummingbird',
			'comet-cache/comet-cache.php'                   => 'Comet Cache',
			'wp-optimize/wp-optimize.php'                   => 'WP-Optimize',
			'nitropack/main.php'                            => 'NitroPack',
			'flying-press/flying-press.php'                 => 'FlyingPress',
			'swift-performance-lite/performance.php'        => 'Swift Performance',
		);
	}

	/**
	 * Multilingual plugins we recognise.
	 *
	 * @return array
	 */
	private static function multilingual_plugins() {
		return array(
			'sitepress-multilingual-cms/sitepress.php'      => 'WPML',
			'polylang/polylang.php'                         => 'Polylang',
			'polylang-pro/polylang.php'                     => 'Polylang Pro',
			'translatepress-multilingual/index.php'         => 'TranslatePress',
			'weglot/weglot.php'                             => 'Weglot',
			'gtranslate/gtranslate.php'                     => 'GTranslate',
		);
	}

	/**
	 * Names of the active plugins from a list.
	 *
	 * @param array $map File => name.
	 * @return string[]
	 */
	private static function active_from( $map ) {
		$active = array();
		foreach ( $map as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		return $active;
	}

	/**
	 * IndexNow integrations.
	 *
	 * @return string[]
	 */
	private static function indexnow() {
		$found = self::active_from(
			array(
				'indexnow/indexnow-plugin.php'                 => 'IndexNow',
				'bing-webmaster-tools/bing-url-submission.php' => 'Bing URL Submission',
				'aioseo-index-now/aioseo-index-now.php'        => 'AIOSEO IndexNow',
			)
		);
		$rank_math = get_option( 'rank_math_modules' );
		if ( is_array( $rank_math ) && in_array( 'instant-indexing', $rank_math, true ) ) {
			$found[] = 'Rank Math Instant Indexing';
		}
		return $found;
	}

	/**
	 * Whether the tagline is still the WordPress default.
	 *
	 * @param string $tagline Tagline.
	 * @return bool
	 */
	private static function is_default_tagline( $tagline ) {
		$value = strtolower( trim( $tagline ) );
		if ( '' === $value ) {
			return false;
		}
		$defaults = array( 'just another wordpress site', 'otro sitio realizado con wordpress', 'un sitio web de wordpress', 'solo otro sitio de wordpress', 'otro sitio más de wordpress', 'un sitio de wordpress', 'un sitio de wordpress más', 'juste un autre site wordpress', 'ein weiterer wordpress-blog', 'un altro sito wordpress', 'mais um site wordpress' );
		return in_array( $value, $defaults, true );
	}

	/**
	 * WordPress core update status.
	 *
	 * @return array|null
	 */
	private static function core_update() {
		$transient = get_site_transient( 'update_core' );
		if ( ! is_object( $transient ) || empty( $transient->updates ) || ! is_array( $transient->updates ) ) {
			return null;
		}
		foreach ( $transient->updates as $update ) {
			if ( isset( $update->response ) && 'upgrade' === $update->response ) {
				return array(
					'available' => true,
					'version'   => isset( $update->current ) ? (string) $update->current : '',
				);
			}
		}
		return array(
			'available' => false,
			'version'   => '',
		);
	}

	/**
	 * Plugins and themes with pending updates.
	 *
	 * @return array|null
	 */
	private static function extension_updates() {
		$plugins = get_site_transient( 'update_plugins' );
		$themes  = get_site_transient( 'update_themes' );
		if ( ! is_object( $plugins ) && ! is_object( $themes ) ) {
			return null;
		}
		$names     = array();
		$installed = get_plugins();
		if ( is_object( $plugins ) && ! empty( $plugins->response ) && is_array( $plugins->response ) ) {
			foreach ( array_keys( $plugins->response ) as $file ) {
				$names[] = isset( $installed[ $file ]['Name'] ) ? $installed[ $file ]['Name'] : $file;
			}
		}
		if ( is_object( $themes ) && ! empty( $themes->response ) && is_array( $themes->response ) ) {
			foreach ( array_keys( $themes->response ) as $stylesheet ) {
				$theme   = wp_get_theme( $stylesheet );
				$names[] = $theme->exists() ? $theme->get( 'Name' ) : $stylesheet;
			}
		}
		return array(
			'count' => count( $names ),
			'names' => array_slice( $names, 0, 30 ),
		);
	}

	/**
	 * Whether PHP errors are printed on the site.
	 *
	 * @return bool
	 */
	private static function debug_display() {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return false;
		}
		if ( defined( 'WP_DEBUG_DISPLAY' ) && ! WP_DEBUG_DISPLAY ) {
			return false;
		}
		return in_array( strtolower( (string) ini_get( 'display_errors' ) ), array( '1', 'on', 'true', 'stdout' ), true );
	}

	/**
	 * Size in bytes of the options loaded on every request.
	 *
	 * @return int
	 */
	private static function autoload_size() {
		$bytes = 0;
		foreach ( wp_load_alloptions() as $name => $value ) {
			$bytes += strlen( (string) $name ) + ( is_scalar( $value ) ? strlen( (string) $value ) : 0 );
		}
		return $bytes;
	}

	/**
	 * Default "Hello world" post and "Sample page" still published.
	 *
	 * @return array
	 */
	private static function sample_content() {
		$found = array();
		foreach ( array( 'hello-world', 'hola-mundo' ) as $slug ) {
			$posts = get_posts(
				array(
					'name'        => $slug,
					'post_type'   => 'post',
					'post_status' => 'publish',
					'numberposts' => 1,
				)
			);
			if ( $posts && false !== stripos( $posts[0]->post_content, 'wordpress' ) ) {
				$found[] = array(
					'id'    => (int) $posts[0]->ID,
					'title' => get_the_title( $posts[0] ),
					'url'   => get_permalink( $posts[0] ),
				);
			}
		}
		foreach ( array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status && preg_match( '/wordpress|example|ejemplo/i', $page->post_content ) ) {
				$found[] = array(
					'id'    => (int) $page->ID,
					'title' => get_the_title( $page ),
					'url'   => get_permalink( $page ),
				);
			}
		}
		return $found;
	}

	/**
	 * Default category info.
	 *
	 * @return array|null
	 */
	private static function uncategorized() {
		$term = get_term( (int) get_option( 'default_category' ), 'category' );
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$default = in_array( $term->slug, array( 'uncategorized', 'sin-categoria', 'sin-categorizar', 'general-2' ), true )
			|| in_array( strtolower( $term->name ), array( 'uncategorized', 'sin categoría', 'sin categoria', 'sin categorizar' ), true );
		return array(
			'id'           => (int) $term->term_id,
			'name'         => $term->name,
			'count'        => (int) $term->count,
			'default_name' => $default,
		);
	}

	/**
	 * Published content counts.
	 *
	 * @return array
	 */
	private static function counts() {
		$counts = array();
		foreach ( array( 'post', 'page', 'product' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				$c                = wp_count_posts( $type );
				$counts[ $type ] = isset( $c->publish ) ? (int) $c->publish : 0;
			}
		}
		return $counts;
	}

	/**
	 * Posts published in the last 90 days.
	 *
	 * @return int
	 */
	private static function recent_posts() {
		$q = new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'date_query'          => array( array( 'after' => '90 days ago' ) ),
				'fields'              => 'ids',
				'posts_per_page'      => 1,
				'ignore_sticky_posts' => true,
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * Date of the latest post.
	 *
	 * @return int
	 */
	private static function last_post_time() {
		$posts = get_posts(
			array(
				'numberposts' => 1,
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);
		return $posts ? (int) get_post_time( 'U', true, $posts[0] ) : 0;
	}

	/**
	 * Posts not updated in two years.
	 *
	 * @return array
	 */
	private static function outdated_posts() {
		$q     = new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'date_query'          => array(
					array(
						'column' => 'post_modified_gmt',
						'before' => '2 years ago',
					),
				),
				'fields'              => 'ids',
				'posts_per_page'      => 25,
				'orderby'             => 'modified',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
			)
		);
		$items = array();
		foreach ( $q->posts as $id ) {
			$items[] = array(
				'id'       => (int) $id,
				'title'    => get_the_title( $id ),
				'url'      => get_permalink( $id ),
				'modified' => (int) get_post_modified_time( 'U', true, $id ),
			);
		}
		return array(
			'count' => (int) $q->found_posts,
			'items' => $items,
		);
	}

	/**
	 * Alt text and file size of the media library (latest 3,000 images).
	 *
	 * @return array
	 */
	private static function media() {
		$q     = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'image',
				'posts_per_page'         => 3000,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'update_post_term_cache' => false,
			)
		);
		$ids   = array_map( 'intval', $q->posts );
		$total = (int) $q->found_posts;
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}
		$no_alt       = 0;
		$no_alt_items = array();
		$large        = 0;
		$large_items  = array();
		foreach ( $ids as $id ) {
			$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( '' === $alt ) {
				++$no_alt;
				if ( count( $no_alt_items ) < 30 ) {
					$no_alt_items[] = $id;
				}
			}
			$meta = wp_get_attachment_metadata( $id );
			$size = is_array( $meta ) && isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0;
			if ( $size > 1024 * 1024 ) {
				++$large;
				if ( count( $large_items ) < 30 ) {
					$large_items[ $id ] = $size;
				}
			}
		}
		$describe = static function ( $id ) {
			return array(
				'id'    => (int) $id,
				'title' => get_the_title( $id ),
				'url'   => (string) wp_get_attachment_url( $id ),
			);
		};
		$large_out = array();
		foreach ( $large_items as $id => $size ) {
			$row         = $describe( $id );
			$row['size'] = $size;
			$large_out[] = $row;
		}
		return array(
			'total'        => $total,
			'scanned'      => count( $ids ),
			'no_alt'       => $no_alt,
			'no_alt_items' => array_map( $describe, $no_alt_items ),
			'large'        => $large,
			'large_items'  => $large_out,
		);
	}

	/**
	 * Published posts without a featured image.
	 *
	 * @return array|null
	 */
	private static function posts_without_thumbnail() {
		$counts = wp_count_posts( 'post' );
		$total  = isset( $counts->publish ) ? (int) $counts->publish : 0;
		if ( 0 === $total ) {
			return null;
		}
		$q     = new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => 25,
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One count query per audit, run on demand by an administrator.
				'meta_query'          => array(
					array(
						'key'     => '_thumbnail_id',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$items = array();
		foreach ( $q->posts as $id ) {
			$items[] = array(
				'id'    => (int) $id,
				'title' => get_the_title( $id ),
				'url'   => get_permalink( $id ),
			);
		}
		return array(
			'total' => $total,
			'count' => (int) $q->found_posts,
			'items' => $items,
		);
	}

	/**
	 * Tags used by one post or fewer.
	 *
	 * @return array
	 */
	private static function thin_tags() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'hide_empty' => true,
				'number'     => 2000,
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array(
				'total'  => 0,
				'thin'   => 0,
				'sample' => '',
			);
		}
		$thin = array();
		foreach ( $terms as $term ) {
			if ( (int) $term->count <= 1 ) {
				$thin[] = $term;
			}
		}
		$sample = '';
		if ( $thin ) {
			$link   = get_term_link( $thin[0] );
			$sample = is_wp_error( $link ) ? '' : $link;
		}
		return array(
			'total'  => count( $terms ),
			'thin'   => count( $thin ),
			'sample' => $sample,
		);
	}

	/**
	 * Attachment pages setting and a sample URL.
	 *
	 * @return array
	 */
	private static function attachment_pages() {
		$option = get_option( 'wp_attachment_pages_enabled', null );
		$sample = '';
		$items  = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'numberposts'    => 1,
			)
		);
		if ( $items ) {
			$sample = (string) get_attachment_link( $items[0]->ID );
		}
		return array(
			'enabled' => null === $option ? null : (bool) (int) $option,
			'sample'  => $sample,
		);
	}

	/**
	 * WooCommerce catalog facts (latest 1,000 products).
	 *
	 * @return array
	 */
	private static function woocommerce() {
		$data = array(
			'products'       => 0,
			'scanned'        => 0,
			'short_desc'     => 0,
			'short_items'    => array(),
			'no_image'       => 0,
			'no_image_items' => array(),
			'outofstock'     => 0,
			'cats'           => 0,
			'cats_no_desc'   => 0,
			'cats_items'     => array(),
			'pages'          => array(),
		);
		$q    = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'posts_per_page'         => 1000,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'update_post_term_cache' => false,
			)
		);

		$data['products'] = (int) $q->found_posts;
		$data['scanned']  = count( $q->posts );
		foreach ( $q->posts as $product ) {
			$text  = wp_strip_all_tags( self::strip_shortcode_tags( $product->post_content . ' ' . $product->post_excerpt ) );
			$words = CXSEO_Html::count_words( $text );
			$row   = array(
				'id'    => (int) $product->ID,
				'title' => get_the_title( $product ),
				'url'   => get_permalink( $product ),
			);
			if ( $words < 50 ) {
				++$data['short_desc'];
				if ( count( $data['short_items'] ) < 30 ) {
					$row['words']          = $words;
					$data['short_items'][] = $row;
				}
			}
			if ( (int) get_post_meta( $product->ID, '_thumbnail_id', true ) <= 0 ) {
				++$data['no_image'];
				if ( count( $data['no_image_items'] ) < 30 ) {
					unset( $row['words'] );
					$data['no_image_items'][] = $row;
				}
			}
			if ( 'outofstock' === get_post_meta( $product->ID, '_stock_status', true ) ) {
				++$data['outofstock'];
			}
		}

		$cats = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => 500,
			)
		);
		if ( ! is_wp_error( $cats ) ) {
			$data['cats'] = count( $cats );
			foreach ( $cats as $cat ) {
				if ( '' === trim( wp_strip_all_tags( $cat->description ) ) ) {
					++$data['cats_no_desc'];
					if ( count( $data['cats_items'] ) < 30 ) {
						$link                 = get_term_link( $cat );
						$data['cats_items'][] = array(
							'term'  => (int) $cat->term_id,
							'title' => $cat->name,
							'url'   => is_wp_error( $link ) ? '' : $link,
						);
					}
				}
			}
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $key ) {
				$id = (int) wc_get_page_id( $key );
				if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
					$data['pages'][ $key ] = get_permalink( $id );
				}
			}
		}
		return $data;
	}

	/**
	 * Removes shortcode tags but keeps the text they wrap (page builders).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function strip_shortcode_tags( $content ) {
		return (string) preg_replace( '/\[\/?[a-zA-Z0-9_\-]+[^\]]*\]/', ' ', (string) $content );
	}

	/**
	 * URLs to crawl when the site has no usable sitemap.
	 *
	 * @param int $max Maximum URLs.
	 * @return string[]
	 */
	public static function fallback_urls( $max ) {
		$urls  = array();
		$types = array_values( array_intersect( array( 'page', 'post', 'product' ), get_post_types( array( 'public' => true ) ) ) );
		$per   = max( 5, (int) ceil( $max / max( 1, count( $types ) ) ) );
		foreach ( $types as $type ) {
			$ids = get_posts(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'numberposts'  => $per,
					'fields'       => 'ids',
					'orderby'      => 'modified',
					'order'        => 'DESC',
					'has_password' => false,
				)
			);
			foreach ( $ids as $id ) {
				$urls[] = get_permalink( $id );
			}
		}
		return $urls;
	}
}
