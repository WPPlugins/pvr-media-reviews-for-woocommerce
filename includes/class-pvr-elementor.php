<?php
defined( 'ABSPATH' ) || exit;

/**
 * Elementor integration: registers the PVR reviews widget and its editor
 * category. Works with the free Elementor — third-party widgets are part of
 * its public API and do not require Elementor Pro.
 *
 * The widget class itself lives in includes/elementor/ and is required from
 * bootstrap() only, because it extends \Elementor\Widget_Base.
 */
class PVREV_Elementor {

    /**
     * Whether the widget/category hooks were already registered.
     *
     * @var bool
     */
    private static $bootstrapped = false;

    /**
     * Hook into Elementor once its classes are autoloadable.
     *
     * @return void
     */
    public static function init() {
        if ( class_exists( '\Elementor\Widget_Base' ) ) {
            self::bootstrap();
            return;
        }

        add_action( 'elementor/loaded', [ __CLASS__, 'bootstrap' ] );
    }

    /**
     * Load the widget class and register the Elementor hooks.
     *
     * Safe to call more than once.
     *
     * @return void
     */
    public static function bootstrap() {
        if ( self::$bootstrapped ) {
            return;
        }

        if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
            return;
        }

        self::$bootstrapped = true;

        require_once PVREV_PLUGIN_DIR . 'includes/elementor/class-pvr-elementor-reviews-widget.php';

        add_action( 'elementor/elements/categories_registered', [ __CLASS__, 'register_category' ] );

        // Elementor 3.5+ passes the manager to elementor/widgets/register;
        // older versions fire elementor/widgets/widgets_registered instead.
        $hook = ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.5.0', '<' ) )
            ? 'elementor/widgets/widgets_registered'
            : 'elementor/widgets/register';

        add_action( $hook, [ __CLASS__, 'register_widget' ] );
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
        if ( ! $widgets_manager instanceof \Elementor\Widgets_Manager ) {
            $widgets_manager = \Elementor\Plugin::instance()->widgets_manager;
        }

        $widgets_manager->register( new PVREV_Elementor_Reviews_Widget() );
    }
}
