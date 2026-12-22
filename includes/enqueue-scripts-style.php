<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );

/*  Style Config */
function plnt_get_style_files() {
	return array(
		'swiper',
    'vars',
    'normalize',
    'buttons',
    'utils',
		'general',
    'blocks',
    'parts',
    'image-zoom-popup',
    'search',
    'front',
		// 'main',
		'header',
    'footer',
    'catalog-dropdown',
    'burger-menu',
		// 'menu',
		'card',
		'card-banners',
		'catalog',
    'filters',
    'product',
    'product-row',
		'cart',
		'checkout',
		'pages',
    'services',
		'wishlist',
		'account',
		'popup',
		// 'gift-card',
    'gift-card/gc-vars',
    'gift-card/gc-single-product',
    'gift-card/gc-result-page',
    'gift-card/gc-account-section',
    'gift-card/gc-info-page',
		'test',
		'faq',
		'FlexSlider',
	);
}

/* Script Config */
function plnt_get_script_files() {
	return array(
		array(
			'handle' => 'helpers',
			'file'   => 'helpers',
			'deps'   => array(),
		),
		array(
			'handle' => 'cookie-notice',
			'file'   => 'cookie-notice',
			'deps'   => array(),
		),
    array(
			'handle' => 'swiper',
			'file'   => 'swiper',
			'deps'   => array( 'jquery' ),
			'ver'    => null,
		),
    array(
			'handle' => 'slider-init',
			'file'   => 'slider-init',
			'deps'   => array( 'jquery', 'swiper' ),
		),
    array(
			'handle' => 'image-zoom-popup',
			'file'   => 'image-zoom-popup',
			'deps'   => array( 'jquery'),
		),
		array(
			'handle' => 'catalog-dropdown',
			'file'   => 'catalog-dropdown',
			'deps'   => array(),
		),
		array(
			'handle' => 'cart-helpers',
			'file'   => 'cart-helpers',
			'deps'   => array( 'jquery','helpers' ),
		),
		array(
			'handle' => 'cart-ajax-core',
			'file'   => 'cart-ajax-core',
			'deps'   => array( 'jquery','helpers' ),
		),
    array(
			'handle' => 'yandex-ecommerce',
			'file'   => 'yandex-ecommerce',
			'deps'   => array( 'jquery','cart-ajax-core' ),
		),
    // array(
		// 	'handle' => 'ajax-update-cart',
		// 	'file'   => 'ajax-update-cart',
		// 	'deps'   => array( 'jquery','cart-ajax-core' ),
		// ),
    array(
			'handle' => 'quantity-buttons',
			'file'   => 'quantity-buttons',
			'deps'   => array( 'jquery','cart-ajax-core','yandex-ecommerce' ),
		),
		array(
			'handle' => 'cart-reccomedations',
			'file'   => 'cart-reccomedations',
			'deps'   => array( 'jquery','cart-ajax-core' ),
		),
		array(
			'handle' => 'filter-show-more',
			'file'   => 'filter-show-more',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'catalog-helpers',
			'file'   => 'catalog-helpers',
			'deps'   => array('jquery'),
		),
		array(
			'handle' => 'card-helpers',
			'file'   => 'card-helpers',
			'deps'   => array('jquery'),
		),
		array(
			'handle' => 'ajax-urgent-delivery',
			'file'   => 'ajax-urgent-delivery',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'chekout-fields',
			'file'   => 'chekout-fields',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'ajax-search',
			'file'   => 'ajax-search',
			'deps'   => array(),
		),
		array(
			'handle' => 'buttons',
			'file'   => 'buttons',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'main-cats-sliders',
			'file'   => 'main-cats-sliders',
			'deps'   => array( 'jquery' ),
		),
		// array(
		// 	'handle' => 'header-catalog-menu',
		// 	'file'   => 'header-catalog-menu',
		// 	'deps'   => array( 'jquery' ),
		// ),
		// array(
		// 	'handle' => 'search-popup',
		// 	'file'   => 'search-popup',
		// 	'deps'   => array( 'jquery' ),
		// ),
		array(
			'handle' => 'popup',
			'file'   => 'popup',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'account',
			'file'   => 'account',
			'deps'   => array(),
			'ver'    => null,
		),
		array(
			'handle' => 'catalog-menu',
			'file'   => 'catalog-menu',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'gift-card',
			'file'   => 'gift-card',
			'deps'   => array( 'jquery' ),
		),
		// array(
		// 	'handle' => 'cart-backorder-crossell',
		// 	'file'   => 'cart-backorder-crossell',
		// 	'deps'   => array( 'jquery' ),
		// ),
		array(
			'handle' => 'contact-form-validation',
			'file'   => 'contact-form-validation',
			'deps'   => array( 'jquery' ),
		),
		array(
			'handle' => 'form-validation',
			'file'   => 'form-validation',
			'deps'   => array(),
		),
		array(
			'handle' => 'metrikaGoal',
			'file'   => 'metrikaGoal',
			'deps'   => array( 'jquery' ),
		),
	);
}

