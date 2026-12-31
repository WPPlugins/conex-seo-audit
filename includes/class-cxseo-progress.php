<?php
/**
 * Progress over time: snapshots, comparisons, ignored indicators and the action plan.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compares analyses and decides what to improve next.
 */
class CXSEO_Progress {

	/**
	 * Analyses kept for comparison.
	 */
	const MAX_SNAPSHOTS = 12;

	/**
	 * Score change, in points, that counts as a real change of an indicator.
	 */
	const MIN_CHANGE = 5;

	/* ------------------------------------------------------------------ */
	/* Ignored indicators                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Ignored indicators.
	 *
	 * @return array Check ID => time.
	 */
	public static function ignored() {
		$saved = get_option( 'cxseo_ignored', array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Indicators that decide whether the site can appear in search engines cannot be hidden.
	 *
	 * @param array $check Check.
	 * @return bool
	 */
	public static function is_essential( $check ) {
		return ! empty( $check['blocker'] ) || ! empty( $check['ceiling'] );
	}

	/**
	 * Whether the "Ignore" button makes sense for an indicator.
	 *
	 * @param array $check Check.
	 * @return bool
	 */
	public static function can_ignore( $check ) {
		return in_array( $check['status'], array( 'warning', 'critical' ), true ) && ! self::is_essential( $check );
	}

	/**
	 * Ignores or restores an indicator and recalculates the current report.
	 *
	 * @param string $id     Check ID.
	 * @param bool   $ignore Whether to ignore it.
	 * @return array|null Updated report, or null when the indicator is not valid.
	 */
	public static function set_ignored( $id, $ignore ) {
		$report = get_option( 'cxseo_report' );
		$check  = is_array( $report ) ? self::find( $report, $id ) : null;
		$list   = self::ignored();
		if ( $ignore ) {
			if ( ! $check || ! self::can_ignore( $check ) ) {
				return null;
			}
			$list[ $id ] = time();
		} else {
			if ( ! isset( $list[ $id ] ) ) {
				return null;
			}
			unset( $list[ $id ] );
		}
		update_option( 'cxseo_ignored', $list, false );
		if ( ! is_array( $report ) ) {
			return null;
		}
		$report = CXSEO_Checks::finalize( $report );
		update_option( 'cxseo_report', $report, false );
		self::update_last( $report );
		return $report;
	}

	/**
	 * Finds an indicator in a report.
	 *
	 * @param array  $report Report.
	 * @param string $id     Check ID.
	 * @return array|null
	 */
	public static function find( $report, $id ) {
		foreach ( $report['categories'] as $cat ) {
			foreach ( $cat['checks'] as $check ) {
				if ( $check['id'] === $id ) {
					return $check;
				}
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Snapshots                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Saved snapshots, oldest first.
	 *
	 * @return array
	 */
	public static function snapshots() {
		$saved = get_option( 'cxseo_snapshots', array() );
		return is_array( $saved ) ? array_values( $saved ) : array();
	}

	/**
	 * Compact copy of a report with what a comparison needs.
	 *
	 * @param array $report Report.
	 * @return array
	 */
	private static function snapshot( $report ) {
		$checks = array();
		foreach ( $report['categories'] as $cat_id => $cat ) {
			foreach ( $cat['checks'] as $check ) {
				if ( null === $check['score'] ) {
					continue;
				}
				$checks[ $check['id'] ] = array(
					$cat_id,
					$check['status'],
					(int) $check['score'],
					(int) $check['weight'],
					empty( $check['blocker'] ) ? 0 : 1,
					empty( $check['ceiling'] ) ? 0 : (int) $check['ceiling'],
				);
			}
		}
		return array(
			't'   => (int) $report['time'],
			'n'   => (int) $report['crawled'],
			'psi' => empty( $report['psi_time'] ) ? 0 : 1,
			'c'   => $checks,
		);
	}

	/**
	 * Saves the snapshot of a new analysis.
	 *
	 * @param array      $report   New report.
	 * @param array|null $previous Report it replaces (used once, when updating from version 1.0).
	 */
	public static function add( $report, $previous = null ) {
		$list = self::snapshots();
		if ( ! $list && is_array( $previous ) && ! empty( $previous['categories'] ) ) {
			$list[] = self::snapshot( $previous );
		}
		$list[] = self::snapshot( $report );
		update_option( 'cxseo_snapshots', array_slice( $list, -self::MAX_SNAPSHOTS ), false );
	}

	/**
	 * Refreshes the last snapshot and the last point of the history after the report is recalculated.
	 *
	 * @param array $report Report.
	 */
	public static function update_last( $report ) {
		$list = self::snapshots();
		if ( $list ) {
			$last = count( $list ) - 1;
			if ( (int) $list[ $last ]['t'] === (int) $report['time'] ) {
				$list[ $last ] = self::snapshot( $report );
				update_option( 'cxseo_snapshots', $list, false );
			}
		}
		$history = get_option( 'cxseo_history', array() );
		if ( is_array( $history ) && $history ) {
			$last                  = count( $history ) - 1;
			$history[ $last ]['s'] = (int) $report['score'];
			update_option( 'cxseo_history', $history, false );
		}
	}

	/**
	 * Snapshots older than a report, newest first.
	 *
	 * @param array $report Report.
	 * @return array
	 */
	public static function earlier( $report ) {
		$out = array();
		foreach ( array_reverse( self::snapshots() ) as $snap ) {
			if ( (int) $snap['t'] < (int) $report['time'] ) {
				$out[] = $snap;
			}
		}
		return $out;
	}

	/**
	 * Score of a snapshot with the indicators ignored today, so both sides are measured alike.
	 *
	 * @param array $snap Snapshot.
	 * @return int
	 */
	private static function snapshot_score( $snap ) {
		$cats = array();
		foreach ( $snap['c'] as $id => $c ) {
			$cats[ $c[0] ]['checks'][] = array(
				'id'      => $id,
				'title'   => $id,
				'status'  => $c[1],
				'score'   => $c[2],
				'weight'  => $c[3],
				'blocker' => (bool) $c[4],
				'ceiling' => $c[5],
			);
		}
		$result = CXSEO_Checks::finalize( array( 'categories' => $cats ) );
		return (int) $result['score'];
	}

	/* ------------------------------------------------------------------ */
	/* Comparison                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * What changed between an earlier analysis and a report.
	 *
	 * @param array $snap   Earlier snapshot.
	 * @param array $report Report.
	 * @return array
	 */
	public static function compare( $snap, $report ) {
		$rank = array(
			'critical' => 0,
			'warning'  => 1,
			'good'     => 2,
		);
		$out  = array(
			'time'    => (int) $snap['t'],
			'before'  => self::snapshot_score( $snap ),
			'after'   => (int) $report['score'],
			'fixed'   => array(),
			'better'  => array(),
			'worse'   => array(),
			'new'     => array(),
			'same'    => 0,
			'notes'   => array(),
		);
		$psi  = ! empty( $report['psi_time'] );
		foreach ( $report['categories'] as $cat ) {
			foreach ( $cat['checks'] as $check ) {
				if ( null === $check['score'] || ! empty( $check['ignored'] ) ) {
					continue;
				}
				$id  = $check['id'];
				$now = $check['status'];
				$row = array(
					'id'     => $id,
					'title'  => $check['title'],
					'cat'    => $cat['title'],
					'status' => $now,
					'score'  => (int) $check['score'],
					'before' => null,
				);
				if ( ! isset( $snap['c'][ $id ] ) ) {
					if ( 'good' !== $now && 0 !== strpos( $id, 'psi_' ) ) {
						$out['new'][] = $row;
					}
					continue;
				}
				$old           = $snap['c'][ $id ];
				$row['before'] = (int) $old[2];
				$delta         = $row['score'] - $row['before'];
				if ( 'good' === $now ) {
					if ( 'good' !== $old[1] ) {
						$out['fixed'][] = $row;
					} else {
						++$out['same'];
					}
				} elseif ( $rank[ $now ] < $rank[ $old[1] ] || $delta <= -self::MIN_CHANGE ) {
					$out['worse'][] = $row;
				} elseif ( $rank[ $now ] > $rank[ $old[1] ] || $delta >= self::MIN_CHANGE ) {
					$out['better'][] = $row;
				} else {
					++$out['same'];
				}
			}
		}
		$crawled = (int) $report['crawled'];
		if ( abs( $crawled - (int) $snap['n'] ) > max( 3, 0.1 * max( $crawled, (int) $snap['n'] ) ) ) {
			/* translators: 1: pages crawled before, 2: pages crawled now. */
			$out['notes'][] = sprintf( __( 'The earlier analysis crawled %1$d pages and this one %2$d, so part of the difference may come from that.', 'conex-seo-audit' ), (int) $snap['n'], $crawled );
		}
		if ( (bool) $snap['psi'] !== $psi ) {
			$out['notes'][] = __( 'Only one of the two analyses includes Google’s speed measurement, which also changes the score.', 'conex-seo-audit' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Action plan                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Improvements ordered by how many points they add to the overall score.
	 *
	 * @param array $report Report.
	 * @param int   $limit  Maximum items.
	 * @return array
	 */
	public static function plan( $report, $limit = 10 ) {
		$defs  = CXSEO_Checks::categories();
		$total = 0;
		$sums  = array();
		foreach ( $report['categories'] as $id => $cat ) {
			$sum = 0;
			foreach ( $cat['checks'] as $check ) {
				if ( null !== $check['score'] && empty( $check['ignored'] ) ) {
					$sum += (int) $check['weight'];
				}
			}
			$sums[ $id ] = $sum;
			if ( $sum > 0 ) {
				$total += isset( $defs[ $id ] ) ? $defs[ $id ]['weight'] : 5;
			}
		}
		$done    = self::done();
		$started = isset( $report['started'] ) ? (int) $report['started'] : (int) $report['time'];
		$items   = array();
		foreach ( $report['categories'] as $id => $cat ) {
			foreach ( $cat['checks'] as $check ) {
				if ( ! in_array( $check['status'], array( 'warning', 'critical' ), true ) || ! empty( $check['ignored'] ) ) {
					continue;
				}
				$weight    = isset( $defs[ $id ] ) ? $defs[ $id ]['weight'] : 5;
				$essential = 'critical' === $check['status'] && self::is_essential( $check );
				$marked    = isset( $done[ $check['id'] ] ) ? (int) $done[ $check['id'] ] : 0;
				$items[]   = array(
					'id'        => $check['id'],
					'title'     => $check['title'],
					'cat'       => $cat['title'],
					'cat_id'    => $id,
					'status'    => $check['status'],
					'message'   => $check['message'],
					'fix'       => $check['fix'],
					'gain'      => $weight / $total * ( 100 - (int) $check['score'] ) * (int) $check['weight'] / $sums[ $id ],
					'essential' => $essential,
					'effort'    => self::effort( $check['id'] ),
					'marked'    => $marked,
					'done'      => $marked >= $started && $marked > 0,
				);
			}
		}
		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a['essential'] !== $b['essential'] ) {
					return $a['essential'] ? -1 : 1;
				}
				return $b['gain'] <=> $a['gain'];
			}
		);
		return array_slice( $items, 0, $limit );
	}

	/**
	 * Improvements the person marked as done.
	 *
	 * @return array Check ID => time.
	 */
	public static function done() {
		$saved = get_option( 'cxseo_plan', array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Marks an improvement as done, or not.
	 *
	 * @param string $id   Check ID.
	 * @param bool   $done Whether it is done.
	 * @return bool
	 */
	public static function set_done( $id, $done ) {
		$report = get_option( 'cxseo_report' );
		if ( ! is_array( $report ) || ! self::find( $report, $id ) ) {
			return false;
		}
		$list = self::done();
		if ( $done ) {
			$list[ $id ] = time();
		} else {
			unset( $list[ $id ] );
		}
		update_option( 'cxseo_plan', $list, false );
		return true;
	}

	/**
	 * Forgets the marks of the improvements that a new analysis confirms as solved.
	 *
	 * @param array $report New report.
	 */
	public static function verify_done( $report ) {
		$list = self::done();
		$keep = array();
		foreach ( $list as $id => $time ) {
			$check = self::find( $report, $id );
			if ( $check && in_array( $check['status'], array( 'warning', 'critical' ), true ) ) {
				$keep[ $id ] = $time;
			}
		}
		if ( $keep !== $list ) {
			update_option( 'cxseo_plan', $keep, false );
		}
	}

	/**
	 * How hard an improvement usually is.
	 *
	 * @param string $id Check ID.
	 * @return string easy, medium or technical.
	 */
	private static function effort( $id ) {
		$easy      = array( 'search_visibility', 'site_title', 'tagline', 'sample_content', 'default_category', 'site_icon', 'seo_plugin', 'sitemap', 'sitemap_in_robots', 'sitemap_lastmod', 'attachment_pages', 'search_noindex', 'thin_tags', 'hreflang', 'og_tags', 'og_coverage', 'twitter_card', 'schema_home', 'schema_identity', 'schema_articles', 'breadcrumbs', 'core_updates', 'plugin_updates', 'woo_pages', 'page_cache', 'compression', 'img_formats', 'img_lazy' );
		$technical = array( 'home_status', 'robots_resources', 'crawl_failed', 'https_redirect', 'host_redirect', 'not_found', 'lang_attr', 'viewport', 'duplicate_tags', 'ttfb', 'avg_response', 'render_blocking', 'dom_size', 'asset_cache', 'autoload', 'schema_errors', 'https', 'ssl_cert', 'php_errors', 'spam', 'debug_log', 'dir_listing', 'security_headers', 'php_version', 'ai_text', 'psi_perf', 'psi_lcp', 'psi_inp', 'psi_tbt', 'psi_cls', 'psi_seo', 'psi_a11y', 'psi_bp' );
		if ( in_array( $id, $easy, true ) ) {
			return 'easy';
		}
		return in_array( $id, $technical, true ) ? 'technical' : 'medium';
	}

	/**
	 * Label of an effort level.
	 *
	 * @param string $effort Effort.
	 * @return string
	 */
	public static function effort_label( $effort ) {
		$labels = array(
			'easy'      => __( 'Quick', 'conex-seo-audit' ),
			'medium'    => __( 'Takes some work', 'conex-seo-audit' ),
			'technical' => __( 'Technical', 'conex-seo-audit' ),
		);
		return $labels[ $effort ];
	}
}
