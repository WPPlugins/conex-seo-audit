<?php
/**
 * HTML analysis: extracts the SEO signals of a rendered page.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parses HTML the way a crawler reads it.
 */
class CXSEO_Html {

	/**
	 * Phrases that usually come from injected SEO spam.
	 *
	 * @var string[]
	 */
	private static $spam_terms = array( 'viagra', 'cialis', 'levitra', 'casino online', 'online casino', 'slot gacor', 'judi online', 'replica watches', 'payday loan', 'cheap jerseys', 'essay writing service' );

	/**
	 * Empty result structure.
	 *
	 * @return array
	 */
	private static function blank() {
		return array(
			'title'             => null,
			'title_count'       => 0,
			'desc'              => null,
			'desc_count'        => 0,
			'robots'            => '',
			'canonical'         => '',
			'canonical_count'   => 0,
			'h1'                => array(),
			'h2'                => 0,
			'lang'              => '',
			'viewport'          => '',
			'charset'           => false,
			'og'                => array(),
			'twitter'           => '',
			'hreflang'          => 0,
			'verify'            => array(),
			'schema_types'      => array(),
			'schema_blocks'     => 0,
			'schema_errors'     => 0,
			'product'           => false,
			'product_offer'     => false,
			'product_ids'       => false,
			'org'               => false,
			'org_logo'          => false,
			'org_sameas'        => false,
			'article'           => false,
			'breadcrumb'        => false,
			'website'           => false,
			'img_total'         => 0,
			'img_no_alt'        => 0,
			'img_no_alt_src'    => array(),
			'img_empty_alt'     => 0,
			'img_no_dims'       => 0,
			'img_lazy'          => 0,
			'img_srcs'          => array(),
			'picture_modern'    => 0,
			'links_internal'    => array(),
			'links_int_total'   => 0,
			'links_content_int' => 0,
			'links_external'    => 0,
			'links_nofollow'    => 0,
			'links_int_http'    => 0,
			'empty_anchor'      => 0,
			'empty_anchor_ex'   => '',
			'scripts'           => 0,
			'blocking_scripts'  => 0,
			'styles'            => 0,
			'blocking_styles'   => 0,
			'assets'            => array(),
			'words'             => 0,
			'words_all'         => 0,
			'dom_nodes'         => 0,
			'type'              => 'other',
			'post_id'           => 0,
			'icon'              => false,
			'mixed'             => 0,
			'mixed_ex'          => '',
			'php_errors'        => 0,
			'spam'              => array(),
			'bytes'             => 0,
		);
	}

	/**
	 * Parses a page.
	 *
	 * @param string   $html     Raw HTML.
	 * @param string   $page_url Final URL of the page.
	 * @param string[] $hosts    Hosts considered internal.
	 * @return array
	 */
	public static function parse( $html, $page_url, array $hosts ) {
		$d          = self::blank();
		$d['bytes'] = strlen( $html );
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return $d;
		}

		$d['php_errors'] = (int) preg_match_all( '#<b>(?:Warning|Notice|Deprecated|Fatal error|Parse error)</b>:.{0,500}? on line <b>\d+</b>#is', $html );

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xp    = new DOMXPath( $dom );
		$https = 0 === stripos( $page_url, 'https://' );
		$base  = $page_url;
		$bnode = $xp->query( '//base[@href]' )->item( 0 );
		if ( $bnode instanceof DOMElement ) {
			$base = self::absolute( $bnode->getAttribute( 'href' ), $page_url );
		}

		$d['dom_nodes'] = $dom->getElementsByTagName( '*' )->length;

		$html_el = $dom->getElementsByTagName( 'html' )->item( 0 );
		if ( $html_el instanceof DOMElement ) {
			$d['lang'] = trim( $html_el->getAttribute( 'lang' ) );
		}

		foreach ( $xp->query( '//title[not(ancestor::svg)]' ) as $node ) {
			++$d['title_count'];
			if ( null === $d['title'] ) {
				$d['title'] = self::clean( $node->textContent );
			}
		}

