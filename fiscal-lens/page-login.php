<?php
get_header();
fl_page_head( 'Student account' );
echo '<div class="wrap section narrow">';
fl_empty( 'Student login opens soon', 'You will be able to save your progress, bookmarks and test history. Lessons and free notes are open to everyone without an account.', '/courses/', 'See courses' );
echo '</div>';
get_footer();
