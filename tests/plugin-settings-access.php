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
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Admin bootstrap is independent of early authentication timing' );
	$check( GLC_Plugin_Management::rank_math_settings_link( [] ), [], 'Content access alone gains no settings link' );
	$test_caps = [ 'glc_manage_plugins' => true ];
	$check( GLC_Plugin_Management::rank_math_settings_link( [] ), [], 'Plugin installation alone cannot grant SEO configuration' );
	$test_caps = [ 'manage_options' => true, 'rank_math_general' => true ];
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Owner settings access works' );
	$test_admin = false;
	$_SERVER['REQUEST_URI'] = '/wp-json/rankmath/v1/updateSettings';
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Rank Math REST configuration services initialize' );
	$_SERVER['REQUEST_URI'] = '/ka/wp-json/rankmath/v1/getSettings';
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Localized Rank Math REST services initialize' );
	foreach ( [ '/fleet/', '/wp-json/geolander/v1/quote', '/wp-json/rankmath/v10/settings' ] as $path ) {
		$_SERVER['REQUEST_URI'] = $path;
		$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Unrelated request keeps public SEO isolated: ' . $path );
	}
	$_GET['rest_route'] = '/rankmath/v1/updateSettings';
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), true, 'Plain-permalink Rank Math REST route initializes' );
	unset( $_GET['rest_route'] );
	$rules = [ '([^/]+?)-sitemap([0-9]+)?\\.xml$' => 'index.php?sitemap=$matches[1]', '^wp-sitemap\\.xml$' => 'index.php?sitemap=index', 'fleet/(.+)' => 'index.php?car=$matches[1]' ];
	$ordered = GLC_Plugin_Management::preserve_core_sitemaps( $rules );
	$check( array_key_first( $ordered ), '^wp-sitemap\\.xml$', 'Core sitemap route precedes the broad Rank Math route' );
	$check( count( $ordered ), count( $rules ), 'Every rewrite rule is retained' );
	foreach ( $rules as $key => $value ) { $check( $ordered[ $key ], $value, 'Rewrite targets are preserved' ); }
	$test_admin = true;
	putenv( 'GLC_ALLOW_PLUGIN_MANAGEMENT=0' );
	$check( GLC_Plugin_Management::rank_math_admin_registration( false ), false, 'Host opt-out is respected' );
	$check( GLC_Plugin_Management::preserve_core_sitemaps( $rules ), $rules, 'Host opt-out leaves rewrites untouched' );
	$check( GLC_Plugin_Management::rank_math_admin_registration( 'prior-filter' ), 'prior-filter', 'Other filter results remain intact' );
} finally {
	unset( $_SERVER['REQUEST_URI'], $_GET['rest_route'] );
	putenv( false === $original ? 'GLC_ALLOW_PLUGIN_MANAGEMENT' : 'GLC_ALLOW_PLUGIN_MANAGEMENT=' . $original );
}
echo "PASS Rank Math admin-only signup compatibility and frontend SEO isolation\n";