		self::parse_meta( $dom, $d );
		self::parse_link_tags( $dom, $d, $base, $hosts, $https );
		self::parse_scripts( $dom, $d, $base, $hosts, $https );
		self::parse_microdata( $xp, $d );
		self::parse_images( $dom, $d, $base, $https );
		self::parse_anchors( $dom, $d, $base, $hosts, $https );

		foreach ( $dom->getElementsByTagName( 'h1' ) as $h ) {
			if ( self::has_ancestor( $h, array( 'noscript', 'template' ) ) ) {
				continue;
			}
			$d['h1'][] = function_exists( 'mb_substr' ) ? mb_substr( self::clean( $h->textContent ), 0, 120 ) : substr( self::clean( $h->textContent ), 0, 120 );
		}
		$d['h2'] = $dom->getElementsByTagName( 'h2' )->length;

		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( $body instanceof DOMElement ) {
			self::parse_body_class( $body->getAttribute( 'class' ), $d );

			$all = '';
			foreach ( $xp->query( './/text()[not(ancestor::script)][not(ancestor::style)][not(ancestor::noscript)][not(ancestor::template)]', $body ) as $t ) {
				$all .= ' ' . $t->nodeValue;
			}
			$d['words_all'] = self::count_words( $all );
			$lower          = function_exists( 'mb_strtolower' ) ? mb_strtolower( $all ) : strtolower( $all );
			foreach ( self::$spam_terms as $term ) {
				if ( preg_match( '/\b' . preg_quote( $term, '/' ) . '\b/u', $lower ) ) {
					$d['spam'][] = $term;
				}
			}
		}

		self::parse_main_content( $xp, $dom, $d, $base, $hosts );

