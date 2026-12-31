=== Conex SEO Audit ===
Contributors: alvarocamus
Tags: seo, seo audit, site audit, core web vitals, sitemap
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Complete SEO audit: crawls your site like Google and scores 90+ indicators with green, yellow and red bars and clear steps to fix each one.

== Description ==

**Conex SEO Audit** tells you, in plain language, what is helping and what is hurting your rankings on Google, Bing and AI search engines.

Instead of guessing from settings, it **crawls your real pages like a search engine does**: it reads your robots.txt and XML sitemaps, downloads every page, follows the internal links, measures response times and inspects the HTML that Googlebot actually receives. Then it scores every indicator from 0 to 100 with a colored bar:

* **Green (80–100): good**
* **Yellow (50–79): fair, room to improve**
* **Red (0–49): poor, fix it first**

Each indicator explains what was found, why it matters and **exactly how to improve it**, with direct links to the WordPress screen where you fix it and the list of affected URLs, posts or images (with “Edit” buttons).

It works with any theme and page builder (Gutenberg, Flatsome, Elementor, Divi…) and alongside your SEO plugin (Yoast SEO, Rank Math, All in One SEO, SEOPress…): it audits the final result, whichever plugin produced it.

= What it analyzes (90+ indicators in 10 categories) =

**1. WordPress fundamentals**
Search engine visibility setting, permalink structure, site title and tagline, SEO plugin conflicts, default “Hello world” content, default category, site icon and publishing activity.

**2. Crawling and indexing**
Homepage status and redirect chains, noindex on the homepage, robots.txt (existence, server errors, rules that block Google, Bing, CSS or JavaScript), XML sitemaps (discovery, errors, lastmod), sitemap URLs that redirect, fail, have noindex or a different canonical, 4xx/5xx pages, canonical tags, HTTP to HTTPS redirect, www vs non-www duplication, real 404 handling (soft 404), internal search results, attachment pages, thin tag archives, hreflang for multilingual sites and Search Console / Bing verification.

**3. Content and on-page SEO**
Missing, too short, too long and duplicated titles and meta descriptions, H1 headings, duplicated SEO tags caused by plugin conflicts, thin content (main content only, without menus and footer), URL structure, page language, mobile viewport and content freshness.

**4. Links**
Broken internal links (with the page that links to them), links that point to redirects, orphan pages, pages without contextual internal links, links without anchor text and internal nofollow links.

**5. Images**
Missing alt attributes, alternative text in the media library, WebP/AVIF delivery (tested as a real browser requests it), image weight, lazy loading, width/height attributes (layout shift), oversized uploads and featured images.

**6. Speed and Core Web Vitals**
Server response time (TTFB), response time of every crawled page, page cache detection (LiteSpeed, Cloudflare, WP Rocket, WP Super Cache and more), GZIP/Brotli compression, render-blocking resources, DOM size, browser caching of static files and autoloaded options size. With one click it also measures **LCP, INP and CLS** with real Chrome user data plus the Lighthouse performance, SEO, accessibility and best-practices scores through Google PageSpeed Insights.

**7. Structured data and social**
Schema.org on the homepage, Organization/LocalBusiness identity with logo, invalid JSON-LD, Article markup on posts, breadcrumbs, Open Graph tags for Facebook, WhatsApp and LinkedIn, share images and X (Twitter) cards.

**8. Security and trust**
HTTPS, SSL certificate validity and expiry, mixed content, PHP errors visible to visitors and search engines, signs of SEO spam injected by hacks, publicly readable debug.log, directory listing, security headers, PHP version support and pending WordPress, plugin and theme updates.

**9. WooCommerce store** (only when WooCommerce is active)
Product rich results (Product markup with price), product descriptions and images, category descriptions, brand and GTIN identifiers, out-of-stock products and cart/checkout/account pages kept out of the index.

**10. AI search engines**
Access for the crawlers of Google AI Overviews, Bing/Copilot, ChatGPT Search, Perplexity and Claude, AI training crawlers you block (for information), content readable without JavaScript, llms.txt and IndexNow.

= From diagnosis to results =

* **Action plan:** the 10 improvements that add the most points, in order, with the estimated gain and how hard each one is. Tick what you have done and the next analysis checks it.
* **Automatic analysis:** every week or every month, in the background, with an email when something gets worse (or after every analysis, if you prefer).
* **Comparison:** what was fixed, what got worse and what is new since any of your latest analyses.
* **Ignore what does not apply** to your site: it leaves the score and the plan, and you can restore it whenever you want.
* **PDF with your brand:** a summary ready for your clients, with your logo, name and contact details, or the full report with every affected page.

= Main features =

* One overall SEO score plus a score per category, with green, yellow and red bars.
* Filters to show only poor, fair, good or informative indicators.
* Expandable lists of affected URLs, posts, products and images with edit links.
* Score history to track your progress after each improvement.
* Dashboard widget with your score and top priorities, and a menu badge with the number of critical issues.
* Runs in short steps with a progress bar, so it works on shared hosting without timeouts.
* Read-only: it never changes your content or your site’s settings.
* Lightweight: it loads nothing on the front end of your site.
* Fully translatable through translate.wordpress.org.

