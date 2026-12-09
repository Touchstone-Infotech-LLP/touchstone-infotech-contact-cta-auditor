<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class TSLG_Jobs {
    public static function tables() { global $wpdb; return array( $wpdb->prefix . 'tslg_runs', $wpdb->prefix . 'tslg_pages' ); }
    public static function defaults() { return array( 'phone' => array(), 'whatsapp' => array(), 'email' => array(), 'weekly' => 1, 'alerts' => 1, 'report_recipients' => array(), 'report_frequency' => 'new', 'missing' => 0, 'erase' => 1 ); }
    public static function config() { return wp_parse_args( get_option( 'tslg_settings', array() ), self::defaults() ); }
    /** Accept bare mailboxes only; never pass user-supplied headers to wp_mail. */
    public static function valid_recipient( $value ) {
        return is_string( $value ) && strlen( $value ) <= 254 && ! preg_match( '/[\x00-\x20\x7f]/', $value ) && (bool) is_email( $value );
    }
    public static function recipients( $settings, $admin_email ) {
        $custom = $settings['report_recipients'] ?? array();
        if ( ! is_array( $custom ) ) { return array(); }
        if ( ! $custom ) { return self::valid_recipient( $admin_email ) ? array( $admin_email ) : array(); }
        $valid = array();
        foreach ( array_slice( $custom, 0, 10 ) as $address ) {
            if ( self::valid_recipient( $address ) ) { $valid[ strtolower( $address ) ] = $address; }
        }
        return array_values( $valid );
    }
    public static function should_report( $started, $current, $stats ) {
        return ! empty( $started['alerts'] ) && ! empty( $current['alerts'] ) && ( 'every' === ( $current['report_frequency'] ?? 'new' ) || $stats['new_count'] > 0 );
    }
    public static function report_body( $stats, $url ) {
        $score = $stats['complete'] ? round( 100 * $stats['clean'] / $stats['complete'] ) . '%' : __( 'Not available', 'touchstone-infotech-contact-cta-auditor' );
        return sprintf(
            /* translators: %1$d: attempted pages, %2$d: fully scanned pages, %3$d: incomplete pages, %4$s: health score, %5$d: critical findings, %6$d: warnings, %7$d: new findings, %8$d: unverified CTA targets, %9$s: report URL. */
            __( "Contact & CTA Auditor website audit report\n\nPages attempted: %1\$d\nFully scanned: %2\$d\nIncomplete or unavailable: %3\$d\nContact health: %4\$s\nCritical findings: %5\$d\nWarnings: %6\$d\nNew critical or warning findings: %7\$d\nUnverified CTA targets: %8\$d\n\nView the full report (administrator login required): %9\$s", 'touchstone-infotech-contact-cta-auditor' ),
            $stats['scanned'], $stats['complete'], $stats['scanned'] - $stats['complete'], $score, $stats['critical'], $stats['warnings'], $stats['new_count'], $stats['unchecked'], $url );
    }
    public static function send_report( $recipients, $subject, $body ) {
        if ( ! $recipients ) { return 'failed'; }
        $accepted = 0;
        foreach ( $recipients as $recipient ) {
            if ( self::valid_recipient( $recipient ) && wp_mail( $recipient, $subject, $body ) ) { ++$accepted; }
        }
        return $accepted === count( $recipients ) ? 'accepted' : ( $accepted ? 'partial' : 'failed' );
    }
    public static function activate( $network = false ) {
        if ( $network && is_multisite() ) { wp_die( esc_html__( 'Activate Contact & CTA Auditor separately on each site, not network-wide.', 'touchstone-infotech-contact-cta-auditor' ) ); }
        global $wpdb; list( $runs, $pages ) = self::tables(); $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE $runs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            status varchar(20) NOT NULL,
            mode varchar(12) NOT NULL,
            started datetime NOT NULL,
            finished datetime DEFAULT NULL,
            cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            max_id bigint(20) unsigned NOT NULL DEFAULT 0,
            total bigint(20) unsigned NOT NULL DEFAULT 0,
            previous_id bigint(20) unsigned NOT NULL DEFAULT 0,
            config longtext NOT NULL,
            notice varchar(20) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY status (status)
        ) $charset;" );
        dbDelta( "CREATE TABLE $pages (
            run_id bigint(20) unsigned NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            title text NOT NULL,
            url text NOT NULL,
            status varchar(12) NOT NULL,
            contacts int unsigned NOT NULL DEFAULT 0,
            valid_count int unsigned NOT NULL DEFAULT 0,
            ctas int unsigned NOT NULL DEFAULT 0,
            unchecked int unsigned NOT NULL DEFAULT 0,
            critical_count int unsigned NOT NULL DEFAULT 0,
            warning_count int unsigned NOT NULL DEFAULT 0,
            info_count int unsigned NOT NULL DEFAULT 0,
            new_count int unsigned NOT NULL DEFAULT 0,
            issues longtext NOT NULL,
            PRIMARY KEY  (run_id,post_id)
        ) $charset;" );
        add_option( 'tslg_settings', self::defaults(), '', false ); self::sync_schedule();
    }
    public static function deactivate() { wp_clear_scheduled_hook( 'tslg_weekly' ); wp_clear_scheduled_hook( 'tslg_worker' ); }
    public static function sync_schedule() {
        if ( ! empty( self::config()['weekly'] ) ) { if ( ! wp_next_scheduled( 'tslg_weekly' ) ) { wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', 'tslg_weekly' ); } }
        else { wp_clear_scheduled_hook( 'tslg_weekly' ); }
    }
    public static function queue() { if ( ! wp_next_scheduled( 'tslg_worker' ) ) { wp_schedule_single_event( time() + 10, 'tslg_worker' ); } }
    private static function lock() {
        global $wpdb;
        $value = ( time() + 180 ) . ':' . wp_generate_uuid4();
        if ( add_option( 'tslg_lock', $value, '', false ) ) { return $value; }
        $old = get_option( 'tslg_lock', '' );
        if ( (int) $old < time() && $old ) {
            // Compare-and-delete so an expired worker cannot delete a replacement lock.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-delete lock; option cache is explicitly invalidated below.
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE option_name = %s AND option_value = %s", $wpdb->options, 'tslg_lock', $old ) );
            wp_cache_delete( 'tslg_lock', 'options' ); wp_cache_delete( 'notoptions', 'options' );
            if ( add_option( 'tslg_lock', $value, '', false ) ) { return $value; }
        }
        return false;
    }
    private static function unlock( $value ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-delete lock; option cache is explicitly invalidated below.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE option_name = %s AND option_value = %s", $wpdb->options, 'tslg_lock', $value ) );
        wp_cache_delete( 'tslg_lock', 'options' ); wp_cache_delete( 'notoptions', 'options' );
    }
    public static function latest() {
        global $wpdb; list( $runs ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i ORDER BY id DESC LIMIT 1", $runs ), ARRAY_A );
    }
    public static function active() {
        global $wpdb; list( $runs ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'running' ORDER BY id DESC LIMIT 1", $runs ), ARRAY_A );
    }
    public static function get( $id ) {
        global $wpdb; list( $runs ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $runs, $id ), ARRAY_A );
    }
    public static function history() {
        global $wpdb; list( $runs ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return $wpdb->get_results( $wpdb->prepare( "SELECT id,status,mode,started,finished,total,notice FROM %i ORDER BY id DESC LIMIT 5", $runs ), ARRAY_A );
    }
    public static function summary( $id ) {
        global $wpdb; list( , $pages ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        $result = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) scanned, COALESCE(SUM(status='ok'),0) complete, COALESCE(SUM(status='ok' AND critical_count=0 AND warning_count=0),0) clean, COALESCE(SUM(contacts),0) contacts, COALESCE(SUM(valid_count),0) valid, COALESCE(SUM(ctas),0) ctas, COALESCE(SUM(unchecked),0) unchecked, COALESCE(SUM(critical_count),0) critical, COALESCE(SUM(warning_count),0) warnings, COALESCE(SUM(info_count),0) info, COALESCE(SUM(new_count),0) new_count FROM %i WHERE run_id=%d", $pages, $id ), ARRAY_A );
        return array_map( 'intval', $result ?: array_fill_keys( array( 'scanned','complete','clean','contacts','valid','ctas','unchecked','critical','warnings','info','new_count' ), 0 ) );
    }
    public static function weekly() { if ( ! empty( self::config()['weekly'] ) ) { self::start( 'weekly' ); } }
    public static function start( $mode = 'manual' ) {
        global $wpdb; list( $runs ) = self::tables(); $lock = self::lock(); if ( ! $lock ) { return; }
        try {
            if ( self::active() ) { self::queue(); return; }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, ordered ID cursor and count for the scan snapshot; fresh published post state is required.
            $max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ID) FROM %i WHERE post_status='publish' AND post_type IN ('post','page','product') AND post_password=''", $wpdb->posts ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, ordered ID cursor and count for the scan snapshot; fresh published post state is required.
            $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ID <= %d AND post_status='publish' AND post_type IN ('post','page','product') AND post_password=''", $wpdb->posts, $max ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            $previous = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status='complete' ORDER BY id DESC LIMIT 1", $runs ) );
            $snapshot = self::config(); unset( $snapshot['report_recipients'] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            $wpdb->insert( $runs, array( 'status'=>'running','mode'=>$mode,'started'=>current_time( 'mysql', true ),'max_id'=>$max,'total'=>$total,'previous_id'=>$previous,'config'=>wp_json_encode( $snapshot ) ) );
            self::queue();
        } finally { self::unlock( $lock ); }
    }
    public static function cancel() {
        global $wpdb; list( $runs ) = self::tables(); $lock = self::lock(); if ( ! $lock ) { return; }
        try {
            $run = self::active();
            if ( $run ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
                $wpdb->update( $runs, array( 'status'=>'cancelled','finished'=>current_time( 'mysql', true ) ), array( 'id'=>$run['id'] ) );
            }
            wp_clear_scheduled_hook( 'tslg_worker' ); self::prune();
        } finally { self::unlock( $lock ); }
    }
    public static function step() {
        global $wpdb; list( $runs, $pages ) = self::tables(); $lock = self::lock();
        if ( ! $lock ) { if ( self::active() ) { self::queue(); } return; }
        try {
            $run = self::active(); if ( ! $run ) { return; }
            // Queue first so a timeout can be retried by cron.
            self::queue();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, ordered ID cursor and count for the scan snapshot; fresh published post state is required.
            $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM %i WHERE ID > %d AND ID <= %d AND post_status='publish' AND post_type IN ('post','page','product') AND post_password='' ORDER BY ID ASC LIMIT 1", $wpdb->posts, $run['cursor_id'], $run['max_id'] ) );
            if ( ! $id ) { self::finish( $run ); return; }
            $config = json_decode( $run['config'], true ) ?: self::defaults();
            $url = get_permalink( $id ); $result = TSLG_Scanner::page( $url ?: '', $config );
            $old = array();
            if ( $run['previous_id'] ) {
                // Compare to the most recent successfully scanned version of this page among retained completed runs.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
                $old_json = $wpdb->get_var( $wpdb->prepare( "SELECT p.issues FROM %i p INNER JOIN %i r ON r.id=p.run_id WHERE p.post_id=%d AND p.run_id<%d AND p.status='ok' AND r.status='complete' ORDER BY p.run_id DESC LIMIT 1", $pages, $runs, $id, $run['id'] ) );
                foreach ( json_decode( $old_json ?: '[]', true ) ?: array() as $issue ) { $old[ $issue['fingerprint'] ] = true; }
            }
            $counts = array( 'critical'=>0,'warning'=>0,'info'=>0 ); $new = 0;
            foreach ( $result['issues'] as $issue ) { ++$counts[ $issue['severity'] ]; if ( 'info' !== $issue['severity'] && ! isset( $old[ $issue['fingerprint'] ] ) ) { ++$new; } }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            $stored = $wpdb->replace( $pages, array( 'run_id'=>$run['id'],'post_id'=>$id,'title'=>get_the_title( $id ),'url'=>$url ?: '', 'status'=>$result['status'],'contacts'=>$result['contacts'],'valid_count'=>$result['valid'],'ctas'=>$result['ctas'],'unchecked'=>$result['unchecked'],'critical_count'=>$counts['critical'],'warning_count'=>$counts['warning'],'info_count'=>$counts['info'],'new_count'=>$new,'issues'=>wp_json_encode( $result['issues'], JSON_INVALID_UTF8_SUBSTITUTE ) ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            if ( false === $stored || false === $wpdb->update( $runs, array( 'cursor_id'=>$id ), array( 'id'=>$run['id'] ) ) ) { $wpdb->update( $runs, array( 'status'=>'failed','finished'=>current_time( 'mysql', true ) ), array( 'id'=>$run['id'] ) ); wp_clear_scheduled_hook( 'tslg_worker' ); }
        } finally { self::unlock( $lock ); }
    }
    private static function finish( $run ) {
        global $wpdb; list( $runs ) = self::tables(); $stats = self::summary( $run['id'] ); $config = json_decode( $run['config'], true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        if ( false === $wpdb->update( $runs, array( 'status'=>'complete','finished'=>current_time( 'mysql', true ) ), array( 'id'=>$run['id'] ) ) ) { return; }
        wp_clear_scheduled_hook( 'tslg_worker' );
        $notice = 'none';
        // Use the current recipients, not a historical copy of addresses saved at scan start.
        $current = self::config();
        if ( self::should_report( $config, $current, $stats ) ) {
            $body = self::report_body( $stats, admin_url( 'admin.php?page=touchstone-infotech-contact-cta-auditor&run=' . absint( $run['id'] ) ) );
            $notice = self::send_report( self::recipients( $current, get_option( 'admin_email' ) ), __( 'Contact & CTA Auditor: website audit report', 'touchstone-infotech-contact-cta-auditor' ), $body );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        $wpdb->update( $runs, array( 'notice'=>$notice ), array( 'id'=>$run['id'] ) ); self::prune();
    }
    private static function prune() {
        global $wpdb; list( $runs, $pages ) = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i ORDER BY id DESC LIMIT 5, 1000", $runs ) );
        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            $wpdb->delete( $pages, array( 'run_id'=>(int) $id ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
            $wpdb->delete( $runs, array( 'id'=>(int) $id ) );
        }
    }
    /** Translate the allowlisted filter into bound boolean flags. */
    public static function filter_flags( $filter ) {
        switch ( $filter ) {
            case 'critical': return array( 0, 1, 0, 0 );
            case 'warning': return array( 0, 0, 1, 0 );
            case 'actionable': return array( 0, 1, 1, 0 );
            case 'issues': return array( 0, 1, 1, 1 );
            default: return array( 1, 0, 0, 0 );
        }
    }
    public static function results( $id, $offset, $limit = 25, $filter = 'all' ) {
        global $wpdb; list( , $pages ) = self::tables();
        list( $all, $critical, $warning, $info ) = self::filter_flags( $filter );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE run_id=%d AND (%d=1 OR (%d=1 AND critical_count>0) OR (%d=1 AND warning_count>0) OR (%d=1 AND info_count>0)) ORDER BY post_id LIMIT %d OFFSET %d", $pages, $id, $all, $critical, $warning, $info, $limit, $offset ), ARRAY_A );
    }
    public static function count_issues( $id, $filter = 'issues' ) {
        global $wpdb; list( , $pages ) = self::tables();
        list( $all, $critical, $warning, $info ) = self::filter_flags( $filter );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned scan tables; live worker state must not be served from stale object cache.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE run_id=%d AND (%d=1 OR (%d=1 AND critical_count>0) OR (%d=1 AND warning_count>0) OR (%d=1 AND info_count>0))", $pages, $id, $all, $critical, $warning, $info ) );
    }
}
