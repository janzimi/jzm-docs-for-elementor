<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_Dashboard {

    const TRANSIENT_KEY = 'jzmdocs_dashboard_stats';

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_jzmdocs_refresh_dashboard', array( $this, 'handle_refresh' ) );
        add_action( 'update_option_jzmdocs_settings', array( __CLASS__, 'clear_cache' ) );
    }

    public static function clear_cache() {
        delete_transient( self::TRANSIENT_KEY );
    }

    public function enqueue_assets( $hook ) {
        if ( 'index.php' !== $hook || ! current_user_can( 'upload_files' ) ) {
            return;
        }

        wp_enqueue_style(
            'jzmdocs-dashboard',
            JZMDOCS_URL . 'assets/css/dashboard.css',
            array(),
            JZMDOCS_VERSION
        );
    }

    public function register_widget() {
        if ( ! current_user_can( 'upload_files' ) ) {
            return;
        }

        wp_add_dashboard_widget(
            'jzmdocs_dashboard_widget',
            __( 'Site Documents (JZM Docs)', 'jzm-docs-for-elementor' ),
            array( $this, 'render_widget' )
        );
    }

    public function handle_refresh() {
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'jzm-docs-for-elementor' ) );
        }
        check_admin_referer( 'jzmdocs_refresh_dashboard' );

        self::clear_cache();
        wp_safe_redirect( admin_url( 'index.php' ) );
        exit;
    }

    private function get_root_path() {
        $real = realpath( ABSPATH );
        return untrailingslashit( wp_normalize_path( false !== $real ? $real : ABSPATH ) );
    }

    private function get_uploads_root_path() {
        $uploads = wp_upload_dir();
        $basedir = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
        $real    = realpath( $basedir );
        return untrailingslashit( wp_normalize_path( false !== $real ? $real : $basedir ) );
    }

    private function get_uploads_rel_root() {
        $root         = $this->get_root_path();
        $uploads_root = $this->get_uploads_root_path();
        if ( strpos( $uploads_root . '/', $root . '/' ) === 0 ) {
            return substr( $uploads_root, strlen( $root ) + 1 );
        }
        return 'wp-content/uploads';
    }

    private function is_inside_uploads_abs( $abs_path ) {
        $uploads_root = $this->get_uploads_root_path();
        $norm         = untrailingslashit( wp_normalize_path( (string) $abs_path ) );
        return ( $norm === $uploads_root || strpos( $norm . '/', $uploads_root . '/' ) === 0 );
    }

    private function get_allowed_extensions() {
        $mimes = class_exists( 'JZM_Docs_File_Manager' )
            ? JZM_Docs_File_Manager::get_allowed_mime_types()
            : array( 'pdf' => 'application/pdf' );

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

    private function get_folder_stats() {
        $cached = get_transient( self::TRANSIENT_KEY );
        if ( is_array( $cached ) && isset( $cached['total_files'] ) ) {
            return $cached;
        }

        $stats = array(
            'total_files'    => 0,
            'total_size'     => 0,
            'pdf_total'      => 0,
            'pdf_signed'     => 0,
            'pdf_unsigned'   => 0,
            'pdf_unchecked'  => 0,
            'unused_files'   => 0,
            'needs_translit' => 0,
            'updated_at'     => wp_date( 'H:i' ),
        );

        $settings    = JZM_Docs_Plugin::get_settings();
        $root        = $this->get_root_path();
        $uploads_rel = $this->get_uploads_rel_root();
        $def_folder  = trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? $uploads_rel ) ), '/' );
        if ( '' === $def_folder || ( strtolower( $def_folder ) !== strtolower( $uploads_rel ) && strpos( strtolower( $def_folder ), strtolower( $uploads_rel ) . '/' ) !== 0 ) ) {
            $def_folder = $uploads_rel;
        }

        $def_abs = realpath( $root . '/' . $def_folder );
        if ( false === $def_abs || ! is_dir( $def_abs ) || ! $this->is_inside_uploads_abs( $def_abs ) ) {
            set_transient( self::TRANSIENT_KEY, $stats, HOUR_IN_SECONDS );
            return $stats;
        }

        $allowed_exts = $this->get_allowed_extensions();
        $sig_index    = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::get_sig_index_map() : array();
        $usage_map    = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::get_usage_map() : array();

        try {
            $dir_iter = new RecursiveDirectoryIterator( $def_abs, FilesystemIterator::SKIP_DOTS );
            $iterator = new RecursiveIteratorIterator( $dir_iter, RecursiveIteratorIterator::SELF_FIRST );

            foreach ( $iterator as $file_info ) {
                if ( ! $file_info->isFile() || $file_info->isLink() ) {
                    continue;
                }

                $fname = $file_info->getFilename();
                if ( '' === $fname || '.' === $fname[0] ) {
                    continue;
                }

                $ext = strtolower( (string) pathinfo( $fname, PATHINFO_EXTENSION ) );
                if ( '' === $ext || ! in_array( $ext, $allowed_exts, true ) ) {
                    continue;
                }

                $full_norm = wp_normalize_path( $file_info->getPathname() );
                if ( ! $this->is_inside_uploads_abs( $full_norm ) || strpos( $full_norm, $root . '/' ) !== 0 ) {
                    continue;
                }

                $rel_path = substr( $full_norm, strlen( $root ) + 1 );

                $stats['total_files']++;
                $stats['total_size'] += (int) $file_info->getSize();

                if ( empty( $usage_map[ $rel_path ] ) ) {
                    $stats['unused_files']++;
                }

                if ( class_exists( 'JZM_Docs_Short_Links' ) && JZM_Docs_Short_Links::needs_translit( $fname ) ) {
                    $stats['needs_translit']++;
                }

                if ( 'pdf' === $ext ) {
                    $stats['pdf_total']++;
                    if ( array_key_exists( $rel_path, $sig_index ) ) {
                        if ( ! empty( $sig_index[ $rel_path ] ) ) {
                            $stats['pdf_signed']++;
                        } else {
                            $stats['pdf_unsigned']++;
                        }
                    } else {
                        $stats['pdf_unchecked']++;
                    }
                }
            }
        } catch ( Exception $e ) {
            // Skip unreadable subdirectories silently.
        }

        set_transient( self::TRANSIENT_KEY, $stats, HOUR_IN_SECONDS );
        return $stats;
    }

    private function utf8_basename( $path ) {
        $path = trim( wp_normalize_path( (string) $path ), '/' );
        $pos  = strrpos( $path, '/' );
        return ( false === $pos ) ? $path : substr( $path, $pos + 1 );
    }

    private function build_item_url( $rel_path, $use_short_links ) {
        if ( $use_short_links && class_exists( 'JZM_Docs_Short_Links' ) ) {
            return JZM_Docs_Short_Links::get_short_url( $rel_path );
        }
        $segments = explode( '/', trim( (string) $rel_path, '/' ) );
        return site_url( '/' . implode( '/', array_map( 'rawurlencode', $segments ) ) );
    }

    private function get_top_downloads( $clicks_map, $use_short_links, $limit = 5 ) {
        if ( ! is_array( $clicks_map ) || empty( $clicks_map ) ) {
            return array();
        }

        $filtered = array();
        foreach ( $clicks_map as $rel_path => $count ) {
            $cnt = (int) $count;
            if ( $cnt > 0 ) {
                $filtered[ (string) $rel_path ] = $cnt;
            }
        }

        if ( empty( $filtered ) ) {
            return array();
        }

        arsort( $filtered, SORT_NUMERIC );
        $top_slice = array_slice( $filtered, 0, $limit, true );
        $items     = array();

        foreach ( $top_slice as $rel_path => $count ) {
            $fname   = $this->utf8_basename( $rel_path );
            $dot_pos = strrpos( $fname, '.' );
            $no_ext  = ( false !== $dot_pos && $dot_pos > 0 ) ? substr( $fname, 0, $dot_pos ) : $fname;
            $title   = class_exists( 'JZM_Docs_Short_Links' )
                ? JZM_Docs_Short_Links::get_original_title( $rel_path, $no_ext )
                : $no_ext;

            $items[] = array(
                'title'  => $title,
                'url'    => $this->build_item_url( $rel_path, $use_short_links ),
                'clicks' => $count,
            );
        }

        return $items;
    }

    public function render_widget() {
        $settings        = JZM_Docs_Plugin::get_settings();
        $use_short_links = ( $settings['use_short_links'] ?? 'yes' ) === 'yes';
        $short_prefix    = trim( (string) ( $settings['short_link_prefix'] ?? 'docs' ), '/' );
        $short_count     = class_exists( 'JZM_Docs_Short_Links' ) ? count( JZM_Docs_Short_Links::get_map() ) : 0;

        $stats     = $this->get_folder_stats();
        $size_text = $stats['total_size'] > 0
            ? (string) size_format( $stats['total_size'], 1 )
            : __( '0 B', 'jzm-docs-for-elementor' );

        $weekly_raw = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::get_weekly_clicks_map() : array();
        $all_raw    = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::get_clicks_map() : array();

        $top_week = $this->get_top_downloads( $weekly_raw, $use_short_links, 5 );
        $top_all  = $this->get_top_downloads( $all_raw, $use_short_links, 5 );

        $refresh_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=jzmdocs_refresh_dashboard' ),
            'jzmdocs_refresh_dashboard'
        );
        ?>
        <div class="jzmdocs-dash">
            <div class="jzmdocs-dash-grid">
                <div class="jzmdocs-dash-stat">
                    <span class="jzmdocs-dash-stat-val"><?php echo esc_html( (string) $stats['total_files'] ); ?></span>
                    <span class="jzmdocs-dash-stat-lbl">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: formatted total size of files */
                                __( 'Total files (%s)', 'jzm-docs-for-elementor' ),
                                $size_text
                            )
                        );
                        ?>
                    </span>
                </div>
                <div class="jzmdocs-dash-stat is-good">
                    <span class="jzmdocs-dash-stat-val"><?php echo esc_html( (string) $stats['pdf_signed'] ); ?></span>
                    <span class="jzmdocs-dash-stat-lbl"><?php esc_html_e( 'Signed PDFs', 'jzm-docs-for-elementor' ); ?></span>
                </div>
                <div class="jzmdocs-dash-stat is-muted">
                    <span class="jzmdocs-dash-stat-val"><?php echo esc_html( (string) $stats['pdf_unsigned'] ); ?></span>
                    <span class="jzmdocs-dash-stat-lbl"><?php esc_html_e( 'Unsigned PDFs', 'jzm-docs-for-elementor' ); ?></span>
                </div>
                <div class="jzmdocs-dash-stat <?php echo $stats['unused_files'] > 0 ? 'is-warn' : ''; ?>">
                    <span class="jzmdocs-dash-stat-val"><?php echo esc_html( (string) $stats['unused_files'] ); ?></span>
                    <span class="jzmdocs-dash-stat-lbl"><?php esc_html_e( 'Unused', 'jzm-docs-for-elementor' ); ?></span>
                </div>
            </div>

            <div class="jzmdocs-dash-meta-row">
                <span>
                    <?php esc_html_e( 'Short links', 'jzm-docs-for-elementor' ); ?> <code>/<?php echo esc_html( $short_prefix ); ?>/</code>:
                    <strong>
                        <?php
                        if ( $use_short_links ) {
                            echo esc_html(
                                sprintf(
                                    /* translators: %d: number of indexed short links */
                                    __( 'on (%d)', 'jzm-docs-for-elementor' ),
                                    $short_count
                                )
                            );
                        } else {
                            esc_html_e( 'off', 'jzm-docs-for-elementor' );
                        }
                        ?>
                    </strong>
                </span>
                <?php if ( $stats['needs_translit'] > 0 ) : ?>
                    <span class="jzmdocs-dash-badge-warn">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %d: number of files needing transliteration */
                                __( 'Needs transliteration: %d', 'jzm-docs-for-elementor' ),
                                (int) $stats['needs_translit']
                            )
                        );
                        ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ( $stats['pdf_unchecked'] > 0 ) : ?>
                <p class="jzmdocs-dash-note">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %d: number of PDF files not yet scanned for digital signatures */
                            _n(
                                '%d more PDF has not been checked for a digital signature.',
                                '%d more PDFs have not been checked for digital signatures.',
                                (int) $stats['pdf_unchecked'],
                                'jzm-docs-for-elementor'
                            ),
                            (int) $stats['pdf_unchecked']
                        )
                    );
                    ?>
                    <?php if ( current_user_can( 'manage_options' ) ) : ?>
                        <?php
                        echo wp_kses(
                            sprintf(
                                /* translators: %s: link to plugin settings page */
                                __( 'Click "Sync" in the <a href="%s">plugin settings</a>.', 'jzm-docs-for-elementor' ),
                                esc_url( admin_url( 'admin.php?page=jzmdocs-settings' ) )
                            ),
                            array( 'a' => array( 'href' => array() ) )
                        );
                        ?>
                    <?php endif; ?>
                </p>
            <?php endif; ?>

            <div class="jzmdocs-dash-tabs">
                <input type="radio" name="jzmdocs_dash_tab" id="jzmdocs-dash-tab-week" class="jzmdocs-dash-radio" checked />
                <input type="radio" name="jzmdocs_dash_tab" id="jzmdocs-dash-tab-all" class="jzmdocs-dash-radio" />

                <div class="jzmdocs-dash-tab-bar">
                    <span class="jzmdocs-dash-section-title"><?php esc_html_e( 'Top downloads', 'jzm-docs-for-elementor' ); ?></span>
                    <div class="jzmdocs-dash-tab-btns">
                        <label for="jzmdocs-dash-tab-week" class="jzmdocs-dash-tab-lbl"><?php esc_html_e( 'Last 7 days', 'jzm-docs-for-elementor' ); ?></label>
                        <label for="jzmdocs-dash-tab-all" class="jzmdocs-dash-tab-lbl"><?php esc_html_e( 'All time', 'jzm-docs-for-elementor' ); ?></label>
                    </div>
                </div>

                <div class="jzmdocs-dash-tab-panel jzmdocs-dash-panel-week">
                    <?php $this->render_top_list( $top_week, __( 'No downloads recorded in the last 7 days.', 'jzm-docs-for-elementor' ) ); ?>
                </div>

                <div class="jzmdocs-dash-tab-panel jzmdocs-dash-panel-all">
                    <?php $this->render_top_list( $top_all, __( 'Download statistics are empty.', 'jzm-docs-for-elementor' ) ); ?>
                </div>
            </div>

            <div class="jzmdocs-dash-footer">
                <div class="jzmdocs-dash-actions">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=jzmdocs-file-manager' ) ); ?>" class="button button-primary button-small"><?php esc_html_e( 'File Manager', 'jzm-docs-for-elementor' ); ?></a>
                    <?php if ( current_user_can( 'manage_options' ) ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=jzmdocs-settings' ) ); ?>" class="button button-secondary button-small"><?php esc_html_e( 'Settings', 'jzm-docs-for-elementor' ); ?></a>
                    <?php endif; ?>
                </div>
                <a href="<?php echo esc_url( $refresh_url ); ?>" class="jzmdocs-dash-refresh" title="<?php esc_attr_e( 'Refresh folder summary', 'jzm-docs-for-elementor' ); ?>">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: time of last dashboard stats refresh */
                            __( 'Updated at %s ↻', 'jzm-docs-for-elementor' ),
                            (string) $stats['updated_at']
                        )
                    );
                    ?>
                </a>
            </div>
        </div>
        <?php
    }

    private function render_top_list( $items, $empty_text ) {
        if ( empty( $items ) ) {
            echo '<p class="jzmdocs-dash-empty">' . esc_html( $empty_text ) . '</p>';
            return;
        }
        echo '<ul class="jzmdocs-dash-top-list">';
        foreach ( $items as $item ) {
            echo '<li class="jzmdocs-dash-top-item">'
                . '<a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener" class="jzmdocs-dash-top-link">'
                . esc_html( $item['title'] )
                . '</a>'
                . '<span class="jzmdocs-dash-top-count">' . esc_html( (string) $item['clicks'] ) . '</span>'
                . '</li>';
        }
        echo '</ul>';
    }
}