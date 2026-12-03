<?php
/**
 * Title: News Article
 * Slug: geolander/news-article
 * Inserter: no
 */
$glc_id = get_queried_object_id();
$glc_article = glc_blog_content( $glc_id );
$glc_related = glc_blog_posts( 3, [ $glc_id ] );
?>
<main class="glc-blog-article">
	<article>
		<header class="glc-blog-article-head">
			<nav class="glc-blog-breadcrumb" aria-label="<?php echo esc_attr( glc_t( 'nav_blog' ) ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( glc_t( 'nav_home' ) ); ?></a><span aria-hidden="true"> / </span><a href="<?php echo esc_url( home_url( '/blog/' ) ); ?>"><?php echo esc_html( glc_t( 'nav_blog' ) ); ?></a></nav>
			<p class="glc-label"><?php echo esc_html( glc_t( 'blog_kicker' ) ); ?></p>
			<h1><?php echo esc_html( GLC_Content::title( $glc_id ) ); ?></h1>
			<p class="glc-blog-dateline"><time datetime="<?php echo esc_attr( get_the_date( 'c', $glc_id ) ); ?>"><?php echo esc_html( sprintf( glc_t( 'news_published' ), get_the_date( '', $glc_id ) ) ); ?></time></p>
		</header>
		<?php if ( has_post_thumbnail( $glc_id ) ) : ?>
		<figure class="glc-blog-hero"><?php echo get_the_post_thumbnail( $glc_id, 'glc-hero', [ 'fetchpriority' => 'high', 'loading' => 'eager', 'sizes' => '(max-width: 1120px) 100vw, 1120px' ] ); ?></figure>
		<?php endif; ?>
		<div class="glc-blog-paper<?php echo count( $glc_article['toc'] ) >= 3 ? ' glc-blog-paper--with-toc' : ''; ?>">
			<?php if ( count( $glc_article['toc'] ) >= 3 ) : ?>
			<aside class="glc-blog-toc">
				<details open>
					<summary><?php echo esc_html( glc_t( 'blog_contents' ) ); ?></summary>
					<nav aria-label="<?php echo esc_attr( glc_t( 'blog_contents' ) ); ?>"><ol>
						<?php foreach ( $glc_article['toc'] as $glc_heading ) : ?>
						<li<?php echo 3 === $glc_heading['level'] ? ' class="glc-blog-toc-sub"' : ''; ?>><a href="#<?php echo esc_attr( $glc_heading['id'] ); ?>"><?php echo esc_html( $glc_heading['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ol></nav>
				</details>
			</aside>
			<?php endif; ?>
			<div class="glc-blog-prose" lang="<?php echo esc_attr( trim( (string) get_post_meta( $glc_id, 'glc_body_' . GLC_I18n::locale(), true ) ) ? GLC_I18n::locale() : 'en' ); ?>">
				<?php echo GLC_News::render_article( [ 'part' => 'lead' ] ); // Escaped verified metadata. ?>
				<?php echo $glc_article['html']; // WordPress the_content pipeline, as in core's post-content block. ?>
				<?php echo GLC_News::render_article( [ 'part' => 'tail' ] ); ?>
				<nav class="glc-blog-article-footer" aria-label="<?php echo esc_attr( glc_t( 'blog_back' ) ); ?>">
					<a href="<?php echo esc_url( home_url( '/blog/' ) ); ?>"><?php echo esc_html( glc_t( 'blog_back' ) ); ?></a>
					<a href="<?php echo esc_url( home_url( '/fleet/' ) ); ?>"><?php echo esc_html( glc_t( 'nav_fleet' ) ); ?> <span aria-hidden="true">↗</span></a>
				</nav>
			</div>
		</div>
	</article>
	<?php if ( $glc_related ) : ?>
	<section class="glc-blog-related" aria-labelledby="glc-blog-related-title">
		<div class="glc-blog-section-head"><h2 id="glc-blog-related-title"><?php echo esc_html( glc_t( 'blog_related' ) ); ?></h2><a class="glc-blog-all" href="<?php echo esc_url( home_url( '/blog/' ) ); ?>"><?php echo esc_html( glc_t( 'blog_all' ) ); ?> <span aria-hidden="true">↗</span></a></div>
		<?php echo glc_blog_cards( $glc_related ); ?>
	</section>
	<?php endif; ?>
</main>
