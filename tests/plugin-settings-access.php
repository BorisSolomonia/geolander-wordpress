<?php
/** Rank Math admin access must not activate its public SEO renderer. */
define( 'ABSPATH', __DIR__ );
$test_admin = false;
$test_caps = [];
function is_admin() { return $GLOBALS['test_admin']; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['test_caps'][ $cap ] ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function esc_url( $url ) { return htmlspecialchars( $url, ENT_QUOTES ); }
function esc_html__( $text ) { return htmlspecialchars( $text, ENT_QUOTES ); }
require __DIR__ . '/../wp-content/plugins/geolander-core/includes/class-glc-plugin-management.php';
$original = getenv( 'GLC_ALLOW_PLUGIN_MANAGEMENT' );
$check = static function ( $actual, $expected, $message ) {
	if ( $actual !== $expected ) { throw new RuntimeException( $message ); }
};
try {
	putenv( 'GLC_ALLOW_PLUGIN_MANAGEMENT=1' );
	$test_caps = [ 'glc_manage_plugins' => true, 'rank_math_general' => true ];
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Frontend must retain the real registration option' );
	$check( GLC_Plugin_Management::rank_math_settings_link( [] ), [], 'Frontend gains no plugin settings link' );
	$test_admin = true;
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Authorized SEO manager can open settings' );
	$links = GLC_Plugin_Management::rank_math_settings_link( [ 'existing' => 'Keep this link' ] );
	$check( $links['existing'], 'Keep this link', 'Existing plugin links remain intact' );
	$check( str_contains( $links['glc-settings'], 'page=rank-math-options-general' ), true, 'Settings button targets the authorized configuration page' );
	$check( GLC_Plugin_Management::rank_math_settings_link( $links ), $links, 'Settings link is not duplicated' );
	$test_caps = [ 'rank_math_general' => true ];
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Content access alone cannot open the setup gate' );
	$check( GLC_Plugin_Management::rank_math_settings_link( [] ), [], 'Content access alone gains no settings link' );
	$test_caps = [ 'glc_manage_plugins' => true ];
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Plugin installation alone cannot grant SEO configuration' );
	$test_caps = [ 'manage_options' => true, 'rank_math_general' => true ];
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Owner settings access works' );
	putenv( 'GLC_ALLOW_PLUGIN_MANAGEMENT=0' );
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Host opt-out is respected' );
	$check( GLC_Plugin_Management::rank_math_admin_registration( 'prior-filter' ), 'prior-filter', 'Other filter results remain intact' );
} finally {
	putenv( false === $original ? 'GLC_ALLOW_PLUGIN_MANAGEMENT' : 'GLC_ALLOW_PLUGIN_MANAGEMENT=' . $original );
}
echo "PASS Rank Math admin-only signup compatibility and frontend SEO isolation\n";
