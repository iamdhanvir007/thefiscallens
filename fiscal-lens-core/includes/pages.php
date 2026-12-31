<?php
defined( 'ABSPATH' ) || exit;

$p = function ( $text ) {
	return "<!-- wp:paragraph --><p>$text</p><!-- /wp:paragraph -->\n";
};
$h = function ( $text ) {
	return "<!-- wp:heading --><h2 class=\"wp-block-heading\">$text</h2><!-- /wp:heading -->\n";
};
$l = function ( $items ) {
	$out = '<!-- wp:list --><ul class="wp-block-list">';
	foreach ( $items as $item ) {
		$out .= "<!-- wp:list-item --><li>$item</li><!-- /wp:list-item -->";
	}
	return $out . "</ul><!-- /wp:list -->\n";
};
$draft = $p( '<strong>[DRAFT] This page is a draft for review. Please have it checked before launch.</strong>' );

return array(
	'home'          => array( 'Home', '' ),
	'blog'          => array( 'Blog', '' ),
	'login'         => array( 'Student account', '' ),
	'dashboard'     => array( 'My dashboard', '' ),
	'my-test'       => array( 'My test', '' ),
	'ask'           => array( 'Ask a doubt', '' ),
	'contact'       => array( 'Contact', $p( 'Ask about a course, notes or a mock test. You can also message us on Instagram or Telegram.' ) ),
	'about'         => array(
		'About',
		$h( 'The brand' )
		. $p( 'The Fiscal Lens teaches economics, the economy and policy in simple English. It is for Class 9–12 economics students, JKSSB aspirants and UGC NET aspirants.' )
		. $h( 'The founder' )
		. $p( '[PLACEHOLDER] Add the founder’s name, photo, qualifications and teaching experience here.' )
		. $h( 'Why it started' )
		. $p( '[PLACEHOLDER] Tell the story of The Fiscal Lens in your own words.' ),
	),
	'privacy'       => array(
		'Privacy Policy',
		$draft
		. $h( 'What we collect' )
		. $l( array( '<strong>Contact form:</strong> your name, email address and message.', '<strong>Student account (when it opens):</strong> your name, email address, lesson progress, bookmarks and test results.', '<strong>Purchases (when they open):</strong> your order details. Card and UPI details are handled by the payment company, not by us.' ) )
		. $h( 'Why we collect it' )
		. $p( 'We use it to reply to you, save your learning progress and deliver what you buy. We do not sell your data.' )
		. $h( 'Saved on your own device' )
		. $p( 'Lessons you mark as done are saved in your browser. This stays on your device and is not sent to us.' )
		. $h( 'YouTube videos' )
		. $p( 'Videos load from YouTube. The preview picture comes from YouTube, and pressing play lets YouTube collect data under its own privacy policy.' )
		. $h( 'Students under 18' )
		. $p( '[TO CONFIRM] If you are under 18, please ask a parent or guardian before you create an account or send us your details.' )
		. $h( 'How long we keep it' )
		. $p( '[TO CONFIRM] Decide how long to keep messages, accounts and order records.' )
		. $h( 'Your choices' )
		. $p( 'You can ask us to show, correct or delete your data through the Contact page.' ),
	),
	'terms'         => array(
		'Terms of Use',
		$draft
		. $h( 'Using this website' )
		. $p( 'You may use the lessons, notes and tests for your own study.' )
		. $h( 'Our content' )
		. $p( 'Videos, notes, questions and books belong to The Fiscal Lens unless we say otherwise. Please do not copy, sell or share paid files.' )
		. $h( 'Exam information' )
		. $p( 'We are not connected with JKSSB, UGC or any exam board. Always check dates, syllabus and rules on the official website. We do not promise marks, selection or a job.' )
		. $h( 'Your account' )
		. $p( 'Keep your password private. We may close an account that misuses the website.' )
		. $h( 'Law' )
		. $p( '[TO CONFIRM] Add the city or state whose courts will handle disputes.' ),
	),
	'refund-policy' => array(
		'Refund Policy',
		$draft
		. $p( 'Payments are not open yet. This policy will apply when paid items are available.' )
		. $h( 'Digital items' )
		. $p( '[TO CONFIRM] Decide whether PDFs and ebooks can be refunded, and within how many days.' )
		. $h( 'Wrong or failed payments' )
		. $p( 'If you were charged twice, or paid and did not get your file, contact us with your order details. We will check it and give you the file or return the extra payment.' )
		. $h( 'Printed books' )
		. $p( '[TO CONFIRM] Add your rules for damaged or missing books and delivery.' )
		. $h( 'How long a refund takes' )
		. $p( '[TO CONFIRM] Add the number of working days.' ),
	),
);
