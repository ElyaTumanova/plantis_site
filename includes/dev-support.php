<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

// FOR DEV

function pretty_print($print, $param_name = 'debug') {
    if ( isset($_GET[$param_name]) ) {
        echo '<pre>';
        print_r($print);
        echo '</pre>';
    }
}

/**
 * Debug-комментарии для хуков каталога WooCommerce.
 *
 * Показывает:
 * <!-- WC HOOK START: hook_name -->
 * <!-- WC HOOK END: hook_name -->
 */
add_action( 'wp', 'custom_wc_catalog_hooks_debug_comments' );

function custom_wc_catalog_hooks_debug_comments() {
	// if ( is_admin() || ! function_exists( 'is_woocommerce' ) ) {
	// 	return;
	// }

	if ( ! is_shop() && ! is_product_taxonomy() && ! is_product_category() && ! is_product_tag() ) {
		return;
	}

	$hooks = array(
		'woocommerce_before_main_content',
		'woocommerce_archive_description',

		'woocommerce_before_shop_loop',
		'woocommerce_before_shop_loop_item',
		'woocommerce_before_shop_loop_item_title',
		'woocommerce_shop_loop_item_title',
		'woocommerce_after_shop_loop_item_title',
		'woocommerce_after_shop_loop_item',
		'woocommerce_after_shop_loop',

		'woocommerce_no_products_found',
		'woocommerce_after_main_content',
		'woocommerce_sidebar',
	);

	foreach ( $hooks as $hook_name ) {
		add_action(
			$hook_name,
			function() use ( $hook_name ) {
				echo "\n<!-- WC HOOK START: " . esc_html( $hook_name ) . " -->\n";
			},
			-9999
		);

		add_action(
			$hook_name,
			function() use ( $hook_name ) {
        // plnt_debug_time( $hook_name );
				echo "\n<!-- WC HOOK END: " . esc_html( $hook_name ) . " -->\n";
			},
			9999
		);
	}

  // for ( $priority = 20; $priority <= 30; $priority++ ) {
  //   add_action(
  //     'woocommerce_before_shop_loop',
  //     function() use ( $priority ) {
  //       plnt_debug_time( "before_shop_loop:{$priority}" );
  //     },
  //     $priority
  //   );
  // }
}

/**
 * Debug-комментарии для хуков карточки товара WooCommerce.
 *
 * Показывает:
 * <!-- WC HOOK START: hook_name -->
 * <!-- WC HOOK END: hook_name -->
 */
add_action( 'wp', 'custom_wc_single_product_hooks_debug_comments' );

function custom_wc_single_product_hooks_debug_comments() {
	if ( ! is_product() ) {
		return;
	}

	$hooks = array(
		'woocommerce_before_main_content',

		'woocommerce_before_single_product',
		'woocommerce_before_single_product_summary',
		'woocommerce_product_thumbnails',
		'woocommerce_single_product_summary',
		'woocommerce_before_add_to_cart_form',
		'woocommerce_before_add_to_cart_button',
		'woocommerce_before_add_to_cart_quantity',
		'woocommerce_after_add_to_cart_quantity',
		'woocommerce_after_add_to_cart_button',
		'woocommerce_after_add_to_cart_form',
		'woocommerce_after_single_product_summary',
		'woocommerce_after_single_product',

		'woocommerce_after_main_content',
		'woocommerce_sidebar',
	);

	foreach ( $hooks as $hook_name ) {
		add_action(
			$hook_name,
			function() use ( $hook_name ) {
				echo "\n<!-- WC HOOK START: " . esc_html( $hook_name ) . " -->\n";
			},
			-9999
		);

		add_action(
			$hook_name,
			function() use ( $hook_name ) {
				echo "\n<!-- WC HOOK END: " . esc_html( $hook_name ) . " -->\n";
			},
			9999
		);
	}
}

/**
 * Debug-комментарии для хуков корзины WooCommerce.
 *
 * Показывает:
 * <!-- WC HOOK START: hook_name -->
 * <!-- WC HOOK END: hook_name -->
 */
add_action( 'wp', 'custom_wc_cart_hooks_debug_comments' );

function custom_wc_cart_hooks_debug_comments() {
	if ( ! is_cart() ) {
		return;
	}

	$hooks = array(
		'woocommerce_before_main_content',

		'woocommerce_before_cart',
		'woocommerce_before_cart_table',
		'woocommerce_before_cart_contents',
		'woocommerce_cart_contents',
		'woocommerce_cart_coupon',
		'woocommerce_after_cart_contents',
		'woocommerce_after_cart_table',

		'woocommerce_cart_collaterals',
		'woocommerce_before_cart_collaterals',
		'woocommerce_cart_totals_before_shipping',
		'woocommerce_cart_totals_after_shipping',
		'woocommerce_before_cart_totals',
		'woocommerce_after_cart_totals',

		'woocommerce_after_cart',
		'woocommerce_after_main_content',

		'woocommerce_sidebar',

    'woocommerce_cart_is_empty',
	);

	foreach ( $hooks as $hook_name ) {
		add_action(
			$hook_name,
			function() use ( $hook_name ) {
				echo "\n<!-- WC HOOK START: " . esc_html( $hook_name ) . " -->\n";
			},
			-9999
		);

		add_action(
			$hook_name,
			function() use ( $hook_name ) {
				echo "\n<!-- WC HOOK END: " . esc_html( $hook_name ) . " -->\n";
			},
			9999
		);
	}
}

