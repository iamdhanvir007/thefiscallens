<?php
get_header();
$loop = function ( $args, $card, $grid, $empty ) {
	$q = new WP_Query( array_merge( array( 'no_found_rows' => true, 'ignore_sticky_posts' => true ), $args ) );
	if ( ! $q->have_posts() ) {
		echo '<p class="none">' . esc_html( $empty ) . '</p>';
		return;
	}
	echo '<div class="' . esc_attr( $grid ) . '">';
	while ( $q->have_posts() ) {
		$q->the_post();
		get_template_part( 'template-parts/' . $card );
	}
	echo '</div>';
	wp_reset_postdata();
};
$order  = array( 'menu_order' => 'ASC', 'date' => 'DESC' );
$series = get_posts( array( 'post_type' => 'fl_course', 'numberposts' => 1, 'orderby' => $order, 'meta_key' => 'fl_featured', 'meta_value' => '1' ) ); // phpcs:ignore
$series = $series ? $series[0] : null;
$exams  = get_terms( array( 'taxonomy' => 'fl_exam', 'hide_empty' => true ) );
$news   = fl_announcements();
$free   = get_posts( array( 'post_type' => 'fl_test', 'numberposts' => 1, 'meta_key' => 'fl_featured', 'meta_value' => '1' ) ); // phpcs:ignore
?>
<section class="hero">
	<div class="wrap hero-grid">
		<div>
			<h1><?php echo esc_html( fl_text( 'fl_hero_title' ) ); ?></h1>
			<p class="lead"><?php echo esc_html( fl_text( 'fl_hero_text' ) ); ?></p>
			<p class="actions"><a class="btn btn-orange" href="<?php echo esc_url( home_url( '/courses/' ) ); ?>">Start Learning</a><a class="btn btn-ghost" href="<?php echo esc_url( home_url( '/notes/' ) ); ?>">Free Notes</a></p>
		</div>
		<?php if ( $series && fl_course_length( $series->ID ) ) : ?>
			<div class="hero-panel">
				<h2><a href="<?php echo esc_url( get_permalink( $series ) ); ?>"><?php echo esc_html( fl_title( $series->ID ) ); ?></a></h2>
				<p>Choose a <?php echo esc_html( strtolower( fl_meta( 'fl_unit', $series->ID ) ) ); ?>. Orange ones are open now.</p>
				<?php fl_day_grid( $series->ID ); ?>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php if ( $exams && ! is_wp_error( $exams ) ) : ?>
<section class="wrap section">
	<h2>Choose your exam</h2>
	<ul class="exams">
		<?php foreach ( $exams as $exam ) : ?>
			<li><a href="<?php echo esc_url( add_query_arg( 'exam', $exam->slug, home_url( '/courses/' ) ) ); ?>"><?php echo esc_html( $exam->name ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<section class="wrap section">
	<div class="section-head"><h2>Featured courses</h2><a href="<?php echo esc_url( home_url( '/courses/' ) ); ?>">All courses</a></div>
	<?php $loop( array( 'post_type' => 'fl_course', 'posts_per_page' => 3, 'orderby' => $order, 'meta_key' => 'fl_featured', 'meta_value' => '1' ), 'card-course', 'grid-3', 'Featured courses will appear here soon.' ); // phpcs:ignore ?>
</section>

<section class="wrap section split">
	<div>
		<div class="section-head"><h2>Latest lectures</h2></div>
		<?php $loop( array( 'post_type' => 'fl_lesson', 'posts_per_page' => 4 ), 'card-lesson', 'stack', 'The first lectures will appear here soon.' ); ?>
	</div>
	<div>
		<div class="section-head"><h2>Latest notes</h2><a href="<?php echo esc_url( home_url( '/notes/' ) ); ?>">All notes</a></div>
		<?php $loop( array( 'post_type' => 'fl_note', 'posts_per_page' => 4 ), 'card-note', 'stack', 'The first notes will appear here soon.' ); ?>
	</div>
</section>

<section class="band">
	<div class="wrap section split">
		<div class="free-test">
			<h2>Free mock test</h2>
			<?php if ( $free ) : ?>
				<p class="free-name"><?php echo esc_html( fl_title( $free[0]->ID ) ); ?></p>
				<p>
				<?php
				$count = (int) fl_meta( 'fl_questions', $free[0]->ID );
				echo $count ? esc_html( "Each paper has $count MCQs. " ) : '';
				?>
				<?php $open = fl_test_papers( $free[0]->ID ); ?>
				<?php echo $open ? 'Take it with a timer, then see your score and explanations.' : 'The first free paper is coming soon.'; ?></p>
				<a class="btn btn-navy" href="<?php echo esc_url( get_permalink( $free[0] ) ); ?>"><?php echo $open ? 'Take the test' : 'See test details'; ?></a>
			<?php else : ?>
				<p>The first free mock test is coming soon.</p>
			<?php endif; ?>
		</div>
		<div>
			<h2>Announcements</h2>
			<?php if ( $news ) : ?>
				<ul class="news">
					<?php foreach ( $news as $item ) : ?>
						<li><time datetime="<?php echo esc_attr( get_the_date( 'c', $item ) ); ?>"><?php echo esc_html( get_the_date( 'j M Y', $item ) ); ?></time>
						<?php $link = fl_meta( 'fl_link', $item->ID ); ?>
						<span><?php echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( fl_title( $item->ID ) ) . '</a>' : esc_html( fl_title( $item->ID ) ); ?> <?php echo fl_placeholder_tag( $item->ID ); // phpcs:ignore ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="none">No announcements right now.</p>
			<?php endif; ?>
		</div>
	</div>
</section>
<?php
get_template_part( 'template-parts/community' );
get_footer();