/* Script Localize */
function plnt_get_ajax_search_localize_data() {
	return array(
		'url'   => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'search-nonce' ),
	);
}

function plnt_get_account_localize_data() {
	return array(
		'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
		'nonce'         => wp_create_nonce( 'plantis_ajax_login' ),
		'registerNonce' => wp_create_nonce( 'plantis_ajax_register' ),
	);
}

function plnt_get_gift_card_localize_data() {
	$config = plnt_get_giftcard_designs_config();

	return array(
		'gradients'   => $config['gradients'] ?? array(),
		'images'      => $config['images'] ?? array(),
		'backgrounds' => $config['backgrounds'] ?? array(),
		// 'defaults'    => array(
		// 	'gradient' => plnt_get_giftcard_default_gradient(),
		// 	'image'    => plnt_get_giftcard_default_image(),
		// ),
	);
}

function plnt_get_delivery_localize_data() {
 	global $delivery_inMKAD, $delivery_outMKAD;
  global $local_pickup, $delivery_free, $delivery_pochta, $delivery_courier, $delivery_long_dist;

  if (!WC()->cart) return array();

  $isbackorders = plnt_is_backorder();
  $isTreezBackorders = plnt_is_treez_backorder();
  $is_large_delivery = check_if_large_delivery();

	return array(
		'deliveryInMKAD'        => (string) $delivery_inMKAD,
    'deliveryOutMKAD'       => (string) $delivery_outMKAD,

    'localPickupId'         => (string) $local_pickup,
    'deliveryFreeId'        => (string) $delivery_free,
    'deliveryPochtaId'      => (string) $delivery_pochta,
    'deliveryCourierId'     => (string) $delivery_courier,
    'deliveryLongId'        => (string) $delivery_long_dist,

    'deliveryContext' => is_checkout() && !is_wc_endpoint_url() ? plnt_delivery_context() : array(),

    'isBackorder'           => (bool) $isbackorders,
    'isTreezBackorders'     => (bool) $isTreezBackorders,

		'isLargeDelivery' => $is_large_delivery,
	);
}


/* Enqueue helpers */
function plnt_localize_script( $handle, $object_name, $data ) {
	if ( wp_script_is( $handle, 'enqueued' ) ) {
		wp_localize_script( $handle, $object_name, $data );
	}
}

function plnt_scripts() {
	$template_uri  = get_template_directory_uri();
	$template_path = get_template_directory();

	foreach ( plnt_get_script_files() as $script ) {
		$file_rel_path = '/assets/js/' . $script['file'] . '.js';
		$file_path     = $template_path . $file_rel_path;
		$version       = array_key_exists( 'ver', $script )
			? $script['ver']
			: ( file_exists( $file_path ) ? filemtime( $file_path ) : null );

		wp_enqueue_script(
			$script['handle'],
			$template_uri . $file_rel_path,
			$script['deps'] ?? array(),
			$version,
			$script['in_footer'] ?? true
		);
	}

	plnt_localize_script( 'ajax-urgent-delivery', 'PLNT_Delivery_Data', plnt_get_delivery_localize_data() );
	plnt_localize_script( 'ajax-search', 'search_form', plnt_get_ajax_search_localize_data() );
	plnt_localize_script( 'account', 'PLANTIS_LOGIN', plnt_get_account_localize_data() );
	plnt_localize_script( 'gift-card', 'plntGiftCardData', plnt_get_gift_card_localize_data() );

	if ( is_page( 'test-kakoe-ty-rastenie' ) ) {
		$file_rel_path = '/assets/js/test.js';
		$file_path     = $template_path . $file_rel_path;

		wp_enqueue_script(
			'test',
			$template_uri . $file_rel_path,
			array( 'jquery' ),
			file_exists( $file_path ) ? filemtime( $file_path ) : null,
			true
		);

		$plant_types = require get_theme_file_path( 'assets/data/plant-types.php' );
		$inline      = 'const plantTypes = ' . wp_json_encode( $plant_types, JSON_UNESCAPED_UNICODE ) . ';';

		wp_add_inline_script( 'test', $inline, 'before' );

		wp_localize_script(
			'test',
			'vars',
			array(
				'theme_url' => get_template_directory_uri(),
				'site_url'  => get_site_url(),
			)
		);
	}
}

