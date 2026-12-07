<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_Settings {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 20 );
        add_action( 'admin_head', array( $this, 'hide_settings_submenu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_ajax_jzmdocs_reset_settings', array( $this, 'ajax_reset_settings' ) );
    }

    public function register_admin_menu() {
        add_submenu_page(
            'jzmdocs-file-manager',
            __( 'JZM Docs for Elementor — Settings', 'jzm-docs-for-elementor' ),
            __( 'Settings', 'jzm-docs-for-elementor' ),
            'manage_options',
            'jzmdocs-settings',
            array( $this, 'render_settings_page' )
        );
    }

    public function hide_settings_submenu() {
        remove_submenu_page( 'jzmdocs-file-manager', 'jzmdocs-file-manager' );
        remove_submenu_page( 'jzmdocs-file-manager', 'jzmdocs-settings' );
    }

    public function register_settings() {
        register_setting( 'jzmdocs_settings_group', 'jzmdocs_settings', array( $this, 'sanitize_settings' ) );
    }

    private function sanitize_color( $value, $fallback ) {
        $color = sanitize_hex_color( (string) $value );
        return $color ? $color : $fallback;
    }

    private function sanitize_choice( $value, $allowed, $fallback ) {
        $val = (string) $value;
        return in_array( $val, $allowed, true ) ? $val : $fallback;
    }

    private function clamp_int( $value, $min, $max, $fallback ) {
        if ( ! is_numeric( $value ) ) {
            return $fallback;
        }
        return max( $min, min( $max, (int) $value ) );
    }

    private function sanitize_uploads_folder( $raw_folder, $fallback ) {
        $uploads_rel = JZM_Docs_Plugin::get_uploads_rel_root();
        $folder      = sanitize_text_field( (string) $raw_folder );
        $folder      = trim( wp_normalize_path( $folder ), '/' );
        $parts       = array();

        foreach ( explode( '/', $folder ) as $part ) {
            if ( '' === $part || '.' === $part || '..' === $part ) {
                continue;
            }
            $parts[] = $part;
        }

        $clean = implode( '/', $parts );
        if ( strtolower( $clean ) !== strtolower( $uploads_rel ) && strpos( strtolower( $clean ), strtolower( $uploads_rel ) . '/' ) !== 0 ) {
            return $fallback;
        }
        return $clean;
    }

    public function sanitize_settings( $input ) {
        $defaults  = JZM_Docs_Plugin::get_defaults();
        $input     = is_array( $input ) ? $input : array();
        $sanitized = array();

        $sanitized['default_folder']  = $this->sanitize_uploads_folder( $input['default_folder'] ?? $defaults['default_folder'], $defaults['default_folder'] );
        $sanitized['auto_translit']   = ( ( $input['auto_translit'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $sanitized['use_short_links'] = ( ( $input['use_short_links'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';

        $prefix                         = sanitize_title( (string) ( $input['short_link_prefix'] ?? 'docs' ) );
        $reserved_prefixes              = array( 'wp-admin', 'wp-includes', 'wp-content', 'wp-json' );
        $sanitized['short_link_prefix'] = ( '' !== $prefix && ! in_array( $prefix, $reserved_prefixes, true ) ) ? $prefix : 'docs';
        $sanitized['restrict_wp_media'] = ( ( $input['restrict_wp_media'] ?? 'no' ) === 'yes' ) ? 'yes' : 'no';

        $sanitized['auto_parse_pdf'] = ( ( $input['auto_parse_pdf'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $sanitized['auto_fill_text'] = ( ( $input['auto_fill_text'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $raw_sig_pattern             = sanitize_text_field( (string) ( $input['sig_pattern'] ?? $defaults['sig_pattern'] ) );
        $sanitized['sig_pattern']    = trim( (string) preg_replace( '/\s{2,}/', ' ', (string) preg_replace( '/\bundefined\b/i', '', $raw_sig_pattern ) ) );
        $sanitized['title_pattern']  = sanitize_text_field( (string) ( $input['title_pattern'] ?? $defaults['title_pattern'] ) );

        $sanitized['icon_style_preset'] = $this->sanitize_choice( $input['icon_style_preset'] ?? 'rib', array( 'rib', 'rou', 'sol' ), 'rib' );

        $icon_types = array( 'cert', 'pdf', 'doc', 'xls', 'ppt', 'zip', 'file' );
        foreach ( $icon_types as $t ) {
            $icon_key     = 'icon_' . $t;
            $color_key    = 'color_' . $t;
            $allowed_icon = array(
                'jzm-icon jzm-icon-' . $t . '-st-rib',
                'jzm-icon jzm-icon-' . $t . '-st-rou',
                'jzm-icon jzm-icon-' . $t . '-st-sol',
            );
            $sanitized[ $icon_key ]  = $this->sanitize_choice( $input[ $icon_key ] ?? $defaults[ $icon_key ], $allowed_icon, $defaults[ $icon_key ] );
            $sanitized[ $color_key ] = $this->sanitize_color( $input[ $color_key ] ?? '', $defaults[ $color_key ] );
        }

        $sanitized['use_type_colors'] = ( ( $input['use_type_colors'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';

        $sanitized['image_width']       = $this->clamp_int( $input['image_width'] ?? $defaults['image_width'], 10, 300, $defaults['image_width'] );
        $sanitized['image_width_unit']  = $this->sanitize_choice( $input['image_width_unit'] ?? 'px', array( 'px', '%' ), 'px' );
        $raw_height                     = isset( $input['image_height'] ) ? trim( (string) $input['image_height'] ) : '';
        $sanitized['image_height']      = '' !== $raw_height ? $this->clamp_int( $raw_height, 10, 300, '' ) : '';
        $sanitized['image_height_unit'] = $this->sanitize_choice( $input['image_height_unit'] ?? 'px', array( 'px', '%' ), 'px' );
        $sanitized['image_fit']         = $this->sanitize_choice( $input['image_fit'] ?? 'contain', array( 'contain', 'cover', 'fill', 'scale-down' ), 'contain' );
        $sanitized['image_position']    = $this->sanitize_choice( $input['image_position'] ?? 'left', array( 'left', 'center', 'right' ), 'left' );

        $sanitized['text_color']       = $this->sanitize_color( $input['text_color'] ?? '', $defaults['text_color'] );
        $sanitized['text_color_hover'] = $this->sanitize_color( $input['text_color_hover'] ?? '', $defaults['text_color_hover'] );

        $sanitized['icon_size']  = $this->clamp_int( $input['icon_size'] ?? $defaults['icon_size'], 10, 200, $defaults['icon_size'] );
        $sanitized['icon_gap']   = $this->clamp_int( $input['icon_gap'] ?? $defaults['icon_gap'], 0, 100, $defaults['icon_gap'] );
        $sanitized['icon_color'] = $this->sanitize_color( $input['icon_color'] ?? '', $defaults['icon_color'] );

        $sanitized['list_alignment']     = $this->sanitize_choice( $input['list_alignment'] ?? 'left', array( 'left', 'center', 'right' ), 'left' );
        $sanitized['items_spacing']      = $this->clamp_int( $input['items_spacing'] ?? $defaults['items_spacing'], 0, 200, $defaults['items_spacing'] );
        $sanitized['items_spacing_unit'] = $this->sanitize_choice( $input['items_spacing_unit'] ?? 'px', array( 'px', 'em' ), 'px' );

        $sanitized['separator_enable']  = ( ( $input['separator_enable'] ?? '' ) === 'yes' ) ? 'yes' : '';
        $sanitized['separator_style']   = $this->sanitize_choice( $input['separator_style'] ?? 'dotted', array( 'dotted', 'dashed', 'solid', 'double' ), 'dotted' );
        $sanitized['separator_width']   = $this->clamp_int( $input['separator_width'] ?? 1, 0, 20, 1 );
        $sanitized['separator_color']   = $this->sanitize_color( $input['separator_color'] ?? '', $defaults['separator_color'] );
        $sanitized['separator_spacing'] = $this->clamp_int( $input['separator_spacing'] ?? 3, 0, 100, 3 );

        $sanitized['tooltip_enable']             = ( ( $input['tooltip_enable'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $sanitized['tooltip_max_width']          = $this->clamp_int( $input['tooltip_max_width'] ?? $defaults['tooltip_max_width'], 50, 1200, $defaults['tooltip_max_width'] );
        $sanitized['tooltip_max_width_unit']     = $this->sanitize_choice( $input['tooltip_max_width_unit'] ?? 'px', array( 'px', '%' ), 'px' );
        $sanitized['tooltip_word_wrap']          = ( ( $input['tooltip_word_wrap'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $sanitized['tooltip_bg_color']           = $this->sanitize_color( $input['tooltip_bg_color'] ?? '', $defaults['tooltip_bg_color'] );
        $sanitized['tooltip_text_color']         = $this->sanitize_color( $input['tooltip_text_color'] ?? '', $defaults['tooltip_text_color'] );
        $sanitized['tooltip_font_size']          = $this->clamp_int( $input['tooltip_font_size'] ?? 12, 8, 72, 12 );
        $sanitized['tooltip_font_size_unit']     = $this->sanitize_choice( $input['tooltip_font_size_unit'] ?? 'px', array( 'px', 'em', 'rem' ), 'px' );
        $sanitized['tooltip_border_radius']      = $this->clamp_int( $input['tooltip_border_radius'] ?? 6, 0, 100, 6 );
        $sanitized['tooltip_border_radius_unit'] = $this->sanitize_choice( $input['tooltip_border_radius_unit'] ?? 'px', array( 'px', '%' ), 'px' );
        $sanitized['tooltip_padding_top']        = $this->clamp_int( $input['tooltip_padding_top'] ?? 8, 0, 100, 8 );
        $sanitized['tooltip_padding_right']      = $this->clamp_int( $input['tooltip_padding_right'] ?? 12, 0, 100, 12 );
        $sanitized['tooltip_padding_bottom']     = $this->clamp_int( $input['tooltip_padding_bottom'] ?? 8, 0, 100, 8 );
        $sanitized['tooltip_padding_left']       = $this->clamp_int( $input['tooltip_padding_left'] ?? 12, 0, 100, 12 );
        $sanitized['tooltip_padding_unit']       = $this->sanitize_choice( $input['tooltip_padding_unit'] ?? 'px', array( 'px', 'em', 'rem' ), 'px' );
        $sanitized['tooltip_shadow']             = ( ( $input['tooltip_shadow'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';
        $sanitized['tooltip_arrow']              = ( ( $input['tooltip_arrow'] ?? 'yes' ) === 'no' ) ? 'no' : 'yes';

        return $sanitized;
    }

    public function ajax_reset_settings() {
        check_ajax_referer( 'jzmdocs_settings_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'jzm-docs-for-elementor' ) ), 403 );
        }
        delete_option( 'jzmdocs_settings' );
        wp_send_json_success( array( 'message' => __( 'Settings have been reset.', 'jzm-docs-for-elementor' ) ) );
    }

    public function enqueue_admin_assets( $hook ) {
        if ( strpos( (string) $hook, 'jzmdocs-settings' ) === false ) {
            return;
        }

        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );

        if ( file_exists( JZMDOCS_PATH . 'assets/icons/janzimi-icons/style.css' ) ) {
            wp_enqueue_style(
                'jzmdocs-janzimi-icons',
                JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css',
                array(),
                JZMDOCS_VERSION
            );
        }

        if ( class_exists( '\Elementor\Icons_Manager' ) ) {
            $icon_tabs = \Elementor\Icons_Manager::get_icon_manager_tabs();
            foreach ( $icon_tabs as $tab_id => $tab ) {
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

        if ( class_exists( 'JZM_Docs_File_Manager' ) ) {
            JZM_Docs_File_Manager::enqueue_assets();
        }

        wp_enqueue_style(
            'jzmdocs-admin-settings',
            JZMDOCS_URL . 'assets/css/admin-settings.css',
            array( 'wp-color-picker' ),
            JZMDOCS_VERSION
        );

        wp_enqueue_script(
            'jzmdocs-admin-settings',
            JZMDOCS_URL . 'assets/js/admin-settings.js',
            array( 'jquery', 'wp-color-picker' ),
            JZMDOCS_VERSION,
            true
        );

        wp_localize_script( 'jzmdocs-admin-settings', 'JZMDocsAdminConfig', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'jzmdocs_settings_nonce' ),
            'i18n'     => array(
                'sampleCn'            => __( 'John Doe', 'jzm-docs-for-elementor' ),
                'sampleOu'            => __( 'Director', 'jzm-docs-for-elementor' ),
                'sampleO'             => __( 'Example School No. 1', 'jzm-docs-for-elementor' ),
                'defaultSigPattern'   => __( '{date}; {cn} {ou} {o}; certificate {cert}', 'jzm-docs-for-elementor' ),
                'defaultTitlePattern' => __( 'Document', 'jzm-docs-for-elementor' ),
                'fmNotLoaded'         => __( 'File Manager is not loaded.', 'jzm-docs-for-elementor' ),
                /* translators: %s: PDF filename */
                'pdfTestResult'       => __( 'Result for "%s":', 'jzm-docs-for-elementor' ),
                /* translators: %s: PDF filename */
                'pdfTestNoSig'        => __( 'No embedded digital signature was found in %s.', 'jzm-docs-for-elementor' ),
                'confirmReset'        => __( 'Reset all global plugin settings to their default values?', 'jzm-docs-for-elementor' ),
                'syncing'             => __( 'Syncing...', 'jzm-docs-for-elementor' ),
                'syncError'           => __( 'Synchronization error.', 'jzm-docs-for-elementor' ),
                'connectionError'     => __( 'Server connection error.', 'jzm-docs-for-elementor' ),
                'toggleOnPrefix'      => __( 'On: ', 'jzm-docs-for-elementor' ),
                'toggleOffPrefix'     => __( 'Off: ', 'jzm-docs-for-elementor' ),
            ),
        ) );
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to view settings.', 'jzm-docs-for-elementor' ) );
        }

        $settings            = JZM_Docs_Plugin::get_settings();
        $site_url            = untrailingslashit( site_url() );
        $uploads_rel         = JZM_Docs_Plugin::get_uploads_rel_root();
        $default_placeholder = JZM_Docs_Plugin::get_default_storage_folder();

        $type_rows = array(
            'cert' => array(
                'label' => __( 'Digitally Signed (Certificate)', 'jzm-docs-for-elementor' ),
                'desc'  => __( 'Applied automatically when a PDF contains a digital signature', 'jzm-docs-for-elementor' ),
                'def_c' => '#0284c7',
            ),
            'pdf'  => array(
                'label' => __( 'PDF Document (Unsigned)', 'jzm-docs-for-elementor' ),
                'desc'  => __( '.pdf files without an embedded signature', 'jzm-docs-for-elementor' ),
                'def_c' => '#0284c7',
            ),
            'doc'  => array(
                'label' => __( 'Word Document', 'jzm-docs-for-elementor' ),
                'desc'  => __( '.doc, .docx, .rtf, .odt files', 'jzm-docs-for-elementor' ),
                'def_c' => '#2563eb',
            ),
            'xls'  => array(
                'label' => __( 'Excel Spreadsheet', 'jzm-docs-for-elementor' ),
                'desc'  => __( '.xls, .xlsx, .csv, .ods files', 'jzm-docs-for-elementor' ),
                'def_c' => '#16a34a',
            ),
            'ppt'  => array(
                'label' => __( 'PowerPoint Presentation', 'jzm-docs-for-elementor' ),
                'desc'  => __( '.ppt, .pptx, .odp files', 'jzm-docs-for-elementor' ),
                'def_c' => '#ea580c',
            ),
            'zip'  => array(
                'label' => __( 'Archive', 'jzm-docs-for-elementor' ),
                'desc'  => __( '.zip, .rar, .7z, .tar, .gz files', 'jzm-docs-for-elementor' ),
                'def_c' => '#7c3aed',
            ),
            'file' => array(
                'label' => __( 'Other Document', 'jzm-docs-for-elementor' ),
                'desc'  => __( 'Any other file extensions', 'jzm-docs-for-elementor' ),
                'def_c' => '#64748b',
            ),
        );

        $style_variants = array(
            'rib' => __( 'Folded Corner (st-rib)', 'jzm-docs-for-elementor' ),
            'rou' => __( 'Outline (st-rou)', 'jzm-docs-for-elementor' ),
            'sol' => __( 'Solid Badge (st-sol)', 'jzm-docs-for-elementor' ),
        );
        ?>
        <div class="wrap jzmdocs-settings-wrap">
            <div class="jzmdocs-settings-header">
                <div>
                    <h1>JZM Docs for Elementor <span class="jzmdocs-version-badge">v<?php echo esc_html( JZMDOCS_VERSION ); ?></span></h1>
                    <p class="jzmdocs-header-desc">
                        <?php
                        echo wp_kses(
                            __( 'Global settings for the Document List widget, <code>/docs/</code> short links, icons, and automatic PDF digital signature parsing.', 'jzm-docs-for-elementor' ),
                            array( 'code' => array() )
                        );
                        ?>
                    </p>
                </div>
                <div class="jzmdocs-header-actions">
                    <button type="button" id="jzmdocs-sync-shortlinks-btn" class="button jzmdocs-btn-accent">⚡ <?php esc_html_e( 'Sync /docs/ Short Links', 'jzm-docs-for-elementor' ); ?></button>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=jzmdocs-file-manager' ) ); ?>" class="button button-secondary jzmdocs-btn-with-icon"><span class="dashicons dashicons-open-folder jzmdocs-icon-folder"></span> <?php esc_html_e( 'Back to File Manager', 'jzm-docs-for-elementor' ); ?></a>
                    <button type="button" id="jzmdocs-reset-defaults-btn" class="button button-link-delete"><?php esc_html_e( 'Reset Settings', 'jzm-docs-for-elementor' ); ?></button>
                </div>
            </div>
            <div id="jzmdocs-sync-shortlinks-result" class="jzmdocs-status-banner" style="display:none;"></div>

            <?php do_action( 'jzmdocs_settings_before_tabs' ); ?>
            <?php settings_errors(); ?>

            <div class="jzmdocs-tabs-nav" role="tablist">
                <button type="button" class="jzmdocs-tab-btn is-active" data-tab="storage"><span class="dashicons dashicons-open-folder jzmdocs-icon-folder"></span> <?php esc_html_e( 'Storage, Links & Signatures', 'jzm-docs-for-elementor' ); ?></button>
                <button type="button" class="jzmdocs-tab-btn" data-tab="elements">🎨 <?php esc_html_e( 'Icons, Colors & Text', 'jzm-docs-for-elementor' ); ?></button>
                <button type="button" class="jzmdocs-tab-btn" data-tab="list">📑 <?php esc_html_e( 'List & Separator', 'jzm-docs-for-elementor' ); ?></button>
                <button type="button" class="jzmdocs-tab-btn" data-tab="tooltip">💬 <?php esc_html_e( 'Hover Tooltip', 'jzm-docs-for-elementor' ); ?></button>
            </div>

            <div class="jzmdocs-settings-layout">
                <div class="jzmdocs-settings-main">
                    <form method="post" action="options.php" id="jzmdocs-settings-form">
                        <?php settings_fields( 'jzmdocs_settings_group' ); ?>

                        <div class="jzmdocs-tab-panel is-active" id="jzmdocs-tab-storage">
                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'Local Storage, Transliteration & Short Links', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label for="default_folder"><?php esc_html_e( 'Default folder', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <div class="jzmdocs-input-group">
                                                <input type="text" id="default_folder" name="jzmdocs_settings[default_folder]" value="<?php echo esc_attr( $settings['default_folder'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $default_placeholder ); ?>" />
                                                <button type="button" class="button button-secondary jzmdocs-btn-with-icon" id="jzmdocs-pick-default-folder-btn"><span class="dashicons dashicons-open-folder jzmdocs-icon-folder"></span> <?php esc_html_e( 'Select Folder', 'jzm-docs-for-elementor' ); ?></button>
                                            </div>
                                            <p class="description"><?php esc_html_e( 'Opens automatically when clicking "Select File" in Elementor.', 'jzm-docs-for-elementor' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="auto_translit"><?php esc_html_e( 'Filename transliteration', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="auto_translit" name="jzmdocs_settings[auto_translit]">
                                                <option value="yes" <?php selected( $settings['auto_translit'] ?? 'yes', 'yes' ); ?>><?php esc_html_e( 'Yes — transliterate uploaded filenames to lowercase ASCII with underscores', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['auto_translit'] ?? 'yes', 'no' ); ?>><?php esc_html_e( 'No — keep original filenames', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                            <p class="description">
                                                <?php
                                                echo wp_kses(
                                                    __( 'For example, an uploaded file is stored on disk as <code>order_45.pdf</code> while its original human-readable title is preserved for Elementor.', 'jzm-docs-for-elementor' ),
                                                    array( 'code' => array() )
                                                );
                                                ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="use_short_links"><?php esc_html_e( 'Short links', 'jzm-docs-for-elementor' ); ?> <code>/docs/</code></label></th>
                                        <td>
                                            <select id="use_short_links" name="jzmdocs_settings[use_short_links]">
                                                <option value="yes" <?php selected( $settings['use_short_links'] ?? 'yes', 'yes' ); ?>>
                                                    <?php
                                                    echo esc_html(
                                                        sprintf(
                                                            /* translators: %s: example short link URL */
                                                            __( 'Yes — use short link %s', 'jzm-docs-for-elementor' ),
                                                            $site_url . '/' . ( $settings['short_link_prefix'] ?? 'docs' ) . '/name_file.pdf'
                                                        )
                                                    );
                                                    ?>
                                                </option>
                                                <option value="no" <?php selected( $settings['use_short_links'] ?? 'yes', 'no' ); ?>>
                                                    <?php
                                                    echo esc_html(
                                                        sprintf(
                                                            /* translators: %s: relative uploads directory path */
                                                            __( 'No — use full path /%s/...', 'jzm-docs-for-elementor' ),
                                                            $uploads_rel
                                                        )
                                                    );
                                                    ?>
                                                </option>
                                            </select>
                                            <p class="description">
                                                <?php
                                                echo wp_kses(
                                                    __( 'Short links serve files directly without a redirect so the browser URL stays short. Duplicate filenames in different folders automatically receive a <code>_2</code> suffix.', 'jzm-docs-for-elementor' ),
                                                    array( 'code' => array() )
                                                );
                                                ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="short_link_prefix"><?php esc_html_e( 'Short link prefix', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <code><?php echo esc_html( $site_url ); ?>/</code>
                                            <input type="text" id="short_link_prefix" name="jzmdocs_settings[short_link_prefix]" value="<?php echo esc_attr( $settings['short_link_prefix'] ?? 'docs' ); ?>" class="small-text" style="width:90px;" />
                                            <code>/name_file.pdf</code>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="auto_fill_text"><?php esc_html_e( 'Auto-fill item title', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="auto_fill_text" name="jzmdocs_settings[auto_fill_text]">
                                                <option value="yes" <?php selected( $settings['auto_fill_text'], 'yes' ); ?>><?php esc_html_e( 'Yes — populate the "Text" field with the filename without extension', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['auto_fill_text'], 'no' ); ?>><?php esc_html_e( 'No — leave the "Text" field unchanged', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="restrict_wp_media"><?php esc_html_e( 'WordPress Media Library protection', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="restrict_wp_media" name="jzmdocs_settings[restrict_wp_media]">
                                                <option value="yes" <?php selected( $settings['restrict_wp_media'] ?? 'no', 'yes' ); ?>><?php esc_html_e( 'Enabled — allow only images in the Media Library (upload documents via File Manager)', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['restrict_wp_media'] ?? 'no', 'no' ); ?>><?php esc_html_e( 'Disabled — allow all file types in the standard Media Library', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                            <p class="description">
                                                <?php
                                                echo wp_kses(
                                                    __( 'Protects the database (<code>wp_posts</code> / <code>wp_postmeta</code>) and server CPU from heavy PDF and archive uploads.', 'jzm-docs-for-elementor' ),
                                                    array( 'code' => array() )
                                                );
                                                ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'Automatic PDF Digital Signature Parsing (PKCS#7 / X.509)', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label for="auto_parse_pdf"><?php esc_html_e( 'Auto-parse PDF signatures', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="auto_parse_pdf" name="jzmdocs_settings[auto_parse_pdf]">
                                                <option value="yes" <?php selected( $settings['auto_parse_pdf'], 'yes' ); ?>><?php esc_html_e( 'Enabled (extract date, signer name, title, organization, and certificate serial)', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['auto_parse_pdf'], 'no' ); ?>><?php esc_html_e( 'Disabled', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="sig_pattern"><?php esc_html_e( 'Signature string template', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="text" id="sig_pattern" name="jzmdocs_settings[sig_pattern]" value="<?php echo esc_attr( $settings['sig_pattern'] ); ?>" class="large-text" />
                                            <div class="jzmdocs-macro-chips">
                                                <span><?php esc_html_e( 'Available certificate tags (click to insert):', 'jzm-docs-for-elementor' ); ?></span>
                                                <code class="jzmdocs-macro-chip" data-macro="{date}">{date}</code>
                                                <code class="jzmdocs-macro-chip" data-macro="{cn}">{cn}</code>
                                                <code class="jzmdocs-macro-chip" data-macro="{ou}">{ou}</code>
                                                <code class="jzmdocs-macro-chip" data-macro="{o}">{o}</code>
                                                <code class="jzmdocs-macro-chip" data-macro="{cert}">{cert}</code>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><?php esc_html_e( 'Test PDF parser', 'jzm-docs-for-elementor' ); ?></th>
                                        <td>
                                            <button type="button" class="button button-secondary" id="jzmdocs-test-pdf-parser-btn">🔍 <?php esc_html_e( 'Select a PDF and test signature extraction', 'jzm-docs-for-elementor' ); ?></button>
                                            <div id="jzmdocs-test-pdf-result" style="display:none; margin-top:10px; padding:10px 12px; border-radius:6px; font-size:13px;"></div>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="jzmdocs-tab-panel" id="jzmdocs-tab-elements">
                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'Default Document Icons & File-Type Colors', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label><?php esc_html_e( 'One-click icon style preset', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="hidden" id="icon_style_preset" name="jzmdocs_settings[icon_style_preset]" value="<?php echo esc_attr( $settings['icon_style_preset'] ?? 'rib' ); ?>" />

                                            <div class="jzmdocs-style-preset-group">
                                                <button type="button" class="jzmdocs-style-preset-btn <?php echo ( ( $settings['icon_style_preset'] ?? 'rib' ) === 'rib' ) ? 'is-active' : ''; ?>" data-preset="rib">
                                                    <span class="jzmdocs-style-preset-icons">
                                                        <i class="jzm-icon jzm-icon-cert-st-rib"></i>
                                                        <i class="jzm-icon jzm-icon-pdf-st-rib"></i>
                                                        <i class="jzm-icon jzm-icon-doc-st-rib"></i>
                                                    </span>
                                                    <span><?php esc_html_e( 'Folded Corner', 'jzm-docs-for-elementor' ); ?> (<code>-st-rib</code>)</span>
                                                </button>
                                                <button type="button" class="jzmdocs-style-preset-btn <?php echo ( ( $settings['icon_style_preset'] ?? 'rib' ) === 'rou' ) ? 'is-active' : ''; ?>" data-preset="rou">
                                                    <span class="jzmdocs-style-preset-icons">
                                                        <i class="jzm-icon jzm-icon-cert-st-rou"></i>
                                                        <i class="jzm-icon jzm-icon-pdf-st-rou"></i>
                                                        <i class="jzm-icon jzm-icon-doc-st-rou"></i>
                                                    </span>
                                                    <span><?php esc_html_e( 'Outline', 'jzm-docs-for-elementor' ); ?> (<code>-st-rou</code>)</span>
                                                </button>
                                                <button type="button" class="jzmdocs-style-preset-btn <?php echo ( ( $settings['icon_style_preset'] ?? 'rib' ) === 'sol' ) ? 'is-active' : ''; ?>" data-preset="sol">
                                                    <span class="jzmdocs-style-preset-icons">
                                                        <i class="jzm-icon jzm-icon-cert-st-sol"></i>
                                                        <i class="jzm-icon jzm-icon-pdf-st-sol"></i>
                                                        <i class="jzm-icon jzm-icon-doc-st-sol"></i>
                                                    </span>
                                                    <span><?php esc_html_e( 'Solid Badge', 'jzm-docs-for-elementor' ); ?> (<code>-st-sol</code>)</span>
                                                </button>
                                            </div>
                                            <p class="description"><?php esc_html_e( 'Switches the style of all 7 icon types below at once (each type can still be customized individually).', 'jzm-docs-for-elementor' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="use_type_colors"><?php esc_html_e( 'Colors by file type', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="use_type_colors" name="jzmdocs_settings[use_type_colors]">
                                                <option value="yes" <?php selected( $settings['use_type_colors'] ?? 'yes', 'yes' ); ?>><?php esc_html_e( 'Enabled — each document type uses its own icon color from the table below', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['use_type_colors'] ?? 'yes', 'no' ); ?>><?php esc_html_e( 'Disabled — use a single uniform icon color for all files', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr id="jzmdocs-fallback-color-row" <?php echo ( ( $settings['use_type_colors'] ?? 'yes' ) === 'yes' ) ? 'style="display:none;"' : ''; ?>>
                                        <th><label for="icon_color"><?php esc_html_e( 'Uniform icon color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="text" id="icon_color" name="jzmdocs_settings[icon_color]" value="<?php echo esc_attr( $settings['icon_color'] ); ?>" class="jzmdocs-color-picker" data-default-color="#0284c7" />
                                            <p class="description"><?php esc_html_e( 'Applied to all icons when individual file-type colors are disabled.', 'jzm-docs-for-elementor' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><?php esc_html_e( 'File type matrix', 'jzm-docs-for-elementor' ); ?></th>
                                        <td>
                                            <div class="jzmdocs-icon-matrix-wrap">
                                                <table class="jzmdocs-icon-matrix-table">
                                                    <thead>
                                                        <tr>
                                                            <th><?php esc_html_e( 'Document Type', 'jzm-docs-for-elementor' ); ?></th>
                                                            <th style="width:56px; text-align:center;"><?php esc_html_e( 'Preview', 'jzm-docs-for-elementor' ); ?></th>
                                                            <th><?php esc_html_e( 'Icon', 'jzm-docs-for-elementor' ); ?></th>
                                                            <th><?php esc_html_e( 'Default Color', 'jzm-docs-for-elementor' ); ?></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php
                                                        foreach ( $type_rows as $type_key => $meta ) :
                                                            $cur_icon  = $settings[ 'icon_' . $type_key ] ?? ( 'jzm-icon jzm-icon-' . $type_key . '-st-rib' );
                                                            $cur_color = $settings[ 'color_' . $type_key ] ?? $meta['def_c'];
                                                            ?>
                                                            <tr class="jzmdocs-matrix-row" data-type="<?php echo esc_attr( $type_key ); ?>">
                                                                <td>
                                                                    <strong><?php echo esc_html( $meta['label'] ); ?></strong>
                                                                    <div class="jzmdocs-matrix-sub"><?php echo esc_html( $meta['desc'] ); ?></div>
                                                                </td>
                                                                <td style="text-align:center;">
                                                                    <span class="jzmdocs-matrix-preview-box" id="jzmdocs-preview-box-<?php echo esc_attr( $type_key ); ?>" style="color: <?php echo esc_attr( $cur_color ); ?>;">
                                                                        <i id="jzmdocs-preview-icon-<?php echo esc_attr( $type_key ); ?>" class="<?php echo esc_attr( $cur_icon ); ?>"></i>
                                                                    </span>
                                                                </td>
                                                                <td>
                                                                    <select id="icon_<?php echo esc_attr( $type_key ); ?>" name="jzmdocs_settings[icon_<?php echo esc_attr( $type_key ); ?>]" class="jzmdocs-type-icon-select" data-type="<?php echo esc_attr( $type_key ); ?>">
                                                                        <?php
                                                                        foreach ( $style_variants as $st_code => $st_label ) :
                                                                            $opt_val = 'jzm-icon jzm-icon-' . $type_key . '-st-' . $st_code;
                                                                            ?>
                                                                            <option value="<?php echo esc_attr( $opt_val ); ?>" <?php selected( $cur_icon, $opt_val ); ?>>
                                                                                <?php echo esc_html( strtoupper( $type_key ) . ' — ' . $st_label ); ?>
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </td>
                                                                <td>
                                                                    <input type="text" id="color_<?php echo esc_attr( $type_key ); ?>" name="jzmdocs_settings[color_<?php echo esc_attr( $type_key ); ?>]" value="<?php echo esc_attr( $cur_color ); ?>" class="jzmdocs-color-picker jzmdocs-type-color-input" data-type="<?php echo esc_attr( $type_key ); ?>" data-default-color="<?php echo esc_attr( $meta['def_c'] ); ?>" />
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'General Icon, Image & Link Text Settings', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label for="icon_size"><?php esc_html_e( 'Icon size', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="number" id="icon_size" name="jzmdocs_settings[icon_size]" value="<?php echo esc_attr( $settings['icon_size'] ); ?>" class="small-text" min="10" max="200" /> px</td>
                                    </tr>
                                    <tr>
                                        <th><label for="icon_gap"><?php esc_html_e( 'Gap to text', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="number" id="icon_gap" name="jzmdocs_settings[icon_gap]" value="<?php echo esc_attr( $settings['icon_gap'] ?? 15 ); ?>" class="small-text" min="0" max="100" /> px</td>
                                    </tr>
                                    <tr>
                                        <th><label for="image_position"><?php esc_html_e( 'Icon / image position', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="image_position" name="jzmdocs_settings[image_position]">
                                                <option value="left" <?php selected( $settings['image_position'], 'left' ); ?>><?php esc_html_e( 'Left of text', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="center" <?php selected( $settings['image_position'], 'center' ); ?>><?php esc_html_e( 'Top (centered)', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="right" <?php selected( $settings['image_position'], 'right' ); ?>><?php esc_html_e( 'Right of text', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label><?php esc_html_e( 'Custom image size', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="image_width" name="jzmdocs_settings[image_width]" value="<?php echo esc_attr( $settings['image_width'] ); ?>" class="small-text" min="10" max="300" />
                                            <select id="image_width_unit" name="jzmdocs_settings[image_width_unit]">
                                                <option value="px" <?php selected( $settings['image_width_unit'], 'px' ); ?>>px</option>
                                                <option value="%" <?php selected( $settings['image_width_unit'], '%' ); ?>>%</option>
                                            </select>
                                            <span style="margin: 0 6px;">×</span>
                                            <input type="number" id="image_height" name="jzmdocs_settings[image_height]" value="<?php echo esc_attr( $settings['image_height'] ); ?>" class="small-text" placeholder="auto" />
                                            <select id="image_height_unit" name="jzmdocs_settings[image_height_unit]">
                                                <option value="px" <?php selected( $settings['image_height_unit'], 'px' ); ?>>px</option>
                                                <option value="%" <?php selected( $settings['image_height_unit'], '%' ); ?>>%</option>
                                            </select>
                                            <select id="image_fit" name="jzmdocs_settings[image_fit]" style="margin-left:8px;">
                                                <option value="contain" <?php selected( $settings['image_fit'], 'contain' ); ?>><?php esc_html_e( 'Contain', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="cover" <?php selected( $settings['image_fit'], 'cover' ); ?>><?php esc_html_e( 'Cover', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="fill" <?php selected( $settings['image_fit'], 'fill' ); ?>><?php esc_html_e( 'Fill', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="scale-down" <?php selected( $settings['image_fit'], 'scale-down' ); ?>><?php esc_html_e( 'Scale Down', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                            <p class="description"><?php esc_html_e( 'Used by default when an item is set to "Image" instead of "Icon".', 'jzm-docs-for-elementor' ); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="text_color"><?php esc_html_e( 'Link text color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="text" id="text_color" name="jzmdocs_settings[text_color]" value="<?php echo esc_attr( $settings['text_color'] ); ?>" class="jzmdocs-color-picker" data-default-color="#2C3E50" /></td>
                                    </tr>
                                    <tr>
                                        <th><label for="text_color_hover"><?php esc_html_e( 'Link text hover color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="text" id="text_color_hover" name="jzmdocs_settings[text_color_hover]" value="<?php echo esc_attr( $settings['text_color_hover'] ); ?>" class="jzmdocs-color-picker" data-default-color="#2C9EE9" /></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="jzmdocs-tab-panel" id="jzmdocs-tab-list">
                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'List Layout & Separator', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label for="list_alignment"><?php esc_html_e( 'Item alignment', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="list_alignment" name="jzmdocs_settings[list_alignment]">
                                                <option value="left" <?php selected( $settings['list_alignment'], 'left' ); ?>><?php esc_html_e( 'Left', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="center" <?php selected( $settings['list_alignment'], 'center' ); ?>><?php esc_html_e( 'Center', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="right" <?php selected( $settings['list_alignment'], 'right' ); ?>><?php esc_html_e( 'Right', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="items_spacing"><?php esc_html_e( 'Spacing between items', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="items_spacing" name="jzmdocs_settings[items_spacing]" value="<?php echo esc_attr( $settings['items_spacing'] ); ?>" class="small-text" />
                                            <select id="items_spacing_unit" name="jzmdocs_settings[items_spacing_unit]">
                                                <option value="px" <?php selected( $settings['items_spacing_unit'], 'px' ); ?>>px</option>
                                                <option value="em" <?php selected( $settings['items_spacing_unit'], 'em' ); ?>>em</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="separator_enable"><?php esc_html_e( 'Enable separator', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="separator_enable" name="jzmdocs_settings[separator_enable]">
                                                <option value="yes" <?php selected( $settings['separator_enable'], 'yes' ); ?>><?php esc_html_e( 'Yes', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="" <?php selected( $settings['separator_enable'], '' ); ?>><?php esc_html_e( 'No', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="separator_style"><?php esc_html_e( 'Line style', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="separator_style" name="jzmdocs_settings[separator_style]">
                                                <option value="dotted" <?php selected( $settings['separator_style'], 'dotted' ); ?>><?php esc_html_e( 'Dotted', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="dashed" <?php selected( $settings['separator_style'], 'dashed' ); ?>><?php esc_html_e( 'Dashed', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="solid" <?php selected( $settings['separator_style'], 'solid' ); ?>><?php esc_html_e( 'Solid', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="double" <?php selected( $settings['separator_style'], 'double' ); ?>><?php esc_html_e( 'Double', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="separator_width"><?php esc_html_e( 'Line width', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="number" id="separator_width" name="jzmdocs_settings[separator_width]" value="<?php echo esc_attr( $settings['separator_width'] ); ?>" class="small-text" /> px</td>
                                    </tr>
                                    <tr>
                                        <th><label for="separator_color"><?php esc_html_e( 'Line color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="text" id="separator_color" name="jzmdocs_settings[separator_color]" value="<?php echo esc_attr( $settings['separator_color'] ); ?>" class="jzmdocs-color-picker" data-default-color="#CCCCCC" /></td>
                                    </tr>
                                    <tr>
                                        <th><label for="separator_spacing"><?php esc_html_e( 'Spacing above line', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="number" id="separator_spacing" name="jzmdocs_settings[separator_spacing]" value="<?php echo esc_attr( $settings['separator_spacing'] ); ?>" class="small-text" /> px</td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="jzmdocs-tab-panel" id="jzmdocs-tab-tooltip">
                            <div class="jzmdocs-card">
                                <h2><?php esc_html_e( 'Tooltip Appearance & Default Text', 'jzm-docs-for-elementor' ); ?></h2>
                                <table class="form-table">
                                    <tr>
                                        <th><label for="tooltip_enable"><?php esc_html_e( 'Show tooltip', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="tooltip_enable" name="jzmdocs_settings[tooltip_enable]">
                                                <option value="yes" <?php selected( $settings['tooltip_enable'], 'yes' ); ?>><?php esc_html_e( 'Yes', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['tooltip_enable'], 'no' ); ?>><?php esc_html_e( 'No', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="title_pattern"><?php esc_html_e( 'Tooltip for unsigned files', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="text" id="title_pattern" name="jzmdocs_settings[title_pattern]" value="<?php echo esc_attr( $settings['title_pattern'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Document', 'jzm-docs-for-elementor' ); ?>" />
                                            <p class="description">
                                                <?php
                                                echo wp_kses(
                                                    __( 'Shown when hovering over an icon or image if the file has no digital signature (supports the <code>{number}</code> placeholder).', 'jzm-docs-for-elementor' ),
                                                    array( 'code' => array() )
                                                );
                                                ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_max_width"><?php esc_html_e( 'Maximum width', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="tooltip_max_width" name="jzmdocs_settings[tooltip_max_width]" value="<?php echo esc_attr( $settings['tooltip_max_width'] ); ?>" class="small-text" />
                                            <select id="tooltip_max_width_unit" name="jzmdocs_settings[tooltip_max_width_unit]">
                                                <option value="px" <?php selected( $settings['tooltip_max_width_unit'], 'px' ); ?>>px</option>
                                                <option value="%" <?php selected( $settings['tooltip_max_width_unit'], '%' ); ?>>%</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_word_wrap"><?php esc_html_e( 'Wrap long lines', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="tooltip_word_wrap" name="jzmdocs_settings[tooltip_word_wrap]">
                                                <option value="yes" <?php selected( $settings['tooltip_word_wrap'], 'yes' ); ?>><?php esc_html_e( 'Yes (wrap words)', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['tooltip_word_wrap'], 'no' ); ?>><?php esc_html_e( 'No (single line)', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_bg_color"><?php esc_html_e( 'Tooltip background color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="text" id="tooltip_bg_color" name="jzmdocs_settings[tooltip_bg_color]" value="<?php echo esc_attr( $settings['tooltip_bg_color'] ); ?>" class="jzmdocs-color-picker" data-default-color="#0284c7" /></td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_text_color"><?php esc_html_e( 'Tooltip text color', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td><input type="text" id="tooltip_text_color" name="jzmdocs_settings[tooltip_text_color]" value="<?php echo esc_attr( $settings['tooltip_text_color'] ); ?>" class="jzmdocs-color-picker" data-default-color="#ffffff" /></td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_font_size"><?php esc_html_e( 'Font size', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="tooltip_font_size" name="jzmdocs_settings[tooltip_font_size]" value="<?php echo esc_attr( $settings['tooltip_font_size'] ); ?>" class="small-text" />
                                            <select id="tooltip_font_size_unit" name="jzmdocs_settings[tooltip_font_size_unit]">
                                                <option value="px" <?php selected( $settings['tooltip_font_size_unit'], 'px' ); ?>>px</option>
                                                <option value="em" <?php selected( $settings['tooltip_font_size_unit'], 'em' ); ?>>em</option>
                                                <option value="rem" <?php selected( $settings['tooltip_font_size_unit'], 'rem' ); ?>>rem</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_border_radius"><?php esc_html_e( 'Border radius', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="tooltip_border_radius" name="jzmdocs_settings[tooltip_border_radius]" value="<?php echo esc_attr( $settings['tooltip_border_radius'] ); ?>" class="small-text" />
                                            <select id="tooltip_border_radius_unit" name="jzmdocs_settings[tooltip_border_radius_unit]">
                                                <option value="px" <?php selected( $settings['tooltip_border_radius_unit'], 'px' ); ?>>px</option>
                                                <option value="%" <?php selected( $settings['tooltip_border_radius_unit'], '%' ); ?>>%</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label><?php esc_html_e( 'Padding', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <input type="number" id="tooltip_padding_top" name="jzmdocs_settings[tooltip_padding_top]" value="<?php echo esc_attr( $settings['tooltip_padding_top'] ); ?>" class="small-text" style="width: 58px;" />
                                            <input type="number" id="tooltip_padding_right" name="jzmdocs_settings[tooltip_padding_right]" value="<?php echo esc_attr( $settings['tooltip_padding_right'] ); ?>" class="small-text" style="width: 58px;" />
                                            <input type="number" id="tooltip_padding_bottom" name="jzmdocs_settings[tooltip_padding_bottom]" value="<?php echo esc_attr( $settings['tooltip_padding_bottom'] ); ?>" class="small-text" style="width: 58px;" />
                                            <input type="number" id="tooltip_padding_left" name="jzmdocs_settings[tooltip_padding_left]" value="<?php echo esc_attr( $settings['tooltip_padding_left'] ); ?>" class="small-text" style="width: 58px;" />
                                            <select id="tooltip_padding_unit" name="jzmdocs_settings[tooltip_padding_unit]">
                                                <option value="px" <?php selected( $settings['tooltip_padding_unit'], 'px' ); ?>>px</option>
                                                <option value="em" <?php selected( $settings['tooltip_padding_unit'], 'em' ); ?>>em</option>
                                                <option value="rem" <?php selected( $settings['tooltip_padding_unit'], 'rem' ); ?>>rem</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_shadow"><?php esc_html_e( 'Shadow', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="tooltip_shadow" name="jzmdocs_settings[tooltip_shadow]">
                                                <option value="yes" <?php selected( $settings['tooltip_shadow'], 'yes' ); ?>><?php esc_html_e( 'Yes', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['tooltip_shadow'], 'no' ); ?>><?php esc_html_e( 'No', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th><label for="tooltip_arrow"><?php esc_html_e( 'Bottom arrow', 'jzm-docs-for-elementor' ); ?></label></th>
                                        <td>
                                            <select id="tooltip_arrow" name="jzmdocs_settings[tooltip_arrow]">
                                                <option value="yes" <?php selected( $settings['tooltip_arrow'], 'yes' ); ?>><?php esc_html_e( 'Yes', 'jzm-docs-for-elementor' ); ?></option>
                                                <option value="no" <?php selected( $settings['tooltip_arrow'], 'no' ); ?>><?php esc_html_e( 'No', 'jzm-docs-for-elementor' ); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="jzmdocs-submit-bar">
                            <?php submit_button( __( 'Save Changes', 'jzm-docs-for-elementor' ), 'primary large', 'submit', false ); ?>
                        </div>
                    </form>
                </div>

                <div class="jzmdocs-settings-sidebar">
                    <div class="jzmdocs-preview-box">
                        <div class="jzmdocs-preview-header">
                            <span>👁️ <?php esc_html_e( 'Interactive Live Preview', 'jzm-docs-for-elementor' ); ?></span>
                            <small><?php esc_html_e( 'Hover an icon', 'jzm-docs-for-elementor' ); ?></small>
                        </div>
                        <div class="jzmdocs-preview-stage">
                            <div class="jzmdocs-preview-tooltip-wrap">
                                <div class="jzmdocs-preview-tooltip-item" data-tooltip-kind="cert">
                                    <span class="jzmdocs-preview-tooltip-badge"><?php esc_html_e( '1. Signed document tooltip:', 'jzm-docs-for-elementor' ); ?></span>
                                    <div id="jzmdocs-live-tooltip" class="jzmdocs-live-tooltip-box">
                                        <span id="jzmdocs-live-tooltip-text"></span>
                                        <span class="jzmdocs-live-tooltip-arrow"></span>
                                    </div>
                                </div>
                                <div class="jzmdocs-preview-tooltip-item" data-tooltip-kind="doc">
                                    <span class="jzmdocs-preview-tooltip-badge"><?php esc_html_e( '2. Unsigned file tooltip:', 'jzm-docs-for-elementor' ); ?></span>
                                    <div id="jzmdocs-live-tooltip-doc" class="jzmdocs-live-tooltip-box">
                                        <span id="jzmdocs-live-tooltip-doc-text"></span>
                                        <span class="jzmdocs-live-tooltip-arrow"></span>
                                    </div>
                                </div>
                            </div>

                            <ul id="jzmdocs-live-list">
                                <li class="jzmdocs-live-item" data-preview-type="cert">
                                    <div class="jzmdocs-live-icon-wrap" data-type="cert" data-index="1">
                                        <i id="jzmdocs-live-icon-cert" class="<?php echo esc_attr( $settings['icon_cert'] ?? 'jzm-icon jzm-icon-cert-st-rib' ); ?>"></i>
                                    </div>
                                    <div class="jzmdocs-live-content">
                                        <a href="#" class="jzmdocs-live-link"><?php esc_html_e( 'Electronic Information Environment Policy (Signed)', 'jzm-docs-for-elementor' ); ?></a>
                                    </div>
                                </li>
                                <li class="jzmdocs-live-item" data-preview-type="pdf">
                                    <div class="jzmdocs-live-icon-wrap" data-type="pdf" data-index="2">
                                        <i id="jzmdocs-live-icon-pdf" class="<?php echo esc_attr( $settings['icon_pdf'] ?? 'jzm-icon jzm-icon-pdf-st-rib' ); ?>"></i>
                                    </div>
                                    <div class="jzmdocs-live-content">
                                        <a href="#" class="jzmdocs-live-link"><?php esc_html_e( 'Academic Calendar 2026–2027 (.pdf)', 'jzm-docs-for-elementor' ); ?></a>
                                    </div>
                                </li>
                                <li class="jzmdocs-live-item is-last" data-preview-type="doc">
                                    <div class="jzmdocs-live-icon-wrap" data-type="doc" data-index="3">
                                        <i id="jzmdocs-live-icon-doc" class="<?php echo esc_attr( $settings['icon_doc'] ?? 'jzm-icon jzm-icon-doc-st-rib' ); ?>"></i>
                                    </div>
                                    <div class="jzmdocs-live-content">
                                        <a href="#" class="jzmdocs-live-link"><?php esc_html_e( 'Application Form & Details (.docx)', 'jzm-docs-for-elementor' ); ?></a>
                                    </div>
                                </li>
                            </ul>
                        </div>
                        <p class="jzmdocs-preview-hint"><?php esc_html_e( 'Short link:', 'jzm-docs-for-elementor' ); ?> <code><?php echo esc_html( $site_url ); ?>/<span id="jzmdocs-live-short-prefix"><?php echo esc_html( $settings['short_link_prefix'] ?? 'docs' ); ?></span>/policy_2026.pdf</code></p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}