//add_action( 'wp_footer', 'plnt_echo_smth' );


function plnt_echo_smth() {
    $isHolidayCourierTariff = plnt_delivery_option('is_holiday_courier_tariff') == '1';
    $isSmallHolidayCart = WC()->cart->subtotal <= 5000;
    $isSmallHolidayTariffOn = $isHolidayCourierTariff && $isSmallHolidayCart;
    echo $isSmallHolidayTariffOn;
}


function echo_hi() {
  if (is_page('gift-card')) {
    echo ('hihi');
  }
}

function plnt_check_page() {
	// global $gorshki_cat_id;
	// if ( term_is_ancestor_of( $gorshki_cat_id, get_queried_object_id(), 'product_cat' ) ) {
	// 	echo 'подкатегория';
	// }
	// else {
	// 	echo 'Это какая-то другая страница.';
	// }
	// echo '<pre>';
	// print_r( get_queried_object_id() );
	// print_r( $gorshki_cat_id );
	// echo '</pre>';
	if ( is_page( 'wishlist' ) ) {
		echo 'Это wishlist!';
	}
	else {
		echo 'Это какая-то другая страница.';
	}

  echo yith_wcwl_count_all_products();
	// if(is_page_template('themes/plantis_site/woocommerce/loop/no-products-found.php')) {
	// 	echo 'Это то что нужно';
	// }
	// else {
	// 	echo 'Это какая-то другая страница.';
	// }
	

}

function plnt_get_cats_data() {
	global $plants_treez_cat_id;
	global $plants_cat_id;
	global $gorshki_cat_id;
	global $ukhod_cat_id;
	global $treez_cat_id;
	global $treez_poliv_cat_id;
	global $lechuza_cat_id;
	global $misc_cat_id;
	global $peresadka_cat_id;

	$term = get_term( $plants_cat_id, 'product_cat');
	$term_name = $term->name; // получаем название конкретной категории товаров (в данном случае)
	//print_r($term_name);

	$terms = get_terms( [
		'taxonomy' => 'product_cat',
		'hide_empty' => false,
	] );

	//print_r($terms);
	$my_terms_array = [];

	// foreach ($terms as $key => $term) {
	// 	//print_r($term);
	// 	//print_r($term->term_id);
	// 	echo ("['name' => '");
	// 	print_r($term->name);
	// 	echo ("','slug' => '");
	// 	print_r($term->slug);
	// 	echo ("'],");
	// 	//echo (';');
	// 	//print_r($term->description);
	// 	//echo (';');
	// 	//echo ('<br>');
	// 	//array_push($my_terms_array, ['name'=>$term->name, 'slug'=>$term->slug]);
	// }

	//print_r($my_terms_array);

	$cats_array = array();

	print_r ($cats_array[0]['name']);
}

//add_action( 'wp_footer', 'plnt_check_page' );

//add_action( 'wp_footer', 'plnt_get_cats_data' );


function plnt_get_prods_data() {

  $args = array(
      'post_type' => 'product',
      'ignore_sticky_posts' => 1,
      'no_found_rows' => 1,
      'posts_per_page' => -1,
      'orderby' => 'rand',
      'tax_query' => array(
                array(
                    'taxonomy' => 'product_cat',
                    'field' => 'slug',
                    'terms' => 'komnatnye-rasteniya'
                )
            )
  );

  $products = new WP_Query( $args );

	$count = 0;
	echo ('<br>');
	echo(count($products->posts));
	echo ('<br>');
  //print_r($products->posts);
		foreach ($products->posts as $key => $term) {
      echo ("['name' => '");
			print_r($term->post_title);
			echo ("', 'slug'=>'");
      echo($term->post_name);
      echo("'],");
 			echo ('<br>');
			// $slug = 'not found';
			// foreach ($cats_array as $key => $cat) {
			// 	if($term->name == $cat['name']) {
			// 		++$count;
			// 		$slug = $cat['slug'];
			// 	}
			// }
			// echo($count.' ');
			// echo ($term->name);
			// echo (';  ');
			// echo ($slug);
			// echo ('<br>');
			
			// $result = wp_update_term( $term->term_id, 'product_cat', [
			// 	'slug' => $slug,
			// ] );

			// // check the result
			// if( is_wp_error( $result ) ){

			// 	echo $result->get_error_message();
			// }
			// else {

			// 	echo 'Term was successfully updated.';
			// }
	}

}

//add_action( 'wp_footer', 'plnt_get_prods_data' );


// Вывод всех зарегистрированных размеров изображений
function show_image_sizes() {
    global $_wp_additional_image_sizes;
    
    echo '<pre>';
    echo 'Стандартные размеры WordPress:' . "\n";
    $default_sizes = get_intermediate_image_sizes();
    
    foreach ($default_sizes as $size) {
        echo "Размер: " . $size . "\n";
        if (in_array($size, array('thumbnail', 'medium', 'medium_large', 'large'))) {
            $width = get_option($size . '_size_w');
            $height = get_option($size . '_size_h');
            $crop = get_option($size . '_size_crop');
            echo "  Ширина: $width\n";
            echo "  Высота: $height\n";
            echo "  Обрезка: " . ($crop ? 'Да' : 'Нет') . "\n";
        } elseif (isset($_wp_additional_image_sizes[$size])) {
            $sizes = $_wp_additional_image_sizes[$size];
            echo "  Ширина: " . $sizes['width'] . "\n";
            echo "  Высота: " . $sizes['height'] . "\n";
            echo "  Обрезка: " . ($sizes['crop'] ? 'Да' : 'Нет') . "\n";
        }
        echo "\n";
    }
    echo '</pre>';
}

