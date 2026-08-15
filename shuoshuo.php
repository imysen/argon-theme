<?php
/*
Template Name: 说说
*/
?>

<?php get_header(); ?>
<?php
	$shuoshuo_query = new WP_Query(array(
		'post_type'      => 'shuoshuo',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'no_found_rows'  => false,
	));
?>

<div class="page-information-card-container">
	<div class="page-information-card card bg-gradient-secondary shadow-lg border-0">
		<div class="card-body">
			<h1 class="h3 text-black"><?php _e('说说', 'argon');?></h1>
			<?php $archive_description = get_the_archive_description(); ?>
			<?php if ($archive_description != ''){ ?>
				<div class="text-black mt-3">
					<?php echo wp_kses_post($archive_description); ?>
				</div>
			<?php } ?>
			<p class="text-black mt-3 mb-0 opacity-8">
				<i class="fa fa-quote-left mr-1"></i>
				<?php echo (int) $shuoshuo_query->found_posts; ?> <?php _e('条说说', 'argon');?>
			</p>
		</div>
	</div>
</div>

<?php get_sidebar(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
	<?php if ($shuoshuo_query->have_posts()) : ?>
		<?php
			while ($shuoshuo_query->have_posts()) :
				$shuoshuo_query->the_post();
				get_template_part( 'template-parts/content', 'shuoshuo' );
			endwhile;
			wp_reset_postdata();
		?>
		<?php
	else :
		get_template_part( 'template-parts/content', 'none-tag' );
	endif;
	?>

<?php get_footer(); ?>
