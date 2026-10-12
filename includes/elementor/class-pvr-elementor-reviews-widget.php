<?php
defined( 'ABSPATH' ) || exit;

/**
 * Elementor widget: the PVR reviews block for one product.
 *
 * Thin wrapper around PVREV_Hooks::render_review_list_shortcode() — the same
 * markup as the product-page replacement (summary, list, form modal, media
 * strip and media modals). Loaded only while Elementor is active.
 */
class PVREV_Elementor_Reviews_Widget extends \Elementor\Widget_Base {

    /**
     * Widget name (Elementor slug, also used in _elementor_data widgetType).
     *
     * @return string
     */
    public function get_name() {
        return 'pvr_reviews';
    }

    /**
     * Widget title in the Elementor panel.
     *
     * @return string
     */
    public function get_title() {
        return __( 'PVR Reviews', 'pvr-media-reviews-for-woocommerce' );
    }

    /**
     * Widget description in the Elementor panel.
     *
     * @return string
     */
    public function get_description() {
        return __( 'Reviews block: rating summary, review list and media gallery for one product.', 'pvr-media-reviews-for-woocommerce' );
    }

    /**
     * Panel icon.
     *
     * @return string
     */
    public function get_icon() {
        return 'eicon-star';
    }

    /**
     * Panel category (registered by PVREV_Elementor::register_category()).
     *
     * @return array<int, string>
     */
    public function get_categories() {
        return [ 'pvr' ];
    }

    /**
     * Editor search keywords.
     *
     * @return array<int, string>
     */
    public function get_keywords() {
        return [ 'pvr', 'reviews', 'woocommerce', 'product', 'photos' ];
    }

    /**
     * Content controls.
     *
     * @return void
     */
    protected function register_controls() {
        $this->start_controls_section(
            'section_content',
            [
                'label' => __( 'Reviews Block', 'pvr-media-reviews-for-woocommerce' ),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'product_source',
            [
                'label'   => __( 'Product', 'pvr-media-reviews-for-woocommerce' ),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'current',
                'options' => [
                    'current' => __( 'Current product', 'pvr-media-reviews-for-woocommerce' ),
                    'manual'  => __( 'Manual product ID', 'pvr-media-reviews-for-woocommerce' ),
                ],
            ]
        );

        $this->add_control(
            'product_id',
            [
                'label'     => __( 'Product ID', 'pvr-media-reviews-for-woocommerce' ),
                'type'      => \Elementor\Controls_Manager::NUMBER,
                'min'       => 1,
                'step'      => 1,
                'default'   => 0,
                'condition' => [ 'product_source' => 'manual' ],
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Front-end / editor-preview render.
     *
     * @return void
     */
    protected function render() {
        $settings = $this->get_settings_for_display();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce global product.
        global $product;

        $product_id = 0;

        if ( isset( $settings['product_source'] ) && 'manual' === $settings['product_source'] ) {
            $product_id = isset( $settings['product_id'] ) ? absint( $settings['product_id'] ) : 0;
        } elseif ( $product instanceof WC_Product ) {
            $product_id = $product->get_id();
        }

        // 0 falls through to the shortcode's own resolution (current product
        // post → ?pvr_product= URL parameter → admin-only hint).
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filterable markup (pvrev_review_list_html), escaping is the overriding party's responsibility.
        echo PVREV_Hooks::render_review_list_shortcode( [ 'product' => $product_id ] );
    }
}