== Installation ==

1. Upload the `conex-seo-audit` folder to `/wp-content/plugins/`, or install it from **Plugins → Add New → Upload Plugin**.
2. Activate the plugin.
3. Go to **SEO Audit** in the admin menu and click **Run the first analysis**.
4. Optional: click **Measure with Google** to add Core Web Vitals from Google PageSpeed Insights.

Only administrators (users with the `manage_options` capability) can see the report and run the analysis.

== Frequently Asked Questions ==

= Does it replace Yoast SEO, Rank Math or my SEO plugin? =

No. Your SEO plugin is where you write titles, descriptions and schema. Conex SEO Audit checks the final result on your live pages and tells you what is missing or wrong, whichever plugin generated it.

= How long does the analysis take? =

Usually between 1 and 5 minutes. It depends on the number of pages (25 to 500, set in the settings) and the speed of your server. Keep the tab open while it runs. The automatic analysis does not need any tab open.

= Will it slow down my site? =

No. Nothing runs on the front end. During the analysis the plugin requests your own pages one by one, like a single visitor browsing quickly. The automatic analysis runs in the early morning, in short steps.

= The automatic analysis or its email does not arrive. Why? =

WordPress starts scheduled tasks when someone visits the site, so on a site with few visits it can start later. If your site has `DISABLE_WP_CRON` active, your hosting must call `wp-cron.php` with a scheduled task. To test the email, use the button **Email the current report** in the settings: if it does not arrive, install an SMTP plugin or ask your hosting provider.

= If I ignore an indicator, does the score change? =

Yes. The score is calculated without the ignored indicators, and the report always says how many you left out. The indicators that decide whether your site can appear in search engines, such as HTTPS or the search engine visibility setting, cannot be ignored.

= The homepage could not be loaded. Why? =

Some hosting providers block requests from the server to itself (loopback). If your site works in the browser, check **Tools → Site Health** or ask your hosting provider to allow loopback requests.

= Why do I need a Google API key? =

You do not need one. Without a key Google allows a few free PageSpeed measurements per day. If you reach that limit, a free key from Google Cloud removes it.

= Does it work with WooCommerce and multilingual sites? =

Yes. The WooCommerce category appears automatically when WooCommerce is active, and hreflang is checked when WPML, Polylang, TranslatePress, Weglot or GTranslate is active.

= Does it send my data anywhere? =

The full analysis runs on your own server and only requests URLs of your own site. Nothing is sent to conex.cl: the button that offers our help is a normal link to our contact page, without any data about your site, and you can hide it. The report emails are sent by your own WordPress to the addresses you choose. The only external service is Google PageSpeed Insights, and only when you click “Measure with Google” (see the External services section).

== External services ==

This plugin can connect to the **Google PageSpeed Insights API** to measure Core Web Vitals (LCP, INP, CLS) and Lighthouse scores of your homepage.

* **When:** only when an administrator clicks the “Measure with Google” button. It never runs automatically.
* **What is sent:** the URL of your homepage and, if you saved one in the settings, your own Google API key. The request is made from the administrator’s browser directly to Google.
* **What is stored:** the resulting scores and metrics are saved in your WordPress database.
* Service provided by Google: [Google APIs Terms of Service](https://developers.google.com/terms) and [Google Privacy Policy](https://policies.google.com/privacy).

The rest of the analysis only makes HTTP requests from your server to your own site (homepage, pages listed in your sitemaps, robots.txt, sitemaps and internal links).

== Screenshots ==

1. Overall score, action plan and what changed since the last analysis.
2. Scores by category and indicators with green, yellow and red bars and how to improve each one.
3. List of affected URLs with direct edit links.
4. PDF report with your own logo, ready for a client.
5. Email of the automatic analysis.
6. Settings: automatic analysis, email and your brand.
7. Dashboard widget with the score and top priorities.
8. Mobile view of the report.

== Changelog ==

= 1.1.0 =
* New: automatic analysis every week or every month, with an email when something gets worse or after every analysis.
* New: comparison with your latest analyses: fixed, worse, new and improving.
* New: action plan with the 10 improvements that add the most points, their estimated gain and difficulty.
* New: ignore the indicators that do not apply to your site, and restore them at any time.
* New: PDF for clients with your logo, name and contact details, besides the full PDF.
* New: optional link to ask Conex for help, which you can hide.
* Improved: the default category is now also reported when it is correct.

= 1.0.0 =
* First public release by conex.cl.
* 90+ indicators in 10 categories: WordPress fundamentals, crawling and indexing, content, links, images, speed and Core Web Vitals, structured data and social, security, WooCommerce and AI search engines.
* Real crawl of the site based on robots.txt and XML sitemaps.
* Google PageSpeed Insights integration (optional, on demand).
* Score history, dashboard widget, filters and printable report.

== Upgrade Notice ==

= 1.1.0 =
Automatic analysis with email, comparison between analyses, action plan, ignored indicators and PDF with your own logo.

= 1.0.0 =
First release.
