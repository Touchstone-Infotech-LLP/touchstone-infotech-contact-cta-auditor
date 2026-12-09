<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Audit server-rendered HTML without executing scripts or submitting forms. */
final class TSLG_Scanner {
    const MAX_HTML = 2097152;
    const MAX_LINKS = 4000;
    const MAX_PROBES = 8;

    public static function phone( $value, $whatsapp = false ) {
        $value = trim( (string) $value );
        if ( ! preg_match( '/^\+?[0-9().\s-]+$/D', $value ) ) { return ''; }
        $digits = preg_replace( '/\D/', '', $value );
        if ( strlen( $digits ) < ( $whatsapp ? 7 : 5 ) || strlen( $digits ) > 15 || ( $whatsapp && '0' === $digits[0] ) ) { return ''; }
        return $digits;
    }

    public static function same_origin( $url, $base ) {
        if ( ! is_string( $url ) || preg_match( '/[\x00-\x20\x7f]/', $url ) || false !== strpos( $url, '\\' ) ) { return false; }
        $a = wp_parse_url( $url ); $b = wp_parse_url( $base );
        if ( ! is_array( $a ) || ! is_array( $b ) || empty( $a['scheme'] ) || empty( $a['host'] ) || empty( $b['scheme'] ) || empty( $b['host'] ) || isset( $a['user'] ) || isset( $a['pass'] ) ) { return false; }
        $scheme = strtolower( $a['scheme'] );
        return in_array( $scheme, array( 'http', 'https' ), true ) && $scheme === strtolower( $b['scheme'] ) && strtolower( $a['host'] ) === strtolower( $b['host'] ) && ( $a['port'] ?? ( 'https' === $scheme ? 443 : 80 ) ) === ( $b['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
    }

    public static function display_url( $value ) {
        $value = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value );
        return substr( preg_split( '/[?#]/', $value, 2 )[0], 0, 500 );
    }

    public static function issue( $code, $severity, $label, $value = '' ) {
        return array( 'code' => $code, 'severity' => $severity, 'label' => $label, 'value' => substr( (string) $value, 0, 500 ), 'fingerprint' => hash( 'sha256', $code . '|' . $value ) );
    }

    private static function push( &$issues, $issue ) {
        $issues[ $issue['fingerprint'] ] = $issue;
    }

    public static function contact( $href, $settings ) {
        $href = trim( $href ); $kind = ''; $values = array();
        if ( 0 === stripos( $href, 'tel:' ) ) {
            $kind = 'phone'; $raw = rawurldecode( substr( $href, 4 ) );
            // RFC3966 extension and phone-context are not part of the base number.
            $raw = explode( ';', $raw, 2 )[0];
            $values = array( self::phone( $raw ) );
        } elseif ( 0 === stripos( $href, 'mailto:' ) ) {
            $kind = 'email'; $raw = rawurldecode( explode( '?', substr( $href, 7 ), 2 )[0] );
            foreach ( explode( ',', $raw ) as $address ) { $address = strtolower( trim( $address ) ); $values[] = is_email( $address ) ? $address : ''; }
        } else {
            $parts = wp_parse_url( 0 === strpos( $href, '//' ) ? 'https:' . $href : $href );
            $host = strtolower( $parts['host'] ?? '' ); $path = trim( $parts['path'] ?? '', '/' );
            $scheme = strtolower( $parts['scheme'] ?? '' );
            $query = array(); parse_str( $parts['query'] ?? '', $query );
            if ( 'wa.me' === $host || 'www.wa.me' === $host ) {
                // Business short links and share links are not number-based contact links.
                if ( preg_match( '~^(message|qr|channel|share)(/|$)~i', $path ) || '' === $path && isset( $query['text'] ) ) { return null; }
                $kind = 'whatsapp'; $values = array( in_array( $scheme, array( 'http', 'https' ), true ) && ! isset( $parts['user'] ) && preg_match( '/^[1-9][0-9]{6,14}$/D', $path ) ? $path : '' );
            } elseif ( ( in_array( $host, array( 'api.whatsapp.com', 'web.whatsapp.com', 'whatsapp.com', 'www.whatsapp.com' ), true ) && 'send' === strtolower( $path ) ) || ( 'whatsapp' === $scheme && 'send' === $host ) ) {
                if ( ! isset( $query['phone'] ) && isset( $query['text'] ) ) { return null; }
                $kind = 'whatsapp'; $raw = $query['phone'] ?? ''; $values = array( in_array( $scheme, array( 'http', 'https', 'whatsapp' ), true ) && ! isset( $parts['user'] ) && is_string( $raw ) && preg_match( '/^[1-9][0-9]{6,14}$/D', $raw ) ? $raw : '' );
            }
        }
        if ( '' === $kind ) { return null; }
        $issues = array(); $valid = true;
        $approved = $settings[ $kind ] ?? array();
        foreach ( $values as $value ) {
            if ( '' === $value ) {
                $valid = false; $issues[] = self::issue( 'invalid_' . $kind, 'critical', __( 'Invalid contact link format', 'touchstone-infotech-contact-cta-auditor' ), $kind . ': ' . self::display_url( $href ) );
            } elseif ( $approved && ! in_array( $value, $approved, true ) ) {
                $issues[] = self::issue( 'unapproved_' . $kind, 'warning', __( 'Contact detail not on approved list', 'touchstone-infotech-contact-cta-auditor' ), $value );
            }
        }
        return array( 'kind' => $kind, 'valid' => $valid, 'issues' => $issues );
    }

    public static function is_cta( $text ) {
        return (bool) preg_match( '~\b(contact|enquir(?:y|e|ies)|inquir(?:y|e|ies)|book|appointment|consultation|call|whatsapp|quote|demo|request|apply|register|sign[ -]?up|get[ -]?started|talk|schedule|buy[ -]?now|shop[ -]?now|cta)\b~iu', str_replace( '_', ' ', $text ) );
    }

    /** Identify explicit UI controls, not business destinations. */
    public static function is_ui_control( $link ) {
        $classes = strtolower( (string) ( $link['class'] ?? $link['label'] ?? '' ) );
        $label = strtolower( trim( (string) ( $link['text'] ?? '' ) ) );
        $role = strtolower( (string) ( $link['role'] ?? '' ) );
        $toggle = strtolower( (string) ( $link['toggle'] ?? '' ) );
        // Match class tokens or known control suffixes, not generic words like register.
        if ( preg_match( '~(?:^|\s)(?:close|close[-_]button|(?:[a-z0-9_-]+[-_])?(?:modal|popup|lightbox|menu|nav|accordion|tab|dropdown)[-_](?:close|toggle|dismiss)|(?:close|toggle|dismiss)[-_](?:modal|popup|lightbox|menu|nav|accordion|tab|dropdown)|remove|remove_from_cart_button|add_to_cart_button|ajax_add_to_cart)(?:\s|$)~i', $classes ) ) { return true; }
        if ( in_array( $role, array( 'tab', 'switch' ), true ) ) { return true; }
        if ( in_array( $toggle, array( 'modal', 'collapse', 'tab', 'pill', 'dropdown', 'offcanvas', 'popover', 'tooltip' ), true ) || ! empty( $link['dismiss'] ) ) { return true; }
        return in_array( $label, array( 'close', 'dismiss', '×', 'x', 'menu', 'toggle menu' ), true );
    }

    private static function allowed_probe( $url ) {
        $parts = wp_parse_url( $url );
        $path = strtolower( rawurldecode( $parts['path'] ?? '/' ) );
        if ( preg_match( '~[\x00-\x20\x7f]|(?:^|/)\.{1,2}(?:/|$)~', $path ) || false !== strpos( $path, '\\' ) || false !== strpos( $path, '%' ) ) { return false; }
        if ( preg_match( '~(?:^|/)(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php|wp-cron\.php|cart|checkout|my-account|logout)(?:/|$)~', $path ) ) { return false; }
        // Never probe action, tracking, signed, checkout, or arbitrary query URLs.
        if ( isset( $parts['query'] ) && ! preg_match( '/^(?:p|page_id|product_id)=[0-9]+$/D', $parts['query'] ) ) { return false; }
        return ! preg_match( '~\.(?:zip|pdf|docx?|xlsx?|exe|mp[34]|jpe?g|png|gif|svg|webp)$~i', $path );
    }

    /** Pure link decision; network probing is injectable for tests. */
    public static function analyze( $links, $page_url, $settings, $probe ) {
        $issues = array(); $contacts = 0; $valid = 0; $ctas = 0; $probed = 0; $unchecked = 0; $seen = array();
        foreach ( $links as $link ) {
            $href = trim( (string) $link['href'] );
            $is_cta = self::is_cta( $link['label'] );
            $contact = self::contact( $href, $settings );
            if ( null !== $contact ) {
                ++$contacts; if ( $contact['valid'] ) { ++$valid; }
                foreach ( $contact['issues'] as $issue ) { self::push( $issues, $issue ); }
                continue;
            }
            if ( self::is_ui_control( $link ) ) {
                if ( $is_cta && preg_match( '/^(?:modal|offcanvas)$/i', (string) ( $link['toggle'] ?? '' ) ) && ! empty( $link['text'] ) && self::is_cta( $link['text'] ) ) { ++$ctas; ++$unchecked; }
                continue;
            }
            if ( ! $is_cta ) { continue; }
            ++$ctas;
            if ( '' === $href || '#' === $href || preg_match( '/^javascript:\s*(?:void\s*\(\s*0\s*\)|;?)\s*;?$/i', $href ) ) {
                // Popups and JS handlers may intentionally use placeholders.
                self::push( $issues, self::issue( 'placeholder_cta', 'warning', __( 'CTA has a placeholder target; verify manually', 'touchstone-infotech-contact-cta-auditor' ), substr( $link['label'], 0, 100 ) ) ); continue;
            }
            if ( '#' === $href[0] || preg_match( '/^(?:javascript|data|sms):/i', $href ) ) { ++$unchecked; continue; }
            $absolute = WP_Http::make_absolute_url( $href, $page_url );
            $absolute = explode( '#', $absolute, 2 )[0];
            $host = strtolower( wp_parse_url( $absolute, PHP_URL_HOST ) ?? '' );
            $home_host = strtolower( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ?? '' );
            if ( $host !== $home_host && preg_match( '/(?:^|[.-])(staging|stage|dev|test|localhost)(?:[.-]|$)|\.test$|\.local$/i', $host ) ) {
                self::push( $issues, self::issue( 'staging_cta', 'warning', __( 'CTA appears to point to a staging or test host', 'touchstone-infotech-contact-cta-auditor' ), self::display_url( $absolute ) ) );
            }
            if ( ! self::same_origin( $absolute, home_url( '/' ) ) || ! self::allowed_probe( $absolute ) ) { ++$unchecked; continue; }
            if ( isset( $seen[ $absolute ] ) ) { continue; } $seen[ $absolute ] = true;
            if ( $probed >= self::MAX_PROBES ) { ++$unchecked; continue; }
            ++$probed; $status = call_user_func( $probe, $absolute );
            if ( in_array( $status, array( 404, 410 ), true ) ) { self::push( $issues, self::issue( 'broken_cta', 'critical', __( 'Internal CTA returned HTTP 404 or 410', 'touchstone-infotech-contact-cta-auditor' ), self::display_url( $absolute ) ) ); }
            elseif ( $status < 200 || $status >= 300 ) { ++$unchecked; }
        }
        if ( 0 === $valid && ! empty( $settings['missing'] ) ) { self::push( $issues, self::issue( 'missing_contact', 'warning', __( 'No valid phone, email or number-based WhatsApp link detected; review forms and other contact options', 'touchstone-infotech-contact-cta-auditor' ) ) ); }
        return array( 'issues' => array_values( $issues ), 'contacts' => $contacts, 'valid' => $valid, 'ctas' => $ctas, 'unchecked' => $unchecked, 'status' => 'ok' );
    }

    public static function extract( $html ) {
        $parser = new WP_HTML_Tag_Processor( $html ); $links = array(); $active = null; $limited = false;
        while ( $parser->next_token() ) {
            $name = $parser->get_token_name();
            if ( 'A' === $name ) {
                if ( null !== $active ) { $links[] = $active; $active = null; }
                if ( count( $links ) >= self::MAX_LINKS ) { $limited = true; break; }
                if ( ! $parser->is_tag_closer() ) {
                    $href = $parser->get_attribute( 'href' );
                    $active = array( 'href' => is_string( $href ) ? $href : '', 'label' => '', 'text' => '' );
                    foreach ( array( 'class', 'role' ) as $attr ) { $v = $parser->get_attribute( $attr ); $active[$attr] = is_string( $v ) ? substr( $v, 0, 1000 ) : ''; }
                    foreach ( array( 'data-toggle', 'data-bs-toggle', 'data-dismiss', 'data-bs-dismiss' ) as $attr ) { $v = $parser->get_attribute( $attr ); if ( is_string( $v ) ) { $active[ strpos( $attr, 'dismiss' ) !== false ? 'dismiss' : 'toggle' ] = substr( $v, 0, 100 ); } }
                    foreach ( array( 'class', 'aria-label', 'title', 'role' ) as $attr ) { $v = $parser->get_attribute( $attr ); if ( is_string( $v ) ) { $active['label'] .= ' ' . substr( $v, 0, 250 ); } }
                }
            } elseif ( null !== $active && '#text' === $name && strlen( $active['label'] ) < 1000 ) { $text = substr( $parser->get_modifiable_text(), 0, 250 ); $active['label'] .= ' ' . $text; $active['text'] .= ' ' . $text; }
        }
        if ( null !== $active && count( $links ) < self::MAX_LINKS ) { $links[] = $active; }
        return array( $links, $limited );
    }

    public static function page( $url, $settings ) {
        $result = array( 'issues' => array(), 'contacts' => 0, 'valid' => 0, 'ctas' => 0, 'unchecked' => 0, 'status' => 'failed' );
        $base = home_url( '/' ); $current = $url; $response = null;
        for ( $i = 0; $i < 3; ++$i ) {
            if ( ! self::same_origin( $current, $base ) ) { break; }
            $response = wp_safe_remote_get( $current, array( 'timeout' => 3, 'redirection' => 0, 'limit_response_size' => self::MAX_HTML + 1, 'headers' => array( 'Accept' => 'text/html' ) ) );
            if ( is_wp_error( $response ) ) { break; }
            $status = (int) wp_remote_retrieve_response_code( $response );
            if ( $status < 300 || $status >= 400 ) { break; }
            $location = wp_remote_retrieve_header( $response, 'location' );
            if ( ! is_string( $location ) || '' === $location ) { break; }
            $current = WP_Http::make_absolute_url( $location, $current );
            if ( ! self::same_origin( $current, $base ) || ! self::allowed_probe( $current ) ) { break; }
        }
        if ( ! is_array( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || false === stripos( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'text/html' ) ) {
            $result['issues'][] = self::issue( 'page_unavailable', 'info', __( 'Page could not be scanned as public HTML', 'touchstone-infotech-contact-cta-auditor' ) ); return $result;
        }
        $html = wp_remote_retrieve_body( $response );
        if ( '' === trim( $html ) ) { $result['issues'][] = self::issue( 'page_empty', 'info', __( 'Page returned empty HTML', 'touchstone-infotech-contact-cta-auditor' ) ); return $result; }
        if ( strlen( $html ) > self::MAX_HTML ) { $result['issues'][] = self::issue( 'page_limit', 'info', __( 'Page exceeds the 2 MiB scan limit', 'touchstone-infotech-contact-cta-auditor' ) ); return $result; }
        list( $links, $limited ) = self::extract( $html );
        if ( $limited ) { $settings['missing'] = 0; }
        $result = self::analyze( $links, $current, $settings, static function ( $target ) {
            $r = wp_safe_remote_head( $target, array( 'timeout' => 1.5, 'redirection' => 0, 'limit_response_size' => 1024 ) );
            return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
        } );
        if ( $limited ) { $result['status'] = 'partial'; $result['issues'][] = self::issue( 'link_limit', 'info', __( 'Page exceeded the 4,000-link scan limit', 'touchstone-infotech-contact-cta-auditor' ) ); }
        return $result;
    }
}