// Вызвать функцию - можно добавить в хук, например:
//add_action('wp_head', 'show_image_sizes');
//show_image_sizes();


// add_action('wp_ajax_nopriv_ping', 'ajax_ping');
// add_action('wp_ajax_ping', 'ajax_ping');
// function ajax_ping(){
//   wp_send_json_success('ok'); // без лишней логики
// }


/**
 * 1) Кнопка + JS в футере
 * 2) AJAX-хендлер (и для залогиненных, и для гостей)
 */

/** =========================
 *  UI + JS
 *  ========================= */
//add_action('wp_footer', 'reazy_wc_notices_debug_button', 9999);
function reazy_wc_notices_debug_button() {
	// Можно ограничить только каталогом:
	// if ( ! ( function_exists('is_shop') && (is_shop() || is_product_taxonomy()) ) ) return;

	$nonce = wp_create_nonce('reazy_only_wc_notices');
	$ajax_url = admin_url('admin-ajax.php');
	?>
	<div style="position:fixed;right:20px;bottom:20px;z-index:99999;">
		<button type="button" id="reazy-show-only-notices"
			style="padding:10px 14px;border-radius:8px;border:1px solid #ddd;background:#fff;cursor:pointer;">
			Показать только notices
		</button>
	</div>

	<script>
	(function () {
		const btn = document.getElementById('reazy-show-only-notices');
		if (!btn) return;

		const ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
		const nonce   = <?php echo wp_json_encode($nonce); ?>;

		function getOrCreateWrapper() {
			let w = document.querySelector('.woocommerce-notices-wrapper');
			if (w) return w;

			// Создаём wrapper, если его нет (иначе нечего обновлять)
			const anchor =
				document.querySelector('.woocommerce-products-header') ||
				document.querySelector('.woocommerce-result-count') ||
				document.querySelector('.woocommerce-ordering') ||
				document.querySelector('ul.products') ||
				document.querySelector('.products') ||
				document.querySelector('.woocommerce') ||
				document.querySelector('main') ||
				document.body;

			w = document.createElement('div');
			w.className = 'woocommerce-notices-wrapper';

			if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(w, anchor);
			else document.body.insertBefore(w, document.body.firstChild);

			return w;
		}

		async function postNotices() {
			// как в вашем ajax-search.js: FormData + credentials + X-Requested-With :contentReference[oaicite:1]{index=1}
			const fd = new FormData();
			fd.append('action', 'reazy_only_wc_notices');
			fd.append('nonce', nonce);

			const res = await fetch(ajaxUrl, {
				method: 'POST',
				body: fd,
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			});

			// admin-ajax может вернуть не-JSON (0/HTML). Поэтому читаем безопасно:
			const text = await res.text();
			let data = null;
			try { data = JSON.parse(text); } catch (e) {}

			return { res, data, text };
		}

		btn.addEventListener('click', async function () {
			const wrapper = getOrCreateWrapper();

			try {
				const { res, data, text } = await postNotices();

				// Если не JSON — покажем сырой ответ (для отладки)
				if (!data) {
					console.warn('AJAX returned non-JSON:', res.status, text);
					return;
				}

				if (!res.ok) {
					console.warn('AJAX HTTP error:', res.status, data);
					return;
				}

				if (!data.success) {
					console.warn('AJAX app error:', data);
					return;
				}

				wrapper.innerHTML = (data.data && data.data.html) ? data.data.html : '';
			} catch (err) {
				console.error('AJAX failed:', err);
			}
		});
	})();
	</script>
	<?php
}

/** =========================
 *  AJAX handler
 *  ========================= */
add_action('wp_ajax_reazy_only_wc_notices', 'reazy_only_wc_notices_ajax');
add_action('wp_ajax_nopriv_reazy_only_wc_notices', 'reazy_only_wc_notices_ajax');

function reazy_only_wc_notices_ajax() {
	if (empty($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'reazy_only_wc_notices')) {
		wp_send_json_error(['message' => 'Bad nonce'], 403);
	}

	if (!function_exists('wc_print_notices')) {
		wp_send_json_error(['message' => 'WooCommerce not available'], 500);
	}

  $notices = function_exists('wc_get_notices') ? wc_get_notices() : [];
  if (empty($notices)) {
      wp_send_json_success(['html' => '<div class="woocommerce-error" role="alert">Notices сейчас нет</div>']);
  }

	ob_start();
	wc_print_notices();
	$html = ob_get_clean();

	wp_send_json_success(['html' => $html]);
}



/**
 * Диагностическая выгрузка данных учёта закупок.
 * /wp-admin/?plnt_export_test_accounting=1
 */