function plnt_vite_asset( $entry ) {
    static $manifest = null;

    $dist_path = get_template_directory() . '/assets/dist/';
    $dist_uri  = get_template_directory_uri() . '/assets/dist/';

    if ( $manifest === null ) {
        $manifest_path = $dist_path . '.vite/manifest.json';

        $manifest = is_readable( $manifest_path )
            ? json_decode( file_get_contents( $manifest_path ), true )
            : array();

        if ( ! is_array( $manifest ) ) {
            $manifest = array();
        }
    }

    $file = $manifest[ $entry ]['file'] ?? '';

    if ( ! $file || ! is_file( $dist_path . $file ) ) {
        return false;
    }

    return $dist_uri . $file;
}

function plnt_styles() {
    wp_enqueue_style( 'plnt-style', get_stylesheet_uri() );

    $bundle = plnt_vite_asset( 'assets/entries/styles.css' );

    if ( $bundle ) {
        wp_enqueue_style(
            'plnt-styles',
            $bundle,
            array( 'plnt-style' ),
            null
        );

        return;
    }

    // Подключение исходных CSS при отсутствии сборки.
    $template_uri  = get_template_directory_uri();
    $template_path = get_template_directory();

    foreach ( plnt_get_style_files() as $style ) {
        $file_rel_path = '/assets/css/' . $style . '.css';
        $file_path     = $template_path . $file_rel_path;
        $handle        = 'plnt-' . str_replace( '/', '-', $style );

        wp_enqueue_style(
            $handle,
            $template_uri . $file_rel_path,
            array(),
            filemtime( $file_path ),
            'all'
        );
    }
}

add_action( 'wp_head', function () {
    $font_url = false;

    if ( plnt_vite_asset( 'assets/entries/styles.css' ) ) {
        $font_url = plnt_vite_asset(
            'assets/fonts/Onest-Variable.woff2'
        );
    }

    if ( ! $font_url ) {
        $font_url = get_template_directory_uri()
            . '/assets/fonts/Onest-Variable.woff2';
    }

    printf(
        '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
        esc_url( $font_url )
    );
}, 1 );

/* Enqueue */
add_action( 'wp_enqueue_scripts', 'plnt_scripts' );
add_action( 'wp_enqueue_scripts', 'plnt_styles' );



/* Other */
function my_enqueue_recaptcha_woo_js() {
    // Передаём site key из PHP, чтобы не хардкодить
    wp_register_script(
        'recaptcha-woocommerce',
        get_template_directory_uri() . '/assets/js/recaptcha-woocommerce.js',
        array(), // grecaptcha уже подключен глобально
        filemtime(get_stylesheet_directory() .'/assets/js/recaptcha-woocommerce.js'),
        true
    );
    wp_localize_script('recaptcha-woocommerce', 'recaptchaWoo', array(
        'siteKey' => '6LezYTQsAAAAAEzapFcvWQ9w9vAP1uCYtNKXKfXy',
        'debug'   => false // <-- ставь false, чтобы выключить логи
    ));
    wp_enqueue_script('recaptcha-woocommerce');
}
//add_action('wp_enqueue_scripts', 'my_enqueue_recaptcha_woo_js');

add_action( 'wp_enqueue_scripts', 'plnt_no_filter_css', 9999 );
 
function plnt_no_filter_css() {
 
	wp_dequeue_style( 'yith-wcwl-user-main' ); //отключаем стили YITH wishlist так как font-awesome на критическом пути
	wp_dequeue_style( 'yith-wcwl-main' ); //отключаем стили YITH wishlist так как font-awesome на критическом пути
	
  wp_dequeue_style( 'classic-theme-styles' ); 
  wp_dequeue_style( 'woocommerce-add-to-cart-form-style' ); 
  wp_dequeue_style( 'woocommerce-product-button-style' ); 
  wp_dequeue_style( 'woocommerce-product-collection-style' ); 
  wp_dequeue_style( 'woocommerce-product-filter-checkbox-list-style' ); 
  wp_dequeue_style( 'woocommerce-product-filter-chips-style' ); 
  wp_dequeue_style( 'woocommerce-product-template-style' ); 
  wp_dequeue_style( 'global-styles' ); 
  wp_dequeue_style('woocommerce-product-filters-style');
  wp_dequeue_style('woocommerce-product-filter-price-slider-style');
  wp_dequeue_style('brands-styles');

  if (
      !is_shop() &&
      !is_product_category() &&
      !is_product_tag() &&
      !is_product_taxonomy()
  ) {
      wp_dequeue_style('berocket_aapf_widget-style');
      wp_deregister_style('berocket_aapf_widget-style');
  }

  if( !is_checkout()) {
    wp_dequeue_style('suggestions');
    wp_dequeue_style('custom-css');
    // wp_dequeue_script('jquery.suggestions.min');
  }

  if (is_product() || is_shop() || is_product_category() || is_product_tag() || is_product_taxonomy()) {
        
        wp_dequeue_style('woocommerce_prettyPhoto_css');
        wp_dequeue_script('photoswipe');
    }

}
add_action( 'init', 'remove_my_style_stylesheet', 99 );

