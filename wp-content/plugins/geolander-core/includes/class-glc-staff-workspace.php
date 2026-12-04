<?php
/** Shortcuts and status for staff who already have access to edit content. */
defined( 'ABSPATH' ) || exit;

final class GLC_Staff_Workspace {
	private const MENU = 'geolander-workspace';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'wp_dashboard_setup', [ __CLASS__, 'dashboard' ] );
		add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'editor_assets' ] );
		add_filter( 'manage_car_posts_columns', [ __CLASS__, 'car_columns' ] );
		add_action( 'manage_car_posts_custom_column', [ __CLASS__, 'car_column' ], 10, 2 );
		add_action( 'add_meta_boxes_car', [ __CLASS__, 'car_checklist' ] );
	}

	public static function menu(): void {
		add_menu_page( glc_admin_t( 'staff_workspace' ), glc_admin_t( 'staff_workspace' ), 'edit_posts', self::MENU, [ __CLASS__, 'render' ], 'dashicons-welcome-write-blog', 4 );
	}

	public static function dashboard(): void {
		if ( current_user_can( 'edit_posts' ) ) {
			wp_add_dashboard_widget( self::MENU, glc_admin_t( 'staff_workspace' ), [ __CLASS__, 'render_tasks' ] );
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html( glc_admin_t( 'staff_workspace' ) ) . '</h1>';
		self::render_tasks();
		self::render_home_sources();
		echo '</div>';
	}

	private static function render_home_sources(): void {
		echo '<h2>' . esc_html( glc_admin_t( 'staff_home_sources' ) ) . '</h2>';
		echo '<p class="description">' . esc_html( glc_admin_t( 'staff_home_help' ) ) . '</p><ul>';
		foreach ( [ 'car', 'place', 'faq', 'page', 'post', GLC_News::POST_TYPE ] as $type ) {
			$post_type = get_post_type_object( $type );
			if ( ! $post_type || ! current_user_can( $post_type->cap->edit_posts ) ) {
				continue;
			}
			$url = 'post' === $type ? admin_url( 'edit.php' ) : admin_url( 'edit.php?post_type=' . $type );
			printf( '<li><a href="%s">%s</a></li>', esc_url( $url ), esc_html( $post_type->labels->name ) );
		}
		echo '</ul>';
	}

	public static function render_tasks(): void {
		$tasks = [
			'post'                  => [ 'staff_add_blog', 'staff_blog_help' ],
			GLC_News::POST_TYPE     => [ 'staff_add_event', 'staff_event_help' ],
			'car'                   => [ 'staff_add_car', 'staff_car_help' ],
			'page'                  => [ 'staff_add_page', 'staff_page_help' ],
			'place'                 => [ 'staff_add_place', 'staff_place_help' ],
		];
		echo '<ul>';
		foreach ( $tasks as $type => [ $label, $help ] ) {
			$post_type = get_post_type_object( $type );
			if ( ! $post_type || ! current_user_can( $post_type->cap->create_posts ) ) {
				continue;
			}
			$list = 'post' === $type ? admin_url( 'edit.php' ) : admin_url( 'edit.php?post_type=' . $type );
			printf(
				'<li><a href="%1$s"><strong>%2$s</strong></a> · <a href="%3$s">%4$s</a><br><span class="description">%5$s</span></li>',
				esc_url( admin_url( 'post-new.php?post_type=' . $type ) ),
				esc_html( glc_admin_t( $label ) ),
				esc_url( $list ),
				esc_html( sprintf( glc_admin_t( 'staff_manage_type' ), $post_type->labels->name ) ),
				esc_html( glc_admin_t( $help ) )
			);
		}
		echo '</ul>';
	}

	public static function car_columns( array $columns ): array {
		$columns['glc_readiness'] = glc_admin_t( 'staff_readiness' );
		return $columns;
	}

	public static function car_column( string $column, int $id ): void {
		if ( 'glc_readiness' === $column ) {
			echo esc_html( implode( ' · ', self::readiness( $id ) ?: [ glc_admin_t( 'staff_details_complete' ) ] ) );
		}
	}

	public static function car_checklist(): void {
		add_meta_box( 'glc-staff-readiness', glc_admin_t( 'staff_readiness' ), [ __CLASS__, 'render_checklist' ], 'car', 'side', 'high' );
	}

	public static function render_checklist( WP_Post $car ): void {
		$missing = self::readiness( $car->ID );
		echo '<p>' . esc_html( glc_admin_t( 'staff_readiness_help' ) ) . '</p>';
		echo '<ul>';
		foreach ( $missing ?: [ glc_admin_t( 'staff_details_complete' ) ] as $message ) {
			echo '<li>' . esc_html( $message ) . '</li>';
		}
		echo '</ul>';
		if ( ! GLC_Pricing::is_priced( $car->ID ) ) {
			if ( 'auto-draft' !== $car->post_status && current_user_can( GLC_Partners::CAP_PANEL ) && GLC_Partners::can_manage( get_current_user_id(), $car->ID ) ) {
				printf( '<p><a href="%s">%s</a></p>', esc_url( GLC_Partner_Car::url( $car->ID ) ), esc_html( glc_admin_t( 'metabox_edit_pricing' ) ) );
			} else {
				echo '<p>' . esc_html( glc_admin_t( 'staff_pricing_handoff' ) ) . '</p>';
			}
		}
	}

	private static function readiness( int $id ): array {
		$missing = [];
		if ( ! get_post_meta( $id, 'glc_registration', true ) || ! (int) get_post_meta( $id, 'glc_year', true ) || ! (int) get_post_meta( $id, 'glc_seats', true ) ) {
			$missing[] = glc_admin_t( 'staff_needs_specs' );
		}
		$photos = GLC_Price_Store::read_photos( $id );
		if ( ! wp_attachment_is_image( $photos['main'] ) || ! $photos['gallery'] ) {
			$missing[] = glc_admin_t( 'staff_needs_photos' );
		}
		if ( ! GLC_Pricing::is_priced( $id ) ) {
			$missing[] = glc_admin_t( 'staff_needs_rates' );
		}
		return $missing;
	}

	public static function editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || 'page' !== $screen->post_type || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$path = 'assets/staff-editor.js';
		wp_enqueue_script( 'glc-staff-editor', GLC_URL . $path, [ 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-data' ], (string) filemtime( GLC_DIR . $path ), true );
		wp_localize_script( 'glc-staff-editor', 'glcEditorSections', [
			'geolander/rental-facts' => glc_admin_t( 'staff_section_rental' ),
			'geolander/faq-list'     => glc_admin_t( 'staff_section_faq' ),
			'geolander/fleet-grid'   => glc_admin_t( 'staff_section_fleet' ),
			'geolander/places-grid'  => glc_admin_t( 'staff_section_places' ),
		] );
		$post = get_post();
		if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
			wp_localize_script( 'glc-staff-editor', 'glcLandingEditor', [
				'status' => add_query_arg( [
					'action' => 'glc_landing_save_status',
					'post' => $post->ID,
					'_ajax_nonce' => wp_create_nonce( 'glc_landing_save_status_' . $post->ID ),
				], admin_url( 'admin-ajax.php' ) ),
			] );
		}
	}
}
