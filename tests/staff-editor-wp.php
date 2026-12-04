<?php
/** WP_CLI regression for the editorial save boundary and the staff photo form. */
defined( 'ABSPATH' ) || exit;
if ( 'development' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Development database required.' );
}
require_once ABSPATH . 'wp-admin/includes/admin.php';

$original_user = get_current_user_id();
$user_id = wp_insert_user( [
	'user_login' => 'staff-test-' . wp_generate_password( 10, false ),
	'user_pass' => wp_generate_password(),
	'role' => GLC_Roles::ROLE,
] );
if ( is_wp_error( $user_id ) ) {
	throw new RuntimeException( $user_id->get_error_message() );
}
$car = wp_insert_post( [ 'post_type' => 'car', 'post_title' => 'Staff editor fixture', 'post_status' => 'draft' ] );
$photo = wp_insert_attachment( [ 'post_title' => 'Fixture photo', 'post_mime_type' => 'image/jpeg', 'post_author' => $user_id ], false, $car );
$previous_form = $_POST;
$check = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
try {
	wp_set_current_user( $user_id );
	$check( current_user_can( 'edit_post', $car ) && ! current_user_can( GLC_Partners::CAP_PANEL ), 'Staff should edit cars without access to the pricing panel.' );
	// WP-CLI normally gets a trusted context; exercise the real web-request branch.
	$plan = new ReflectionMethod( GLC_Price_Store::class, 'plan_items' );
	$photos = [ 'gallery' => [ $photo ], 'main' => $photo ];
	$context = [ 'source' => 'metabox', 'actor' => $user_id, 'trusted' => false, 'level' => GLC_Price_Store::LEVEL_FULL ];
	update_post_meta( $photo, '_wp_attachment_metadata', [ 'width' => 1920, 'height' => 1080 ] );
	$rev = GLC_Price_Store::rev( $car );
	$allowed = $plan->invoke( null, [ $car => [ 'rev' => $rev, 'changes' => [ 'photos' => $photos ] ] ], $context );
	$check( ! $allowed['errors'] && isset( $allowed['cars'][ $car ] ), 'Editor must be able to choose a gallery photo.' );
	foreach ( [ [ 'pricing' => [] ], [ 'specs' => [ 'glc_available' => true ] ], [ 'photos' => [ 'alts' => [ $photo => 'Unscoped photo metadata edit' ] ] ] ] as $changes ) {
		$denied = $plan->invoke( null, [ $car => [ 'rev' => $rev, 'changes' => $changes ] ], $context );
		$check( 'err_forbidden' === ( $denied['errors'][ $car ][0]['code'] ?? '' ), 'Editorial access must stay scoped.' );
	}
	$stale = $plan->invoke( null, [ $car => [ 'rev' => $rev + 1, 'changes' => [ 'photos' => $photos ] ] ], $context );
	$check( 'err_stale' === ( $stale['errors'][ $car ][0]['code'] ?? '' ), 'Editorial photo saves must reject stale revisions.' );
	update_post_meta( $car, 'glc_price_from', 45 );
	$_POST = [
		'glc_car_nonce' => wp_create_nonce( 'glc_car_meta' ),
		'glc_rev' => (string) $rev,
		'glc_gallery' => (string) $photo,
		'glc_gallery_main' => (string) $photo,
		'glc_price_from' => '1',
	];
	GLC_Meta_Boxes::save( $car );
	$check( get_post_thumbnail_id( $car ) === $photo && GLC_Price_Store::rev( $car ) === $rev + 1, 'Car form must save the selected main photo through the store.' );
	$check( 45 === (int) get_post_meta( $car, 'glc_price_from', true ), 'Staff form must preserve the headline price.' );
	ob_start();
	GLC_Meta_Boxes::render_gallery( get_post( $car ) );
	$html = ob_get_clean();
	$check( str_contains( $html, 'name="glc_gallery_main"' ) && ! str_contains( $html, '#glc-photos' ), 'The editor must use the inline selector.' );
	ob_start();
	GLC_Staff_Workspace::render();
	$workspace = ob_get_clean();
	$check( str_contains( $workspace, 'post-new.php?post_type=post"' ) && str_contains( $workspace, 'post-new.php?post_type=glc_news"' ), 'Staff workspace must distinguish the two article entry points.' );
	$check( str_contains( $workspace, 'post-new.php?post_type=car"' ) && str_contains( $workspace, 'post-new.php?post_type=page"' ), 'Staff workspace must link to car and page creation.' );
	$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/geolander/rental-facts' );
	$request->set_param( 'context', 'edit' );
	$preview = rest_do_request( $request );
	$check( 200 === $preview->get_status() && ! empty( $preview->get_data()['rendered'] ), 'The content editor must be able to preview a Geolander section.' );
	echo "PASS staff workspace, block preview and photo authorization\n";
} finally {
	$_POST = $previous_form;
	wp_set_current_user( $original_user );
	// This fixture has no media file. Remove its attachment record and draft.
	wp_delete_attachment( $photo, true );
	wp_delete_post( $car, true );
	wp_delete_user( $user_id );
}
