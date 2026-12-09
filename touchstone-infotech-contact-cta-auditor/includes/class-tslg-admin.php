<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class TSLG_Admin {
    public static function menu() { add_menu_page( __( 'Contact & CTA Auditor', 'touchstone-infotech-contact-cta-auditor' ), __( 'Contact & CTA Auditor', 'touchstone-infotech-contact-cta-auditor' ), 'manage_options', 'touchstone-infotech-contact-cta-auditor', array( __CLASS__, 'render' ), 'dashicons-shield-alt', 80 ); }
    public static function settings() { register_setting( 'tslg_group', 'tslg_settings', array( 'type'=>'array','sanitize_callback'=>array( __CLASS__, 'sanitize' ),'default'=>TSLG_Jobs::defaults() ) ); }
    public static function sanitize( $input ) {
        $input = is_array( $input ) ? $input : array(); $out = TSLG_Jobs::defaults();
        foreach ( array( 'phone','whatsapp','email' ) as $kind ) {
            $out[$kind] = array(); $raw = $input[$kind] ?? ''; $raw = is_array( $raw ) ? implode( "\n", array_filter( $raw, 'is_string' ) ) : ( is_string( $raw ) ? $raw : '' );
            foreach ( array_slice( preg_split( '/[\r\n,]+/', substr( $raw, 0, 20000 ) ), 0, 200 ) as $value ) {
                $value = trim( $value ); if ( '' === $value ) { continue; }
                $clean = 'email' === $kind ? ( is_email( $value ) ? strtolower( $value ) : '' ) : TSLG_Scanner::phone( $value, 'whatsapp' === $kind );
                if ( '' === $clean ) { add_settings_error( 'tslg_settings', 'invalid_' . $kind, __( 'An invalid approved contact entry was omitted. Check the saved list.', 'touchstone-infotech-contact-cta-auditor' ), 'warning' ); continue; }
                $out[$kind][] = $clean;
            }
            $out[$kind] = array_values( array_unique( $out[$kind] ) );
        }
        $raw = $input['report_recipients'] ?? '';
        $malformed = ! is_string( $raw ) && ( ! is_array( $raw ) || count( array_filter( $raw, 'is_string' ) ) !== count( $raw ) );
        $raw = is_array( $raw ) ? implode( "\n", array_filter( $raw, 'is_string' ) ) : ( is_string( $raw ) ? $raw : '' );
        $recipients = array(); $invalid = $malformed || strlen( $raw ) > 4096;
        foreach ( preg_split( '/[\r\n,]+/', substr( $raw, 0, 4096 ) ) as $value ) {
            $value = trim( $value ); if ( '' === $value ) { continue; }
            if ( ! TSLG_Jobs::valid_recipient( $value ) ) { $invalid = true; continue; }
            $recipients[ strtolower( $value ) ] = $value;
        }
        if ( $invalid || count( $recipients ) > 10 ) {
            $out['report_recipients'] = TSLG_Jobs::config()['report_recipients'];
            add_settings_error( 'tslg_settings', 'invalid_report_recipients', __( 'Report recipients were not changed. Enter up to ten valid email addresses, one per line or separated by commas.', 'touchstone-infotech-contact-cta-auditor' ) );
        } else { $out['report_recipients'] = array_values( $recipients ); }
        $out['report_frequency'] = 'every' === ( $input['report_frequency'] ?? '' ) ? 'every' : 'new';
        foreach ( array( 'weekly','alerts','missing','erase' ) as $key ) { $out[$key] = empty( $input[$key] ) ? 0 : 1; }
        return $out;
    }
    public static function assets( $hook ) {
        if ( 'toplevel_page_touchstone-infotech-contact-cta-auditor' !== $hook ) { return; }
        wp_enqueue_style( 'tslg-admin', plugins_url( 'assets/admin.css', TSLG_FILE ), array(), TSLG_VERSION );
        wp_enqueue_script( 'tslg-admin', plugins_url( 'assets/admin.js', TSLG_FILE ), array(), TSLG_VERSION, true );
        wp_localize_script( 'tslg-admin', 'TSLG', array( 'url'=>admin_url( 'admin-ajax.php' ),'nonce'=>wp_create_nonce( 'tslg_action' ),'running'=> (bool) TSLG_Jobs::active(), 'error'=>__( 'Request failed. Background scanning may continue; reload to check.', 'touchstone-infotech-contact-cta-auditor' ),'busy'=>__( 'Scanning public pages...', 'touchstone-infotech-contact-cta-auditor' ),'cancel'=>__( 'Cancel the active scan?', 'touchstone-infotech-contact-cta-auditor' ),'idle'=>__( 'No active scan.', 'touchstone-infotech-contact-cta-auditor' ) ) );
    }
    public static function ajax() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array(), 403 ); }
        check_ajax_referer( 'tslg_action', 'nonce' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        if ( 'start' === $operation ) { TSLG_Jobs::start(); } elseif ( 'step' === $operation ) { TSLG_Jobs::step(); } elseif ( 'cancel' === $operation ) { TSLG_Jobs::cancel(); } elseif ( 'status' !== $operation ) { wp_send_json_error( array(), 400 ); }
        $run = TSLG_Jobs::latest(); $stats = $run ? TSLG_Jobs::summary( $run['id'] ) : array( 'scanned'=>0 );
        wp_send_json_success( array( 'running'=> (bool) TSLG_Jobs::active(),'scanned'=>$stats['scanned'],'total'=>$run ? (int) $run['total'] : 0,'status'=>$run['status'] ?? 'idle' ) );
    }
    private static function base( $args = array() ) { return add_query_arg( array_merge( array( 'page'=>'touchstone-infotech-contact-cta-auditor' ), $args ), admin_url( 'admin.php' ) ); }
    private static function status( $status ) {
        $labels = array( 'running'=>__( 'Running', 'touchstone-infotech-contact-cta-auditor' ),'complete'=>__( 'Finished', 'touchstone-infotech-contact-cta-auditor' ),'cancelled'=>__( 'Cancelled', 'touchstone-infotech-contact-cta-auditor' ),'failed'=>__( 'Failed', 'touchstone-infotech-contact-cta-auditor' ),'ok'=>__( 'Scanned', 'touchstone-infotech-contact-cta-auditor' ),'partial'=>__( 'Partial', 'touchstone-infotech-contact-cta-auditor' ) ); return $labels[$status] ?? $status;
    }
    private static function date( $date ) { return $date ? get_date_from_gmt( $date, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '—'; }
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        $id = isset( $_GET['run'] ) && is_scalar( $_GET['run'] ) ? absint( $_GET['run'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        $run = $id ? TSLG_Jobs::get( $id ) : TSLG_Jobs::latest();
        ?>
        <div class="wrap tslg"><header class="tslg-header"><div><span class="tslg-brand"><?php esc_html_e( 'TOUCHSTONE INFOTECH / WEBSITE QUALITY', 'touchstone-infotech-contact-cta-auditor' ); ?></span><h1><?php esc_html_e( 'Contact & CTA Auditor', 'touchstone-infotech-contact-cta-auditor' ); ?></h1><p><?php esc_html_e( 'Website Contact & CTA Auditor', 'touchstone-infotech-contact-cta-auditor' ); ?></p></div><span class="tslg-version">v<?php echo esc_html( TSLG_VERSION ); ?></span></header>
        <nav class="tslg-tabs" aria-label="<?php esc_attr_e( 'Contact & CTA Auditor navigation', 'touchstone-infotech-contact-cta-auditor' ); ?>">
        <?php foreach ( array( 'overview'=>__( 'Overview', 'touchstone-infotech-contact-cta-auditor' ),'issues'=>__( 'Page findings', 'touchstone-infotech-contact-cta-auditor' ),'history'=>__( 'History', 'touchstone-infotech-contact-cta-auditor' ),'settings'=>__( 'Settings', 'touchstone-infotech-contact-cta-auditor' ) ) as $key=>$label ) { ?>
            <a class="<?php echo $tab === $key ? 'active' : ''; ?>" href="<?php echo esc_url( self::base( array( 'tab'=>$key ) ) ); ?>" <?php if ( $tab === $key ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $label ); ?></a>
        <?php } ?></nav>
        <?php settings_errors(); ?>
        <?php if ( 'settings' === $tab ) { self::settings_view(); } elseif ( 'history' === $tab ) { self::history_view(); } else { self::report( $run, $tab ); } ?>
        <footer class="tslg-footer"><?php esc_html_e( 'Contact & CTA Auditor by Touchstone Infotech. No telemetry or external API.', 'touchstone-infotech-contact-cta-auditor' ); ?> <a href="<?php echo esc_url( 'https://www.touchstoneinfotech.com/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Developer website', 'touchstone-infotech-contact-cta-auditor' ); ?></a> · <a href="mailto:support@touchstoneinfotech.com"><?php esc_html_e( 'Support', 'touchstone-infotech-contact-cta-auditor' ); ?></a></footer></div>
        <?php
    }
    private static function settings_view() {
        $settings = TSLG_Jobs::config(); ?>
        <section class="tslg-panel"><h2><?php esc_html_e( 'Approved contact details', 'touchstone-infotech-contact-cta-auditor' ); ?></h2><p><?php esc_html_e( 'Enter one approved value per line, including country codes where used. Leave a list empty to check syntax only. Different local and international formats must be listed separately. Changes apply to the next scan.', 'touchstone-infotech-contact-cta-auditor' ); ?></p>
        <form method="post" action="options.php"><?php settings_fields( 'tslg_group' ); ?>
        <?php foreach ( array( 'phone'=>__( 'Phone numbers', 'touchstone-infotech-contact-cta-auditor' ),'whatsapp'=>__( 'WhatsApp numbers (international digits)', 'touchstone-infotech-contact-cta-auditor' ),'email'=>__( 'Email addresses', 'touchstone-infotech-contact-cta-auditor' ) ) as $key=>$label ) { ?>
            <p><label for="tslg-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br><textarea class="large-text code" rows="4" id="tslg-<?php echo esc_attr( $key ); ?>" name="tslg_settings[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( implode( "\n", $settings[$key] ) ); ?></textarea></p>
        <?php } ?>
        <h2><?php esc_html_e( 'Monitoring & privacy', 'touchstone-infotech-contact-cta-auditor' ); ?></h2>
        <?php foreach ( array( 'weekly'=>__( 'Automatically scan every week', 'touchstone-infotech-contact-cta-auditor' ),'alerts'=>__( 'Send email audit reports', 'touchstone-infotech-contact-cta-auditor' ),'missing'=>__( 'Flag pages without a valid direct contact link (may include form-only pages)', 'touchstone-infotech-contact-cta-auditor' ),'erase'=>__( 'Delete Contact & CTA Auditor settings and reports when uninstalling', 'touchstone-infotech-contact-cta-auditor' ) ) as $key=>$label ) { ?>
            <p><label><input type="checkbox" name="tslg_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $settings[$key] ); ?>> <?php echo esc_html( $label ); ?></label></p>
        <?php } ?>
        <h2><?php esc_html_e( 'Email reports', 'touchstone-infotech-contact-cta-auditor' ); ?></h2>
        <p><label for="tslg-report-recipients"><strong><?php esc_html_e( 'Report recipient email addresses', 'touchstone-infotech-contact-cta-auditor' ); ?></strong></label><br><textarea class="large-text code" rows="3" id="tslg-report-recipients" name="tslg_settings[report_recipients]" aria-describedby="tslg-recipient-help" placeholder="reports@example.com"><?php echo esc_textarea( implode( "\n", $settings['report_recipients'] ) ); ?></textarea></p>
        <p id="tslg-recipient-help" class="description"><?php esc_html_e( 'Enter up to ten addresses, one per line or comma-separated. Leave blank to use the WordPress administrator email. Custom addresses replace the default recipient; include the administrator explicitly if needed. Reports contain summary counts and a login-protected dashboard link.', 'touchstone-infotech-contact-cta-auditor' ); ?></p>
        <p><label for="tslg-report-frequency"><strong><?php esc_html_e( 'Send reports', 'touchstone-infotech-contact-cta-auditor' ); ?></strong></label><br><select id="tslg-report-frequency" name="tslg_settings[report_frequency]"><option value="new" <?php selected( $settings['report_frequency'], 'new' ); ?>><?php esc_html_e( 'Only when new critical or warning findings appear', 'touchstone-infotech-contact-cta-auditor' ); ?></option><option value="every" <?php selected( $settings['report_frequency'], 'every' ); ?>><?php esc_html_e( 'After every completed scan (including clean scans)', 'touchstone-infotech-contact-cta-auditor' ); ?></option></select></p>
        <p class="description"><?php esc_html_e( 'Weekly scans rely on WP-Cron. Alerts use your existing WordPress mail transport. Up to five recent runs are stored locally.', 'touchstone-infotech-contact-cta-auditor' ); ?></p><?php submit_button(); ?></form></section>
        <?php
    }
    private static function history_view() { ?>
        <section class="tslg-panel"><h2><?php esc_html_e( 'Recent scans', 'touchstone-infotech-contact-cta-auditor' ); ?></h2><div class="tslg-scroll"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Run', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Started', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Status', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Mode', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Pages attempted', 'touchstone-infotech-contact-cta-auditor' ); ?></th></tr></thead><tbody>
        <?php foreach ( TSLG_Jobs::history() as $run ) { $stats = TSLG_Jobs::summary( $run['id'] ); ?><tr><td><a href="<?php echo esc_url( self::base( array( 'run'=>$run['id'] ) ) ); ?>">#<?php echo esc_html( $run['id'] ); ?></a></td><td><?php echo esc_html( self::date( $run['started'] ) ); ?></td><td><?php echo esc_html( self::status( $run['status'] ) ); ?></td><td><?php echo esc_html( $run['mode'] ); ?></td><td><?php echo esc_html( $stats['scanned'] . ' / ' . $run['total'] ); ?></td></tr><?php } ?>
        </tbody></table></div></section><?php
    }
    private static function report( $run, $tab ) {
        $active = TSLG_Jobs::active(); ?>
        <section class="tslg-panel tslg-actions"><div><h2><?php esc_html_e( 'Website scan', 'touchstone-infotech-contact-cta-auditor' ); ?></h2><p><?php esc_html_e( 'Scan published public pages, posts and WooCommerce products. No content is changed.', 'touchstone-infotech-contact-cta-auditor' ); ?></p><p id="tslg-progress" role="status" aria-live="polite"></p></div><div class="tslg-buttons"><button type="button" class="button button-primary" id="tslg-start" <?php disabled( (bool) $active ); ?>><?php esc_html_e( 'Run website scan', 'touchstone-infotech-contact-cta-auditor' ); ?></button><button type="button" class="button" id="tslg-cancel" <?php disabled( ! $active ); ?>><?php esc_html_e( 'Cancel', 'touchstone-infotech-contact-cta-auditor' ); ?></button></div></section>
        <?php if ( ! $run ) { ?><section class="tslg-panel"><h2><?php esc_html_e( 'Ready to audit', 'touchstone-infotech-contact-cta-auditor' ); ?></h2><p><?php esc_html_e( 'Set your approved contact details, then start your first scan.', 'touchstone-infotech-contact-cta-auditor' ); ?></p><a class="button" href="<?php echo esc_url( self::base( array( 'tab'=>'settings' ) ) ); ?>"><?php esc_html_e( 'Configure settings', 'touchstone-infotech-contact-cta-auditor' ); ?></a></section><?php return; }
        $stats = TSLG_Jobs::summary( $run['id'] ); $score = $stats['complete'] ? round( 100 * $stats['clean'] / $stats['complete'] ) . '%' : '—';
        $cards = array( array( __( 'Contact health', 'touchstone-infotech-contact-cta-auditor' ), $score, 'neutral' ), array( __( 'Pages scanned', 'touchstone-infotech-contact-cta-auditor' ), $stats['complete'] . ' / ' . $run['total'], 'neutral' ), array( __( 'Critical occurrences', 'touchstone-infotech-contact-cta-auditor' ), $stats['critical'], 'critical' ), array( __( 'Warning occurrences', 'touchstone-infotech-contact-cta-auditor' ), $stats['warnings'], 'warning' ), array( __( 'Contact links', 'touchstone-infotech-contact-cta-auditor' ), $stats['contacts'], 'neutral' ), array( __( 'Unverified CTA targets', 'touchstone-infotech-contact-cta-auditor' ), $stats['unchecked'], 'neutral' ), array( __( 'Affected scanned pages', 'touchstone-infotech-contact-cta-auditor' ), $stats['complete'] - $stats['clean'], 'warning' ), array( __( 'Incomplete or unavailable', 'touchstone-infotech-contact-cta-auditor' ), $stats['scanned'] - $stats['complete'], 'neutral' ) ); ?>
        <div class="tslg-metrics"><?php foreach ( $cards as $card ) {
            $clickable = in_array( $card[2], array( 'critical', 'warning' ), true ) && in_array( $card, array( $cards[2], $cards[3] ), true );
            if ( $clickable ) { ?><a class="tslg-metric tslg-metric-link <?php echo esc_attr( $card[2] ); ?>" href="<?php echo esc_url( self::base( array( 'tab'=>'issues','run'=>$run['id'],'severity'=>$card[2] ) ) . '#tslg-findings' ); ?>"><span><?php echo esc_html( $card[0] ); ?></span><strong><?php echo esc_html( $card[1] ); ?></strong><span class="tslg-metric-hint"><?php esc_html_e( 'View findings', 'touchstone-infotech-contact-cta-auditor' ); ?></span></a><?php } else { ?><div class="tslg-metric <?php echo esc_attr( $card[2] ); ?>"><span><?php echo esc_html( $card[0] ); ?></span><strong><?php echo esc_html( $card[1] ); ?></strong></div><?php } } ?></div>
        <p><a class="button" href="<?php echo esc_url( self::base( array( 'tab'=>'issues','run'=>$run['id'],'severity'=>'actionable' ) ) . '#tslg-findings' ); ?>"><?php esc_html_e( 'View critical findings and warnings', 'touchstone-infotech-contact-cta-auditor' ); ?></a></p>
        <section class="tslg-panel"><h2><?php esc_html_e( 'Scan coverage', 'touchstone-infotech-contact-cta-auditor' ); ?> #<?php echo esc_html( $run['id'] ); ?></h2><p><?php echo esc_html( self::status( $run['status'] ) . ' · ' . self::date( $run['started'] ) ); ?></p><p><?php
        printf(
            /* translators: %1$d: attempted pages, %2$d: incomplete or unavailable pages, %3$d: new critical or warning findings. */
            esc_html__( '%1$d attempted, %2$d incomplete or unavailable, %3$d new critical/warning findings. Contact health is the percentage of scanned pages with no critical or warning findings in the checks performed. Unverified targets can remain on those pages; this is not a guarantee of working links.', 'touchstone-infotech-contact-cta-auditor' ), (int) $stats['scanned'], (int) ( $stats['scanned'] - $stats['complete'] ), (int) $stats['new_count'] ); ?></p>
        <?php if ( 'accepted' === $run['notice'] ) { ?><p><?php esc_html_e( 'Alert accepted by WordPress mail transport (delivery not confirmed).', 'touchstone-infotech-contact-cta-auditor' ); ?></p><?php } elseif ( 'partial' === $run['notice'] ) { ?><p><?php esc_html_e( 'Report accepted for some recipients only. Check mail configuration; delivery is not confirmed.', 'touchstone-infotech-contact-cta-auditor' ); ?></p><?php } elseif ( 'failed' === $run['notice'] ) { ?><p><?php esc_html_e( 'WordPress could not send the alert. Check mail configuration.', 'touchstone-infotech-contact-cta-auditor' ); ?></p><?php } ?>
        <p class="description"><?php esc_html_e( 'This audit checks HTML anchors and likely English-language CTAs. JavaScript-only widgets, forms, external targets, redirects and inbox or phone ownership are not verified. A shared header/footer finding may repeat on multiple pages.', 'touchstone-infotech-contact-cta-auditor' ); ?></p></section>
        <?php self::findings( $run, $tab, $stats );
    }
    private static function findings( $run, $tab, $stats ) {
        $requested = isset( $_GET['severity'] ) && is_string( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        $filter = self::resolve_filter( $requested, $tab );
        $page = isset( $_GET['pg'] ) && is_scalar( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        $count = 'all' === $filter ? $stats['scanned'] : TSLG_Jobs::count_issues( $run['id'], $filter ); $pages = max( 1, (int) ceil( $count / 25 ) ); $page = min( $page, $pages );
        $rows = TSLG_Jobs::results( $run['id'], ( $page - 1 ) * 25, 25, $filter ); ?>
        <section class="tslg-panel" id="tslg-findings"><div class="tslg-actions"><h2><?php esc_html_e( 'Page-level results', 'touchstone-infotech-contact-cta-auditor' ); ?></h2><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tslg_csv&run=' . $run['id'] ), 'tslg_csv_' . $run['id'] ) ); ?>"><?php esc_html_e( 'Export CSV', 'touchstone-infotech-contact-cta-auditor' ); ?></a></div>
        <nav class="tslg-filters" aria-label="<?php esc_attr_e( 'Filter findings by severity', 'touchstone-infotech-contact-cta-auditor' ); ?>">
        <?php foreach ( array( 'all'=>__( 'All pages', 'touchstone-infotech-contact-cta-auditor' ), 'issues'=>__( 'All findings', 'touchstone-infotech-contact-cta-auditor' ), 'actionable'=>__( 'Critical & warnings', 'touchstone-infotech-contact-cta-auditor' ), 'critical'=>__( 'Critical only', 'touchstone-infotech-contact-cta-auditor' ), 'warning'=>__( 'Warnings only', 'touchstone-infotech-contact-cta-auditor' ) ) as $key=>$label ) { ?>
            <a class="button <?php echo $filter === $key ? 'tslg-filter-active' : ''; ?>" href="<?php echo esc_url( self::base( array( 'run'=>$run['id'],'tab'=>'all' === $key ? 'overview' : 'issues','severity'=>$key ) ) . '#tslg-findings' ); ?>" <?php if ( $filter === $key ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $label ); ?></a>
        <?php } ?></nav>
        <p class="description"><?php esc_html_e( 'The CSV export always includes the full scan. Severity filters apply to the on-screen report.', 'touchstone-infotech-contact-cta-auditor' ); ?></p>
        <div class="tslg-scroll"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Page', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Coverage', 'touchstone-infotech-contact-cta-auditor' ); ?></th><th><?php esc_html_e( 'Findings', 'touchstone-infotech-contact-cta-auditor' ); ?></th></tr></thead><tbody>
        <?php foreach ( $rows as $row ) { ?><tr><td><strong><?php echo esc_html( $row['title'] ?: '#' . $row['post_id'] ); ?></strong><br><a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'touchstone-infotech-contact-cta-auditor' ); ?></a><?php $edit = get_edit_post_link( $row['post_id'] ); if ( $edit ) { ?> · <a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit page', 'touchstone-infotech-contact-cta-auditor' ); ?></a><?php } ?></td><td><?php echo esc_html( self::status( $row['status'] ) ); ?><br><?php
        printf(
            /* translators: %1$d: number of contact links, %2$d: number of unverified CTA targets. */
            esc_html__( '%1$d contact links; %2$d unverified CTAs', 'touchstone-infotech-contact-cta-auditor' ), (int) $row['contacts'], (int) $row['unchecked'] ); ?></td><td>
        <?php $issues = self::filter_findings( json_decode( $row['issues'], true ) ?: array(), $filter ); if ( ! $issues ) { esc_html_e( 'No findings in tested checks.', 'touchstone-infotech-contact-cta-auditor' ); } foreach ( $issues as $issue ) { ?><div class="tslg-issue"><span class="tslg-severity <?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( ucfirst( $issue['severity'] ) ); ?></span> <?php echo esc_html( $issue['label'] ); ?><?php if ( $issue['value'] ) { ?><br><code><?php echo esc_html( $issue['value'] ); ?></code><?php } ?></div><?php } ?></td></tr><?php } ?>
        <?php if ( ! $rows ) { ?><tr><td colspan="3"><?php esc_html_e( 'No matching results yet.', 'touchstone-infotech-contact-cta-auditor' ); ?></td></tr><?php } ?></tbody></table></div><div class="tslg-pagination">
        <?php if ( $page > 1 ) { ?><a class="button" href="<?php echo esc_url( self::base( array( 'run'=>$run['id'],'tab'=>$tab,'severity'=>$filter,'pg'=>$page-1 ) ) ); ?>"><?php esc_html_e( 'Previous', 'touchstone-infotech-contact-cta-auditor' ); ?></a><?php } ?><span><?php echo esc_html( $page . ' / ' . $pages ); ?></span><?php if ( $page < $pages ) { ?><a class="button" href="<?php echo esc_url( self::base( array( 'run'=>$run['id'],'tab'=>$tab,'severity'=>$filter,'pg'=>$page+1 ) ) ); ?>"><?php esc_html_e( 'Next', 'touchstone-infotech-contact-cta-auditor' ); ?></a><?php } ?></div></section><?php
    }
    public static function resolve_filter( $requested, $tab ) {
        return in_array( $requested, array( 'all','issues','actionable','critical','warning' ), true ) ? $requested : ( 'issues' === $tab ? 'issues' : 'all' );
    }
    public static function filter_findings( $issues, $filter ) {
        if ( ! in_array( $filter, array( 'actionable','critical','warning' ), true ) ) { return $issues; }
        $allowed = 'actionable' === $filter ? array( 'critical','warning' ) : array( $filter );
        return array_values( array_filter( $issues, static function ( $issue ) use ( $allowed ) { return in_array( $issue['severity'] ?? '', $allowed, true ); } ) );
    }
    public static function csv_cell( $value ) { $value = (string) $value; return ( preg_match( '/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/', $value ) || preg_match( '/^[\p{Z}\p{Cf}\x00-\x20]*[=+@\-\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value ) ) ? "'" . $value : $value; }
    public static function csv() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'touchstone-infotech-contact-cta-auditor' ) ); }
        $id = isset( $_GET['run'] ) && is_scalar( $_GET['run'] ) ? absint( $_GET['run'] ) : 0; check_admin_referer( 'tslg_csv_' . $id );
        if ( ! TSLG_Jobs::get( $id ) ) { wp_die( esc_html__( 'Scan not found.', 'touchstone-infotech-contact-cta-auditor' ) ); }
        nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="touchstone-contact-cta-scan-' . $id . '.csv"' ); header( 'X-Content-Type-Options: nosniff' );
        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- HTTP response stream, not filesystem storage.
        fputcsv( $out, array( 'Page ID','Page title','Page URL','Coverage','Contact links','Valid contact links','CTA candidates','Unverified CTAs','Severity','Issue code','Finding','Value' ), ',', '"', '' );
        for ( $offset = 0; ; $offset += 100 ) {
            $rows = TSLG_Jobs::results( $id, $offset, 100 ); if ( ! $rows ) { break; }
            foreach ( $rows as $row ) {
                $issues = json_decode( $row['issues'], true ) ?: array( array( 'severity'=>'','code'=>'','label'=>'','value'=>'' ) );
                foreach ( $issues as $issue ) { fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), array( $row['post_id'],$row['title'],$row['url'],$row['status'],$row['contacts'],$row['valid_count'],$row['ctas'],$row['unchecked'],$issue['severity'],$issue['code'],$issue['label'],$issue['value'] ) ), ',', '"', '' ); }
            }
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- HTTP response stream.
        exit;
    }
}