		return $d;
	}

	/**
	 * Meta tags.
	 *
	 * @param DOMDocument $dom DOM.
	 * @param array       $d   Result (by reference).
	 */
	private static function parse_meta( $dom, &$d ) {
		$og_keys = array( 'og:title', 'og:description', 'og:image', 'og:type', 'og:url', 'og:site_name', 'og:locale' );
		foreach ( $dom->getElementsByTagName( 'meta' ) as $m ) {
			$name    = strtolower( trim( $m->getAttribute( 'name' ) ) );
			$prop    = strtolower( trim( $m->getAttribute( 'property' ) ) );
			$content = trim( $m->getAttribute( 'content' ) );
			if ( $m->hasAttribute( 'charset' ) ) {
				$d['charset'] = true;
			}
			if ( 'content-type' === strtolower( $m->getAttribute( 'http-equiv' ) ) && false !== stripos( $content, 'charset' ) ) {
				$d['charset'] = true;
			}
			switch ( $name ) {
				case 'description':
					++$d['desc_count'];
					if ( null === $d['desc'] ) {
						$d['desc'] = self::clean( $content );
					}
					break;
				case 'robots':
				case 'googlebot':
					$d['robots'] .= ' ' . strtolower( $content );
					break;
				case 'viewport':
					$d['viewport'] = self::cut( $content, 200 );
					break;
				case 'twitter:card':
					$d['twitter'] = self::cut( $content, 40 );
					break;
				case 'google-site-verification':
					$d['verify'][] = 'Google';
					break;
				case 'msvalidate.01':
					$d['verify'][] = 'Bing';
					break;
				case 'yandex-verification':
					$d['verify'][] = 'Yandex';
					break;
			}
			if ( 'twitter:card' === $prop && '' === $d['twitter'] ) {
				$d['twitter'] = self::cut( $content, 40 );
			}
			$key = '' !== $prop ? $prop : $name;
			if ( in_array( $key, $og_keys, true ) && '' !== $content && ! isset( $d['og'][ $key ] ) ) {
				$d['og'][ $key ] = self::cut( $content, 300 );
			}
		}
		$d['robots'] = trim( $d['robots'] );
		$d['verify'] = array_values( array_unique( $d['verify'] ) );
	}

	/**
	 * <link> elements: canonical, icons, hreflang, stylesheets.
	 *
	 * @param DOMDocument $dom   DOM.
	 * @param array       $d     Result.
	 * @param string      $base  Base URL.
	 * @param string[]    $hosts Internal hosts.
	 * @param bool        $https Page served over HTTPS.
	 */
	private static function parse_link_tags( $dom, &$d, $base, $hosts, $https ) {
		foreach ( $dom->getElementsByTagName( 'link' ) as $l ) {
			$rel  = ' ' . strtolower( (string) preg_replace( '/\s+/', ' ', $l->getAttribute( 'rel' ) ) ) . ' ';
			$href = trim( $l->getAttribute( 'href' ) );
			if ( false !== strpos( $rel, ' canonical ' ) ) {
				++$d['canonical_count'];
				if ( '' === $d['canonical'] && '' !== $href ) {
					$d['canonical'] = self::absolute( $href, $base );
				}
			}
			if ( false !== strpos( $rel, ' icon ' ) || false !== strpos( $rel, ' apple-touch-icon ' ) ) {
				$d['icon'] = true;
			}
			if ( false !== strpos( $rel, ' alternate ' ) && $l->hasAttribute( 'hreflang' ) ) {
				++$d['hreflang'];
			}
			if ( false !== strpos( $rel, ' stylesheet ' ) && '' !== $href ) {
				++$d['styles'];
				$media = strtolower( trim( $l->getAttribute( 'media' ) ) );
				if ( 'print' !== $media && self::has_ancestor( $l, array( 'head' ) ) ) {
					++$d['blocking_styles'];
				}
				self::add_asset( $d, $href, $base, $hosts );
				self::check_mixed( $d, $href, $base, $https );
			}
		}
	}

	/**
	 * Scripts and JSON-LD.
	 *
	 * @param DOMDocument $dom   DOM.
	 * @param array       $d     Result.
	 * @param string      $base  Base URL.
	 * @param string[]    $hosts Internal hosts.
	 * @param bool        $https HTTPS page.
	 */
	private static function parse_scripts( $dom, &$d, $base, $hosts, $https ) {
		$executable = array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript' );
		foreach ( $dom->getElementsByTagName( 'script' ) as $s ) {
			$type = strtolower( trim( $s->getAttribute( 'type' ) ) );
			if ( 'application/ld+json' === $type ) {
				self::parse_jsonld( $s->textContent, $d );
				continue;
			}
			if ( ! $s->hasAttribute( 'src' ) || ! in_array( $type, $executable, true ) ) {
				continue;
			}
			$src = trim( $s->getAttribute( 'src' ) );
			if ( '' === $src ) {
				continue;
			}
			++$d['scripts'];
			if ( 'module' !== $type && ! $s->hasAttribute( 'async' ) && ! $s->hasAttribute( 'defer' ) && self::has_ancestor( $s, array( 'head' ) ) ) {
				++$d['blocking_scripts'];
			}
			self::add_asset( $d, $src, $base, $hosts );
			self::check_mixed( $d, $src, $base, $https );
		}
	}

	/**
	 * JSON-LD block.
	 *
	 * @param string $raw Script content.
	 * @param array  $d   Result.
	 */
	private static function parse_jsonld( $raw, &$d ) {
		++$d['schema_blocks'];
		$json = trim( (string) preg_replace( array( '/^\s*<!--/', '/-->\s*$/', '/^\s*\/\/\s*<!\[CDATA\[/', '/\/\/\s*\]\]>\s*$/' ), '', $raw ) );
		$data = json_decode( $json, true );
		if ( null === $data ) {
			$data = json_decode( (string) preg_replace( '/[\x00-\x1F\x7F]/', ' ', $json ), true );
		}
		if ( ! is_array( $data ) ) {
			++$d['schema_errors'];
			return;
		}
		self::walk_schema( $data, $d, 0 );
	}

	/**
	 * Walks a JSON-LD tree collecting types and rich-result signals.
	 *
	 * @param mixed $node  Node.
	 * @param array $d     Result.
	 * @param int   $depth Depth.
	 */
	private static function walk_schema( $node, &$d, $depth ) {
		if ( ! is_array( $node ) || $depth > 14 ) {
			return;
		}
		if ( isset( $node['@type'] ) ) {
			foreach ( (array) $node['@type'] as $type ) {
				if ( ! is_string( $type ) ) {
					continue;
				}
				$type = (string) preg_replace( '#^https?://schema\.org/#i', '', $type );
				self::note_type( $type, $d );
				if ( in_array( $type, array( 'Product', 'ProductGroup' ), true ) ) {
					$d['product'] = true;
					if ( isset( $node['offers'] ) && self::has_price( $node['offers'] ) ) {
						$d['product_offer'] = true;
					}
					foreach ( array( 'brand', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14', 'mpn', 'isbn' ) as $key ) {
						if ( ! empty( $node[ $key ] ) ) {
							$d['product_ids'] = true;
						}
					}
				}
				if ( self::is_identity_type( $type ) ) {
					$d['org'] = true;
					if ( ! empty( $node['logo'] ) || ( 'Person' === $type && ! empty( $node['image'] ) ) ) {
						$d['org_logo'] = true;
					}
					if ( ! empty( $node['sameAs'] ) ) {
						$d['org_sameas'] = true;
					}
				}
			}
		}
		foreach ( $node as $value ) {
			if ( is_array( $value ) ) {
				self::walk_schema( $value, $d, $depth + 1 );
			}
		}
	}

	/**
	 * Records a schema.org type and its flags.
	 *
	 * @param string $type Type.
	 * @param array  $d    Result.
	 */
	private static function note_type( $type, &$d ) {
		if ( count( $d['schema_types'] ) < 30 && ! in_array( $type, $d['schema_types'], true ) ) {
			$d['schema_types'][] = $type;
		}
		if ( in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Report', 'ScholarlyArticle' ), true ) ) {
			$d['article'] = true;
		}
		if ( 'BreadcrumbList' === $type ) {
			$d['breadcrumb'] = true;
		}
		if ( 'WebSite' === $type ) {
			$d['website'] = true;
		}
	}

	/**
	 * Organization, local business or person types.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	private static function is_identity_type( $type ) {
		$list = array( 'Organization', 'Corporation', 'LocalBusiness', 'OnlineStore', 'OnlineBusiness', 'Store', 'Restaurant', 'FoodEstablishment', 'ProfessionalService', 'NGO', 'EducationalOrganization', 'NewsMediaOrganization', 'SportsOrganization', 'MedicalOrganization', 'Person', 'Brand' );
		if ( in_array( $type, $list, true ) ) {
			return true;
		}
		return (bool) preg_match( '/(Organization|Business|Store|Service|Establishment|Agency|Company)$/', $type );
	}

	/**
	 * Whether an offers node declares a price.
	 *
	 * @param mixed $offers Offers node.
	 * @return bool
	 */
	private static function has_price( $offers ) {
		if ( ! is_array( $offers ) ) {
			return false;
		}
		$list = isset( $offers['@type'] ) || isset( $offers['price'] ) || isset( $offers['lowPrice'] ) ? array( $offers ) : $offers;
		foreach ( $list as $offer ) {
			if ( ! is_array( $offer ) ) {
				continue;
			}
			foreach ( array( 'price', 'lowPrice', 'highPrice' ) as $key ) {
				if ( isset( $offer[ $key ] ) && '' !== $offer[ $key ] ) {
					return true;
				}
			}
			if ( ! empty( $offer['priceSpecification'] ) && is_array( $offer['priceSpecification'] ) ) {
				$spec = isset( $offer['priceSpecification']['price'] ) ? array( $offer['priceSpecification'] ) : $offer['priceSpecification'];
				foreach ( $spec as $s ) {
					if ( is_array( $s ) && isset( $s['price'] ) && '' !== $s['price'] ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Microdata (itemtype) markup.
	 *
	 * @param DOMXPath $xp XPath.
	 * @param array    $d  Result.
	 */
	private static function parse_microdata( $xp, &$d ) {
		foreach ( $xp->query( '//*[@itemtype]' ) as $node ) {
			$parts = preg_split( '#[\s/]+#', trim( $node->getAttribute( 'itemtype' ) ) );
			$type  = is_array( $parts ) ? (string) end( $parts ) : '';
			if ( '' === $type ) {
				continue;
			}
			self::note_type( $type, $d );
			if ( 'Product' === $type ) {
				$d['product'] = true;
				if ( $xp->query( './/*[@itemprop="price" or @itemprop="lowPrice"]', $node )->length ) {
					$d['product_offer'] = true;
				}
				if ( $xp->query( './/*[@itemprop="brand" or @itemprop="gtin" or @itemprop="gtin13" or @itemprop="mpn"]', $node )->length ) {
					$d['product_ids'] = true;
				}
			}
			if ( self::is_identity_type( $type ) ) {
				$d['org'] = true;
				if ( $xp->query( './/*[@itemprop="logo"]', $node )->length ) {
					$d['org_logo'] = true;
				}
			}
		}
	}

	/**
	 * Images.
	 *
	 * @param DOMDocument $dom   DOM.
	 * @param array       $d     Result.
	 * @param string      $base  Base URL.
	 * @param bool        $https HTTPS page.
	 */
	private static function parse_images( $dom, &$d, $base, $https ) {
		foreach ( $dom->getElementsByTagName( 'img' ) as $img ) {
			if ( self::has_ancestor( $img, array( 'noscript', 'template' ) ) ) {
				continue;
			}
			$src = '';
			foreach ( array( 'data-src', 'data-lazy-src', 'data-original', 'src' ) as $attr ) {
				$value = trim( $img->getAttribute( $attr ) );
				if ( '' !== $value && 0 !== strpos( $value, 'data:' ) ) {
					$src = $value;
					break;
				}
			}
			if ( '' === $src ) {
				continue;
			}
			if ( '1' === $img->getAttribute( 'width' ) && '1' === $img->getAttribute( 'height' ) ) {
				continue;
			}
			++$d['img_total'];
			$abs        = self::absolute( $src, $base );
			$decorative = 'presentation' === strtolower( $img->getAttribute( 'role' ) ) || 'true' === strtolower( $img->getAttribute( 'aria-hidden' ) );
			if ( ! $img->hasAttribute( 'alt' ) && ! $decorative ) {
				++$d['img_no_alt'];
				if ( count( $d['img_no_alt_src'] ) < 8 ) {
					$d['img_no_alt_src'][] = self::cut( $abs, 300 );
				}
			} elseif ( $img->hasAttribute( 'alt' ) && '' === trim( $img->getAttribute( 'alt' ) ) ) {
				++$d['img_empty_alt'];
			}
			if ( '' === $img->getAttribute( 'width' ) || '' === $img->getAttribute( 'height' ) ) {
				++$d['img_no_dims'];
			}
			$class = ' ' . strtolower( $img->getAttribute( 'class' ) ) . ' ';
			if ( 'lazy' === strtolower( $img->getAttribute( 'loading' ) ) || $img->hasAttribute( 'data-src' ) || $img->hasAttribute( 'data-lazy-src' ) || false !== strpos( $class, 'lazy' ) ) {
				++$d['img_lazy'];
			}
			$path = strtolower( (string) wp_parse_url( $abs, PHP_URL_PATH ) );
			if ( count( $d['img_srcs'] ) < 15 && ! in_array( $abs, $d['img_srcs'], true ) && ! preg_match( '/\.svgz?$/', $path ) ) {
				$d['img_srcs'][] = $abs;
			}
			self::check_mixed( $d, $abs, $base, $https );
		}
		foreach ( $dom->getElementsByTagName( 'source' ) as $source ) {
			$type = strtolower( $source->getAttribute( 'type' ) );
			if ( 'image/webp' === $type || 'image/avif' === $type ) {
				++$d['picture_modern'];
			}
			$src = trim( $source->getAttribute( 'src' ) );
			if ( '' !== $src ) {
				self::check_mixed( $d, $src, $base, $https );
			}
		}
		foreach ( array( 'iframe', 'video', 'audio', 'embed' ) as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $node ) {
				$src = trim( $node->getAttribute( 'src' ) );
				if ( '' !== $src ) {
					self::check_mixed( $d, $src, $base, $https );
				}
			}
		}
	}

	/**
	 * Anchors.
	 *
	 * @param DOMDocument $dom   DOM.
	 * @param array       $d     Result.
	 * @param string      $base  Base URL.
	 * @param string[]    $hosts Internal hosts.
	 * @param bool        $https HTTPS page.
	 */
	private static function parse_anchors( $dom, &$d, $base, $hosts, $https ) {
		$internal = array();
		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			if ( self::has_ancestor( $a, array( 'noscript', 'template' ) ) ) {
				continue;
			}
			$abs = self::link_target( $a, $base );
			if ( '' === $abs ) {
				continue;
			}
			if ( ! self::anchor_has_text( $a ) ) {
				++$d['empty_anchor'];
				if ( '' === $d['empty_anchor_ex'] ) {
					$d['empty_anchor_ex'] = self::cut( $abs, 300 );
				}
			}
			$host = strtolower( (string) wp_parse_url( $abs, PHP_URL_HOST ) );
			if ( in_array( $host, $hosts, true ) ) {
				++$d['links_int_total'];
				if ( count( $internal ) < 400 ) {
					$internal[ self::normalize( $abs ) ] = true;
				}
				if ( false !== strpos( ' ' . strtolower( $a->getAttribute( 'rel' ) ) . ' ', ' nofollow ' ) && ! self::is_action_url( $abs ) ) {
					++$d['links_nofollow'];
				}
				if ( $https && 0 === stripos( $abs, 'http://' ) ) {
					++$d['links_int_http'];
				}
			} else {
				++$d['links_external'];
			}
		}
		$d['links_internal'] = array_keys( $internal );
	}

	/**
	 * URLs that perform actions (add to cart, log out, admin) rather than show content.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_action_url( $url ) {
		return (bool) preg_match( '#/wp-admin/|/wp-login\.php|/xmlrpc\.php|/wp-json/|[?&](add-to-cart|add_to_wishlist|remove_item|action|_wpnonce|replytocom|customize_changeset_uuid|share|nocache)=#i', $url );
	}

	/**
	 * Absolute HTTP(S) target of an anchor, or '' when it is not a crawlable link.
	 *
	 * @param DOMElement $a    Anchor.
	 * @param string     $base Base URL.
	 * @return string
	 */
	private static function link_target( $a, $base ) {
		$href = trim( $a->getAttribute( 'href' ) );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}
		if ( preg_match( '#^(mailto|tel|javascript|sms|whatsapp|callto|skype|data|fax|geo|maps|intent):#i', $href ) ) {
			return '';
		}
		$abs    = self::absolute( $href, $base );
		$scheme = strtolower( (string) wp_parse_url( $abs, PHP_URL_SCHEME ) );
		$host   = (string) wp_parse_url( $abs, PHP_URL_HOST );
		if ( '' === $host || ( 'http' !== $scheme && 'https' !== $scheme ) ) {
			return '';
		}
		$hash = strpos( $abs, '#' );
		return false === $hash ? $abs : substr( $abs, 0, $hash );
	}

	/**
	 * Whether an anchor has an accessible name.
	 *
	 * @param DOMElement $a Anchor.
	 * @return bool
	 */
	private static function anchor_has_text( $a ) {
		if ( '' !== self::clean( $a->textContent ) ) {
			return true;
		}
		if ( '' !== trim( $a->getAttribute( 'aria-label' ) ) || '' !== trim( $a->getAttribute( 'title' ) ) ) {
			return true;
		}
		foreach ( $a->getElementsByTagName( 'img' ) as $img ) {
			if ( '' !== trim( $img->getAttribute( 'alt' ) ) ) {
				return true;
			}
		}
		foreach ( $a->getElementsByTagName( '*' ) as $child ) {
			if ( '' !== trim( $child->getAttribute( 'aria-label' ) ) || '' !== trim( $child->getAttribute( 'title' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Body classes added by WordPress tell the type of page and its ID.
	 *
	 * @param string $class Class attribute.
	 * @param array  $d     Result.
	 */
	private static function parse_body_class( $class, &$d ) {
		$c = ' ' . strtolower( (string) preg_replace( '/\s+/', ' ', $class ) ) . ' ';
		if ( preg_match( '/ (?:postid|page-id)-(\d+) /', $c, $m ) ) {
			$d['post_id'] = (int) $m[1];
		}
		if ( false !== strpos( $c, ' home ' ) ) {
			$d['type'] = 'home';
		} elseif ( false !== strpos( $c, ' single-product ' ) ) {
			$d['type'] = 'product';
		} elseif ( false !== strpos( $c, ' single-post ' ) ) {
			$d['type'] = 'post';
		} elseif ( false !== strpos( $c, ' page ' ) ) {
			$d['type'] = 'page';
		} elseif ( false !== strpos( $c, ' single ' ) ) {
			$d['type'] = 'single';
		} elseif ( false !== strpos( $c, ' archive ' ) || false !== strpos( $c, ' blog ' ) || false !== strpos( $c, ' search ' ) ) {
			$d['type'] = 'archive';
		}
	}

	/**
	 * Word count and links of the main content area (without header, menus and footer).
	 *
	 * @param DOMXPath    $xp    XPath.
	 * @param DOMDocument $dom   DOM.
	 * @param array       $d     Result.
	 * @param string      $base  Base URL.
	 * @param string[]    $hosts Internal hosts.
	 */
	private static function parse_main_content( $xp, $dom, &$d, $base, $hosts ) {
		$root = $xp->query( '//main | //*[@role="main"]' )->item( 0 );
		if ( $root instanceof DOMElement ) {
			$strip = './/script|.//style|.//noscript|.//template|.//svg|.//nav|.//form|.//iframe|.//select';
		} else {
			$root  = $dom->getElementsByTagName( 'body' )->item( 0 );
			$strip = './/script|.//style|.//noscript|.//template|.//svg|.//nav|.//aside|.//form|.//iframe|.//select|.//header[not(ancestor::article)]|.//footer[not(ancestor::article)]';
		}
		if ( ! $root instanceof DOMElement ) {
			return;
		}
		$remove = array();
		foreach ( $xp->query( $strip, $root ) as $node ) {
			$remove[] = $node;
		}
		foreach ( $remove as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
		$text = '';
		foreach ( $xp->query( './/text()', $root ) as $t ) {
			$text .= ' ' . $t->nodeValue;
		}
		$d['words'] = self::count_words( $text );
		foreach ( $xp->query( './/a[@href]', $root ) as $a ) {
			$abs = self::link_target( $a, $base );
			if ( '' !== $abs && in_array( strtolower( (string) wp_parse_url( $abs, PHP_URL_HOST ) ), $hosts, true ) ) {
				++$d['links_content_int'];
			}
		}
	}

	/**
	 * Keeps a few same-host CSS/JS URLs to test browser caching.
	 *
	 * @param array    $d     Result.
	 * @param string   $src   Asset URL.
	 * @param string   $base  Base URL.
	 * @param string[] $hosts Internal hosts.
	 */
	private static function add_asset( &$d, $src, $base, $hosts ) {
		if ( count( $d['assets'] ) >= 3 ) {
			return;
		}
		$abs = self::absolute( $src, $base );
		if ( in_array( strtolower( (string) wp_parse_url( $abs, PHP_URL_HOST ) ), $hosts, true ) ) {
			$d['assets'][] = $abs;
		}
	}

	/**
	 * Counts http:// resources loaded from an https:// page.
	 *
	 * @param array  $d     Result.
	 * @param string $src   Resource URL.
	 * @param string $base  Base URL.
	 * @param bool   $https HTTPS page.
	 */
	private static function check_mixed( &$d, $src, $base, $https ) {
		if ( ! $https ) {
			return;
		}
		$abs = self::absolute( $src, $base );
		if ( 0 === stripos( $abs, 'http://' ) ) {
			++$d['mixed'];
			if ( '' === $d['mixed_ex'] ) {
				$d['mixed_ex'] = self::cut( $abs, 300 );
			}
		}
	}

	/**
	 * Whether a node is inside one of the given elements.
	 *
	 * @param DOMNode  $node Node.
	 * @param string[] $tags Lower-case tag names.
	 * @return bool
	 */
	private static function has_ancestor( $node, $tags ) {
		$parent = $node->parentNode;
		while ( $parent instanceof DOMElement ) {
			if ( in_array( strtolower( $parent->nodeName ), $tags, true ) ) {
				return true;
			}
			$parent = $parent->parentNode;
		}
		return false;
	}

	/**
	 * Counts words in any language.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function count_words( $text ) {
		$count = preg_match_all( '/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u', (string) $text );
		return false === $count ? 0 : (int) $count;
	}

	/**
	 * Collapses whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $text ) );
	}

	/**
	 * Resolves a reference against a base URL (RFC 3986, simplified).
	 *
	 * @param string $href Reference.
	 * @param string $base Base URL.
	 * @return string
	 */
	public static function absolute( $href, $base ) {
		$href = trim( (string) $href );
		if ( '' === $href ) {
			return $base;
		}
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $href ) ) {
			return $href;
		}
		$b = wp_parse_url( $base );
		if ( ! is_array( $b ) || empty( $b['host'] ) ) {
			return $href;
		}
		$scheme = isset( $b['scheme'] ) ? $b['scheme'] : 'https';
		if ( 0 === strpos( $href, '//' ) ) {
			return $scheme . ':' . $href;
		}
		$origin = $scheme . '://' . $b['host'] . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );
		$bpath  = isset( $b['path'] ) && '' !== $b['path'] ? $b['path'] : '/';
		if ( '?' === $href[0] ) {
			return $origin . $bpath . $href;
		}
		if ( '#' === $href[0] ) {
			return $origin . $bpath . ( isset( $b['query'] ) ? '?' . $b['query'] : '' ) . $href;
		}
		$path   = '/' === $href[0] ? $href : substr( $bpath, 0, strrpos( $bpath, '/' ) + 1 ) . $href;
		$cut    = strcspn( $path, '?#' );
		$suffix = (string) substr( $path, $cut );
		$path   = self::remove_dot_segments( substr( $path, 0, $cut ) );
		return $origin . $path . $suffix;
	}

	/**
	 * Removes ./ and ../ segments.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function remove_dot_segments( $path ) {
		$segments = explode( '/', $path );
		$out      = array();
		$last     = count( $segments ) - 1;
		foreach ( $segments as $i => $seg ) {
			if ( '..' === $seg ) {
				if ( count( $out ) > 1 ) {
					array_pop( $out );
				}
				if ( $i === $last ) {
					$out[] = '';
				}
			} elseif ( '.' === $seg ) {
				if ( $i === $last ) {
					$out[] = '';
				}
			} else {
				$out[] = $seg;
			}
		}
		$result = implode( '/', $out );
		if ( '' === $result ) {
			return '/';
		}
		return '/' === $result[0] ? $result : '/' . $result;
	}

	/**
	 * Truncates text to a number of bytes without breaking UTF-8 characters.
	 *
	 * @param string $text  Text.
	 * @param int    $bytes Maximum bytes.
	 * @return string
	 */
	public static function cut( $text, $bytes ) {
		$text = (string) $text;
		if ( strlen( $text ) > $bytes ) {
			$text = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, $bytes, 'UTF-8' ) : substr( $text, 0, $bytes );
		}
		return wp_check_invalid_utf8( $text, true );
	}

	/**
	 * Short, stable key for a normalized URL (keeps the saved progress small).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function key( $url ) {
		return substr( md5( self::normalize( $url ) ), 0, 14 );
	}

	/**
	 * Canonical form of a URL used to compare addresses.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize( $url ) {
		$p = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $p ) || empty( $p['host'] ) ) {
			return (string) $url;
		}
		$scheme = isset( $p['scheme'] ) ? strtolower( $p['scheme'] ) : 'http';
		$port   = '';
		if ( isset( $p['port'] ) && ! ( ( 'http' === $scheme && 80 === (int) $p['port'] ) || ( 'https' === $scheme && 443 === (int) $p['port'] ) ) ) {
			$port = ':' . (int) $p['port'];
		}
		$path  = isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/';
		$query = isset( $p['query'] ) && '' !== $p['query'] ? '?' . $p['query'] : '';
		return $scheme . '://' . strtolower( $p['host'] ) . $port . $path . $query;
	}
}
