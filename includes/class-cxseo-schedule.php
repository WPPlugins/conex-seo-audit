<?php
/**
 * Automatic analyses with WP-Cron and the email that reports them.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the audit in the background, in short requests, and emails the result.
 */
class CXSEO_Schedule {

	const START = 'cxseo_auto_start';
	const TICK  = 'cxseo_auto_tick';

	/**
	 * Attempts of the same step before giving up.
	 */
	const MAX_TRIES = 4;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- The only interval added is 30 days.
		add_action( self::START, array( __CLASS__, 'start' ) );
		add_action( self::TICK, array( __CLASS__, 'tick' ) );
		add_action( 'add_option_cxseo_settings', array( __CLASS__, 'sync' ) );
		add_action( 'update_option_cxseo_settings', array( __CLASS__, 'sync' ) );
		add_action( 'admin_init', array( __CLASS__, 'sync' ) );
	}

	/**
	 * Adds a 30-day interval.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['cxseo_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => 'Every 30 days (Conex SEO Audit)',
		);
		return $schedules;
	}

	/**
	 * Makes the scheduled event match the settings.
	 */
	public static function sync() {
		$settings = CXSEO_Admin::settings();
		$map      = array(
			'weekly'  => 'weekly',
			'monthly' => 'cxseo_monthly',
		);
		$wanted   = isset( $map[ $settings['auto'] ] ) ? $map[ $settings['auto'] ] : '';
		$current  = (string) wp_get_schedule( self::START );
		if ( $wanted === $current ) {
			return;
		}
		wp_clear_scheduled_hook( self::START );
		if ( '' !== $wanted ) {
			wp_schedule_event( self::first_time(), $wanted, self::START );
		} else {
			self::stop();
		}
	}

	/**
	 * Tomorrow between 3 and 5 in the morning, site time.
	 *
	 * @return int
	 */
	private static function first_time() {
		return current_datetime()->modify( 'tomorrow 03:00' )->getTimestamp() + wp_rand( 0, 2 * HOUR_IN_SECONDS );
	}

	/**
	 * Cancels a background analysis in progress.
	 */
	public static function stop() {
		wp_clear_scheduled_hook( self::TICK );
		if ( get_option( 'cxseo_auto_run' ) ) {
			$auditor = new CXSEO_Auditor( 0 );
			$auditor->cancel();
			delete_option( 'cxseo_auto_run' );
		}
	}

	/**
	 * Removes every scheduled event (plugin deactivated).
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::START );
		self::stop();
	}

	/**
	 * Starts a background analysis.
	 */
	public static function start() {
		$settings = CXSEO_Admin::settings();
		if ( 'off' === $settings['auto'] ) {
			return;
		}
		$auditor = new CXSEO_Auditor( 0 );
		$auditor->start();
		update_option(
			'cxseo_auto_run',
			array(
				'started' => time(),
				'step'    => 0,
				'tries'   => 0,
			),
			false
		);
		self::tick();
	}

	/**
	 * Works for a few seconds and leaves the rest for the next request.
	 */
	public static function tick() {
		$run = get_option( 'cxseo_auto_run' );
		if ( ! is_array( $run ) ) {
			return;
		}
		if ( $run['tries'] >= self::MAX_TRIES || time() - (int) $run['started'] > DAY_IN_SECONDS ) {
			self::fail( __( 'The server interrupted the analysis several times.', 'conex-seo-audit' ) );
			return;
		}

		// If the server kills this request, the analysis continues from here in five minutes.
		++$run['tries'];
		update_option( 'cxseo_auto_run', $run, false );
		self::next( 5 * MINUTE_IN_SECONDS );

		// WP-Cron requests do not load the functions that list the installed plugins.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_raise_memory_limit( 'admin' );

		$steps = array_keys( CXSEO_Auditor::steps() );
		$count = count( $steps );
		$t0    = microtime( true );
		do {
			$auditor = new CXSEO_Auditor( 0 );
			$result  = $auditor->run( $steps[ $run['step'] ] );
			if ( is_wp_error( $result ) ) {
				$report = get_option( 'cxseo_report' );
				if ( is_array( $report ) && ! empty( $report['auto'] ) && (int) $report['time'] >= (int) $run['started'] ) {
					self::finish(); // The report was saved, but the request was cut before closing the analysis.
					return;
				}
				self::fail( $result->get_error_message() );
				return;
			}
			if ( $result['done'] ) {
				++$run['step'];
			}
			$run['tries'] = 0;
			update_option( 'cxseo_auto_run', $run, false );
		} while ( $run['step'] < $count && microtime( true ) - $t0 < 8 );

		if ( $run['step'] >= $count ) {
			self::finish();
			return;
		}
		self::next( 0 );
		add_action( 'shutdown', array( __CLASS__, 'spawn' ) );
	}

	/**
	 * Schedules the next request.
	 *
	 * @param int $delay Seconds.
	 */
	private static function next( $delay ) {
		wp_clear_scheduled_hook( self::TICK );
		wp_schedule_single_event( time() + $delay, self::TICK );
	}

	/**
	 * Calls the site's own wp-cron.php so the analysis does not wait for the next visit.
	 */
	public static function spawn() {
		wp_remote_post(
			site_url( 'wp-cron.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
			)
		);
	}

	/**
	 * Closes a background analysis and emails the result when needed.
	 */
	private static function finish() {
		wp_clear_scheduled_hook( self::TICK );
		delete_option( 'cxseo_auto_run' );
		update_option(
			'cxseo_auto_last',
			array(
				'time'  => time(),
				'error' => '',
			),
			false
		);
		$report = get_option( 'cxseo_report' );
		if ( ! is_array( $report ) ) {
			return;
		}
		$earlier = CXSEO_Progress::earlier( $report );
		$compare = $earlier ? CXSEO_Progress::compare( $earlier[0], $report ) : null;
		if ( self::should_notify( $compare ) ) {
			self::send( $report, $compare );
		}
	}

	/**
	 * Closes a background analysis that could not finish.
	 *
	 * @param string $error Reason.
	 */
	private static function fail( $error ) {
		self::stop();
		update_option(
			'cxseo_auto_last',
			array(
				'time'  => time(),
				'error' => CXSEO_Html::cut( $error, 300 ),
			),
			false
		);
		$html = self::email_shell(
			__( 'The automatic SEO analysis could not finish', 'conex-seo-audit' ),
			'<p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#334155">' . esc_html( $error ) . '</p>' .
			'<p style="margin:0;font-size:15px;line-height:1.6;color:#334155">' . esc_html__( 'Open the report and run the analysis by hand to see the detail. The next automatic analysis stays scheduled.', 'conex-seo-audit' ) . '</p>'
		);
		/* translators: %s: site name. */
		self::mail( sprintf( __( '[%s] The automatic SEO analysis could not finish', 'conex-seo-audit' ), self::site_name() ), $html );
	}

	/**
	 * Whether the result deserves an email.
	 *
	 * @param array|null $compare Comparison with the previous analysis.
	 * @return bool
	 */
	public static function should_notify( $compare ) {
		$settings = CXSEO_Admin::settings();
		if ( 'always' === $settings['notify'] || null === $compare ) {
			return true;
		}
		return ! empty( $compare['worse'] ) || ! empty( $compare['new'] ) || $compare['after'] - $compare['before'] <= -3;
	}

	/* ------------------------------------------------------------------ */
	/* Email                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Recipients.
	 *
	 * @return string[]
	 */
	public static function recipients() {
		$settings = CXSEO_Admin::settings();
		$list     = array_filter( array_map( 'trim', explode( ',', $settings['email'] ) ), 'is_email' );
		return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
	}

	/**
	 * Site name for subjects.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Emails a report.
	 *
	 * @param array      $report  Report.
	 * @param array|null $compare Comparison with the previous analysis.
	 * @param bool       $manual  Whether a person asked for this email.
	 * @return bool
	 */
	public static function send( $report, $compare, $manual = false ) {
		$score = (int) $report['score'];
		$delta = $compare ? $score - $compare['before'] : 0;
		if ( $delta ) {
			/* translators: 1: site name, 2: score, 3: signed change in points, e.g. +4 or -7. */
			$subject = sprintf( __( '[%1$s] SEO score %2$d/100 (%3$s)', 'conex-seo-audit' ), self::site_name(), $score, self::signed( $delta ) );
		} else {
			/* translators: 1: site name, 2: score. */
			$subject = sprintf( __( '[%1$s] SEO score %2$d/100', 'conex-seo-audit' ), self::site_name(), $score );
		}
		return self::mail( $subject, self::email( $report, $compare, $manual ) );
	}

	/**
	 * Number with its sign.
	 *
	 * @param int $number Number.
	 * @return string
	 */
	public static function signed( $number ) {
		return ( $number > 0 ? '+' : '' ) . (int) $number;
	}

	/**
	 * Sends an HTML email.
	 *
	 * @param string $subject Subject.
	 * @param string $html    Body.
	 * @return bool
	 */
	private static function mail( $subject, $html ) {
		return (bool) wp_mail( self::recipients(), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Body of the report email.
	 *
	 * @param array      $report  Report.
	 * @param array|null $compare Comparison with the previous analysis.
	 * @param bool       $manual  Whether a person asked for this email.
	 * @return string
	 */
	private static function email( $report, $compare, $manual ) {
		$score  = (int) $report['score'];
		$status = CXSEO_Admin::status_for( $score );
		$colors = self::colors( $status );
		$delta  = $compare ? $score - $compare['before'] : 0;

		if ( ! $compare ) {
			$line = __( 'This is your starting point. The next emails will show what changed.', 'conex-seo-audit' );
		} elseif ( $delta > 0 ) {
			/* translators: 1: points gained, 2: date. */
			$line = sprintf( _n( 'It rose %1$d point since %2$s.', 'It rose %1$d points since %2$s.', $delta, 'conex-seo-audit' ), $delta, self::date( $compare['time'] ) );
		} elseif ( $delta < 0 ) {
			/* translators: 1: points lost, 2: date. */
			$line = sprintf( _n( 'It fell %1$d point since %2$s.', 'It fell %1$d points since %2$s.', -$delta, 'conex-seo-audit' ), -$delta, self::date( $compare['time'] ) );
		} else {
			/* translators: %s: date. */
			$line = sprintf( __( 'Same score as on %s.', 'conex-seo-audit' ), self::date( $compare['time'] ) );
		}

		$body  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
		$body .= '<td width="104" valign="middle" style="width:104px"><table role="presentation" width="88" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="' . $colors[0] . '" style="background:' . $colors[0] . ';border-radius:16px;padding:14px 0;color:' . $colors[1] . ';font-size:32px;line-height:34px;font-weight:800">' . $score . '<span style="display:block;font-size:12px;line-height:16px;font-weight:700">/100</span></td></tr></table></td>';
		$body .= '<td valign="middle" style="font-size:15px;line-height:1.55;color:#334155"><strong style="font-size:18px;color:#0f172a">' . esc_html( CXSEO_Admin::score_label( $score ) ) . '</strong><br>' . esc_html( $line ) . '</td></tr></table>';

		if ( $compare ) {
			$body .= self::email_list( __( 'Got worse', 'conex-seo-audit' ), array_merge( $compare['worse'], $compare['new'] ) );
			$body .= self::email_list( __( 'Fixed', 'conex-seo-audit' ), $compare['fixed'] );
			foreach ( $compare['notes'] as $note ) {
				$body .= '<p style="margin:16px 0 0;font-size:13px;line-height:1.5;color:#64748b">' . esc_html( $note ) . '</p>';
			}
		}
		$body .= self::email_list( __( 'What to improve first', 'conex-seo-audit' ), CXSEO_Progress::plan( $report, 3 ), true );
		return self::email_shell( $manual ? __( 'SEO report', 'conex-seo-audit' ) : __( 'Your automatic SEO analysis is ready', 'conex-seo-audit' ), $body, $manual );
	}

	/**
	 * Section of the email with a list of indicators.
	 *
	 * @param string $title Title.
	 * @param array  $items Items.
	 * @param bool   $fix   Whether to include how to improve each one.
	 * @return string
	 */
	private static function email_list( $title, $items, $fix = false ) {
		if ( ! $items ) {
			return '';
		}
		$html = '<h2 style="margin:26px 0 10px;font-size:16px;line-height:1.3;color:#0f172a">' . esc_html( $title ) . '</h2><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		foreach ( array_slice( $items, 0, 8 ) as $item ) {
			$colors = self::colors( $item['status'] );
			$right  = '';
			if ( isset( $item['before'], $item['score'] ) ) {
				$right = (int) $item['before'] . '% → ' . (int) $item['score'] . '%';
			} elseif ( isset( $item['score'] ) ) {
				$right = (int) $item['score'] . '%';
			}
			$html .= '<tr><td style="padding:10px 0;border-top:1px solid #e2e8f0;font-size:14px;line-height:1.5;color:#334155"><strong style="color:#0f172a">' . esc_html( $item['title'] ) . '</strong>';
			if ( $fix && '' !== $item['fix'] ) {
				$html .= '<br>' . esc_html( $item['fix'] );
			}
			$html .= '</td>';
			if ( '' !== $right ) {
				$html .= '<td align="right" valign="top" width="110" style="padding:10px 0;border-top:1px solid #e2e8f0"><span style="display:inline-block;padding:3px 9px;border-radius:99px;background:' . $colors[0] . ';color:' . $colors[1] . ';font-size:12px;font-weight:700;white-space:nowrap">' . esc_html( $right ) . '</span></td>';
			}
			$html .= '</tr>';
		}
		$html .= '</table>';
		$more  = count( $items ) - 8;
		if ( $more > 0 ) {
			/* translators: %d: number of items. */
			$html .= '<p style="margin:6px 0 0;font-size:13px;color:#64748b">' . esc_html( sprintf( _n( 'And %d more.', 'And %d more.', $more, 'conex-seo-audit' ), $more ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * Background and text color of a status.
	 *
	 * @param string $status Status.
	 * @return string[]
	 */
	private static function colors( $status ) {
		$map = array(
			'good'     => array( '#dcfce7', '#166534' ),
			'warning'  => array( '#fef9c3', '#854d0e' ),
			'critical' => array( '#fee2e2', '#991b1b' ),
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : array( '#f1f5f9', '#475569' );
	}

	/**
	 * Date in the format of the site.
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function date( $time ) {
		return wp_date( get_option( 'date_format' ), (int) $time );
	}

	/**
	 * Layout shared by the emails. The header is an image so dark mode does not change its colors.
	 *
	 * @param string $title  Title.
	 * @param string $body   Escaped HTML.
	 * @param bool   $manual Whether a person asked for this email.
	 * @return string
	 */
	private static function email_shell( $title, $body, $manual = false ) {
		$url  = CXSEO_Admin::page_url();
		$foot = $manual
			? esc_html__( 'An administrator of the site sent this report from Conex SEO Audit.', 'conex-seo-audit' )
			: esc_html__( 'You receive this email because automatic analysis is on in Conex SEO Audit.', 'conex-seo-audit' ) . ' <a href="' . esc_url( $url . '#cxs-settings' ) . '" style="color:#4f46e5">' . esc_html__( 'Change or turn off', 'conex-seo-audit' ) . '</a>';
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"></head>'
			. '<body style="margin:0;padding:0;background:#eef2f7"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef2f7" style="background:#eef2f7"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
			. '<tr><td bgcolor="#1e1b4b" style="background:#1e1b4b;border-radius:16px 16px 0 0;font-size:0;line-height:0"><img src="' . esc_url( CXSEO_URL . 'assets/img/email-header.png' ) . '" width="600" alt="Conex SEO Audit" style="display:block;width:100%;height:auto;border:0;border-radius:16px 16px 0 0;color:#ffffff;font-size:20px;line-height:48px;font-weight:700"></td></tr>'
			. '<tr><td bgcolor="#ffffff" style="background:#ffffff;border-radius:0 0 16px 16px;padding:28px 28px 30px">'
			. '<p style="margin:0 0 4px;font-size:13px;color:#64748b">' . esc_html( self::site_name() ) . ' · ' . esc_html( (string) preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) ) . '</p>'
			. '<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3;color:#0f172a">' . esc_html( $title ) . '</h1>'
			. $body
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 0"><tr><td bgcolor="#4f46e5" style="background:#4f46e5;border-radius:10px"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:13px 22px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none">' . esc_html__( 'See full report', 'conex-seo-audit' ) . '</a></td></tr></table>'
			. '</td></tr><tr><td style="padding:16px 20px;font-size:12px;line-height:1.6;color:#64748b;text-align:center">'
			. $foot
			. '</td></tr></table></td></tr></table></body></html>';
	}
}