function remove_my_style_stylesheet() {

	wp_deregister_style( 'wc-blocks-style' ); //отключаем стили WC так как font-awesome на критическом пути
	wp_deregister_style( 'wp-block-library' ); 
	wp_deregister_style( 'woocommerce-product-filter-removable-chips-style' ); 
	wp_deregister_style( 'woocommerce-product-gallery-style' ); 
}

add_filter('style_loader_tag', function ($html, $handle, $href, $media) {

    if ($handle === 'contact-form-7') {
        return sprintf(
            '<link rel="stylesheet" id="%1$s-css" href="%2$s" media="print" onload="this.media=\'all\'">',
            esc_attr($handle),
            esc_url($href)
        );
    }

    return $html;

}, 10, 4);


add_action( 'wp_enqueue_scripts', 'plnt_enqueue_product_lightgallery', 20 );

function plnt_enqueue_product_lightgallery() {
	if ( ! is_product() ) {
		return;
	}

	$template_uri  = get_template_directory_uri();
	$template_path = get_template_directory();

	$base = '/assets/libs/lightgallery/';

	wp_enqueue_style(
		'lightgallery',
		$template_uri . $base . 'lightgallery-bundle.min.css',
		array(),
		filemtime( $template_path . $base . 'lightgallery-bundle.min.css' )
	);

	wp_enqueue_style(
		'plnt-product-lightgallery',
		$template_uri . '/assets/css/product-lightgallery.css',
		array( 'lightgallery' ),
		filemtime( $template_path . '/assets/css/product-lightgallery.css' )
	);

	wp_enqueue_script(
		'lightgallery',
		$template_uri . $base . 'lightgallery.min.js',
		array(),
		filemtime( $template_path . $base . 'lightgallery.min.js' ),
		true
	);

	wp_enqueue_script(
		'lightgallery-thumbnail',
		$template_uri . $base . 'lg-thumbnail.min.js',
		array( 'lightgallery' ),
		filemtime( $template_path . $base . 'lg-thumbnail.min.js' ),
		true
	);

	wp_enqueue_script(
		'lightgallery-zoom',
		$template_uri . $base . 'lg-zoom.min.js',
		array( 'lightgallery' ),
		filemtime( $template_path . $base . 'lg-zoom.min.js' ),
		true
	);

	wp_enqueue_script(
		'plnt-product-lightgallery',
		$template_uri . '/assets/js/product-lightgallery.js',
		array(
			'lightgallery',
			'lightgallery-thumbnail',
			'lightgallery-zoom',
		),
		filemtime( $template_path . '/assets/js/product-lightgallery.js' ),
		true
	);
}

// Маска ЧЧ:ММ - ЧЧ:ММ для индивидуального интервала, включая новые строки репитера.
add_action('acf/input/admin_footer', function() {
    ?>
    <script>
    (function () {
        const selector = '.acf-field[data-key="field_delivery_date_custom_interval"] input[type="text"]';
        function format(digits) {
            let out = digits.slice(0, 2);
            if (digits.length > 2) out += ':' + digits.slice(2, 4);
            if (digits.length > 4) out += ' - ' + digits.slice(4, 6);
            if (digits.length > 6) out += ':' + digits.slice(6, 8);
            return out;
        }
        document.addEventListener('focusin', function(e) {
            if (e.target.matches(selector)) e.target.inputMode = 'numeric';
        });
        document.addEventListener('input', function(e) {
            const el = e.target;
            if (!el.matches(selector) || e.isComposing) return;
            const count = el.value.slice(0, el.selectionStart).replace(/\D/g, '').length;
            const digits = el.value.replace(/\D/g, '').slice(0, 8);
            const next = format(digits);
            if (el.value === next) return;
            el.value = next;
            let pos = 0, passed = 0;
            while (pos < next.length && passed < count) {
                if (/\d/.test(next[pos])) passed++;
                pos++;
            }
            el.setSelectionRange(pos, pos);
        });
        document.addEventListener('keydown', function(e) {
            const el = e.target;
            if (!el.matches(selector) || e.key !== 'Backspace' || el.selectionStart !== el.selectionEnd) return;
            const pos = el.selectionStart;
            if (pos && /\D/.test(el.value[pos - 1])) {
                let left = pos - 1;
                while (left > 0 && /\D/.test(el.value[left])) left--;
                el.setSelectionRange(left, pos);
            }
        });
    })();
    </script>
    <?php
});
