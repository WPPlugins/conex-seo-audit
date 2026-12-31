<?php
/**
 * Plugin Name:       Conex SEO Audit
 * Description:       Complete SEO audit for WordPress. Crawls your site like a search engine and scores every indicator with green, yellow and red bars: indexing, content, links, images, speed, Core Web Vitals, structured data, security, WooCommerce and AI search.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            conex.cl
 * Author URI:        https://conex.cl/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       conex-seo-audit
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

define( 'CXSEO_VERSION', '1.1.0' );
define( 'CXSEO_FILE', __FILE__ );
define( 'CXSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'CXSEO_URL', plugin_dir_url( __FILE__ ) );

require_once CXSEO_DIR . 'includes/class-cxseo-http.php';
require_once CXSEO_DIR . 'includes/class-cxseo-html.php';
require_once CXSEO_DIR . 'includes/class-cxseo-robots.php';
require_once CXSEO_DIR . 'includes/class-cxseo-collector.php';
require_once CXSEO_DIR . 'includes/class-cxseo-auditor.php';
require_once CXSEO_DIR . 'includes/class-cxseo-checks.php';
require_once CXSEO_DIR . 'includes/class-cxseo-progress.php';
require_once CXSEO_DIR . 'includes/class-cxseo-schedule.php';
require_once CXSEO_DIR . 'includes/class-cxseo-panels.php';
require_once CXSEO_DIR . 'includes/class-cxseo-admin.php';

CXSEO_Admin::init();
CXSEO_Schedule::init();

register_deactivation_hook( __FILE__, array( 'CXSEO_Schedule', 'deactivate' ) );
