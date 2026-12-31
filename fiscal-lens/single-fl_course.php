<?php
get_header();
the_post();
$lessons = fl_course_lessons( get_the_ID() );
$length  = fl_course_length();
$unit    = fl_meta( 'fl_unit' ) ? fl_meta( 'fl_unit' ) : 'Lesson';
fl_page_head( fl_title(), implode( ' / ', array_filter( array( fl_terms( 'fl_exam' ), $length ) ) ), '<a class="back" href="' . esc_url( home_url( '/courses/' ) ) . '">All courses</a>' );
?>
<div class="wrap section with-side">
	<div>
		<section class="prose"><h2>Overview <?php echo fl_placeholder_tag(); // phpcs:ignore ?></h2><?php the_content(); ?></section>
		<section>
			<h2>Syllabus</h2>
			<?php if ( $length ) : ?>
				<p>This course has <?php echo esc_html( $length ); ?><?php echo fl_meta( 'fl_bonus' ) ? ', plus a bonus: ' . esc_html( fl_meta( 'fl_bonus' ) ) : ''; ?>. Orange numbers are open now.</p>
				<?php fl_day_grid( get_the_ID() ); ?>
			<?php else : ?>
				<p>The syllabus will be added soon.</p>
			<?php endif; ?>
		</section>
		<section>
			<h2>Lessons</h2>
			<?php if ( $lessons ) : ?>
				<ol class="lesson-list">
					<?php foreach ( $lessons as $n => $lesson ) : ?>
						<li><a href="<?php echo esc_url( get_permalink( $lesson ) ); ?>" data-lesson="<?php echo (int) $lesson->ID; ?>"><span class="day-no"><small><?php echo esc_html( $unit ); ?></small><?php echo (int) $n; ?></span><span class="lesson-name"><?php echo esc_html( fl_title( $lesson->ID ) ); ?></span><?php echo fl_placeholder_tag( $lesson->ID ); // phpcs:ignore ?></a></li>
					<?php endforeach; ?>
				</ol>
			<?php else : ?>
				<?php fl_empty( 'Lessons are coming soon', 'Join our Telegram channel to hear when the first lesson opens.' ); ?>
			<?php endif; ?>
		</section>
	</div>
	<aside class="side">
		<div class="panel">
			<p class="tags"><?php echo fl_access_tag(); // phpcs:ignore ?></p>
			<?php if ( $lessons ) : ?>
				<div data-progress>
					<h2 class="h3">Your progress</h2>
					<p><span data-done>0</span> of <?php echo count( $lessons ); ?> open lessons done</p>
					<progress max="<?php echo count( $lessons ); ?>" value="0" aria-label="Lessons done"></progress>
					<p class="small"><?php if ( is_user_logged_in() ) : ?>Saved in your account.<?php else : ?>Saved on this device only. <a href="<?php echo esc_url( fl_login_url( '', get_permalink() ) ); ?>" rel="nofollow">Log in</a> to save it everywhere.<?php endif; ?></p>
				</div>
				<a class="btn btn-orange btn-wide" href="<?php echo esc_url( get_permalink( reset( $lessons ) ) ); ?>" data-continue>Start with <?php echo esc_html( $unit . ' ' . key( $lessons ) ); ?></a>
			<?php else : ?>
				<h2 class="h3">Opening soon</h2><p>Lessons are being prepared.</p>
				<a class="btn btn-orange btn-wide" href="https://t.me/thefiscallens" target="_blank" rel="noopener">Join on Telegram</a>
			<?php endif; ?>
		</div>
	</aside>
</div>
<?php get_footer();