add_action('admin_init', function () {

    if (!isset($_GET['plnt_export_test_accounting'])) {
        return;
    }

    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }

    if (!class_exists('PLNT_PA_DB')) {
        wp_die('Плагин Plantis Purchase Accounting недоступен.');
    }

    global $wpdb;

    $data = [
        'generated_at' => wp_date('Y-m-d H:i:s'),
        'plugin_version' => defined('PLNT_PA_VERSION')
            ? PLNT_PA_VERSION
            : null,
        'db_version' => get_option('plnt_pa_db_version'),
        'tables' => [],
        'products' => [],
        'orders' => [],
        'errors' => [],
    ];

    $tables = [
        'suppliers',
        'invoices',
        'invoice_items',
        'ledger',
        'balances',
        'closings',
        'reservations',
        'reservation_movements',
    ];

    $product_ids = [];
    $order_ids = [];

    foreach ($tables as $suffix) {

        $table = PLNT_PA_DB::table($suffix);

        $exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $wpdb->esc_like($table)
            )
        );

        if ($exists !== $table) {
            $data['errors'][] = 'Таблица не найдена: ' . $table;
            continue;
        }

        $rows = $wpdb->get_results(
            "SELECT * FROM `{$table}`",
            ARRAY_A
        );

        if ($wpdb->last_error) {
            $data['errors'][] = [
                'table' => $table,
                'error' => $wpdb->last_error,
            ];

            continue;
        }

        foreach ($rows as &$row) {

            // Не выгружаем произвольные комментарии и ИНН.
            unset($row['comment_text'], $row['inn']);

            if (!empty($row['product_id'])) {
                $product_ids[] = (int) $row['product_id'];
            }

            if (!empty($row['order_id'])) {
                $order_ids[] = (int) $row['order_id'];
            }

            if (
                isset($row['allocation_json']) &&
                $row['allocation_json'] !== ''
            ) {
                $allocation = json_decode(
                    $row['allocation_json'],
                    true
                );

                if (json_last_error() === JSON_ERROR_NONE) {
                    $row['allocation_json'] = $allocation;
                }
            }
        }

        unset($row);

        $data['tables'][$suffix] = [
            'table_name' => $table,
            'count' => count($rows),
            'rows' => $rows,
        ];
    }

    /*
     * Текущие данные товаров WooCommerce.
     */
    $product_ids = array_unique($product_ids);
    sort($product_ids);

    foreach ($product_ids as $product_id) {

        $product = wc_get_product($product_id);

        if (!$product) {
            $data['products'][] = [
                'id' => $product_id,
                'exists' => false,
            ];

            continue;
        }

        $data['products'][] = [
            'id' => $product_id,
            'exists' => true,
            'name' => $product->get_name(),
            'sku' => $product->get_sku(),
            'type' => $product->get_type(),
            'status' => $product->get_status(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'manage_stock' => $product->get_manage_stock(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status' => $product->get_stock_status(),
            'stock_managed_by' => $product->get_stock_managed_by_id(),
        ];
    }

    /*
     * Заказы, связанные с учётными движениями
     * и товарными резервами.
     */
    $order_ids = array_unique($order_ids);
    sort($order_ids);

    $format_date = static function ($date) {
        return $date
            ? $date->date('Y-m-d H:i:s')
            : null;
    };

    foreach ($order_ids as $order_id) {

        $order = wc_get_order($order_id);

        if (!$order) {
            $data['orders'][] = [
                'id' => $order_id,
                'exists' => false,
            ];

            continue;
        }

        $order_data = [
            'id' => $order_id,
            'exists' => true,
            'number' => $order->get_order_number(),
            'status' => $order->get_status(),
            'date_created' => $format_date(
                $order->get_date_created()
            ),
            'date_completed' => $format_date(
                $order->get_date_completed()
            ),
            'date_modified' => $format_date(
                $order->get_date_modified()
            ),
            'total' => $order->get_total(),
            'items' => [],
        ];

        foreach ($order->get_items('line_item') as $item_id => $item) {

            $order_data['items'][] = [
                'item_id' => $item_id,
                'product_id' => $item->get_variation_id()
                    ?: $item->get_product_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total(),
                'reduced_stock' => $item->get_meta(
                    '_reduced_stock'
                ),
                'plnt_pa_reduced_stock' => $item->get_meta(
                    '_plnt_pa_reduced_stock'
                ),
                'plnt_pa_reserve_managed' => $item->get_meta(
                    '_plnt_pa_reserve_managed'
                ),
            ];
        }

        $data['orders'][] = $order_data;
    }

    $data['products_count'] = count($data['products']);
    $data['orders_count'] = count($data['orders']);

    nocache_headers();

    header('Content-Type: application/json; charset=utf-8');
    header(
        'Content-Disposition: attachment; filename="plantis-test-accounting.json"'
    );

    echo wp_json_encode(
        $data,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    exit;
});

/**
 * Диагностическая выгрузка заказов для проверки учёта закупок.
 * /wp-admin/?plnt_export_test_orders=1
 */
add_action('admin_init', function () {

    if (!isset($_GET['plnt_export_test_orders'])) {
        return;
    }

    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }

    if (!function_exists('wc_get_orders')) {
        wp_die('WooCommerce недоступен.');
    }

    $from = new DateTimeImmutable(
        '2026-10-01 00:00:00',
        wp_timezone()
    );

    $to = new DateTimeImmutable(
        '2026-12-31 23:59:59',
        wp_timezone()
    );

    $range = $from->getTimestamp() . '...' . $to->getTimestamp();

    $order_ids = [];

    /*
     * Учитываем не только дату создания,
     * но и даты выполнения и изменения заказа.
     */
    foreach ([
        'date_created',
        'date_completed',
        'date_modified'
    ] as $date_field) {

        $page = 1;

        do {
            $result = wc_get_orders([
                'type'      => 'shop_order',
                'status'    => array_keys(wc_get_order_statuses()),
                'limit'     => 100,
                'page'      => $page,
                'paginate'  => true,
                'return'    => 'ids',
                $date_field => $range,
            ]);

            $order_ids = array_merge(
                $order_ids,
                $result->orders
            );

            $page++;

        } while ($page <= $result->max_num_pages);
    }

    $order_ids = array_unique($order_ids);
    sort($order_ids);

    $data = [
        'generated_at' => wp_date('Y-m-d H:i:s'),
        'period_from'  => '2026-10-01',
        'period_to'    => '2026-12-31',
        'statuses'     => wc_get_order_statuses(),
        'orders'       => [],
        'products'     => [],
    ];

    $format_date = static function ($date) {
        return $date
            ? $date->date('Y-m-d H:i:s')
            : null;
    };

    foreach ($order_ids as $order_id) {

        $order = wc_get_order($order_id);

        if (!$order) {
            continue;
        }

        $order_data = [
            'id'             => $order->get_id(),
            'number'         => $order->get_order_number(),
            'status'         => $order->get_status(),
            'date_created'   => $format_date($order->get_date_created()),
            'date_completed' => $format_date($order->get_date_completed()),
            'date_modified'  => $format_date($order->get_date_modified()),
            'date_paid'      => $format_date($order->get_date_paid()),
            'total'          => $order->get_total(),
            'shipping_total' => $order->get_shipping_total(),
            'delivery_cost'  => $order->get_meta('_plnt_pa_delivery_cost'),
            'refunded_total' => $order->get_total_refunded(),
            'items'          => [],
            'status_history' => [],
        ];

        foreach ($order->get_items('line_item') as $item_id => $item) {

            $product = $item->get_product();

            $product_id = $item->get_variation_id()
                ?: $item->get_product_id();

            $order_data['items'][] = [
                'item_id'       => $item_id,
                'product_id'    => $product_id,
                'name'          => $item->get_name(),
                'sku'           => $product ? $product->get_sku() : null,
                'quantity'      => $item->get_quantity(),
                'subtotal'      => $item->get_subtotal(),
                'total'         => $item->get_total(),
                'reduced_stock' => $item->get_meta('_reduced_stock'),
                'refunded_qty'  => abs(
                    $order->get_qty_refunded_for_item($item_id)
                ),
            ];

            if ($product && !isset($data['products'][$product_id])) {

                $data['products'][$product_id] = [
                    'id'              => $product_id,
                    'name'            => $product->get_name(),
                    'sku'             => $product->get_sku(),
                    'price'           => $product->get_price(),
                    'regular_price'   => $product->get_regular_price(),
                    'manage_stock'    => $product->get_manage_stock(),
                    'stock_quantity'  => $product->get_stock_quantity(),
                    'stock_status'    => $product->get_stock_status(),
                    'stock_managed_by'=> $product->get_stock_managed_by_id(),
                    'categories'      => $product->get_category_ids(),
                    'product_status'  => $product->get_status(),
                ];
            }
        }

        /*
         * История изменения статусов.
         * Остальные примечания заказа не выгружаем.
         */
        $notes = wc_get_order_notes([
            'order_id' => $order_id,
            'type'     => 'internal',
            'orderby'  => 'date_created',
            'order'    => 'ASC',
        ]);

        foreach ($notes as $note) {

            $content = trim(wp_strip_all_tags($note->content));

            if (!preg_match(
                '/^(?:Статус заказа измен[её]н с|Order status changed from)/ui',
                $content
            )) {
                continue;
            }

            $order_data['status_history'][] = [
                'date'    => $format_date($note->date_created),
                'message' => $content,
            ];
        }

        $data['orders'][] = $order_data;
    }

    $data['orders_count'] = count($data['orders']);
    $data['products_count'] = count($data['products']);
    $data['products'] = array_values($data['products']);

    nocache_headers();

    header('Content-Type: application/json; charset=utf-8');
    header(
        'Content-Disposition: attachment; filename="plantis-test-orders.json"'
    );

    echo wp_json_encode(
        $data,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    exit;
});

//wp-admin/admin.php?plnt_ledger=9149
add_action('admin_init', function () {
    if (!isset($_GET['plnt_ledger'])) return;

    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }

    global $wpdb;

    $product_id = absint($_GET['plnt_ledger']);

    if (!$product_id || !($product = wc_get_product($product_id))) {
        wp_die('Товар не найден.');
    }

    $table = $wpdb->prefix . 'plnt_pa_ledger';

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE product_id = %d ORDER BY effective_date ASC, id ASC",
        $product_id
    ), ARRAY_A);

    if ($wpdb->last_error) {
        wp_die(esc_html($wpdb->last_error));
    }

    $quantity = 0;
    $amount = 0;

    foreach ($rows as $row) {
        $quantity += (float) $row['quantity'];
        $amount += (float) $row['amount'];
    }

    ob_start();
    ?>
    <style>
        body { max-width: none !important; }
        .ledger-summary { display: flex; gap: 30px; margin: 20px 0; }
        .ledger-scroll { overflow-x: auto; }
        .ledger-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .ledger-table th, .ledger-table td { padding: 10px 12px; border: 1px solid #dcdcde; text-align: left; white-space: nowrap; }
        .ledger-table th { background: #f0f0f1; }
        .ledger-table tbody tr:nth-child(even) { background: #f6f7f7; }
        .ledger-positive { color: #008a20; }
        .ledger-negative { color: #d63638; }
    </style>

    <h1>Учётные движения товара #<?php echo $product_id; ?></h1>

    <h2>
        <a href="<?php echo esc_url(get_edit_post_link($product_id, 'raw')); ?>" target="_blank" rel="noopener">
            <?php echo esc_html($product->get_name()); ?>
        </a>
    </h2>

    <div class="ledger-summary">
        <div>Записей: <strong><?php echo count($rows); ?></strong></div>
        <div>Учётный остаток: <strong><?php echo esc_html($quantity); ?> шт.</strong></div>
        <div>Учётная стоимость: <strong><?php echo esc_html(number_format($amount, 4, '.', ' ')); ?> ₽</strong></div>
    </div>

    <?php if ($rows): ?>
        <div class="ledger-scroll">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <?php foreach (array_keys($rows[0]) as $column): ?>
                            <th><?php echo esc_html($column); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($row as $key => $value): ?>
                                <?php
                                $class = '';

                                if (in_array($key, ['quantity', 'amount'], true)) {
                                    $class = (float) $value < 0 ? 'ledger-negative' : ((float) $value > 0 ? 'ledger-positive' : '');
                                }
                                ?>
                                <td class="<?php echo esc_attr($class); ?>">
                                    <?php echo esc_html($value === null ? 'NULL' : $value); ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Учётные движения отсутствуют.</p>
    <?php endif; ?>

    <?php
    wp_die(ob_get_clean(), 'Учётные движения товара', ['response' => 200]);
});

///wp-admin/admin.php?plnt_orders_debug=8958
add_action('admin_init', function () {
    if (!isset($_GET['plnt_orders_debug'])) return;

    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }

    global $wpdb;

    $product_id = absint($_GET['plnt_orders_debug']);
    $product = wc_get_product($product_id);

    if (!$product) {
        wp_die('Товар не найден.');
    }

    $ledger = $wpdb->prefix . 'plnt_pa_ledger';

    $baseline = $wpdb->get_var($wpdb->prepare(
        "SELECT MIN(effective_date)
         FROM {$ledger}
         WHERE product_id = %d",
        $product_id
    ));

    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT i.order_id
         FROM {$wpdb->prefix}woocommerce_order_items i
         JOIN {$wpdb->prefix}woocommerce_order_itemmeta m
            ON m.order_item_id = i.order_item_id
         WHERE i.order_item_type = 'line_item'
           AND m.meta_key = '_product_id'
           AND m.meta_value = %s",
        (string) $product_id
    ));

    $booked_items = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT order_item_id
         FROM {$ledger}
         WHERE product_id = %d
           AND movement_type IN ('sale', 'writeoff')
           AND order_item_id IS NOT NULL",
        $product_id
    ));

    $booked_items = array_map('intval', $booked_items);

    $rows = [];
    $completed = 0;
    $written_off = 0;

    $format_date = static function ($date) {
        return $date
            ? wp_date('d.m.Y H:i:s', $date->getTimestamp())
            : '';
    };

    foreach ($ids as $id) {
        $order = wc_get_order($id);

        if (!$order) continue;

        $status = $order->get_status();

        if (!in_array($status, ['completed', 'written-off'], true)) {
            continue;
        }

        $completed_date = $order->get_date_completed();
        $written_off_date = $order->get_meta('_plnt_pa_written_off_at');

        $event_date = $status === 'completed'
            ? ($completed_date
                ? wp_date('Y-m-d H:i:s', $completed_date->getTimestamp())
                : '')
            : (string) $written_off_date;

        foreach ($order->get_items() as $item_id => $item) {
            if ((int) $item->get_product_id() !== $product_id) {
                continue;
            }

            $qty = (float) $item->get_quantity();

            $booked = in_array((int) $item_id, $booked_items, true);

            $included = $baseline
                && $event_date
                && $event_date >= $baseline . ' 00:00:00'
                && !$booked;

            if ($included) {
                if ($status === 'completed') {
                    $completed += $qty;
                } else {
                    $written_off += $qty;
                }
            }

            $rows[] = [
                'order_id'    => $id,
                'item_id'     => $item_id,
                'url'         => $order->get_edit_order_url(),
                'status'      => wc_get_order_status_name($status),
                'created'     => $format_date($order->get_date_created()),
                'completed'   => $format_date($completed_date),
                'written_off' => $written_off_date,
                'event_date'  => $event_date,
                'qty'         => $qty,
                'booked'      => $booked,
                'included'    => $included,
            ];
        }
    }

    usort($rows, static function ($a, $b) {
        if ($a['included'] !== $b['included']) {
            return $b['included'] <=> $a['included'];
        }

        return strcmp($b['event_date'], $a['event_date']);
    });

    $accounting = (float) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(quantity), 0)
         FROM {$ledger}
         WHERE product_id = %d",
        $product_id
    ));

    $actual = round($accounting - $completed - $written_off, 3);

    ob_start();
    ?>

    <style>
        body {
            max-width: none !important;
        }

        .debug-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin: 20px 0;
        }

        .debug-stat {
            background: #f6f7f7;
            border: 1px solid #dcdcde;
            border-radius: 5px;
            padding: 14px 18px;
            min-width: 130px;
        }

        .debug-stat span {
            display: block;
            color: #646970;
            font-size: 12px;
            margin-bottom: 6px;
        }

        .debug-stat strong {
            font-size: 22px;
        }

        .debug-scroll {
            overflow-x: auto;
        }

        .debug-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .debug-table th,
        .debug-table td {
            padding: 10px 12px;
            border: 1px solid #dcdcde;
            text-align: left;
            white-space: nowrap;
        }

        .debug-table th {
            background: #f0f0f1;
        }

        .debug-table tr.debug-included {
            background: #fcdddd;
        }

        .debug-table tr.debug-excluded {
            color: #646970;
        }

        .debug-danger {
            color: #d63638;
        }

        .debug-success {
            color: #008a20;
        }

        .debug-links {
            display: flex;
            gap: 20px;
            margin: 15px 0;
        }
    </style>

    <h1>Диагностика заказов товара #<?php echo $product_id; ?></h1>

    <h2>
        <a href="<?php echo esc_url(get_edit_post_link($product_id, 'raw')); ?>">
            <?php echo esc_html($product->get_name()); ?>
        </a>
    </h2>

    <p>
        Артикул: <strong><?php echo esc_html($product->get_sku()); ?></strong>
    </p>

    <p>
        Граница подготовительного расчёта:
        <strong>
            <?php echo esc_html($baseline ? $baseline . ' 00:00:00' : 'Не установлена'); ?>
        </strong>
    </p>

    <p>
        Часовой пояс: <?php echo esc_html(wp_timezone_string()); ?>
    </p>

    <div class="debug-links">
        <a href="<?php echo esc_url(admin_url('admin.php?plnt_ledger=' . $product_id)); ?>">
            Посмотреть ledger
        </a>

        <a href="<?php echo esc_url(get_edit_post_link($product_id, 'raw')); ?>">
            Карточка товара
        </a>
    </div>

    <div class="debug-summary">

        <div class="debug-stat">
            <span>Учётный остаток</span>
            <strong><?php echo esc_html($accounting); ?></strong>
        </div>

        <div class="debug-stat">
            <span>Выполнено, ещё не учтено</span>
            <strong class="debug-danger">
                <?php echo esc_html($completed); ?>
            </strong>
        </div>

        <div class="debug-stat">
            <span>Списано, ещё не учтено</span>
            <strong class="debug-danger">
                <?php echo esc_html($written_off); ?>
            </strong>
        </div>

        <div class="debug-stat">
            <span>Расчётный фактический остаток</span>
            <strong class="<?php echo $actual < 0 ? 'debug-danger' : 'debug-success'; ?>">
                <?php echo esc_html($actual); ?>
            </strong>
        </div>

        <div class="debug-stat">
            <span>Сохранённый фактический остаток</span>
            <strong>
                <?php echo esc_html(get_post_meta($product_id, '_plnt_pa_actual_qty', true)); ?>
            </strong>
        </div>

        <div class="debug-stat">
            <span>Остаток WooCommerce</span>
            <strong>
                <?php echo esc_html($product->get_stock_quantity()); ?>
            </strong>
        </div>

    </div>

    <p>
        <strong>Формула:</strong>
        <?php echo esc_html("$accounting − $completed − $written_off = $actual"); ?>
    </p>

    <h2>Выполненные и списанные заказы</h2>

    <p>Красным выделены позиции, попадающие в расчёт выбытия по подготовительной границе.</p>

    <p>Всего позиций: <?php echo count($rows); ?></p>

    <div class="debug-scroll">
        <table class="debug-table">
            <thead>
                <tr>
                    <th>Заказ</th>
                    <th>ID позиции</th>
                    <th>Статус</th>
                    <th>Создан</th>
                    <th>Выполнен</th>
                    <th>Списан</th>
                    <th>Кол-во</th>
                    <th>Учтено в ledger</th>
                    <th>Попадает в расчёт</th>
                </tr>
            </thead>
            <tbody>

                <?php foreach ($rows as $row): ?>
                    <tr class="<?php echo $row['included'] ? 'debug-included' : 'debug-excluded'; ?>">

                        <td>
                            <a href="<?php echo esc_url($row['url']); ?>" target="_blank" rel="noopener">
                                #<?php echo esc_html($row['order_id']); ?>
                            </a>
                        </td>

                        <td><?php echo esc_html($row['item_id']); ?></td>
                        <td><?php echo esc_html($row['status']); ?></td>
                        <td><?php echo esc_html($row['created'] ?: '—'); ?></td>
                        <td><?php echo esc_html($row['completed'] ?: '—'); ?></td>
                        <td><?php echo esc_html($row['written_off'] ?: '—'); ?></td>
                        <td><?php echo esc_html($row['qty']); ?></td>
                        <td><?php echo $row['booked'] ? 'Да' : 'Нет'; ?></td>
                        <td>
                            <?php if ($row['included']): ?>
                                <strong class="debug-danger">Да</strong>
                            <?php else: ?>
                                Нет
                            <?php endif; ?>
                        </td>

                    </tr>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="9">Заказы отсутствуют.</td>
                    </tr>
                <?php endif; ?>

            </tbody>
        </table>
    </div>

    <?php

    wp_die(ob_get_clean(), 'Диагностика заказов товара', [
        'response' => 200,
    ]);
});


