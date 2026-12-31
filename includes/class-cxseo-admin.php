<?php
/**
 * Admin screens: report page, dashboard widget, AJAX endpoints and settings.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration.
 */
class CXSEO_Admin {

	const CAP  = 'manage_options';
	const SLUG = 'conex-seo-audit';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'wp_ajax_cxseo_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_cxseo_save_psi', array( __CLASS__, 'ajax_save_psi' ) );
		add_action( 'wp_ajax_cxseo_ignore', array( __CLASS__, 'ajax_ignore' ) );
		add_action( 'wp_ajax_cxseo_plan', array( __CLASS__, 'ajax_plan' ) );
		add_action( 'wp_ajax_cxseo_test_email', array( __CLASS__, 'ajax_test_email' ) );
		add_action( 'wp_ajax_cxseo_hide_help', array( __CLASS__, 'ajax_hide_help' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CXSEO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'max_urls'      => 100,
			'psi_key'       => '',
			'auto'          => 'off',
			'notify'        => 'changes',
			'email'         => '',
			'brand_name'    => '',
			'brand_contact' => '',
			'brand_logo'    => 0,
			'brand_credit'  => 1,
		);
	}

	/**
	 * Current settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( 'cxseo_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Allowed crawl limits.
	 *
	 * @return int[]
	 */
	public static function crawl_limits() {
		return array( 25, 50, 100, 200, 500 );
	}

	/**
	 * Registers the settings.
	 */
	public static function register_settings() {
		register_setting(
			'cxseo_settings_group',
			'cxseo_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitizes the settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$max   = isset( $input['max_urls'] ) ? absint( $input['max_urls'] ) : 100;
		$key   = isset( $input['psi_key'] ) ? (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $input['psi_key'] ) : '';
		$text  = static function ( $name ) use ( $input ) {
			return isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? CXSEO_Html::cut( sanitize_text_field( (string) $input[ $name ] ), 200 ) : '';
		};
		$auto  = $text( 'auto' );
		$logo  = isset( $input['brand_logo'] ) ? absint( $input['brand_logo'] ) : 0;

		$typed  = array_filter( array_map( 'trim', explode( ',', $text( 'email' ) ) ) );
		$emails = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_email', $typed ), 'is_email' ) ) ), 0, 5 );
		if ( count( $emails ) < count( array_unique( $typed ) ) && function_exists( 'add_settings_error' ) && ! get_settings_errors( 'cxseo_settings' ) ) {
			add_settings_error( 'cxseo_settings', 'cxseo_email', __( 'Some email addresses were not valid and were not saved. You can add up to 5, separated by commas.', 'conex-seo-audit' ) );
		}
		return array(
			'max_urls'      => in_array( $max, self::crawl_limits(), true ) ? $max : 100,
			'psi_key'       => substr( $key, 0, 100 ),
			'auto'          => in_array( $auto, array( 'weekly', 'monthly' ), true ) ? $auto : 'off',
			'notify'        => 'always' === $text( 'notify' ) ? 'always' : 'changes',
			'email'         => implode( ', ', $emails ),
			'brand_name'    => $text( 'brand_name' ),
			'brand_contact' => $text( 'brand_contact' ),
			'brand_logo'    => $logo && wp_attachment_is_image( $logo ) ? $logo : 0,
			'brand_credit'  => empty( $input['brand_credit'] ) ? 0 : 1,
		);
	}

	/**
	 * Version shown to people, such as 1.1.
	 *
	 * @return string
	 */
	public static function short_version() {
		return (string) preg_replace( '/^(\d+\.\d+)\.0$/', '$1', CXSEO_VERSION );
	}

	/**
	 * Admin menu with a badge for critical issues.
	 */
	public static function menu() {
		$report = get_option( 'cxseo_report' );
		$badge  = '';
		if ( is_array( $report ) && ! empty( $report['totals']['critical'] ) ) {
			$count = (int) $report['totals']['critical'];
			$badge = sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $count, number_format_i18n( $count ) );
		}
		add_menu_page(
			__( 'Conex SEO Audit', 'conex-seo-audit' ),
			esc_html__( 'SEO Audit', 'conex-seo-audit' ) . $badge,
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_page' ),
			self::menu_icon(),
			81
		);
	}

	/**
	 * Menu icon (WordPress recolors it to match the admin scheme).
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 3.2a8 8 0 0 0-6.9 12l1.5-.9A6.3 6.3 0 0 1 3.7 11 6.3 6.3 0 0 1 10 4.9a6.3 6.3 0 0 1 6.3 6.1 6.3 6.3 0 0 1-.9 3.3l1.5.9A8 8 0 0 0 10 3.2Zm3.8 3.6-4.5 3.5a1.6 1.6 0 1 0 2 2.1Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes the inline SVG menu icon.
	}

	/**
	 * Link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Open report', 'conex-seo-audit' ) . '</a>' );
		return $links;
	}

	/**
	 * URL of the report page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Styles and scripts.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		$is_page = 'toplevel_page_' . self::SLUG === $hook;
		if ( ! $is_page && 'index.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cxseo-admin', CXSEO_URL . 'assets/css/admin.css', array( 'dashicons' ), CXSEO_VERSION );
		if ( ! $is_page ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'cxseo-admin', CXSEO_URL . 'assets/js/admin.js', array(), CXSEO_VERSION, true );

		$settings = self::settings();
		$report   = get_option( 'cxseo_report' );
		wp_localize_script(
			'cxseo-admin',
			'cxseoData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cxseo_ajax' ),
				'pageUrl' => self::page_url(),
				'homeUrl' => is_array( $report ) && ! empty( $report['home'] ) ? $report['home'] : home_url( '/' ),
				'psiKey'  => $settings['psi_key'],
				/* translators: 1: site address, 2: date. File name suggested when saving the report as PDF. */
				'pdfName' => sprintf( __( 'SEO report - %1$s - %2$s', 'conex-seo-audit' ), wp_parse_url( home_url(), PHP_URL_HOST ), wp_date( 'Y-m-d', is_array( $report ) ? (int) $report['time'] : time() ) ),
				'i18n'    => array(
					'starting'    => __( 'Preparing the analysis…', 'conex-seo-audit' ),
					'done'        => __( 'Analysis complete. Loading the report…', 'conex-seo-audit' ),
					'error'       => __( 'The analysis stopped:', 'conex-seo-audit' ),
					'badResponse' => __( 'The server returned an unexpected response.', 'conex-seo-audit' ),
					'unknown'     => __( 'Unknown error.', 'conex-seo-audit' ),
					'retrying'    => __( 'Connection problem, retrying…', 'conex-seo-audit' ),
					'leave'       => __( 'The analysis is still running. Leave anyway?', 'conex-seo-audit' ),
					'psiRunning'  => __( 'Google is measuring your homepage…', 'conex-seo-audit' ),
					'psiSaving'   => __( 'Saving results…', 'conex-seo-audit' ),
					'psiError'    => __( 'Google PageSpeed could not complete the measurement:', 'conex-seo-audit' ),
					'psiQuota'    => __( 'Google’s free quota without an API key is exhausted. Try again later or add a free API key in the settings.', 'conex-seo-audit' ),
					'seconds'     => __( 's', 'conex-seo-audit' ),
					'noResults'   => __( 'No indicators match this filter.', 'conex-seo-audit' ),
					'pickLogo'    => __( 'Choose the logo of the report', 'conex-seo-audit' ),
					'useLogo'     => __( 'Use this logo', 'conex-seo-audit' ),
					'sending'     => __( 'Sending…', 'conex-seo-audit' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Runs one analysis step.
	 */
	public static function ajax_step() {
		check_ajax_referer( 'cxseo_ajax', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run the analysis.', 'conex-seo-audit' ) ), 403 );
		}
		wp_raise_memory_limit( 'admin' );

		$step    = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$auditor = new CXSEO_Auditor( get_current_user_id() );

		if ( 'start' === $step ) {
			$auditor->start();
			$steps = array();
			foreach ( CXSEO_Auditor::steps() as $id => $info ) {
				$steps[] = array(
					'id'    => $id,
					'label' => $info['label'],
				);
			}
			wp_send_json_success( array( 'steps' => $steps ) );
		}
		if ( 'cancel' === $step ) {
			$auditor->cancel();
			wp_send_json_success();
		}

		$result = $auditor->run( $step );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Stores the PageSpeed Insights results measured by the browser.
	 */
	public static function ajax_save_psi() {
		check_ajax_referer( 'cxseo_ajax', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run the analysis.', 'conex-seo-audit' ) ), 403 );
		}

		$url  = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) {
			$url = home_url( '/' );
		}
		$source = isset( $_POST['f_src'] ) ? sanitize_key( wp_unslash( $_POST['f_src'] ) ) : '';
		$f_cls  = self::posted_number( 'f_cls', 0, 10000 );

		$psi = array(
			'time'  => time(),
			'url'   => $url,
			'perf'  => self::posted_int( 'perf' ),
			'seo'   => self::posted_int( 'seo' ),
			'a11y'  => self::posted_int( 'a11y' ),
			'bp'    => self::posted_int( 'bp' ),
			'field' => array(
				'lcp'    => self::posted_number( 'f_lcp', 0, 120000 ),
				'inp'    => self::posted_number( 'f_inp', 0, 60000 ),
				'cls'    => null === $f_cls ? null : $f_cls / 100,
				'source' => in_array( $source, array( 'url', 'origin' ), true ) ? $source : '',
			),
			'lab'   => array(
				'lcp' => self::posted_number( 'lab_lcp', 0, 120000 ),
				'tbt' => self::posted_number( 'lab_tbt', 0, 120000 ),
				'cls' => self::posted_number( 'lab_cls', 0, 100 ),
				'fcp' => self::posted_number( 'lab_fcp', 0, 120000 ),
				'si'  => self::posted_number( 'lab_si', 0, 120000 ),
			),
		);
		if ( null === $psi['perf'] && null === $psi['lab']['lcp'] && null === $psi['field']['lcp'] ) {
			wp_send_json_error( array( 'message' => __( 'Google did not return any measurement.', 'conex-seo-audit' ) ) );
		}
		update_option( 'cxseo_psi', $psi, false );

		$report = get_option( 'cxseo_report' );
		$score  = null;
		if ( is_array( $report ) ) {
			$report = CXSEO_Checks::apply_psi( $report, $psi );
			update_option( 'cxseo_report', $report, false );
			CXSEO_Progress::update_last( $report );
			$score = (int) $report['score'];
		}
		wp_send_json_success( array( 'score' => $score ) );
	}

	/**
	 * Stops the request unless it comes from an administrator of this screen.
	 */
	private static function guard() {
		check_ajax_referer( 'cxseo_ajax', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'conex-seo-audit' ) ), 403 );
		}
	}

	/**
	 * Ignores or restores an indicator.
	 */
	public static function ajax_ignore() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in guard().
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$on = isset( $_POST['on'] ) && '1' === $_POST['on'];
		// phpcs:enable
		$report = CXSEO_Progress::set_ignored( $id, $on );
		if ( ! $report ) {
			wp_send_json_error( array( 'message' => __( 'This indicator cannot be ignored.', 'conex-seo-audit' ) ) );
		}
		wp_send_json_success( array( 'score' => (int) $report['score'] ) );
	}

	/**
	 * Marks an improvement of the action plan as done, or not.
	 */
	public static function ajax_plan() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in guard().
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$on = isset( $_POST['on'] ) && '1' === $_POST['on'];
		// phpcs:enable
		if ( ! CXSEO_Progress::set_done( $id, $on ) ) {
			wp_send_json_error( array( 'message' => __( 'This improvement is no longer in the plan. Reload the page.', 'conex-seo-audit' ) ) );
		}
		wp_send_json_success();
	}

	/**
	 * Emails the current report to the saved recipients.
	 */
	public static function ajax_test_email() {
		self::guard();
		$report = get_option( 'cxseo_report' );
		if ( ! is_array( $report ) ) {
			wp_send_json_error( array( 'message' => __( 'Run an analysis first.', 'conex-seo-audit' ) ) );
		}
		$earlier = CXSEO_Progress::earlier( $report );
		$sent    = CXSEO_Schedule::send( $report, $earlier ? CXSEO_Progress::compare( $earlier[0], $report ) : null, true );
		$to      = implode( ', ', CXSEO_Schedule::recipients() );
		if ( ! $sent ) {
			wp_send_json_error( array( 'message' => __( 'WordPress could not send the email. Check your SMTP plugin or ask your hosting provider.', 'conex-seo-audit' ) ) );
		}
		/* translators: %s: email addresses. */
		wp_send_json_success( array( 'message' => sprintf( __( 'Sent to %s. If it does not arrive, check the spam folder.', 'conex-seo-audit' ), $to ) ) );
	}

	/**
	 * Hides the card that offers help from Conex.
	 */
	public static function ajax_hide_help() {
		self::guard();
		update_user_meta( get_current_user_id(), 'cxseo_hide_help', 1 );
		wp_send_json_success();
	}

	/**
	 * Posted number within a range, or null.
	 *
	 * @param string $key Field.
	 * @param float  $min Minimum.
	 * @param float  $max Maximum.
	 * @return float|null
	 */
	private static function posted_number( $key, $min, $max ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax_save_psi().
		if ( ! isset( $_POST[ $key ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax_save_psi().
		$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return max( $min, min( $max, (float) $value ) );
	}

	/**
	 * Posted 0–100 score, or null.
	 *
	 * @param string $key Field.
	 * @return int|null
	 */
	private static function posted_int( $key ) {
		$value = self::posted_number( $key, 0, 100 );
		return null === $value ? null : (int) round( $value );
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard widget                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Registers the dashboard widget.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( self::CAP ) ) {
			wp_add_dashboard_widget( 'cxseo_dashboard', esc_html__( 'SEO Audit · Conex', 'conex-seo-audit' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/**
	 * Dashboard widget content.
	 */
	public static function render_widget() {
		$report = get_option( 'cxseo_report' );
		echo '<div class="cxs-widget">';
		if ( ! is_array( $report ) ) {
			echo '<p>' . esc_html__( 'Find out how search engines see your site: indexing, content, speed, links and more.', 'conex-seo-audit' ) . '</p>';
			echo '<p><a class="cxs-btn cxs-btn-primary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Run the first analysis', 'conex-seo-audit' ) . '</a></p>';
			echo '</div>';
			return;
		}
		$score = (int) $report['score'];
		echo '<div class="cxs-widget-head">';
		self::ring( $score, 92, 9 );
		echo '<div><strong class="cxs-widget-label cxs-' . esc_attr( self::status_for( $score ) ) . '">' . esc_html( self::score_label( $score ) ) . '</strong>';
		self::chips( $report['totals'] );
		/* translators: %s: date. */
		echo '<span class="cxs-widget-date">' . esc_html( sprintf( __( 'Analyzed on %s', 'conex-seo-audit' ), wp_date( get_option( 'date_format' ), (int) $report['time'] ) ) ) . '</span></div>';
		echo '</div>';

		$issues = array();
		foreach ( $report['categories'] as $cat ) {
			foreach ( $cat['checks'] as $check ) {
				if ( in_array( $check['status'], array( 'critical', 'warning' ), true ) && empty( $check['ignored'] ) ) {
					$issues[] = $check;
				}
			}
		}
		usort(
			$issues,
			static function ( $a, $b ) {
				if ( $a['status'] !== $b['status'] ) {
					return 'critical' === $a['status'] ? -1 : 1;
				}
				return $b['weight'] - $a['weight'];
			}
		);
		if ( $issues ) {
			echo '<p class="cxs-widget-sub">' . esc_html__( 'Top priorities', 'conex-seo-audit' ) . '</p><ul class="cxs-widget-list">';
			foreach ( array_slice( $issues, 0, 4 ) as $check ) {
				echo '<li class="cxs-' . esc_attr( $check['status'] ) . '"><span class="cxs-icon">' . self::icon( $check['status'] ) . '</span>' . esc_html( $check['title'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup.
			}
			echo '</ul>';
		}
		echo '<p><a class="cxs-btn cxs-btn-primary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'See full report', 'conex-seo-audit' ) . '</a></p>';
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Report page                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Report page.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$report = get_option( 'cxseo_report' );
		$report = is_array( $report ) && isset( $report['categories'] ) ? $report : null;
		?>
		<div class="<?php echo esc_attr( 'wrap cxs-wrap' . CXSEO_Panels::brand_classes() ); ?>">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Conex SEO Audit', 'conex-seo-audit' ); ?></h1>
			<header class="cxs-header">
				<div class="cxs-brand">
					<span class="cxs-logo" aria-hidden="true"><?php echo self::logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
					<div>
						<div class="cxs-name"><?php esc_html_e( 'Conex SEO Audit', 'conex-seo-audit' ); ?></div>
						<div class="cxs-tagline"><?php esc_html_e( 'Complete SEO analysis for WordPress', 'conex-seo-audit' ); ?></div>
					</div>
				</div>
				<div class="cxs-header-meta">
					<span class="cxs-version">
						<?php
						/* translators: %s: version number. */
						echo esc_html( sprintf( __( 'Version %s', 'conex-seo-audit' ), self::short_version() ) );
						?>
					</span>
					<a class="cxs-by" href="https://conex.cl/" target="_blank" rel="noopener noreferrer">
						<?php
						/* translators: %s: company name. */
						echo esc_html( sprintf( __( 'Created by %s', 'conex-seo-audit' ), 'conex.cl' ) );
						?>
						<span aria-hidden="true">↗</span>
					</a>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>

			<?php
			if ( $report ) {
				CXSEO_Panels::cover( $report );
				self::render_report( $report );
			} else {
				self::render_empty();
			}
			CXSEO_Panels::help( $report );
			CXSEO_Panels::settings( self::settings() );
			self::render_modal();
			?>
			<footer class="cxs-footer">
				<?php
				/* translators: 1: plugin name, 2: version. */
				echo esc_html( sprintf( __( '%1$s · version %2$s', 'conex-seo-audit' ), 'Conex SEO Audit', self::short_version() ) );
				?>
				· <a href="https://conex.cl/" target="_blank" rel="noopener noreferrer">
				<?php
				/* translators: %s: company name. */
				echo esc_html( sprintf( __( 'Created by %s', 'conex-seo-audit' ), 'conex.cl' ) );
				?>
				</a>
			</footer>
		</div>
		<?php
	}

	/**
	 * Welcome screen before the first analysis.
	 */
	private static function render_empty() {
		?>
		<section class="cxs-card cxs-empty">
			<div class="cxs-empty-art" aria-hidden="true"><?php echo self::illustration(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></div>
			<div class="cxs-empty-body">
				<span class="cxs-eyebrow"><?php esc_html_e( 'Ready to start', 'conex-seo-audit' ); ?></span>
				<h2><?php esc_html_e( 'Audit your site the way search engines see it', 'conex-seo-audit' ); ?></h2>
				<p><?php esc_html_e( 'The plugin crawls your pages like Googlebot, reads your robots.txt and sitemaps, tests links, images, speed and security, and gives each indicator a green, yellow or red score with clear steps to improve it.', 'conex-seo-audit' ); ?></p>
				<ul class="cxs-empty-list">
					<?php foreach ( CXSEO_Checks::categories() as $cat ) : ?>
						<li><span class="dashicons <?php echo esc_attr( $cat['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $cat['title'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p>
					<button type="button" class="cxs-btn cxs-btn-primary cxs-btn-lg" data-cxs-run>
						<span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php esc_html_e( 'Run the first analysis', 'conex-seo-audit' ); ?>
					</button>
				</p>
				<p class="cxs-muted"><?php esc_html_e( 'It takes 1 to 5 minutes depending on the number of pages. It only reads your site: nothing is changed.', 'conex-seo-audit' ); ?></p>
			</div>
		</section>
		<?php
	}

	/**
	 * Full report.
	 *
	 * @param array $report Report.
	 */
	private static function render_report( $report ) {
		$score = (int) $report['score'];
		?>
		<section class="cxs-card cxs-hero">
			<div class="cxs-hero-score"><?php self::ring( $score, 176, 14 ); ?></div>
			<div class="cxs-hero-body">
				<span class="cxs-eyebrow"><?php esc_html_e( 'Overall SEO score', 'conex-seo-audit' ); ?></span>
				<h2 class="cxs-hero-title cxs-<?php echo esc_attr( self::status_for( $score ) ); ?>"><?php echo esc_html( self::score_label( $score ) ); ?></h2>
				<p class="cxs-hero-text">
					<?php
					if ( ! empty( $report['blocker'] ) ) {
						/* translators: %s: indicator name. */
						echo esc_html( sprintf( __( 'Critical problem: “%s”. Until it is fixed, search engines cannot show your site, so the overall score is limited to 30.', 'conex-seo-audit' ), $report['blocker'] ) );
					} elseif ( ! empty( $report['limit'] ) ) {
						/* translators: 1: indicator name, 2: maximum score. */
						echo esc_html( sprintf( __( 'Important problem: “%1$s”. Until it is fixed, the overall score cannot exceed %2$d.', 'conex-seo-audit' ), $report['limit'][0], $report['limit'][1] ) );
					} elseif ( $score >= 80 ) {
						esc_html_e( 'Your site is in good shape for search engines. Review the yellow items to gain even more ground.', 'conex-seo-audit' );
					} elseif ( $score >= 50 ) {
						esc_html_e( 'Your site has a solid base, but there are improvements that can lift your rankings. Start with the red items.', 'conex-seo-audit' );
					} else {
						esc_html_e( 'There are important problems holding back your rankings. Start with the red items: they have the biggest impact.', 'conex-seo-audit' );
					}
					?>
				</p>
				<?php self::chips( $report['totals'] ); ?>
				<p class="cxs-meta">
					<?php
					$parts = array(
						/* translators: %s: date and time. */
						sprintf( __( 'Analyzed on %s', 'conex-seo-audit' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['time'] ) ),
						/* translators: %d: number of URLs. */
						sprintf( _n( '%d URL crawled', '%d URLs crawled', (int) $report['crawled'], 'conex-seo-audit' ), (int) $report['crawled'] ),
						/* translators: %d: number of URLs. */
						sprintf( _n( '%d URL status checked', '%d URL statuses checked', (int) $report['links'], 'conex-seo-audit' ), (int) $report['links'] ),
						/* translators: %s: duration. */
						sprintf( __( 'Duration: %s', 'conex-seo-audit' ), self::duration( (int) $report['duration'] ) ),
					);
					if ( ! empty( $report['auto'] ) ) {
						$parts[] = __( 'Automatic analysis', 'conex-seo-audit' );
					}
					if ( ! empty( $report['totals']['ignored'] ) ) {
						/* translators: %d: number of indicators. */
						$parts[] = sprintf( _n( 'The score leaves out %d ignored indicator', 'The score leaves out %d ignored indicators', (int) $report['totals']['ignored'], 'conex-seo-audit' ), (int) $report['totals']['ignored'] );
					}
					echo esc_html( implode( ' · ', $parts ) );
					?>
				</p>
			</div>
			<div class="cxs-hero-actions">
				<button type="button" class="cxs-btn cxs-btn-primary" data-cxs-run>
					<span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Run the analysis again', 'conex-seo-audit' ); ?>
				</button>
				<button type="button" class="cxs-btn cxs-btn-secondary" data-cxs-psi>
					<span class="dashicons dashicons-performance" aria-hidden="true"></span><?php esc_html_e( 'Measure with Google', 'conex-seo-audit' ); ?>
				</button>
				<div class="cxs-btn-pair">
					<button type="button" class="cxs-btn cxs-btn-ghost" data-cxs-print="client" title="<?php esc_attr_e( 'Score, action plan and problems, with your logo. Ready to send to a client.', 'conex-seo-audit' ); ?>">
						<span class="dashicons dashicons-media-document" aria-hidden="true"></span><?php esc_html_e( 'Client PDF', 'conex-seo-audit' ); ?>
					</button>
					<button type="button" class="cxs-btn cxs-btn-ghost" data-cxs-print="full" title="<?php esc_attr_e( 'Every indicator with the list of affected pages.', 'conex-seo-audit' ); ?>">
						<span class="dashicons dashicons-printer" aria-hidden="true"></span><?php esc_html_e( 'Full PDF', 'conex-seo-audit' ); ?>
					</button>
				</div>
				<p class="cxs-psi-status" data-cxs-psi-status hidden></p>
			</div>
		</section>

		<?php CXSEO_Panels::progress( $report ); ?>

		<section class="cxs-grid" aria-label="<?php esc_attr_e( 'Scores by category', 'conex-seo-audit' ); ?>">
			<?php
			foreach ( $report['categories'] as $id => $cat ) :
				if ( null === $cat['score'] && empty( $cat['counts']['info'] ) ) {
					continue;
				}
				$status = null === $cat['score'] ? 'na' : self::status_for( $cat['score'] );
				?>
				<a class="cxs-cat cxs-<?php echo esc_attr( $status ); ?>" href="#cxs-cat-<?php echo esc_attr( $id ); ?>">
					<span class="cxs-cat-top">
						<span class="cxs-cat-icon dashicons <?php echo esc_attr( $cat['icon'] ); ?>" aria-hidden="true"></span>
						<span class="cxs-cat-score"><?php echo null === $cat['score'] ? '—' : (int) $cat['score']; ?><small>/100</small></span>
					</span>
					<span class="cxs-cat-title"><?php echo esc_html( $cat['title'] ); ?></span>
					<?php self::bar( null === $cat['score'] ? 0 : $cat['score'], $status, $cat['title'] ); ?>
					<?php self::counts( $cat['counts'] ); ?>
				</a>
			<?php endforeach; ?>
		</section>

		<div class="cxs-report-area">
			<div class="cxs-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Filter indicators', 'conex-seo-audit' ); ?>">
				<?php
				$filters = array(
					'all'      => __( 'All', 'conex-seo-audit' ),
					'critical' => __( 'Poor', 'conex-seo-audit' ),
					'warning'  => __( 'Fair', 'conex-seo-audit' ),
					'good'     => __( 'Good', 'conex-seo-audit' ),
					'info'     => __( 'Information', 'conex-seo-audit' ),
					'ignored'  => __( 'Ignored', 'conex-seo-audit' ),
				);
				foreach ( $filters as $key => $label ) :
					$count = 'all' === $key ? '' : ( isset( $report['totals'][ $key ] ) ? (int) $report['totals'][ $key ] : 0 );
					if ( 'ignored' === $key && ! $count ) {
						continue;
					}
					?>
					<button type="button" class="cxs-filter cxs-filter-<?php echo esc_attr( $key ); ?><?php echo 'all' === $key ? ' is-active' : ''; ?>" data-cxs-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'all' === $key ? 'true' : 'false'; ?>">
						<?php if ( 'all' !== $key ) : ?>
							<span class="cxs-dot cxs-<?php echo esc_attr( $key ); ?>" aria-hidden="true"></span>
						<?php endif; ?>
						<?php echo esc_html( $label ); ?>
						<?php if ( '' !== $count ) : ?>
							<span class="cxs-filter-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
				<span class="cxs-legend">
					<span><span class="cxs-dot cxs-good" aria-hidden="true"></span><?php esc_html_e( 'Good (80–100)', 'conex-seo-audit' ); ?></span>
					<span><span class="cxs-dot cxs-warning" aria-hidden="true"></span><?php esc_html_e( 'Fair (50–79)', 'conex-seo-audit' ); ?></span>
					<span><span class="cxs-dot cxs-critical" aria-hidden="true"></span><?php esc_html_e( 'Poor (0–49)', 'conex-seo-audit' ); ?></span>
				</span>
			</div>

			<div class="cxs-report" id="cxs-report" data-filter="all">
				<?php
				foreach ( $report['categories'] as $id => $cat ) {
					self::render_category( $id, $cat );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * One category section.
	 *
	 * @param string $id  Category ID.
	 * @param array  $cat Category.
	 */
	private static function render_category( $id, $cat ) {
		if ( empty( $cat['checks'] ) ) {
			return;
		}
		$status = null === $cat['score'] ? 'na' : self::status_for( $cat['score'] );
		?>
		<section class="cxs-card cxs-section" id="cxs-cat-<?php echo esc_attr( $id ); ?>">
			<header class="cxs-section-head">
				<span class="cxs-cat-icon cxs-<?php echo esc_attr( $status ); ?> dashicons <?php echo esc_attr( $cat['icon'] ); ?>" aria-hidden="true"></span>
				<div class="cxs-section-title">
					<h2><?php echo esc_html( $cat['title'] ); ?></h2>
					<p><?php echo esc_html( $cat['desc'] ); ?></p>
				</div>
				<div class="cxs-section-score cxs-<?php echo esc_attr( $status ); ?>">
					<span><strong><?php echo null === $cat['score'] ? '—' : (int) $cat['score']; ?></strong>/100</span>
					<?php self::bar( null === $cat['score'] ? 0 : $cat['score'], $status, $cat['title'] ); ?>
				</div>
			</header>
			<ul class="cxs-checks">
				<?php
				foreach ( $cat['checks'] as $check ) {
					self::render_check( $check );
				}
				?>
			</ul>
			<p class="cxs-filter-empty" hidden><?php esc_html_e( 'No indicators match this filter.', 'conex-seo-audit' ); ?></p>
		</section>
		<?php
	}

	/**
	 * One indicator.
	 *
	 * @param array $check Check.
	 */
	private static function render_check( $check ) {
		$status = $check['status'];
		$scored = null !== $check['score'];
		if ( ! empty( $check['ignored'] ) ) {
			?>
			<li class="cxs-check cxs-na cxs-is-ignored" id="cxs-check-<?php echo esc_attr( $check['id'] ); ?>" data-status="ignored">
				<span class="cxs-icon" aria-hidden="true"><?php echo self::icon( 'na' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
				<div class="cxs-check-main">
					<div class="cxs-check-top">
						<h3><?php echo esc_html( $check['title'] ); ?></h3>
						<span class="cxs-pill cxs-na"><?php esc_html_e( 'Ignored', 'conex-seo-audit' ); ?></span>
						<button type="button" class="cxs-link" data-cxs-ignore="0" data-id="<?php echo esc_attr( $check['id'] ); ?>"><?php esc_html_e( 'Restore', 'conex-seo-audit' ); ?></button>
					</div>
					<p class="cxs-msg"><?php echo esc_html( $check['message'] ); ?></p>
				</div>
			</li>
			<?php
			return;
		}
		?>
		<li class="cxs-check cxs-<?php echo esc_attr( $status ); ?>" id="cxs-check-<?php echo esc_attr( $check['id'] ); ?>" data-status="<?php echo esc_attr( in_array( $status, array( 'na', 'pending' ), true ) ? 'info' : $status ); ?>">
			<span class="cxs-icon" aria-hidden="true"><?php echo self::icon( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
			<div class="cxs-check-main">
				<div class="cxs-check-top">
					<h3><?php echo esc_html( $check['title'] ); ?></h3>
					<span class="cxs-pill cxs-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( self::status_label( $status ) ); ?></span>
					<?php if ( CXSEO_Progress::can_ignore( $check ) ) : ?>
						<button type="button" class="cxs-link cxs-ignore" data-cxs-ignore="1" data-id="<?php echo esc_attr( $check['id'] ); ?>" title="<?php esc_attr_e( 'It does not apply to my site: leave it out of the score and the plan.', 'conex-seo-audit' ); ?>"><?php esc_html_e( 'Ignore', 'conex-seo-audit' ); ?></button>
					<?php endif; ?>
				</div>
				<p class="cxs-msg"><?php echo esc_html( $check['message'] ); ?></p>
				<?php if ( '' !== $check['fix'] ) : ?>
					<p class="cxs-fix">
						<strong><?php esc_html_e( 'How to improve it:', 'conex-seo-audit' ); ?></strong>
						<?php echo esc_html( $check['fix'] ); ?>
						<?php if ( '' !== $check['fix_url'] ) : ?>
							<a href="<?php echo esc_url( $check['fix_url'] ); ?>"<?php echo 0 === strpos( $check['fix_url'], 'http' ) && 0 !== strpos( $check['fix_url'], admin_url() ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( '' !== $check['fix_label'] ? $check['fix_label'] : __( 'Go there', 'conex-seo-audit' ) ); ?> →</a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<?php if ( 'pending' === $status ) : ?>
					<p><button type="button" class="cxs-btn cxs-btn-secondary cxs-btn-sm" data-cxs-psi><span class="dashicons dashicons-performance" aria-hidden="true"></span><?php esc_html_e( 'Measure with Google', 'conex-seo-audit' ); ?></button></p>
				<?php endif; ?>
				<?php self::render_details( $check ); ?>
			</div>
			<?php if ( $scored ) : ?>
				<div class="cxs-check-score">
					<span class="cxs-check-num"><?php echo (int) $check['score']; ?>%</span>
					<?php self::bar( $check['score'], $status, $check['title'] ); ?>
				</div>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Expandable list of affected items.
	 *
	 * @param array $check Check.
	 */
	private static function render_details( $check ) {
		if ( empty( $check['details'] ) ) {
			return;
		}
		$count = count( $check['details'] ) + (int) $check['more'];
		?>
		<details class="cxs-details">
			<summary>
				<?php
				/* translators: %d: number of items. */
				echo esc_html( sprintf( _n( 'See %d item', 'See %d items', $count, 'conex-seo-audit' ), $count ) );
				?>
			</summary>
			<div class="cxs-table-wrap">
				<table class="cxs-table">
					<tbody>
						<?php foreach ( $check['details'] as $row ) : ?>
							<tr>
								<td class="cxs-td-main">
									<?php if ( '' !== $row['l'] ) : ?>
										<span class="cxs-row-label"><?php echo esc_html( $row['l'] ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $row['u'] && preg_match( '#^https?://#i', $row['u'] ) ) : ?>
										<a class="cxs-row-url" href="<?php echo esc_url( $row['u'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['u'] ); ?></a>
									<?php elseif ( '' !== $row['u'] ) : ?>
										<code class="cxs-row-url"><?php echo esc_html( $row['u'] ); ?></code>
									<?php endif; ?>
								</td>
								<td class="cxs-td-value"><?php echo esc_html( $row['v'] ); ?></td>
								<td class="cxs-td-action">
									<?php
									$edit = '';
									if ( ! empty( $row['p'] ) ) {
										$edit = (string) get_edit_post_link( (int) $row['p'], 'raw' );
									} elseif ( ! empty( $row['term'] ) ) {
										$edit = (string) get_edit_term_link( (int) $row['term'] );
									}
									if ( '' !== $edit ) :
										?>
										<a class="cxs-edit" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'conex-seo-audit' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $check['more'] > 0 ) : ?>
					<p class="cxs-muted">
						<?php
						/* translators: %d: number of items. */
						echo esc_html( sprintf( _n( 'And %d more.', 'And %d more.', (int) $check['more'], 'conex-seo-audit' ), (int) $check['more'] ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Progress dialog.
	 */
	private static function render_modal() {
		?>
		<div class="cxs-modal" id="cxs-modal" hidden>
			<div class="cxs-modal-box" role="dialog" aria-modal="true" aria-labelledby="cxs-modal-title">
				<div class="cxs-modal-head">
					<span class="cxs-spinner" aria-hidden="true"></span>
					<h2 id="cxs-modal-title"><?php esc_html_e( 'Analyzing your site…', 'conex-seo-audit' ); ?></h2>
				</div>
				<div class="cxs-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="cxs-progress"><span></span></div>
				<div class="cxs-progress-meta">
					<strong id="cxs-progress-pct">0%</strong>
					<span id="cxs-progress-detail" aria-live="polite"></span>
				</div>
				<ol class="cxs-steps" id="cxs-steps"></ol>
				<p class="cxs-modal-error" id="cxs-modal-error" role="alert" hidden></p>
				<p class="cxs-modal-note"><?php esc_html_e( 'Keep this tab open. The analysis only reads your site; nothing is changed.', 'conex-seo-audit' ); ?></p>
				<div class="cxs-modal-actions">
					<button type="button" class="cxs-btn cxs-btn-ghost" id="cxs-cancel"><?php esc_html_e( 'Cancel', 'conex-seo-audit' ); ?></button>
					<button type="button" class="cxs-btn cxs-btn-primary" id="cxs-retry" hidden><?php esc_html_e( 'Retry', 'conex-seo-audit' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* UI helpers                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Status from a score.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	public static function status_for( $score ) {
		return $score >= 80 ? 'good' : ( $score >= 50 ? 'warning' : 'critical' );
	}

	/**
	 * Overall label.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	public static function score_label( $score ) {
		if ( $score >= 80 ) {
			return __( 'Good', 'conex-seo-audit' );
		}
		return $score >= 50 ? __( 'Fair', 'conex-seo-audit' ) : __( 'Poor', 'conex-seo-audit' );
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'good'     => __( 'Good', 'conex-seo-audit' ),
			'warning'  => __( 'Fair', 'conex-seo-audit' ),
			'critical' => __( 'Poor', 'conex-seo-audit' ),
			'info'     => __( 'Information', 'conex-seo-audit' ),
			'na'       => __( 'Not checked', 'conex-seo-audit' ),
			'pending'  => __( 'Pending', 'conex-seo-audit' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Human duration.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	private static function duration( $seconds ) {
		if ( $seconds < 60 ) {
			/* translators: %d: seconds. */
			return sprintf( __( '%d s', 'conex-seo-audit' ), $seconds );
		}
		/* translators: 1: minutes, 2: seconds. */
		return sprintf( __( '%1$d min %2$d s', 'conex-seo-audit' ), floor( $seconds / 60 ), $seconds % 60 );
	}

	/**
	 * Score ring.
	 *
	 * @param int $score  Score.
	 * @param int $size   Size in px.
	 * @param int $stroke Stroke width.
	 */
	public static function ring( $score, $size, $stroke ) {
		$score  = max( 0, min( 100, (int) $score ) );
		$radius = ( $size - $stroke ) / 2;
		$circ   = 2 * M_PI * $radius;
		$offset = $circ * ( 1 - $score / 100 );
		$center = $size / 2;
		?>
		<div class="cxs-ring cxs-<?php echo esc_attr( self::status_for( $score ) ); ?>" style="width:<?php echo (int) $size; ?>px;height:<?php echo (int) $size; ?>px;font-size:<?php echo (int) round( $size * 0.28 ); ?>px" role="img" aria-label="<?php echo esc_attr( $score . '/100' ); ?>">
			<svg width="<?php echo (int) $size; ?>" height="<?php echo (int) $size; ?>" viewBox="0 0 <?php echo (int) $size; ?> <?php echo (int) $size; ?>" aria-hidden="true">
				<circle class="cxs-ring-track" cx="<?php echo esc_attr( $center ); ?>" cy="<?php echo esc_attr( $center ); ?>" r="<?php echo esc_attr( $radius ); ?>" stroke-width="<?php echo (int) $stroke; ?>" fill="none"></circle>
				<circle class="cxs-ring-value" cx="<?php echo esc_attr( $center ); ?>" cy="<?php echo esc_attr( $center ); ?>" r="<?php echo esc_attr( $radius ); ?>" stroke-width="<?php echo (int) $stroke; ?>" fill="none" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( round( $circ, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( round( $offset, 2 ) ); ?>" transform="rotate(-90 <?php echo esc_attr( $center . ' ' . $center ); ?>)" style="--cxs-circ:<?php echo esc_attr( round( $circ, 2 ) ); ?>"></circle>
			</svg>
			<span class="cxs-ring-label"><span class="cxs-ring-num"><?php echo (int) $score; ?></span><span class="cxs-ring-of">/100</span></span>
		</div>
		<?php
	}

	/**
	 * Horizontal bar.
	 *
	 * @param int    $score  0–100.
	 * @param string $status Status class.
	 * @param string $label  Accessible label.
	 */
	public static function bar( $score, $status, $label ) {
		$score = max( 0, min( 100, (int) $score ) );
		printf(
			'<span class="cxs-bar cxs-%1$s" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%2$d" aria-label="%3$s"><span style="--cxs-w:%2$d%%"></span></span>',
			esc_attr( $status ),
			(int) $score,
			esc_attr( $label )
		);
	}

	/**
	 * Summary chips.
	 *
	 * @param array $totals Totals.
	 */
	public static function chips( $totals ) {
		$items = array(
			/* translators: %s: number of indicators. */
			'good'     => _n( '%s good', '%s good', (int) $totals['good'], 'conex-seo-audit' ),
			/* translators: %s: number of indicators. */
			'warning'  => _n( '%s fair', '%s fair', (int) $totals['warning'], 'conex-seo-audit' ),
			/* translators: %s: number of indicators. */
			'critical' => _n( '%s poor', '%s poor', (int) $totals['critical'], 'conex-seo-audit' ),
		);
		echo '<div class="cxs-chips">';
		foreach ( $items as $key => $format ) {
			printf(
				'<span class="cxs-chip cxs-%1$s"><span class="cxs-dot cxs-%1$s" aria-hidden="true"></span>%2$s</span>',
				esc_attr( $key ),
				esc_html( sprintf( $format, number_format_i18n( (int) $totals[ $key ] ) ) )
			);
		}
		echo '</div>';
	}

	/**
	 * Mini counters of a category.
	 *
	 * @param array $counts Counts.
	 */
	private static function counts( $counts ) {
		echo '<span class="cxs-cat-counts">';
		foreach ( array( 'good', 'warning', 'critical' ) as $key ) {
			printf(
				'<span><span class="cxs-dot cxs-%1$s" aria-hidden="true"></span>%2$s</span>',
				esc_attr( $key ),
				esc_html( number_format_i18n( isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0 ) )
			);
		}
		echo '</span>';
	}

	/**
	 * Status icon.
	 *
	 * @param string $status Status.
	 * @return string SVG markup.
	 */
	public static function icon( $status ) {
		$paths = array(
			'good'     => '<path d="M5.5 10.4l3 3L14.6 7" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>',
			'warning'  => '<path d="M10 5.4v5.4" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/><circle cx="10" cy="14.3" r="1.35" fill="currentColor"/>',
			'critical' => '<path d="M6.6 6.6l6.8 6.8M13.4 6.6l-6.8 6.8" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/>',
			'info'     => '<circle cx="10" cy="5.9" r="1.35" fill="currentColor"/><path d="M10 9.2v5.4" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/>',
			'pending'  => '<circle cx="10" cy="10" r="5.6" fill="none" stroke="currentColor" stroke-width="1.9"/><path d="M10 7v3.2l2 1.4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>',
			'na'       => '<path d="M6 10h8" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/>',
		);
		$path  = isset( $paths[ $status ] ) ? $paths[ $status ] : $paths['na'];
		return '<svg viewBox="0 0 20 20" width="20" height="20" focusable="false">' . $path . '</svg>';
	}

	/**
	 * Brand mark.
	 *
	 * @return string SVG markup.
	 */
	public static function logo() {
		return '<svg viewBox="0 0 48 48" width="44" height="44" focusable="false"><defs><linearGradient id="cxs-lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#22d3ee"/><stop offset=".55" stop-color="#6366f1"/><stop offset="1" stop-color="#a855f7"/></linearGradient></defs><rect width="48" height="48" rx="13" fill="url(#cxs-lg)"/><path d="M12.5 31.5a12 12 0 1 1 23 0" fill="none" stroke="#fff" stroke-width="3.4" stroke-linecap="round" opacity=".95"/><path d="M24 29.6l7.2-9.4" stroke="#fff" stroke-width="3.4" stroke-linecap="round"/><circle cx="24" cy="29.6" r="3.2" fill="#fff"/><circle cx="14.5" cy="36.5" r="1.6" fill="#4ade80"/><circle cx="24" cy="36.5" r="1.6" fill="#facc15"/><circle cx="33.5" cy="36.5" r="1.6" fill="#f87171"/></svg>';
	}

	/**
	 * Illustration of the welcome screen.
	 *
	 * @return string SVG markup.
	 */
	private static function illustration() {
		return '<svg viewBox="0 0 260 200" width="260" height="200" focusable="false"><defs><linearGradient id="cxs-ill" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#e0e7ff"/><stop offset="1" stop-color="#f5f3ff"/></linearGradient></defs><rect x="14" y="18" width="200" height="150" rx="16" fill="url(#cxs-ill)"/><rect x="34" y="40" width="96" height="9" rx="4.5" fill="#c7d2fe"/><rect x="34" y="62" width="150" height="10" rx="5" fill="#e2e8f0"/><rect x="34" y="62" width="132" height="10" rx="5" fill="#22c55e"/><rect x="34" y="86" width="150" height="10" rx="5" fill="#e2e8f0"/><rect x="34" y="86" width="96" height="10" rx="5" fill="#eab308"/><rect x="34" y="110" width="150" height="10" rx="5" fill="#e2e8f0"/><rect x="34" y="110" width="52" height="10" rx="5" fill="#ef4444"/><rect x="34" y="134" width="150" height="10" rx="5" fill="#e2e8f0"/><rect x="34" y="134" width="118" height="10" rx="5" fill="#22c55e"/><circle cx="196" cy="128" r="38" fill="#fff" stroke="#6366f1" stroke-width="9"/><circle cx="196" cy="128" r="22" fill="#eef2ff"/><path d="M223 156l22 22" stroke="#6366f1" stroke-width="12" stroke-linecap="round"/><path d="M186 128l7 7 13-15" fill="none" stroke="#22c55e" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}
