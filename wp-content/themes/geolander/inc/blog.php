<?php
/** Shared editorial presentation. The content and its published URLs stay in WordPress. */
defined( 'ABSPATH' ) || exit;

/** A small publish-only query for homepage and related-story cards. */
function glc_blog_posts( int $count = 3, array $exclude = [] ): array {
	return get_posts( [
		'post_type' => [ 'post', GLC_News::POST_TYPE ],
		'post_status' => 'publish',
		'has_password' => false,
		'posts_per_page' => max( 1, min( 9, $count ) ),
		'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
		'ignore_sticky_posts' => true,
		'post__not_in' => array_map( 'absint', $exclude ),
	] );
}

/** Use WordPress's normal block/content pipeline, including responsive images.
 * The old article pattern printed stored block markup directly, skipping wpautop
 * and image processing. Do not alter the editor's original post_content to fix it.
 */
function glc_blog_content( int $id ): array {
	$post = get_post( $id );
	if ( ! $post ) { return [ 'html' => '', 'toc' => [] ]; }
	if ( post_password_required( $post ) ) { return [ 'html' => get_the_password_form( $post ), 'toc' => [] ]; }
	$locale = GLC_I18n::locale();
	$translated = 'en' !== $locale ? (string) get_post_meta( $id, 'glc_body_' . $locale, true ) : '';
	$raw = '' !== trim( $translated ) ? $translated : $post->post_content;
	$html = apply_filters( 'the_content', $raw );
	$used = [];
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$existing = $tags->get_attribute( 'id' );
		if ( is_string( $existing ) ) { $used[ $existing ] = true; }
	}
	$toc = [];
	$html = preg_replace_callback( '/<h([23])\b[^>]*>.*?<\/h\1>/is', static function ( $match ) use ( &$toc, &$used ) {
		$heading = new WP_HTML_Tag_Processor( $match[0] );
		$heading->next_tag();
		$label = trim( html_entity_decode( wp_strip_all_tags( $match[0] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $label ) { return $match[0]; }
		$id = $heading->get_attribute( 'id' );
		if ( ! is_string( $id ) || '' === $id ) {
			$n = count( $toc ) + 1;
			do { $id = 'glc-blog-section-' . $n++; } while ( isset( $used[ $id ] ) );
			$used[ $id ] = true;
			$heading->set_attribute( 'id', $id );
		}
		$toc[] = [ 'id' => $id, 'label' => $label, 'level' => (int) $match[1] ];
		return $heading->get_updated_html();
	}, $html );
	return [ 'html' => $html, 'toc' => $toc ];
}

/** Cards have a single descriptive link: no nested links or repeated tab stops. */
function glc_blog_cards( array $posts, bool $featured = false ): string {
	if ( ! $posts ) { return ''; }
	ob_start();
	?>
	<div class="glc-blog-grid<?php echo $featured ? ' glc-blog-grid--hub' : ''; ?>">
		<?php foreach ( $posts as $index => $post ) :
			$title = GLC_Content::title( $post );
			$summary = wp_trim_words( wp_strip_all_tags( strip_shortcodes( GLC_Content::excerpt( $post, 30 ) ) ), 30 );
			?>
			<article class="glc-blog-card<?php echo $featured && 0 === $index ? ' glc-blog-card--featured' : ''; ?>">
				<a class="glc-blog-card-link" href="<?php echo esc_url( get_permalink( $post ) ); ?>">
					<div class="glc-blog-card-media">
						<?php if ( has_post_thumbnail( $post ) ) : ?>
							<?php echo get_the_post_thumbnail( $post, 'large', [ 'loading' => 'lazy', 'sizes' => $featured && 0 === $index ? '(max-width: 700px) 100vw, 600px' : '(max-width: 700px) 100vw, 400px' ] ); ?>
						<?php else : ?>
							<span class="glc-blog-card-placeholder" aria-hidden="true"><span>GEOLANDER</span><span>↗</span></span>
						<?php endif; ?>
					</div>
					<div class="glc-blog-card-copy">
						<time datetime="<?php echo esc_attr( get_the_date( 'c', $post ) ); ?>"><?php echo esc_html( get_the_date( '', $post ) ); ?></time>
						<h3><?php echo esc_html( $title ); ?></h3>
						<?php if ( $summary ) : ?><p><?php echo esc_html( $summary ); ?></p><?php endif; ?>
						<span class="glc-blog-card-more"><?php echo esc_html( glc_t( 'blog_read' ) ); ?> <span aria-hidden="true">↗</span></span>
					</div>
				</a>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
