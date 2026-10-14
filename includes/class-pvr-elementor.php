<?php
defined( 'ABSPATH' ) || exit;

/**
 * Elementor integration: registers the PVR reviews widget and its editor
 * category. Works with the free Elementor — third-party widgets are part of
 * its public API and do not require Elementor Pro.
 *
 * Lifecycle (verified against Elementor 4.3.5 sources and the official
 * developers.elementor.com docs):
 *
 * - `elementor/loaded` is NOT used here. Elementor 4 fires it inside
 *   Plugin::instance() while its own plugin file is being included — before
 *   `plugins_loaded` even starts — so a subscriber attached from PVR's
 *   plugins_loaded bootstrap is always too late. In addition,
 *   \Elementor\Widget_Base is NOT autoloadable at that point (Elementor 4
 *   requires includes/base/widget-base.php explicitly from the widgets
 *   manager constructor at WP `init`). This made the widget silently never
 *   register on Elementor 4 (ticket, v1.2.3).
 * - `elementor/widgets/register` and `elementor/elements/categories_registered`
 *   are fired lazily by Elementor itself (WP `init` or later), are inert when
 *   Elementor is inactive, and always fire from a manager instance whose
 *   constructor has already required \Elementor\Widget_Base — so attaching
 *   them early has no timing window at all. This is the canonical
 *   registration pattern from developers.elementor.com.
 * - The widget file is required inside the registration callback (not at
 *   bootstrap time) for the same reason.
 */
class PVREV_Elementor {

    /**
     * Whether the registration hooks were already attached.
     *
     * @var bool
     */
    private static $bootstrapped = false;

    /**
     * Attach the Elementor registration hooks.
     *
     * Called from PVREV_Plugin::init() on plugins_loaded. Safe to call more
     * than once and safe on sites without Elementor (the hooks never fire).
     *
     * @return void
     */
    public static function init() {
        self::bootstrap();
    }

    /**
     * Attach the registration hooks (idempotent).
     *
     * @return void
     */
    public static function bootstrap() {
        if ( self::$bootstrapped ) {
            return;
        }
        self::$bootstrapped = true;

        // Elementor 3.5+ passes the manager to elementor/widgets/register;
        // older versions fire elementor/widgets/widgets_registered instead.
        $hook = ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.5.0', '<' ) )
            ? 'elementor/widgets/widgets_registered'
            : 'elementor/widgets/register';

        if ( did_action( $hook ) ) {
            // Bootstrap ran after Elementor had already built its widget list
            // (late/custom loading): register directly instead of waiting for
            // an action that has already fired.
            self::register_widget();
        } else {
            add_action( $hook, [ __CLASS__, 'register_widget' ] );
        }

        $category_hook = 'elementor/elements/categories_registered';
        if ( did_action( $category_hook ) ) {
            self::register_category( \Elementor\Plugin::instance()->elements_manager );
        } else {
            add_action( $category_hook, [ __CLASS__, 'register_category' ] );
        }
    }

    /**
     * Register the plugin's widget category in the Elementor panel.
     *
     * @param \Elementor\Elements_Manager $elements_manager Elements manager.
     * @return void
     */
    public static function register_category( $elements_manager ) {
        $elements_manager->add_category(
            'pvr',
            [
                'title' => __( 'PVR Reviews', 'pvr-media-reviews-for-woocommerce' ),
                'icon'  => 'eicon-star',
            ]
        );
    }

    /**
     * Register the reviews widget.
     *
     * @param mixed $widgets_manager Elementor widgets manager (optional on legacy hooks).
     * @return void
     */
    public static function register_widget( $widgets_manager = null ) {
        // The widgets manager fires this hook only after its constructor has
        // required includes/base/widget-base.php, so \Elementor\Widget_Base is
        // loadable here even though Elementor 4 does not autoload it. Bail
        // instead of fatalling when invoked manually without Elementor.
        if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
            return;
        }

        require_once PVREV_PLUGIN_DIR . 'includes/elementor/class-pvr-elementor-reviews-widget.php';

        if ( ! $widgets_manager instanceof \Elementor\Widgets_Manager ) {
            $widgets_manager = \Elementor\Plugin::instance()->widgets_manager;
        }

        $widgets_manager->register( new PVREV_Elementor_Reviews_Widget() );
    }
}
