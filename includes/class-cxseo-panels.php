<?php
/**
 * Panels added in version 1.1: action plan, comparison, report cover, settings and help.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the panels of the report screen.
 */
class CXSEO_Panels {

	/**
	 * Earlier analyses offered in the comparison.
	 */
	const MAX_COMPARE = 6;

	/* ------------------------------------------------------------------ */
	/* Action plan and comparison                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Action plan and comparison, side by side.
	 *
	 * @param array $report Report.
	 */
	public static function progress( $report ) {
		?>
		<div class="cxs-duo">
			<?php
			self::plan( $report );
			?>
			<div class="cxs-duo-side">
				<?php
				self::compare( $report );
				self::history();
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Action plan.
	 *
	 * @param array $report Report.
	 */
	private static function plan( $report ) {
		$plan = CXSEO_Progress::plan( $report );
		$done = count( wp_list_pluck( wp_list_filter( $plan, array( 'done' => true ) ), 'id' ) );
		?>
		<section class="cxs-card cxs-panel cxs-plan" id="cxs-plan">
			<div class="cxs-panel-head">
				<div>
					<h2><?php esc_html_e( 'Action plan', 'conex-seo-audit' ); ?></h2>
					<p><?php esc_html_e( 'The improvements that add the most points, in order.', 'conex-seo-audit' ); ?></p>
				</div>
				<?php if ( $plan ) : ?>
					<div class="cxs-plan-count"><strong data-cxs-plan-done><?php echo (int) $done; ?></strong>/<?php echo count( $plan ); ?></div>
				<?php endif; ?>
			</div>
			<?php if ( ! $plan ) : ?>
				<p class="cxs-panel-empty"><?php esc_html_e( 'Nothing pending: every indicator is green.', 'conex-seo-audit' ); ?></p>
			<?php else : ?>
				<?php
				$target = (int) round( min( 100, (int) $report['score'] + array_sum( wp_list_pluck( $plan, 'gain' ) ) ) );
				if ( empty( $report['blocker'] ) && empty( $report['limit'] ) && $target > (int) $report['score'] ) :
					?>
					<p class="cxs-plan-goal">
						<?php
						/* translators: 1: current score, 2: estimated score. */
						echo esc_html( sprintf( __( 'Completing the plan can take your score from %1$d to about %2$d.', 'conex-seo-audit' ), (int) $report['score'], $target ) );
						?>
					</p>
				<?php endif; ?>
				<ol class="cxs-plan-list">
					<?php
					foreach ( $plan as $item ) {
						self::plan_item( $item );
					}
					?>
				</ol>
				<p class="cxs-muted cxs-screen-only" data-cxs-plan-note><?php esc_html_e( 'Tick what you have already done. The next analysis checks it.', 'conex-seo-audit' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * One improvement of the plan.
	 *
	 * @param array $item Item.
	 */
	private static function plan_item( $item ) {
		$input = 'cxs-plan-' . $item['id'];
		$gain  = $item['gain'] >= 0.05 ? '+' . number_format_i18n( $item['gain'], 1 ) : '<' . number_format_i18n( 0.1, 1 );
		?>
		<li class="cxs-plan-item cxs-<?php echo esc_attr( $item['status'] ); ?><?php echo $item['done'] ? ' is-done' : ''; ?>">
			<input type="checkbox" id="<?php echo esc_attr( $input ); ?>" data-cxs-plan="<?php echo esc_attr( $item['id'] ); ?>" <?php checked( $item['done'] ); ?>>
			<div class="cxs-plan-body">
				<label for="<?php echo esc_attr( $input ); ?>"><?php echo esc_html( $item['title'] ); ?></label>
				<p class="cxs-plan-msg"><?php echo esc_html( $item['message'] ); ?></p>
				<div class="cxs-plan-tags">
					<?php if ( $item['essential'] ) : ?>
						<span class="cxs-pill cxs-critical"><?php esc_html_e( 'Do this first', 'conex-seo-audit' ); ?></span>
					<?php else : ?>
						<span class="cxs-pill cxs-<?php echo esc_attr( $item['status'] ); ?>">
							<?php
							/* translators: %s: number of points, e.g. +2.4. */
							echo esc_html( sprintf( __( '%s points', 'conex-seo-audit' ), $gain ) );
							?>
						</span>
					<?php endif; ?>
					<span class="cxs-effort cxs-effort-<?php echo esc_attr( $item['effort'] ); ?>"><?php echo esc_html( CXSEO_Progress::effort_label( $item['effort'] ) ); ?></span>
					<a class="cxs-link cxs-screen-only" href="#cxs-check-<?php echo esc_attr( $item['id'] ); ?>" data-cxs-goto>
						<?php esc_html_e( 'See how', 'conex-seo-audit' ); ?><span class="screen-reader-text">: <?php echo esc_html( $item['title'] ); ?></span>
					</a>
				</div>
				<?php if ( $item['marked'] && ! $item['done'] ) : ?>
					<p class="cxs-plan-again"><?php esc_html_e( 'You marked it as done, but the last analysis still finds it.', 'conex-seo-audit' ); ?></p>
				<?php endif; ?>
			</div>
		</li>
		<?php
	}

	/**
	 * Comparison with earlier analyses.
	 *
	 * @param array $report Report.
	 */
	private static function compare( $report ) {
		$earlier = array_slice( CXSEO_Progress::earlier( $report ), 0, self::MAX_COMPARE );
		?>
		<section class="cxs-card cxs-panel cxs-compare<?php echo $earlier ? '' : ' is-empty'; ?>" id="cxs-compare">
			<div class="cxs-panel-head">
				<div>
					<h2><?php esc_html_e( 'What changed', 'conex-seo-audit' ); ?></h2>
					<?php if ( $earlier ) : ?>
						<p class="cxs-screen-only">
							<label for="cxs-compare-with"><?php esc_html_e( 'Compared with', 'conex-seo-audit' ); ?></label>
							<select id="cxs-compare-with" data-cxs-compare-with>
								<?php foreach ( $earlier as $i => $snap ) : ?>
									<option value="<?php echo (int) $i; ?>"><?php echo esc_html( self::moment( $snap['t'] ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! $earlier ) : ?>
				<p class="cxs-panel-empty"><?php esc_html_e( 'After your next analysis you will see here what was fixed, what got worse and what is new.', 'conex-seo-audit' ); ?></p>
				<?php
			endif;
			foreach ( $earlier as $i => $snap ) {
				self::compare_panel( $i, CXSEO_Progress::compare( $snap, $report ) );
			}
			?>
		</section>
		<?php
	}

	/**
	 * Result of one comparison.
	 *
	 * @param int   $index   Position in the selector.
	 * @param array $compare Comparison.
	 */
	private static function compare_panel( $index, $compare ) {
		$delta  = $compare['after'] - $compare['before'];
		$tone   = $delta > 0 ? 'good' : ( $delta < 0 ? 'critical' : 'na' );
		$groups = array(
			'worse'  => array( __( 'Got worse', 'conex-seo-audit' ), 'critical' ),
			'new'    => array( __( 'New problems', 'conex-seo-audit' ), 'warning' ),
			'fixed'  => array( __( 'Fixed', 'conex-seo-audit' ), 'good' ),
			'better' => array( __( 'Improving', 'conex-seo-audit' ), 'info' ),
		);
		$any    = false;
		?>
		<div class="cxs-compare-panel" data-cxs-compare="<?php echo (int) $index; ?>" <?php echo $index ? 'hidden' : ''; ?>>
			<div class="cxs-delta">
				<span class="cxs-delta-num"><?php echo (int) $compare['before']; ?></span>
				<span class="cxs-delta-arrow" aria-hidden="true">→</span>
				<span class="cxs-delta-num"><?php echo (int) $compare['after']; ?></span>
				<span class="cxs-pill cxs-<?php echo esc_attr( $tone ); ?>">
					<?php
					if ( $delta ) {
						/* translators: %s: signed number of points, e.g. +4 or -7. */
						echo esc_html( sprintf( _n( '%s point', '%s points', abs( $delta ), 'conex-seo-audit' ), CXSEO_Schedule::signed( $delta ) ) );
					} else {
						esc_html_e( 'Same score', 'conex-seo-audit' );
					}
					?>
				</span>
				<span class="cxs-muted cxs-print-only">
					<?php
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'Compared with %s', 'conex-seo-audit' ), self::moment( $compare['time'] ) ) );
					?>
				</span>
			</div>
			<?php
			foreach ( $groups as $key => $group ) :
				if ( ! $compare[ $key ] ) {
					continue;
				}
				$any = true;
				?>
				<details class="cxs-group cxs-<?php echo esc_attr( $group[1] ); ?>" open>
					<summary><span class="cxs-dot" aria-hidden="true"></span><?php echo esc_html( $group[0] ); ?> <span class="cxs-group-count"><?php echo count( $compare[ $key ] ); ?></span></summary>
					<ul>
						<?php foreach ( $compare[ $key ] as $row ) : ?>
							<li>
								<a href="#cxs-check-<?php echo esc_attr( $row['id'] ); ?>" data-cxs-goto><?php echo esc_html( $row['title'] ); ?></a>
								<span class="cxs-group-score"><?php echo esc_html( null === $row['before'] ? $row['score'] . '%' : $row['before'] . '% → ' . $row['score'] . '%' ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
				<?php
			endforeach;
			if ( ! $any ) :
				?>
				<p class="cxs-panel-empty"><?php esc_html_e( 'No indicator changed.', 'conex-seo-audit' ); ?></p>
				<?php
			endif;
			foreach ( $compare['notes'] as $note ) :
				?>
				<p class="cxs-muted cxs-compare-note"><?php echo esc_html( $note ); ?></p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Score of the latest analyses.
	 */
	private static function history() {
		$history = get_option( 'cxseo_history', array() );
		$history = is_array( $history ) ? array_slice( $history, -8 ) : array();
		?>
		<section class="cxs-card cxs-panel cxs-history<?php echo count( $history ) < 2 ? ' cxs-screen-only' : ''; ?>">
			<h2><?php esc_html_e( 'Score history', 'conex-seo-audit' ); ?></h2>
			<?php if ( count( $history ) < 2 ) : ?>
				<p class="cxs-muted"><?php esc_html_e( 'Run the analysis again after making improvements to see your progress here.', 'conex-seo-audit' ); ?></p>
			<?php endif; ?>
			<div class="cxs-chart" role="list">
				<?php
				foreach ( $history as $point ) :
					$value = (int) $point['s'];
					$date  = wp_date( get_option( 'date_format' ), (int) $point['t'] );
					?>
					<div class="cxs-chart-col" role="listitem" title="<?php echo esc_attr( $date . ' · ' . $value . '/100' ); ?>">
						<span class="cxs-chart-val"><?php echo (int) $value; ?></span>
						<span class="cxs-chart-track"><span class="cxs-chart-bar cxs-<?php echo esc_attr( CXSEO_Admin::status_for( $value ) ); ?>" style="--cxs-h:<?php echo (int) max( 4, $value ); ?>%"></span></span>
						<span class="cxs-chart-date"><?php echo esc_html( wp_date( 'j M', (int) $point['t'] ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Date and time in the format of the site.
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function moment( $time ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $time );
	}

	/* ------------------------------------------------------------------ */
	/* Cover of the printed report                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Classes that hide the brand of the plugin on the PDF when the person adds their own.
	 *
	 * @return string
	 */
	public static function brand_classes() {
		$settings = CXSEO_Admin::settings();
		return ( $settings['brand_logo'] || '' !== $settings['brand_name'] ? ' is-branded' : '' ) . ( $settings['brand_credit'] ? '' : ' no-credit' );
	}

	/**
	 * Header of the PDF, with the brand of whoever prepares the report. Only visible when printing.
	 *
	 * @param array $report Report.
	 */
	public static function cover( $report ) {
		$settings = CXSEO_Admin::settings();
		$logo     = $settings['brand_logo'] ? wp_get_attachment_image_url( (int) $settings['brand_logo'], 'medium_large' ) : '';
		$branded  = $logo || '' !== $settings['brand_name'];
		?>
		<section class="cxs-cover<?php echo $branded ? ' has-brand' : ''; ?>">
			<?php if ( $branded ) : ?>
				<div class="cxs-cover-brand">
					<?php if ( $logo ) : ?>
						<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $settings['brand_name'] ); ?>">
					<?php endif; ?>
					<div class="cxs-cover-from">
						<?php if ( '' !== $settings['brand_name'] ) : ?>
							<strong><?php echo esc_html( $settings['brand_name'] ); ?></strong>
						<?php endif; ?>
						<?php if ( '' !== $settings['brand_contact'] ) : ?>
							<span><?php echo esc_html( $settings['brand_contact'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
			<div class="cxs-cover-title">
				<span class="cxs-eyebrow"><?php esc_html_e( 'SEO report', 'conex-seo-audit' ); ?></span>
				<div class="cxs-cover-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
				<div class="cxs-cover-meta"><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) . ' · ' . wp_date( get_option( 'date_format' ), (int) $report['time'] ) ); ?></div>
			</div>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Help                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Discreet card that offers help from the creators of the plugin.
	 *
	 * @param array|null $report Report.
	 */
	public static function help( $report ) {
		if ( ! $report || get_user_meta( get_current_user_id(), 'cxseo_hide_help', true ) ) {
			return;
		}
		$spanish = 0 === strpos( get_user_locale(), 'es' );
		?>
		<aside class="cxs-card cxs-helpcard" data-cxs-helpcard>
			<span class="dashicons dashicons-sos" aria-hidden="true"></span>
			<div class="cxs-helpcard-body">
				<h2><?php esc_html_e( 'Need a hand with these improvements?', 'conex-seo-audit' ); ?></h2>
				<p>
					<?php esc_html_e( 'Conex, the creator of this plugin, can help you apply them. The button opens our contact page and does not send any data about your site.', 'conex-seo-audit' ); ?>
					<?php
					if ( ! $spanish ) {
						esc_html_e( 'Service in Spanish.', 'conex-seo-audit' );
					}
					?>
				</p>
			</div>
			<div class="cxs-helpcard-actions">
				<a class="cxs-btn cxs-btn-secondary" href="https://conex.cl/contacto/?utm_source=conex-seo-audit&amp;utm_medium=plugin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ask Conex for help', 'conex-seo-audit' ); ?> <span aria-hidden="true">↗</span></a>
				<button type="button" class="cxs-link" data-cxs-hide-help><?php esc_html_e( 'Do not show again', 'conex-seo-audit' ); ?></button>
			</div>
		</aside>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Settings form.
	 *
	 * @param array $settings Settings.
	 */
	public static function settings( $settings ) {
		?>
		<section class="cxs-card cxs-settings" id="cxs-settings">
			<h2><?php esc_html_e( 'Settings', 'conex-seo-audit' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php settings_fields( 'cxseo_settings_group' ); ?>
				<div class="cxs-settings-grid">
					<?php
					self::settings_analysis( $settings );
					self::settings_auto( $settings );
					self::settings_brand( $settings );
					?>
				</div>
				<div class="cxs-settings-foot">
					<button type="submit" class="cxs-btn cxs-btn-primary"><?php esc_html_e( 'Save settings', 'conex-seo-audit' ); ?></button>
					<p class="cxs-muted"><?php esc_html_e( 'Privacy: the analysis runs on your server and only reads your own site. The “Measure with Google” button sends your homepage address to the Google PageSpeed Insights API from your browser.', 'conex-seo-audit' ); ?></p>
				</div>
			</form>
		</section>
		<?php
	}

	/**
	 * Settings of the analysis.
	 *
	 * @param array $settings Settings.
	 */
	private static function settings_analysis( $settings ) {
		?>
		<div class="cxs-settings-col">
			<h3><span class="dashicons dashicons-search" aria-hidden="true"></span><?php esc_html_e( 'Analysis', 'conex-seo-audit' ); ?></h3>
			<p class="cxs-field">
				<label for="cxseo-max"><?php esc_html_e( 'Maximum pages to crawl', 'conex-seo-audit' ); ?></label>
				<select id="cxseo-max" name="cxseo_settings[max_urls]">
					<?php foreach ( CXSEO_Admin::crawl_limits() as $limit ) : ?>
						<option value="<?php echo (int) $limit; ?>" <?php selected( (int) $settings['max_urls'], $limit ); ?>><?php echo esc_html( number_format_i18n( $limit ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="cxs-help"><?php esc_html_e( 'More pages give a more complete diagnosis but take longer. 100 is enough for most sites.', 'conex-seo-audit' ); ?></span>
			</p>
			<p class="cxs-field">
				<label for="cxseo-key"><?php esc_html_e( 'Google PageSpeed API key (optional)', 'conex-seo-audit' ); ?></label>
				<input type="text" id="cxseo-key" name="cxseo_settings[psi_key]" value="<?php echo esc_attr( $settings['psi_key'] ); ?>" autocomplete="off" spellcheck="false" placeholder="AIza…">
				<span class="cxs-help">
					<?php esc_html_e( 'Without a key Google allows a few free measurements a day. A free key from Google Cloud removes that limit.', 'conex-seo-audit' ); ?>
					<a href="https://developers.google.com/speed/docs/insights/v5/get-started" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to get one', 'conex-seo-audit' ); ?> ↗</a>
				</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Settings of the automatic analysis.
	 *
	 * @param array $settings Settings.
	 */
	private static function settings_auto( $settings ) {
		$frequencies = array(
			'off'     => __( 'Off', 'conex-seo-audit' ),
			'weekly'  => __( 'Every week', 'conex-seo-audit' ),
			'monthly' => __( 'Every month', 'conex-seo-audit' ),
		);
		$notify      = array(
			'changes' => __( 'Only if something gets worse', 'conex-seo-audit' ),
			'always'  => __( 'After every automatic analysis', 'conex-seo-audit' ),
		);
		$last        = get_option( 'cxseo_auto_last' );
		$next        = wp_next_scheduled( CXSEO_Schedule::START );
		?>
		<div class="cxs-settings-col">
			<h3><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e( 'Automatic analysis', 'conex-seo-audit' ); ?></h3>
			<p class="cxs-field">
				<label for="cxseo-auto"><?php esc_html_e( 'Frequency', 'conex-seo-audit' ); ?></label>
				<select id="cxseo-auto" name="cxseo_settings[auto]">
					<?php foreach ( $frequencies as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['auto'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="cxs-help"><?php esc_html_e( 'It runs in the background in the early morning.', 'conex-seo-audit' ); ?></span>
			</p>
			<p class="cxs-field">
				<label for="cxseo-notify"><?php esc_html_e( 'Email me', 'conex-seo-audit' ); ?></label>
				<select id="cxseo-notify" name="cxseo_settings[notify]">
					<?php foreach ( $notify as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['notify'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="cxs-field">
				<label for="cxseo-email"><?php esc_html_e( 'Send to', 'conex-seo-audit' ); ?></label>
				<input type="text" id="cxseo-email" name="cxseo_settings[email]" value="<?php echo esc_attr( $settings['email'] ); ?>" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
				<span class="cxs-help"><?php esc_html_e( 'Up to 5 addresses separated by commas. If empty, the site administrator receives it.', 'conex-seo-audit' ); ?></span>
			</p>
			<p>
				<button type="button" class="cxs-btn cxs-btn-secondary cxs-btn-sm" data-cxs-test-email><?php esc_html_e( 'Email the current report', 'conex-seo-audit' ); ?></button>
			</p>
			<p class="cxs-help" data-cxs-email-status role="status" hidden></p>
			<?php if ( $next || $last ) : ?>
				<ul class="cxs-auto-state">
					<?php if ( $next ) : ?>
						<li>
							<?php
							/* translators: %s: date and time. */
							echo esc_html( sprintf( __( 'Next: %s', 'conex-seo-audit' ), self::moment( $next ) ) );
							?>
						</li>
					<?php endif; ?>
					<?php if ( is_array( $last ) ) : ?>
						<li class="<?php echo '' !== $last['error'] ? 'is-error' : ''; ?>">
							<?php
							if ( '' !== $last['error'] ) {
								/* translators: 1: date and time, 2: error message. */
								echo esc_html( sprintf( __( 'Last: %1$s, could not finish. %2$s', 'conex-seo-audit' ), self::moment( $last['time'] ), $last['error'] ) );
							} else {
								/* translators: %s: date and time. */
								echo esc_html( sprintf( __( 'Last: %s, completed.', 'conex-seo-audit' ), self::moment( $last['time'] ) ) );
							}
							?>
						</li>
					<?php endif; ?>
				</ul>
			<?php endif; ?>
			<?php if ( 'off' !== $settings['auto'] && defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
				<p class="cxs-help"><?php esc_html_e( 'This site has WP-Cron disabled (DISABLE_WP_CRON). Automatic analysis works only if your hosting calls wp-cron.php with a scheduled task.', 'conex-seo-audit' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings of the client report.
	 *
	 * @param array $settings Settings.
	 */
	private static function settings_brand( $settings ) {
		$logo = $settings['brand_logo'] ? wp_get_attachment_image_url( (int) $settings['brand_logo'], 'medium' ) : '';
		?>
		<div class="cxs-settings-col">
			<h3><span class="dashicons dashicons-media-document" aria-hidden="true"></span><?php esc_html_e( 'Your brand on the PDF', 'conex-seo-audit' ); ?></h3>
			<div class="cxs-field" data-cxs-logo>
				<span class="cxs-field-label"><?php esc_html_e( 'Logo', 'conex-seo-audit' ); ?></span>
				<div class="cxs-logo-box">
					<img src="<?php echo esc_url( $logo ); ?>" alt="" <?php echo $logo ? '' : 'hidden'; ?>>
					<input type="hidden" name="cxseo_settings[brand_logo]" value="<?php echo (int) $settings['brand_logo']; ?>">
					<button type="button" class="cxs-btn cxs-btn-secondary cxs-btn-sm" data-cxs-logo-pick><?php esc_html_e( 'Choose image', 'conex-seo-audit' ); ?></button>
					<button type="button" class="cxs-link" data-cxs-logo-clear <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'conex-seo-audit' ); ?></button>
				</div>
			</div>
			<p class="cxs-field">
				<label for="cxseo-brand"><?php esc_html_e( 'Name', 'conex-seo-audit' ); ?></label>
				<input type="text" id="cxseo-brand" name="cxseo_settings[brand_name]" value="<?php echo esc_attr( $settings['brand_name'] ); ?>" maxlength="120">
			</p>
			<p class="cxs-field">
				<label for="cxseo-contact"><?php esc_html_e( 'Contact line', 'conex-seo-audit' ); ?></label>
				<input type="text" id="cxseo-contact" name="cxseo_settings[brand_contact]" value="<?php echo esc_attr( $settings['brand_contact'] ); ?>" maxlength="200">
				<span class="cxs-help"><?php esc_html_e( 'Website, email or phone.', 'conex-seo-audit' ); ?></span>
			</p>
			<p class="cxs-check-field">
				<label><input type="checkbox" name="cxseo_settings[brand_credit]" value="1" <?php checked( (int) $settings['brand_credit'], 1 ); ?>> <?php esc_html_e( 'Mention Conex SEO Audit at the end of the PDF', 'conex-seo-audit' ); ?></label>
			</p>
		</div>
		<?php
	}
}
