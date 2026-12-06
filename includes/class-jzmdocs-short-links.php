<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_Short_Links {

    const OPTION_MAP          = 'jzmdocs_short_links_map';
    const OPTION_TITLES_MAP   = 'jzmdocs_original_titles_map';
    const OPTION_CLICKS_MAP   = 'jzmdocs_file_clicks_map';
    const OPTION_CLICKS_DAILY = 'jzmdocs_file_clicks_daily';
    const OPTION_USAGE_MAP    = 'jzmdocs_file_usage_map';
    const OPTION_SIG_INDEX    = 'jzmdocs_sig_index';

    private static $instance           = null;
    private static $map_cache          = null;
    private static $titles_cache       = null;
    private static $clicks_cache       = null;
    private static $clicks_daily_cache = null;
    private static $usage_cache        = null;
    private static $sig_index_cache    = null;

    public static function clear_caches() {
        self::$map_cache          = null;
        self::$titles_cache       = null;
        self::$clicks_cache       = null;
        self::$clicks_daily_cache = null;
        self::$usage_cache        = null;
        self::$sig_index_cache    = null;
    }

    public static function clear_dashboard_cache() {
        delete_transient( 'jzmdocs_dashboard_stats' );
    }

    private static function get_root_path() {
        $real = realpath( ABSPATH );
        return untrailingslashit( wp_normalize_path( false !== $real ? $real : ABSPATH ) );
    }

    private static function get_uploads_root_path() {
        $uploads = wp_upload_dir();
        $basedir = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
        $real    = realpath( $basedir );
        return untrailingslashit( wp_normalize_path( false !== $real ? $real : $basedir ) );
    }

    private static function get_uploads_rel_root() {
        $root         = self::get_root_path();
        $uploads_root = self::get_uploads_root_path();
        if ( strpos( $uploads_root . '/', $root . '/' ) === 0 ) {
            return substr( $uploads_root, strlen( $root ) + 1 );
        }
        return 'wp-content/uploads';
    }

    private static function is_inside_uploads_abs( $abs_path ) {
        $uploads_root = self::get_uploads_root_path();
        $norm         = untrailingslashit( wp_normalize_path( (string) $abs_path ) );
        return ( $norm === $uploads_root || strpos( $norm . '/', $uploads_root . '/' ) === 0 );
    }

    private static function utf8_basename( $path ) {
        $path = trim( wp_normalize_path( (string) $path ), '/' );
        $pos  = strrpos( $path, '/' );
        return ( false === $pos ) ? $path : substr( $path, $pos + 1 );
    }

    private static function to_lower( $str ) {
        $str = (string) $str;
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
    }

    private static function get_fs() {
        global $wp_filesystem;
        if ( ! $wp_filesystem instanceof WP_Filesystem_Base ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        return ( $wp_filesystem instanceof WP_Filesystem_Base ) ? $wp_filesystem : null;
    }

    private static function get_allowed_extensions() {
        $mimes = class_exists( 'JZM_Docs_File_Manager' )
            ? JZM_Docs_File_Manager::get_allowed_mime_types()
            : array(
                'pdf'          => 'application/pdf',
                'doc'          => 'application/msword',
                'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls'          => 'application/vnd.ms-excel',
                'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'ppt'          => 'application/vnd.ms-powerpoint',
                'pptx'         => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'odt'          => 'application/vnd.oasis.opendocument.text',
                'ods'          => 'application/vnd.oasis.opendocument.spreadsheet',
                'odp'          => 'application/vnd.oasis.opendocument.presentation',
                'rtf'          => 'application/rtf',
                'txt'          => 'text/plain',
                'csv'          => 'text/csv',
                'zip'          => 'application/zip',
                'rar'          => 'application/rar',
                '7z'           => 'application/x-7z-compressed',
                'jpg|jpeg|jpe' => 'image/jpeg',
                'png'          => 'image/png',
                'gif'          => 'image/gif',
                'webp'         => 'image/webp',
            );

        $exts = array();
        foreach ( array_keys( $mimes ) as $ext_group ) {
            foreach ( explode( '|', strtolower( (string) $ext_group ) ) as $ext ) {
                if ( '' !== $ext ) {
                    $exts[] = $ext;
                }
            }
        }
        return array_values( array_unique( $exts ) );
    }

    private static function is_allowed_filename( $filename ) {
        $filename = (string) $filename;
        if ( '' === $filename || '.' === $filename[0] ) {
            return false;
        }
        if ( preg_match( '/\.(php\d?|phtml|pht|phps|pgif|phar|inc|htaccess|svgz?|s?html?|js|xml)\./i', $filename ) ) {
            return false;
        }
        $ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( '' === $ext ) {
            return false;
        }
        return in_array( $ext, self::get_allowed_extensions(), true );
    }

    public static function get_tracked_widget_types() {
        $types = apply_filters( 'jzmdocs_tracked_widget_types', array( 'jzmdocs_list' ) );
        return is_array( $types ) && ! empty( $types ) ? array_values( array_unique( array_map( 'sanitize_key', $types ) ) ) : array( 'jzmdocs_list' );
    }

    public static function is_inside_default_folder( $rel_path ) {
        $rel_clean = strtolower( trim( wp_normalize_path( (string) $rel_path ), '/' ) );
        if ( '' === $rel_clean ) {
            return false;
        }
        $uploads_rel = strtolower( self::get_uploads_rel_root() );
        if ( $rel_clean !== $uploads_rel && strpos( $rel_clean, $uploads_rel . '/' ) !== 0 ) {
            return false;
        }

        $settings   = JZM_Docs_Plugin::get_settings();
        $def_folder = strtolower( trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? $uploads_rel ) ), '/' ) );
        if ( '' === $def_folder || ( $def_folder !== $uploads_rel && strpos( $def_folder, $uploads_rel . '/' ) !== 0 ) ) {
            $def_folder = $uploads_rel;
        }

        return ( $rel_clean === $def_folder || strpos( $rel_clean, $def_folder . '/' ) === 0 );
    }

    public static function get_titles_map() {
        if ( null === self::$titles_cache ) {
            $map                = get_option( self::OPTION_TITLES_MAP, array() );
            self::$titles_cache = is_array( $map ) ? $map : array();
        }
        return self::$titles_cache;
    }

    public static function save_original_title( $rel_path, $title ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $title    = trim( (string) $title );
        if ( '' === $rel_path || '' === $title || ! self::is_inside_default_folder( $rel_path ) ) {
            return;
        }
        $map = self::get_titles_map();
        if ( isset( $map[ $rel_path ] ) && $map[ $rel_path ] === $title ) {
            return;
        }
        $map[ $rel_path ]   = $title;
        self::$titles_cache = $map;
        update_option( self::OPTION_TITLES_MAP, $map, false );
    }

    public static function get_original_title( $rel_path, $fallback = '' ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $map      = self::get_titles_map();
        return isset( $map[ $rel_path ] ) && '' !== $map[ $rel_path ] ? $map[ $rel_path ] : $fallback;
    }

    public static function get_clicks_map() {
        if ( null === self::$clicks_cache ) {
            $map                = get_option( self::OPTION_CLICKS_MAP, array() );
            self::$clicks_cache = is_array( $map ) ? $map : array();
        }
        return self::$clicks_cache;
    }

    public static function get_clicks_count( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $map      = self::get_clicks_map();
        return isset( $map[ $rel_path ] ) ? (int) $map[ $rel_path ] : 0;
    }

    public static function increment_click( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        if ( '' === $rel_path || ! self::is_inside_default_folder( $rel_path ) ) {
            return;
        }
        $root     = self::get_root_path();
        $abs_file = realpath( $root . '/' . $rel_path );
        if ( false === $abs_file || ! is_file( $abs_file ) || ! self::is_inside_uploads_abs( $abs_file ) ) {
            return;
        }
        $ip        = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
        $guard_key = 'jzmdocs_clk_' . md5( $ip . '|' . $rel_path );
        if ( get_transient( $guard_key ) ) {
            return;
        }
        set_transient( $guard_key, 1, MINUTE_IN_SECONDS );

        $map                = self::get_clicks_map();
        $map[ $rel_path ]   = isset( $map[ $rel_path ] ) ? ( (int) $map[ $rel_path ] + 1 ) : 1;
        self::$clicks_cache = $map;
        update_option( self::OPTION_CLICKS_MAP, $map, false );

        self::record_daily_click( $rel_path );
    }

    public static function get_clicks_daily_map() {
        if ( null === self::$clicks_daily_cache ) {
            $map                      = get_option( self::OPTION_CLICKS_DAILY, array() );
            self::$clicks_daily_cache = is_array( $map ) ? $map : array();
        }
        return self::$clicks_daily_cache;
    }

    private static function record_daily_click( $rel_path ) {
        $daily = self::get_clicks_daily_map();
        $today = wp_date( 'Y-m-d' );

        if ( ! isset( $daily[ $today ] ) || ! is_array( $daily[ $today ] ) ) {
            $daily[ $today ] = array();
        }
        $daily[ $today ][ $rel_path ] = isset( $daily[ $today ][ $rel_path ] )
            ? ( (int) $daily[ $today ][ $rel_path ] + 1 )
            : 1;

        $cutoff = wp_date( 'Y-m-d', time() - ( 14 * DAY_IN_SECONDS ) );
        foreach ( array_keys( $daily ) as $day_key ) {
            if ( (string) $day_key < $cutoff ) {
                unset( $daily[ $day_key ] );
            }
        }

        self::$clicks_daily_cache = $daily;
        update_option( self::OPTION_CLICKS_DAILY, $daily, false );
    }

    public static function get_weekly_clicks_map() {
        $daily  = self::get_clicks_daily_map();
        $cutoff = wp_date( 'Y-m-d', time() - ( 6 * DAY_IN_SECONDS ) );
        $totals = array();

        foreach ( $daily as $day_key => $day_map ) {
            if ( (string) $day_key < $cutoff || ! is_array( $day_map ) ) {
                continue;
            }
            foreach ( $day_map as $rel_path => $count ) {
                $totals[ $rel_path ] = isset( $totals[ $rel_path ] )
                    ? ( $totals[ $rel_path ] + (int) $count )
                    : (int) $count;
            }
        }

        return $totals;
    }

    public static function get_sig_index_map() {
        if ( null === self::$sig_index_cache ) {
            $map                   = get_option( self::OPTION_SIG_INDEX, array() );
            self::$sig_index_cache = is_array( $map ) ? $map : array();
        }
        return self::$sig_index_cache;
    }

    public static function save_sig_status( $rel_path, $has_signature ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        if ( '' === $rel_path || ! self::is_inside_default_folder( $rel_path ) ) {
            return;
        }
        $val = $has_signature ? 1 : 0;
        $map = self::get_sig_index_map();
        if ( isset( $map[ $rel_path ] ) && (int) $map[ $rel_path ] === $val ) {
            return;
        }
        $map[ $rel_path ]      = $val;
        self::$sig_index_cache = $map;
        update_option( self::OPTION_SIG_INDEX, $map, false );
        self::clear_dashboard_cache();
    }

    public static function get_usage_map() {
        if ( null === self::$usage_cache ) {
            $map = get_option( self::OPTION_USAGE_MAP, null );
            if ( null === $map || ! is_array( $map ) ) {
                $map = self::rebuild_all_usage_map();
            }
            self::$usage_cache = $map;
        }
        return self::$usage_cache;
    }

    public static function is_file_used( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $map      = self::get_usage_map();
        return ! empty( $map[ $rel_path ] );
    }

    public static function get_file_used_pages( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        $map      = self::get_usage_map();
        if ( empty( $map[ $rel_path ] ) || ! is_array( $map[ $rel_path ] ) ) {
            return array();
        }
        $pages = array();
        foreach ( array_unique( array_map( 'intval', $map[ $rel_path ] ) ) as $post_id ) {
            $status = get_post_status( $post_id );
            if ( ! $status || in_array( $status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
                continue;
            }
            $title   = get_the_title( $post_id );
            $pages[] = array(
                'id'    => $post_id,
                'title' => '' !== trim( (string) $title )
                    ? $title
                    : sprintf(
                        /* translators: %d: post ID */
                        __( 'Page #%d', 'jzm-docs-for-elementor' ),
                        $post_id
                    ),
                'url'   => get_permalink( $post_id ),
            );
        }
        return $pages;
    }

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', array( $this, 'intercept_short_link_request' ), 1 );
        add_action( 'wp_ajax_jzmdocs_fm_translit', array( $this, 'ajax_translit_existing_file' ) );
        add_action( 'wp_ajax_jzmdocs_sync_short_links', array( $this, 'ajax_sync_all_short_links' ) );
        add_action( 'wp_ajax_jzmdocs_track_click', array( $this, 'ajax_track_click' ) );
        add_action( 'wp_ajax_nopriv_jzmdocs_track_click', array( $this, 'ajax_track_click' ) );
        add_action( 'elementor/editor/after_save', array( $this, 'on_elementor_after_save' ), 10, 2 );
        add_action( 'before_delete_post', array( $this, 'on_delete_post' ) );
        add_action( 'wp_trash_post', array( $this, 'on_delete_post' ) );
    }

    public static function transliterate_filename( $filename ) {
        $filename = trim( (string) $filename );
        $pos      = strrpos( $filename, '.' );

        if ( false !== $pos && $pos > 0 ) {
            $name = substr( $filename, 0, $pos );
            $ext  = strtolower( substr( $filename, $pos + 1 ) );
        } else {
            $name = $filename;
            $ext  = '';
        }

        $name = self::to_lower( $name );

        $converter = array(
            'а' => 'a',   'б' => 'b',   'в' => 'v',   'г' => 'g',   'д' => 'd',
            'е' => 'e',   'ё' => 'e',   'ж' => 'zh',  'з' => 'z',   'и' => 'i',
            'й' => 'y',   'к' => 'k',   'л' => 'l',   'м' => 'm',   'н' => 'n',
            'о' => 'o',   'п' => 'p',   'р' => 'r',   'с' => 's',   'т' => 't',
            'у' => 'u',   'ф' => 'f',   'х' => 'h',   'ц' => 'c',   'ч' => 'ch',
            'ш' => 'sh',  'щ' => 'sch', 'ь' => '',    'ы' => 'y',   'ъ' => '',
            'э' => 'e',   'ю' => 'yu',  'я' => 'ya',
            'і' => 'i',   'ї' => 'yi',  'є' => 'ye',  'ґ' => 'g',   'ў' => 'u',
            'ә' => 'a',   'ғ' => 'g',   'қ' => 'q',   'ң' => 'n',   'ө' => 'o',
            'ұ' => 'u',   'ү' => 'u',   'һ' => 'h',
        );

        $name = strtr( $name, $converter );
        $name = (string) preg_replace( '/[^a-z0-9]+/', '_', $name );
        $name = trim( $name, '_' );

        if ( '' === $name ) {
            $name = 'document_' . gmdate( 'Ymd_His' );
        }

        $ext = (string) preg_replace( '/[^a-z0-9]+/', '', $ext );

        return '' !== $ext ? $name . '.' . $ext : $name;
    }

    public static function needs_translit( $filename ) {
        return $filename !== self::transliterate_filename( $filename );
    }

    public static function get_map() {
        if ( null === self::$map_cache ) {
            $map             = get_option( self::OPTION_MAP, array() );
            self::$map_cache = is_array( $map ) ? $map : array();
        }
        return self::$map_cache;
    }

    private static function save_map( $map ) {
        self::$map_cache = $map;
        update_option( self::OPTION_MAP, $map, false );
    }

    public static function register_or_get_slug( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        if ( '' === $rel_path || ! self::is_inside_default_folder( $rel_path ) ) {
            return '';
        }

        $raw_basename = self::utf8_basename( $rel_path );
        if ( ! self::is_allowed_filename( $raw_basename ) ) {
            return '';
        }

        $map            = self::get_map();
        $matching_slugs = array_keys( $map, $rel_path, true );
        if ( ! empty( $matching_slugs ) ) {
            return (string) end( $matching_slugs );
        }

        $clean_base = self::transliterate_filename( $raw_basename );
        $pos        = strrpos( $clean_base, '.' );
        if ( false !== $pos && $pos > 0 ) {
            $name_part = substr( $clean_base, 0, $pos );
            $ext_part  = '.' . substr( $clean_base, $pos + 1 );
        } else {
            $name_part = $clean_base;
            $ext_part  = '';
        }

        $candidate = $name_part . $ext_part;
        $root      = self::get_root_path();
        $index     = 2;

        while ( isset( $map[ $candidate ] ) && $map[ $candidate ] !== $rel_path ) {
            $other_abs = $root . '/' . $map[ $candidate ];
            if ( ! file_exists( $other_abs ) ) {
                break;
            }
            $candidate = $name_part . '_' . $index . $ext_part;
            $index++;
        }

        $map[ $candidate ] = $rel_path;
        self::save_map( $map );

        return $candidate;
    }

    public static function get_short_url( $rel_path ) {
        $rel_path = trim( wp_normalize_path( (string) $rel_path ), '/' );
        if ( ! self::is_inside_default_folder( $rel_path ) ) {
            return site_url( '/' . ltrim( $rel_path, '/' ) );
        }
        $slug = self::register_or_get_slug( $rel_path );
        if ( '' === $slug ) {
            return site_url( '/' . ltrim( $rel_path, '/' ) );
        }
        $settings = JZM_Docs_Plugin::get_settings();
        $prefix   = trim( (string) ( $settings['short_link_prefix'] ?? 'docs' ), '/' );
        if ( '' === $prefix ) {
            $prefix = 'docs';
        }
        return site_url( '/' . $prefix . '/' . rawurlencode( $slug ) );
    }

    public static function resolve_to_relative_path( $path_or_url ) {
        $clean    = trim( wp_normalize_path( (string) $path_or_url ), '/' );
        $settings = JZM_Docs_Plugin::get_settings();
        $prefix   = trim( (string) ( $settings['short_link_prefix'] ?? 'docs' ), '/' );

        if ( '' !== $prefix && strpos( $clean, $prefix . '/' ) === 0 ) {
            $slug = substr( $clean, strlen( $prefix ) + 1 );
            $map  = self::get_map();
            if ( isset( $map[ $slug ] ) ) {
                return $map[ $slug ];
            }
        }
        return $clean;
    }

    public static function sync_on_rename( $old_rel, $new_rel ) {
        $old_rel = trim( wp_normalize_path( (string) $old_rel ), '/' );
        $new_rel = trim( wp_normalize_path( (string) $new_rel ), '/' );
        if ( '' === $old_rel || '' === $new_rel || $old_rel === $new_rel ) {
            return;
        }

        $old_base         = self::utf8_basename( $old_rel );
        $new_base         = self::utf8_basename( $new_rel );
        $is_same_filename = ( $old_base === $new_base );

        $map         = self::get_map();
        $map_changed = false;
        $exact_found = false;

        foreach ( $map as $slug => $stored_rel ) {
            if ( $stored_rel === $old_rel ) {
                $exact_found  = true;
                $map[ $slug ] = $new_rel;
                $map_changed  = true;
            } elseif ( strpos( $stored_rel, $old_rel . '/' ) === 0 ) {
                $updated_rel  = $new_rel . substr( $stored_rel, strlen( $old_rel ) );
                $map[ $slug ] = $updated_rel;
                $map_changed  = true;
            }
        }

        if ( $map_changed ) {
            self::save_map( $map );
        }

        $root = self::get_root_path();
        if ( is_file( $root . '/' . $new_rel ) && ! $is_same_filename ) {
            $old_aliases = array_keys( $map, $new_rel, true );
            foreach ( $old_aliases as $alias_slug ) {
                unset( $map[ $alias_slug ] );
            }
            self::save_map( $map );
            $new_slug = self::register_or_get_slug( $new_rel );
            if ( '' !== $new_slug ) {
                $map = self::get_map();
                unset( $map[ $new_slug ] );
                foreach ( $old_aliases as $alias_slug ) {
                    $map[ $alias_slug ] = $new_rel;
                }
                $map[ $new_slug ] = $new_rel;
                self::save_map( $map );
            }
        } elseif ( is_file( $root . '/' . $new_rel ) && ! $exact_found ) {
            self::register_or_get_slug( $new_rel );
        }

        $titles_map     = self::get_titles_map();
        $titles_changed = false;
        $new_titles     = array();

        foreach ( $titles_map as $stored_rel => $orig_title ) {
            if ( $stored_rel === $old_rel ) {
                $new_titles[ $new_rel ] = $orig_title;
                $titles_changed         = true;
            } elseif ( strpos( $stored_rel, $old_rel . '/' ) === 0 ) {
                $updated_rel                = $new_rel . substr( $stored_rel, strlen( $old_rel ) );
                $new_titles[ $updated_rel ] = $orig_title;
                $titles_changed             = true;
            } else {
                $new_titles[ $stored_rel ] = $orig_title;
            }
        }

        if ( $titles_changed ) {
            self::$titles_cache = $new_titles;
            update_option( self::OPTION_TITLES_MAP, $new_titles, false );
        }

        self::remap_path_keyed_option( self::OPTION_CLICKS_MAP, $old_rel, $new_rel, self::$clicks_cache );
        self::remap_path_keyed_option( self::OPTION_USAGE_MAP, $old_rel, $new_rel, self::$usage_cache );
        self::remap_path_keyed_option( self::OPTION_SIG_INDEX, $old_rel, $new_rel, self::$sig_index_cache );
        self::remap_daily_clicks( $old_rel, $new_rel );
        self::clear_dashboard_cache();
    }

    public static function sync_on_delete( $deleted_rel ) {
        $deleted_rel = trim( wp_normalize_path( (string) $deleted_rel ), '/' );
        $map         = self::get_map();
        $changed     = false;

        foreach ( $map as $slug => $stored_rel ) {
            if ( $stored_rel === $deleted_rel || strpos( $stored_rel, $deleted_rel . '/' ) === 0 ) {
                unset( $map[ $slug ] );
                $changed = true;
            }
        }
        if ( $changed ) {
            self::save_map( $map );
        }

        $titles_map     = self::get_titles_map();
        $titles_changed = false;
        foreach ( $titles_map as $stored_rel => $orig_title ) {
            if ( $stored_rel === $deleted_rel || strpos( $stored_rel, $deleted_rel . '/' ) === 0 ) {
                unset( $titles_map[ $stored_rel ] );
                $titles_changed = true;
            }
        }
        if ( $titles_changed ) {
            self::$titles_cache = $titles_map;
            update_option( self::OPTION_TITLES_MAP, $titles_map, false );
        }

        self::delete_from_path_keyed_option( self::OPTION_CLICKS_MAP, $deleted_rel, self::$clicks_cache );
        self::delete_from_path_keyed_option( self::OPTION_USAGE_MAP, $deleted_rel, self::$usage_cache );
        self::delete_from_path_keyed_option( self::OPTION_SIG_INDEX, $deleted_rel, self::$sig_index_cache );
        self::delete_from_daily_clicks( $deleted_rel );
        self::clear_dashboard_cache();
    }

    private static function remap_daily_clicks( $old_rel, $new_rel ) {
        $daily = self::get_clicks_daily_map();
        if ( empty( $daily ) ) {
            return;
        }
        $changed = false;
        foreach ( $daily as $day_key => $day_map ) {
            if ( ! is_array( $day_map ) ) {
                continue;
            }
            $new_day = array();
            foreach ( $day_map as $stored_rel => $val ) {
                if ( $stored_rel === $old_rel ) {
                    $new_day[ $new_rel ] = $val;
                    $changed             = true;
                } elseif ( strpos( $stored_rel, $old_rel . '/' ) === 0 ) {
                    $updated_rel             = $new_rel . substr( $stored_rel, strlen( $old_rel ) );
                    $new_day[ $updated_rel ] = $val;
                    $changed                 = true;
                } else {
                    $new_day[ $stored_rel ] = $val;
                }
            }
            $daily[ $day_key ] = $new_day;
        }
        if ( $changed ) {
            self::$clicks_daily_cache = $daily;
            update_option( self::OPTION_CLICKS_DAILY, $daily, false );
        }
    }

    private static function delete_from_daily_clicks( $deleted_rel ) {
        $daily = self::get_clicks_daily_map();
        if ( empty( $daily ) ) {
            return;
        }
        $changed = false;
        foreach ( $daily as $day_key => $day_map ) {
            if ( ! is_array( $day_map ) ) {
                continue;
            }
            foreach ( $day_map as $stored_rel => $val ) {
                if ( $stored_rel === $deleted_rel || strpos( $stored_rel, $deleted_rel . '/' ) === 0 ) {
                    unset( $daily[ $day_key ][ $stored_rel ] );
                    $changed = true;
                }
            }
            if ( empty( $daily[ $day_key ] ) ) {
                unset( $daily[ $day_key ] );
            }
        }
        if ( $changed ) {
            self::$clicks_daily_cache = $daily;
            update_option( self::OPTION_CLICKS_DAILY, $daily, false );
        }
    }

    private function stream_file_range( $abs_file, $start, $length ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming binary chunks to avoid loading large PDFs into RAM.
        $fp = fopen( $abs_file, 'rb' );
        if ( false === $fp ) {
            return;
        }
        if ( $start > 0 ) {
            fseek( $fp, $start );
        }
        $remaining = $length;
        while ( $remaining > 0 && ! feof( $fp ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streaming binary chunks.
            $chunk = fread( $fp, min( 65536, $remaining ) );
            if ( false === $chunk || '' === $chunk ) {
                break;
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary file stream.
            echo $chunk;
            $remaining -= strlen( $chunk );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing binary stream handle.
        fclose( $fp );
    }

    public function intercept_short_link_request() {
        if ( is_admin() || wp_doing_ajax() ) {
            return;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserving percent-encoding before wp_parse_url/rawurldecode.
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
        $parsed_path = wp_parse_url( $request_uri, PHP_URL_PATH );
        $path        = is_string( $parsed_path ) ? trim( $parsed_path, '/' ) : '';

        $home_parsed = wp_parse_url( home_url(), PHP_URL_PATH );
        $home_path   = is_string( $home_parsed ) ? trim( $home_parsed, '/' ) : '';
        if ( '' !== $home_path && strpos( $path, $home_path . '/' ) === 0 ) {
            $path = substr( $path, strlen( $home_path ) + 1 );
        }

        $settings = JZM_Docs_Plugin::get_settings();
        $prefix   = trim( (string) ( $settings['short_link_prefix'] ?? 'docs' ), '/' );
        if ( '' === $prefix ) {
            $prefix = 'docs';
        }

        if ( strpos( $path, $prefix . '/' ) !== 0 ) {
            return;
        }

        $slug = sanitize_text_field( rawurldecode( substr( $path, strlen( $prefix ) + 1 ) ) );
        if ( '' === $slug || strpos( $slug, '/' ) !== false || ! self::is_allowed_filename( $slug ) ) {
            return;
        }

        $map       = self::get_map();
        $root      = self::get_root_path();
        $abs_file  = false;
        $rel_found = '';

        if ( isset( $map[ $slug ] ) ) {
            $candidate = realpath( $root . '/' . ltrim( (string) $map[ $slug ], '/' ) );
            if ( false !== $candidate && is_file( $candidate ) && self::is_inside_uploads_abs( $candidate ) ) {
                $abs_file  = wp_normalize_path( $candidate );
                $rel_found = (string) $map[ $slug ];
            }
        }

        if ( false === $abs_file ) {
            $uploads_rel      = self::get_uploads_rel_root();
            $def_folder       = trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? $uploads_rel ) ), '/' );
            $direct_candidate = realpath( $root . '/' . $def_folder . '/' . $slug );
            if ( false !== $direct_candidate && is_file( $direct_candidate ) && self::is_inside_uploads_abs( $direct_candidate ) ) {
                $abs_file  = wp_normalize_path( $direct_candidate );
                $rel_found = substr( $abs_file, strlen( $root ) + 1 );
            }
        }

        if ( false === $abs_file || ! is_readable( $abs_file ) ) {
            return;
        }

        $filename = self::utf8_basename( $abs_file );
        if ( ! self::is_allowed_filename( $filename ) ) {
            return;
        }

        if ( ! isset( $map[ $slug ] ) && '' !== $rel_found ) {
            self::register_or_get_slug( $rel_found );
        }

        $filetype  = wp_check_filetype( $abs_file, class_exists( 'JZM_Docs_File_Manager' ) ? JZM_Docs_File_Manager::get_allowed_mime_types() : null );
        $mime_type = ! empty( $filetype['type'] ) ? $filetype['type'] : 'application/octet-stream';

        $filesize_raw = filesize( $abs_file );
        $filesize     = false !== $filesize_raw ? (int) $filesize_raw : 0;

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress page-cache opt-out constant.
            define( 'DONOTCACHEPAGE', true );
        }

        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        $ascii_fallback = preg_replace( '/[^A-Za-z0-9._-]/', '_', $filename );
        if ( '' === $ascii_fallback || null === $ascii_fallback ) {
            $ascii_fallback = 'document';
        }

        header( 'Content-Type: ' . $mime_type );
        header( 'Content-Disposition: inline; filename="' . $ascii_fallback . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
        header( 'Accept-Ranges: bytes' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'X-Robots-Tag: noarchive' );

        $mtime_raw     = filemtime( $abs_file );
        $mtime         = false !== $mtime_raw ? (int) $mtime_raw : time();
        $last_modified = gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT';
        $etag          = '"' . md5( $abs_file . '|' . $filesize . '|' . $mtime ) . '"';

        header( 'Cache-Control: public, max-age=86400' );
        header( 'Last-Modified: ' . $last_modified );
        header( 'ETag: ' . $etag );

        $if_none_match     = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) : '';
        $if_modified_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) ) : '';

        if ( $if_none_match === $etag || ( '' === $if_none_match && $if_modified_since === $last_modified ) ) {
            status_header( 304 );
            exit;
        }

        $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        if ( 'HEAD' === $request_method ) {
            status_header( 200 );
            header( 'Content-Length: ' . $filesize );
            exit;
        }

        $start  = 0;
        $end    = $filesize > 0 ? $filesize - 1 : 0;
        $length = $filesize;

        $http_range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
        if ( '' !== $http_range && $filesize > 0 && preg_match( '/bytes=\s*(\d*)-(\d*)/i', $http_range, $matches ) ) {
            if ( '' === $matches[1] && '' !== $matches[2] ) {
                $suffix = (int) $matches[2];
                $start  = max( 0, $filesize - $suffix );
            } else {
                $start = (int) $matches[1];
                if ( '' !== $matches[2] ) {
                    $end = (int) $matches[2];
                }
            }

            if ( $start > $end || $start >= $filesize || $end >= $filesize ) {
                status_header( 416 );
                header( 'Content-Range: bytes */' . $filesize );
                exit;
            }

            $length = $end - $start + 1;
            status_header( 206 );
            header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $filesize );
            header( 'Content-Length: ' . $length );
            $this->stream_file_range( $abs_file, $start, $length );
            exit;
        }

        status_header( 200 );
        header( 'Content-Length: ' . $filesize );
        $this->stream_file_range( $abs_file, 0, $filesize );
        exit;
    }

    public function ajax_translit_existing_file() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'jzm-docs-for-elementor' ) ), 403 );
        }

        $rel_path = isset( $_POST['path'] ) ? trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ), '/' ) : '';
        $root     = self::get_root_path();
        $abs_old  = realpath( $root . '/' . $rel_path );

        if ( false === $abs_old || ! is_file( $abs_old ) || ! self::is_inside_uploads_abs( $abs_old ) ) {
            wp_send_json_error( array( 'message' => __( 'File not found or outside the uploads directory.', 'jzm-docs-for-elementor' ) ), 403 );
        }

        $abs_old_norm = wp_normalize_path( $abs_old );
        $rel_path     = substr( $abs_old_norm, strlen( $root ) + 1 );
        $old_name     = self::utf8_basename( $abs_old_norm );

        if ( ! self::is_allowed_filename( $old_name ) ) {
            wp_send_json_error( array( 'message' => __( 'This file type cannot be renamed.', 'jzm-docs-for-elementor' ) ), 403 );
        }

        $new_name = self::transliterate_filename( $old_name );
        if ( $old_name === $new_name ) {
            wp_send_json_success( array(
                'message' => __( 'Filename is already transliterated.', 'jzm-docs-for-elementor' ),
                'newPath' => $rel_path,
            ) );
        }

        $dir_abs = dirname( $abs_old_norm );
        if ( file_exists( $dir_abs . '/' . $new_name ) ) {
            $pos  = strrpos( $new_name, '.' );
            $base = ( false !== $pos ) ? substr( $new_name, 0, $pos ) : $new_name;
            $ext  = ( false !== $pos ) ? substr( $new_name, $pos ) : '';
            $i    = 2;
            while ( file_exists( $dir_abs . '/' . $base . '_' . $i . $ext ) ) {
                $i++;
            }
            $new_name = $base . '_' . $i . $ext;
        }

        $orig_pos   = strrpos( $old_name, '.' );
        $orig_title = ( false !== $orig_pos && $orig_pos > 0 ) ? substr( $old_name, 0, $orig_pos ) : $old_name;
        if ( '' === self::get_original_title( $rel_path ) ) {
            self::save_original_title( $rel_path, $orig_title );
        }

        $abs_new = $dir_abs . '/' . $new_name;
        $fs      = self::get_fs();
        if ( ! $fs || ! $fs->move( $abs_old_norm, $abs_new, false ) ) {
            wp_send_json_error( array( 'message' => __( 'Failed to rename the file.', 'jzm-docs-for-elementor' ) ) );
        }

        $new_rel = substr( wp_normalize_path( $abs_new ), strlen( $root ) + 1 );
        self::sync_on_rename( $rel_path, $new_rel );

        wp_send_json_success( array(
            'message'  => sprintf(
                /* translators: %s: transliterated filename */
                __( 'Transliterated: %s', 'jzm-docs-for-elementor' ),
                $new_name
            ),
            'newPath'  => $new_rel,
            'shortUrl' => self::get_short_url( $new_rel ),
        ) );
    }

    public function ajax_sync_all_short_links() {
        check_ajax_referer( 'jzmdocs_settings_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'jzm-docs-for-elementor' ) ), 403 );
        }

        $root        = self::get_root_path();
        $uploads_rel = self::get_uploads_rel_root();
        $settings    = JZM_Docs_Plugin::get_settings();
        $def_dir     = trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? $uploads_rel ) ), '/' );
        $def_abs     = realpath( $root . '/' . $def_dir );

        $sig_index    = self::get_sig_index_map();
        $seen_pdfs    = array();
        $sig_changed  = false;

        if ( false !== $def_abs && is_dir( $def_abs ) && self::is_inside_uploads_abs( $def_abs ) ) {
            try {
                $dir_iter = new RecursiveDirectoryIterator( $def_abs, FilesystemIterator::SKIP_DOTS );
                $iterator = new RecursiveIteratorIterator( $dir_iter, RecursiveIteratorIterator::SELF_FIRST );
                foreach ( $iterator as $file_info ) {
                    if ( $file_info->isFile() && ! $file_info->isLink() ) {
                        $fname = $file_info->getFilename();
                        if ( self::is_allowed_filename( $fname ) ) {
                            $full_norm = wp_normalize_path( $file_info->getPathname() );
                            if ( self::is_inside_uploads_abs( $full_norm ) && strpos( $full_norm, $root . '/' ) === 0 ) {
                                $rel_item = substr( $full_norm, strlen( $root ) + 1 );
                                self::register_or_get_slug( $rel_item );
                                if ( 'pdf' === strtolower( (string) pathinfo( $fname, PATHINFO_EXTENSION ) ) && class_exists( 'JZM_Docs_PDF_Sig_Parser' ) ) {
                                    $seen_pdfs[ $rel_item ] = true;
                                    $sig_info               = JZM_Docs_PDF_Sig_Parser::parse_file( $full_norm );
                                    $has_sig                = ! empty( $sig_info['has_signature'] ) ? 1 : 0;
                                    if ( ! isset( $sig_index[ $rel_item ] ) || (int) $sig_index[ $rel_item ] !== $has_sig ) {
                                        $sig_index[ $rel_item ] = $has_sig;
                                        $sig_changed            = true;
                                    }
                                }
                            }
                        }
                    }
                }
            } catch ( Exception $e ) {
                // Skip unreadable subdirectories silently during index scan.
            }
        }

        foreach ( array_keys( $sig_index ) as $indexed_rel ) {
            if ( ! isset( $seen_pdfs[ $indexed_rel ] ) ) {
                unset( $sig_index[ $indexed_rel ] );
                $sig_changed = true;
            }
        }
        if ( $sig_changed ) {
            self::$sig_index_cache = $sig_index;
            update_option( self::OPTION_SIG_INDEX, $sig_index, false );
        }

        $map     = self::get_map();
        $synced  = 0;
        $cleaned = 0;
        $changed = false;

        foreach ( $map as $slug => $rel_path ) {
            $abs = realpath( $root . '/' . ltrim( (string) $rel_path, '/' ) );
            if ( false !== $abs && is_file( $abs ) && self::is_inside_uploads_abs( $abs ) && self::is_allowed_filename( self::utf8_basename( $abs ) ) ) {
                $synced++;
            } else {
                unset( $map[ $slug ] );
                $cleaned++;
                $changed = true;
            }
        }

        if ( $changed ) {
            self::save_map( $map );
        }

        self::rebuild_all_usage_map();
        self::clear_dashboard_cache();

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: 1: number of indexed short links, 2: number of removed stale entries */
                __( 'Done! Indexed short links: %1$d (removed stale entries: %2$d).', 'jzm-docs-for-elementor' ),
                $synced,
                $cleaned
            ),
        ) );
    }

    private static function remap_path_keyed_option( $option_name, $old_rel, $new_rel, &$cache_ref ) {
        $map = get_option( $option_name, array() );
        if ( ! is_array( $map ) || empty( $map ) ) {
            return;
        }
        $changed = false;
        $new_map = array();
        foreach ( $map as $stored_rel => $val ) {
            if ( $stored_rel === $old_rel ) {
                $new_map[ $new_rel ] = $val;
                $changed             = true;
            } elseif ( strpos( $stored_rel, $old_rel . '/' ) === 0 ) {
                $updated_rel             = $new_rel . substr( $stored_rel, strlen( $old_rel ) );
                $new_map[ $updated_rel ] = $val;
                $changed                 = true;
            } else {
                $new_map[ $stored_rel ] = $val;
            }
        }
        if ( $changed ) {
            $cache_ref = $new_map;
            update_option( $option_name, $new_map, false );
        }
    }

    private static function delete_from_path_keyed_option( $option_name, $deleted_rel, &$cache_ref ) {
        $map = get_option( $option_name, array() );
        if ( ! is_array( $map ) || empty( $map ) ) {
            return;
        }
        $changed = false;
        foreach ( $map as $stored_rel => $val ) {
            if ( $stored_rel === $deleted_rel || strpos( $stored_rel, $deleted_rel . '/' ) === 0 ) {
                unset( $map[ $stored_rel ] );
                $changed = true;
            }
        }
        if ( $changed ) {
            $cache_ref = $map;
            update_option( $option_name, $map, false );
        }
    }

    public static function url_to_relative_path( $url ) {
        $url = trim( (string) $url );
        if ( '' === $url || 0 === strpos( $url, '#' ) || 0 === strpos( $url, 'mailto:' ) || 0 === strpos( $url, 'tel:' ) ) {
            return '';
        }
        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $url_host  = wp_parse_url( $url, PHP_URL_HOST );
        if ( is_string( $url_host ) && '' !== $url_host && is_string( $site_host ) && '' !== $site_host && strtolower( $url_host ) !== strtolower( $site_host ) ) {
            return '';
        }
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! is_string( $path ) || '' === $path ) {
            return '';
        }
        $path        = rawurldecode( trim( $path, '/' ) );
        $home_parsed = wp_parse_url( home_url(), PHP_URL_PATH );
        $home_path   = is_string( $home_parsed ) ? trim( $home_parsed, '/' ) : '';
        if ( '' !== $home_path && strpos( $path, $home_path . '/' ) === 0 ) {
            $path = substr( $path, strlen( $home_path ) + 1 );
        }
        return self::resolve_to_relative_path( $path );
    }

    public function ajax_track_click() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public frontend sendBeacon click counter safe with full-page caching.
        $raw_url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
        if ( '' === $raw_url ) {
            status_header( 204 );
            exit;
        }
        $rel_path = self::url_to_relative_path( $raw_url );
        if ( '' !== $rel_path && self::is_inside_default_folder( $rel_path ) ) {
            self::increment_click( $rel_path );
        }
        status_header( 204 );
        exit;
    }

    public function on_elementor_after_save( $post_id, $editor_data ) {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }
        $found_paths = array();
        self::extract_widget_links_recursive( $editor_data, $found_paths );

        $map = self::get_usage_map();
        $map = self::remove_post_from_usage_map( $map, (int) $post_id );

        foreach ( array_unique( $found_paths ) as $rel_path ) {
            if ( self::is_inside_default_folder( $rel_path ) ) {
                if ( ! isset( $map[ $rel_path ] ) || ! is_array( $map[ $rel_path ] ) ) {
                    $map[ $rel_path ] = array();
                }
                if ( ! in_array( (int) $post_id, $map[ $rel_path ], true ) ) {
                    $map[ $rel_path ][] = (int) $post_id;
                }
            }
        }

        self::$usage_cache = $map;
        update_option( self::OPTION_USAGE_MAP, $map, false );
        self::clear_dashboard_cache();
    }

    public function on_delete_post( $post_id ) {
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        $map = get_option( self::OPTION_USAGE_MAP, null );
        if ( ! is_array( $map ) || empty( $map ) ) {
            return;
        }
        $map               = self::remove_post_from_usage_map( $map, (int) $post_id );
        self::$usage_cache = $map;
        update_option( self::OPTION_USAGE_MAP, $map, false );
        self::clear_dashboard_cache();
    }

    private static function remove_post_from_usage_map( $map, $post_id ) {
        foreach ( $map as $rel => $post_ids ) {
            if ( is_array( $post_ids ) ) {
                $filtered = array_values( array_diff( array_map( 'intval', $post_ids ), array( (int) $post_id ) ) );
                if ( empty( $filtered ) ) {
                    unset( $map[ $rel ] );
                } else {
                    $map[ $rel ] = $filtered;
                }
            }
        }
        return $map;
    }

    private static function extract_widget_links_recursive( $elements, &$found_paths ) {
        if ( ! is_array( $elements ) ) {
            return;
        }
        $widget_types = self::get_tracked_widget_types();
        foreach ( $elements as $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }
            if ( isset( $el['widgetType'] ) && in_array( $el['widgetType'], $widget_types, true ) && ! empty( $el['settings']['items'] ) && is_array( $el['settings']['items'] ) ) {
                foreach ( $el['settings']['items'] as $item ) {
                    $url = $item['link']['url'] ?? '';
                    if ( '' !== $url ) {
                        $rel = self::url_to_relative_path( $url );
                        if ( '' !== $rel ) {
                            $found_paths[] = $rel;
                        }
                    }
                }
            }
            if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
                self::extract_widget_links_recursive( $el['elements'], $found_paths );
            }
        }
    }

    public static function rebuild_all_usage_map() {
        global $wpdb;
        $map          = array();
        $widget_types = self::get_tracked_widget_types();
        $seen_posts   = array();

        foreach ( $widget_types as $wtype ) {
            $like_val = '%' . $wpdb->esc_like( $wtype ) . '%';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scanning Elementor JSON meta across posts to build cached usage index.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT pm.post_id, pm.meta_value
                     FROM {$wpdb->postmeta} pm
                     INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                     WHERE pm.meta_key = %s
                       AND p.post_type NOT IN ('revision', 'attachment')
                       AND p.post_status IN ('publish', 'private', 'draft', 'future')
                       AND pm.meta_value LIKE %s",
                    '_elementor_data',
                    $like_val
                )
            );

            if ( ! is_array( $rows ) ) {
                continue;
            }

            foreach ( $rows as $row ) {
                $post_id = (int) $row->post_id;
                if ( isset( $seen_posts[ $post_id ] ) ) {
                    continue;
                }
                $seen_posts[ $post_id ] = true;

                $data = json_decode( (string) $row->meta_value, true );
                if ( ! is_array( $data ) ) {
                    continue;
                }
                $found = array();
                self::extract_widget_links_recursive( $data, $found );
                foreach ( array_unique( $found ) as $rel_path ) {
                    if ( self::is_inside_default_folder( $rel_path ) ) {
                        if ( ! isset( $map[ $rel_path ] ) ) {
                            $map[ $rel_path ] = array();
                        }
                        if ( ! in_array( $post_id, $map[ $rel_path ], true ) ) {
                            $map[ $rel_path ][] = $post_id;
                        }
                    }
                }
            }
        }

        self::$usage_cache = $map;
        update_option( self::OPTION_USAGE_MAP, $map, false );
        return $map;
    }
}