// add_action('init', function () {
//     if (($_GET['wc-ajax'] ?? '') !== 'update_order_review') return;

//     $GLOBALS['plnt_order_review_start'] = microtime(true);
// }, 0);

// add_action('shutdown', function () {
//     if (empty($GLOBALS['plnt_order_review_start'])) return;

//     global $wpdb;

//     error_log(sprintf(
//         '[update_order_review] %.3f sec | SQL: %d | Memory: %.1f MB',
//         microtime(true) - $GLOBALS['plnt_order_review_start'],
//         $wpdb->num_queries,
//         memory_get_peak_usage(true) / 1048576
//     ));
// }, PHP_INT_MAX);


// add_action('wp_loaded', function () {
//     if (($_GET['wc-ajax'] ?? '') !== 'update_order_review') return;

//     global $wp_filter;
//     $GLOBALS['plnt_ajax_profile'] = array();

//     $hooks = array(
//         'woocommerce_checkout_update_order_review',
//         'woocommerce_before_calculate_totals',
//         'woocommerce_after_calculate_totals',
//         'woocommerce_cart_calculate_fees',
//         'woocommerce_cart_shipping_packages',
//         'woocommerce_package_rates',
//         'woocommerce_available_payment_gateways',
//         'woocommerce_gateway_title',
//         'woocommerce_gateway_description',
//         'woocommerce_update_order_review_fragments',
//         'woocommerce_cart_item_product',
//         'woocommerce_checkout_cart_item_visible',
//         'woocommerce_cart_item_class',
//         'woocommerce_cart_item_name',
//         'woocommerce_cart_item_subtotal',
//         'woocommerce_cart_shipping_method_full_label',
//         'woocommerce_review_order_before_cart_contents',
//         'woocommerce_review_order_after_cart_contents',
//         'woocommerce_review_order_before_shipping',
//         'woocommerce_review_order_after_shipping',
//         'woocommerce_review_order_before_order_total',
//         'woocommerce_review_order_after_order_total',
//     );

