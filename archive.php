<?php get_header(); ?>

<div class="page-information-card-container">
	<div class="page-information-card card bg-gradient-secondary shadow-lg border-0">
		<div class="card-body">
			<h1 class="h3 text-black"><?php the_archive_title(); ?></h1>
			<?php $archive_description = get_the_archive_description(); ?>
			<?php if ($archive_description != ''){ ?>
				<div class="text-black mt-3">
					<?php echo wp_kses_post($archive_description); ?>
				</div>
			<?php } ?>
			<p class="text-black mt-3 mb-0 opacity-8">
				<i class="fa fa-file-o mr-1"></i>
				<?php echo $wp_query -> found_posts; ?> <?php _e('篇文章', 'argon');?>
			</p>
		</div>
	</div>
</div>

<?php get_sidebar(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main article-list" role="main">
	<?php if ( have_posts() ) : ?>
		<?php
			while ( have_posts() ) :
				the_post();
				get_template_part( 'template-parts/content-preview', get_option('argon_article_list_layout', '1'));
			endwhile;
		?>
		<?php
			echo get_argon_formatted_paginate_links_for_all_platforms();
		?>
		<?php
	else :
		get_template_part( 'template-parts/preview/content', 'none-tag' );
	endif;
	?>

<?php get_footer(); ?>
