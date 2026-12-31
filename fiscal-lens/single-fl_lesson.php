<?php
get_header();
the_post();
$course  = (int) fl_meta( 'fl_course' );
$course  = $course && 'publish' === get_post_status( $course ) ? $course : 0;
$lessons = $course ? array_values( fl_course_lessons( $course ) ) : array();
$at      = array_search( get_the_ID(), wp_list_pluck( $lessons, 'ID' ), true );
$prev    = false !== $at && $at > 0 ? $lessons[ $at - 1 ] : null;
$next    = false !== $at && isset( $lessons[ $at + 1 ] ) ? $lessons[ $at + 1 ] : null;
$unit    = $course && fl_meta( 'fl_unit', $course ) ? fl_meta( 'fl_unit', $course ) : 'Lesson';
$video   = fl_youtube_id( fl_meta( 'fl_youtube' ) );
fl_page_head( fl_title(), $unit . ' ' . fl_meta( 'fl_number' ), $course ? '<a class="back" href="' . esc_url( get_permalink( $course ) ) . '">' . esc_html( fl_title( $course ) ) . '</a>' : '' );
?>
<div class="wrap section with-side">
	<div>
		<?php if ( $video ) : ?>
			<a class="video" href="<?php echo esc_url( "https://www.youtube.com/watch?v=$video" ); ?>" data-video="<?php echo esc_attr( $video ); ?>" data-title="<?php echo esc_attr( fl_title() ); ?>">
				<img src="<?php echo esc_url( "https://i.ytimg.com/vi/$video/hqdefault.jpg" ); ?>" alt="" width="480" height="360">
				<span class="play"><?php echo fl_icon( 'play' ); // phpcs:ignore ?>Play video</span>
			</a>
		<?php else : ?>
			<div class="video video-empty"><p>The video for this lesson will be added soon.</p></div>
		<?php endif; ?>
		<div class="lesson-tools">
			<button class="btn btn-navy" type="button" data-mark="<?php the_ID(); ?>" aria-pressed="false" hidden>Mark as done</button>
			<?php fl_save_button(); ?><?php fl_ask_button(); ?>
			<?php echo fl_placeholder_tag(); // phpcs:ignore ?>
		</div>
		<section class="prose"><h2>About this lesson</h2><?php the_content(); ?></section>
		<section id="practice"><h2>Practice MCQs</h2><?php $mcqs = fl_test_source( get_the_ID() ); ?>
			<?php if ( fl_start_problem() ) : ?><p class="notice bad" role="alert"><?php echo esc_html( fl_start_problem() ); ?></p><?php endif; ?>
			<?php if ( $mcqs ) : ?>
				<p><?php echo esc_html( 1 === count( $mcqs['ids'] ) ? '1 question.' : count( $mcqs['ids'] ) . ' questions.' ); ?> No timer and no negative marking. Answers and explanations are shown after you submit.</p>
				<div class="practice"><?php fl_start_button( get_the_ID(), fl_last_attempt( get_the_ID() ) ? 'Practise again' : 'Start practice', 'btn-navy' ); ?><?php fl_last_score( get_the_ID() ); ?></div>
			<?php else : ?>
				<p class="none">Practice questions for this lesson are coming soon.</p>
			<?php endif; ?></section>
	</div>
	<aside class="side"><div class="panel">
		<h2 class="h3">Study material</h2>
		<ul class="files">
			<?php foreach ( array( 'fl_notes' => 'PDF notes', 'fl_slides' => 'Slides' ) as $key => $label ) : ?>
				<li><?php echo esc_html( $label ); ?>
				<?php if ( fl_meta( $key ) ) : ?>
					<a class="btn btn-line btn-small" href="<?php echo esc_url( fl_meta( $key ) ); ?>" target="_blank" rel="noopener">Open<span class="sr"> <?php echo esc_html( $label ); ?></span></a>
				<?php else : ?><span class="tag tag-soon">Coming Soon</span><?php endif; ?></li>
			<?php endforeach; ?>
		</ul>
	</div></aside>
	<nav class="prev-next" aria-label="Lessons">
		<?php if ( $prev ) : ?><a class="btn btn-line" href="<?php echo esc_url( get_permalink( $prev ) ); ?>">Previous<span class="sr"> lesson</span></a><?php endif; ?>
		<?php if ( $next ) : ?><a class="btn btn-orange" href="<?php echo esc_url( get_permalink( $next ) ); ?>">Next<span class="sr"> lesson</span></a>
		<?php elseif ( $course ) : ?><a class="btn btn-line" href="<?php echo esc_url( get_permalink( $course ) ); ?>">Back to course</a><?php endif; ?>
	</nav>
</div>
<?php get_footer();
