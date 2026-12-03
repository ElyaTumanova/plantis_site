<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! function_exists( 'ast_theme_support' ) ) :
	add_action( 'after_setup_theme', 'ast_theme_support' );
	function ast_theme_support() {
		add_theme_support( 'html5', array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
		) );
		add_theme_support( 'menus' );
		// Let WordPress manage the document title
		add_theme_support( 'title-tag' );
		// Add post thumbnail support: http://codex.wordpress.org/Post_Thumbnails
		add_theme_support( 'post-thumbnails' );
		// RSS thingy
		add_theme_support( 'automatic-feed-links' );
		// Woocommerce support
		add_theme_support( 'woocommerce' );
		//add_theme_support( 'wc-product-gallery-zoom' ); // отключаем зум для фото товара
		// add_theme_support( 'wc-product-gallery-lightbox' );
		// add_theme_support( 'wc-product-gallery-slider' ); работает на базе FlexSlider
		// Add foundation.css as editor style https://codex.wordpress.org/Editor_Style
		add_editor_style( 'assets/stylesheets/editor.css' );
	}
endif;

// Разрешаем загрузку svg
add_filter( 'upload_mimes', 'svg_upload_allow' );

# Добавляет SVG в список разрешенных для загрузки файлов.
function svg_upload_allow( $mimes ) {
	$mimes['svg']  = 'image/svg+xml';

	return $mimes;
}

add_filter( 'wp_check_filetype_and_ext', 'fix_svg_mime_type', 10, 5 );

# Исправление MIME типа для SVG файлов.
function fix_svg_mime_type( $data, $file, $filename, $mimes, $real_mime = '' ){

	// WP 5.1 +
	if( version_compare( $GLOBALS['wp_version'], '5.1.0', '>=' ) ){
		$dosvg = in_array( $real_mime, [ 'image/svg', 'image/svg+xml' ] );
	}
	else {
		$dosvg = ( '.svg' === strtolower( substr( $filename, -4 ) ) );
	}

	// mime тип был обнулен, поправим его
	// а также проверим право пользователя
	if( $dosvg ){

		// разрешим
		if( current_user_can('manage_options') ){

			$data['ext']  = 'svg';
			$data['type'] = 'image/svg+xml';
		}
		// запретим
		else {
			$data['ext']  = false;
			$data['type'] = false;
		}

	}

	return $data;
}

add_filter( 'wp_prepare_attachment_for_js', 'show_svg_in_media_library' );

# Формирует данные для отображения SVG как изображения в медиабиблиотеке.
function show_svg_in_media_library( $response ) {

	if ( $response['mime'] === 'image/svg+xml' ) {

		// С выводом названия файла
		$response['image'] = [
			'src' => $response['url'],
		];
	}

	return $response;
}

// отключаем srcset

//add_filter( 'wp_calculate_image_srcset_meta', '__return_null' );

function disable_srcset_except_homepage($sources, $size_array, $image_src, $image_meta, $attachment_id) {
    // Оставляем srcset только на главной странице
    if (is_front_page() || is_home()) {
        return $sources;
    }
    
    // На всех остальных страницах отключаем
    return false;
}
add_filter('wp_calculate_image_srcset', 'disable_srcset_except_homepage', 10, 5);


//add_filter('max_srcset_image_width', 'change_max_srcset_image_width', 10, 2);
function change_max_srcset_image_width($max_width, $size_array) {
    return 2048; // Новый максимум
}

//убираем ненужны размеры изображений
// add_filter( 'intermediate_image_sizes', function( $sizes ) {
//     error_log( 'Фильтр сработал, удаляем размеры: ' . implode(', ', array_keys($sizes)) );
//     unset( $sizes['1536x1536'] ); // с WP 5.3+
//     unset( $sizes['2048x2048'] ); // с WP 5.3+
//     error_log( 'Фильтр сработал, остались размеры: ' . implode(', ', array_keys($sizes)) );
//     return $sizes;
// });


// убираем дубли URL для категорий товаров
add_action( 'template_redirect', 'check_301redirect_tax_url', 9 );
function check_301redirect_tax_url(){

	// not taxonomy
	if( ! ( is_category() || is_tag() || is_tax() ) )
		return;

	$qo = get_queried_object();

	$term_url = get_term_link( $qo );
	$parsed_url = parse_url( $_SERVER['REQUEST_URI'] );

	if( strpos( $parsed_url['path'], wp_make_link_relative( $term_url ) ) === false ){
		$redirect_to = isset( $parsed_url['query'] ) ? "$term_url?{$parsed_url['query']}" : $term_url;
		wp_redirect( $redirect_to, 301 );
		exit;
	}
}


// регистрируем гет парамтер для теста какое ты растение и поиска
add_filter('query_vars', function ($vars) {
    $vars[] = 'gen';
    $vars[] = 'plant';
    $vars[] = 'search';
    return $vars;
});


add_action('template_redirect', function(){
    if (is_search() && (get_query_var('post_type') === 'product' || isset($_GET['post_type']) && $_GET['post_type'] === 'product')) {
        $url = add_query_arg([
            'search' => get_search_query(),
            // 'paged' => max(1, (int) get_query_var('paged')),
        ], home_url('/search-results/')); // слаг вашей страницы
        wp_safe_redirect($url, 302);
        exit;
    }
});

//Убирает добаление лишних тегов в CF7
add_filter( 'wpcf7_autop_or_not', '__return_false' );

/**
 * Срок действия сессии
 */

add_filter( 'auth_cookie_expiration', function( $expiration, $user_id, $remember ) {
    if ( $remember ) {
        return 2 * DAY_IN_SECONDS;
    }

    return $expiration;
}, 10, 3 );

/**
 * Timing debug
 */

global $plnt_timing_debug;

$plnt_timing_debug = [
    'last'  => null,
    'items' => [],
];

function plnt_debug_time($label) {
    global $plnt_timing_debug;

    $now = microtime(true);

    if ($plnt_timing_debug['last'] !== null) {
        $ms = ($now - $plnt_timing_debug['last']) * 1000;

        $plnt_timing_debug['items'][] = [
            'label' => $label,
            'time'  => $ms,
        ];

        printf(
            "\n<!-- Timing: %s: %.2fms -->\n",
            esc_html($label),
            $ms
        );
    }

    $plnt_timing_debug['last'] = $now;
}

function plnt_debug_time_output() {
    global $plnt_timing_debug;

    if (empty($plnt_timing_debug['items'])) {
        return;
    }

    echo "\n<!-- TIMING SUMMARY\n";

    foreach ($plnt_timing_debug['items'] as $item) {
        printf(
            "%-40s %.2fms\n",
            $item['label'],
            $item['time']
        );
    }

    echo "-->\n";
}

// скрываем увеодмление об активации плагина BeRocket
add_action( 'admin_head', static function () {
	?>
	<style>
		.notice.berocket_admin_notice_1[data-notice*="WooCommerce AJAX Products Filter"] {
			display: none !important;
		}
	</style>
	<?php
} );