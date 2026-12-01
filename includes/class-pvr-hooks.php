<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Hooks {

    /**
     * Cached target product of the [pvr_review_form] shortcode (0 = absent).
     *
     * @var int|null
     */
    private static $shortcode_product_id = null;

    /**
     * Whether the SVG sprite was already printed by the standalone form.
     *
     * @var bool
     */
    private static $form_sprite_printed = false;

    /**
     * Whether the JS DOM templates were already printed by the standalone form.
     *
     * @var bool
     */
    private static $form_dom_templates_printed = false;

    /**
     * Whether the reviews block was already rendered on this request.
     *
     * Guards against duplicates on product pages: [pvr_reviews] in the
     * description plus the replacement block in the Reviews tab would output
     * two blocks with the same #pvr-reviews / #pvr-product-load-more IDs and
     * break the delegated JS. First renderer wins, the other one yields.
     *
     * @var bool
     */
    private static $list_block_rendered = false;

    /**
     * Whether the plugin replaces the theme reviews block on product pages.
     *
     * When off, the theme keeps its own reviews block and plugin assets
     * (scripts/styles) are not loaded on product pages.
     *
     * @return bool
     */
    public static function replace_product_reviews_enabled() {
        $enabled = 'yes' === get_option( 'pvr_replace_product_reviews', 'yes' );

        /**
         * Filter whether the plugin replaces the theme reviews block
         * on product pages.
         *
         * @param bool $enabled Current value.
         */
        return (bool) apply_filters( 'pvrev_replace_product_reviews_enabled', $enabled );
    }

    /**
     * Determine whether frontend assets are needed on the current request.
     *
     * @return bool
     */
    private static function should_load_frontend_assets() {
        if (
            function_exists( 'is_product' )
            && is_product()
            && self::replace_product_reviews_enabled()
        ) {
            return true;
        }

        // Load on WooCommerce account pages with our endpoints
        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            global $wp;
            if ( isset( $wp->query_vars ) ) {
                $pvr_endpoints = [ 'my-avatar', 'my-reviews' ];
                foreach ( $pvr_endpoints as $endpoint ) {
                    if ( isset( $wp->query_vars[ $endpoint ] ) ) {
                        return true;
                    }
                }
            }
        }

        if ( ! is_singular() ) {
            return false;
        }

        $post = get_post();
        if ( ! $post ) {
            return false;
        }

        // Elementor-built pages often have EMPTY post_content — the widget /
        // shortcode data lives only in _elementor_data, so the builder check
        // must run even when there is no classic content at all.
        if ( ! empty( $post->post_content ) ) {
            if (
                has_shortcode( $post->post_content, 'pvr_reviews_grid' )
                || has_shortcode( $post->post_content, 'pvr_reviews_carousel' )
                || has_shortcode( $post->post_content, 'pvr_media_gallery' )
                || has_shortcode( $post->post_content, 'pvr_all_reviews' )
                || has_shortcode( $post->post_content, 'pvr_review_form' )
                || has_shortcode( $post->post_content, 'pvr_reviews' )
            ) {
                return true;
            }
        }

        return self::has_builder_shortcode( $post->ID );
    }

    /**
     * Page builders (Elementor, Breakdance, Bricks) store their document in
     * post meta, not in post_content, so has_shortcode() alone misses their
     * shortcodes at enqueue time.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function has_builder_shortcode( $post_id ) {
        $builder = self::get_builder_content( $post_id );

        if ( '' === $builder ) {
            return false;
        }

        return false !== stripos( $builder, 'pvr_review_form' )
            || false !== stripos( $builder, 'pvr_reviews' )
            || false !== stripos( $builder, 'pvr_media_gallery' );
    }

    /**
     * Page-builder content stored in post meta, flattened to a searchable
     * string.
     *
     * Builders hide their document outside post_content:
     *  - Elementor  — _elementor_data (JSON string)
     *  - Breakdance — _breakdance_data (JSON string)
     *  - Bricks     — BRICKS_DB_PAGE_CONTENT / _bricks_page_content_2
     *                 (serialized array of elements)
     *  - Divi keeps its layout as [et_pb_*] shortcodes in post_content,
     *    so it needs no meta key.
     *
     * Serialized arrays are walked instead of json_encoded so shortcode
     * attributes keep their plain quotes for the regexes downstream.
     *
     * @param int $post_id Post ID.
     * @return string Flattened builder content, '' when there is none.
     */
    private static function get_builder_content( $post_id ) {
        $keys = [ '_elementor_data', '_breakdance_data', '_bricks_page_content_2', 'bricks_content' ];
        if ( defined( 'BRICKS_DB_PAGE_CONTENT' ) && is_string( BRICKS_DB_PAGE_CONTENT ) && '' !== BRICKS_DB_PAGE_CONTENT ) {
            $keys[] = BRICKS_DB_PAGE_CONTENT;
        }

        $out = '';
        foreach ( array_unique( $keys ) as $key ) {
            $value   = get_post_meta( $post_id, $key, true );
            $flattened = self::flatten_builder_value( $value );
            if ( '' !== $flattened ) {
                $out .= ' ' . $flattened;
            }
        }

        return trim( $out );
    }

    /**
     * Recursively join every string found in a builder payload.
     *
     * @param mixed $value Meta value (string, array or object).
     * @return string
     */
    private static function flatten_builder_value( $value ) {
        if ( is_string( $value ) ) {
            return $value;
        }

        if ( is_array( $value ) ) {
            $parts = [];
            foreach ( $value as $item ) {
                $flat = self::flatten_builder_value( $item );
                if ( '' !== $flat ) {
                    $parts[] = $flat;
                }
            }
            return implode( ' ', $parts );
        }

        if ( is_object( $value ) ) {
            return self::flatten_builder_value( get_object_vars( $value ) );
        }

        return '';
    }

    /**
     * Target product of the [pvr_review_form] / [pvr_reviews] shortcodes on
     * the current page.
     *
     * Resolved at enqueue time so pvrev_frontend_data can point
     * PVREV.product_id at the product selected by the shortcode attribute.
     * Works for both post_content and page-builder (Elementor) markup.
     * Caches the result for the request; 0 when neither shortcode is present.
     *
     * @return int
     */
    public static function get_shortcode_product_id() {
        if ( null !== self::$shortcode_product_id ) {
            return self::$shortcode_product_id;
        }

        self::$shortcode_product_id = 0;

        $post = get_post();
        if ( ! $post ) {
            return self::$shortcode_product_id;
        }

        // Builders keep their document in post meta while post_content may be
        // empty — search both (the [pvr_reviews] shortcode on a Bricks or
        // Breakdance landing page would otherwise never be seen).
        $content   = (string) $post->post_content;
        $elementor = get_post_meta( $post->ID, '_elementor_data', true );
        $builder   = self::get_builder_content( $post->ID );
        if ( '' !== $builder ) {
            $content .= ' ' . $builder;
        }

        // Builder documents are JSON, so embedded shortcode quotes arrive
        // escaped ([pvr_reviews product=\"19\"]) — normalize before the
        // attribute regexes run. Plain post_content and unserialized Bricks
        // strings carry real quotes and are unaffected.
        $content = str_replace( '\\"', '"', $content );

        // \b after "pvr_reviews" keeps [pvr_reviews_grid] / [pvr_reviews_carousel]
        // (multi-product widgets) out of this single-product resolution.
        $found_form = (bool) preg_match( '/\[pvr_review_form\b[^\]]*\]/i', $content, $m_form );
        $found_list = (bool) preg_match( '/\[pvr_reviews\b[^\]]*\]/i', $content, $m_list );

        // Native Elementor widget ("widgetType":"pvr_reviews") — not a
        // shortcode, so the patterns above never match it.
        $found_widget = is_string( $elementor ) && '' !== $elementor && false !== stripos( $elementor, 'pvr_reviews' );

        if ( ! $found_form && ! $found_list && ! $found_widget ) {
            return self::$shortcode_product_id;
        }

        if ( $found_form ) {
            // shortcode_parse_atts() expects the bare attribute string —
            // trailing "]" breaks its quoted-value patterns.
            $atts = shortcode_parse_atts( trim( $m_form[0], '[]' ) );
            if ( is_array( $atts ) && isset( $atts['product'] ) ) {
                self::$shortcode_product_id = absint( $atts['product'] );
            }
        }

        // The form owns the submission target; the reviews block is the
        // fallback (its media grid and flip-through need the page product).
        if ( self::$shortcode_product_id <= 0 && $found_list ) {
            $atts = shortcode_parse_atts( trim( $m_list[0], '[]' ) );
            if ( is_array( $atts ) && isset( $atts['product'] ) ) {
                self::$shortcode_product_id = absint( $atts['product'] );
            }
        }

        if ( self::$shortcode_product_id <= 0 && $found_widget ) {
            self::$shortcode_product_id = self::get_elementor_widget_product_id( $elementor );
        }

        // On a product page the list render resolves the CURRENT product post
        // before URL parameters and saved defaults — applying them here would
        // point PVREV.product_id (media grid, flip-through, upload fallback)
        // at a different product than the block on screen. The form render has
        // no such step, so its URL preselect keeps working.
        $is_product_page = function_exists( 'is_product' ) && is_product();

        // URL preselect (?pvr_product=123 / ?product_id=123) — same resolver
        // as the shortcode render, so PVREV.product_id matches the form.
        if ( self::$shortcode_product_id <= 0 && ( $found_form || ! $is_product_page ) ) {
            self::$shortcode_product_id = self::resolve_form_product_id( 0 );
        }

        // Saved default of the [pvr_reviews] block (Settings → Reviews Block
        // Widget) — mirrors the render-side resolution, never overrides the
        // product page's own product.
        if ( self::$shortcode_product_id <= 0 && $found_list && ! $is_product_page ) {
            self::$shortcode_product_id = absint( get_option( 'pvr_list_default_product', 0 ) );
        }

        return self::$shortcode_product_id;
    }

    /**
     * Manual product of the native Elementor reviews widget in _elementor_data.
     *
     * @param mixed $elementor_raw Raw _elementor_data value.
     * @return int Product ID, 0 when absent / "current product" source.
     */
    private static function get_elementor_widget_product_id( $elementor_raw ) {
        if ( ! is_string( $elementor_raw ) || '' === $elementor_raw ) {
            return 0;
        }

        // Meta may come back slashed depending on how it was written.
        foreach ( [ wp_unslash( $elementor_raw ), $elementor_raw ] as $raw ) {
            $data = json_decode( $raw, true );
            if ( ! is_array( $data ) ) {
                continue;
            }

            $found = self::find_elementor_widget_product( $data );
            if ( $found > 0 ) {
                return $found;
            }
        }

        return 0;
    }

    /**
     * Depth-first walk of the Elementor document for the reviews widget.
     *
     * @param array<int|string, mixed> $elements Elementor elements tree.
     * @return int Manual product ID, 0 when not found / "current" source.
     */
    private static function find_elementor_widget_product( $elements ) {
        if ( ! is_array( $elements ) ) {
            return 0;
        }

        $stack = array_values( $elements );
        while ( ! empty( $stack ) ) {
            $element = array_pop( $stack );
            if ( ! is_array( $element ) ) {
                continue;
            }

            if (
                isset( $element['widgetType'], $element['settings'] )
                && 'pvr_reviews' === $element['widgetType']
                && is_array( $element['settings'] )
            ) {
                $source = isset( $element['settings']['product_source'] ) ? (string) $element['settings']['product_source'] : 'current';
                if ( 'manual' === $source && isset( $element['settings']['product_id'] ) ) {
                    return absint( $element['settings']['product_id'] );
                }
            }

            if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
                foreach ( $element['elements'] as $child ) {
                    $stack[] = $child;
                }
            }
        }

        return 0;
    }

    /**
     * Get the video compression threshold with one-time legacy migration.
     *
     * @return float
     */
    private static function get_video_compress_above_mb() {
        $current = get_option( 'pvr_video_compress_above_mb', null );

        if ( false === $current || null === $current || '' === $current ) {
            $legacy = get_option( 'pvr_max_video_size_no_compress_mb', get_option( 'pvr_max_video_size_mb', 500 ) );
            $legacy = max( 0.01, (float) $legacy );
            update_option( 'pvr_video_compress_above_mb', $legacy );

            return $legacy;
        }

        return max( 0.01, (float) $current );
    }

    public static function init() {

        // Подключаем скрипты и стили на фронтенде
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_frontend_assets' ] );

        // Заменяем стандартный блок отзывов WooCommerce
        add_filter( 'comments_template', [ __CLASS__, 'override_reviews_template' ], 999 );

        // Standalone review form for non-product pages ([pvr_review_form]).
        add_shortcode( 'pvr_review_form', [ __CLASS__, 'render_review_form_shortcode' ] );

        // Reviews list on any page ([pvr_reviews product="123"]) — entry point
        // for page builders that never call comments_template() (Elementor
        // Free landing pages, custom layouts, Gutenberg).
        add_shortcode( 'pvr_reviews', [ __CLASS__, 'render_review_list_shortcode' ] );
        add_action( 'wp_ajax_pvrev_get_review_form', [ __CLASS__, 'handle_get_review_form' ] );
        add_action( 'wp_ajax_nopriv_pvrev_get_review_form', [ __CLASS__, 'handle_get_review_form' ] );
        add_action( 'wp_ajax_pvrev_search_picker_products', [ __CLASS__, 'handle_search_picker_products' ] );
        add_action( 'wp_ajax_nopriv_pvrev_search_picker_products', [ __CLASS__, 'handle_search_picker_products' ] );

        // Media type toggles (Settings → Display fields): force the limits
        // to 0 when uploads are disabled. One hook covers every reader:
        // form template, localized JS config, PHP upload validation.
        add_filter( 'option_pvr_max_photos', [ __CLASS__, 'gate_photo_limit' ] );
        add_filter( 'option_pvr_max_videos', [ __CLASS__, 'gate_video_limit' ] );
        add_filter( 'default_option_pvr_max_photos', [ __CLASS__, 'gate_photo_limit' ] );
        add_filter( 'default_option_pvr_max_videos', [ __CLASS__, 'gate_video_limit' ] );

        // Warn about outdated theme template overrides (admin only).
        add_action( 'admin_notices', [ __CLASS__, 'template_override_notice' ] );

        // Обработка отправки отзыва
        add_action( 'wp_ajax_pvrev_submit_review',        [ __CLASS__, 'handle_submit_review' ] );
        add_action( 'wp_ajax_nopriv_pvrev_submit_review', [ __CLASS__, 'handle_submit_review' ] );

        // Обработка загрузки медиа
        add_action( 'wp_ajax_pvrev_upload_media',        [ __CLASS__, 'handle_upload_media' ] );
        add_action( 'wp_ajax_nopriv_pvrev_upload_media', [ __CLASS__, 'handle_upload_media' ] );
        add_action( 'wp_ajax_pvrev_upload_avatar',        [ 'PVREV_Avatar', 'upload' ] );
        add_action( 'wp_ajax_nopriv_pvrev_upload_avatar', [ 'PVREV_Avatar', 'upload' ] );

        // Завершение загрузки (триггер уведомлений)
        add_action( 'wp_ajax_pvrev_finish_uploads',        [ __CLASS__, 'handle_finish_uploads' ] );
        add_action( 'wp_ajax_nopriv_pvrev_finish_uploads', [ __CLASS__, 'handle_finish_uploads' ] );

        // Голосование за отзыв
        add_action( 'wp_ajax_pvrev_vote',        [ __CLASS__, 'handle_vote' ] );
        add_action( 'wp_ajax_nopriv_pvrev_vote', [ __CLASS__, 'handle_vote' ] );
        add_action( 'wp_ajax_pvrev_load_more_product_reviews',        [ __CLASS__, 'handle_load_more_product_reviews' ] );
        add_action( 'wp_ajax_nopriv_pvrev_load_more_product_reviews', [ __CLASS__, 'handle_load_more_product_reviews' ] );

        add_action( 'wp_ajax_pvrev_load_media_grid',        [ __CLASS__, 'handle_load_media_grid' ] );
        add_action( 'wp_ajax_nopriv_pvrev_load_media_grid', [ __CLASS__, 'handle_load_media_grid' ] );

        add_action( 'wp_ajax_pvrev_modal_reviews_batch',        [ __CLASS__, 'handle_modal_reviews_batch' ] );
        add_action( 'wp_ajax_nopriv_pvrev_modal_reviews_batch', [ __CLASS__, 'handle_modal_reviews_batch' ] );

        add_action( 'wp_ajax_pvrev_get_review_html',        [ __CLASS__, 'handle_get_review_html' ] );
        add_action( 'wp_ajax_nopriv_pvrev_get_review_html', [ __CLASS__, 'handle_get_review_html' ] );

        // Ответ на отзыв
        add_action( 'wp_ajax_pvrev_add_reply',        [ __CLASS__, 'handle_add_reply' ] );
        add_action( 'wp_ajax_nopriv_pvrev_add_reply', [ __CLASS__, 'handle_add_reply' ] );

        // Email уведомления при публикации отзыва
        add_action( 'comment_post', [ __CLASS__, 'notify_on_review_post' ], 10, 3 );
        add_action( 'pvrev_review_media_uploaded', [ __CLASS__, 'notify_on_review_post' ], 10, 1 );

        // Admin media follow-up letter (only for auto-approved reviews)
        add_action( 'pvrev_review_media_uploaded', function( $comment_id ) {
            require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
            PVREV_Notifications::on_media_uploaded( (int) $comment_id );
        }, 20, 1 );

        // Disable WooCommerce's own review notification email to avoid duplicates
        add_filter( 'woocommerce_email_enabled_new_review', function( $enabled ) {
            if ( 'yes' === (string) get_option( 'pvr_notify_admin_new_review', 'yes' ) ) {
                return false;
            }
            return $enabled;
        } );

        // Trigger events for Pro or other extensions
        add_action( 'comment_post', function( $comment_id, $approved ) {
            if ( 1 === (int) $approved ) {
                do_action( 'pvrev_review_approved', (int) $comment_id );
            }
        }, 10, 2 );

        add_action( 'wp_set_comment_status', function( $comment_id, $status ) {
            // wp_set_comment_status() passes the status as given: WP core screens
            // use 'approve', our bulk-approve action uses the numeric '1'.
            if ( 'approve' === $status || '1' === (string) $status ) {
                do_action( 'pvrev_review_approved', (int) $comment_id );
                // Author confirmation for manually approved reviews (meta-flag prevents
                // duplicates when the review was auto-approved earlier).
                self::notify_on_review_post( (int) $comment_id, 'approve' );
            }
        }, 10, 2 );

        // Дополнительные данные в объект PVR
        add_filter( 'pvrev_frontend_data', [ __CLASS__, 'add_permissions_to_frontend_data' ] );

        // WooCommerce My Account endpoints
        add_action( 'init', [ __CLASS__, 'add_account_endpoints' ] );
        add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'add_account_menu_items' ], 10, 1 );
        add_action( 'woocommerce_account_my-avatar_endpoint', [ __CLASS__, 'render_my_avatar_page' ] );
        add_action( 'woocommerce_account_my-reviews_endpoint', [ __CLASS__, 'render_my_reviews_page' ] );

        // Хуки для платного аддона
        do_action( 'pvrev_init_hooks' );
    }

    public static function add_permissions_to_frontend_data( $data ) {
        $data['can_review'] = self::check_permission( 'review' );
        $data['can_reply']  = self::check_permission( 'reply' );
        $data['can_vote']   = self::check_permission( 'vote' );
        return $data;
    }

    public static function check_permission( $action, $product_id = 0 ) {
        $option_name = 'pvr_can_' . $action;
        $permission  = get_option( $option_name, 'all' );

        if ( 'all' === $permission ) {
            return true;
        }

        if ( ! is_user_logged_in() ) {
            return false;
        }

        if ( 'registered' === $permission ) {
            return true;
        }

        if ( 'buyers' === $permission ) {
            if ( ! $product_id ) {
                global $product;
                $product_id = ( $product instanceof WC_Product ) ? $product->get_id() : get_the_ID();
            }

            $product_id = absint( $product_id );

            if ( ! $product_id ) {
                return false;
            }

            return wc_customer_bought_product( '', get_current_user_id(), $product_id );
        }

        return false;
    }

    /**
     * "Show only available products" (Review Form tab).
     *
     * @return bool
     */
    public static function only_available_products_enabled() {
        return 'yes' === get_option( 'pvr_form_only_available', 'no' );
    }

    /**
     * Whether the current visitor may open the review form for a product.
     *
     * With the option off this keeps the original page-context check; with it
     * on the product is passed explicitly, since non-product contexts (e.g.
     * admin-ajax.php or a standalone form page) have no global $product to
     * fall back to.
     *
     * @param int $product_id Product ID.
     * @return bool
     */
    public static function can_review_product( $product_id ) {
        if ( ! self::only_available_products_enabled() ) {
            return self::check_permission( 'review' );
        }

        return self::check_permission( 'review', absint( $product_id ) );
    }

    /**
     * Keeps only the products the current visitor may review — the standalone
     * form picker list. Applied AFTER the shared product cache, because the
     * result depends on the visitor while the cache key does not.
     *
     * Replies are NOT filtered here: pvr_can_reply is a separate permission
     * with its own mode and is the only thing that gates reply visibility.
     *
     * @param array $products Products (WP_Post).
     * @return array
     */
    public static function filter_reviewable_products( $products ) {
        if ( empty( $products ) || ! self::only_available_products_enabled() ) {
            return $products;
        }

        $mode = get_option( 'pvr_can_review', 'all' );

        // Everyone may review everything — nothing to filter.
        if ( 'all' === $mode ) {
            return $products;
        }

        // "Registered users" and "buyers" both require an account.
        if ( ! is_user_logged_in() ) {
            return [];
        }

        // "Registered users": any logged-in customer may review any product.
        if ( 'buyers' !== $mode || ! function_exists( 'wc_customer_bought_product' ) ) {
            return $products;
        }

        $user_id  = get_current_user_id();
        $filtered = [];
        foreach ( $products as $product ) {
            // wc_customer_bought_product() caches the customer's whole
            // purchased-product set per user, so this is one query per request.
            if ( wc_customer_bought_product( '', $user_id, (int) $product->ID ) ) {
                $filtered[] = $product;
            }
        }

        return $filtered;
    }

    /**
     * Physical body ceiling for the TEXT-backed columns (wp_comments.
     * comment_content and pvr_replies.content are 64KB TEXT). 16000
     * characters is the worst case of 4 bytes each — anything beyond fails
     * visibly instead of being trimmed silently by a non-strict MySQL.
     * Independent of Review/Reply Max, which govern the customer form only.
     */
    const HARD_CONTENT_LIMIT = 16000;

    /**
     * Canonical client IP for rate limits, vote identity and upload tokens.
     *
     * REMOTE_ADDR is the default. Cloudflare's CF-Connecting-IP is honoured
     * only when the direct peer really is inside a published Cloudflare
     * range, and X-Forwarded-For only when the direct peer is a private
     * (proxy) address — walking from the last hop backwards, because that is
     * the value a trusted reverse proxy appends. Neither header can be
     * spoofed by a client hitting the origin directly.
     *
     * @return string IP address, or '' when it cannot be determined.
     */
    public static function get_client_ip() {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via filter_var in sanitize_ip().
        $remote = self::sanitize_client_ip( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );

        // Behind our own reverse proxy: trust forwarded hops only from the
        // proxy-side (private) peer, newest hop first.
        if ( '' !== $remote && self::is_private_ip( $remote ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each hop is validated via sanitize_client_ip().
            $xff_raw = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) : '';
            foreach ( array_reverse( array_map( 'trim', explode( ',', $xff_raw ) ) ) as $hop ) {
                $candidate = self::sanitize_client_ip( $hop );
                if ( '' !== $candidate && ! self::is_private_ip( $candidate ) ) {
                    return $candidate;
                }
            }
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via filter_var in sanitize_client_ip().
            $x_real = self::sanitize_client_ip( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ?? '' ) );
            if ( '' !== $x_real ) {
                return $x_real;
            }
        }

        // Behind Cloudflare: the real visitor IP, but only when the request
        // actually came from a Cloudflare address.
        if ( '' !== $remote && self::is_cloudflare_ip( $remote ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via filter_var in sanitize_client_ip().
            $cf_ip = self::sanitize_client_ip( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) );
            return '' !== $cf_ip ? $cf_ip : $remote;
        }

        return $remote;
    }

    /**
     * Validates and normalizes a single IP literal (strips port/brackets,
     * unwraps IPv4-mapped IPv6).
     *
     * @param mixed $ip Raw value.
     * @return string Valid IP or ''.
     */
    private static function sanitize_client_ip( $ip ) {
        $ip = trim( (string) $ip );
        if ( '' === $ip ) {
            return '';
        }
        if ( preg_match( '/^\[(.+)\](?::\d+)?$/', $ip, $m ) ) {
            $ip = $m[1];
        } elseif ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m ) ) {
            $ip = $m[1];
        } elseif ( 0 === stripos( $ip, '::ffff:' ) ) {
            $mapped = substr( $ip, 7 );
            if ( filter_var( $mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
                $ip = $mapped;
            }
        }
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    /**
     * True for private, loopback or reserved addresses (i.e. the direct peer
     * is our own proxy rather than a real client).
     *
     * @param string $ip Valid IP.
     * @return bool
     */
    private static function is_private_ip( $ip ) {
        return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
    }

    /**
     * True when the IP belongs to Cloudflare's published ingress ranges.
     * If Cloudflare ever publishes new ranges, the fallback stays safe: the
     * CF header is then simply ignored and the (shared) edge IP is used.
     *
     * @param string $ip Valid IP.
     * @return bool
     */
    private static function is_cloudflare_ip( $ip ) {
        $ranges = [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ];
        foreach ( $ranges as $cidr ) {
            if ( self::ip_in_cidr( $ip, $cidr ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Prefix-length CIDR match (same family required).
     *
     * @param string $ip   Valid IP.
     * @param string $cidr Subnet in CIDR notation.
     * @return bool
     */
    private static function ip_in_cidr( $ip, $cidr ) {
        $parts = explode( '/', $cidr );
        if ( 2 !== count( $parts ) ) {
            return false;
        }
        $ip_bin     = inet_pton( $ip );
        $subnet_bin = inet_pton( $parts[0] );
        if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
            return false;
        }
        $bits     = (int) $parts[1];
        $full     = intdiv( $bits, 8 );
        $remainder = $bits % 8;
        if ( $full > 0 && strncmp( $ip_bin, $subnet_bin, $full ) !== 0 ) {
            return false;
        }
        if ( 0 === $remainder ) {
            return true;
        }
        $mask = chr( ( 0xFF << ( 8 - $remainder ) ) & 0xFF );
        return ( $ip_bin[ $full ] & $mask ) === ( $subnet_bin[ $full ] & $mask );
    }

    public static function add_account_endpoints() {
        add_rewrite_endpoint( 'my-avatar', EP_ROOT | EP_PAGES );
        add_rewrite_endpoint( 'my-reviews', EP_ROOT | EP_PAGES );

        // One-time flush if our endpoints are not yet in the rewrite rules
        if ( ! get_option( 'pvr_endpoints_flushed' ) ) {
            add_action( 'wp_loaded', function() {
                if ( function_exists( 'wc_flush_rewrite_rules' ) ) {
                    wc_flush_rewrite_rules();
                } else {
                    flush_rewrite_rules();
                }
                update_option( 'pvr_endpoints_flushed', 1 );
            } );
        }
    }

    public static function add_account_menu_items( $items ) {
        $avatar = [ 'my-avatar' => __( 'Avatar', 'pvr-media-reviews-for-woocommerce' ) ];
        $reviews = [ 'my-reviews' => __( 'My Reviews', 'pvr-media-reviews-for-woocommerce' ) ];

        $items = self::array_insert_before_key( $items, 'customer-logout', $avatar );
        $items = self::array_insert_before_key( $items, 'customer-logout', $reviews );

        return $items;
    }

    private static function array_insert_before_key( $array, $target_key, $new_items ) {
        $result = [];
        $inserted = false;
        foreach ( $array as $key => $value ) {
            if ( $key === $target_key && ! $inserted ) {
                foreach ( $new_items as $nk => $nv ) {
                    $result[ $nk ] = $nv;
                }
                $inserted = true;
            }
            $result[ $key ] = $value;
        }
        if ( ! $inserted ) {
            foreach ( $new_items as $nk => $nv ) {
                $result[ $nk ] = $nv;
            }
        }
        return $result;
    }

    public static function render_my_avatar_page() {
        if ( ! is_user_logged_in() ) {
            echo '<p>' . esc_html__( 'You must be logged in to manage your avatar.', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
            return;
        }

        // Render SVG sprite for the star icons used in crop modal
        PVREV_Plugin::render_svg_icons();

        $user_id = get_current_user_id();
        $avatar_url = '';
        if ( class_exists( 'PVREV_Avatar' ) ) {
            $avatar_url = PVREV_Avatar::get_for_user( $user_id );
        }
        ?>
        <div class="pvr-my-avatar">
            <h2><?php esc_html_e( 'My Avatar', 'pvr-media-reviews-for-woocommerce' ); ?></h2>
            <div class="pvr-my-avatar__preview">
                <img id="pvr-account-avatar-img"
                     src="<?php echo ! empty( $avatar_url ) ? esc_url( $avatar_url ) : ''; ?>"
                     alt="<?php esc_attr_e( 'Avatar', 'pvr-media-reviews-for-woocommerce' ); ?>"
                     style="<?php echo empty( $avatar_url ) ? 'display:none;' : 'display:block;'; ?>">
                <div class="pvr-account-avatar-placeholder" style="<?php echo empty( $avatar_url ) ? '' : 'display:none;'; ?>">👤</div>
            </div>
            <div class="pvr-my-avatar__upload">
                <label class="pvr-btn pvr-btn--secondary" for="pvr-account-avatar-input">
                    <?php esc_html_e( 'Choose an image', 'pvr-media-reviews-for-woocommerce' ); ?>
                </label>
                <input type="file" id="pvr-account-avatar-input" accept="image/jpeg,image/png,image/webp" style="display:none;">
                <p class="pvr-form__hint">
                    <?php
                    $avatar_max_mb = max( 0.1, (float) get_option( 'pvr_max_avatar_size_mb', 5 ) );
                    printf(
                        /* translators: %s: maximum upload size in megabytes */
                        esc_html__( 'JPEG, PNG or WEBP. Max %s MB.', 'pvr-media-reviews-for-woocommerce' ),
                        esc_html( rtrim( rtrim( number_format_i18n( $avatar_max_mb, 1 ), '0' ), '.' ) )
                    );
                    ?>
                </p>
            </div>
        </div>

        <?php
        // The same crop modal HTML used on the review form — injected for the account page
        require PVREV_PLUGIN_DIR . 'frontend/templates/avatar-crop-modal.php';
    }

    public static function render_my_reviews_page() {
        if ( ! is_user_logged_in() ) {
            echo '<p>' . esc_html__( 'You must be logged in to see your reviews.', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
            return;
        }

        // Render SVG sprite for star icons
        PVREV_Plugin::render_svg_icons();

        // Render JS DOM templates used by the media lightbox modal
        include PVREV_PLUGIN_DIR . 'frontend/templates/js-dom-templates.php';

        // Render media modal templates
        include pvrev_get_template_path( 'media-review-modal.php' );
        include pvrev_get_template_path( 'media-grid-modal.php' );

        $user_id = get_current_user_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination parameter, no security impact.
        $page = isset( $_GET['pvr_page'] ) ? max( 1, absint( $_GET['pvr_page'] ) ) : 1;
        $per_page = 10;

        global $wpdb;

        $comment_table = $wpdb->comments;
        $meta_table    = $wpdb->pvr_review_meta;
        $media_table   = $wpdb->pvr_media;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix are safe.
                "SELECT COUNT(DISTINCT c.comment_ID)
                FROM {$comment_table} c
                INNER JOIN {$meta_table} rm ON rm.comment_id = c.comment_ID
                WHERE c.user_id = %d AND c.comment_type = 'review'",
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $user_id
            )
        );

        $offset = ( $page - 1 ) * $per_page;
        $pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
        $comments = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix are safe.
                "SELECT c.*
                FROM {$comment_table} c
                INNER JOIN {$meta_table} rm ON rm.comment_id = c.comment_ID
                WHERE c.user_id = %d AND c.comment_type = 'review'
                ORDER BY c.comment_date_gmt DESC
                LIMIT %d OFFSET %d",
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $user_id,
                $per_page,
                $offset
            )
        );

        $comment_ids = array_map( 'absint', wp_list_pluck( (array) $comments, 'comment_ID' ) );

        // Batch-load media
        $media_by_comment = [];
        if ( ! empty( $comment_ids ) ) {
            if ( ! class_exists( 'PVREV_Media' ) ) {
                require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
            }
            $media_by_comment = PVREV_Media::get_by_comments( $comment_ids );
        }

        // Batch-load helpful counts
        $helpful_by_comment = [];
        if ( ! empty( $comment_ids ) ) {
            $meta_table = $wpdb->pvr_review_meta;
            $ids_placeholder = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
            $helpful_rows = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                    "SELECT comment_id, helpful_yes, helpful_no FROM {$meta_table} WHERE comment_id IN ({$ids_placeholder})",
                    $comment_ids
                )
            );
            foreach ( $helpful_rows as $row ) {
                $helpful_by_comment[ (int) $row->comment_id ] = [
                    'yes' => (int) $row->helpful_yes,
                    'no'  => (int) $row->helpful_no,
                ];
            }
        }

        ?>
        <div class="pvr-my-reviews">
            <h2><?php esc_html_e( 'My Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></h2>

            <?php if ( empty( $comments ) ) : ?>
                <p><?php esc_html_e( 'You have not written any reviews yet.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <?php else : ?>
                <div class="pvr-my-reviews__list">
                    <?php foreach ( $comments as $comment ) :
                        $product = wc_get_product( $comment->comment_post_ID );
                        if ( ! $product ) {
                            continue;
                        }
                        $rating = (int) get_comment_meta( $comment->comment_ID, 'rating', true );
                        $title = (string) get_comment_meta( $comment->comment_ID, 'title', true );
                        $pros = (string) get_comment_meta( $comment->comment_ID, 'pvr_pros', true );
                        $cons = (string) get_comment_meta( $comment->comment_ID, 'pvr_cons', true );
                        $is_approved = '1' === $comment->comment_approved;
                        $media = isset( $media_by_comment[ $comment->comment_ID ] ) ? $media_by_comment[ $comment->comment_ID ] : [];
                        ?>
                        <div class="pvr-my-review-card pvr-review-item" data-comment-id="<?php echo esc_attr( $comment->comment_ID ); ?>">
                            <div class="pvr-my-review-card__product">
                                <a href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>">
                                    <?php echo wp_kses_post( $product->get_image( 'thumbnail', [ 'class' => 'pvr-my-review-card__product-img' ] ) ); ?>
                                </a>
                            </div>
                            <div class="pvr-my-review-card__body">
                                <div class="pvr-my-review-card__top">
                                    <a href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>" class="pvr-my-review-card__product-name">
                                        <?php echo esc_html( $product->get_name() ); ?>
                                    </a>
                                    <span class="pvr-my-review-card__date"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $comment->comment_date ) ) ); ?></span>
                                </div>
                                <div class="pvr-my-review-card__rating">
                                    <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                                        <svg class="pvr-star <?php echo $i <= $rating ? 'pvr-star--full' : 'pvr-star--empty'; ?>" aria-hidden="true" style="width:14px;height:14px;fill:currentColor;">
                                            <use href="#ex-star" xlink:href="#ex-star"></use>
                                        </svg>
                                    <?php endfor; ?>
                                    <?php if ( ! $is_approved ) : ?>
                                        <span class="pvr-my-review-card__pending"><?php esc_html_e( 'Pending moderation', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ( 'yes' === get_option( 'pvr_form_show_title', 'no' ) && '' !== $title ) : ?>
                                    <div class="pvr-my-review-card__title"><?php echo esc_html( $title ); ?></div>
                                <?php endif; ?>
                                <div class="pvr-my-review-card__content"><?php echo esc_html( $comment->comment_content ); ?></div>
                                <?php if ( ! empty( $pros ) || ! empty( $cons ) ) : ?>
                                    <div class="pvr-my-review-card__extra">
                                        <?php if ( ! empty( $pros ) ) : ?>
                                            <span class="pvr-my-review-card__pros"><?php echo esc_html( sprintf(
                                                /* translators: %s: pros text */
                                                __( 'Pros: %s', 'pvr-media-reviews-for-woocommerce' ), $pros ) ); ?></span>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $cons ) ) : ?>
                                            <span class="pvr-my-review-card__cons"><?php echo esc_html( sprintf(
                                                /* translators: %s: cons text */
                                                __( 'Cons: %s', 'pvr-media-reviews-for-woocommerce' ), $cons ) ); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ( ! empty( $media ) ) : ?>
                                    <?php do_action( 'pvrev_before_my_review_media', $comment->comment_ID, $media ); ?>
                                    <div class="pvr-review__media">
                                        <?php foreach ( $media as $item ) : ?>
                                            <?php if ( 'photo' === $item->type ) : ?>
                                                <div class="pvr-media-item pvr-media-item--photo pvr-review-media-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Open review photo', 'pvr-media-reviews-for-woocommerce' ); ?>">
                                                    <div class="pvr-media-thumb">
                                                        <img
                                                            src="<?php echo esc_url( ! empty( $item->thumbnail_url ) ? $item->thumbnail_url : $item->file_url ); ?>"
                                                            alt="<?php esc_attr_e( 'Review photo', 'pvr-media-reviews-for-woocommerce' ); ?>"
                                                            loading="lazy"
                                                            class="pvr-review-media-image"
                                                            data-full="<?php echo esc_url( ! empty( $item->popup_url ) ? $item->popup_url : $item->file_url ); ?>"
                                                            <?php if ( ! empty( $item->large_url ) ) : ?>
                                                                data-large="<?php echo esc_url( $item->large_url ); ?>"
                                                            <?php endif; ?>
                                                        >
                                                    </div>
                                                </div>
                                            <?php elseif ( 'video' === $item->type ) : ?>
                                                <div class="pvr-media-item pvr-media-item--video pvr-review-media-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Open review video', 'pvr-media-reviews-for-woocommerce' ); ?>">
                                                    <div class="pvr-media-thumb pvr-media-thumb--video">
                                                        <video
                                                            src="<?php echo esc_url( $item->file_url ); ?>"
                                                            <?php if ( ! empty( $item->thumbnail_url ) ) : ?>
                                                                poster="<?php echo esc_url( $item->thumbnail_url ); ?>"
                                                            <?php endif; ?>
                                                            preload="metadata"
                                                            muted
                                                            playsinline
                                                            class="pvr-media-video pvr-review-media-video"
                                                            <?php if ( ! empty( $item->large_url ) ) : ?>
                                                                data-large-poster="<?php echo esc_url( $item->large_url ); ?>"
                                                            <?php endif; ?>
                                                        ></video>
                                                        <span class="pvr-review-media-play" aria-hidden="true">
                                                            <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                                                <path d="M8 6.5v11l9-5.5-9-5.5z"></path>
                                                            </svg>
                                                        </span>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <!-- Hidden blocks for modal aside cloning -->
                            <div class="pvr-review__header" style="display:none;">
                                <div class="pvr-review__author-info">
                                    <div class="pvr-review__meta">
                                        <div class="pvr-review__meta-top">
                                            <span class="pvr-review__author"><?php echo esc_html( $comment->comment_author ); ?></span>
                                        </div>
                                        <div class="pvr-review__rating pvr-stars">
                                            <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                                                <svg class="pvr-star <?php echo $i <= $rating ? 'pvr-star--full' : 'pvr-star--empty'; ?>" aria-hidden="true" style="width:14px;height:14px;fill:currentColor;">
                                                    <use href="#ex-star" xlink:href="#ex-star"></use>
                                                </svg>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="pvr-review__content" style="display:none;">
                                <?php if ( 'yes' === get_option( 'pvr_form_show_title', 'no' ) && '' !== $title ) : ?>
                                    <div class="pvr-review__title"><?php echo esc_html( $title ); ?></div>
                                <?php endif; ?>
                                <?php echo wp_kses_post( wpautop( $comment->comment_content ) ); ?>
                            </div>
                            <?php
                            $h_yes = isset( $helpful_by_comment[ $comment->comment_ID ] ) ? $helpful_by_comment[ $comment->comment_ID ]['yes'] : 0;
                            $h_no  = isset( $helpful_by_comment[ $comment->comment_ID ] ) ? $helpful_by_comment[ $comment->comment_ID ]['no'] : 0;
                            $bal   = $h_yes - $h_no;
                            ?>
                            <div class="pvr-review__footer" style="display:none;">
                                <div class="pvr-helpful">
                                    <span class="pvr-helpful__label">
                                        <?php esc_html_e( 'Helpful?', 'pvr-media-reviews-for-woocommerce' ); ?>
                                    </span>
                                    <button class="pvr-btn pvr-vote-btn pvr-vote-btn--yes"
                                            data-comment-id="<?php echo esc_attr( $comment->comment_ID ); ?>"
                                            data-vote="yes" disabled style="pointer-events:none;">
                                        <?php esc_html_e( 'Yes', 'pvr-media-reviews-for-woocommerce' ); ?>
                                    </button>
                                    <span class="pvr-helpful__balance <?php echo $bal > 0 ? 'pvr-helpful__balance--positive' : 'pvr-helpful__balance--negative'; ?>" style="<?php echo $bal === 0 ? 'display:none;' : ''; ?>">
                                        <?php echo esc_html( $bal > 0 ? '+' . $bal : $bal ); ?>
                                    </span>
                                    <button class="pvr-btn pvr-vote-btn pvr-vote-btn--no"
                                            data-comment-id="<?php echo esc_attr( $comment->comment_ID ); ?>"
                                            data-vote="no" disabled style="pointer-events:none;">
                                        <?php esc_html_e( 'No', 'pvr-media-reviews-for-woocommerce' ); ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ( $pages > 1 ) : ?>
                    <div class="pvr-my-reviews__pagination">
                        <?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'pvr_page', $i, wc_get_account_endpoint_url( 'my-reviews' ) ) ); ?>" class="pvr-btn <?php echo $i === $page ? 'pvr-btn--active' : ''; ?>">
                                <?php echo esc_html( $i ); ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render a honeypot field.
     */
    public static function render_honeypot() {
        if ( 'yes' !== get_option( 'pvr_honeypot_enabled', 'yes' ) ) {
            return '';
        }
        return '<div style="display:none !important;" aria-hidden="true">
            <input type="text" name="pvr_hp_field" tabindex="-1" value="" autocomplete="off">
        </div>';
    }

    /**
     * Verify reCAPTCHA token.
     *
     * @param string $token
     * @param string $action
     * @return bool
     */
    public static function verify_recaptcha( $token, $action ) {
        if ( get_option( 'pvr_captcha_enabled' ) !== 'yes' ) {
            return true;
        }

		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$is_local_env = function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type();
		if ( ! $is_local_env && ! empty( $host ) ) {
			$normalized_host = strtolower( preg_replace( '/:\\d+$/', '', $host ) );
			$is_local_env = ( 'localhost' === $normalized_host ) || ( false !== strpos( $normalized_host, '.local' ) );
		}

        $secret = get_option( 'pvr_recaptcha_secret_key', '' );
        if ( empty( $secret ) ) {
            return true; // Secret not set, allow
        }
        
        if ( empty( $token ) ) {
			if ( $is_local_env ) {
				return true;
			}
            return false;
        }

        $response = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', [
            'body' => [
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => self::get_client_ip(),
            ],
        ] );

        if ( is_wp_error( $response ) ) {
			if ( $is_local_env ) {
				return true;
			}
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) || ! isset( $body['success'] ) || ! $body['success'] ) {
            return false;
        }

        $threshold = (float) get_option( 'pvr_recaptcha_threshold', 0.5 );
        
        // Validate score and action
        if ( isset( $body['score'] ) && (float) $body['score'] < $threshold ) {
            return false;
        }

        if ( isset( $body['action'] ) && $body['action'] !== $action ) {
            return false;
        }

        return true;
    }

    public static function enqueue_frontend_assets( $force = false ) {
        if ( ! $force && ! self::should_load_frontend_assets() ) {
            return;
        }

        // The [pvr_review_form] force-enqueue can run after the normal
        // wp_enqueue_scripts pass — a second pass would double-print the
        // localized PVREV config.
        if ( wp_script_is( 'pvr-frontend', 'enqueued' ) ) {
            return;
        }

        $parse_resolution = static function( $value, $default_w, $default_h ) {
            $parts = explode( 'x', (string) $value );
            $width = isset( $parts[0] ) ? absint( $parts[0] ) : 0;
            $height = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

            if ( $width < 1 || $height < 1 ) {
                $width  = $default_w;
                $height = $default_h;
            }

            return [
                'width'  => $width,
                'height' => $height,
            ];
        };

        $image_target_resolution = (string) get_option( 'pvr_image_target_resolution', '1920x1080' );
        $image_dims = $parse_resolution( $image_target_resolution, 1920, 1080 );

        $video_target_resolution = (string) get_option( 'pvr_video_target_resolution', '1280x720' );
        $video_dims = $parse_resolution( $video_target_resolution, 1280, 720 );
        $video_compress_above_mb = self::get_video_compress_above_mb();

        wp_enqueue_style(
            'pvr-frontend',
            PVREV_PLUGIN_URL . 'frontend/css/pvr-frontend.css',
            [],
            filemtime( PVREV_PLUGIN_DIR . 'frontend/css/pvr-frontend.css' )
        );

        wp_enqueue_script(
            'pvr-video-compress',
            PVREV_PLUGIN_URL . 'frontend/js/pvr-video-compress.js',
            [],
            filemtime( PVREV_PLUGIN_DIR . 'frontend/js/pvr-video-compress.js' ),
            true
        );

        wp_enqueue_script(
            'pvr-media-upload',
            PVREV_PLUGIN_URL . 'frontend/js/pvr-media-upload.js',
            [ 'pvr-video-compress' ],
            filemtime( PVREV_PLUGIN_DIR . 'frontend/js/pvr-media-upload.js' ),
            true
        );

        wp_enqueue_script(
            'pvr-frontend',
            PVREV_PLUGIN_URL . 'frontend/js/pvr-frontend.js',
            [ 'pvr-media-upload' ],
            filemtime( PVREV_PLUGIN_DIR . 'frontend/js/pvr-frontend.js' ),
            true
        );

        if ( class_exists( 'PVREV_Pro_Loader' ) ) {
            wp_enqueue_script(
                'pvr-criteria-form',
                PVREV_PLUGIN_URL . 'pro/js/criteria-form.js',
                [],
                filemtime( PVREV_PLUGIN_DIR . 'pro/js/criteria-form.js' ),
                true
            );
        }

        if ( 'yes' === get_option( 'pvr_captcha_enabled', 'no' ) ) {
            $site_key = get_option( 'pvr_recaptcha_site_key', '' );
            if ( ! empty( $site_key ) ) {
                wp_enqueue_script(
                    'pvr-recaptcha',
                    'https://www.google.com/recaptcha/api.js?render=' . esc_attr( $site_key ),
                    [],
                    PVREV_VERSION,
                    true
                );
            }
        }

        // The upload nonce and the guest upload token are only handed out
        // when media uploads are actually possible — a page that cannot
        // accept an upload does not publish its upload credentials.
        $media_upload_allowed = (
            self::gate_photo_limit( max( 0, min( 10, absint( get_option( 'pvr_max_photos', 5 ) ) ) ) ) > 0
            || self::gate_video_limit( max( 0, min( 10, absint( get_option( 'pvr_max_videos', 3 ) ) ) ) ) > 0
        );

        $frontend_data = [
            'ajax_url'        => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'pvrev_nonce' ),
            'nonces'          => [
                'submit_review' => wp_create_nonce( 'pvrev_submit_review' ),
                'upload_media'  => $media_upload_allowed ? wp_create_nonce( 'pvrev_upload_media' ) : '',
                'vote'          => wp_create_nonce( 'pvrev_vote' ),
                'add_reply'     => wp_create_nonce( 'pvrev_add_reply' ),
            ],
            'upload_token'    => ( $media_upload_allowed && class_exists( 'PVREV_Media' ) ) ? PVREV_Media::create_upload_token() : '',
            'recaptcha_enabled'  => get_option( 'pvr_captcha_enabled' ) === 'yes',
            'recaptcha_site_key' => get_option( 'pvr_recaptcha_site_key', '' ),
            'honeypot_enabled'   => 'yes' === get_option( 'pvr_honeypot_enabled', 'yes' ),
            'product_id'      => ( function_exists( 'is_product' ) && is_product() ) ? get_the_ID() : 0,
            'max_photos'      => max( 0, min( 10, absint( get_option( 'pvr_max_photos', 5 ) ) ) ),
            'max_videos'      => max( 0, min( 10, absint( get_option( 'pvr_max_videos', 3 ) ) ) ),
            'min_photo_mb'    => max( 0, (float) get_option( 'pvr_min_photo_size_mb', 0.01 ) ),
            'max_avatar_mb'   => max( 0.1, (float) get_option( 'pvr_max_avatar_size_mb', 5 ) ),
            'avatar_target_size' => max( 64, absint( get_option( 'pvr_avatar_target_size_px', 500 ) ) ),
            'image_target_resolution'   => $image_target_resolution,
            'image_compress_max_width'  => max( 320, $image_dims['width'] ),
            'image_compress_max_height' => max( 320, $image_dims['height'] ),
            'image_compress_quality'    => max( 40, min( 100, absint( get_option( 'pvr_image_compress_quality', 85 ) ) ) ),
            'watermark_image_url'       => esc_url_raw( (string) get_option( 'pvr_watermark_image_url', '' ) ),
            'watermark_position'        => sanitize_key( (string) get_option( 'pvr_watermark_position', '' ) ),
            'watermark_width_percent'   => max( 1, min( 100, absint( get_option( 'pvr_watermark_width_percent', 20 ) ) ) ),
            'max_video_mb'    => max( 0.01, (float) get_option( 'pvr_max_video_size_mb', 500 ) ),
            'min_video_mb'    => max( 0, (float) get_option( 'pvr_min_video_size_mb', 0.1 ) ),
            'server_max_upload_mb' => round( wp_max_upload_size() / ( 1024 * 1024 ), 1 ),
            'max_photo_mb'    => (float) get_option( 'pvr_max_photo_size_mb', 8 ),
            'allowed_photo_types' => array_values( array_filter( (array) get_option( 'pvr_allowed_photo_types', [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ] ) ) ),
            'allowed_video_types' => array_values( array_filter( (array) get_option( 'pvr_allowed_video_types', [ 'video/mp4', 'video/webm', 'video/quicktime' ] ) ) ),
            'min_video_duration_sec' => max( 0, absint( get_option( 'pvr_min_video_duration_sec', 3 ) ) ),
            'max_video_duration_sec' => max( 1, absint( get_option( 'pvr_max_video_duration_sec', 120 ) ) ),
            'video_compress_above_mb' => $video_compress_above_mb,
            'video_target_resolution' => $video_target_resolution,
            'video_target_width'      => $video_dims['width'],
            'video_target_height'     => $video_dims['height'],
            'video_bitrate_kbps'      => absint( get_option( 'pvr_video_bitrate_kbps', 5000 ) ),
            'video_max_fps'           => absint( get_option( 'pvr_video_max_fps', 30 ) ),
            'thumb_width'     => absint( get_option( 'pvr_thumb_max_width', 100 ) ),
            'thumb_height'    => absint( get_option( 'pvr_thumb_max_height', 100 ) ),
            'large_thumb_width'  => absint( get_option( 'pvr_large_thumb_max_width', 400 ) ),
            'large_thumb_height' => absint( get_option( 'pvr_large_thumb_max_height', 400 ) ),
            'is_user_logged'  => is_user_logged_in() ? 1 : 0,
            'limits'          => [
                'min_name'      => absint( get_option( 'pvr_min_name_len', 3 ) ),
                'max_name'      => absint( get_option( 'pvr_max_name_len', 64 ) ),
                'min_review'    => absint( get_option( 'pvr_min_review_len', 10 ) ),
                'max_review'    => absint( get_option( 'pvr_max_review_len', 5000 ) ),
                'min_title'     => absint( get_option( 'pvr_min_title_len', 0 ) ),
                'max_title'     => absint( get_option( 'pvr_max_title_len', 200 ) ),
                'min_reply'     => absint( get_option( 'pvr_min_reply_len', 10 ) ),
                'max_reply'     => absint( get_option( 'pvr_max_reply_len', 2000 ) ),
                'min_pros_cons' => absint( get_option( 'pvr_min_pros_cons_len', 0 ) ),
                'max_pros_cons' => absint( get_option( 'pvr_max_pros_cons_len', 500 ) ),
            ],
            'user_avatar'     => is_user_logged_in()
                ? PVREV_Avatar::get_for_user( get_current_user_id() )
                : '',
            'nonce_avatar'    => wp_create_nonce( 'pvrev_upload_avatar' ),
            'can_review'      => self::check_permission( 'review' ),
            'can_reply'       => self::check_permission( 'reply' ),
            'can_vote'        => self::check_permission( 'vote' ),
            'i18n'            => [
                'close'                    => __( 'Close', 'pvr-media-reviews-for-woocommerce' ),
                'error_generic'            => __( 'Something went wrong', 'pvr-media-reviews-for-woocommerce' ),
                'success_generic'          => __( 'Done successfully', 'pvr-media-reviews-for-woocommerce' ),
                'uploading'                => __( 'Uploading...', 'pvr-media-reviews-for-woocommerce' ),
                'compressing'              => __( 'Compressing video...', 'pvr-media-reviews-for-woocommerce' ),
                'error_size'               => __( 'File is too large', 'pvr-media-reviews-for-woocommerce' ),
                'error_type'               => __( 'File type not supported', 'pvr-media-reviews-for-woocommerce' ),
                'error_upload'             => __( 'Upload failed', 'pvr-media-reviews-for-woocommerce' ),
                'upload_photo_too_large'   => __( 'Photo is too large. Maximum', 'pvr-media-reviews-for-woocommerce' ),
                'upload_photo_too_small'   => __( 'Photo is too small. Minimum', 'pvr-media-reviews-for-woocommerce' ),
                'upload_video_too_small'   => __( 'Video is too small. Minimum', 'pvr-media-reviews-for-woocommerce' ),
                'upload_video_too_large'   => __( 'Video is too large. Maximum', 'pvr-media-reviews-for-woocommerce' ),
                'upload_video_too_short'   => __( 'Video is too short. Minimum duration is', 'pvr-media-reviews-for-woocommerce' ),
                'upload_video_too_long'    => __( 'Video is too long. Maximum duration is', 'pvr-media-reviews-for-woocommerce' ),
                'upload_videos_limit'      => __( 'Maximum videos allowed per review:', 'pvr-media-reviews-for-woocommerce' ),
                'avatar_too_large'         => __( 'Avatar is too large. Maximum', 'pvr-media-reviews-for-woocommerce' ),
                'avatar_upload_failed'     => __( 'Unable to upload avatar', 'pvr-media-reviews-for-woocommerce' ),
                'avatar_upload_success'    => __( 'Avatar updated successfully', 'pvr-media-reviews-for-woocommerce' ),
                'upload_remove'            => __( 'Remove media', 'pvr-media-reviews-for-woocommerce' ),
                'upload_rotate_left'       => __( 'Rotate left', 'pvr-media-reviews-for-woocommerce' ),
                'upload_rotate_right'      => __( 'Rotate right', 'pvr-media-reviews-for-woocommerce' ),
                'upload_type_not_supported'=> __( 'File type not supported: ', 'pvr-media-reviews-for-woocommerce' ),
                'upload_max_photos'        => __( 'Maximum ', 'pvr-media-reviews-for-woocommerce' ),
                'upload_max_photos_suffix' => __( ' photos allowed', 'pvr-media-reviews-for-woocommerce' ),
                'upload_video'             => __( 'Video', 'pvr-media-reviews-for-woocommerce' ),
                'upload_photo'             => __( 'Photo', 'pvr-media-reviews-for-woocommerce' ),
                'upload_status_ready'      => __( 'Ready', 'pvr-media-reviews-for-woocommerce' ),
                'upload_status_processing' => __( 'Preparing...', 'pvr-media-reviews-for-woocommerce' ),
                'upload_status_uploading'  => __( 'Uploading...', 'pvr-media-reviews-for-woocommerce' ),
                'upload_status_uploaded'   => __( 'Uploaded', 'pvr-media-reviews-for-woocommerce' ),
                'vote_failed'              => __( 'Unable to submit vote', 'pvr-media-reviews-for-woocommerce' ),
                'vote_success'             => __( 'Your vote has been counted successfully', 'pvr-media-reviews-for-woocommerce' ),
                'vote_already_counted'     => __( 'Your vote has already been counted', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: minimum character count */
                'limit_name_short'         => __( 'Name is too short (min %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: maximum character count */
                'limit_name_long'          => __( 'Name is too long (max %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: minimum character count */
                'limit_review_short'       => __( 'Review is too short (min %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: maximum character count */
                'limit_review_long'        => __( 'Review is too long (max %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: minimum character count */
                'limit_reply_short'        => __( 'Reply is too short (min %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: maximum character count */
                'limit_reply_long'         => __( 'Reply is too long (max %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: maximum character count */
                'limit_pros_cons_long'     => __( 'Pros/Cons are too long (max %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                /* translators: %d: minimum character count */
                'limit_pros_cons_short'    => __( 'Pros/Cons are too short (min %d characters)', 'pvr-media-reviews-for-woocommerce' ),
                'limit_daily_ip'           => __( 'Daily review limit reached for your IP', 'pvr-media-reviews-for-woocommerce' ),
                'limit_daily_user'         => __( 'Daily review limit reached for your account', 'pvr-media-reviews-for-woocommerce' ),
                'limit_daily_media'        => __( 'Daily media upload limit reached for your IP', 'pvr-media-reviews-for-woocommerce' ),
                'limit_daily_weight'       => __( 'Daily media weight limit reached for your IP', 'pvr-media-reviews-for-woocommerce' ),                'reply_you'                => __( 'You', 'pvr-media-reviews-for-woocommerce' ),
                'reply_owner'              => get_option( 'pvr_default_admin_name', 'Support Team' ),
                'reply_just_now'           => __( 'Just now', 'pvr-media-reviews-for-woocommerce' ),
                'reply_open'               => __( 'Reply', 'pvr-media-reviews-for-woocommerce' ),
                'reply_cancel'             => __( 'Cancel', 'pvr-media-reviews-for-woocommerce' ),
                'reply_empty'              => __( 'Reply text is required', 'pvr-media-reviews-for-woocommerce' ),
                'reply_failed'             => __( 'Unable to submit reply', 'pvr-media-reviews-for-woocommerce' ),
                'review_rating_required'   => __( 'Please select a rating', 'pvr-media-reviews-for-woocommerce' ),
                'review_content_required'  => __( 'Please enter your review text', 'pvr-media-reviews-for-woocommerce' ),
                'review_name_required'     => __( 'Please enter your name', 'pvr-media-reviews-for-woocommerce' ),
                'review_email_required'    => __( 'Please enter your email', 'pvr-media-reviews-for-woocommerce' ),
                'review_wait_upload'       => __( 'Please wait until all media uploads are finished', 'pvr-media-reviews-for-woocommerce' ),
                'review_submitting'        => __( 'Submitting...', 'pvr-media-reviews-for-woocommerce' ),
                'review_submit_success'    => __( 'Review submitted successfully', 'pvr-media-reviews-for-woocommerce' ),
                'review_submit_failed'     => __( 'Failed to submit review', 'pvr-media-reviews-for-woocommerce' ),
                'review_submit'            => __( 'Submit', 'pvr-media-reviews-for-woocommerce' ),
                'review_uploading_media'   => __( 'Uploading media...', 'pvr-media-reviews-for-woocommerce' ),
                'review_text_saved_media_failed' => __( 'The review text was submitted, but media upload failed: ', 'pvr-media-reviews-for-woocommerce' ),
                'privacy_required'         => __( 'Please agree to the privacy policy', 'pvr-media-reviews-for-woocommerce' ),
                'upload_progress_label'      => __( 'Upload:', 'pvr-media-reviews-for-woocommerce' ),
                'upload_success'             => __( 'Upload completed successfully', 'pvr-media-reviews-for-woocommerce' ),
                'upload_process_error'       => __( 'Failed to process file', 'pvr-media-reviews-for-woocommerce' ),
                'upload_ajax_missing'        => __( 'Upload endpoint is not configured', 'pvr-media-reviews-for-woocommerce' ),
                'upload_nonce_missing'       => __( 'Upload security token is not configured', 'pvr-media-reviews-for-woocommerce' ),
                'upload_http_error'          => __( 'Upload failed with HTTP status ', 'pvr-media-reviews-for-woocommerce' ),
                'upload_failed'              => __( 'Upload failed', 'pvr-media-reviews-for-woocommerce' ),
                'upload_invalid_id'          => __( 'Upload succeeded but media ID is missing', 'pvr-media-reviews-for-woocommerce' ),
                'request_http_error'         => __( 'HTTP error: ', 'pvr-media-reviews-for-woocommerce' ),
                'request_failed'             => __( 'Request failed', 'pvr-media-reviews-for-woocommerce' ),
                'compression_original_smaller' => __( 'Original file is smaller than compressed', 'pvr-media-reviews-for-woocommerce' ),
                'video_paused_hidden'        => __( 'Paused in background tab', 'pvr-media-reviews-for-woocommerce' ),
                'video_paused_manual'        => __( 'Compression paused', 'pvr-media-reviews-for-woocommerce' ),
                'video_resumed_visible'      => __( 'Resumed after returning to tab', 'pvr-media-reviews-for-woocommerce' ),
                'video_resumed_manual'       => __( 'Compression resumed', 'pvr-media-reviews-for-woocommerce' ),
                'video_compression_starting' => __( 'Starting compression...', 'pvr-media-reviews-for-woocommerce' ),
                'thumbnail_generating'       => __( 'Generating thumbnail...', 'pvr-media-reviews-for-woocommerce' ),
                'compression_not_required'   => __( 'Compression not required', 'pvr-media-reviews-for-woocommerce' ),
                'compression_not_supported'  => __( 'Compression is not supported', 'pvr-media-reviews-for-woocommerce' ),
                'compression_using_original' => __( 'Using original file', 'pvr-media-reviews-for-woocommerce' ),
                'compression_complete'       => __( 'Compression complete', 'pvr-media-reviews-for-woocommerce' ),
                'compression_failed_using_original' => __( 'Compression failed, using original file', 'pvr-media-reviews-for-woocommerce' ),
                'compression_pause'          => __( 'Pause compression', 'pvr-media-reviews-for-woocommerce' ),
                'compression_resume'         => __( 'Resume compression', 'pvr-media-reviews-for-woocommerce' ),
                'compression_toggle_mute'    => __( 'Toggle mute', 'pvr-media-reviews-for-woocommerce' ),
                'compression_cancel'         => __( 'Cancel compression', 'pvr-media-reviews-for-woocommerce' ),
                'compression_title'          => __( 'Compressing video...', 'pvr-media-reviews-for-woocommerce' ),
                'compression_tab_warning'    => __( 'Please wait. Do not switch tabs — compression will pause.', 'pvr-media-reviews-for-woocommerce' ),
                'compression_processing'     => __( 'Processing...', 'pvr-media-reviews-for-woocommerce' ),
                'video_play'                 => __( 'Play', 'pvr-media-reviews-for-woocommerce' ),
                'video_pause'                => __( 'Pause', 'pvr-media-reviews-for-woocommerce' ),
                'video_unmute'               => __( 'Unmute', 'pvr-media-reviews-for-woocommerce' ),
                'video_mute'                 => __( 'Mute', 'pvr-media-reviews-for-woocommerce' ),
                'video_fullscreen_exit'      => __( 'Exit fullscreen', 'pvr-media-reviews-for-woocommerce' ),
                'video_fullscreen'           => __( 'Fullscreen', 'pvr-media-reviews-for-woocommerce' ),
                'video_play_pause'           => __( 'Play or pause video', 'pvr-media-reviews-for-woocommerce' ),
                'video_seek'                 => __( 'Seek video', 'pvr-media-reviews-for-woocommerce' ),
                'video_mute_toggle'          => __( 'Mute or unmute video', 'pvr-media-reviews-for-woocommerce' ),
                'video_fullscreen_toggle'    => __( 'Toggle fullscreen', 'pvr-media-reviews-for-woocommerce' ),
                'video_preloaded_percent'    => __( 'Preloaded percent', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_close'        => __( 'Close media viewer', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_photo'        => __( 'Open review photo', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_video'        => __( 'Open review video', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_prev'         => __( 'Previous media', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_next'         => __( 'Next media', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_back_all'     => __( 'To all photos and videos', 'pvr-media-reviews-for-woocommerce' ),
				'media_modal_open'         => __( 'Open review media', 'pvr-media-reviews-for-woocommerce' ),
				'media_show_all'           => __( 'Show all media', 'pvr-media-reviews-for-woocommerce' ),
				'media_show_more'          => __( 'Show more', 'pvr-media-reviews-for-woocommerce' ),
				'media_gallery_title'      => __( 'Product media gallery', 'pvr-media-reviews-for-woocommerce' ),
				'media_grid_title_all'     => __( 'Photos and videos from customers', 'pvr-media-reviews-for-woocommerce' ),
				'media_gallery_close'      => __( 'Close media gallery', 'pvr-media-reviews-for-woocommerce' ),
				'review_load_error'        => __( 'Could not load the review. Please try again.', 'pvr-media-reviews-for-woocommerce' ),
				'permission_denied_review' => __( 'You do not have permission to leave a review.', 'pvr-media-reviews-for-woocommerce' ),
				'permission_denied_reply'  => __( 'You do not have permission to leave a reply.', 'pvr-media-reviews-for-woocommerce' ),
				'permission_denied_vote'   => __( 'You do not have permission to vote.', 'pvr-media-reviews-for-woocommerce' ),
				'picker_no_results'        => __( 'No products found', 'pvr-media-reviews-for-woocommerce' ),
				'picker_select_product'    => __( 'Please select a product first', 'pvr-media-reviews-for-woocommerce' ),
				'thankyou_media_failed'    => __( 'Your review has been submitted, but some media files failed to upload. You can retry.', 'pvr-media-reviews-for-woocommerce' ),
				'thankyou_retry_upload'    => __( 'Retry upload', 'pvr-media-reviews-for-woocommerce' ),
				'thankyou_media_complete'  => __( 'All media uploaded successfully.', 'pvr-media-reviews-for-woocommerce' ),
				'dismiss_blocked_uploading' => __( 'Media upload in progress — use the Cancel upload button to stop it.', 'pvr-media-reviews-for-woocommerce' ),
            ],
        ];

        // [pvr_review_form product="…"] on a non-product page: point the
        // front-end config at the shortcode's product instead of 0.
        $shortcode_product_id = self::get_shortcode_product_id();
        if ( $shortcode_product_id > 0 ) {
            $frontend_data['product_id'] = $shortcode_product_id;
        }

        /**
         * Filter the Thank-you screen auto-close delay (seconds) for the
         * product-page review modal. Default 5; 0 disables auto-close.
         *
         * @param int $seconds Auto-close delay in seconds.
         */
        $auto_close_seconds = (int) apply_filters( 'pvrev_thankyou_auto_close', 5 );
        $frontend_data['thankyou_close_ms'] = $auto_close_seconds > 0 ? $auto_close_seconds * 1000 : 0;

        /**
         * Filter the localized front-end config (PVREV object).
         *
         * @param array $frontend_data Localized data.
         */
        $frontend_data = (array) apply_filters( 'pvrev_frontend_data', $frontend_data );

        wp_localize_script( 'pvr-frontend', 'PVREV', $frontend_data );
    }

    public static function override_reviews_template( $template ) {
        if ( ! is_product() ) return $template;

        if ( ! self::replace_product_reviews_enabled() ) return $template;

        // [pvr_reviews] already rendered earlier on this page (product
        // description, builder section) — keep the theme block instead of
        // outputting a second one with duplicate IDs.
        if ( self::$list_block_rendered ) return $template;

        $pvr_template = pvrev_get_template_path( 'review-list-wrapper.php' );

        if ( file_exists( $pvr_template ) ) {
            self::$list_block_rendered = true;
            return $pvr_template;
        }

        return $template;
    }

    /**
     * [pvr_reviews] — the full reviews block on any page.
     *
     * Alternate entry point to review-list-wrapper.php for contexts where
     * WooCommerce never calls comments_template(): Elementor / Bricks /
     * Breakdance landing pages, custom product layouts, Gutenberg. Renders
     * the same block the product-page replacement uses (summary, list, form
     * modal, media grid).
     *
     * Attributes:
     *  - product:    WooCommerce product ID. Without it the resolution is the
     *                current product post → ?pvr_product= / ?product_id= URL
     *                parameter → saved default (Settings → Reviews Block
     *                Widget) → admin-only hint.
     *  - per_page:   reviews per page (empty = saved default → General tab).
     *  - show_more:  yes|no "Show more" button (empty = saved default → General tab).
     *  - pagination: yes|no numbered pagination (empty = saved default → General tab).
     *
     * One block per page: if the product-page replacement or an earlier
     * instance already rendered it, later instances yield (admin-only hint).
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public static function render_review_list_shortcode( $atts ) {
        // One block per page: the product-page replacement or an earlier
        // [pvr_reviews] instance already rendered it — a second block would
        // duplicate #pvr-reviews / #pvr-product-load-more IDs and break the
        // delegated JS.
        if ( self::$list_block_rendered ) {
            return current_user_can( 'manage_options' )
                ? '<p class="pvr-form-picker__hint">' . esc_html__( 'PVR reviews: this page already shows the reviews block — the duplicate was not rendered.', 'pvr-media-reviews-for-woocommerce' ) . '</p>'
                : '';
        }

        $list = self::resolve_list_atts( $atts );

        $can_manage = current_user_can( 'manage_options' );
        $admin_hint = static function ( $message ) use ( $can_manage ) {
            return $can_manage
                ? '<p class="pvr-form-picker__hint">' . esc_html( $message ) . '</p>'
                : '';
        };

        $product_id = $list['product'];

        if ( $product_id <= 0 ) {
            $page_id = get_the_ID();
            if ( $page_id && 'product' === get_post_type( $page_id ) ) {
                $product_id = absint( $page_id );
            }
        }

        if ( $product_id <= 0 ) {
            $product_id = self::resolve_form_product_id( 0 );
        }

        if ( $product_id <= 0 ) {
            $product_id = absint( get_option( 'pvr_list_default_product', 0 ) );
        }

        if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) ) {
            return $admin_hint( __( 'PVR reviews: set the product attribute, e.g. [pvr_reviews product="123"].', 'pvr-media-reviews-for-woocommerce' ) );
        }

        $pvr_product = wc_get_product( $product_id );
        if ( ! $pvr_product instanceof WC_Product ) {
            return $admin_hint( __( 'PVR reviews: product not found.', 'pvr-media-reviews-for-woocommerce' ) );
        }

        // Detection (post_content / builder meta) already enqueued the assets
        // at wp_enqueue_scripts; builders rendering later need the push —
        // styles would otherwise never leave the (already fired) head.
        self::enqueue_frontend_assets( true );
        if ( did_action( 'wp_head' ) && wp_style_is( 'pvr-frontend', 'enqueued' ) && ! wp_style_is( 'pvr-frontend', 'done' ) ) {
            if ( class_exists( 'PVREV_Frontend_Styles' ) ) {
                PVREV_Frontend_Styles::print_css_vars();
            }
            wp_print_styles( [ 'pvr-frontend' ] );
        }

        // Block settings for review-list.php: the template reads them from
        // this scope and falls back to the General tab options when empty.
        $pvr_per_page   = $list['per_page'];
        $pvr_show_more  = $list['show_more'];
        $pvr_pagination = $list['pagination'];

        // review-list.php resolves its target from global $product — pin it
        // to the shortcode product, then restore whatever was there before.
        global $product;
        $pvr_previous_product = isset( $product ) ? $product : null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce global product.
        $product              = $pvr_product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce global product.

        self::$list_block_rendered = true;

        ob_start();
        include pvrev_get_template_path( 'review-list-wrapper.php' );
        $html = (string) ob_get_clean();

        $product = $pvr_previous_product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce global product.

        return $html;
    }

    /**
     * Normalize [pvr_reviews] attributes against the saved block defaults.
     *
     * @param array|string $atts Raw shortcode attributes.
     * @return array{product: int, per_page: int, show_more: string, pagination: string}
     */
    private static function resolve_list_atts( $atts ) {
        $atts = shortcode_atts(
            [
                'product'    => 0,
                'per_page'   => '',
                'show_more'  => '',
                'pagination' => '',
            ],
            (array) $atts,
            'pvr_reviews'
        );

        $per_page = absint( $atts['per_page'] );
        if ( $per_page <= 0 ) {
            $per_page = absint( get_option( 'pvr_list_default_per_page', 0 ) );
        }

        return [
            'product'    => absint( $atts['product'] ),
            'per_page'   => $per_page,
            'show_more'  => self::resolve_tri_state( $atts['show_more'], get_option( 'pvr_list_default_show_more', '' ) ),
            'pagination' => self::resolve_tri_state( $atts['pagination'], get_option( 'pvr_list_default_pagination', '' ) ),
        ];
    }

    /**
     * Tri-state setting: an explicit yes/no attribute wins, then the saved
     * default, then '' — which tells review-list.php to use the General tab.
     *
     * @param mixed $attr     Shortcode attribute value.
     * @param mixed $fallback Saved option value.
     * @return string '', 'yes' or 'no'.
     */
    private static function resolve_tri_state( $attr, $fallback ) {
        foreach ( [ $attr, $fallback ] as $value ) {
            $value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
            if ( in_array( $value, [ 'yes', 'no' ], true ) ) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Render one review card through review-item.php and expose the final
     * HTML to the pvrev_review_item_html filter.
     *
     * @param WP_Comment $review Review comment object.
     * @return string
     */
    public static function render_review_item( $review ) {
        ob_start();
        include pvrev_get_template_path( 'review-item.php' );
        $html = (string) ob_get_clean();

        return (string) apply_filters( 'pvrev_review_item_html', $html, $review );
    }

    /**
     * Current versions of theme-overridable templates.
     *
     * When a template changes in a release, bump its version here and in the
     * file's @version header; PVREV_Hooks::template_override_notice() warns
     * admins when a theme copy is older.
     *
     * @return array<string, string>
     */
    public static function get_template_versions() {
        return apply_filters(
            'pvrev_template_versions',
            [
                'review-item.php'        => '1.2.2',
                'review-list.php'        => '1.2.3',
                'review-form.php'        => '1.2.1',
                'media-review-modal.php' => '1.3.1',
                'media-grid-modal.php'   => '1.3.1',
                'review-list-wrapper.php' => '1.3.1',
            ]
        );
    }

    /**
     * Admin notice listing outdated theme template overrides.
     *
     * @return void
     */
    public static function template_override_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( ! preg_match( '/^pvr-/', $page ) ) {
            return;
        }

        $theme_dir = get_stylesheet_directory() . '/pvr-media-reviews-for-woocommerce';
        if ( ! is_dir( $theme_dir ) ) {
            return;
        }

        $outdated = [];
        foreach ( self::get_template_versions() as $name => $current ) {
            $file = $theme_dir . '/' . $name;
            if ( ! is_readable( $file ) ) {
                continue;
            }

            $contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local template read.
            if ( preg_match( '/@version\s+([0-9][0-9.]*)/', $contents, $m ) ) {
                if ( version_compare( $m[1], $current, '<' ) ) {
                    $outdated[] = $name;
                }
            } else {
                $outdated[] = $name;
            }
        }

        if ( empty( $outdated ) ) {
            return;
        }

        $message = sprintf(
            /* translators: 1: list of template file names, 2: theme folder path. */
            esc_html__( 'Outdated PVR template overrides: %1$s. Update your copies in %2$s to match the new plugin version, or review the changelog before updating.', 'pvr-media-reviews-for-woocommerce' ),
            esc_html( implode( ', ', $outdated ) ),
            '<code>' . esc_html( 'your-theme/pvr-media-reviews-for-woocommerce/' ) . '</code>'
        );

        echo '<div class="notice notice-warning"><p>' . $message . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All parts escaped above.
    }

    public static function handle_submit_review() {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-review.php';
        PVREV_Review::submit();
    }

    public static function handle_upload_media() {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
        PVREV_Media::upload();
    }

    public static function handle_finish_uploads() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_submit_review' ) && ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) && ! wp_verify_nonce( $nonce, 'pvr-frontend-nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
        if ( $comment_id > 0 ) {
            do_action( 'pvrev_review_media_uploaded', $comment_id );
            wp_send_json_success( [ 'message' => 'Uploads finished and processed' ] );
        }
        wp_send_json_error( [ 'message' => 'Invalid comment ID' ] );
    }

    /**
     * Photo upload toggle (Settings → Display fields): 0 limit when off.
     *
     * @param mixed $value Stored option value.
     * @return int
     */
    public static function gate_photo_limit( $value ) {
        return 'yes' === get_option( 'pvr_allow_photo_upload', 'yes' ) ? (int) $value : 0;
    }

    /**
     * Video upload toggle (Settings → Display fields): 0 limit when off.
     *
     * @param mixed $value Stored option value.
     * @return int
     */
    public static function gate_video_limit( $value ) {
        return 'yes' === get_option( 'pvr_allow_video_upload', 'yes' ) ? (int) $value : 0;
    }

    /**
     * [pvr_review_form] — full review form for a specific product on any
     * (non-product) page, e.g. a standalone "Share Your Experience" page.
     *
     * Attributes:
     *  - product: WooCommerce product ID the review is assigned to.
     *  - picker:  "yes" renders a product selector; without a fixed product
     *             the form starts neutral and the customer picks one.
     *  - list:    "yes" (default) opens the full product list on focus so a
     *             customer can pick by sight; "no" keeps search-first.
     *  - limit:   picker product list size (default 100, max 500).
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public static function render_review_form_shortcode( $atts ) {
        $atts = shortcode_atts(
            [
                'product'      => absint( get_option( 'pvr_form_default_product', 0 ) ),
                'picker'       => get_option( 'pvr_form_default_picker', 'no' ),
                'list'         => 'yes',
                'limit'        => absint( get_option( 'pvr_form_picker_limit', 100 ) ),
                'category_id'  => absint( get_option( 'pvr_form_picker_category', 0 ) ),
                'sort'         => get_option( 'pvr_form_picker_sort', 'title' ),
                'counts'       => get_option( 'pvr_form_picker_counts', 'no' ),
                'picker_label' => get_option( 'pvr_form_picker_label', '' ),
                'exclude'      => '',
                'ids'          => '',
            ],
            (array) $atts,
            'pvr_review_form'
        );

        $can_manage = current_user_can( 'manage_options' );
        $admin_hint = static function ( $message ) use ( $can_manage ) {
            return $can_manage
                ? '<p class="pvr-form-picker__hint">' . esc_html( $message ) . '</p>'
                : '';
        };

        $product_id   = absint( $atts['product'] );
        $picker       = in_array( strtolower( (string) $atts['picker'] ), [ 'yes', 'true', '1' ], true );
        $show_counts  = in_array( strtolower( (string) $atts['counts'] ), [ 'yes', 'true', '1' ], true );
        $picker_label = '' !== (string) $atts['picker_label'] ? sanitize_text_field( (string) $atts['picker_label'] ) : '';

        // URL preselect (?pvr_product=123 or ?product_id=123): weaker than an
        // explicit product attribute, stronger than the saved default.
        $product_id = self::resolve_form_product_id( $product_id );

        if ( $product_id > 0 && 'product' !== get_post_type( $product_id ) ) {
            return $admin_hint( __( 'PVR review form: invalid product ID.', 'pvr-media-reviews-for-woocommerce' ) );
        }

        $products = [];
        if ( $picker ) {
            $products = self::get_picker_products( $product_id, $atts );
            if ( empty( $products ) ) {
                return $admin_hint( __( 'PVR review form: no published products found for the picker.', 'pvr-media-reviews-for-woocommerce' ) );
            }
            // No implicit preselection: without an explicit product (attribute,
            // URL parameter or saved default) the form starts neutral and the
            // customer must pick a product before submitting.
        } elseif ( $product_id <= 0 ) {
            return $admin_hint( __( 'PVR review form: set the product attribute, e.g. [pvr_review_form product="123"].', 'pvr-media-reviews-for-woocommerce' ) );
        }

        if ( $product_id > 0 && ! self::check_permission( 'review', $product_id ) ) {
            return '';
        }

        // Last resort for builders bypassing wp_enqueue_scripts detection:
        // scripts still print in the footer; asset detection covers the rest.
        self::enqueue_frontend_assets( true );

        $category_id  = absint( $atts['category_id'] );
        $picker_limit = max( 1, min( 500, absint( $atts['limit'] ) ) );
        $ids_list     = pvrev_ids_list( $atts['ids'] );
        $exclude_ids  = pvrev_ids_list( $atts['exclude'] );

        ob_start();
        self::print_form_sprite_once();
        self::print_form_dom_templates_once();
        ?>
        <div class="pvr-form-section pvr-form-standalone">
        <?php
        // Standalone header: the selected product is confirmed by the
        // identity row right under the title, matching the product-page
        // form header. JS updates it when the picker changes the product.
        ?>
        <h3 class="pvr-form__title"><?php esc_html_e( 'Share your experience', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
        <?php
        // Selected-product confirmation row — same size and position as the
        // product-page form header. Updated by JS when the picked product
        // changes (standalone picker mode).
        if ( $product_id > 0 && 'yes' === get_option( 'pvr_show_product_info', 'yes' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local template output variable.
            $pvr_wrapper_product_img = get_the_post_thumbnail( $product_id, 'thumbnail', [ 'loading' => 'lazy', 'decoding' => 'async', 'alt' => get_the_title( $product_id ) ] );
            ?>
            <div class="pvr-form__product" data-pvr-product-row>
                <span class="pvr-form__product-thumb">
                    <?php
                    if ( $pvr_wrapper_product_img ) {
                        echo $pvr_wrapper_product_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized WP thumbnail markup.
                    } else {
                        // No featured image: neutral image placeholder.
                        ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="pvr-form-picker__thumb-placeholder" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><path d="M21 15l-5-5L5 21"></path></svg>
                        <?php
                    }
                    ?>
                </span>
                <span class="pvr-form__product-name"><?php echo esc_html( get_the_title( $product_id ) ); ?></span>
            </div>
            <?php
        }

        if ( $picker ) {
            // get_the_title(0) falls back to the global post (the page
            // title) — keep the neutral state visually empty.
            $selected_title = $product_id > 0 ? get_the_title( $product_id ) : '';
            $picker_list    = in_array( strtolower( (string) $atts['list'] ), [ 'yes', 'true', '1' ], true );
            ?>
            <div class="pvr-form-picker">
                <label class="pvr-form-picker__label" for="pvr-review-form-picker">
                    <?php echo esc_html( '' !== $picker_label ? $picker_label : __( 'Select a product', 'pvr-media-reviews-for-woocommerce' ) ); ?>
                    <span class="pvr-required">*</span>
                </label>
                <div class="pvr-form-picker__wrap">
                    <input type="text"
                        id="pvr-review-form-picker"
                        class="pvr-form-picker__input"
                        value="<?php echo esc_attr( $selected_title ); ?>"
                        placeholder="<?php esc_attr_e( 'Search or select a product…', 'pvr-media-reviews-for-woocommerce' ); ?>"
                        autocomplete="off"
                        role="combobox"
                        aria-expanded="false"
                        aria-autocomplete="list"
                        aria-controls="pvr-review-form-picker-dropdown"
                        data-list="<?php echo esc_attr( $picker_list ? '1' : '0' ); ?>"
                        data-sort="<?php echo esc_attr( in_array( (string) $atts['sort'], [ 'title', 'newest', 'rating' ], true ) ? (string) $atts['sort'] : 'title' ); ?>"
                        data-limit="<?php echo esc_attr( $picker_limit ); ?>"
                        data-category-id="<?php echo esc_attr( $category_id ); ?>"
                        data-ids="<?php echo esc_attr( implode( ',', $ids_list ) ); ?>"
                        data-exclude="<?php echo esc_attr( implode( ',', $exclude_ids ) ); ?>"
                        data-counts="<?php echo esc_attr( $show_counts ? '1' : '0' ); ?>">
                    <div class="pvr-form-picker__dropdown" id="pvr-review-form-picker-dropdown" role="listbox" hidden></div>
                </div>
            </div>
            <?php
        }

        echo self::render_form_html( $product_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template output, escaped internally.
        ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Resolve the standalone form's target product.
     *
     * Precedence: explicit product ID (shortcode attribute) → URL parameter
     * (?pvr_product=123, alias ?product_id=123) → fallback (saved default,
     * 0 = picker decides). URL values only apply when they point to a
     * published WooCommerce product.
     *
     * @param int $explicit Explicit product ID from the shortcode (0 = none).
     * @return int
     */
    private static function resolve_form_product_id( $explicit ) {
        $explicit = absint( $explicit );
        if ( $explicit > 0 ) {
            return $explicit;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only preselect parameter for the standalone form.
        $url_param = isset( $_GET['pvr_product'] ) ? absint( wp_unslash( $_GET['pvr_product'] ) ) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alias kept for convenience links.
        if ( $url_param <= 0 && isset( $_GET['product_id'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alias kept for convenience links.
            $url_param = absint( wp_unslash( $_GET['product_id'] ) );
        }

        if ( $url_param > 0 && 'product' === get_post_type( $url_param ) ) {
            return $url_param;
        }

        return 0;
    }

    /**
     * AJAX: fresh form HTML for a product (picker mode swaps the form
     * in-place so criteria sets stay matched to the selected product).
     *
     * @return void
     */
    public static function handle_get_review_form() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) && ! wp_verify_nonce( $nonce, 'pvr-frontend-nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
        if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid product', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
        }

        if ( ! self::check_permission( 'review', $product_id ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission to leave a review.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        wp_send_json_success( [ 'html' => self::render_form_html( $product_id, true ) ] );
    }

    /**
     * AJAX: product search for the standalone form picker. Respects the
     * shortcode's picker filters (category, ids whitelist, exclude) passed
     * from data attributes, and returns thumbnails + optional review counts.
     *
     * A query shorter than 2 characters (focus on an empty/cleared field)
     * returns the full shortcode-sorted list instead of no results, so the
     * customer can pick a product by sight without typing first.
     *
     * @return void
     */
    public static function handle_search_picker_products() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) && ! wp_verify_nonce( $nonce, 'pvr-frontend-nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';

        $limit       = isset( $_POST['limit'] ) ? max( 1, min( 500, absint( $_POST['limit'] ) ) ) : 100;
        $category_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
        $ids_raw     = isset( $_POST['ids'] ) ? (string) wp_unslash( $_POST['ids'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pvrev_ids_list.
        $exclude_raw = isset( $_POST['exclude'] ) ? (string) wp_unslash( $_POST['exclude'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pvrev_ids_list.
        $ids         = pvrev_ids_list( $ids_raw );
        $exclude     = pvrev_ids_list( $exclude_raw );
        $sort        = isset( $_POST['sort'] ) ? sanitize_key( wp_unslash( $_POST['sort'] ) ) : 'title';
        $with_counts = isset( $_POST['counts'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['counts'] ) );

        if ( mb_strlen( $query ) < 2 ) {
            // Focus / cleared field: the full shortcode-sorted list. Shares
            // the query + cache key with the shortcode render, so this is a
            // cache hit on a warm page.
            $products = self::get_picker_products(
                0,
                [
                    'limit'       => $limit,
                    'sort'        => $sort,
                    'category_id' => $category_id,
                    'ids'         => $ids_raw,
                    'exclude'     => $exclude_raw,
                ]
            );
        } else {
            $query_args = [
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => $limit,
                's'              => $query,
            ];

            if ( ! empty( $ids ) ) {
                $query_args['post__in'] = $ids;
                $query_args['orderby']  = 'post__in';
                unset( $query_args['posts_per_page'] );
            } elseif ( $category_id > 0 && taxonomy_exists( 'product_cat' ) ) {
                $query_args['tax_query'] = [
                    [
                        'taxonomy' => 'product_cat',
                        'field'    => 'term_id',
                        'terms'    => $category_id,
                    ],
                ];
            }

            $cache_key = 'picker_products_' . md5( (string) wp_json_encode( $query_args ) );
            $products  = PVREV_Cache::remember(
                $cache_key,
                static function () use ( $query_args ) {
                    return get_posts( $query_args );
                },
                10 * MINUTE_IN_SECONDS
            );

            if ( ! empty( $exclude ) ) {
                $products = array_values(
                    array_filter(
                        $products,
                        static function ( $product ) use ( $exclude ) {
                            return ! in_array( (int) $product->ID, $exclude, true );
                        }
                    )
                );
            }
        }

        // Visitor-dependent: applied after the shared product cache and to
        // both branches (the empty-query branch goes through
        // get_picker_products(), which deliberately stays unfiltered).
        $products = self::filter_reviewable_products( $products );

        if ( empty( $products ) ) {
            wp_send_json_success( [] );
        }

        $product_ids = wp_list_pluck( $products, 'ID' );
        $counts      = $with_counts ? self::get_picker_review_counts( $product_ids ) : [];

        $items = [];
        foreach ( $products as $product ) {
            $items[] = [
                'id'    => (int) $product->ID,
                'title' => html_entity_decode( get_the_title( $product ), ENT_QUOTES, 'UTF-8' ),
                'thumb' => (int) $product->ID > 0 ? esc_url_raw( (string) get_the_post_thumbnail_url( $product->ID, 'thumbnail' ) ) : '',
                'count' => $with_counts ? ( isset( $counts[ (int) $product->ID ] ) ? (int) $counts[ (int) $product->ID ] : 0 ) : null,
            ];
        }

        wp_send_json_success( $items );
    }

    /**
     * Render review-form.php for a product through the theme-overridable
     * template resolver and the pvrev_review_form_html filter.
     *
     * @param int  $product_id      Product ID.
     * @param bool $hide_product    Suppress the product identity row inside
     *                              the form (the standalone widget renders
     *                              its own row above the picker).
     * @return string
     */
    public static function render_form_html( $product_id, $hide_product = false ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable read by review-form.php.
        $pvr_form_hide_product = (bool) $hide_product;

        ob_start();
        include pvrev_get_template_path( 'review-form.php' );
        $form_html = (string) ob_get_clean();

        return (string) apply_filters( 'pvrev_review_form_html', $form_html );
    }

    /**
     * Print the shared SVG sprite once for standalone form pages (product
     * pages get it from review-list.php).
     *
     * @return void
     */
    private static function print_form_sprite_once() {
        if ( self::$form_sprite_printed ) {
            return;
        }
        if ( ! PVREV_Plugin::can_print_frontend_markup() ) {
            return;
        }

        self::$form_sprite_printed = true;
        include PVREV_PLUGIN_DIR . 'frontend/templates/review-icons.php';
    }

    /**
     * Print the JS DOM templates (toasts, media modals) once for standalone
     * form pages (product pages get them from review-list.php). Without the
     * notice templates pvrShowError/pvrShowSuccess would silently no-op.
     *
     * @return void
     */
    private static function print_form_dom_templates_once() {
        if ( self::$form_dom_templates_printed ) {
            return;
        }
        if ( ! PVREV_Plugin::can_print_frontend_markup() ) {
            return;
        }

        self::$form_dom_templates_printed = true;
        include PVREV_PLUGIN_DIR . 'frontend/templates/js-dom-templates.php';
    }

    /**
     * Published products for the [pvr_review_form] product picker.
     *
     * Supported attributes (shortcode value → saved default fallback):
     *  - ids:         explicit whitelist, overrides category/limit.
     *  - category_id: only products from this product_cat term.
     *  - exclude:     CSV of product IDs removed from the list.
     *  - sort:        title (default) | newest | rating.
     * The fixed `product` attribute (when set) is always present in the list.
     *
     * @param int   $selected Fixed product ID from the shortcode (0 = none).
     * @param array $atts     Full normalized shortcode attributes.
     * @return WP_Post[]
     */
    private static function get_picker_products( $selected, $atts ) {
        $limit = max( 1, min( 500, absint( $atts['limit'] ) ) );
        $sort  = in_array( (string) $atts['sort'], [ 'title', 'newest', 'rating' ], true ) ? (string) $atts['sort'] : 'title';
        $ids   = pvrev_ids_list( $atts['ids'] );
        $exclude = pvrev_ids_list( $atts['exclude'] );

        $query_args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
        ];

        if ( ! empty( $ids ) ) {
            $query_args['post__in'] = $ids;
            $query_args['orderby']  = 'post__in';
            unset( $query_args['posts_per_page'] );
        } else {
            $category_id = absint( $atts['category_id'] );
            if ( $category_id > 0 && taxonomy_exists( 'product_cat' ) ) {
                $query_args['tax_query'] = [
                    [
                        'taxonomy' => 'product_cat',
                        'field'    => 'term_id',
                        'terms'    => $category_id,
                    ],
                ];
            }

            if ( 'newest' === $sort ) {
                $query_args['orderby'] = 'date';
                $query_args['order']   = 'DESC';
            } elseif ( 'rating' === $sort ) {
                $query_args['meta_key'] = '_wc_average_rating';
                $query_args['orderby']  = 'meta_value_num';
                $query_args['order']    = 'DESC';
            } else {
                $query_args['orderby'] = 'title';
                $query_args['order']   = 'ASC';
            }
        }

        $cache_key = 'picker_products_' . md5( (string) wp_json_encode( $query_args ) );
        $products  = PVREV_Cache::remember(
            $cache_key,
            static function () use ( $query_args ) {
                return get_posts( $query_args );
            },
            10 * MINUTE_IN_SECONDS
        );

        if ( ! empty( $exclude ) ) {
            $products = array_values(
                array_filter(
                    $products,
                    static function ( $product ) use ( $exclude ) {
                        return ! in_array( (int) $product->ID, $exclude, true );
                    }
                )
            );
        }

        // NOTE: no visitor-availability filtering here — this method feeds the
        // shortcode's "are there any products for the picker at all" check as
        // well as the AJAX list. Filtering lives in the AJAX handler, so a
        // visitor who may review nothing gets an empty list instead of the
        // whole form disappearing.
        if ( $selected > 0 ) {
            $found = false;
            foreach ( $products as $product ) {
                if ( (int) $product->ID === $selected ) {
                    $found = true;
                    break;
                }
            }
            if ( ! $found ) {
                $selected_post = get_post( $selected );
                if ( $selected_post && 'product' === $selected_post->post_type ) {
                    array_unshift( $products, $selected_post );
                }
            }
        }

        return $products;
    }

    /**
     * Approved review counts for the picker labels, batched into one query.
     *
     * @param int[] $product_ids Product IDs.
     * @return array<int, int> Product ID → approved review count.
     */
    private static function get_picker_review_counts( $product_ids ) {
        global $wpdb;

        $product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );
        if ( empty( $product_ids ) ) {
            return [];
        }

        $placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
        $params       = $product_ids;
        array_unshift( $params, 'review' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Standard tables, ID list built with placeholders.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT comment_post_ID AS product_id, COUNT(1) AS total
                FROM {$wpdb->comments}
                WHERE comment_type = %s
                AND comment_approved = '1'
                AND comment_post_ID IN ({$placeholders})
                GROUP BY comment_post_ID",
                $params
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $counts = [];
        foreach ( (array) $rows as $row ) {
            $counts[ (int) $row->product_id ] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * Render "Show more" + numbered pagination for the product page reviews list.
     * Mirrors the all-reviews page blocks.
     *
     * @param int  $product_id    Product ID.
     * @param int  $cpage         Current page.
     * @param int  $per_page      Reviews per page.
     * @param int  $total         Total review count.
     * @param bool $has_more      Whether more pages exist.
     * @param bool $show_more_on  Whether the "Show more" toggle is enabled.
     * @param bool $pagination_on Whether the numbered pagination toggle is enabled.
     * @return string
     */
    public static function render_product_reviews_nav( $product_id, $cpage, $per_page, $total, $has_more, $show_more_on, $pagination_on ) {
        $product_id = absint( $product_id );
        $per_page   = max( 1, absint( $per_page ) );
        $cpage      = max( 1, absint( $cpage ) );
        $total      = max( 0, absint( $total ) );
        $total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;
        $out        = '';

        $remaining = max( 0, $total - $cpage * $per_page );
        $next_batch = min( $per_page, $remaining );

        if ( $show_more_on && $has_more ) {
            if ( $remaining < $per_page ) {
                $label = sprintf(
                    /* translators: %d is the number of reviews still hidden */
                    __( 'Show %d more reviews', 'pvr-media-reviews-for-woocommerce' ),
                    $remaining
                );
            } else {
                $label = sprintf(
                    /* translators: 1: number of reviews to load, 2: number of reviews still hidden */
                    __( 'Show %1$d more reviews out of %2$d', 'pvr-media-reviews-for-woocommerce' ),
                    $next_batch,
                    $remaining
                );
            }

            $out .= '<div class="pvr-all-reviews__pagination" id="pvr-product-load-more-wrap">';
            $out .= '<div class="pvr-load-more-block pvr-load-more-btn" id="pvr-product-load-more" role="button" tabindex="0"'
                . ' data-product-id="' . esc_attr( $product_id ) . '"'
                . ' data-page="' . esc_attr( $cpage + 1 ) . '"'
                . ' data-per-page="' . esc_attr( $per_page ) . '"'
                // Nav flags travel with the button so the AJAX response
                // rebuilds the nav with the SAME settings the page rendered
                // (the [pvr_reviews] shortcode may differ from the General tab).
                . ' data-show-more="' . esc_attr( $show_more_on ? 'yes' : 'no' ) . '"'
                . ' data-pagination="' . esc_attr( $pagination_on ? 'yes' : 'no' ) . '">'
                . '<svg class="pvr-load-more-arrow" viewBox="0 0 19 21" aria-hidden="true" focusable="false">'
                . '<path fill-rule="evenodd" clip-rule="evenodd" d="M8.827.118c-.27-.203-.74-.135-.943.134-.202.27-.202.741.135.943l1.14.874a9.134 9.134 0 00-3.363.743c-2.29 1.01-4.11 2.83-5.052 5.187-.943 2.358-.876 4.917.067 7.208a9.106 9.106 0 002.83 3.705c.201.202.336.202.47.202.203 0 .405-.068.54-.27.202-.27.202-.74-.135-.943-1.078-.808-1.886-1.953-2.425-3.166-.876-1.953-.876-4.176-.068-6.197.809-2.021 2.358-3.57 4.312-4.446 1.024-.41 2.086-.664 3.188-.673L8.49 4.766c-.202.269-.202.74.135.943.067.067.202.067.337.067.202 0 .404-.067.539-.27l1.953-2.56c.202-.269.202-.74-.134-.942L8.827.118zm9.364 7.814c-.135-.337-.54-.472-.876-.337-.337.135-.472.539-.337.876.135.269.27.606.337.943.067.202.337.404.606.404h.202c.337-.135.54-.472.472-.809-.135-.404-.27-.74-.404-1.077zm-.607 3.974c0 .539-.134 1.078-.27 1.617-.066.337.136.74.473.808.067.135.134.135.202.135.269 0 .538-.202.673-.472.135-.606.27-1.28.27-1.953a.733.733 0 00-.607-.741.79.79 0 00-.74.606zm-3.166 6.063c.741-.54 1.348-1.213 1.886-2.021.203-.337.607-.405.944-.202.336.202.404.606.202.943a10.516 10.516 0 01-2.223 2.357c-.135.068-.27.135-.405.135-.202 0-.404-.067-.538-.27-.203-.269-.135-.74.134-.942zm-7.342 1.28c-.337-.135-.741.067-.876.471-.135.404.067.741.472.876.943.27 1.886.404 2.829.404a9.45 9.45 0 002.762-.404c.337-.135.539-.472.471-.876-.134-.337-.471-.539-.876-.471a8.263 8.263 0 01-4.782 0z"/>'
                . '</svg>'
                . '<span class="pvr-load-more-label">' . esc_html( $label ) . '</span>'
                . '</div></div>';
        }

        if ( $pagination_on && $total_pages > 1 ) {
            // Numbered links must stay on the CURRENT page: the product
            // permalink on its own product page, the request URL everywhere
            // else ([pvr_reviews] on a landing/short page — linking to the
            // product would navigate away from the block).
            $is_product_page = function_exists( 'is_product' ) && is_product() && get_queried_object_id() === $product_id;
            $base = $is_product_page ? get_permalink( $product_id ) : home_url( add_query_arg( [] ) );

            if ( $base ) {
                $url_for = static function ( $page_num ) use ( $base ) {
                    return 1 === $page_num ? remove_query_arg( 'cpage', $base ) : add_query_arg( 'cpage', $page_num, $base );
                };

                $out .= '<nav class="pvr-pagination" id="pvr-product-pagination" data-current="' . esc_attr( $cpage ) . '" aria-label="' . esc_attr__( 'Reviews pagination', 'pvr-media-reviews-for-woocommerce' ) . '">';

                if ( $cpage > 1 ) {
                    $out .= '<a href="' . esc_url( $url_for( $cpage - 1 ) ) . '">&laquo;</a>';
                }

                for ( $i = 1; $i <= $total_pages; $i++ ) {
                    if ( $i === $cpage ) {
                        $out .= '<span class="current">' . absint( $i ) . '</span>';
                    } else {
                        $out .= '<a href="' . esc_url( $url_for( $i ) ) . '">' . absint( $i ) . '</a>';
                    }
                }

                if ( $cpage < $total_pages ) {
                    $out .= '<a href="' . esc_url( $url_for( $cpage + 1 ) ) . '">&raquo;</a>';
                }

                $out .= '</nav>';
            }
        }

        return $out;
    }

    /**
     * AJAX: append the next batch of product reviews (product page "Show more").
     */
    public static function handle_load_more_product_reviews() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $product_id = absint( $_POST['product_id'] ?? 0 );
        $page       = max( 1, absint( $_POST['page'] ?? 1 ) );
        $per_page   = max( 1, absint( $_POST['per_page'] ?? 10 ) );

        if ( $product_id <= 0 || ! wc_get_product( $product_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Product not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
        }

        $args = [
            'post_id' => $product_id,
            'status'  => 'approve',
            'type'    => 'review',
            'orderby' => 'comment_date',
            'order'   => 'DESC',
        ];
        $all_reviews = get_comments( $args );

        $total = count( $all_reviews );
        $has_more = $page * $per_page < $total;
        $page_reviews = array_slice( $all_reviews, ( $page - 1 ) * $per_page, $per_page );

        // Nav flags sent by the button: rebuild the nav exactly as the page
        // rendered it (shortcode overrides beat the General tab options).
        $show_more_on  = in_array( $_POST['show_more'] ?? '', [ 'yes', 'no' ], true )
            ? 'yes' === $_POST['show_more']
            : 'yes' === (string) get_option( 'pvr_reviews_show_more', 'yes' );
        $pagination_on = in_array( $_POST['pagination'] ?? '', [ 'yes', 'no' ], true )
            ? 'yes' === $_POST['pagination']
            : 'yes' === (string) get_option( 'pvr_reviews_pagination', 'yes' );

        ob_start();
        foreach ( $page_reviews as $review ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $GLOBALS['pvr_is_widget'] = false;
            echo self::render_review_item( $review );
        }
        $html = (string) ob_get_clean();

        wp_send_json_success( [
            'html'      => $html,
            'has_more'  => $has_more,
            'show_more' => self::render_product_reviews_nav(
                $product_id,
                $page,
                $per_page,
                $total,
                $has_more,
                $show_more_on,
                $pagination_on
            ),
        ] );
    }

    public static function handle_vote() {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-votes.php';
        PVREV_Votes::handle();
    }

    public static function handle_add_reply() {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-replies.php';
        PVREV_Replies::add();
    }

    public static function notify_on_review_post( $comment_id, $approved = null, $data = null ) {
        if ( ! self::is_product_review( $comment_id ) ) return;

        // Prevent duplicate notifications if already triggered by finish_uploads or comment_post
        static $notified = [];
        if ( isset( $notified[ $comment_id ] ) ) return;
        $notified[ $comment_id ] = true;

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
        PVREV_Notifications::on_review_submitted( $comment_id, $approved );
    }

    private static function is_product_review( $comment_id ) {
        $comment = get_comment( $comment_id );
        if ( ! $comment ) return false;
        return get_post_type( $comment->comment_post_ID ) === 'product';
    }

    private static function get_filter_scope_product_ids( $category_slug, $manufacturer_slug ) {
        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ];
        $tax_query = [];
        if ( '' !== $category_slug ) {
            $tax_query[] = [
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => $category_slug,
            ];
        }
        if ( '' !== $manufacturer_slug ) {
            $tax_query[] = [
                'taxonomy' => 'product_brand',
                'field'    => 'slug',
                'terms'    => $manufacturer_slug,
            ];
        }
        if ( ! empty( $tax_query ) ) {
            $args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Taxonomy filter for media grid scope.
        }

        $ids = get_posts( $args );
        return array_map( 'absint', (array) $ids );
    }

    public static function handle_load_media_grid() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        wp_send_json_success(
            self::query_media_grid(
                [
                    'product_id'   => absint( $_POST['product_id'] ?? 0 ),
                    'offset'       => absint( $_POST['offset'] ?? 0 ),
                    'per_page'     => absint( $_POST['per_page'] ?? 20 ),
                    'sort'         => sanitize_key( $_POST['sort'] ?? 'date' ),
                    'order'        => sanitize_key( $_POST['order'] ?? 'desc' ),
                    'category'     => sanitize_text_field( wp_unslash( $_POST['category'] ?? '' ) ),
                    'manufacturer' => sanitize_text_field( wp_unslash( $_POST['manufacturer'] ?? '' ) ),
                    'filter_media' => sanitize_key( $_POST['filter_media'] ?? '' ),
                ]
            )
        );
    }

    /**
     * Shared media-grid query: tile HTML + total + has_more.
     *
     * Used by the AJAX handler (grid modal, gallery scroll loads) and by the
     * Pro media gallery block for its server-rendered first batch — keep one
     * implementation so both surfaces always agree on scope, order and tiles.
     *
     * @param array $args {
     *     Query arguments. All optional.
     *
     *     @type int    $product_id   Restrict to one product (0 = all).
     *     @type int    $offset       Row offset (clamped to >= 0).
     *     @type int    $per_page     Batch size (clamped to 1..50, default 20).
     *     @type string $sort         date|rating|helpful (default date).
     *     @type string $order        asc|desc (default desc).
     *     @type string $category     product_cat slug.
     *     @type string $manufacturer product_brand slug.
     *     @type string $filter_media photo|video ('' = both).
     * }
     * @return array{html: string, has_more: bool, total: int}
     */
    public static function query_media_grid( array $args ) {
        $product_id   = absint( $args['product_id'] ?? 0 );
        $offset       = max( 0, absint( $args['offset'] ?? 0 ) );
        $per_page     = max( 1, min( 50, absint( $args['per_page'] ?? 20 ) ?: 20 ) );
        $sort         = sanitize_key( $args['sort'] ?? 'date' );
        $order        = sanitize_key( $args['order'] ?? 'desc' );
        $category     = isset( $args['category'] ) ? sanitize_text_field( (string) $args['category'] ) : '';
        $manufacturer = isset( $args['manufacturer'] ) ? sanitize_text_field( (string) $args['manufacturer'] ) : '';
        $filter_media = sanitize_key( $args['filter_media'] ?? '' );

        global $wpdb;

        $where  = "c.comment_type = 'review' AND c.comment_approved = '1'";
        $params = [];

        if ( $product_id > 0 ) {
            $where   .= " AND c.comment_post_ID = %d";
            $params[] = $product_id;
        } elseif ( '' !== $category || '' !== $manufacturer ) {
            $scope_ids = self::get_filter_scope_product_ids( $category, $manufacturer );
            if ( empty( $scope_ids ) ) {
                return [ 'html' => '', 'has_more' => false, 'total' => 0 ];
            }
            $placeholders = implode( ',', array_fill( 0, count( $scope_ids ), '%d' ) );
            $where       .= " AND c.comment_post_ID IN ({$placeholders})";
            $params       = array_merge( $params, array_map( 'absint', $scope_ids ) );
        }

        // Media type filter (photos / videos) mirrors the reviews page filter_media state.
        if ( in_array( $filter_media, [ 'photo', 'video' ], true ) ) {
            $where   .= " AND m.type = %s";
            $params[] = $filter_media;
        }

        $orderby_map = [
            'date'    => 'c.comment_date_gmt',
            'rating'  => 'CAST(cm.meta_value AS UNSIGNED)',
            'helpful' => '(COALESCE(rm.helpful_yes, 0) - COALESCE(rm.helpful_no, 0))',
        ];
        $orderby_col = $orderby_map[ $sort ] ?? 'c.comment_date_gmt';
        $order_dir   = ( 'asc' === $order ) ? 'ASC' : 'DESC';

        $base_join = "FROM {$wpdb->pvr_media} m
            INNER JOIN {$wpdb->comments} c ON m.comment_id = c.comment_ID
            LEFT JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'rating'
            LEFT JOIN {$wpdb->pvr_review_meta} rm ON rm.comment_id = c.comment_ID";

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb prefix and the ORDER BY column from a whitelist map; every value is passed through $wpdb->prepare().
        $count_sql = "SELECT COUNT(DISTINCT m.id) {$base_join} WHERE {$where}";
        $total     = ! empty( $params )
            ? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
            : (int) $wpdb->get_var( $count_sql );

        $data_sql = "SELECT m.*, c.comment_post_ID AS pvr_product_id {$base_join}
            WHERE {$where}
            ORDER BY {$orderby_col} {$order_dir}, c.comment_date_gmt DESC, c.comment_ID DESC, m.sort_order ASC, m.id ASC
            LIMIT %d OFFSET %d";

        $query_params   = $params;
        $query_params[] = $per_page;
        $query_params[] = $offset;

        $items = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$query_params ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';

        $html = '';
        if ( ! empty( $items ) ) {
            foreach ( $items as $media ) {
                $media = PVREV_Media::prepare_media_item( $media );
                $html .= self::render_media_grid_button( $media, (int) $media->pvr_product_id );
            }
        }

        return [
            'html'     => $html,
            'has_more' => ( $offset + $per_page ) < $total,
            'total'    => $total,
        ];
    }

    /**
     * AJAX: next batch of media-bearing review cards for the details modal.
     * The client sends the comment IDs it already has (anchors); the canonical
     * ordered list is split by them: "forward" returns the reviews after the
     * last anchor, "backward" — the reviews before the first anchor.
     */
    public static function handle_modal_reviews_batch() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $product_id   = absint( $_POST['product_id'] ?? 0 );
        $sort         = sanitize_key( $_POST['sort'] ?? 'date' );
        $order        = sanitize_key( $_POST['order'] ?? 'desc' );
        $category     = sanitize_text_field( wp_unslash( $_POST['category'] ?? '' ) );
        $manufacturer = sanitize_text_field( wp_unslash( $_POST['manufacturer'] ?? '' ) );
        $filter_media = sanitize_key( $_POST['filter_media'] ?? '' );
        $direction    = sanitize_key( $_POST['direction'] ?? 'forward' );
        $count        = max( 1, min( 12, absint( $_POST['count'] ?? 8 ) ) );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Anchor cursor of already-known IDs; pvrev_ids_list() returns absint values.
        $loaded_ids = pvrev_ids_list( wp_unslash( $_POST['loaded_ids'] ?? '' ) );

        global $wpdb;

        $where  = "c.comment_type = 'review' AND c.comment_approved = '1'";
        $params = [];

        if ( $product_id > 0 ) {
            $where   .= " AND c.comment_post_ID = %d";
            $params[] = $product_id;
        } elseif ( '' !== $category || '' !== $manufacturer ) {
            $scope_ids = self::get_filter_scope_product_ids( $category, $manufacturer );
            if ( empty( $scope_ids ) ) {
                wp_send_json_success( [ 'html' => '', 'has_more' => false ] );
                return;
            }
            $placeholders = implode( ',', array_fill( 0, count( $scope_ids ), '%d' ) );
            $where       .= " AND c.comment_post_ID IN ({$placeholders})";
            $params       = array_merge( $params, array_map( 'absint', $scope_ids ) );
        }

        if ( in_array( $filter_media, [ 'photo', 'video' ], true ) ) {
            $where   .= " AND EXISTS (SELECT 1 FROM {$wpdb->pvr_media} mf WHERE mf.comment_id = c.comment_ID AND mf.type = %s)";
            $params[] = $filter_media;
        }

        $orderby_map = [
            'date'    => 'c.comment_date_gmt',
            'rating'  => 'CAST( MAX( cm.meta_value ) AS UNSIGNED )',
            'helpful' => '( COALESCE( MAX( rm.helpful_yes ), 0 ) - COALESCE( MAX( rm.helpful_no ), 0 ) )',
        ];
        $orderby_col = $orderby_map[ $sort ] ?? 'c.comment_date_gmt';
        $order_dir   = ( 'asc' === $order ) ? 'ASC' : 'DESC';

        // Canonical order of all media-bearing review IDs in the current scope.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Table names and ORDER BY column from $wpdb prefix and whitelist map; every value is passed through $wpdb->prepare().
        $id_sql = "SELECT c.comment_ID
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->pvr_media} m ON m.comment_id = c.comment_ID
            LEFT JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'rating'
            LEFT JOIN {$wpdb->pvr_review_meta} rm ON rm.comment_id = c.comment_ID
            WHERE {$where}
            GROUP BY c.comment_ID
            ORDER BY {$orderby_col} {$order_dir}, c.comment_date_gmt DESC, c.comment_ID DESC";

        $ordered_ids = empty( $params )
            ? array_map( 'absint', (array) $wpdb->get_col( $id_sql ) )
            : array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $id_sql, ...$params ) ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        // Split the canonical list by the anchors already known to the modal.
        $positions = [];
        if ( ! empty( $loaded_ids ) ) {
            $id_positions = array_flip( $ordered_ids );
            foreach ( $loaded_ids as $loaded_id ) {
                if ( isset( $id_positions[ $loaded_id ] ) ) {
                    $positions[] = $id_positions[ $loaded_id ];
                }
            }
        }

        if ( 'backward' === $direction ) {
            $first_anchor = ! empty( $positions ) ? min( $positions ) : 0;
            $before       = array_slice( $ordered_ids, 0, $first_anchor );
            $batch_ids    = array_slice( $before, max( 0, count( $before ) - $count ) );
            $has_more     = count( $before ) > count( $batch_ids );
        } else {
            $after_start = ! empty( $positions ) ? max( $positions ) + 1 : 0;
            $after       = array_slice( $ordered_ids, $after_start );
            $batch_ids   = array_slice( $after, 0, $count );
            $has_more    = count( $after ) > count( $batch_ids );
        }

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';

        $html = '';
        foreach ( $batch_ids as $batch_id ) {
            $review = get_comment( $batch_id );
            if ( ! $review || 'review' !== $review->comment_type ) {
                continue;
            }
            $GLOBALS['pvr_is_widget'] = false;
            $html .= self::render_review_item( $review );
        }

        wp_send_json_success( [
            'html'     => $html,
            'has_more' => $has_more,
        ] );
    }

    private static function render_media_grid_button( $media, $product_id ) {
        $comment_id = (int) $media->comment_id;
        $media_id   = (int) $media->id;

        $base_attrs = sprintf(
            'data-comment-id="%d" data-product-id="%d" data-media-id="%d"',
            esc_attr( $comment_id ),
            esc_attr( $product_id ),
            esc_attr( $media_id )
        );

        if ( 'photo' === $media->type ) {
            $thumb_url = ! empty( $media->large_url ) ? $media->large_url : $media->file_url;
            $large_url = ! empty( $media->large_url ) ? $media->large_url : $media->file_url;

            return sprintf(
                '<button type="button" class="pvr-btn pvr-grid-media-item" %s aria-label="%s"><img class="pvr-grid-media-thumb" src="%s" data-large="%s" loading="lazy" decoding="async" /></button>',
                $base_attrs,
                esc_attr__( 'Open review media', 'pvr-media-reviews-for-woocommerce' ),
                esc_url( $thumb_url ),
                esc_url( $large_url )
            );
        }

        $poster    = ! empty( $media->thumbnail_url ) ? $media->thumbnail_url : $media->file_url;
        $lg_poster = ! empty( $media->large_url ) ? $media->large_url : $poster;
        $video_url = $media->file_url;

        return sprintf(
            '<button type="button" class="pvr-btn pvr-grid-media-item" %s aria-label="%s"><video class="pvr-grid-media-thumb" poster="%s" data-large-poster="%s" muted playsinline loop preload="metadata"><source src="%s" /></video><span class="pvr-grid-media-thumb--video"><svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M8 6.5v11l9-5.5-9-5.5z"></path></svg></span></button>',
            $base_attrs,
            esc_attr__( 'Open review media', 'pvr-media-reviews-for-woocommerce' ),
            esc_url( $poster ),
            esc_url( $lg_poster ),
            esc_url( $video_url )
        );
    }

    public static function handle_get_review_html() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $comment_id = absint( $_POST['comment_id'] ?? 0 );
        if ( ! $comment_id ) {
            wp_send_json_error( [ 'message' => __( 'Invalid comment', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
        }

        $review = get_comment( $comment_id );
        if ( ! $review || 'review' !== $review->comment_type ) {
            wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
        }

        // Unpublished reviews are not enumerable content: only moderators
        // (admin live preview) may fetch pending HTML by comment ID.
        if ( '1' !== (string) $review->comment_approved && ! current_user_can( 'moderate_comments' ) ) {
            wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
        }

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
        $media_items = PVREV_Media::get_by_comment( $comment_id );

        $GLOBALS['pvr_is_widget'] = false;
        $html = self::render_review_item( $review );

        wp_send_json_success( [ 'html' => $html ] );
    }
}
