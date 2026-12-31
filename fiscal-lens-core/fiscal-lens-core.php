<?php
/**
 * Plugin Name: Fiscal Lens Core
 * Description: Courses, lessons, notes, tests, store items, announcements and contact messages for The Fiscal Lens.
 * Version: 1.6.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Dhanvir Singh Thakur
 * License: GPL-2.0-or-later
 * Text Domain: fiscal-lens-core
 */

defined( 'ABSPATH' ) || exit;

define( 'FL_CORE_VERSION', '1.6.0' );

require_once __DIR__ . '/includes/content-types.php';
require_once __DIR__ . '/includes/fields.php';
require_once __DIR__ . '/includes/questions.php';
require_once __DIR__ . '/includes/question-lists.php';
require_once __DIR__ . '/includes/import.php';
require_once __DIR__ . '/includes/columns.php';
require_once __DIR__ . '/includes/contact.php';
require_once __DIR__ . '/includes/students.php';
require_once __DIR__ . '/includes/account.php';
require_once __DIR__ . '/includes/google.php';
require_once __DIR__ . '/includes/students-admin.php';
require_once __DIR__ . '/includes/tests.php';
require_once __DIR__ . '/includes/tests-admin.php';
require_once __DIR__ . '/includes/files.php';
require_once __DIR__ . '/includes/gateways.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/store-admin.php';
require_once __DIR__ . '/includes/notes-index.php';
require_once __DIR__ . '/includes/doubts.php';
require_once __DIR__ . '/includes/doubts-admin.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/launch.php';
require_once __DIR__ . '/includes/setup.php';

register_activation_hook(
	__FILE__,
	function () {
		fl_register_content();
		flush_rewrite_rules();
	}
);
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
