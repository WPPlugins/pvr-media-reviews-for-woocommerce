=== Photo & Video Reviews for WooCommerce — PVR Media Reviews ===
Contributors: lebedgor
Tags: woocommerce reviews, product reviews, video reviews, photo reviews, customer reviews, review images, review videos, media reviews, review seo
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.1
Stable tag: 1.0.1
WC requires at least: 7.0
WC tested up to: 9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers add real photo and video reviews to your WooCommerce products. Video is compressed right in the visitor's browser — no FFmpeg, no server load. Pro adds an SEO-friendly All Reviews page that turns customer reviews into organic search traffic.

== Description ==

**PVR Media Reviews for WooCommerce** lets customers add photo and video reviews to your products — and unlike other review plugins, all video processing happens right in the visitor's browser. Videos are compressed client-side before upload, so your server never touches raw video files. No FFmpeg, no extra CPU load, no need to upgrade hosting just to support video reviews.

Real photos and videos from real customers are some of the strongest social proof a product page can have. PVR Media Reviews makes it easy for shoppers to add them — and easy for store owners to display them — without slowing the site down.

= Turn Your Reviews Into an SEO Traffic Channel (Pro) =

Most review plugins bury reviews inside individual product pages, invisible to search engines as a standalone destination. PVR Media Reviews Pro adds a dedicated **All Reviews page** for your entire store — a single place where shoppers can browse and filter every review by category, rating, and helpfulness.

Each category filter generates its own URL with an automatically built SEO title and meta description, based on a template you control in settings. In practice, this means every product category gets its own review landing page that can rank in Google for searches like "[category] reviews" — turning your customers' reviews into a genuine source of organic traffic, not just decoration on product pages.

* One central page listing all reviews across the store
* Filter by category, star rating, and helpfulness
* Auto-generated, customizable SEO title & meta description per filtered view
* Each category becomes its own indexable, search-friendly landing page

= Key Features =

* **Photo & Video Uploads** — customers can attach media files directly to their reviews
* **Client-Side Video Compression** — videos are compressed in the browser before upload, reducing file sizes significantly
* **Video Thumbnails** — automatic thumbnail generation for video reviews
* **Helpful Voting** — customers can mark reviews as helpful or unhelpful
* **Store Replies** — store owners can reply to customer reviews
* **Reviewer Avatars** — customers can upload profile photos
* **Schema Markup** — rich snippet support for search engines
* **Email Notifications** — configurable notification emails for new reviews
* **Custom Criteria Ratings** (Pro) — add custom rating criteria per product category
* **Email Reminders** (Pro) — send follow-up emails to request reviews
* **Coupons for Reviews** (Pro) — offer discount coupons as incentives
* **Analytics Dashboard** (Pro) — track review statistics and trends
* **Carousel & Grid Layouts** (Pro) — display reviews in different layouts
* **All Reviews Page** (Pro) — a dedicated store-wide page listing every product review, filterable by category, rating, and helpfulness. SEO title and description are generated automatically from a customizable template, turning each category filter into an SEO-friendly landing page that attracts organic search traffic

= How It Works =

1. Install the plugin and activate it
2. Customers see an enhanced review form on product pages
3. They can upload photos (JPEG, PNG, WebP, GIF) and videos (MP4, WebM)
4. Videos are automatically compressed in the browser before uploading
5. Reviews appear with media galleries, helpful voting, and reply threads

= Developer Friendly =

