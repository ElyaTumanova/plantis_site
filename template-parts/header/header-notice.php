<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$notice = get_field('notice', 'option');
$show_notice = get_field('show_notice', 'option');

if ($show_notice && $notice):
?>
    <div class="header__notice container">
        <?php echo wp_kses_post($notice); ?>
    </div>
<?php endif; ?>