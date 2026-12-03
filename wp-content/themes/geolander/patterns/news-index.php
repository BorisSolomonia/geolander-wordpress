<?php
/**
 * Title: News Index
 * Slug: geolander/news-index
 * Inserter: no
 */
?>
<main class="glc-blog-hub">
	<header class="glc-blog-hub-head">
		<nav class="glc-blog-breadcrumb" aria-label="<?php echo esc_attr( glc_t( 'nav_blog' ) ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( glc_t( 'nav_home' ) ); ?></a><span aria-hidden="true"> / </span><span aria-current="page"><?php echo esc_html( glc_t( 'nav_blog' ) ); ?></span></nav>
		<p class="glc-label"><?php echo esc_html( glc_t( 'blog_kicker' ) ); ?></p>
		<h1><?php echo esc_html( glc_t( 'blog_title' ) ); ?></h1>
		<p class="glc-blog-intro"><?php echo esc_html( glc_t( 'blog_intro' ) ); ?></p>
	</header>
	<section aria-labelledby="glc-blog-stories">
		<h2 id="glc-blog-stories" class="glc-blog-list-title"><?php echo esc_html( glc_t( 'blog_latest' ) ); ?></h2>
		<?php
		global $wp_query;
		if ( $wp_query->posts ) {
			echo glc_blog_cards( $wp_query->posts, 1 === (int) max( 1, get_query_var( 'paged' ) ) );
		} else {
			echo '<p class="glc-blog-empty">' . esc_html( glc_t( 'blog_empty' ) ) . '</p>';
		}
		$glc_pagination = paginate_links( [ 'total' => $wp_query->max_num_pages, 'current' => max( 1, get_query_var( 'paged' ) ), 'type' => 'list', 'prev_text' => glc_t( 'blog_previous' ), 'next_text' => glc_t( 'blog_next' ) ] );
		if ( $glc_pagination ) {
			echo '<nav class="glc-blog-pagination" aria-label="' . esc_attr( glc_t( 'blog_pages' ) ) . '">' . wp_kses_post( $glc_pagination ) . '</nav>';
		}
		?>
	</section>
</main>
