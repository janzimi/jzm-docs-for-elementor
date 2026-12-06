<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function jzmdocs_uninstall_site() {
    global $wpdb;

    $options = array(
        'jzmdocs_settings',
        'jzmdocs_short_links_map',
        'jzmdocs_original_titles_map',
        'jzmdocs_file_clicks_map',
        'jzmdocs_file_clicks_daily',
        'jzmdocs_file_usage_map',
        'jzmdocs_sig_index',
    );

    foreach ( $options as $option ) {
        delete_option( $option );
    }

    delete_transient( 'jzmdocs_dashboard_stats' );
    delete_transient( 'jzmdocs_activation_redirect' );

    $sig_like         = $wpdb->esc_like( '_transient_jzmdocs_sig_' ) . '%';
    $sig_timeout_like = $wpdb->esc_like( '_transient_timeout_jzmdocs_sig_' ) . '%';
    $clk_like         = $wpdb->esc_like( '_transient_jzmdocs_clk_' ) . '%';
    $clk_timeout_like = $wpdb->esc_like( '_transient_timeout_jzmdocs_clk_' ) . '%';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing dynamic plugin transients on uninstall.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE %s
                OR option_name LIKE %s
                OR option_name LIKE %s
                OR option_name LIKE %s",
            $sig_like,
            $sig_timeout_like,
            $clk_like,
            $clk_timeout_like
        )
    );
}

function jzmdocs_run_uninstall() {
    if ( is_multisite() ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );

        foreach ( $site_ids as $site_id ) {
            switch_to_blog( (int) $site_id );
            jzmdocs_uninstall_site();
            restore_current_blog();
        }
    } else {
        jzmdocs_uninstall_site();
    }
}

jzmdocs_run_uninstall();