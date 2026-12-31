<?php
$t = fl_current_attempt();
if ( ! $t ) {
	return;
}
get_template_part( $t->finished ? 'template-parts/test-result' : 'template-parts/test-run' );
