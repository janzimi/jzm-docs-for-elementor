<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JZM_Docs_PDF_Sig_Parser {

    public static function parse_file( $file_path ) {
        $file_path = (string) $file_path;
        $settings  = JZM_Docs_Plugin::get_settings();
        $ext       = strtolower( (string) pathinfo( $file_path, PATHINFO_EXTENSION ) );

        $result = array(
            'has_signature' => false,
            'date'          => '',
            'cn'            => '',
            'ou'            => '',
            'o'             => '',
            'title'         => '',
            'cert'          => '',
            'formatted'     => '',
        );

        if ( '' === $file_path || ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
            return $result;
        }

        $mtime = filemtime( $file_path );
        if ( false !== $mtime ) {
            $result['date'] = wp_date( 'Y.m.d H:i:s', (int) $mtime );
        }

        if ( 'pdf' === $ext ) {
            $pdf_sig = self::extract_pdf_signature_data( $file_path );
            if ( ! empty( $pdf_sig['found'] ) ) {
                $result['has_signature'] = true;
                if ( ! empty( $pdf_sig['date'] ) ) {
                    $result['date'] = (string) $pdf_sig['date'];
                }
                $result['cn']    = (string) ( $pdf_sig['cn'] ?? '' );
                $result['ou']    = ! empty( $pdf_sig['title'] ) ? (string) $pdf_sig['title'] : (string) ( $pdf_sig['ou'] ?? '' );
                $result['o']     = (string) ( $pdf_sig['o'] ?? '' );
                $result['title'] = (string) ( $pdf_sig['title'] ?? '' );
                $result['cert']  = (string) ( $pdf_sig['cert'] ?? '' );
            }
        }

        if ( $result['has_signature'] ) {
            $pattern = ! empty( $settings['sig_pattern'] )
                ? (string) $settings['sig_pattern']
                : __( '{date}; {cn} {ou} {o}; certificate {cert}', 'jzm-docs-for-elementor' );

            $replacements = array(
                '{date}'  => $result['date'],
                '{cn}'    => $result['cn'],
                '{ou}'    => $result['ou'],
                '{title}' => $result['title'],
                '{o}'     => $result['o'],
                '{cert}'  => $result['cert'],
            );

            $formatted           = strtr( $pattern, $replacements );
            $formatted           = (string) preg_replace( '/\bundefined\b/i', '', $formatted );
            $result['formatted'] = trim( (string) preg_replace( '/\s{2,}/', ' ', $formatted ) );
        }

        return $result;
    }

    private static function read_file_slice( $file_path, $offset, $length ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Partial binary slice read avoids loading multi-megabyte PDFs into RAM.
        $fp = fopen( $file_path, 'rb' );
        if ( false === $fp ) {
            return '';
        }
        if ( $offset > 0 ) {
            fseek( $fp, $offset );
        }
        $buf       = '';
        $remaining = $length;
        while ( $remaining > 0 && ! feof( $fp ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Partial binary slice read.
            $chunk = fread( $fp, min( 65536, $remaining ) );
            if ( false === $chunk || '' === $chunk ) {
                break;
            }
            $buf       .= $chunk;
            $remaining -= strlen( $chunk );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing binary read handle.
        fclose( $fp );
        return $buf;
    }

    private static function extract_pdf_signature_data( $file_path ) {
        $data = array(
            'found' => false,
            'date'  => '',
            'cn'    => '',
            'ou'    => '',
            'o'     => '',
            'title' => '',
            'cert'  => '',
        );

        $filesize  = filesize( $file_path );
        $filemtime = filemtime( $file_path );
        if ( false === $filesize || $filesize <= 0 ) {
            return $data;
        }

        $cache_key = 'jzmdocs_sig_' . md5( $file_path . '|' . $filesize . '|' . ( false !== $filemtime ? $filemtime : 0 ) );

        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) && isset( $cached['found'] ) ) {
            return $cached;
        }

        $fast_threshold = 2 * 1024 * 1024;
        if ( $filesize <= $fast_threshold ) {
            $content = self::read_file_slice( $file_path, 0, $filesize );
        } else {
            $head    = self::read_file_slice( $file_path, 0, 512 * 1024 );
            $tail    = self::read_file_slice( $file_path, max( 0, $filesize - ( 1536 * 1024 ) ), 1536 * 1024 );
            $content = $head . "\n" . $tail;

            if ( strpos( $content, '/ByteRange' ) === false && strpos( $content, '/Contents' ) === false ) {
                $max_read = 15 * 1024 * 1024;
                $content  = self::read_file_slice( $file_path, 0, min( $filesize, $max_read ) );
            }
        }

        if ( '' === $content ) {
            return $data;
        }

        if ( preg_match_all( '/\/M\s*\(\s*D:(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/i', $content, $m_matches, PREG_SET_ORDER ) ) {
            $last_m       = end( $m_matches );
            $data['date'] = sprintf(
                '%s.%s.%s %s:%s:%s',
                $last_m[1],
                $last_m[2],
                $last_m[3],
                $last_m[4],
                $last_m[5],
                $last_m[6]
            );
        }

        $hex_pkcs7 = '';
        if ( preg_match_all( '/\/ByteRange\s*\[[^\]]+\][^>]*?\/Contents\s*<([0-9a-fA-F\s]+)>/s', $content, $c_matches ) ) {
            $hex_pkcs7 = (string) end( $c_matches[1] );
        } elseif ( preg_match_all( '/\/Contents\s*<([0-9a-fA-F\s]{512,})>/s', $content, $c_matches ) ) {
            $hex_pkcs7 = (string) end( $c_matches[1] );
        }

        unset( $content );

        if ( '' === $hex_pkcs7 ) {
            set_transient( $cache_key, $data, 7 * DAY_IN_SECONDS );
            return $data;
        }

        $hex_pkcs7 = (string) preg_replace( '/\s+/', '', $hex_pkcs7 );
        if ( strlen( $hex_pkcs7 ) % 2 !== 0 ) {
            $hex_pkcs7 .= '0';
        }

        if ( '' === $hex_pkcs7 || ! ctype_xdigit( $hex_pkcs7 ) ) {
            set_transient( $cache_key, $data, 7 * DAY_IN_SECONDS );
            return $data;
        }

        $der_binary = hex2bin( $hex_pkcs7 );
        if ( false === $der_binary || '' === $der_binary ) {
            set_transient( $cache_key, $data, 7 * DAY_IN_SECONDS );
            return $data;
        }

        $der_binary = self::trim_asn1_sequence( $der_binary );

        $cert_info = self::parse_pkcs7_certificate( $der_binary );
        if ( is_array( $cert_info ) && isset( $cert_info['subject'] ) && is_array( $cert_info['subject'] ) ) {
            $data['found'] = true;
            $subj          = $cert_info['subject'];

            $data['cn']    = self::extract_subject_field( $subj, array( 'CN', 'commonName' ) );
            $data['ou']    = self::extract_subject_field( $subj, array( 'OU', 'organizationalUnitName' ) );
            $data['o']     = self::extract_subject_field( $subj, array( 'O', 'organizationName' ) );
            $data['title'] = self::extract_subject_field( $subj, array( 'title', 'T', 'OID.2.5.4.12', '2.5.4.12' ) );

            if ( ! empty( $cert_info['serialNumberHex'] ) ) {
                $data['cert'] = strtolower( (string) $cert_info['serialNumberHex'] );
            } elseif ( ! empty( $cert_info['serialNumber'] ) ) {
                $data['cert'] = strtolower( self::dec_to_hex( $cert_info['serialNumber'] ) );
            }
        }

        set_transient( $cache_key, $data, 7 * DAY_IN_SECONDS );
        return $data;
    }

    private static function parse_pkcs7_certificate( $der_binary ) {
        if ( ! function_exists( 'openssl_x509_parse' ) ) {
            return null;
        }

        if ( function_exists( 'openssl_pkcs7_read' ) ) {
            $pem_pkcs7 = "-----BEGIN PKCS7-----\n" . chunk_split( base64_encode( $der_binary ), 64, "\n" ) . "-----END PKCS7-----\n";
            $certs     = array();
            if ( openssl_pkcs7_read( $pem_pkcs7, $certs ) && ! empty( $certs[0] ) ) {
                $parsed = openssl_x509_parse( $certs[0] );
                if ( is_array( $parsed ) && isset( $parsed['subject'] ) ) {
                    return $parsed;
                }
            }
        }

        $cert_pem = self::find_embedded_x509_pem( $der_binary );
        if ( null !== $cert_pem ) {
            $parsed = openssl_x509_parse( $cert_pem );
            if ( is_array( $parsed ) && isset( $parsed['subject'] ) ) {
                return $parsed;
            }
        }

        return null;
    }

    private static function find_embedded_x509_pem( $binary ) {
        $len     = strlen( $binary );
        $pattern = "\xA0\x03\x02\x01\x02";
        $pos     = 0;

        while ( ( $found = strpos( $binary, $pattern, $pos ) ) !== false ) {
            if ( $found >= 8 && ord( $binary[ $found - 8 ] ) === 0x30 && ord( $binary[ $found - 7 ] ) === 0x82 ) {
                $start    = $found - 8;
                $seq_len  = ( ord( $binary[ $start + 2 ] ) << 8 ) | ord( $binary[ $start + 3 ] );
                $full_len = $seq_len + 4;

                if ( $start + $full_len <= $len ) {
                    $cert_der = substr( $binary, $start, $full_len );
                    $cert_pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split( base64_encode( $cert_der ), 64, "\n" ) . "-----END CERTIFICATE-----\n";
                    if ( false !== openssl_x509_parse( $cert_pem ) ) {
                        return $cert_pem;
                    }
                }
            }
            $pos = $found + 1;
        }

        return null;
    }

    private static function trim_asn1_sequence( $binary ) {
        if ( strlen( $binary ) < 6 || ord( $binary[0] ) !== 0x30 ) {
            return $binary;
        }
        $len_byte = ord( $binary[1] );
        if ( ( $len_byte & 0x80 ) === 0 ) {
            $total = 2 + $len_byte;
        } else {
            $num_bytes = $len_byte & 0x7F;
            if ( 0 === $num_bytes || $num_bytes > 4 || strlen( $binary ) < 2 + $num_bytes ) {
                return $binary;
            }
            $seq_len = 0;
            for ( $i = 0; $i < $num_bytes; $i++ ) {
                $seq_len = ( $seq_len << 8 ) | ord( $binary[ 2 + $i ] );
            }
            $total = 2 + $num_bytes + $seq_len;
        }

        if ( $total > 0 && $total <= strlen( $binary ) ) {
            return substr( $binary, 0, $total );
        }
        return $binary;
    }

    private static function extract_subject_field( $subject, $keys ) {
        foreach ( $keys as $key ) {
            if ( ! empty( $subject[ $key ] ) ) {
                if ( is_array( $subject[ $key ] ) ) {
                    return implode( ' ', $subject[ $key ] );
                }
                return (string) $subject[ $key ];
            }
        }
        return '';
    }

    private static function dec_to_hex( $dec ) {
        $dec = (string) $dec;
        if ( ! ctype_digit( $dec ) ) {
            return $dec;
        }

        if ( function_exists( 'bcmod' ) && function_exists( 'bcdiv' ) && function_exists( 'bcsub' ) && function_exists( 'bccomp' ) ) {
            $hex = '';
            do {
                $last = bcmod( $dec, '16' );
                $hex  = dechex( (int) $last ) . $hex;
                $dec  = bcdiv( bcsub( $dec, $last ), '16', 0 );
            } while ( bccomp( $dec, '0' ) > 0 );
        } else {
            $hex = '';
            while ( '' !== $dec && '0' !== $dec ) {
                $rem  = 0;
                $quot = '';
                $len  = strlen( $dec );
                for ( $i = 0; $i < $len; $i++ ) {
                    $cur  = $rem * 10 + (int) $dec[ $i ];
                    $q    = (int) ( $cur >> 4 );
                    $rem  = $cur & 15;
                    if ( '' !== $quot || $q > 0 ) {
                        $quot .= (string) $q;
                    }
                }
                $hex = dechex( $rem ) . $hex;
                $dec = $quot;
            }
            if ( '' === $hex ) {
                $hex = '0';
            }
        }

        return strlen( $hex ) % 2 !== 0 ? '0' . $hex : $hex;
    }
}