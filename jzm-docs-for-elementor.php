<?php
/**
 * Plugin Name: JZM Docs for Elementor
 * Description: Document list widget for Elementor with a file-type icon set, uploads file manager, /docs/ short links, and automatic PDF digital signature parsing.
 * Version: 3.2.1
 * Author: Janzimi
 * Author URI: https://github.com/janzimi
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: elementor
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: jzm-docs-for-elementor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'JZMDOCS_VERSION', '3.2.1' );
define( 'JZMDOCS_PATH', plugin_dir_path( __FILE__ ) );
define( 'JZMDOCS_URL', plugin_dir_url( __FILE__ ) );

class JZM_Docs_Plugin {

    private static $instance = null;
    private static $cached_settings = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();

        add_action( 'plugins_loaded', array( $this, 'init' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_settings_link' ) );
        add_action( 'update_option_jzmdocs_settings', array( __CLASS__, 'clear_settings_cache' ) );
        add_action( 'delete_option_jzmdocs_settings', array( __CLASS__, 'clear_settings_cache' ) );
        add_filter( 'fallback_intermediate_image_sizes', array( $this, 'maybe_disable_pdf_thumbnails' ), 99 );
        add_filter( 'wp_handle_upload_prefilter', array( $this, 'restrict_wp_media_to_images' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_media_guard_script' ), 99 );
        add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_media_guard_script' ), 99 );
    }

    public static function clear_settings_cache() {
        self::$cached_settings = null;
    }

    public static function get_uploads_basedir() {
        $uploads = wp_upload_dir();
        $basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
        if ( '' === $basedir ) {
            return '';
        }
        $real = realpath( $basedir );
        return untrailingslashit( wp_normalize_path( false !== $real ? $real : $basedir ) );
    }

    public static function get_uploads_baseurl() {
        $uploads = wp_upload_dir();
        return isset( $uploads['baseurl'] ) ? untrailingslashit( (string) $uploads['baseurl'] ) : '';
    }

    public static function get_uploads_rel_root() {
        $baseurl      = self::get_uploads_baseurl();
        $url_path_raw = wp_parse_url( $baseurl, PHP_URL_PATH );
        $url_path     = is_string( $url_path_raw ) ? trim( $url_path_raw, '/' ) : '';

        $site_path_raw = wp_parse_url( site_url(), PHP_URL_PATH );
        $site_path     = is_string( $site_path_raw ) ? trim( $site_path_raw, '/' ) : '';

        if ( '' !== $site_path && strpos( $url_path, $site_path . '/' ) === 0 ) {
            $url_path = substr( $url_path, strlen( $site_path ) + 1 );
        }

        if ( '' !== $url_path ) {
            return $url_path;
        }

        $basedir = self::get_uploads_basedir();
        return '' !== $basedir ? basename( $basedir ) : 'uploads';
    }

    public static function get_default_storage_folder() {
        return self::get_uploads_rel_root() . '/jzm-docs-for-elementor';
    }

    public static function is_inside_uploads_abs( $abs_path ) {
        $uploads_root = self::get_uploads_basedir();
        if ( '' === $uploads_root ) {
            return false;
        }
        $norm = untrailingslashit( wp_normalize_path( (string) $abs_path ) );
        return ( $norm === $uploads_root || strpos( $norm . '/', $uploads_root . '/' ) === 0 );
    }

    public static function resolve_uploads_path( $rel_path, $must_exist = true ) {
        $uploads_root = self::get_uploads_basedir();
        $uploads_rel  = self::get_uploads_rel_root();
        if ( '' === $uploads_root || '' === $uploads_rel ) {
            return false;
        }

        $rel_path = str_replace( "\0", '', (string) $rel_path );
        $rel_path = trim( wp_normalize_path( $rel_path ), '/' );

        $parts      = explode( '/', $rel_path );
        $safe_parts = array();
        foreach ( $parts as $part ) {
            if ( '' === $part || '.' === $part ) {
                continue;
            }
            if ( '..' === $part ) {
                array_pop( $safe_parts );
            } else {
                $safe_parts[] = $part;
            }
        }

        $clean_rel = implode( '/', $safe_parts );
        $lower_rel = strtolower( $clean_rel );
        $lower_up  = strtolower( $uploads_rel );

        if ( $lower_rel === $lower_up ) {
            $candidate = $uploads_root;
        } elseif ( strpos( $lower_rel, $lower_up . '/' ) === 0 ) {
            $sub_rel   = substr( $clean_rel, strlen( $uploads_rel ) + 1 );
            $candidate = $uploads_root . '/' . $sub_rel;
        } else {
            return false;
        }

        if ( $must_exist ) {
            $real = realpath( $candidate );
            if ( false === $real ) {
                return false;
            }
            $real_norm = untrailingslashit( wp_normalize_path( $real ) );
            return self::is_inside_uploads_abs( $real_norm ) ? $real_norm : false;
        }

        $parent_real = realpath( dirname( $candidate ) );
        if ( false === $parent_real ) {
            return false;
        }
        $parent_norm = untrailingslashit( wp_normalize_path( $parent_real ) );
        if ( ! self::is_inside_uploads_abs( $parent_norm ) ) {
            return false;
        }
        $pos  = strrpos( $candidate, '/' );
        $base = ( false === $pos ) ? $candidate : substr( $candidate, $pos + 1 );
        return $parent_norm . '/' . $base;
    }

    public static function to_uploads_rel_path( $abs_path ) {
        $uploads_root = self::get_uploads_basedir();
        $uploads_rel  = self::get_uploads_rel_root();
        if ( '' === $uploads_root || '' === $uploads_rel ) {
            return '';
        }
        $norm = untrailingslashit( wp_normalize_path( (string) $abs_path ) );
        if ( $norm === $uploads_root ) {
            return $uploads_rel;
        }
        if ( strpos( $norm, $uploads_root . '/' ) === 0 ) {
            return $uploads_rel . '/' . substr( $norm, strlen( $uploads_root ) + 1 );
        }
        return '';
    }

    public static function ensure_uploads_subdir( $rel_path ) {
        $uploads_root = self::get_uploads_basedir();
        $uploads_rel  = self::get_uploads_rel_root();
        if ( '' === $uploads_root || '' === $uploads_rel ) {
            return false;
        }

        $rel_path   = str_replace( "\0", '', (string) $rel_path );
        $rel_path   = trim( wp_normalize_path( $rel_path ), '/' );
        $safe_parts = array();

        foreach ( explode( '/', $rel_path ) as $part ) {
            if ( '' === $part || '.' === $part || '..' === $part ) {
                continue;
            }
            $safe_parts[] = $part;
        }

        $clean_rel = implode( '/', $safe_parts );
        $lower_rel = strtolower( $clean_rel );
        $lower_up  = strtolower( $uploads_rel );

        if ( $lower_rel === $lower_up ) {
            return $uploads_root;
        }

        if ( strpos( $lower_rel, $lower_up . '/' ) !== 0 ) {
            return false;
        }

        $sub_rel = substr( $clean_rel, strlen( $uploads_rel ) + 1 );
        if ( '' === $sub_rel ) {
            return $uploads_root;
        }

        $target_dir = $uploads_root . '/' . $sub_rel;
        if ( ! is_dir( $target_dir ) ) {
            wp_mkdir_p( $target_dir );
        }

        $real = realpath( $target_dir );
        if ( false === $real || ! is_dir( $real ) ) {
            return false;
        }

        $real_norm = untrailingslashit( wp_normalize_path( $real ) );
        return self::is_inside_uploads_abs( $real_norm ) ? $real_norm : false;
    }

    public static function build_uploads_url( $rel_path ) {
        $rel_path    = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $uploads_rel = self::get_uploads_rel_root();
        $baseurl     = self::get_uploads_baseurl();

        if ( '' !== $baseurl && '' !== $uploads_rel ) {
            if ( strtolower( $rel_path ) === strtolower( $uploads_rel ) ) {
                return $baseurl . '/';
            }
            if ( strpos( strtolower( $rel_path ), strtolower( $uploads_rel ) . '/' ) === 0 ) {
                $sub      = substr( $rel_path, strlen( $uploads_rel ) + 1 );
                $segments = array_map( 'rawurlencode', explode( '/', $sub ) );
                return $baseurl . '/' . implode( '/', $segments );
            }
        }

        if ( '' === $rel_path ) {
            return site_url( '/' );
        }
        $segments = array_map( 'rawurlencode', explode( '/', $rel_path ) );
        return site_url( '/' . implode( '/', $segments ) );
    }

    public function maybe_disable_pdf_thumbnails( $sizes ) {
        $settings = self::get_settings();
        if ( ( $settings['restrict_wp_media'] ?? 'no' ) === 'yes' ) {
            return array();
        }
        return $sizes;
    }

    public function restrict_wp_media_to_images( $file ) {
        $settings = self::get_settings();
        if ( ( $settings['restrict_wp_media'] ?? 'no' ) !== 'yes' || empty( $file['name'] ) ) {
            return $file;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core verifies upload nonces before invoking wp_handle_upload_prefilter.
        $action      = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        $script_name = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
        $pagenow     = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';

        $system_pages   = array( 'update.php', 'plugin-install.php', 'theme-install.php', 'admin.php' );
        $system_actions = array( 'upload-plugin', 'upload-theme', 'do-plugin-upgrade', 'do-theme-upgrade' );

        if ( in_array( $pagenow, $system_pages, true ) || in_array( $script_name, $system_pages, true ) || in_array( $action, $system_actions, true ) ) {
            return $file;
        }

        $is_async_media = ( 'async-upload.php' === $pagenow || 'async-upload.php' === $script_name || 'upload-attachment' === $action );
        if ( ! $is_async_media ) {
            return $file;
        }

        $ext            = strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
        $allowed_images = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'ico', 'bmp' );

        if ( ! in_array( $ext, $allowed_images, true ) ) {
            $file['error'] = __( 'Documents can only be uploaded via the File Manager (button in the widget or the File Manager menu).', 'jzm-docs-for-elementor' );
        }
        return $file;
    }

    public function enqueue_media_guard_script() {
        $settings = self::get_settings();
        if ( ( $settings['restrict_wp_media'] ?? 'no' ) !== 'yes' ) {
            return;
        }
        if ( ! file_exists( JZMDOCS_PATH . 'assets/js/media-guard.js' ) ) {
            return;
        }

        wp_enqueue_script(
            'jzmdocs-media-guard',
            JZMDOCS_URL . 'assets/js/media-guard.js',
            array(),
            JZMDOCS_VERSION,
            true
        );

        wp_localize_script( 'jzmdocs-media-guard', 'jzmdocsMediaGuardConfig', array(
            'allowedExts'    => array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'ico', 'bmp' ),
            'warnTitle'      => __( 'Document uploads to the Media Library are disabled', 'jzm-docs-for-elementor' ),
            'warnText'       => __( 'Documents can only be uploaded via the File Manager (button in the widget or the File Manager menu). Only images are allowed in the standard Media Library.', 'jzm-docs-for-elementor' ),
            'rejectedPrefix' => __( 'Rejected: ', 'jzm-docs-for-elementor' ),
        ) );
    }

    private function load_dependencies() {
        if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-pdf-sig-parser.php' ) ) {
            require_once JZMDOCS_PATH . 'includes/class-jzmdocs-pdf-sig-parser.php';
        }

        if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-short-links.php' ) ) {
            require_once JZMDOCS_PATH . 'includes/class-jzmdocs-short-links.php';
            JZM_Docs_Short_Links::get_instance();
        }

        if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-file-manager.php' ) ) {
            require_once JZMDOCS_PATH . 'includes/class-jzmdocs-file-manager.php';
            JZM_Docs_File_Manager::get_instance();
        }

        if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-settings.php' ) ) {
            require_once JZMDOCS_PATH . 'includes/class-jzmdocs-settings.php';
            JZM_Docs_Settings::get_instance();
        }

        if ( is_admin() ) {
            if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-dashboard.php' ) ) {
                require_once JZMDOCS_PATH . 'includes/class-jzmdocs-dashboard.php';
                JZM_Docs_Dashboard::get_instance();
            }

            if ( file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-onboarding.php' ) ) {
                require_once JZMDOCS_PATH . 'includes/class-jzmdocs-onboarding.php';
                JZM_Docs_Onboarding::get_instance();
            }
        }
    }

    public static function on_activate() {
        if ( ! class_exists( 'JZM_Docs_Onboarding' ) && file_exists( JZMDOCS_PATH . 'includes/class-jzmdocs-onboarding.php' ) ) {
            require_once JZMDOCS_PATH . 'includes/class-jzmdocs-onboarding.php';
        }
        if ( class_exists( 'JZM_Docs_Onboarding' ) ) {
            JZM_Docs_Onboarding::on_activate();
        }
    }

    public function add_settings_link( $links ) {
        $fm_link       = '<a href="' . esc_url( admin_url( 'admin.php?page=jzmdocs-file-manager' ) ) . '">' . esc_html__( 'File Manager', 'jzm-docs-for-elementor' ) . '</a>';
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=jzmdocs-settings' ) ) . '">' . esc_html__( 'Settings', 'jzm-docs-for-elementor' ) . '</a>';
        array_unshift( $links, $fm_link, $settings_link );
        return $links;
    }

    public function init() {
        if ( ! did_action( 'elementor/loaded' ) ) {
            add_action( 'admin_notices', array( $this, 'missing_elementor_notice' ) );
            return;
        }

        add_filter( 'elementor/icons_manager/additional_tabs', array( $this, 'register_custom_icon_tab' ) );
        add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_assets' ) );
        add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_preview_scripts' ) );
    }

    public function missing_elementor_notice() {
        echo '<div class="notice notice-warning"><p>' . esc_html__( 'JZM Docs for Elementor requires Elementor to be installed and activated.', 'jzm-docs-for-elementor' ) . '</p></div>';
    }

    public function register_widgets( $widgets_manager ) {
        require_once JZMDOCS_PATH . 'includes/class-jzmdocs-widget.php';
        $widgets_manager->register( new \JZM_Docs_List_Widget() );
    }

    public static function get_janzimi_icons_list() {
        return array(
            'cert-st-rib', 'pdf-st-rib', 'doc-st-rib', 'xls-st-rib', 'ppt-st-rib', 'zip-st-rib', 'file-st-rib',
            'cert-st-rou', 'pdf-st-rou', 'doc-st-rou', 'xls-st-rou', 'ppt-st-rou', 'zip-st-rou', 'file-st-rou',
            'cert-st-sol', 'pdf-st-sol', 'doc-st-sol', 'xls-st-sol', 'ppt-st-sol', 'zip-st-sol', 'file-st-sol',
        );
    }

    public function register_custom_icon_tab( $tabs ) {
        $icons_list = self::get_janzimi_icons_list();
        $style_url  = JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css';

        $tabs['janzimi-icons'] = array(
            'name'          => 'janzimi-icons',
            'label'         => __( 'Documents & Signatures (JZM)', 'jzm-docs-for-elementor' ),
            'url'           => $style_url,
            'enqueue'       => array( $style_url ),
            'prefix'        => 'jzm-icon-',
            'displayPrefix' => 'jzm-icon',
            'labelIcon'     => 'jzm-icon jzm-icon-cert-st-rib',
            'ver'           => JZMDOCS_VERSION,
            'fetchJson'     => JZMDOCS_URL . 'assets/icons/janzimi-icons/elementor-icons.json',
            'icons'         => $icons_list,
            'native'        => false,
        );

        return $tabs;
    }

    public function enqueue_assets() {
        $style_deps = array();
        if ( file_exists( JZMDOCS_PATH . 'assets/icons/janzimi-icons/style.css' ) ) {
            wp_register_style(
                'jzmdocs-janzimi-icons',
                JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css',
                array(),
                JZMDOCS_VERSION
            );
            $style_deps[] = 'jzmdocs-janzimi-icons';
        }

        wp_register_style( 'jzmdocs-styles', JZMDOCS_URL . 'assets/css/frontend.css', $style_deps, JZMDOCS_VERSION );

        $settings       = self::get_settings();
        $inline_css     = self::get_icons_inline_css( $settings );
        $tooltip_enable = ( $settings['tooltip_enable'] ?? 'yes' ) === 'yes';

        wp_register_script( 'jzmdocs-tooltip', JZMDOCS_URL . 'assets/js/tooltip.js', array( 'jquery' ), JZMDOCS_VERSION, true );
        wp_localize_script( 'jzmdocs-tooltip', 'jzmdocsFrontendConfig', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'jzmdocs_track_click' ),
            'tooltipEnable' => $tooltip_enable ? 'yes' : 'no',
        ) );

        if ( $tooltip_enable ) {
            $inline_css .= "\n" . self::get_tooltip_inline_css( $settings );
        }

        if ( '' !== trim( $inline_css ) ) {
            wp_add_inline_style( 'jzmdocs-styles', $inline_css );
        }

        if ( did_action( 'elementor/preview/enqueue_styles' ) ) {
            wp_enqueue_style( 'jzmdocs-styles' );
            self::enqueue_icon_fonts( 'all' );
        }
    }

    public static function enqueue_icon_fonts( $library = 'janzimi-icons' ) {
        static $jzm_enqueued = false;
        static $ext_enqueued = false;

        if ( ! $jzm_enqueued && file_exists( JZMDOCS_PATH . 'assets/icons/janzimi-icons/style.css' ) ) {
            wp_enqueue_style(
                'jzmdocs-janzimi-icons',
                JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css',
                array(),
                JZMDOCS_VERSION
            );
            $jzm_enqueued = true;
        }

        if ( 'janzimi-icons' === $library || '' === $library ) {
            return;
        }

        if ( $ext_enqueued ) {
            return;
        }
        $ext_enqueued = true;

        if ( wp_style_is( 'happy-icons', 'registered' ) ) {
            wp_enqueue_style( 'happy-icons' );
        } elseif ( defined( 'HAPPY_ADDONS_ASSETS' ) ) {
            wp_enqueue_style( 'happy-icons', HAPPY_ADDONS_ASSETS . 'fonts/style.min.css', array(), JZMDOCS_VERSION );
        }

        if ( class_exists( '\Elementor\Icons_Manager' ) ) {
            $icon_tabs = \Elementor\Icons_Manager::get_icon_manager_tabs();
            foreach ( $icon_tabs as $tab_id => $tab ) {
                if ( 'janzimi-icons' === $tab_id ) {
                    continue;
                }
                if ( 'all' === $library || $tab_id === $library || strpos( (string) $tab_id, 'fa-' ) !== 0 ) {
                    if ( ! empty( $tab['enqueue'] ) && is_array( $tab['enqueue'] ) ) {
                        foreach ( $tab['enqueue'] as $item ) {
                            if ( is_string( $item ) && ( filter_var( $item, FILTER_VALIDATE_URL ) || strpos( $item, '//' ) === 0 ) ) {
                                wp_enqueue_style( 'jzmdocs-icon-dep-' . md5( $item ), $item, array(), JZMDOCS_VERSION );
                            } elseif ( is_string( $item ) ) {
                                wp_enqueue_style( $item );
                            }
                        }
                    }
                    if ( ! empty( $tab['url'] ) && is_string( $tab['url'] ) ) {
                        if ( filter_var( $tab['url'], FILTER_VALIDATE_URL ) || strpos( $tab['url'], '//' ) === 0 ) {
                            wp_enqueue_style( 'jzmdocs-icon-tab-' . sanitize_key( $tab_id ), $tab['url'], array(), $tab['ver'] ?? JZMDOCS_VERSION );
                        } else {
                            wp_enqueue_style( $tab['url'] );
                        }
                    }
                }
            }
        }
    }

    private static function safe_css_color( $value, $fallback ) {
        $color = sanitize_hex_color( (string) $value );
        return $color ? $color : $fallback;
    }

    private static function safe_css_unit( $value, $allowed, $fallback = 'px' ) {
        return in_array( (string) $value, $allowed, true ) ? (string) $value : $fallback;
    }

    public static function get_icons_inline_css( $settings = null ) {
        if ( null === $settings ) {
            $settings = self::get_settings();
        }
        if ( ( $settings['use_type_colors'] ?? 'yes' ) !== 'yes' ) {
            return '';
        }

        $defaults = self::get_defaults();
        $types    = array( 'cert', 'pdf', 'doc', 'xls', 'ppt', 'zip', 'file' );
        $rules    = array();

        foreach ( $types as $type ) {
            $key     = 'color_' . $type;
            $color   = self::safe_css_color( $settings[ $key ] ?? '', $defaults[ $key ] );
            $rules[] = ".jzmdocs-list.jzmdocs-type-colors .jzmdocs-icon i[class*=\"jzm-icon-{$type}-\"] { color: {$color}; }";
        }

        return implode( "\n", $rules );
    }

    public function enqueue_preview_scripts() {
        $settings       = self::get_settings();
        $tooltip_enable = ( $settings['tooltip_enable'] ?? 'yes' ) === 'yes';

        wp_enqueue_script( 'jzmdocs-tooltip', JZMDOCS_URL . 'assets/js/tooltip.js', array( 'jquery' ), JZMDOCS_VERSION, true );
        wp_localize_script( 'jzmdocs-tooltip', 'jzmdocsFrontendConfig', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'jzmdocs_track_click' ),
            'tooltipEnable' => $tooltip_enable ? 'yes' : 'no',
        ) );
    }

    public static function get_tooltip_inline_css( $settings = null ) {
        if ( null === $settings ) {
            $settings = self::get_settings();
        }

        $defaults   = self::get_defaults();
        $bg_color   = self::safe_css_color( $settings['tooltip_bg_color'] ?? '', $defaults['tooltip_bg_color'] );
        $text_color = self::safe_css_color( $settings['tooltip_text_color'] ?? '', $defaults['tooltip_text_color'] );
        $font_size  = absint( $settings['tooltip_font_size'] ?? $defaults['tooltip_font_size'] );
        $font_unit  = self::safe_css_unit( $settings['tooltip_font_size_unit'] ?? 'px', array( 'px', 'em', 'rem' ) );
        $radius     = absint( $settings['tooltip_border_radius'] ?? $defaults['tooltip_border_radius'] );
        $rad_unit   = self::safe_css_unit( $settings['tooltip_border_radius_unit'] ?? 'px', array( 'px', '%' ) );
        $pad_top    = absint( $settings['tooltip_padding_top'] ?? $defaults['tooltip_padding_top'] );
        $pad_right  = absint( $settings['tooltip_padding_right'] ?? $defaults['tooltip_padding_right'] );
        $pad_bottom = absint( $settings['tooltip_padding_bottom'] ?? $defaults['tooltip_padding_bottom'] );
        $pad_left   = absint( $settings['tooltip_padding_left'] ?? $defaults['tooltip_padding_left'] );
        $pad_unit   = self::safe_css_unit( $settings['tooltip_padding_unit'] ?? 'px', array( 'px', 'em', 'rem' ) );
        $max_width  = absint( $settings['tooltip_max_width'] ?? $defaults['tooltip_max_width'] );
        $max_unit   = self::safe_css_unit( $settings['tooltip_max_width_unit'] ?? 'px', array( 'px', '%' ) );
        $word_wrap  = ( $settings['tooltip_word_wrap'] ?? 'yes' ) === 'yes' ? 'normal' : 'nowrap';
        $shadow     = ( $settings['tooltip_shadow'] ?? 'yes' ) === 'yes' ? '0 4px 14px rgba(0,0,0,0.22)' : 'none';

        $css = array(
            "background: {$bg_color};",
            "color: {$text_color};",
            "font-size: {$font_size}{$font_unit};",
            "border-radius: {$radius}{$rad_unit};",
            "padding: {$pad_top}{$pad_unit} {$pad_right}{$pad_unit} {$pad_bottom}{$pad_unit} {$pad_left}{$pad_unit};",
            "max-width: {$max_width}{$max_unit};",
            "white-space: {$word_wrap};",
            'word-wrap: break-word;',
            "box-shadow: {$shadow};",
        );

        $inline_css = '.jzmdocs-tooltip { ' . implode( ' ', $css ) . ' }';

        if ( ( $settings['tooltip_arrow'] ?? 'yes' ) === 'yes' ) {
            $inline_css .= "
                .jzmdocs-tooltip::after {
                    content: '';
                    position: absolute;
                    bottom: -6px;
                    left: var(--jzmdocs-arrow-left, 50%);
                    transform: translateX(-50%);
                    width: 0;
                    height: 0;
                    border-left: 6px solid transparent;
                    border-right: 6px solid transparent;
                    border-top: 6px solid {$bg_color};
                }
                .jzmdocs-tooltip.jzmdocs-tooltip-bottom::after {
                    bottom: auto;
                    top: -6px;
                    border-top: none;
                    border-bottom: 6px solid {$bg_color};
                }
            ";
        }

        return $inline_css;
    }

    public static function get_defaults() {
        $sig_default   = did_action( 'init' )
            ? __( '{date}; {cn} {ou} {o}; certificate {cert}', 'jzm-docs-for-elementor' )
            : '{date}; {cn} {ou} {o}; certificate {cert}';
        $title_default = did_action( 'init' )
            ? __( 'Document', 'jzm-docs-for-elementor' )
            : 'Document';

        return array(
            'default_folder'             => self::get_default_storage_folder(),
            'auto_translit'              => 'yes',
            'use_short_links'            => 'yes',
            'short_link_prefix'          => 'docs',
            'restrict_wp_media'          => 'no',
            'auto_parse_pdf'             => 'yes',
            'auto_fill_text'             => 'yes',
            'sig_pattern'                => $sig_default,

            'title_pattern'              => $title_default,

            'icon_style_preset'          => 'rib',
            'icon_cert'                  => 'jzm-icon jzm-icon-cert-st-rib',
            'icon_pdf'                   => 'jzm-icon jzm-icon-pdf-st-rib',
            'icon_doc'                   => 'jzm-icon jzm-icon-doc-st-rib',
            'icon_xls'                   => 'jzm-icon jzm-icon-xls-st-rib',
            'icon_ppt'                   => 'jzm-icon jzm-icon-ppt-st-rib',
            'icon_zip'                   => 'jzm-icon jzm-icon-zip-st-rib',
            'icon_file'                  => 'jzm-icon jzm-icon-file-st-rib',

            'use_type_colors'            => 'yes',
            'color_cert'                 => '#0284c7',
            'color_pdf'                  => '#0284c7',
            'color_doc'                  => '#2563eb',
            'color_xls'                  => '#16a34a',
            'color_ppt'                  => '#ea580c',
            'color_zip'                  => '#7c3aed',
            'color_file'                 => '#64748b',

            'icon_size'                  => 24,
            'icon_gap'                   => 15,
            'icon_color'                 => '#0284c7',
            'image_position'             => 'left',
            'image_width'                => 23,
            'image_width_unit'           => 'px',
            'image_height'               => '',
            'image_height_unit'          => 'px',
            'image_fit'                  => 'contain',

            'text_color'                 => '#2C3E50',
            'text_color_hover'           => '#2C9EE9',

            'list_alignment'             => 'left',
            'items_spacing'              => 3,
            'items_spacing_unit'         => 'px',

            'separator_enable'           => 'yes',
            'separator_style'            => 'dotted',
            'separator_width'            => 1,
            'separator_color'            => '#CCCCCC',
            'separator_spacing'          => 3,

            'tooltip_enable'             => 'yes',
            'tooltip_max_width'          => 260,
            'tooltip_max_width_unit'     => 'px',
            'tooltip_word_wrap'          => 'yes',
            'tooltip_bg_color'           => '#0284c7',
            'tooltip_text_color'         => '#ffffff',
            'tooltip_font_size'          => 12,
            'tooltip_font_size_unit'     => 'px',
            'tooltip_border_radius'      => 6,
            'tooltip_border_radius_unit' => 'px',
            'tooltip_padding_top'        => 8,
            'tooltip_padding_right'      => 12,
            'tooltip_padding_bottom'     => 8,
            'tooltip_padding_left'       => 12,
            'tooltip_padding_unit'       => 'px',
            'tooltip_shadow'             => 'yes',
            'tooltip_arrow'              => 'yes',
        );
    }

    public static function get_settings() {
        if ( null === self::$cached_settings ) {
            $defaults              = self::get_defaults();
            $settings              = get_option( 'jzmdocs_settings', array() );
            self::$cached_settings = wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
        }
        return self::$cached_settings;
    }
}

register_activation_hook( __FILE__, array( 'JZM_Docs_Plugin', 'on_activate' ) );
JZM_Docs_Plugin::get_instance();