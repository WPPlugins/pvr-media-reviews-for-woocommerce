=== Photo & Video Reviews for WooCommerce — PVR Media Reviews ===
Contributors: lebedgor
Tags: woocommerce, photo reviews, video reviews, product reviews, customer reviews
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.1
Stable tag: 1.3.8
WC requires at least: 7.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Photo and video reviews for WooCommerce. Browser-side video compression, media galleries, helpful voting and store replies.

== Description ==

Live Demo: [demo.pv-reviews.site](https://demo.pv-reviews.site/)

**Photo & Video Reviews for WooCommerce (PVR Media Reviews)** empowers your customers to share authentic visual proof by adding photos and videos to their product reviews. 

Unlike other media review plugins that overwhelm your web server, PVR processes and compresses videos directly in the customer's browser before upload. This delivers lightning-fast uploads, saves bandwidth and storage, and eliminates the need for server-side FFmpeg or expensive hosting upgrades.

= Why Choose PVR Media Reviews? =

* **In-Browser Video Compression** — Videos (MP4, WebM) are automatically compressed client-side via modern Canvas & MediaRecorder APIs before uploading. Zero server CPU load.
* **Authentic Visual Social Proof** — Let shoppers upload photos and videos to build buyer confidence and boost conversion rates.
* **100% Native WooCommerce Integration** — Extends WooCommerce reviews using native WordPress comments (`comment_type = 'review'`). Clean, reliable, and portable.
* **Built-in Rich Snippets (Schema.org / JSON-LD)** — Automatically injects `AggregateRating` and `Review` structured data so your star ratings appear directly in Google search results. Compatible with Yoast SEO and Rank Math.
* **Interactive Media Experience** — Modern modal popups, responsive photo galleries, customer avatars with cropping, and built-in video player.
* **Community & Trust** — Helpful/unhelpful voting on reviews and verified store owner reply badges.

= Free Features =

* **Photo & Video Reviews** — Customers can attach multiple photos (JPG, PNG, WebP, GIF) and videos (MP4, WebM, MOV) to any review.
* **Client-Side Video Compression** — Automatic compression in the user's browser with real-time progress preview and thumbnail creation.
* **Reviews Block Replacement Toggle** — The plugin replaces the theme's reviews block on product pages with its own (rating summary, media galleries, helpful voting, store replies). A single "Replace the theme reviews block" switch in General Settings keeps the theme block when you don't need it — and when it's off, plugin scripts and styles are not loaded on product pages at all, so nothing slows the page down.
* **Reviews Block Anywhere — Shortcode & Elementor Widget** — `[pvr_reviews product="123"]` renders the full reviews block on any page: landing pages, builder pages, classic content. Attributes: `product`, `per_page`, `show_more`, `pagination`. Elementor users get a native "PVR Reviews" widget under its own panel category — it works with the free Elementor version.
* **Reviews Block Widget Settings** — A dedicated tab with shortcode defaults (default product, reviews per page, Show more, page numbers) and a live shortcode builder — configure once and copy the shortcode.
* **Flexible List Navigation** — Configurable reviews per page with an AJAX "Show more" button and/or numbered pagination. Navigation always stays on the current page and AJAX rebuilds keep the block's own settings.
* **Theme-Adaptive Design System** — The Design tab ships four style presets (Branded, Theme-adaptive, Flat, Minimal), sliders for the base font size, corner radius, avatar, stars, thumbnails and spacing, a full element visibility list, a customizable dark palette, named design presets with JSON import/export, and a custom CSS/JS tab. The live preview renders the real front-end stylesheet, so every change is visible before you save.
* **Builder-Aware Asset Loading** — Shortcode and widget content is detected inside Elementor, Bricks and Breakdance page data (even when the classic content is empty), so assets load exactly where the block is used — and nowhere else.
* **Standalone Review Form Widget** — Place the complete review form on any page (e.g. a "Share Your Experience" page) with the [pvr_review_form] shortcode. Includes a product autocomplete with thumbnails; products can be preselected via the shortcode attribute, URL parameter or saved defaults.
* **Form Field Controls** — Turn the reviewer avatar, photo upload, video upload, product info, Pros/Cons, phone and city on or off; separate Disabled options for review replies and helpful voting.
* **Reviewer Avatars** — Allow customers to upload custom profile pictures with an interactive crop tool.
* **Helpful Voting System** — Visitors can vote whether a review was helpful or not.
* **Store Owner Replies** — Respond publicly to customer reviews with a verified store badge.
* **Rich Snippets & Schema Markup** — Google Rich Snippets support (`AggregateRating` and `Review` JSON-LD) out of the box.
* **Email Notifications** — Configurable email alerts for new reviews and customer replies.
* **Design Tab** — Match your brand: light/dark/auto color scheme, custom accent, card and text colors, and corner radius, all applied through CSS variables.
* **Theme-Friendly Templates & Filters** — Theme-overridable templates (review item, list and form) plus documented output filters and hooks for deep customization.
* **Anti-Spam & Moderation** — Built-in honeypot protection, IP rate limiting, and optional Google reCAPTCHA v3 support.
* **Multilingual & Translation Ready** — Bundled translations for English, Spanish, French, German, Polish, Brazilian Portuguese, and Russian.

= Pro Features =

* **Automated Review Reminders** — Schedule automated follow-up emails after completed orders to request reviews.
* **Review Discount Coupons** — Incentivize customers by automatically sending discount coupons for text, photo, or video reviews.
* **Multi-Criteria Ratings** — Define custom rating criteria (e.g. Quality, Size, Shipping) per product category.
* **SEO All Reviews Page** — Dedicated store-wide review hub with category filters and auto-generated, customizable SEO titles and meta descriptions for search traffic.
* **SEO Landing Pages** — Dedicated landing pages for exact category/manufacturer combinations and for single products — each with its own H1, title and meta description built from templates (`%product%`, `%count%`, `%rating%`, `%category%`, `%manufacturer%`, plus ready-made media phrases like `with 5 photos and 3 videos` that simply drop out when a product has no media). Product landings get their WordPress page created automatically; optional noindex per page.
* **Mass Generation & Cleanup** — Bulk-create landing pages for products that match your criteria (category + minimum reviews), and bulk-delete the ones that stop matching. Batched with live progress, a confirmation above 200 pages and a 500-per-run cap — and manually edited pages are never deleted.
* **Review Carousels & Grid Widgets** — Showcase your best reviews anywhere using flexible shortcodes and responsive sliders.
* **Analytics Dashboard** — Track review volume, media coverage, coupon redemption rates, and rating distributions.

= How It Works =

1. Install and activate the plugin.
2. An enhanced review form with photo/video upload automatically appears on your WooCommerce product tabs — or keep your theme's block and switch the replacement off in one click.
3. Shoppers upload media; videos compress smoothly in their browser.
4. Reviews appear instantly with rich media galleries, helpful voting, and store reply threads.
5. Place the block anywhere: `[pvr_reviews]` for the full reviews list, or `[pvr_review_form]` for a standalone "Share Your Experience" page — both work in any page builder, and Elementor gets a native widget.

= Developer Friendly =

* Built entirely on native WordPress comments (`comment_type = 'review'`).
* Custom tables with `{$wpdb->prefix}pvr_` prefix for scalable performance.
* No external server dependencies or cloud subscription required.
* Comprehensive actions and filters for deep theme and plugin customization.

== Live Demo ==

See PVR Media Reviews for WooCommerce in action on our live demo site:

[demo.pv-reviews.site](https://demo.pv-reviews.site/)

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/pvr-media-reviews-for-woocommerce/`, or install via the WordPress Plugins directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Ensure WooCommerce is installed and active.
4. Navigate to **PVR Media Reviews > Settings** to customize upload limits, email notifications, and display options.

== External Services ==

This plugin optionally connects to Google reCAPTCHA v3 to protect review submissions from spam.

* **What it is:** Google reCAPTCHA is a security service that distinguishes humans from bots.
* **What data is sent:** The reCAPTCHA token (generated client-side) and the page action label are sent to Google's verification endpoint when a review is submitted. No personal data beyond the IP address (which is handled by Google's own privacy policy) is transmitted.
* **When it is sent:** Only when the "reCAPTCHA" option is enabled in plugin settings AND a visitor submits a review.
* **Links:**
  * [Google reCAPTCHA Terms of Service](https://policies.google.com/terms)
  * [Google Privacy Policy](https://policies.google.com/privacy)

Note: Reviewer avatars are uploaded and stored locally on your WordPress server. This plugin does not use Gravatar or any external avatar service. Avatars are managed entirely through the plugin's own upload system (PVREV_Avatar class) and stored in the WordPress uploads directory.

== Frequently Asked Questions ==

= Can customers upload photos and videos to WooCommerce reviews? =

Yes. PVR Media Reviews adds intuitive photo and video upload fields to your WooCommerce review forms, enabling customers to easily attach images and video clips to their feedback.

= Does this plugin slow down my web server? =

No. All video compression happens directly inside the customer's browser before upload. Because your server never handles raw, uncompressed video, there is zero extra CPU load, no FFmpeg requirement, and no need for specialized video hosting.

= Does it support Google Rich Snippets (Star Ratings in Search)? =

Yes. The plugin automatically adds Schema.org structured data (`AggregateRating` and `Review` JSON-LD) to your product pages so star ratings can display in Google search results. It is fully compatible with WooCommerce, Yoast SEO, and Rank Math.

= Does this plugin replace WooCommerce reviews? =

Not the data — reviews stay 100% native WordPress comments, fully portable and compatible with other WooCommerce tools. On product pages the plugin replaces the theme's reviews *block* with its own richer one (summary, media, voting, replies), and this is controlled by a single "Replace the theme reviews block" switch in General Settings — turn it off and the theme's block stays untouched.

= What video formats and sizes are supported? =

The plugin supports MP4, WebM, and MOV video formats. The maximum video upload size defaults to 500 MB (fully configurable in settings), and videos can be automatically compressed in the browser.

= Does it work without WooCommerce? =

No. PVR Media Reviews requires WooCommerce to be installed and active.

= Can I place the review form on a custom page? =

Yes. Use the [pvr_review_form] shortcode on any page or post — for example a standalone "Share Your Experience" page. With picker="yes" the customer chooses a product by name (with thumbnails and optional review counts). Products can also be preselected via the product attribute, the ?pvr_product= URL parameter, or the saved default in the Review Form Widget settings tab.

= Can I show the reviews block on a page built with Elementor, Divi, Bricks or Breakdance? =

Yes. Elementor users get a native "PVR Reviews" widget (it works with the free Elementor version). In any other builder use its built-in Shortcode element with `[pvr_reviews product="123"]` — attributes let you set the product, reviews per page, "Show more" and pagination. Content inside Elementor, Bricks and Breakdance page data is detected automatically, so assets load even when the classic editor content is empty.

= Can I keep my theme's reviews block? =

Yes. Settings → General → "Replace the theme reviews block" controls the replacement. Turn it off and the theme keeps its native block — plugin scripts and styles are not loaded on product pages at all, so they don't slow the page down. Reviews still work normally: they are saved, moderated and notified as usual.

= Can I create SEO landing pages for reviews? =

In the Pro version, yes — for category/manufacturer combinations and for individual products. Each landing gets its own H1, title and meta description from templates with variables like %product%, %count%, %rating%, %category%, %manufacturer% and ready-made media phrases (they drop out automatically when a product has no photos or videos). Product pages are created automatically, and mass generation/deletion lets you create or clean up hundreds of them by criteria such as category and minimum review count.

= Can I customize the design of the review section? =

Yes. The Design tab controls the color scheme (light/dark/auto) and the accent, card, text and border colors plus corner radius — all applied through CSS variables. Templates (review-item.php, review-list.php, review-form.php) can be overridden from your theme, and output filters such as pvrev_review_item_html let you adjust the markup without touching plugin files.

= Can I disable replies, voting or media uploads? =

Yes. "Who can reply" and "Who can vote" include a Disabled option, and the reviewer avatar, photo upload, video upload and product info blocks can each be turned off in Settings → Display fields. All toggles are enforced server-side, not just hidden.

= Is there a Pro version? =

Yes. The Pro version unlocks automated review reminder emails, discount coupons for reviews, custom category criteria ratings, review carousels/grids, an analytics dashboard, a dedicated SEO All Reviews hub, and SEO landing pages for categories, brands and single products — with template-driven titles/meta descriptions plus mass generation and cleanup of those landing pages.

= What PHP version is required? =

PHP 7.1 or higher (PHP 7.4+ or 8.x recommended).

== Screenshots ==

1. Customer review form on the product page with avatar upload, star rating selection, and text fields.
2. Drag-and-drop media upload area with instant generated thumbnail previews and photo rotation controls.
3. In-browser video compression in action with real-time progress preview and zero server load.
4. Product review block displaying customer reviews, store owner reply badges, attached media thumbnails, and top product media showcase strip.
5. Interactive review modal showing full review details on the right with built-in video player or high-resolution photo on the left.
6. Clean, modern admin settings panel showing structured tabs and primary configuration options.
7. Full product media gallery view with large thumbnails opening original media and attached review details.
8. Custom criteria product ratings with visual progress breakdown per category (Pro).
9. Automated review reminder emails and dynamic coupon incentives dashboard (Pro).

== Changelog ==

= 1.3.8 =
* Security: the review media upload now requires the file name AND the file content to match an allowed type, and the stored extension is always derived from the validated MIME type — a file with an image header and an executable extension can no longer be stored in the uploads folder
* Security: executable and browser-rendered file names (php, phtml, phar, htaccess, html, svg, js) are rejected in every part of the name, and the uploads folder of the plugin denies script execution
* Security: the guest upload nonce and upload token are only published when media uploads are actually allowed
* Fix: the video thumbnail upload validates the real file type and forces the extension of the stored file
* Fix: the review export (CSV) returned no rows because of a broken SQL placeholder — the export now works again
* Improvement: the whole plugin passes the WordPress Plugin Check ruleset with 0 errors and 0 warnings

= 1.3.7 =
* New: button corner radius in the Design tab — one radius for every rectangular button (the round icon buttons stay round), off by default so each button keeps its own look
* New: input field radius in the Design tab — the border radius of the review form fields, 16 px by default
* Fix: the Customer Media tiles keep the same corner shape on hover — the padding gap made the resting and the zoomed tile clip at different offsets
* Fix: the corner radius slider at 0 now really gives square corners — the value no longer falls back to the default
* Fix: the thank-you screen is no longer closed automatically when some media files failed to upload — the retry button stays reachable
* Improvement: tested up to WordPress 7.2

= 1.3.6 =
* Fix: the Customer Media tiles no longer show an accent border on hover — they now use the same feedback as the review-card media triggers (a small zoom of the media)

= 1.3.5 =
* Fix: the rating stars in the review cards were filled with the default black — the sprite symbols carry no fill of their own, so the colour now reaches them through fill (review card, rating summary, Pro card and social proof popup)
* Fix: the media viewer icons (expand) inherited the default fill instead of the button colour
* Improvement: the star size slider now applies to every star variant — the Pro card and the social proof popup no longer hardcode their own size

= 1.3.4 =
* New: front-end style presets — Branded, Theme-adaptive, Flat and Minimal. The Theme-adaptive and Flat presets drop the plugin backgrounds, fonts and paddings, so the review block inherits the active theme instead of fighting it
* New: base font size and corner radius sliders in the Design tab — the whole module type scale (headings, titles, meta, labels) is derived from the base size
* New: extended layout controls — avatar size, star size, media thumbnail width, spacing density, content width, card shadow, card hover effect, accent button style and review separator
* New: Design tab → Elements — show or hide the rating summary, verified buyer badge, review date, helpful votes, reply button, avatar, city, pros/cons and the review headline
* New: Custom CSS & JS tab in the Design tab — custom CSS is printed in the front-end head after the plugin stylesheet, custom scripts in the footer
* New: the live preview renders the real front-end stylesheet with the actual review block structure, with desktop / tablet / mobile and light / dark switches
* New: design presets — save the current design under a name, apply, delete, import or export it as JSON, plus a reset to the plugin defaults
* New: customizable dark palette — surface, text and border colors for the dark scheme
* Improvement: the whole front-end CSS is token-based, so a theme or custom CSS can override any part of the module
* Improvement: "Use theme buttons" adds the theme button classes to the plugin buttons, so themes that style .button or .wp-block-button__link take over
* Fix: a corner radius of 0 no longer falls back to the default radius — square corners work now

= 1.3.3 =
* New: one shared close lifecycle for the product-page review modal — an active upload or retry can no longer be hidden by the ×, Escape or an overlay click, and manual dismissal cancels the pending auto-close timer
* New: Thank-you auto-close is filterable — pvrev_thankyou_auto_close (seconds, default 5, 0 disables)
* Improvement: a single dismissal control on the Thank-you screen, and closing after a partial upload failure keeps the pending files for Retry
* Improvement: no more individual success toasts per file during the submission upload — the progress screen and Thank-you report the outcome (errors and retry feedback unchanged)

= 1.3.2 =
* Fix: Cancel upload button was visible but did not respond to clicks — the bulk form disable at submit start locked it while the handler stayed wired

= 1.3.1 =
* New: media viewer templates are theme-overridable — media-review-modal.php, media-grid-modal.php and the reviews list wrapper join the override system
* New: Pro widget templates (review-carousel, review-grid, media-gallery, all-reviews-card) support theme overrides the same way
* New: every overridable template documents its override contract in the file header, and the admin warns when a theme copy is outdated

= 1.3.0 =
* Fix: media viewer no longer jumps to the last item when background preloading reaches the start of the media list
* Fix: media counter no longer drifts while skeleton placeholders are swapped for loaded reviews in the background
* Fix: Next/Prev navigation no longer skips items when a media card is removed from the page in the background
* Improvement: media already present in the viewer is never duplicated in the navigation when newly loaded reviews arrive

= 1.2.10 =
* Fix: video seek bar rendering as a doubled bar with a recolored thumb on themes that style input[type=range]

= 1.2.9 =
* Fix: review details modal no longer shifts on mobile when the browser address bar shows or hides
* Fix: all-media grid tiles overlapping — the grid modal now scrolls its window instead of squeezing everything onto one screen
* Improvement: product mini-card in the details modal looks identical on every page (all-reviews hub, My Reviews)
* Improvement: reviews list header stacks vertically on phones so the "Write a review" button is not squeezed

= 1.2.8 =
* Fix: photo and video uploads not attaching to reviews
* Improvement: failed media uploads now show a Retry upload button instead of a silent success screen
* Fix: broken photo thumbnail URLs in the upload response
* Fix: Reply button did nothing in the details modal on pages without the reviews list
* New: product mini-card at the top of the details modal sidebar
* Fix: review form stretching past the mobile viewport
* Fix: text inputs losing the form styling on some themes
* Updated plugin banners

= 1.2.7 =
* New: import preset for CusRev (Customer Reviews for WooCommerce)
* Improvement: CusRev reply rows attach to their reviews as store replies

= 1.2.6 =
* New: reviews import wizard (Judge.me CSV/API and any store CSV with field mapping)
* New: reviews export to CSV with status filter
* Improvement: Import/Export tabs merged into one tab

= 1.2.5 =
* New: product card at the top of the review details modal sidebar
* Fix: Reply button in the details modal works on every surface
* Improvement: product data resolved once per request instead of per card

= 1.2.4 =
* New (Pro): [pvr_media_gallery] block with filter chips and an Elementor widget
* New (Pro): gallery thumbnail format option (10 ratios)
* Fix: Elementor widget registration on Elementor 3.5+ and 4
* Fix: block editor "not a valid JSON response" error with shortcodes on the page
* Improvement: media thumbnails open the details modal instantly with a skeleton
* Improvement: details modal shows the full "Lightbox Image Max" image
* Improvement: modal flip-through follows the gallery block's sort and filters
* Updated translations (EN, RU, ES)

= 1.2.3 =
* New (Pro): SEO landing pages for individual products
* New (Pro): mass generation and cleanup of landing pages in batches
* Fix: uploaded media no longer stored with 0600 permissions (403 on URLs)
* Improvement: reviews block pagination stays on the current page
* Improvement: AJAX rebuild keeps the block's own Show more/pagination settings
* Updated readme description

= 1.2.2 =
* New: "Replace the theme reviews block" toggle in Settings → General
* New: [pvr_reviews] shortcode renders the full reviews block on any page
* New: Reviews Block Widget settings tab with a live shortcode builder
* New: native Elementor widget "PVR Reviews" (works with free Elementor)
* Improvement: builder content detected in post meta for asset loading
* Improvement: one reviews block per page (shortcode and replacement dedup)
* Fix: write-review button follows the target product's comment status
* Fix: escaped quotes in builder JSON breaking product resolution

= 1.2.1 =
* New: optional review title (headline) with length limits
* Fix: integration-supplied titles no longer wiped by the admin editor
* Fix: admin saves without hardcoded 2,000/5,000-character trims
* Fix: 16,000-character ceiling on every save path
* Fix: guest name limit clamped to the database column size
* Fix: status-only reply updates from the Comments list
* Fix: admin editor shows the server's validation message
* Improvement: moderation notice removed; My Reviews cards show the headline

= 1.2.0 =
* New: daily reply rate limits (per IP / per user)
* Security: shared client-IP resolver for votes, limits, tokens and reCAPTCHA
* Security: votes rejected for non-review comments; unapproved reviews protected
* Security: guest avatar uploads require the page upload token
* Fix: 500 error on repeated logged-in votes
* Fix: Review Max = 0 no longer truncates text; Reply Min/Max validated
* Fix: media IDs added to the pvrev_review_normalize_rating filter payload
* Fix: edge prev/next clicks in the details modal no longer swallowed
* Improvement: rate-limit messages translated in all 7 bundled languages

= 1.1.9 =
* Fix: review permission error in "Only customers (bought product)" mode
* Fix: reply permission in "Only customers" mode
* New: "Show only available products" option in the Review Form Widget

= 1.1.8 =
* New: product picker opens the full product list on focus
* Improvement: picker placeholder text updated
* Improvement: picker respects the shortcode's limit and sort attributes
* Improvement: picker requests sequenced (no stale overwrites)
* Improvement: picker aria-expanded announcements
* Fix: duplicated submit listener on the standalone form
* Fix: avatar crop dialog accumulating a resize listener
* Fix: Enter submitting the form while the product list is open
* Fix: sticky success screen on the standalone form

= 1.1.7 =
* Fix: media upload after changing the product on the standalone form
* New: product picker starts in a neutral state
* Improvement: product switch preserves everything already typed
* Fix: Reviews Page assets on WordPress 6.9+
* Improvement: Submit buttons right-aligned in forms
* Improvement: neutral image placeholder for products without a featured image
* Improvement: product picker list cached for 10 minutes
* Improvement: media limits clamped to 0–10 on client and server
* Cleanup: removed the redundant hint below the media uploader

= 1.1.6 =
* New: form field toggles in Settings → Display fields
* New: "Disabled" option for "Who can reply" and "Who can vote"
* Improvement: Submit buttons aligned to the right of the form
* Improvement: product picker accessibility (combobox roles, aria-expanded)
* Improvement: neutral placeholder for products without a featured image
* Improvement: product picker list cached for 10 minutes
* Fix: media limits clamped consistently to 0–10
* Fix: schema auto-repair backs off after a failed attempt
* Fix: picker dropdown failing to render results

= 1.1.5 =
* Fix: runtime schema guard restores missing plugin tables automatically

= 1.1.4 =
* New: Review Form widget with the [pvr_review_form] shortcode
* New: product selector with autocomplete and thumbnails
* New: Review Form Widget settings tab with a shortcode builder
* New: shortcode attributes (product, picker, limit, sort, counts, exclude, ids)
* New: per-link product preselect via ?pvr_product= URL parameter
* Design: unified review form layout
* Fix: pvrev_frontend_data filter now actually applied
* Fix: admin product/category autocomplete failing with 400

= 1.1.3 =
* New: Design tab — light/dark/auto schemes and full color customization
* Improvement: Auto mode detects the site theme instead of the OS setting
* New: theme-overridable templates with an outdated-copy admin notice
* New: developer filters pvrev_review_item_html, pvrev_review_list_html, pvrev_frontend_css_vars
* Admin: Design tab moved next to System Info
* Updated translations (EN, RU, ES)

= 1.1.2 =
* Fix: all-media grid on the reviews hub (filters, grouping, infinite scroll)
* Improvement: infinite flip-through in the details modal in both directions
* Improvement: new default image quality presets
* New (Pro): configurable block titles for review widgets
* Fix (Pro): settings sub-tab jump and shortcode preview reset after save
* Fix: stray Renew link for lifetime licenses
* Updated translations (EN, RU, ES)

= 1.1.1 =
* Improvement: all emails rebuilt with a shared branded template and accent colors
* New: media follow-up email for approved reviews
* Improvement: plugin From name/address applies to plugin emails only
* Improvement: avatar URLs versioned by file mtime
* New: License tab license type display, Renew row, Re-install button
* New (Pro): per-breakpoint display settings for carousel and grid
* New: pvrev_admin_review_edit_bottom hook in the review editor
* Fix: bulk-approve now sends the customer confirmation email
* Fix (Pro): landing pages silently failing to save
* Updated translations (ES, FR, DE, PL, PT-BR)

= 1.1.0 =
* Change: license server migrated to admin.pv-reviews.site
* New (Pro): editable default coupon email/notice texts
* New (Pro): coupon restrictions with searchable multi-select pickers
* Improvement (Pro): Coupons tab split into sub-tabs
* New: Pros/Cons minimum length limit
* Improvement: dynamic media section title in the review form
* Improvement: upload previews show the compressed file size
* Fix: settings assets not loading on some screens
* Improvement: reply auto-approve setting clarified
* Updated Sortable.js to 1.15.7

= 1.0.9 =
* Improvement (Pro): Landing Pages list with live search, filters and pagination
* Fix (Pro): "The link you followed has expired" on landing saves
* New (Pro): Analytics date-range filter, trend chart, low-rated products table
* New (Pro): "Review scope" option for category pages
* Fix: %placeholders% corrupted on save in SEO templates
* Improvement: widget queries cached (1 hour)
* Updated Pro tab previews

= 1.0.8 =
* New (Pro): customer media strip with a "Show all media" grid on the reviews page
* Improvement (Pro): restyled filters and sorting on the reviews page
* Fix (Pro): invalid wpdb::prepare notice with no filter selected
* Improvement: plugin From name/address applies to plugin emails only
* Fix: duplicate admin/author notifications for reviews with media
* Fix: author confirmation on manual approval
* Fix (Pro): coupons not being issued (hook mismatch)
* Fix (Pro): broken unsubscribe link and UTF-8 encoding in reminders
* Fix: PHP limits on Apache; added CGI/FastCGI and LiteSpeed support
* Improvement: notice that .user.ini changes take ~5 minutes

= 1.0.7 =
* New (Pro): manufacturer filter (WooCommerce Brands) on the reviews page
* Improvement (Pro): interdependent category/manufacturer filter lists
* New (Pro): SEO template sets for filters; title/description honor filters
* Fix (Pro): category filter in Grid and Carousel widgets
* Fix (Pro): criteria admin CRUD and status toggle
* Improvement: assets cache-busted by file modification time

= 1.0.6 =
* Improvement: AJAX filtering/sorting/pagination on the reviews page
* Fix: pagination broken by canonical redirect
* Fix: Date sort direction and category SEO persistence
* Change: license network requests isolated from page rendering
* Fix: invalid regex for wildcard license domains
* Improvement: reactivation attempts rate-limited
* Improvement: file size shown in the admin review editor

= 1.0.3 =
* Added: default admin name setting
* Fixed: auto-approve mode and Pros & Cons toggles not saving
* Fixed: video/photo max size display in the review form

= 1.0.2 =
* Added: Spanish, French, German, Polish and Brazilian Portuguese translations
* Updated plugin banners and icons

= 1.0.1 =
* Minor bug fixes and stability improvements

= 1.0.0 =
* Initial release
* Photo and video uploads for WooCommerce reviews
* Client-side video compression
* Automatic video thumbnails
* Helpful voting
* Store reply threads
* Reviewer avatars with crop modal
* Schema markup for rich snippets
* Email notifications
* Custom rating criteria, reminders, coupons, analytics (Pro)
* All Reviews page with filters and SEO templating (Pro)
* Carousel and grid layouts (Pro)
* Full i18n support (7 languages)

== Upgrade Notice ==

= 1.0.3 =
Adds configurable default admin name setting for review editing and store replies.

= 1.0.2 =
Adds new language translations and refreshed plugin banners/icons.