//     foreach ($hooks as $hook) {
//         if (empty($wp_filter[$hook]) || !($wp_filter[$hook] instanceof WP_Hook)) continue;

//         foreach ($wp_filter[$hook]->callbacks as $priority => &$callbacks) {
//             foreach ($callbacks as &$entry) {
//                 $original = $entry['function'];
//                 $accepted = (int) $entry['accepted_args'];

//                 if (is_string($original)) {
//                     $label = $original;
//                 } elseif (is_array($original)) {
//                     $class = is_object($original[0]) ? get_class($original[0]) : $original[0];
//                     $label = $class . '::' . $original[1];
//                 } elseif ($original instanceof Closure) {
//                     $reflection = new ReflectionFunction($original);
//                     $file = $reflection->getFileName() ?: 'internal';
//                     $label = 'Closure@' . basename($file) . ':' . $reflection->getStartLine();
//                 } elseif (is_object($original)) {
//                     $label = get_class($original) . '::__invoke';
//                 } else {
//                     $label = 'unknown_callback';
//                 }

//                 $label .= ' [priority ' . $priority . ']';

//                 $entry['function'] = static function (...$args) use ($original, $accepted, $hook, $label) {
//                     global $wpdb;

//                     $started = microtime(true);
//                     $queries_before = $wpdb->num_queries;
//                     $save_queries = defined('SAVEQUERIES') && SAVEQUERIES;
//                     $sql_index = $save_queries ? count($wpdb->queries) : 0;

