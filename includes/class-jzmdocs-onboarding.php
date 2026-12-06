<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_Onboarding {

    const REDIRECT_TRANSIENT = 'jzmdocs_activation_redirect';

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_admin_page' ), 25 );
        add_action( 'admin_head', array( $this, 'hide_welcome_submenu' ) );
        add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_jzmdocs_onboarding_save', array( $this, 'handle_save' ) );
        add_action( 'admin_post_jzmdocs_onboarding_skip', array( $this, 'handle_skip' ) );
    }

    public static function on_activate() {
        if ( false !== get_option( 'jzmdocs_settings' ) ) {
            return;
        }
        set_transient( self::REDIRECT_TRANSIENT, 1, 60 );
    }

    public function register_admin_page() {
        add_submenu_page(
            'jzmdocs-file-manager',
            __( 'Quick Start — JZM Docs for Elementor', 'jzm-docs-for-elementor' ),
            __( 'Quick Start', 'jzm-docs-for-elementor' ),
            'manage_options',
            'jzmdocs-welcome',
            array( $this, 'render_page' )
        );
    }

    public function hide_welcome_submenu() {
        remove_submenu_page( 'jzmdocs-file-manager', 'jzmdocs-welcome' );
    }

    public function maybe_redirect() {
        if ( ! get_transient( self::REDIRECT_TRANSIENT ) ) {
            return;
        }
        delete_transient( self::REDIRECT_TRANSIENT );

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( is_network_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking WordPress core bulk activation flag.
        if ( isset( $_GET['activate-multi'] ) ) {
            return;
        }
        if ( false !== get_option( 'jzmdocs_settings' ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=jzmdocs-welcome' ) );
        exit;
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( (string) $hook, 'jzmdocs-welcome' ) === false ) {
            return;
        }

        if ( file_exists( JZMDOCS_PATH . 'assets/icons/janzimi-icons/style.css' ) ) {
            wp_enqueue_style(
                'jzmdocs-janzimi-icons',
                JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css',
                array(),
                JZMDOCS_VERSION
            );
        }

        wp_enqueue_style(
            'jzmdocs-onboarding',
            JZMDOCS_URL . 'assets/css/onboarding.css',
            array(),
            JZMDOCS_VERSION
        );
    }

    private function maybe_create_docs_folder( $sanitized_folder ) {
        $uploads      = wp_upload_dir();
        $basedir      = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
        $uploads_real = realpath( $basedir );
        $root_real    = realpath( ABSPATH );

        if ( false === $uploads_real || false === $root_real ) {
            return;
        }

        $root_norm    = untrailingslashit( wp_normalize_path( $root_real ) );
        $uploads_norm = untrailingslashit( wp_normalize_path( $uploads_real ) );
        $uploads_rel  = ( strpos( $uploads_norm . '/', $root_norm . '/' ) === 0 )
            ? substr( $uploads_norm, strlen( $root_norm ) + 1 )
            : 'wp-content/uploads';

        $clean_folder = trim( wp_normalize_path( (string) $sanitized_folder ), '/' );
        if ( strpos( strtolower( $clean_folder ), strtolower( $uploads_rel ) . '/' ) === 0 ) {
            $sub_part = substr( $clean_folder, strlen( $uploads_rel ) + 1 );
            if ( '' !== $sub_part && strpos( $sub_part, '..' ) === false ) {
                wp_mkdir_p( $uploads_norm . '/' . $sub_part );
            }
        }
    }

    public function handle_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'jzm-docs-for-elementor' ) );
        }
        check_admin_referer( 'jzmdocs_onboarding_save_action', 'jzmdocs_onboarding_nonce' );

        $defaults = JZM_Docs_Plugin::get_defaults();
        $merged   = $defaults;

        $preset = isset( $_POST['icon_style_preset'] ) ? sanitize_key( wp_unslash( $_POST['icon_style_preset'] ) ) : 'rib';
        if ( ! in_array( $preset, array( 'rib', 'rou', 'sol' ), true ) ) {
            $preset = 'rib';
        }

        $merged['default_folder']    = isset( $_POST['default_folder'] ) ? sanitize_text_field( wp_unslash( $_POST['default_folder'] ) ) : 'wp-content/uploads/docs';
        $merged['use_short_links']   = ! empty( $_POST['use_short_links'] ) ? 'yes' : 'no';
        $merged['short_link_prefix'] = isset( $_POST['short_link_prefix'] ) ? sanitize_title( wp_unslash( $_POST['short_link_prefix'] ) ) : 'docs';
        $merged['auto_parse_pdf']    = ! empty( $_POST['auto_parse_pdf'] ) ? 'yes' : 'no';
        $merged['restrict_wp_media'] = ! empty( $_POST['restrict_wp_media'] ) ? 'yes' : 'no';
        $merged['icon_style_preset'] = $preset;

        foreach ( array( 'cert', 'pdf', 'doc', 'xls', 'ppt', 'zip', 'file' ) as $type ) {
            $merged[ 'icon_' . $type ] = 'jzm-icon jzm-icon-' . $type . '-st-' . $preset;
        }

        $sanitized = class_exists( 'JZM_Docs_Settings' )
            ? JZM_Docs_Settings::get_instance()->sanitize_settings( $merged )
            : $merged;

        update_option( 'jzmdocs_settings', $sanitized, true );
        JZM_Docs_Plugin::clear_settings_cache();
        $this->maybe_create_docs_folder( $sanitized['default_folder'] ?? '' );

        if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
            JZM_Docs_Short_Links::clear_dashboard_cache();
        }

        wp_safe_redirect( admin_url( 'admin.php?page=jzmdocs-file-manager' ) );
        exit;
    }

    public function handle_skip() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'jzm-docs-for-elementor' ) );
        }
        check_admin_referer( 'jzmdocs_onboarding_skip_action', 'jzmdocs_onboarding_skip_nonce' );

        if ( false === get_option( 'jzmdocs_settings' ) ) {
            update_option( 'jzmdocs_settings', JZM_Docs_Plugin::get_defaults(), true );
            JZM_Docs_Plugin::clear_settings_cache();
        }

        wp_safe_redirect( admin_url( 'admin.php?page=jzmdocs-settings' ) );
        exit;
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to configure this plugin.', 'jzm-docs-for-elementor' ) );
        }

        $site_url = untrailingslashit( site_url() );
        $presets  = array(
            'rib' => __( 'Folded Corner', 'jzm-docs-for-elementor' ),
            'rou' => __( 'Outline', 'jzm-docs-for-elementor' ),
            'sol' => __( 'Solid Badge', 'jzm-docs-for-elementor' ),
        );
        ?>
        <div class="wrap jzmdocs-ob-wrap">
            <div class="jzmdocs-ob-card">
                <div class="jzmdocs-ob-header">
                    <span class="jzmdocs-ob-badge">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: plugin version number */
                                __( 'Quick Start • v%s', 'jzm-docs-for-elementor' ),
                                JZMDOCS_VERSION
                            )
                        );
                        ?>
                    </span>
                    <h1><?php esc_html_e( 'Welcome to JZM Docs for Elementor', 'jzm-docs-for-elementor' ); ?></h1>
                    <p><?php esc_html_e( 'Configure the basic settings in one minute so the plugin is ready for publishing documents and digitally signed PDFs.', 'jzm-docs-for-elementor' ); ?></p>
                </div>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jzmdocs-ob-form">
                    <input type="hidden" name="action" value="jzmdocs_onboarding_save" />
                    <?php wp_nonce_field( 'jzmdocs_onboarding_save_action', 'jzmdocs_onboarding_nonce' ); ?>

                    <div class="jzmdocs-ob-field">
                        <label for="jzmdocs_ob_folder" class="jzmdocs-ob-label"><?php esc_html_e( '1. Document storage folder', 'jzm-docs-for-elementor' ); ?></label>
                        <input type="text" id="jzmdocs_ob_folder" name="default_folder" value="wp-content/uploads/docs" class="regular-text" />
                        <p class="description">
                            <?php
                            echo wp_kses(
                                __( 'Must be located inside <code>wp-content/uploads</code>. If the folder does not exist yet, it will be created automatically.', 'jzm-docs-for-elementor' ),
                                array( 'code' => array() )
                            );
                            ?>
                        </p>
                    </div>

                    <div class="jzmdocs-ob-field">
                        <span class="jzmdocs-ob-label"><?php esc_html_e( '2. Short links for reports and direct sharing', 'jzm-docs-for-elementor' ); ?></span>
                        <label class="jzmdocs-ob-check">
                            <input type="checkbox" name="use_short_links" value="yes" checked />
                            <span>
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: example short link URL */
                                        __( 'Enable short links like <code>%s</code>', 'jzm-docs-for-elementor' ),
                                        esc_html( $site_url . '/docs/document.pdf' )
                                    ),
                                    array( 'code' => array() )
                                );
                                ?>
                            </span>
                        </label>
                        <div class="jzmdocs-ob-inline">
                            <label for="jzmdocs_ob_prefix"><?php esc_html_e( 'Link prefix:', 'jzm-docs-for-elementor' ); ?></label>
                            <code><?php echo esc_html( $site_url ); ?>/</code>
                            <input type="text" id="jzmdocs_ob_prefix" name="short_link_prefix" value="docs" class="small-text" />
                            <code>/file.pdf</code>
                        </div>
                        <p class="description"><?php esc_html_e( 'Short links stay intact when moving files between subfolders and are easy to share in official reports.', 'jzm-docs-for-elementor' ); ?></p>
                    </div>

                    <div class="jzmdocs-ob-field">
                        <span class="jzmdocs-ob-label"><?php esc_html_e( '3. Document icon style', 'jzm-docs-for-elementor' ); ?></span>
                        <div class="jzmdocs-ob-presets">
                            <?php foreach ( $presets as $code => $label ) : ?>
                                <label class="jzmdocs-ob-preset">
                                    <input type="radio" name="icon_style_preset" value="<?php echo esc_attr( $code ); ?>" <?php checked( 'rib', $code ); ?> />
                                    <span class="jzmdocs-ob-preset-body">
                                        <span class="jzmdocs-ob-preset-icons">
                                            <i class="jzm-icon jzm-icon-cert-st-<?php echo esc_attr( $code ); ?>" aria-hidden="true"></i>
                                            <i class="jzm-icon jzm-icon-pdf-st-<?php echo esc_attr( $code ); ?>" aria-hidden="true"></i>
                                            <i class="jzm-icon jzm-icon-doc-st-<?php echo esc_attr( $code ); ?>" aria-hidden="true"></i>
                                        </span>
                                        <span class="jzmdocs-ob-preset-name"><?php echo esc_html( $label ); ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="jzmdocs-ob-field">
                        <span class="jzmdocs-ob-label"><?php esc_html_e( '4. Digital signature (PDF) parsing', 'jzm-docs-for-elementor' ); ?></span>
                        <label class="jzmdocs-ob-check">
                            <input type="checkbox" name="auto_parse_pdf" value="yes" checked />
                            <span><?php esc_html_e( 'Automatically extract digital signature details (date, signer name, title, organization, certificate)', 'jzm-docs-for-elementor' ); ?></span>
                        </label>
                        <p class="description"><?php esc_html_e( 'Signed PDFs receive a certificate icon, and signature details appear in a tooltip on hover or tap.', 'jzm-docs-for-elementor' ); ?></p>
                    </div>

                    <div class="jzmdocs-ob-field">
                        <span class="jzmdocs-ob-label"><?php esc_html_e( '5. WordPress Media Library protection (optional)', 'jzm-docs-for-elementor' ); ?></span>
                        <label class="jzmdocs-ob-check">
                            <input type="checkbox" name="restrict_wp_media" value="yes" />
                            <span><?php esc_html_e( 'Allow only images in the standard Media Library (upload documents via File Manager)', 'jzm-docs-for-elementor' ); ?></span>
                        </label>
                        <p class="description"><?php esc_html_e( 'Disabled by default. Recommended if you want editors to keep heavy PDFs out of the Media Library and database.', 'jzm-docs-for-elementor' ); ?></p>
                    </div>

                    <div class="jzmdocs-ob-actions">
                        <button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save and open File Manager', 'jzm-docs-for-elementor' ); ?></button>
                    </div>
                </form>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jzmdocs-ob-skip-form">
                    <input type="hidden" name="action" value="jzmdocs_onboarding_skip" />
                    <?php wp_nonce_field( 'jzmdocs_onboarding_skip_action', 'jzmdocs_onboarding_skip_nonce' ); ?>
                    <button type="submit" class="button-link jzmdocs-ob-skip-btn"><?php esc_html_e( 'Skip and go to all settings', 'jzm-docs-for-elementor' ); ?></button>
                </form>
            </div>
        </div>
        <?php
    }
}