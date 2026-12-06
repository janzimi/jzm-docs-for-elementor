<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_File_Manager {

    private static $instance = null;

    private $forbidden_extensions = array(
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'pgif', 'phar', 'inc',
        'htaccess', 'htpasswd', 'ini', 'env', 'sql', 'swp', 'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'bat', 'cmd',
        'svg', 'svgz', 'html', 'htm', 'shtml', 'shtm', 'xhtml', 'js', 'mjs', 'xml',
    );

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_ajax_jzmdocs_fm_list', array( $this, 'ajax_list' ) );
        add_action( 'wp_ajax_jzmdocs_fm_mkdir', array( $this, 'ajax_mkdir' ) );
        add_action( 'wp_ajax_jzmdocs_fm_upload', array( $this, 'ajax_upload' ) );
        add_action( 'wp_ajax_jzmdocs_fm_rename', array( $this, 'ajax_rename' ) );
        add_action( 'wp_ajax_jzmdocs_fm_delete', array( $this, 'ajax_delete' ) );
        add_action( 'wp_ajax_jzmdocs_fm_move', array( $this, 'ajax_move' ) );
        add_action( 'wp_ajax_jzmdocs_fm_get_meta', array( $this, 'ajax_get_meta' ) );
        add_action( 'wp_ajax_jzmdocs_fm_select', array( $this, 'ajax_get_meta' ) );

        add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

        add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_page_assets' ) );
    }

    public function register_admin_menu() {
        add_menu_page(
            __( 'Site File Manager', 'jzm-docs-for-elementor' ),
            __( 'File Manager', 'jzm-docs-for-elementor' ),
            'upload_files',
            'jzmdocs-file-manager',
            array( $this, 'render_admin_page' ),
            'dashicons-open-folder',
            58
        );
    }

    public function enqueue_admin_page_assets( $hook ) {
        if ( strpos( (string) $hook, 'jzmdocs-file-manager' ) !== false ) {
            self::enqueue_assets();
        }
    }

    public static function enqueue_assets() {
        if ( file_exists( JZMDOCS_PATH . 'assets/icons/janzimi-icons/style.css' ) ) {
            wp_enqueue_style(
                'jzmdocs-janzimi-icons',
                JZMDOCS_URL . 'assets/icons/janzimi-icons/style.css',
                array(),
                JZMDOCS_VERSION
            );
        }

        wp_enqueue_style(
            'jzmdocs-file-manager',
            JZMDOCS_URL . 'assets/css/file-manager.css',
            array( 'dashicons' ),
            JZMDOCS_VERSION
        );

        wp_enqueue_script(
            'jzmdocs-file-manager',
            JZMDOCS_URL . 'assets/js/file-manager.js',
            array( 'jquery' ),
            JZMDOCS_VERSION,
            true
        );

        $settings       = JZM_Docs_Plugin::get_settings();
        $default_folder = trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? 'wp-content/uploads' ) ), '/' );
        $nonce          = wp_create_nonce( 'jzmdocs_fm_nonce' );

        $icon_map = array(
            'library' => 'janzimi-icons',
            'cert'    => $settings['icon_cert'] ?? 'jzm-icon jzm-icon-cert-st-rib',
            'pdf'     => $settings['icon_pdf']  ?? 'jzm-icon jzm-icon-pdf-st-rib',
            'doc'     => $settings['icon_doc']  ?? 'jzm-icon jzm-icon-doc-st-rib',
            'xls'     => $settings['icon_xls']  ?? 'jzm-icon jzm-icon-xls-st-rib',
            'ppt'     => $settings['icon_ppt']  ?? 'jzm-icon jzm-icon-ppt-st-rib',
            'zip'     => $settings['icon_zip']  ?? 'jzm-icon jzm-icon-zip-st-rib',
            'file'    => $settings['icon_file'] ?? 'jzm-icon jzm-icon-file-st-rib',
        );

        $default_texts = array_values( array_unique( array(
            '',
            'list item',
            'first item (signed)',
            'second item (pdf)',
            function_exists( 'mb_strtolower' ) ? mb_strtolower( __( 'List Item', 'jzm-docs-for-elementor' ), 'UTF-8' ) : strtolower( __( 'List Item', 'jzm-docs-for-elementor' ) ),
            function_exists( 'mb_strtolower' ) ? mb_strtolower( __( 'First Item (Signed)', 'jzm-docs-for-elementor' ), 'UTF-8' ) : strtolower( __( 'First Item (Signed)', 'jzm-docs-for-elementor' ) ),
            function_exists( 'mb_strtolower' ) ? mb_strtolower( __( 'Second Item (PDF)', 'jzm-docs-for-elementor' ), 'UTF-8' ) : strtolower( __( 'Second Item (PDF)', 'jzm-docs-for-elementor' ) ),
        ) ) );

        $i18n = array(
            'modalTitleFolder'      => __( 'Select Default Folder', 'jzm-docs-for-elementor' ),
            'modalTitleFile'        => __( 'File Manager — Select Document', 'jzm-docs-for-elementor' ),
            'close'                 => __( 'Close', 'jzm-docs-for-elementor' ),
            'upTitle'               => __( 'Go up one level', 'jzm-docs-for-elementor' ),
            'upLabel'               => __( 'Up', 'jzm-docs-for-elementor' ),
            'homeTitle'             => __( 'Go to default folder', 'jzm-docs-for-elementor' ),
            'homeLabel'             => __( 'Default Folder', 'jzm-docs-for-elementor' ),
            'newFolder'             => __( 'New Folder', 'jzm-docs-for-elementor' ),
            'uploadFromPc'          => __( 'Upload Files', 'jzm-docs-for-elementor' ),
            'searchPlaceholder'     => __( 'Search in folder...', 'jzm-docs-for-elementor' ),
            'toggleView'            => __( 'Switch view (Grid / List)', 'jzm-docs-for-elementor' ),
            'refresh'               => __( 'Refresh', 'jzm-docs-for-elementor' ),
            'uploadingFiles'        => __( 'Uploading files...', 'jzm-docs-for-elementor' ),
            'dropFilesHere'         => __( 'Drop files here to upload to the current folder', 'jzm-docs-for-elementor' ),
            'loading'               => __( 'Loading...', 'jzm-docs-for-elementor' ),
            'statusHint'            => __( 'Tip: Enter — select, F2 — rename, Del — delete', 'jzm-docs-for-elementor' ),
            'promptRename'          => __( 'New name:', 'jzm-docs-for-elementor' ),
            /* translators: %s: folder name */
            'confirmDeleteFolder'   => __( 'Are you sure you want to delete the folder "%s" and all of its contents?', 'jzm-docs-for-elementor' ),
            /* translators: %s: file name */
            'confirmDeleteFile'     => __( 'Are you sure you want to delete the file "%s"?', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of selected items */
            'confirmDeleteMultiple' => __( 'Are you sure you want to delete the selected items (%d)?', 'jzm-docs-for-elementor' ),
            'promptNewFolder'       => __( 'Enter the new folder name:', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of dragged items */
            'moveItemsCount'        => __( 'Move (%d)', 'jzm-docs-for-elementor' ),
            'copied'                => __( 'Copied!', 'jzm-docs-for-elementor' ),
            'errReadFolder'         => __( 'Failed to read folder.', 'jzm-docs-for-elementor' ),
            'errConnection'         => __( 'Server connection error.', 'jzm-docs-for-elementor' ),
            /* translators: 1: number of folders, 2: number of files */
            'statusCount'           => __( 'Folders: %1$d | Files: %2$d', 'jzm-docs-for-elementor' ),
            'emptyFolder'           => __( 'This folder is empty. Drag files here or create a new folder.', 'jzm-docs-for-elementor' ),
            'unusedTitle'           => __( 'Not used in any widget list on the site', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of link clicks */
            'clicksTitle'           => __( 'Link clicks: %d', 'jzm-docs-for-elementor' ),
            'folder'                => __( 'Folder', 'jzm-docs-for-elementor' ),
            'file'                  => __( 'File', 'jzm-docs-for-elementor' ),
            'shortLinkLabel'        => __( 'Short link:', 'jzm-docs-for-elementor' ),
            'copyShortLink'         => __( 'Copy short link', 'jzm-docs-for-elementor' ),
            'checkingSig'           => __( 'Checking PDF digital signature...', 'jzm-docs-for-elementor' ),
            'signedPdf'             => __( 'Digitally signed (.pfx)', 'jzm-docs-for-elementor' ),
            'copySigData'           => __( 'Copy signature details', 'jzm-docs-for-elementor' ),
            'noSigFound'            => __( 'No digital signature found', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of pages where the file is used */
            'usedOnPages'           => __( 'Used on pages (%d):', 'jzm-docs-for-elementor' ),
            'openPageNewTab'        => __( 'Open page in a new tab', 'jzm-docs-for-elementor' ),
            'notUsedInLists'        => __( 'Not used in lists', 'jzm-docs-for-elementor' ),
            'selectThisFolder'      => __( 'Select This Folder', 'jzm-docs-for-elementor' ),
            'selectFolderTitle'     => __( 'Select Folder', 'jzm-docs-for-elementor' ),
            'selectedPath'          => __( 'Selected path:', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of selected deletable items */
            'deleteSelectedCount'   => __( 'Delete selected (%d)', 'jzm-docs-for-elementor' ),
            'deleteSelected'        => __( 'Delete selected', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of selected items */
            'selectedItemsCount'    => __( 'Selected items: %d', 'jzm-docs-for-elementor' ),
            'deletableCount'        => __( 'Deletable:', 'jzm-docs-for-elementor' ),
            'sidebarEmpty'          => __( 'Select a file or folder to view its properties, digital signature details, and available actions.', 'jzm-docs-for-elementor' ),
            'pickDocumentTooltip'   => __( 'Select document (Enter)', 'jzm-docs-for-elementor' ),
            'pickDocument'          => __( 'Select document', 'jzm-docs-for-elementor' ),
            'openInNewTab'          => __( 'Open in new tab', 'jzm-docs-for-elementor' ),
            'copyFullUrl'           => __( 'Copy direct link', 'jzm-docs-for-elementor' ),
            'translitName'          => __( 'Transliterate filename', 'jzm-docs-for-elementor' ),
            'renameTooltip'         => __( 'Rename (F2)', 'jzm-docs-for-elementor' ),
            'rename'                => __( 'Rename', 'jzm-docs-for-elementor' ),
            'deleteTooltip'         => __( 'Delete (Del)', 'jzm-docs-for-elementor' ),
            'delete'                => __( 'Delete', 'jzm-docs-for-elementor' ),
            'diskFilename'          => __( 'Filename on disk:', 'jzm-docs-for-elementor' ),
            'typeLabel'             => __( 'Type:', 'jzm-docs-for-elementor' ),
            'sizeLabel'             => __( 'Size:', 'jzm-docs-for-elementor' ),
            'modifiedLabel'         => __( 'Modified:', 'jzm-docs-for-elementor' ),
            'clicksLabel'           => __( 'Link clicks:', 'jzm-docs-for-elementor' ),
            'errCreateFolder'       => __( 'Failed to create folder.', 'jzm-docs-for-elementor' ),
            /* translators: %d: number of files being uploaded */
            'uploadingCount'        => __( 'Uploading (%d)...', 'jzm-docs-for-elementor' ),
            /* translators: %s: upload progress percentage, e.g. 45% */
            'uploadingPct'          => __( 'Uploading: %s', 'jzm-docs-for-elementor' ),
            'errUpload'             => __( 'Upload failed.', 'jzm-docs-for-elementor' ),
            'errUploadConnection'   => __( 'Connection error while uploading file.', 'jzm-docs-for-elementor' ),
            'errTranslit'           => __( 'Transliteration failed.', 'jzm-docs-for-elementor' ),
            'errRename'             => __( 'Rename failed.', 'jzm-docs-for-elementor' ),
            'errDelete'             => __( 'Delete failed.', 'jzm-docs-for-elementor' ),
            'errBatchDelete'        => __( 'Batch delete failed.', 'jzm-docs-for-elementor' ),
            'errMove'               => __( 'Move failed.', 'jzm-docs-for-elementor' ),
            /* translators: %s: selected filename */
            'edFileSelectedNoParse' => __( 'Selected file %s (automatic PDF signature parsing is disabled).', 'jzm-docs-for-elementor' ),
            'edSigDetected'         => __( 'Digital signature detected:', 'jzm-docs-for-elementor' ),
            'edSigNotFound'         => __( 'No digital signature found — file-type icon applied.', 'jzm-docs-for-elementor' ),
            'edFmNotLoaded'         => __( 'File Manager module is not loaded yet. Please refresh the editor page.', 'jzm-docs-for-elementor' ),
            'edSelectFileFirst'     => __( 'Please select a file or enter a URL first.', 'jzm-docs-for-elementor' ),
            'edExternalUrl'         => __( 'External URL detected. Digital signature reading is only available for local site files.', 'jzm-docs-for-elementor' ),
            'edReadingSig'          => __( 'Reading digital signature from file...', 'jzm-docs-for-elementor' ),
            'edSigReadError'        => __( 'Could not read the local file at this URL.', 'jzm-docs-for-elementor' ),
            'edSigConnectionError'  => __( 'Server connection error while checking digital signature.', 'jzm-docs-for-elementor' ),
        );

        wp_localize_script( 'jzmdocs-file-manager', 'jzmdocsFmConfig', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => $nonce,
            'defaultFolder' => $default_folder,
            'siteUrl'       => untrailingslashit( site_url() ),
            'autoParsePdf'  => $settings['auto_parse_pdf'] ?? 'yes',
            'autoFillText'  => $settings['auto_fill_text'] ?? 'yes',
            'titlePattern'  => $settings['title_pattern'] ?? __( 'Document', 'jzm-docs-for-elementor' ),
            'iconMap'       => $icon_map,
            'canManageAll'  => current_user_can( 'manage_options' ),
            'defaultTexts'  => $default_texts,
            'i18n'          => $i18n,
        ) );

        if ( did_action( 'elementor/editor/after_enqueue_scripts' ) && file_exists( JZMDOCS_PATH . 'assets/js/elementor-editor.js' ) ) {
            wp_enqueue_script(
                'jzmdocs-elementor-editor',
                JZMDOCS_URL . 'assets/js/elementor-editor.js',
                array( 'jquery', 'jzmdocs-file-manager' ),
                JZMDOCS_VERSION,
                true
            );
        }
    }

    public function render_admin_page() {
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access the File Manager.', 'jzm-docs-for-elementor' ) );
        }
        ?>
        <div class="wrap jzmdocs-fm-admin-wrap">
            <div class="jzmdocs-fm-page-header">
                <div class="jzmdocs-fm-page-header-left">
                    <h1><?php esc_html_e( 'Site File Manager', 'jzm-docs-for-elementor' ); ?> <span class="jzmdocs-fm-version-badge">v<?php echo esc_html( JZMDOCS_VERSION ); ?></span></h1>
                    <span class="jzmdocs-fm-subtitle"><?php esc_html_e( 'Manage documents, folders, and PDF digital signatures', 'jzm-docs-for-elementor' ); ?></span>
                </div>
                <?php if ( current_user_can( 'manage_options' ) ) : ?>
                    <div class="jzmdocs-fm-page-header-actions">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=jzmdocs-settings' ) ); ?>" class="jzmdocs-fm-btn">
                            <span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Settings', 'jzm-docs-for-elementor' ); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            <div id="jzmdocs-fm-standalone-root" class="jzmdocs-fm-standalone-container"></div>
        </div>
        <?php
    }

    private function check_request( $require_admin = false ) {
        $cap = $require_admin ? 'manage_options' : 'upload_files';
        if ( ! current_user_can( $cap ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'jzm-docs-for-elementor' ) ), 403 );
        }
    }

    private function get_fs() {
        global $wp_filesystem;
        if ( ! $wp_filesystem instanceof WP_Filesystem_Base ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        return ( $wp_filesystem instanceof WP_Filesystem_Base ) ? $wp_filesystem : null;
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

    private function resolve_safe_path( $rel_path, $must_exist = true ) {
        $root     = $this->get_root_path();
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
        $candidate = '' === $clean_rel ? $root : $root . '/' . $clean_rel;

        if ( $must_exist ) {
            $real = realpath( $candidate );
            if ( false === $real ) {
                return false;
            }
            $real_norm = untrailingslashit( wp_normalize_path( $real ) );
            if ( ! $this->is_inside_uploads_abs( $real_norm ) ) {
                return false;
            }
            return $real_norm;
        }

        $parent_real = realpath( dirname( $candidate ) );
        if ( false === $parent_real ) {
            return false;
        }
        $parent_norm = untrailingslashit( wp_normalize_path( $parent_real ) );
        if ( ! $this->is_inside_uploads_abs( $parent_norm ) ) {
            return false;
        }
        return $parent_norm . '/' . $this->utf8_basename( $candidate );
    }

    private function get_relative_path( $abs_path ) {
        $root = $this->get_root_path();
        $norm = untrailingslashit( wp_normalize_path( (string) $abs_path ) );
        if ( $norm === $root ) {
            return '';
        }
        if ( strpos( $norm, $root . '/' ) === 0 ) {
            return substr( $norm, strlen( $root ) + 1 );
        }
        return '';
    }

    private function build_file_url( $rel_path ) {
        $rel_path = trim( (string) $rel_path, '/' );
        if ( '' === $rel_path ) {
            return site_url( '/' );
        }
        $segments = explode( '/', $rel_path );
        $encoded  = array_map( 'rawurlencode', $segments );
        return site_url( '/' . implode( '/', $encoded ) );
    }

    private function is_protected_path( $rel_path ) {
        $rel_lower   = strtolower( trim( wp_normalize_path( (string) $rel_path ), '/' ) );
        $uploads_rel = strtolower( $this->get_uploads_rel_root() );

        if ( $rel_lower === $uploads_rel || strpos( $rel_lower . '/', $uploads_rel . '/' ) !== 0 ) {
            return true;
        }

        $base_lower = strtolower( $this->utf8_basename( $rel_lower ) );
        if ( '' !== $base_lower && '.' === $base_lower[0] ) {
            return true;
        }

        return false;
    }

    private function utf8_basename( $path ) {
        $path = trim( wp_normalize_path( (string) $path ), '/' );
        $pos  = strrpos( $path, '/' );
        return ( false === $pos ) ? $path : substr( $path, $pos + 1 );
    }

    private function utf8_filename_no_ext( $filename ) {
        $filename = (string) $filename;
        $pos      = strrpos( $filename, '.' );
        if ( false === $pos || 0 === $pos ) {
            return $filename;
        }
        return substr( $filename, 0, $pos );
    }

    private function utf8_extension( $filename ) {
        $filename = (string) $filename;
        $pos      = strrpos( $filename, '.' );
        if ( false === $pos || 0 === $pos ) {
            return '';
        }
        return strtolower( substr( $filename, $pos + 1 ) );
    }

    private function sanitize_entry_name( $name ) {
        $name = str_replace( "\0", '', (string) $name );
        $name = preg_replace( '/[\/\\\\<>:"|?*\x00-\x1F]/u', '', $name );
        $name = trim( (string) $name, " .\t\n\r\0\x0B" );
        return $name;
    }

    public static function get_allowed_mime_types() {
        $mimes = array(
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
            'gz|gzip'      => 'application/x-gzip',
            'tar'          => 'application/x-tar',
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
            'avif'         => 'image/avif',
            'bmp'          => 'image/bmp',
            'ico'          => 'image/x-icon',
            'mp3'          => 'audio/mpeg',
            'wav'          => 'audio/wav',
            'ogg'          => 'audio/ogg',
            'mp4'          => 'video/mp4',
            'webm'         => 'video/webm',
        );

        return apply_filters( 'jzmdocs_allowed_upload_mimes', $mimes );
    }

    private function get_allowed_extensions() {
        $exts = array();
        foreach ( array_keys( self::get_allowed_mime_types() ) as $ext_group ) {
            foreach ( explode( '|', strtolower( (string) $ext_group ) ) as $ext ) {
                if ( '' !== $ext ) {
                    $exts[] = $ext;
                }
            }
        }
        return array_values( array_unique( $exts ) );
    }

    private function is_forbidden_extension( $filename ) {
        $filename = (string) $filename;
        $lower    = strtolower( $filename );
        if ( in_array( $lower, array( '.htaccess', '.htpasswd', '.user.ini', '.env', 'wp-config.php' ), true ) ) {
            return true;
        }
        $ext = $this->utf8_extension( $filename );
        if ( in_array( $ext, $this->forbidden_extensions, true ) ) {
            return true;
        }
        if ( preg_match( '/\.(php\d?|phtml|pht|phps|pgif|phar|inc|htaccess|svgz?|s?html?|js|xml)\./i', $filename ) ) {
            return true;
        }
        return false;
    }

    private function is_allowed_filename( $filename ) {
        if ( '' === $filename || $this->is_forbidden_extension( $filename ) ) {
            return false;
        }
        $ext = $this->utf8_extension( $filename );
        if ( '' === $ext ) {
            return false;
        }
        return in_array( $ext, $this->get_allowed_extensions(), true );
    }

    private function to_lower( $str ) {
        $str = (string) $str;
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
    }

    public function ajax_list() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $settings       = JZM_Docs_Plugin::get_settings();
        $uploads_rel    = $this->get_uploads_rel_root();
        $default_folder = trim( wp_normalize_path( (string) ( $settings['default_folder'] ?? $uploads_rel ) ), '/' );
        if ( strtolower( $default_folder ) !== strtolower( $uploads_rel ) && strpos( strtolower( $default_folder ) . '/', strtolower( $uploads_rel ) . '/' ) !== 0 ) {
            $default_folder = $uploads_rel;
        }

        $requested_path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        $is_initial     = ! empty( $_POST['initial'] ) || '__DEFAULT__' === $requested_path;

        if ( '__DEFAULT__' === $requested_path || ( $is_initial && '' === $requested_path ) ) {
            $requested_path = $default_folder;
        }

        $clean_req = trim( wp_normalize_path( $requested_path ), '/' );
        if ( '' === $clean_req || strpos( strtolower( $uploads_rel ) . '/', strtolower( $clean_req ) . '/' ) === 0 ) {
            $requested_path = $uploads_rel;
            $clean_req      = $uploads_rel;
        }

        $abs_dir = $this->resolve_safe_path( $requested_path, true );

        if ( ( false === $abs_dir || ! is_dir( $abs_dir ) ) && $is_initial ) {
            if ( strtolower( $clean_req ) === strtolower( $uploads_rel ) || strpos( strtolower( $clean_req ), strtolower( $uploads_rel ) . '/' ) === 0 ) {
                $target_create = $this->get_root_path() . '/' . $clean_req;
                wp_mkdir_p( $target_create );
                $abs_dir = $this->resolve_safe_path( $clean_req, true );
            }
            if ( false === $abs_dir || ! is_dir( $abs_dir ) ) {
                $abs_dir = $this->get_uploads_root_path();
            }
        }

        if ( false === $abs_dir || ! is_dir( $abs_dir ) || ! is_readable( $abs_dir ) ) {
            wp_send_json_error( array( 'message' => __( 'Folder not found or not readable.', 'jzm-docs-for-elementor' ) ) );
        }

        $current_rel = $this->get_relative_path( $abs_dir );
        $parent_rel  = null;
        if ( strtolower( $current_rel ) !== strtolower( $uploads_rel ) ) {
            $parent_dir = dirname( $current_rel );
            if ( '.' !== $parent_dir && '' !== $parent_dir ) {
                $parent_rel = $parent_dir;
            }
        }

        $entries = scandir( $abs_dir );
        if ( false === $entries ) {
            wp_send_json_error( array( 'message' => __( 'Failed to read directory contents.', 'jzm-docs-for-elementor' ) ) );
        }

        $folders = array();
        $files   = array();

        foreach ( $entries as $entry ) {
            if ( '.' === $entry || '..' === $entry || '.' === $entry[0] ) {
                continue;
            }

            $full_path = $abs_dir . '/' . $entry;
            if ( is_link( $full_path ) ) {
                $link_real = realpath( $full_path );
                if ( false === $link_real || ! $this->is_inside_uploads_abs( $link_real ) ) {
                    continue;
                }
            }

            $rel_path = '' === $current_rel ? $entry : $current_rel . '/' . $entry;
            $mtime    = file_exists( $full_path ) ? filemtime( $full_path ) : false;
            $date_fmt = $mtime ? wp_date( 'd.m.Y H:i', $mtime ) : '';

            if ( is_dir( $full_path ) ) {
                $folders[] = array(
                    'type'      => 'dir',
                    'name'      => $entry,
                    'path'      => $rel_path,
                    'mtime'     => $mtime ? (int) $mtime : 0,
                    'date'      => $date_fmt,
                    'protected' => $this->is_protected_path( $rel_path ),
                );
            } else {
                $size        = is_readable( $full_path ) ? filesize( $full_path ) : 0;
                $size_int    = false !== $size ? (int) $size : 0;
                $ext         = $this->utf8_extension( $entry );
                $in_def_dir  = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::is_inside_default_folder( $rel_path ) : false;
                $name_no_ext = ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) )
                    ? JZM_Docs_Short_Links::get_original_title( $rel_path, $this->utf8_filename_no_ext( $entry ) )
                    : $this->utf8_filename_no_ext( $entry );
                $size_fmt    = (string) size_format( $size_int, 1 );

                $files[] = array(
                    'type'            => 'file',
                    'name'            => $entry,
                    'nameWithoutExt'  => $name_no_ext,
                    'name_no_ext'     => $name_no_ext,
                    'path'            => $rel_path,
                    'url'             => $this->build_file_url( $rel_path ),
                    'inDefaultFolder' => $in_def_dir,
                    'clicks'          => ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) ? JZM_Docs_Short_Links::get_clicks_count( $rel_path ) : 0,
                    'isUnused'        => ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) ? ! JZM_Docs_Short_Links::is_file_used( $rel_path ) : false,
                    'needsTranslit'   => ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) ? JZM_Docs_Short_Links::needs_translit( $entry ) : false,
                    'ext'             => $ext,
                    'size'            => $size_fmt,
                    'size_raw'        => $size_int,
                    'sizeFormatted'   => $size_fmt,
                    'mtime'           => $mtime ? (int) $mtime : 0,
                    'date'            => $date_fmt,
                    'isImage'         => in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ), true ),
                    'isPdf'           => ( 'pdf' === $ext ),
                    'protected'       => $this->is_protected_path( $rel_path ),
                );
            }
        }

        usort( $folders, function( $a, $b ) {
            return strnatcasecmp( $this->to_lower( $a['name'] ), $this->to_lower( $b['name'] ) );
        } );
        usort( $files, function( $a, $b ) {
            $title_a = $this->to_lower( ( $a['nameWithoutExt'] ?? $a['name'] ) . '.' . ( $a['ext'] ?? '' ) );
            $title_b = $this->to_lower( ( $b['nameWithoutExt'] ?? $b['name'] ) . '.' . ( $b['ext'] ?? '' ) );
            return strnatcasecmp( $title_a, $title_b );
        } );

        $breadcrumbs = array(
            array(
                'name' => $this->utf8_basename( $uploads_rel ),
                'path' => $uploads_rel,
            ),
        );

        if ( strtolower( $current_rel ) !== strtolower( $uploads_rel ) && strpos( strtolower( $current_rel ), strtolower( $uploads_rel ) . '/' ) === 0 ) {
            $sub_rel = substr( $current_rel, strlen( $uploads_rel ) + 1 );
            $accum   = $uploads_rel;
            foreach ( explode( '/', $sub_rel ) as $seg ) {
                if ( '' === $seg ) {
                    continue;
                }
                $accum         .= '/' . $seg;
                $breadcrumbs[]  = array(
                    'name' => $seg,
                    'path' => $accum,
                );
            }
        }

        wp_send_json_success( array(
            'currentPath'    => $current_rel,
            'current_path'   => $current_rel,
            'parent_path'    => $parent_rel,
            'default_folder' => $default_folder,
            'breadcrumbs'    => $breadcrumbs,
            'items'          => array_merge( $folders, $files ),
            'writable'       => wp_is_writable( $abs_dir ),
        ) );
    }

    public function ajax_mkdir() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $parent_rel  = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        $folder_raw  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $folder_name = $this->sanitize_entry_name( $folder_raw );

        if ( '' === $folder_name || $this->is_forbidden_extension( $folder_name ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter a valid and safe folder name.', 'jzm-docs-for-elementor' ) ) );
        }

        $parent_abs = $this->resolve_safe_path( $parent_rel, true );
        if ( false === $parent_abs || ! is_dir( $parent_abs ) || ! wp_is_writable( $parent_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'Current directory is not writable.', 'jzm-docs-for-elementor' ) ) );
        }

        $new_dir_abs = $parent_abs . '/' . $folder_name;
        if ( file_exists( $new_dir_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'A folder or file with this name already exists.', 'jzm-docs-for-elementor' ) ) );
        }

        if ( ! wp_mkdir_p( $new_dir_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'Failed to create folder. Please check server permissions.', 'jzm-docs-for-elementor' ) ) );
        }

        clearstatcache();
        $parent_clean = $this->get_relative_path( $parent_abs );

        wp_send_json_success( array(
            'message'     => __( 'Folder created.', 'jzm-docs-for-elementor' ),
            'path'        => $this->get_relative_path( $new_dir_abs ),
            'parent_path' => $parent_clean,
        ) );
    }

    public function ajax_upload() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $target_rel = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        $target_abs = $this->resolve_safe_path( $target_rel, true );

        if ( false === $target_abs || ! is_dir( $target_abs ) || ! wp_is_writable( $target_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'Directory is not writable.', 'jzm-docs-for-elementor' ) ) );
        }

        if ( empty( $_FILES['files'] ) || empty( $_FILES['files']['name'] ) || ! is_array( $_FILES['files']['name'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No files were uploaded or the server upload_max_filesize limit was exceeded.', 'jzm-docs-for-elementor' ) ) );
        }

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $settings      = JZM_Docs_Plugin::get_settings();
        $auto_translit = ( $settings['auto_translit'] ?? 'yes' ) === 'yes';
        $auto_parse    = ( $settings['auto_parse_pdf'] ?? 'yes' ) === 'yes';
        $allowed_mimes = self::get_allowed_mime_types();

        $uploads_root = $this->get_uploads_root_path();
        $sub_rel      = ( $target_abs === $uploads_root )
            ? ''
            : '/' . ltrim( substr( $target_abs, strlen( $uploads_root ) ), '/' );

        $override_upload_dir = function( $dirs ) use ( $target_abs, $sub_rel ) {
            $dirs['subdir'] = $sub_rel;
            $dirs['path']   = $target_abs;
            $dirs['url']    = untrailingslashit( $dirs['baseurl'] ) . $sub_rel;
            return $dirs;
        };

        $uploaded_items = array();
        $errors         = array();
        $count          = count( $_FILES['files']['name'] );

        add_filter( 'upload_dir', $override_upload_dir, 999 );

        try {
            for ( $i = 0; $i < $count; $i++ ) {
                $err_code = isset( $_FILES['files']['error'][ $i ] ) ? absint( $_FILES['files']['error'][ $i ] ) : UPLOAD_ERR_NO_FILE;
                $raw_name = isset( $_FILES['files']['name'][ $i ] ) ? sanitize_text_field( wp_unslash( $_FILES['files']['name'][ $i ] ) ) : '';
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $tmp_name = isset( $_FILES['files']['tmp_name'][ $i ] ) ? (string) $_FILES['files']['tmp_name'][ $i ] : '';

                if ( UPLOAD_ERR_OK !== $err_code ) {
                    $errors[] = sprintf(
                        /* translators: 1: filename, 2: PHP upload error code */
                        __( '%1$s: upload error (code %2$d).', 'jzm-docs-for-elementor' ),
                        $raw_name,
                        $err_code
                    );
                    continue;
                }

                $orig_name = $this->sanitize_entry_name( $raw_name );
                if ( '' === $orig_name ) {
                    continue;
                }

                if ( ! $this->is_allowed_filename( $orig_name ) ) {
                    $errors[] = sprintf(
                        /* translators: %s: filename */
                        __( '%s: file type is not allowed by security policy.', 'jzm-docs-for-elementor' ),
                        $orig_name
                    );
                    continue;
                }

                if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
                    $errors[] = sprintf(
                        /* translators: %s: filename */
                        __( '%s: invalid temporary upload file.', 'jzm-docs-for-elementor' ),
                        $orig_name
                    );
                    continue;
                }

                $original_human_title = $this->utf8_filename_no_ext( $orig_name );

                $disk_name = $orig_name;
                if ( $auto_translit && class_exists( 'JZM_Docs_Short_Links' ) ) {
                    $disk_name = JZM_Docs_Short_Links::transliterate_filename( $orig_name );
                }

                $single_file = array(
                    'name'     => $disk_name,
                    'type'     => isset( $_FILES['files']['type'][ $i ] ) ? sanitize_mime_type( wp_unslash( $_FILES['files']['type'][ $i ] ) ) : '',
                    'tmp_name' => $tmp_name,
                    'error'    => $err_code,
                    'size'     => isset( $_FILES['files']['size'][ $i ] ) ? absint( $_FILES['files']['size'][ $i ] ) : 0,
                );

                $moved = wp_handle_upload(
                    $single_file,
                    array(
                        'test_form' => false,
                        'mimes'     => $allowed_mimes,
                    )
                );

                if ( isset( $moved['error'] ) ) {
                    $errors[] = $orig_name . ': ' . $moved['error'];
                    continue;
                }

                if ( ! empty( $moved['file'] ) && is_file( $moved['file'] ) ) {
                    $dest_abs = wp_normalize_path( $moved['file'] );
                    if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
                        $uploaded_rel = $this->get_relative_path( $dest_abs );
                        JZM_Docs_Short_Links::save_original_title( $uploaded_rel, $original_human_title );
                    }
                    $uploaded_items[] = $this->build_file_payload( $dest_abs, $auto_parse );
                } else {
                    $errors[] = sprintf(
                        /* translators: %s: filename */
                        __( '%s: failed to save file to disk.', 'jzm-docs-for-elementor' ),
                        $orig_name
                    );
                }
            }
        } finally {
            remove_filter( 'upload_dir', $override_upload_dir, 999 );
        }

        if ( empty( $uploaded_items ) && ! empty( $errors ) ) {
            wp_send_json_error( array( 'message' => implode( "\n", $errors ) ) );
        }

        if ( ! empty( $uploaded_items ) && class_exists( 'JZM_Docs_Short_Links' ) ) {
            JZM_Docs_Short_Links::clear_dashboard_cache();
        }

        wp_send_json_success( array(
            'message'  => sprintf(
                /* translators: %d: number of uploaded files */
                __( 'Uploaded files: %d', 'jzm-docs-for-elementor' ),
                count( $uploaded_items )
            ),
            'uploaded' => $uploaded_items,
            'errors'   => $errors,
        ) );
    }

    public function ajax_rename() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $old_rel    = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        $new_raw    = isset( $_POST['new_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_name'] ) ) : '';
        $input_name = $this->sanitize_entry_name( $new_raw );

        if ( '' === $input_name ) {
            wp_send_json_error( array( 'message' => __( 'Please specify a valid new name.', 'jzm-docs-for-elementor' ) ) );
        }

        $old_abs = $this->resolve_safe_path( $old_rel, true );
        if ( false === $old_abs ) {
            wp_send_json_error( array( 'message' => __( 'Source item not found.', 'jzm-docs-for-elementor' ) ) );
        }

        $actual_old_rel = $this->get_relative_path( $old_abs );
        if ( $this->is_protected_path( $actual_old_rel ) ) {
            wp_send_json_error( array( 'message' => __( 'Protected system item cannot be renamed.', 'jzm-docs-for-elementor' ) ) );
        }

        $is_file       = is_file( $old_abs );
        $new_disk_name = $input_name;
        $human_title   = '';

        if ( $is_file ) {
            $old_ext = $this->utf8_extension( $old_abs );
            $in_ext  = $this->utf8_extension( $input_name );

            if ( '' === $in_ext && '' !== $old_ext ) {
                $human_title    = $input_name;
                $input_with_ext = $input_name . '.' . $old_ext;
            } else {
                $human_title    = $this->utf8_filename_no_ext( $input_name );
                $input_with_ext = $input_name;
            }

            if ( ! $this->is_allowed_filename( $input_with_ext ) ) {
                wp_send_json_error( array( 'message' => __( 'File extension is not allowed.', 'jzm-docs-for-elementor' ) ) );
            }

            $settings      = JZM_Docs_Plugin::get_settings();
            $auto_translit = ( $settings['auto_translit'] ?? 'yes' ) === 'yes';

            if ( $auto_translit && class_exists( 'JZM_Docs_Short_Links' ) ) {
                $new_disk_name = JZM_Docs_Short_Links::transliterate_filename( $input_with_ext );
            } else {
                $new_disk_name = $input_with_ext;
            }
        } elseif ( $this->is_forbidden_extension( $input_name ) ) {
            wp_send_json_error( array( 'message' => __( 'Folder name is not allowed.', 'jzm-docs-for-elementor' ) ) );
        }

        $dir_abs = dirname( $old_abs );
        $new_abs = $dir_abs . '/' . $new_disk_name;

        if ( $new_abs !== $old_abs && file_exists( $new_abs ) ) {
            if ( ! $is_file ) {
                wp_send_json_error( array( 'message' => __( 'A folder with this name already exists.', 'jzm-docs-for-elementor' ) ) );
            }
            $new_disk_name = $this->get_unique_filename( $dir_abs, $new_disk_name );
            $new_abs       = $dir_abs . '/' . $new_disk_name;
        }

        if ( $new_abs !== $old_abs ) {
            $fs = $this->get_fs();
            if ( ! $fs || ! $fs->move( $old_abs, $new_abs, false ) ) {
                wp_send_json_error( array( 'message' => __( 'Failed to rename. Please check permissions.', 'jzm-docs-for-elementor' ) ) );
            }
        }

        $new_rel = $this->get_relative_path( $new_abs );

        if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
            if ( $new_rel !== $actual_old_rel ) {
                JZM_Docs_Short_Links::sync_on_rename( $actual_old_rel, $new_rel );
            }
            if ( $is_file ) {
                JZM_Docs_Short_Links::save_original_title( $new_rel, $human_title );
            }
        }

        wp_send_json_success( array(
            'message' => __( 'Renamed successfully.', 'jzm-docs-for-elementor' ),
            'newPath' => $new_rel,
        ) );
    }

    public function ajax_move() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $raw_paths = array();
        if ( ! empty( $_POST['paths'] ) && is_array( $_POST['paths'] ) ) {
            $raw_paths = array_map( 'sanitize_text_field', wp_unslash( $_POST['paths'] ) );
        } elseif ( isset( $_POST['path'] ) && '' !== $_POST['path'] ) {
            $raw_paths = array( sanitize_text_field( wp_unslash( $_POST['path'] ) ) );
        }

        $target_rel = isset( $_POST['target_dir'] ) ? sanitize_text_field( wp_unslash( $_POST['target_dir'] ) ) : '';
        $target_abs = $this->resolve_safe_path( $target_rel, true );

        if ( false === $target_abs || ! is_dir( $target_abs ) || ! wp_is_writable( $target_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'Target folder not found or not writable.', 'jzm-docs-for-elementor' ) ) );
        }

        if ( empty( $raw_paths ) ) {
            wp_send_json_error( array( 'message' => __( 'No items selected to move.', 'jzm-docs-for-elementor' ) ) );
        }

        $fs = $this->get_fs();
        if ( ! $fs ) {
            wp_send_json_error( array( 'message' => __( 'Filesystem is not writable.', 'jzm-docs-for-elementor' ) ) );
        }

        $moved_count = 0;
        $errors      = array();

        foreach ( $raw_paths as $src_rel ) {
            $src_abs = $this->resolve_safe_path( $src_rel, true );
            if ( false === $src_abs ) {
                continue;
            }

            $actual_src_rel = $this->get_relative_path( $src_abs );
            $base_name      = $this->utf8_basename( $src_abs );

            if ( $this->is_protected_path( $actual_src_rel ) ) {
                $errors[] = sprintf(
                    /* translators: %s: item name */
                    __( '%s: protected system item.', 'jzm-docs-for-elementor' ),
                    $base_name
                );
                continue;
            }

            if ( wp_normalize_path( dirname( $src_abs ) ) === $target_abs ) {
                continue;
            }

            if ( is_dir( $src_abs ) && ( $target_abs === $src_abs || strpos( $target_abs . '/', $src_abs . '/' ) === 0 ) ) {
                $errors[] = sprintf(
                    /* translators: %s: folder name */
                    __( '%s: cannot move a folder into itself.', 'jzm-docs-for-elementor' ),
                    $base_name
                );
                continue;
            }

            $dest_name = $base_name;
            if ( file_exists( $target_abs . '/' . $dest_name ) ) {
                if ( is_dir( $src_abs ) ) {
                    $errors[] = sprintf(
                        /* translators: %s: folder name */
                        __( '%s: a folder with this name already exists in the destination.', 'jzm-docs-for-elementor' ),
                        $base_name
                    );
                    continue;
                }
                $dest_name = $this->get_unique_filename( $target_abs, $base_name );
            }

            $dest_abs = $target_abs . '/' . $dest_name;

            if ( $fs->move( $src_abs, $dest_abs, false ) ) {
                $moved_count++;
                $new_rel = $this->get_relative_path( $dest_abs );
                if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
                    JZM_Docs_Short_Links::sync_on_rename( $actual_src_rel, $new_rel );
                }
            } else {
                $errors[] = sprintf(
                    /* translators: %s: item name */
                    __( '%s: failed to move (check permissions).', 'jzm-docs-for-elementor' ),
                    $base_name
                );
            }
        }

        if ( 0 === $moved_count && ! empty( $errors ) ) {
            wp_send_json_error( array( 'message' => implode( "\n", $errors ) ) );
        }

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %d: number of moved items */
                __( 'Moved items: %d', 'jzm-docs-for-elementor' ),
                $moved_count
            ),
            'moved'   => $moved_count,
            'errors'  => $errors,
        ) );
    }

    public function ajax_delete() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $raw_paths = array();
        if ( ! empty( $_POST['paths'] ) && is_array( $_POST['paths'] ) ) {
            $raw_paths = array_map( 'sanitize_text_field', wp_unslash( $_POST['paths'] ) );
        } elseif ( isset( $_POST['path'] ) && '' !== $_POST['path'] ) {
            $raw_paths = array( sanitize_text_field( wp_unslash( $_POST['path'] ) ) );
        }

        if ( empty( $raw_paths ) ) {
            wp_send_json_error( array( 'message' => __( 'No items selected to delete.', 'jzm-docs-for-elementor' ) ) );
        }

        $fs            = $this->get_fs();
        $deleted_count = 0;
        $errors        = array();

        foreach ( $raw_paths as $target_rel ) {
            $target_abs = $this->resolve_safe_path( $target_rel, true );
            if ( false === $target_abs ) {
                continue;
            }

            $actual_rel = $this->get_relative_path( $target_abs );
            if ( $this->is_protected_path( $actual_rel ) ) {
                $errors[] = sprintf(
                    /* translators: %s: item name */
                    __( '%s: protected system item.', 'jzm-docs-for-elementor' ),
                    $this->utf8_basename( $actual_rel )
                );
                continue;
            }

            if ( is_dir( $target_abs ) ) {
                $deleted = $fs ? $fs->delete( $target_abs, true ) : false;
            } else {
                wp_delete_file( $target_abs );
                $deleted = ! file_exists( $target_abs );
            }

            if ( $deleted ) {
                $deleted_count++;
                if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
                    JZM_Docs_Short_Links::sync_on_delete( $actual_rel );
                }
            } else {
                $errors[] = sprintf(
                    /* translators: %s: item name */
                    __( '%s: permission error.', 'jzm-docs-for-elementor' ),
                    $this->utf8_basename( $actual_rel )
                );
            }
        }

        if ( 0 === $deleted_count && ! empty( $errors ) ) {
            wp_send_json_error( array( 'message' => implode( "\n", $errors ) ) );
        }

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %d: number of deleted items */
                __( 'Deleted items: %d', 'jzm-docs-for-elementor' ),
                $deleted_count
            ),
            'errors'  => $errors,
        ) );
    }

    public function ajax_get_meta() {
        check_ajax_referer( 'jzmdocs_fm_nonce', 'nonce' );
        $this->check_request();

        $file_rel = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        if ( class_exists( 'JZM_Docs_Short_Links' ) ) {
            $file_rel = JZM_Docs_Short_Links::resolve_to_relative_path( $file_rel );
        }

        $file_abs = $this->resolve_safe_path( $file_rel, true );

        if ( false === $file_abs || ! is_file( $file_abs ) ) {
            wp_send_json_error( array( 'message' => __( 'File not found.', 'jzm-docs-for-elementor' ) ) );
        }

        wp_send_json_success( $this->build_file_payload( $file_abs, true ) );
    }

    private function build_file_payload( $abs_path, $parse_signature = false ) {
        $rel_path    = $this->get_relative_path( $abs_path );
        $name        = $this->utf8_basename( $abs_path );
        $in_def_dir  = class_exists( 'JZM_Docs_Short_Links' ) ? JZM_Docs_Short_Links::is_inside_default_folder( $rel_path ) : false;
        $name_no_ext = ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) )
            ? JZM_Docs_Short_Links::get_original_title( $rel_path, $this->utf8_filename_no_ext( $name ) )
            : $this->utf8_filename_no_ext( $name );
        $ext         = $this->utf8_extension( $name );
        $size_raw    = is_readable( $abs_path ) ? filesize( $abs_path ) : 0;
        $size        = false !== $size_raw ? (int) $size_raw : 0;
        $size_fmt    = (string) size_format( $size, 1 );
        $mtime_raw   = is_readable( $abs_path ) ? filemtime( $abs_path ) : false;
        $mtime       = false !== $mtime_raw ? (int) $mtime_raw : time();
        $is_prot     = $this->is_protected_path( $rel_path ) || $this->is_forbidden_extension( $name );

        $settings        = JZM_Docs_Plugin::get_settings();
        $use_short_links = ( $settings['use_short_links'] ?? 'yes' ) === 'yes';

        $direct_url = $this->build_file_url( $rel_path );
        $short_url  = ( $in_def_dir && ! $is_prot && class_exists( 'JZM_Docs_Short_Links' ) )
            ? JZM_Docs_Short_Links::get_short_url( $rel_path )
            : '';

        $sig_data = array(
            'has_signature' => false,
            'formatted'     => '',
        );

        if ( $parse_signature && 'pdf' === $ext && class_exists( 'JZM_Docs_PDF_Sig_Parser' ) ) {
            $sig_data = JZM_Docs_PDF_Sig_Parser::parse_file( $abs_path );
            if ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) {
                JZM_Docs_Short_Links::save_sig_status( $rel_path, ! empty( $sig_data['has_signature'] ) );
            }
        }

        $used_pages = ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) )
            ? JZM_Docs_Short_Links::get_file_used_pages( $rel_path )
            : array();

        return array(
            'type'            => 'file',
            'name'            => $name,
            'nameWithoutExt'  => $name_no_ext,
            'name_no_ext'     => $name_no_ext,
            'path'            => $rel_path,
            'url'             => ( $in_def_dir && $use_short_links && '' !== $short_url ) ? $short_url : $direct_url,
            'shortUrl'        => $short_url,
            'directUrl'       => $direct_url,
            'inDefaultFolder' => $in_def_dir,
            'clicks'          => ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) ? JZM_Docs_Short_Links::get_clicks_count( $rel_path ) : 0,
            'isUnused'        => $in_def_dir ? empty( $used_pages ) : false,
            'usedOnPages'     => $used_pages,
            'needsTranslit'   => ( $in_def_dir && class_exists( 'JZM_Docs_Short_Links' ) ) ? JZM_Docs_Short_Links::needs_translit( $name ) : false,
            'ext'             => $ext,
            'size'            => $size_fmt,
            'size_raw'        => $size,
            'sizeFormatted'   => $size_fmt,
            'date'            => wp_date( 'd.m.Y H:i', $mtime ),
            'isImage'         => in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ), true ),
            'isPdf'           => ( 'pdf' === $ext ),
            'protected'       => $is_prot,
            'signature'       => $sig_data,
        );
    }

    private function get_unique_filename( $dir_abs, $filename ) {
        if ( ! file_exists( $dir_abs . '/' . $filename ) ) {
            return $filename;
        }
        $base    = $this->utf8_filename_no_ext( $filename );
        $ext     = $this->utf8_extension( $filename );
        $dot_ext = '' !== $ext ? '.' . $ext : '';

        $counter = 2;
        while ( file_exists( $dir_abs . '/' . $base . '_' . $counter . $dot_ext ) ) {
            $counter++;
        }
        return $base . '_' . $counter . $dot_ext;
    }
}