//                     try {
//                         return call_user_func_array($original, array_slice($args, 0, $accepted));
//                     } finally {
//                         $sql_time = 0.0;

//                         if ($save_queries) {
//                             for ($i = $sql_index, $count = count($wpdb->queries); $i < $count; $i++) {
//                                 $sql_time += (float) ($wpdb->queries[$i][1] ?? 0);
//                             }
//                         }

//                         $key = $hook . ' | ' . $label;

//                         if (!isset($GLOBALS['plnt_ajax_profile'][$key])) {
//                             $GLOBALS['plnt_ajax_profile'][$key] = array(
//                                 'calls' => 0,
//                                 'total' => 0.0,
//                                 'max' => 0.0,
//                                 'queries' => 0,
//                                 'sql' => 0.0,
//                             );
//                         }

//                         $row = &$GLOBALS['plnt_ajax_profile'][$key];
//                         $elapsed = microtime(true) - $started;
//                         $row['calls']++;
//                         $row['total'] += $elapsed;
//                         $row['max'] = max($row['max'], $elapsed);
//                         $row['queries'] += $wpdb->num_queries - $queries_before;
//                         $row['sql'] += $sql_time;
//                     }
//                 };
//             }
//             unset($entry);
//         }
//         unset($callbacks);
//     }

//     add_action('shutdown', function () {
//         $rows = $GLOBALS['plnt_ajax_profile'] ?? array();

//         uasort($rows, static function ($a, $b) {
//             return $b['total'] <=> $a['total'];
//         });

//         foreach ($rows as $label => $row) {
//             error_log(sprintf(
//                 '[AJAX callback] %.4fs total | %.4fs max | calls: %d | SQL: %d | SQL time: %.4fs | %s',
//                 $row['total'],
//                 $row['max'],
//                 $row['calls'],
//                 $row['queries'],
//                 $row['sql'],
//                 $label
//             ));
//         }
//     }, PHP_INT_MAX);
// }, PHP_INT_MAX);
