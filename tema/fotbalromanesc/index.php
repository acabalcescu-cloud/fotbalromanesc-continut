<?php
/**
 * Listele de articole: blog, autor, etichetă, dată, căutare.
 *
 * @package fotbalromanesc
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( is_search() ) {
	/* translators: %s: termenul căutat */
	$fr_titlu = sprintf( 'Rezultate pentru „%s”', get_search_query() );
} elseif ( is_home() ) {
	$fr_titlu = get_option( 'page_for_posts' ) ? get_the_title( get_option( 'page_for_posts' ) ) : 'Ultimele articole';
} elseif ( is_author() ) {
	$fr_titlu = get_the_author_meta( 'display_name', get_queried_object_id() );
} else {
	$fr_titlu = wp_strip_all_tags( get_the_archive_title() );
}
?>

<section class="fr-pagina-cap">
	<div class="fr-container">
		<h1 class="fr-titlu-mare"><?php echo esc_html( $fr_titlu ); ?></h1>
		<?php if ( is_author() && get_the_author_meta( 'description', get_queried_object_id() ) ) : ?>
			<p class="fr-pagina-cap__desc"><?php echo esc_html( get_the_author_meta( 'description', get_queried_object_id() ) ); ?></p>
			<?php
			$fr_aut  = get_queried_object_id();
			$fr_ca   = function_exists( 'fr_clubul_autorului' ) ? fr_clubul_autorului( $fr_aut ) : null;
			$fr_rid  = get_user_meta( $fr_aut, 'fr_redactor', true );
			$fr_col  = null;
			if ( $fr_rid && function_exists( 'fr_redactor' ) ) {
				$fr_r   = fr_redactor( $fr_rid );
				$fr_col = ! empty( $fr_r['coleg'] ) ? get_users( array( 'meta_key' => 'fr_redactor', 'meta_value' => $fr_r['coleg'], 'number' => 1 ) ) : array();
				$fr_col = $fr_col ? $fr_col[0] : null;
			}
			if ( $fr_ca ) :
				$fr_st = get_term_meta( $fr_ca->term_id, 'fr_sigla', true );
				?>
				<p class="fr-autor-club">
					<a class="fr-pastila" href="<?php echo esc_url( get_term_link( $fr_ca ) ); ?>"><?php if ( $fr_st ) : ?><img src="<?php echo esc_url( $fr_st ); ?>" alt="" width="20" height="20"><?php endif; ?><?php echo esc_html( $fr_ca->name ); ?></a>
					<?php if ( $fr_col ) : ?><span>Coleg de club: <a href="<?php echo esc_url( get_author_posts_url( $fr_col->ID ) ); ?>"><?php echo esc_html( $fr_col->display_name ); ?></a></span><?php endif; ?>
				</p>
			<?php endif; ?>
		<?php elseif ( get_the_archive_description() ) : ?>
			<div class="fr-pagina-cap__desc"><?php echo wp_kses_post( get_the_archive_description() ); ?></div>
		<?php endif; ?>
		<?php if ( is_search() ) : ?>
			<div class="fr-cautare-pagina"><?php get_search_form(); ?></div>
		<?php endif; ?>
	</div>
</section>

<main id="continut" class="fr-container fr-layout">
	<div class="fr-layout__principal">
		<?php if ( have_posts() ) : ?>
			<div class="fr-grila">
				<?php
				while ( have_posts() ) :
					the_post();
					echo fr_card_articol( get_post(), 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput
				endwhile;
				?>
			</div>
			<?php the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => '‹ Mai noi', 'next_text' => 'Mai vechi ›' ) ); ?>
		<?php else : ?>
			<div class="fr-card">
				<p class="fr-gol"><?php echo is_search() ? 'Nu am găsit nimic. Încearcă un nume de echipă sau de jucător.' : 'Încă nu există articole aici.'; ?></p>
			</div>
		<?php endif; ?>
	</div>
	<aside class="fr-layout__lateral">
		<?php get_template_part( 'template-parts/clasamente-tab' ); ?>
		<?php if ( is_active_sidebar( 'bara-laterala' ) ) : ?>
			<?php dynamic_sidebar( 'bara-laterala' ); ?>
		<?php endif; ?>
	</aside>
</main>

<?php
get_footer();
