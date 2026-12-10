<?php
/*
Plugin Name: WPC Buy Now Button for WooCommerce
Plugin URI: https://wpclever.net/
Description: WPC Buy Now Button is the ultimate time-saving plugin that helps customers skip the cart page and get redirected right straight to the checkout step.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-buy-now-button
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 2.2.7
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCBN_VERSION' ) && define( 'WPCBN_VERSION', '2.2.7' );
! defined( 'WPCBN_LITE' ) && define( 'WPCBN_LITE', __FILE__ );
! defined( 'WPCBN_FILE' ) && define( 'WPCBN_FILE', __FILE__ );
! defined( 'WPCBN_URI' ) && define( 'WPCBN_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCBN_DIR' ) && define( 'WPCBN_DIR', plugin_dir_path( __FILE__ ) );
! defined( 'WPCBN_SUPPORT' ) && define( 'WPCBN_SUPPORT', 'https://wpclever.net/support/?utm_source=support&utm_medium=wpcbn&utm_campaign=wporg' );
! defined( 'WPCBN_REVIEWS' ) && define( 'WPCBN_REVIEWS', 'https://wordpress.org/support/plugin/wpc-buy-now-button/reviews/' );
! defined( 'WPCBN_CHANGELOG' ) && define( 'WPCBN_CHANGELOG', 'https://wordpress.org/plugins/wpc-buy-now-button/#developers' );
! defined( 'WPCBN_DISCUSSION' ) && define( 'WPCBN_DISCUSSION', 'https://wordpress.org/support/plugin/wpc-buy-now-button' );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
        'file'    => __FILE__,
        'version' => WPCBN_VERSION,
        'prefix'  => 'wpcbn',
] );

if ( ! function_exists( 'wpcbn_init' ) ) {
    add_action( 'plugins_loaded', 'wpcbn_init', 11 );

    function wpcbn_init() {
        if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
            add_action( 'admin_notices', 'wpcbn_notice_wc' );

            return null;
        }

        if ( ! class_exists( 'WPCleverWpcbn' ) && class_exists( 'WC_Product' ) ) {
            class WPCleverWpcbn {
                protected static $param;
                protected static $settings = [];
                protected static $localization = [];
                protected static $instance = null;

                public static function instance() {
                    if ( is_null( self::$instance ) ) {
                        self::$instance = new self();
                    }

                    return self::$instance;
                }

                function __construct() {
                    self::$settings     = (array) get_option( 'wpcbn_settings', [] );
                    self::$localization = (array) get_option( 'wpcbn_localization', [] );
                    self::$param        = self::get_setting( 'parameter', 'buy-now' );

                    add_action( 'init', [ $this, 'init' ] );
                    add_filter( 'woocommerce_post_class', [ $this, 'product_class' ], 99, 2 );
                    add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
                    add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
                    add_action( 'admin_init', [ $this, 'register_settings' ] );
                    add_filter( 'pre_update_option', [ $this, 'last_saved' ], 10, 2 );
                    add_action( 'admin_menu', [ $this, 'admin_menu' ] );
                    add_filter( 'plugin_action_links', [ $this, 'action_links' ], 10, 2 );
                    add_filter( 'plugin_row_meta', [ $this, 'row_meta' ], 10, 2 );

                    // add button for archive
                    $position_archive = apply_filters( 'wpcbn_button_position_archive', self::get_setting( 'button_position_archive', 'after_add_to_cart' ) );

                    switch ( $position_archive ) {
                        case 'after_title':
                            add_action( 'woocommerce_shop_loop_item_title', [ $this, 'button_archive' ], 11 );
                            break;
                        case 'after_rating':
                            add_action( 'woocommerce_after_shop_loop_item_title', [ $this, 'button_archive' ], 6 );
                            break;
                        case 'after_price':
                            add_action( 'woocommerce_after_shop_loop_item_title', [ $this, 'button_archive' ], 11 );
                            break;
                        case 'before_add_to_cart':
                            add_action( 'woocommerce_after_shop_loop_item', [ $this, 'button_archive' ], 9 );
                            break;
                        case 'after_add_to_cart':
                            add_action( 'woocommerce_after_shop_loop_item', [ $this, 'button_archive' ], 11 );
                            break;
                    }

                    // add a button for single
                    $position_single = apply_filters( 'wpcbn_button_position_single', self::get_setting( 'button_position_single', 'after_add_to_cart' ) );

                    switch ( $position_single ) {
                        case 'before_add_to_cart':
                            add_action( 'woocommerce_after_add_to_cart_quantity', [ $this, 'button_single' ] );
                            break;
                        case 'after_add_to_cart':
                            add_action( 'woocommerce_after_add_to_cart_button', [ $this, 'button_single' ] );
                            break;
                    }

                    // WPC AJAX Add to Cart
                    add_filter( 'wooaa_ignore_form_data', [ $this, 'ignore_form_data' ] );

                    // add to cart (priority 15: after WC_Cart_Session::get_cart_from_session at 10, before WC_Form_Handler::add_to_cart_action at 20)
                    add_action( 'wp_loaded', [ $this, 'handle_buy_now' ], 15 );
                    add_filter( 'woocommerce_add_to_cart_redirect', [ $this, 'add_to_cart_redirect' ], 9999 );

                    // dropdown multiple
                    add_filter( 'wp_dropdown_cats', [ $this, 'dropdown_cats_multiple' ], 10, 2 );

                    // nonce check
                    add_filter( 'wpcbn_disable_nonce_check', function ( $check, $context ) {
                        return apply_filters( 'wpcbn_disable_security_check', $check, $context );
                    }, 10, 2 );
                }

                public static function get_settings() {
                    return apply_filters( 'wpcbn_get_settings', self::$settings );
                }

                public static function get_setting( $name, $default = false ) {
                    if ( ! empty( self::$settings ) && isset( self::$settings[ $name ] ) ) {
                        if ( self::$settings[ $name ] !== '' ) {
                            $setting = self::$settings[ $name ];
                        } else {
                            $setting = $default;
                        }
                    } else {
                        $setting = get_option( 'wpcbn_' . $name, $default );
                    }

                    return apply_filters( 'wpcbn_get_setting', $setting, $name, $default );
                }

                public static function localization( $key = '', $default = '' ) {
                    $str = '';

                    if ( ! empty( $key ) && ! empty( self::$localization[ $key ] ) ) {
                        $str = self::$localization[ $key ];
                    } elseif ( ! empty( $default ) ) {
                        $str = $default;
                    }

                    return apply_filters( 'wpcbn_localization_' . $key, $str );
                }

                function init() {

                    // parameter
                    self::$param = apply_filters( 'wpcbn_parameter', ( ! empty( self::$param ) ? sanitize_title( self::$param ) : 'buy-now' ) );

                    // shortcode
                    add_shortcode( 'wpcbn_btn_archive', [ $this, 'archive_shortcode' ] );
                    add_shortcode( 'wpcbn_btn_single', [ $this, 'single_shortcode' ] );
                }

                function enqueue_scripts() {
                    wp_enqueue_style( 'wpcbn-frontend', WPCBN_URI . 'assets/css/frontend.css', [], WPCBN_VERSION );
                    wp_enqueue_script( 'wpcbn-frontend', WPCBN_URI . 'assets/js/frontend.js', [ 'jquery' ], WPCBN_VERSION, true );
                    wp_localize_script( 'wpcbn-frontend', 'wpcbn_vars', apply_filters( 'wpcbn_vars', [
                                    'nonce'             => wp_create_nonce( 'wpcbn-security' ),
                                    'wc_ajax_url'       => WC_AJAX::get_endpoint( '%%endpoint%%' ),
                                    'woofc'             => self::get_setting( 'redirect', 'checkout' ) === 'woofc',
                                    'instant_checkout'  => self::get_setting( 'redirect', 'checkout' ) === 'instant_checkout',
                                    'perfect_scrollbar' => self::get_setting( 'perfect_scrollbar', 'yes' ) === 'yes',
                                    'wc_checkout_js'    => defined( 'WC_PLUGIN_FILE' ) ? plugins_url( 'assets/js/frontend/checkout.js', WC_PLUGIN_FILE ) : '',
                            ] )
                    );
                }

                function admin_enqueue_scripts() {
                    wp_enqueue_style( 'wpcbn-backend', WPCBN_URI . 'assets/css/backend.css', [ 'woocommerce_admin_styles' ], WPCBN_VERSION );
                    wp_enqueue_script( 'wpcbn-backend', WPCBN_URI . 'assets/js/backend.js', [
                            'jquery',
                            'selectWoo'
                    ], WPCBN_VERSION, true );
                }

                function archive_shortcode( $attrs ) {
                    $output = '';

                    $attrs = shortcode_atts( [
                            'id' => null
                    ], $attrs, 'wpcbn_btn_archive' );

                    if ( ! $attrs['id'] ) {
                        global $product;
                    } else {
                        $product = wc_get_product( $attrs['id'] );
                    }

                    if ( $product && self::is_valid_product( $product, 'archive' ) ) {
                        $attrs['id'] = $product_id = $product->get_id();
                        $btn_text    = apply_filters( 'wpcbn_btn_archive_text', self::localization( 'button_text', esc_html__( 'Buy now', 'wpc-buy-now-button' ) ), $attrs );
                        $btn_class   = apply_filters( 'wpcbn_btn_archive_class', 'wpcbn-btn wpcbn-btn-archive button product_type_simple add_to_cart_button', $attrs );
                        $btn_href    = apply_filters( 'wpcbn_redirect', self::get_setting( 'redirect', 'checkout' ) ) === 'cart' ? wc_get_cart_url() : wc_get_checkout_url();
                        $btn_url     = add_query_arg( self::$param, $product_id, $btn_href );
                        $output      .= sprintf( '<a href="%s" data-quantity="1" class="%s" data-product_id="%s" rel="nofollow">%s</a>', esc_url( $btn_url ), esc_attr( $btn_class ), esc_attr( $product_id ), esc_html( $btn_text ) );
                    }

                    return apply_filters( 'wpcbn_btn_archive', $output, $attrs );
                }

                function single_shortcode( $attrs ) {
                    $output = '';

                    $attrs = shortcode_atts( [
                            'id' => null
                    ], $attrs, 'wpcbn_btn_single' );

                    if ( ! $attrs['id'] ) {
                        global $product;
                    } else {
                        $product = wc_get_product( $attrs['id'] );
                    }

                    if ( $product && self::is_valid_product( $product, 'single' ) ) {
                        $attrs['id'] = $product_id = $product->get_id();
                        $btn_text    = apply_filters( 'wpcbn_btn_single_text', self::localization( 'button_text', esc_html__( 'Buy now', 'wpc-buy-now-button' ) ), $attrs );
                        $btn_class   = apply_filters( 'wpcbn_btn_single_class', 'wpcbn-btn wpcbn-btn-single wpcbn-btn-' . $product->get_type() . ' single_add_to_cart_button button alt', $attrs );
                        $nonce       = wp_create_nonce( 'wpcbn-security' );
                        $output      .= sprintf( '<input type="hidden" name="wpcbn_nonce" value="%s"/>', esc_attr( $nonce ) );
                        $output      .= sprintf( '<button type="submit" name="' . esc_attr( self::$param ) . '" value="%d" class="%s" data-product_id="%s">%s</button>', esc_attr( $product_id ), esc_attr( $btn_class ), esc_attr( $product_id ), esc_html( $btn_text ) );
                    }

                    return apply_filters( 'wpcbn_btn_single', $output, $attrs );
                }

                function is_valid_product( $product, $context = 'archive' ) {
                    // Early return if the product is invalid
                    if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
                        return apply_filters( 'wpcbn_is_valid_product', false, $product, $context );
                    }

                    // Check basic product conditions
                    $is_purchasable = $product->is_purchasable();
                    $is_in_stock    = $product->is_in_stock();

                    // If either condition is false, return early
                    if ( ! $is_purchasable || ! $is_in_stock ) {
                        return apply_filters( 'wpcbn_is_valid_product', false, $product, $context );
                    }

                    // Check categories
                    $selected_cats = self::get_setting( 'cats', [] );

                    if ( ! empty( $selected_cats ) && $selected_cats[0] !== '0' ) {
                        if ( ! has_term( $selected_cats, 'product_cat', $product->get_id() ) ) {
                            return apply_filters( 'wpcbn_is_valid_product', false, $product, $context );
                        }
                    }

                    return apply_filters( 'wpcbn_is_valid_product', true, $product, $context );
                }

                function product_class( $classes, $product ) {
                    if ( ( self::get_setting( 'hide_atc', 'no' ) === 'yes' ) && $product && self::is_valid_product( $product ) ) {
                        $classes[] = 'wpcbn-hide-atc';
                    }

                    return $classes;
                }

                function action_links( $links, $file ) {
                    static $plugin;

                    if ( ! isset( $plugin ) ) {
                        $plugin = plugin_basename( __FILE__ );
                    }

                    if ( $plugin === $file ) {
                        $settings             = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpcbn&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'wpc-buy-now-button' ) . '</a>';
                        $links['wpc-premium'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpcbn&tab=premium' ) ) . '">' . esc_html__( 'Premium Version', 'wpc-buy-now-button' ) . '</a>';
                        array_unshift( $links, $settings );
                    }

                    return (array) $links;
                }

                function row_meta( $links, $file ) {
                    static $plugin;

                    if ( ! isset( $plugin ) ) {
                        $plugin = plugin_basename( __FILE__ );
                    }

                    if ( $plugin === $file ) {
                        $row_meta = [
                                'support' => '<a href="' . esc_url( WPCBN_DISCUSSION ) . '" target="_blank">' . esc_html__( 'Community support', 'wpc-buy-now-button' ) . '</a>',
                        ];

                        return array_merge( $links, $row_meta );
                    }

                    return (array) $links;
                }

                function register_settings() {
                    // settings
                    register_setting( 'wpcbn_settings', 'wpcbn_settings', [
                            'type'              => 'array',
                            'sanitize_callback' => [ $this, 'sanitize_array' ],
                    ] );

                    // localization
                    register_setting( 'wpcbn_localization', 'wpcbn_localization', [
                            'type'              => 'array',
                            'sanitize_callback' => [ $this, 'sanitize_array' ],
                    ] );
                }

                function last_saved( $value, $option ) {
                    if ( $option == 'wpcbn_settings' || $option == 'wpcbn_localization' ) {
                        $value['_last_saved']    = current_time( 'timestamp' );
                        $value['_last_saved_by'] = get_current_user_id();
                    }

                    return $value;
                }

                function admin_menu() {
                    add_submenu_page( 'wpclever', esc_html__( 'WPC Buy Now Button', 'wpc-buy-now-button' ), esc_html__( 'Buy Now Button', 'wpc-buy-now-button' ), 'manage_options', 'wpclever-wpcbn', [
                            $this,
                            'admin_menu_content'
                    ] );
                }

                function admin_menu_content() {
                    $active_tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? 'settings' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    $title_badge = esc_html__( 'Settings', 'wpc-buy-now-button' );

                    if ( $active_tab === 'localization' ) {
                        $title_badge = esc_html__( 'Localization', 'wpc-buy-now-button' );
                    } elseif ( $active_tab === 'premium' ) {
                        $title_badge = esc_html__( 'Premium', 'wpc-buy-now-button' );
                    }
                    ?>
                    <div class="wrap wpcbn-settings-wrap">
                        <div class="wpcbn-settings-header">
                            <div class="wpcbn-settings-header-inner">
                                <div class="wpcbn-header-left">
                                    <div class="wpcbn-logo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                                             stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                                            <line x1="3" y1="6" x2="21" y2="6"/>
                                            <path d="M16 10a4 4 0 0 1-8 0"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <h1>
                                            <?php echo esc_html__( 'WPC Buy Now Button', 'wpc-buy-now-button' ) . ' ' . esc_html( WPCBN_VERSION ); ?>
                                            <?php if ( defined( 'WPCBN_PREMIUM' ) ) : ?>
                                                <span class="premium"><?php esc_html_e( 'Premium', 'wpc-buy-now-button' ); ?></span>
                                            <?php endif; ?>
                                        </h1>
                                        <p class="wpcbn-tagline">
                                            <?php esc_html_e( 'Help customers skip the cart page and go straight to the checkout step.', 'wpc-buy-now-button' ); ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="wpcbn-settings-status-badge">
                                    <?php echo esc_html( $title_badge ); ?>
                                </div>
                            </div>
                        </div>

                        <div class="wpcbn-admin-nav">
                            <div class="wpcbn-nav-container">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcbn&tab=settings' ) ); ?>"
                                   class="wpcbn-nav-item <?php echo $active_tab === 'settings' ? 'active' : ''; ?>">
                                    <?php esc_html_e( 'Settings', 'wpc-buy-now-button' ); ?>
                                </a>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcbn&tab=localization' ) ); ?>"
                                   class="wpcbn-nav-item <?php echo $active_tab === 'localization' ? 'active' : ''; ?>">
                                    <?php esc_html_e( 'Localization', 'wpc-buy-now-button' ); ?>
                                </a>
                                <?php if ( ! defined( 'WPCBN_PREMIUM' ) ) : ?>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcbn&tab=premium' ) ); ?>"
                                       class="wpcbn-nav-item wpc-premium <?php echo $active_tab === 'premium' ? 'active' : ''; ?>">
                                        <?php esc_html_e( 'Premium Version', 'wpc-buy-now-button' ); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ( defined( 'WPCBN_PREMIUM' ) ) : ?>
                                    <a href="<?php echo esc_url( WPCBN_SUPPORT ); ?>" class="wpcbn-nav-item"
                                       target="_blank">
                                        <?php esc_html_e( 'Support', 'wpc-buy-now-button' ); ?>
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-kit' ) ); ?>"
                                   class="wpcbn-nav-item">
                                    <?php esc_html_e( 'Essential Kit', 'wpc-buy-now-button' ); ?>
                                </a>
                            </div>
                        </div>

                        <?php if ( isset( $_GET['settings-updated'] ) && sanitize_key( wp_unslash( $_GET['settings-updated'] ?? '' ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                            <div class="notice notice-success is-dismissible">
                                <p><?php esc_html_e( 'Settings updated.', 'wpc-buy-now-button' ); ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="wpcbn-settings-page-content">
                            <?php if ( $active_tab === 'settings' ) { ?>
                                <form method="post" action="options.php">
                                    <?php settings_fields( 'wpcbn_settings' ); ?>
                                    <div class="wpcbn-card">
                                        <h2 class="wpcbn-card-title"><?php esc_html_e( 'General', 'wpc-buy-now-button' ); ?></h2>
                                        <p class="wpcbn-card-desc"><?php esc_html_e( 'General settings.', 'wpc-buy-now-button' ); ?></p>
                                        <table class="wpcbn-form-table">
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Button position on archive', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $position_archive = apply_filters( 'wpcbn_button_position_archive', 'default' ); ?>
                                                    <label>
                                                        <select name="wpcbn_settings[button_position_archive]" <?php echo esc_attr( $position_archive !== 'default' ? 'disabled' : '' ); ?>>
                                                            <?php if ( $position_archive === 'default' ) {
                                                                $position_archive = self::get_setting( 'button_position_archive', 'after_add_to_cart' );
                                                            } ?>
                                                            <option value="after_title" <?php selected( $position_archive, 'after_title' ); ?>><?php esc_html_e( 'After title', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="after_rating" <?php selected( $position_archive, 'after_rating' ); ?>><?php esc_html_e( 'After rating', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="after_price" <?php selected( $position_archive, 'after_price' ); ?>><?php esc_html_e( 'After price', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="before_add_to_cart" <?php selected( $position_archive, 'before_add_to_cart' ); ?>><?php esc_html_e( 'Before add to cart button', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="after_add_to_cart" <?php selected( $position_archive, 'after_add_to_cart' ); ?>><?php esc_html_e( 'After add to cart button', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="0" <?php selected( $position_archive, '0' ); ?>><?php esc_html_e( 'None (hide it)', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                    <span class="description"><?php printf( /* translators: shortcode */ esc_html__( 'You also can use the shortcode %s', 'wpc-buy-now-button' ), '<code>[wpcbn_btn_archive]</code>' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Button position on single', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $position_single = apply_filters( 'wpcbn_button_position_single', 'default' ); ?>
                                                    <label>
                                                        <select name="wpcbn_settings[button_position_single]" <?php echo esc_attr( $position_single !== 'default' ? 'disabled' : '' ); ?>>
                                                            <?php if ( $position_single === 'default' ) {
                                                                $position_single = self::get_setting( 'button_position_single', 'after_add_to_cart' );
                                                            } ?>
                                                            <option value="before_add_to_cart" <?php selected( $position_single, 'before_add_to_cart' ); ?>><?php esc_html_e( 'Before add to cart button', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="after_add_to_cart" <?php selected( $position_single, 'after_add_to_cart' ); ?>><?php esc_html_e( 'After add to cart button', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="0" <?php selected( $position_single, '0' ); ?>><?php esc_html_e( 'None (hide it)', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                    <span class="description"><?php printf( /* translators: shortcode */ esc_html__( 'You also can use the shortcode %s', 'wpc-buy-now-button' ), '<code>[wpcbn_btn_single]</code>' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th><?php esc_html_e( 'Parameter', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <label>
                                                        <input type="text" name="wpcbn_settings[parameter]"
                                                               placeholder="buy-now"
                                                               value="<?php echo esc_attr( self::get_setting( 'parameter' ) ); ?>"/>
                                                    </label>
                                                    <span class="description"><?php printf( /* translators: parameter */ esc_html__( 'Parameter for the Buy Now button or link. Default %s', 'wpc-buy-now-button' ), '<code>buy-now</code>' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th><?php esc_html_e( 'Categories', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php
                                                    $selected_cats = self::get_setting( 'cats' );

                                                    if ( empty( $selected_cats ) ) {
                                                        $selected_cats = [ 0 ];
                                                    }

                                                    wc_product_dropdown_categories(
                                                            [
                                                                    'name'             => 'wpcbn_settings[cats]',
                                                                    'id'               => 'wpcbn_settings_cats',
                                                                    'hide_empty'       => 0,
                                                                    'value_field'      => 'id',
                                                                    'multiple'         => true,
                                                                    'show_option_all'  => esc_html__( 'All categories', 'wpc-buy-now-button' ),
                                                                    'show_option_none' => '',
                                                                    'selected'         => implode( ',', $selected_cats )
                                                            ] );
                                                    ?>
                                                    <span class="description"><?php esc_html_e( 'Only show the Buy Now button for products in selected categories.', 'wpc-buy-now-button' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Hide add-to-cart button', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $hide_atc = self::get_setting( 'hide_atc', 'no' ); ?>
                                                    <label> <select name="wpcbn_settings[hide_atc]">
                                                            <option value="yes" <?php selected( $hide_atc, 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="no" <?php selected( $hide_atc, 'no' ); ?>><?php esc_html_e( 'No', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                    <span class="description"><?php esc_html_e( 'Hide the default add-to-cart button on products that already has Buy Now button.', 'wpc-buy-now-button' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Reset cart', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $reset_cart = self::get_setting( 'reset_cart', 'no' ); ?>
                                                    <label> <select name="wpcbn_settings[reset_cart]">
                                                            <option value="yes" <?php selected( $reset_cart, 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="no" <?php selected( $reset_cart, 'no' ); ?>><?php esc_html_e( 'No', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                    <span class="description"><?php esc_html_e( 'Reset the cart before doing buy now.', 'wpc-buy-now-button' ); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Action', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $redirect = self::get_setting( 'redirect', 'checkout' ); ?>
                                                    <label>
                                                        <select name="wpcbn_settings[redirect]" class="wpcbn_redirect">
                                                            <option value="checkout" <?php selected( $redirect, 'checkout' ); ?>><?php esc_html_e( 'Redirect to Checkout page', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="cart" <?php selected( $redirect, 'cart' ); ?>><?php esc_html_e( 'Redirect to Cart page', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="custom" <?php selected( $redirect, 'custom' ); ?>><?php esc_html_e( 'Redirect to Custom page', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="instant_checkout" <?php selected( $redirect, 'instant_checkout' ); ?>
                                                                    disabled><?php esc_html_e( 'Open Instant Checkout popup (Premium)', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="woofc" <?php selected( $redirect, 'woofc' ); ?>
                                                                    disabled><?php esc_html_e( 'Open WPC Fly Cart popup (Premium)', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label> <label>
                                                        <input name="wpcbn_settings[redirect_custom]" type="url"
                                                               class="large-text wpcbn_hide_if_redirect wpcbn_show_if_redirect_custom"
                                                               value="<?php echo esc_url( self::get_setting( 'redirect_custom' ) ); ?>"
                                                               placeholder="https://"/>
                                                    </label>
                                                    <span class="description"><?php esc_html_e( 'Choose action after doing buy now.', 'wpc-buy-now-button' ); ?></span>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="wpcbn-card wpcbn_hide_if_redirect wpcbn_show_if_redirect_instant_checkout">
                                        <h2 class="wpcbn-card-title">
                                            <?php esc_html_e( 'Instant Checkout', 'wpc-buy-now-button' ); ?>
                                            <?php if ( ! defined( 'WPCBN_PREMIUM' ) ) : ?>
                                                <span class="wpcbn-badge-pro"><?php esc_html_e( 'Premium', 'wpc-buy-now-button' ); ?></span>
                                            <?php endif; ?>
                                        </h2>
                                        <p class="wpcbn-card-desc"><?php esc_html_e( 'Settings for the Instant Checkout popup.', 'wpc-buy-now-button' ); ?></p>
                                        <?php if ( ! defined( 'WPCBN_PREMIUM' ) ) : ?>
                                            <div class="wpcbn-card-notice wpcbn-card-notice--premium">
                                                <div class="wpcbn-card-notice-icon">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                                                </div>
                                                <div class="wpcbn-card-notice-content">
                                                    <?php
                                                    echo wp_kses_post( sprintf(
                                                            /* translators: %s: Link to premium version */
                                                            esc_html__( 'This feature is only available on the %s.', 'wpc-buy-now-button' ),
                                                            '<a href="' . esc_url( 'https://wpclever.net/downloads/wpc-buy-now-button/?utm_source=pro&utm_medium=wpcbn&utm_campaign=wporg' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Premium Version', 'wpc-buy-now-button' ) . '</a>'
                                                    ) );
                                                    ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <table class="wpcbn-form-table">
                                            <tr>
                                                <th><?php esc_html_e( 'Position', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $instant_checkout_position = self::get_setting( 'instant_checkout_position', 'right' ); ?>
                                                    <label> <select name="wpcbn_settings[instant_checkout_position]">
                                                            <option value="right" <?php selected( $instant_checkout_position, 'right' ); ?>><?php esc_html_e( 'Right', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="left" <?php selected( $instant_checkout_position, 'left' ); ?>><?php esc_html_e( 'Left', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="top" <?php selected( $instant_checkout_position, 'top' ); ?>><?php esc_html_e( 'Top', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="bottom" <?php selected( $instant_checkout_position, 'bottom' ); ?>><?php esc_html_e( 'Bottom', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="center" <?php selected( $instant_checkout_position, 'center' ); ?>><?php esc_html_e( 'Center', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><?php esc_html_e( 'Use perfect-scrollbar', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <?php $perfect_scrollbar = self::get_setting( 'perfect_scrollbar', 'yes' ); ?>
                                                    <label> <select name="wpcbn_settings[perfect_scrollbar]">
                                                            <option value="yes" <?php selected( $perfect_scrollbar, 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-buy-now-button' ); ?></option>
                                                            <option value="no" <?php selected( $perfect_scrollbar, 'no' ); ?>><?php esc_html_e( 'No', 'wpc-buy-now-button' ); ?></option>
                                                        </select> </label>
                                                    <span class="description"><?php printf( /* translators: link */ esc_html__( 'Read more about %s', 'wpc-buy-now-button' ), '<a href="https://github.com/mdbootstrap/perfect-scrollbar" target="_blank">perfect-scrollbar</a>' ); ?>.</span>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="wpcbn-submit-row">
                                        <?php
                                        submit_button( esc_html__( 'Save Changes', 'wpc-buy-now-button' ), 'primary', 'submit', false );

                                        if ( function_exists( 'wpc_last_saved' ) ) {
                                            wpc_last_saved( self::get_settings() );
                                        }
                                        ?>
                                        <a class="wpclever_export wpcbn-export-btn"
                                           data-key="wpcbn_settings"
                                           data-name="settings"
                                           href="#"><span
                                                    class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Import / Export', 'wpc-buy-now-button' ); ?>
                                        </a>
                                    </div>
                                </form>
                            <?php } elseif ( $active_tab === 'localization' ) { ?>
                                <form method="post" action="options.php">
                                    <?php settings_fields( 'wpcbn_localization' ); ?>
                                    <div class="wpcbn-card wpcbn-card-localization">
                                        <h2 class="wpcbn-card-title"><?php esc_html_e( 'Localization', 'wpc-buy-now-button' ); ?></h2>
                                        <p class="wpcbn-card-desc"><?php esc_html_e( 'Leave blank to use the default text and its equivalent translation in multiple languages.', 'wpc-buy-now-button' ); ?></p>
                                        <table class="wpcbn-form-table">
                                            <tr>
                                                <th><?php esc_html_e( 'Button text', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <label>
                                                        <input type="text" class="regular-text"
                                                               name="wpcbn_localization[button_text]"
                                                               value="<?php echo esc_attr( self::localization( 'button_text' ) ); ?>"
                                                               placeholder="<?php esc_attr_e( 'Buy now', 'wpc-buy-now-button' ); ?>"/>
                                                    </label>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="wpcbn-card wpcbn-card-localization">
                                        <h2 class="wpcbn-card-title"><?php esc_html_e( 'Instant Checkout', 'wpc-buy-now-button' ); ?></h2>
                                        <p class="wpcbn-card-desc"><?php esc_html_e( 'Leave blank to use the default text and its equivalent translation in multiple languages.', 'wpc-buy-now-button' ); ?></p>
                                        <table class="wpcbn-form-table">
                                            <tr>
                                                <th><?php esc_html_e( 'Heading', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <label>
                                                        <input type="text" class="regular-text"
                                                               name="wpcbn_localization[instant_checkout_heading]"
                                                               value="<?php echo esc_attr( self::localization( 'instant_checkout_heading' ) ); ?>"
                                                               placeholder="<?php esc_attr_e( 'Checkout', 'wpc-buy-now-button' ); ?>"/>
                                                    </label>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th><?php esc_html_e( 'Close', 'wpc-buy-now-button' ); ?></th>
                                                <td>
                                                    <label>
                                                        <input type="text" class="regular-text"
                                                               name="wpcbn_localization[instant_checkout_close]"
                                                               value="<?php echo esc_attr( self::localization( 'instant_checkout_close' ) ); ?>"
                                                               placeholder="<?php esc_attr_e( 'Close', 'wpc-buy-now-button' ); ?>"/>
                                                    </label>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="wpcbn-submit-row">
                                        <?php
                                        submit_button( esc_html__( 'Save Changes', 'wpc-buy-now-button' ), 'primary', 'submit', false );

                                        if ( function_exists( 'wpc_last_saved' ) ) {
                                            wpc_last_saved( get_option( 'wpcbn_localization', [] ) );
                                        }
                                        ?>
                                        <a class="wpclever_export wpcbn-export-btn"
                                           data-key="wpcbn_localization"
                                           data-name="settings"
                                           href="#"><span
                                                    class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Import / Export', 'wpc-buy-now-button' ); ?>
                                        </a>
                                    </div>
                                </form>
                            <?php } elseif ( $active_tab === 'premium' ) { ?>
                                <div class="wpcbn-card">
                                    <h2 class="wpcbn-card-title"><?php esc_html_e( 'Premium Version', 'wpc-buy-now-button' ); ?></h2>
                                    <p class="wpcbn-card-desc">
                                        <?php esc_html_e( 'Get the Premium Version just $29!', 'wpc-buy-now-button' ); ?>
                                        <a href="https://wpclever.net/downloads/wpc-buy-now-button/?utm_source=pro&utm_medium=wpcbn&utm_campaign=wporg"
                                           target="_blank">https://wpclever.net/downloads/wpc-buy-now-button/</a>
                                    </p>
                                    <p>
                                        <strong><?php esc_html_e( 'Extra features for Premium Version:', 'wpc-buy-now-button' ); ?></strong>
                                    </p>
                                    <ul class="wpcbn-premium-features">
                                        <li>- <?php esc_html_e( 'Enable open Instant Checkout popup.', 'wpc-buy-now-button' ); ?></li>
                                        <li>- <?php esc_html_e( 'Enable open WPC Fly Cart popup.', 'wpc-buy-now-button' ); ?></li>
                                        <li>- <?php esc_html_e( 'Get lifetime update & premium support.', 'wpc-buy-now-button' ); ?></li>
                                    </ul>
                                </div>
                            <?php } ?>
                        </div><!-- /.wpcbn-settings-page-content -->
                    </div><!-- /.wpcbn-settings-wrap -->
                    <?php
                }

                function button_archive() {
                    echo do_shortcode( '[wpcbn_btn_archive]' );
                }

                function button_single() {
                    echo do_shortcode( '[wpcbn_btn_single]' );
                }

                /**
                 * Validate and normalize a submitted quantity according to WooCommerce stock amount rules.
                 * Returns 0 when the value is non-numeric, non-finite, non-positive, or fractional in integer mode.
                 *
                 * @param mixed $raw Raw quantity value.
                 *
                 * @return int|float
                 */
                private function parse_quantity( $raw ) {
                    if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
                        return 0;
                    }

                    $raw_str = trim( (string) $raw );

                    if ( ! is_numeric( $raw_str ) || ! is_finite( (float) $raw_str ) ) {
                        return 0;
                    }

                    $raw_float = (float) $raw_str;

                    if ( $raw_float <= 0 ) {
                        return 0;
                    }

                    $clean = wc_stock_amount( $raw_float );

                    if ( ! is_numeric( $clean ) || ! is_finite( (float) $clean ) || (float) $clean <= 0 || (float) $clean !== $raw_float ) {
                        return 0;
                    }

                    return $clean;
                }

                /**
                 * Read and sanitize variation attributes posted in $_REQUEST against those defined by the variable product.
                 *
                 * @param WC_Product $product Parent variable product.
                 *
                 * @return array
                 */
                private function get_posted_variation_attributes( $product ) {
                    $result = [];

                    if ( ! $product || ! $product->is_type( 'variable' ) ) {
                        return $result;
                    }

                    foreach ( $product->get_attributes() as $attribute ) {
                        if ( ! $attribute->get_variation() ) {
                            continue;
                        }

                        $name = $attribute->get_name();
                        $key  = 'attribute_' . sanitize_title( $name );

                        if ( ! isset( $_REQUEST[ $key ] ) || ! is_scalar( $_REQUEST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                            continue;
                        }

                        if ( $attribute->is_taxonomy() ) {
                            $needle = sanitize_title( wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                            if ( '' === $needle ) {
                                $result[ $key ] = '';
                                continue;
                            }

                            $allowed = wc_get_product_terms( $product->get_id(), $name, [ 'fields' => 'slugs' ] );

                            foreach ( (array) $allowed as $slug ) {
                                if ( $slug === $needle || rawurldecode( $slug ) === rawurldecode( $needle ) ) {
                                    $result[ $key ] = $slug;
                                    break;
                                }
                            }
                        } else {
                            $value = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                            if ( '' === $value ) {
                                $result[ $key ] = '';
                                continue;
                            }

                            foreach ( $attribute->get_options() as $option ) {
                                if ( is_scalar( $option ) && ( (string) $option === $value || trim( (string) $option ) === $value ) ) {
                                    $result[ $key ] = sanitize_text_field( (string) $option );
                                    break;
                                }
                            }
                        }
                    }

                    return $result;
                }

                /**
                 * Clear add-to-cart parameters from the request so WC_Form_Handler does not re-process a handled Buy Now request.
                 */
                private function clear_add_to_cart_request() {
                    unset( $_REQUEST['add-to-cart'], $_POST['add-to-cart'], $_GET['add-to-cart'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
                }

                /**
                 * Restore cart state when reset_cart was enabled but adding the new product failed.
                 *
                 * @param WC_Cart $cart                   Cart instance.
                 * @param array   $saved_cart_contents    Previous cart contents.
                 * @param array   $saved_applied_coupons  Previous applied coupons.
                 * @param array   $saved_removed_contents Previous removed cart contents.
                 */
                private function restore_cart_snapshot( $cart, $saved_cart_contents, $saved_applied_coupons, $saved_removed_contents ) {
                    $cart->set_cart_contents( $saved_cart_contents );
                    $cart->set_applied_coupons( $saved_applied_coupons );
                    $cart->set_removed_cart_contents( $saved_removed_contents );
                    $cart->calculate_totals();
                }

                /**
                 * Handle a failed Buy Now attempt without redirecting to Cart or Checkout.
                 *
                 * @param int  $product_id Target product ID.
                 * @param bool $is_post    Whether the request is a POST form submission.
                 *
                 * @return bool
                 */
                private function handle_buy_now_failure( $product_id, $is_post ) {
                    $this->clear_add_to_cart_request();

                    if ( ! $is_post && $product_id ) {
                        $permalink = get_permalink( $product_id );

                        if ( $permalink ) {
                            $redirect = apply_filters( 'woocommerce_cart_redirect_after_error', $permalink, $product_id );

                            if ( $redirect ) {
                                if ( WC()->session && ! WC()->session->has_session() ) {
                                    WC()->session->set_customer_session_cookie( true );
                                }

                                wp_safe_redirect( $redirect );
                                exit;
                            }
                        }
                    }

                    return false;
                }

                function handle_buy_now() {
                    // Early return if the required parameter is missing
                    if ( ! isset( $_REQUEST[ self::$param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        return false;
                    }

                    $is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );

                    // Verify nonce only for POST requests (single product form) to avoid cache issues with GET links
                    if ( $is_post ) {
                        if ( apply_filters( 'wpcbn_disable_nonce_check', false, 'handle_buy_now' ) === false ) {
                            if ( ! isset( $_POST['wpcbn_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wpcbn_nonce'] ) ), 'wpcbn-security' ) ) {
                                $this->clear_add_to_cart_request();

                                return false;
                            }
                        }
                    }

                    // Sanitize and validate input parameters
                    $product_id = absint( wp_unslash( $_REQUEST[ self::$param ] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    if ( ! $product_id ) {
                        $this->clear_add_to_cart_request();

                        return null;
                    }

                    $product = wc_get_product( $product_id );
                    if ( ! $product || 'publish' !== get_post_status( $product_id ) ) {
                        return $this->handle_buy_now_failure( $product_id, $is_post );
                    }

                    // Extract and validate quantity against WooCommerce stock amount rules
                    if ( isset( $_REQUEST['quantity'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        if ( is_scalar( $_REQUEST['quantity'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                            $raw_quantity = sanitize_text_field( wp_unslash( $_REQUEST['quantity'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                            $quantity     = '' !== $raw_quantity ? $this->parse_quantity( $raw_quantity ) : wc_stock_amount( 1 );
                        } else {
                            $quantity = 0;
                        }
                    } else {
                        $quantity = wc_stock_amount( 1 );
                    }

                    if ( $quantity <= 0 ) {
                        return $this->handle_buy_now_failure( $product_id, $is_post );
                    }

                    $variation_id = absint( wp_unslash( $_REQUEST['variation_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                    if ( $product->is_type( 'variation' ) ) {
                        $variation_id = $product_id;
                        $product_id   = $product->get_parent_id();
                        $attr_parent  = wc_get_product( $product_id );
                    } else {
                        $attr_parent = $product;
                    }

                    $variation = [];

                    if ( $attr_parent && $attr_parent->is_type( 'variable' ) ) {
                        $variation = $this->get_posted_variation_attributes( $attr_parent );

                        if ( empty( $variation ) && $product->is_type( 'variation' ) ) {
                            $variation = $product->get_variation_attributes();
                        }
                    } else {
                        $variation_id = 0;
                    }

                    // Ensure cart is initialized and loaded from session before validating or modifying items
                    $cart = WC()->cart;
                    if ( ! $cart ) {
                        return $this->handle_buy_now_failure( $product_id, $is_post );
                    }

                    $cart->get_cart();

                    $reset_cart             = self::get_setting( 'reset_cart', 'no' ) === 'yes';
                    $saved_cart_contents    = [];
                    $saved_applied_coupons  = [];
                    $saved_removed_contents = [];

                    if ( $reset_cart ) {
                        $saved_cart_contents    = $cart->get_cart_contents();
                        $saved_applied_coupons  = $cart->get_applied_coupons();
                        $saved_removed_contents = $cart->get_removed_cart_contents();
                        $cart->empty_cart();
                    }

                    $error_count_before = wc_notice_count( 'error' );
                    $passed_validation  = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation );

                    if ( ! $passed_validation ) {
                        if ( $reset_cart && ! empty( $saved_cart_contents ) ) {
                            $this->restore_cart_snapshot( $cart, $saved_cart_contents, $saved_applied_coupons, $saved_removed_contents );
                        }

                        return $this->handle_buy_now_failure( $product_id, $is_post );
                    }

                    // Add product to the cart
                    $added = $cart->add_to_cart(
                            $product_id,
                            $quantity,
                            $variation_id ?: 0,
                            $variation_id ? $variation : []
                    );

                    if ( false === $added || wc_notice_count( 'error' ) > $error_count_before ) {
                        if ( $reset_cart ) {
                            $cart->empty_cart();

                            if ( ! empty( $saved_cart_contents ) ) {
                                $this->restore_cart_snapshot( $cart, $saved_cart_contents, $saved_applied_coupons, $saved_removed_contents );
                            }
                        }

                        return $this->handle_buy_now_failure( $product_id, $is_post );
                    }

                    // Determine redirect URL
                    $redirect = $this->get_redirect_url();

                    wp_safe_redirect( $redirect );
                    exit;
                }

                /**
                 * Helper method to determine redirect URL
                 * @return string
                 */
                private function get_redirect_url() {
                    $redirect_type = apply_filters(
                            'wpcbn_redirect',
                            self::get_setting( 'redirect', 'checkout' )
                    );

                    switch ( $redirect_type ) {
                        case 'checkout':
                            $redirect = wc_get_checkout_url();
                            break;
                        case 'cart':
                            $redirect = wc_get_cart_url();
                            break;
                        default:
                            $redirect = self::get_setting( 'redirect_custom', '/' );
                    }

                    $redirect = esc_url( apply_filters( 'wpcbn_redirect_url', $redirect ) );

                    return empty( $redirect ) ? '/' : $redirect;
                }

                function ignore_form_data( $form_data ) {
                    $form_data[] = self::$param;

                    return $form_data;
                }

                function add_to_cart_redirect( $url ) {
                    if ( empty( $_REQUEST[ self::$param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        return $url;
                    }

                    return $this->get_redirect_url();
                }

                function dropdown_cats_multiple( $output, $r ) {
                    if ( isset( $r['multiple'] ) && $r['multiple'] ) {
                        $output = preg_replace( '/^<select/i', '<select multiple', $output );
                        $output = str_replace( "name='{$r['name']}'", "name='{$r['name']}[]'", $output );

                        foreach ( array_map( 'trim', explode( ",", $r['selected'] ) ) as $value ) {
                            $output = str_replace( "value=\"{$value}\"", "value=\"{$value}\" selected", $output );
                        }
                    }

                    return $output;
                }

                function sanitize_array( $arr ) {
                    foreach ( (array) $arr as $k => $v ) {
                        if ( is_array( $v ) ) {
                            $arr[ $k ] = self::sanitize_array( $v );
                        } else {
                            $arr[ $k ] = sanitize_post_field( 'post_content', $v, 0, 'db' );
                        }
                    }

                    return $arr;
                }
            }

            return WPCleverWpcbn::instance();
        }

        return null;
    }
}

if ( ! function_exists( 'wpcbn_notice_wc' ) ) {
    function wpcbn_notice_wc() {
        ?>
        <div class="error">
            <p><strong>WPC Buy Now Button</strong> requires WooCommerce version 3.0 or greater.</p>
        </div>
        <?php
    }
}