* Built on native WordPress comments (`comment_type = 'review'`)
* Extends WooCommerce reviews — does not replace them
* Full data model using custom tables with `{$wpdb->prefix}pvr_` prefix
* Client-side processing with no server-side FFmpeg dependency
* Translation-ready with JSON-backed i18n fallback layer
* Well-documented hooks and filters for customization

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/pvr-media-reviews-for-woocommerce/`, or install through the WordPress Plugins screen
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Ensure WooCommerce is installed and active
4. Navigate to **PVR Media Reviews > Settings** to configure options

== External Services ==

This plugin optionally connects to Google reCAPTCHA v3 to protect review submissions from spam.

* **What it is:** Google reCAPTCHA is a security service that distinguishes humans from bots.
* **What data is sent:** The reCAPTCHA token (generated client-side) and the page action label are sent to Google's verification endpoint when a review is submitted. No personal data beyond the IP address (which is handled by Google's own privacy policy) is transmitted.
* **When it is sent:** Only when the "reCAPTCHA" option is enabled in plugin settings AND a visitor submits a review.
* **Links:**
  * Google reCAPTCHA Terms of Service: https://policies.google.com/terms
  * Google Privacy Policy: https://policies.google.com/privacy

Note: Reviewer avatars are uploaded and stored locally on your WordPress server. This plugin does not use Gravatar or any external avatar service. Avatars are managed entirely through the plugin's own upload system (PVREV_Avatar class) and stored in the WordPress uploads directory.

== Frequently Asked Questions ==

= Can customers upload photos to WooCommerce reviews? =

Yes. PVR Media Reviews adds a photo and video upload field directly to the WooCommerce review form, so customers can attach real photos and videos of the product to their review with no extra setup required.

= Does this plugin slow down my site? =

No. All video compression happens in the visitor's browser before upload, so your server never processes raw video files. There is no FFmpeg dependency and no extra CPU load, so you don't need to upgrade hosting to support video reviews.

= Can this plugin help my store get more organic search traffic? =

Yes, with the Pro version. The All Reviews page lets shoppers filter reviews by category, rating, and helpfulness, and each filtered view gets its own auto-generated SEO title and meta description based on a template you configure. This turns every product category into its own indexable landing page built entirely from your customers' reviews.

= Does this plugin replace WooCommerce reviews? =

No. The plugin extends native WooCommerce reviews stored as WordPress comments. All reviews remain fully compatible with WooCommerce and can be migrated at any time.

= How does video compression work? =

Videos are compressed entirely in the browser using the MediaRecorder API and Canvas. No server-side processing is required. The compressed video is then uploaded to your WordPress media library.

= What video formats are supported? =

The plugin supports MP4 and WebM formats. Compression output depends on browser support — Chrome/Edge produce WebM, Safari produces MP4.

= What is the maximum video size? =

By default, the maximum video file size is 50 MB. This can be configured in the plugin settings under the Limits tab.

= Does it work without WooCommerce? =

No. The plugin requires WooCommerce to be installed and active. It extends WooCommerce's built-in review system.

= Is there a Pro version? =

Yes. The Pro version adds custom criteria ratings, email reminders, review coupons, analytics, carousel/grid layouts, and social proof widgets.

= What PHP version is required? =

PHP 7.1 or higher.

== Screenshots ==

1. Customers can upload photo and video reviews directly on the product page
2. Reviewer avatar upload and star rating selection
3. Real-time preview while a video review is compressed in the browser
4. Product reviews displayed with photo gallery and helpful voting
5. Modal window with embedded video player for a customer's video review
6. Plugin settings page with a clean, card-based admin UI
7. Full gallery view of all photo and video reviews for a product

== Changelog ==

= 1.0.1 =
* Minor bug fixes and stability improvements

= 1.0.0 =
* Initial release
* Photo and video uploads for WooCommerce reviews
* Client-side video compression using MediaRecorder API
* Automatic video thumbnail generation
* Helpful/unhelpful voting system
* Store reply threads
* Reviewer avatars with crop modal
* Schema markup for rich snippets
* Configurable email notifications
* Custom rating criteria system (Pro)
* Email review reminders (Pro)
* Review coupons (Pro)
* Analytics dashboard (Pro)
* Carousel and grid review layouts (Pro)
* All Reviews page with category/rating/helpfulness filters and SEO templating (Pro)
* Full i18n support (English, Spanish, French, Russian, German, Polish, Brazilian Portuguese)

== Upgrade Notice ==

= 1.0.1 =
Recommended update: bug fixes and stability improvements.
