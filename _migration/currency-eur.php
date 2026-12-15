<?php
/** wp eval-file /migration/currency-eur.php [dry-run|apply|rollback] */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$result = GLC_Currency_Migration::run( $args[0] ?? 'dry-run' );
if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
