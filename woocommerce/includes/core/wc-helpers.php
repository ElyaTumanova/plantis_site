<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/*--------------------------------------------------------------
# HELPERS for categories
--------------------------------------------------------------*/

/* Проверяем принадлежность к родительской категории */

  function plnt_is_cat_or_child( $cat_id ) {

    if ( ! is_product_category() || ! $cat_id ) {
        return false;
    }

    $term_id = get_queried_object_id();

    return is_product_category( $cat_id )
      || term_is_ancestor_of( $cat_id, $term_id, 'product_cat' );
  }


/* находим тип каталога */


function plnt_define_catalog_type() {

    global $plants_cat_id;
    global $gorshki_cat_id;
    global $treez_cat_id;
    global $treez_poliv_cat_id;
    global $ukhod_cat_id;
    global $plants_treez_cat_id;
    global $lechuza_cat_id;

    if ( ! is_product_category() ) {
        return false;
    }

    if ( plnt_is_cat_or_child( $plants_cat_id ) ) {
        return 'plants';
    }

    if ( plnt_is_cat_or_child( $treez_cat_id ) ) {
        return 'treez';
    }

    if ( plnt_is_cat_or_child( $treez_poliv_cat_id ) ) {
        return 'treez-poliv';
    }

    if ( plnt_is_cat_or_child( $ukhod_cat_id ) ) {
        return 'ukhod';
    }

    if ( plnt_is_cat_or_child( $plants_treez_cat_id ) ) {
        return 'plants-treez';
    }

    if ( plnt_is_cat_or_child( $lechuza_cat_id ) ) {
        return 'lechuza';
    }

    if ( plnt_is_cat_or_child( $gorshki_cat_id ) ) {
        return 'gorshki';
    }

    return 'misc';
}

function plnt_get_catalog_type() {
    static $catalog_type = null;

    if ( $catalog_type !== null ) {
        return $catalog_type;
    }

    $catalog_type = plnt_define_catalog_type();

    return $catalog_type;
}


// функция, определяет есть ли среди категорий товара "родительские"

function check_category ($product) {
    global $plants_cat_id;
    global $gorshki_cat_id;
    global $treez_cat_id;
    global $treez_poliv_cat_id;
    global $ukhod_cat_id;
    global $peresadka_cat_id;
    global $misc_cat_id;
    global $plants_treez_cat_id;
    global $lechuza_cat_id;
    $idCats = $product->get_category_ids();
      if (in_array($plants_cat_id, $idCats)) {
          return $parentCatId = $plants_cat_id;
      } else if (in_array($treez_cat_id, $idCats) && !$product->get_manage_stock()) {
          return $parentCatId = $treez_cat_id;
      } else if (in_array($treez_poliv_cat_id, $idCats)) {
          return $parentCatId = $treez_poliv_cat_id;
      } else if (in_array($ukhod_cat_id, $idCats)) {
          return $parentCatId = $ukhod_cat_id;
      } else if (in_array($peresadka_cat_id, $idCats)) {
          return $parentCatId = $peresadka_cat_id;
      } else if (in_array($plants_treez_cat_id, $idCats)) {
          return $parentCatId = $plants_treez_cat_id;
      } else if (in_array($lechuza_cat_id, $idCats) && !$product->get_manage_stock()) {
          return $parentCatId = $lechuza_cat_id;
      } else if (in_array($gorshki_cat_id, $idCats)) {
          return $parentCatId = $gorshki_cat_id;
      } else {
          return $parentCatId = $misc_cat_id;
      }
};

function check_is_treez($product) {
    global $treez_cat_id;
    global $treez_poliv_cat_id;
    global $plants_treez_cat_id;

    $idCats = $product->get_category_ids();
    
    //$isTreez = $parentCatId === $treez_cat_id || $parentCatId === $plants_treez_cat_id || $parentCatId === $treez_poliv_cat_id || ($product->get_stock_status() ==='onbackorder' && in_array($treez_cat_id, $idCats));
    $isTreez = ($product->get_stock_quantity() <= 0 && in_array($treez_cat_id, $idCats)) || in_array($plants_treez_cat_id, $idCats) || in_array($treez_poliv_cat_id, $idCats);
    return $isTreez;
}

function check_is_lechuza($product) {
    global $lechuza_cat_id;

    $idCats = $product->get_category_ids();
    
    //$isLechuza = $parentCatId === $lechuza_cat_id || ($product->get_stock_status() ==='onbackorder' && in_array($lechuza_cat_id, $idCats));
    $isLechuza = ($product->get_stock_quantity() <= 0 && in_array($lechuza_cat_id, $idCats)) ;
    return $isLechuza;
}

function plnt_get_parent_cat_id($product = null) {

    static $parent_cat_id = null;

    if ( $parent_cat_id !== null ) {
        return $parent_cat_id;
    }

    if ( ! $product ) {
        global $product;
    }

    $parent_cat_id = $product
        ? check_category( $product )
        : false;

    return $parent_cat_id;
}

function plnt_is_treez_product($product = null) {

    static $is_treez = null;

    if ( $is_treez !== null ) {
        return $is_treez;
    }

    if ( ! $product ) {
        global $product;
    }

    $is_treez = $product
        ? check_is_treez( $product )
        : false;

    return $is_treez;
}

function plnt_is_lechuza_product($product = null) {

    static $is_lechuza = null;

    if ( $is_lechuza !== null ) {
        return $is_lechuza;
    }

    if ( ! $product ) {
        global $product;
    }

    $is_lechuza = $product
        ? check_is_lechuza( $product )
        : false;

    return $is_lechuza;
}
// находит все дочерние категории нижнего уровня
function get_lowest_level_product_categories( $parent_id = 0 ) {
    $lowest_level_cats = [];

    // Получаем все подкатегории заданной родительской категории
    $categories = get_terms( [
        'taxonomy'   => 'product_cat',
        'parent'     => $parent_id,
        'hide_empty' => false,
    ] );

    foreach ( $categories as $category ) {
        // Проверяем, есть ли у категории дочерние
        $child_cats = get_terms( [
            'taxonomy'   => 'product_cat',
            'parent'     => $category->term_id,
            'hide_empty' => false,
        ] );

        if ( empty( $child_cats ) ) {
            // Нет дочерних — значит, это нижний уровень
            $lowest_level_cats[] = $category;
        } else {
            // Рекурсивно ищем в дочерних
            $lowest_level_cats = array_merge(
                $lowest_level_cats,
                get_lowest_level_product_categories( $category->term_id )
            );
        }
    }

    return $lowest_level_cats;
}

/** Вернёт контекст текущего каталога WooCommerce.
 * Определяет: магазин, категория, метка, любая таксономия товаров, поиск и т.п.
 */
function wc_get_catalog_context() {
    $ctx = [
        'type'     => 'other', // shop|product_cat|product_tag|product_tax|search|other
        'taxonomy' => null,    // 'product_cat' / 'product_tag' / 'pa_color' / 'product_brand' и т.д.
        'term'     => null,    // объект WP_Term (если есть)
        'title'    => '',
        'desc'     => '',
        'is_paged' => is_paged(),
    ];

    if ( is_shop() || is_post_type_archive('product') ) {
        $ctx['type']  = 'shop';
        $shop_id = wc_get_page_id('shop');
        if ( $shop_id && $shop_id > 0 ) {
            $ctx['title'] = get_the_title($shop_id);
            $desc = get_post_field('post_excerpt', $shop_id) ?: get_post_field('post_content', $shop_id);
            $ctx['desc']  = $desc ? wp_strip_all_tags( apply_filters('the_content', $desc) ) : '';
        } else {
            $ctx['title'] = post_type_archive_title('', false);
        }
        return $ctx;
    }

    if ( is_search() ) {
        $ctx['type']  = 'search';
        $ctx['title'] = sprintf(__('Search results for “%s”','woocommerce'), get_search_query());
        return $ctx;
    }

    // Любая таксономия товаров (включая product_cat, product_tag, атрибуты pa_*, кастомные таксы)
    if ( is_product_taxonomy() ) {
        $term = get_queried_object(); // WP_Term
        if ( $term instanceof WP_Term ) {
            $ctx['term']     = $term;
            $ctx['taxonomy'] = $term->taxonomy;
            // Подтипы
            if ( is_product_category() )      { $ctx['type'] = 'product_cat'; }
            elseif ( is_product_tag() )       { $ctx['type'] = 'product_tag'; }
            else                              { $ctx['type'] = 'product_tax'; } // например, pa_color, product_brand

            $ctx['title'] = $term->name;
            $ctx['desc']  = wp_strip_all_tags( term_description($term, $term->taxonomy) );
        }
        return $ctx;
    }

    return $ctx; // не магазин и не архив товаров
}

function plnt_get_catalog_context() {

    static $ctx = null;

    if ( $ctx === null ) {
        $ctx = wc_get_catalog_context();
    }

    return $ctx;
}
/*--------------------------------------------------------------
# HELPERS вывод информации о товаре
--------------------------------------------------------------*/

// выводим дату, доступную для заказа
function plnt_set_backorders_date() {
	$backorderdate = date( "d.m", strtotime('next wednesday +2 week') );

	return $backorderdate;
}

// выводим статус товара
function plnt_check_stock_status() {
    global $product;
    global $plants_cat_id;

    $parentCatId = check_category($product);

    // Если не категория растений — вообще ничего не показываем
    if ($parentCatId !== $plants_cat_id) {
        return;
    }

    // 1) Есть товар в наличии
    if ($product->get_stock_status() === 'instock') {
        ?>
        <div class="card__stockstatus card__stockstatus_in icon icon--pre icon--clock">Доставка от 2 часов</div>
        <?php
        return;
    }

    // 2) Разрешён предзаказ и остаток <= 0 — НИЧЕГО не выводим
    if ($product->backorders_allowed() && $product->get_stock_quantity() <= 0) {
        return; // просто выходим из функции
    }

    // 3) Все остальные случаи — "Под заказ"
    ?>
    <div class="card__stockstatus card__stockstatus_out icon icon--pre icon--plane">Под заказ</div>
    <?php
}


/*--------------------------------------------------------------
# HELPERS for SEO & Schema.org
--------------------------------------------------------------*/

function plnt_get_availability_text($product) {
    global $plants_cat_id;
    $parentCatId = check_category ($product);
    if($product->get_manage_stock() && $product->get_stock_status() ==='instock') {
        return 'InStock';
    } 
    if ((!$product->get_manage_stock() && $product->get_stock_status() ==='instock') || 
        $product->get_stock_status() ==='onbackorder') {
        return 'BackOrder';
    }
    if ($product->get_stock_status() ==='outofstock' &&  $parentCatId == $plants_cat_id) {
        return 'PreOrder';
    }
    if ($product->get_stock_status() ==='outofstock' &&  $parentCatId != $plants_cat_id) {
        return 'OutOfStock';
    }
}

function plnt_get_brand_text($idCats) {
    global $treez_cat_id;
    global $treez_poliv_cat_id;
    global $plants_treez_cat_id;
    global $lechuza_cat_id;
    $brand = '';
    if (in_array($treez_cat_id, $idCats) || in_array($treez_poliv_cat_id, $idCats) || in_array($plants_treez_cat_id, $idCats)) {
        $brand = 'Treez';
    } else if (in_array($lechuza_cat_id, $idCats)) {
        $brand = 'Lechuza';
    } else {
        $brand = 'Plantis';
    }
    return $brand;
}


/*--------------------------------------------------------------
# HELPERS for cart & checkout
--------------------------------------------------------------*/
    function plnt_delivery_now() {
        static $now = null;
        if ($now === null) $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));
        return $now;
    }

 //Функция, возвращающая количество определённого товара в корзине
 function plnt_get_product_quantity_in_cart( $product_id ) {
 
	// по умолчанию количество товара равно 0
	$quantity = 0;
	// проходим циклом через все товары в корзине
	foreach ( WC()->cart->get_cart() as $cart_item ) {
		// можно еще проверяет ID вариаций $cart_item[ 'variation_id' ]
		// если данный товар в цикле – наш товар, то записываем его количество в переменную
		if( $product_id == $cart_item[ 'product_id' ] ){
			$quantity = $cart_item[ 'quantity' ];
			break; // и прерываем цикл
		}
	}
 
	return $quantity;
 
}

function plnt_is_cart_context() {
	if ( is_cart() ) {
		return true;
	}

	if ( ! wp_doing_ajax() ) {
		return false;
	}

	$cart_actions = [
		'plnt_cart_update',
		'plnt_get_cart_wish',
    'plnt_get_cart_page_fragments'
	];

	$action = isset( $_REQUEST['action'] )
		? sanitize_key( wp_unslash( $_REQUEST['action'] ) )
		: '';

	return in_array( $action, $cart_actions, true );
}

// Предзаказы не выбирают дату и интервал, в том числе при AJAX-пересчёте.
function plnt_delivery_has_backorder() {
    if (!WC()->cart) return false;
    foreach (WC()->cart->get_cart() as $item) {
        $product = $item['data'];
        if ($product->backorders_allowed()
            && $item['quantity'] > $product->get_stock_quantity()) {
            return true;
        }
    }
    return false;
}


// переписана стандартная функция wc_cart_totals_shipping_method_label, которая лежит в woocommerce/plugins/woocommerce/includes/wc-cart-functions.php, чтобы убрать : из названия метода доставки
function plnt_wc_cart_totals_shipping_method_label( $method ) {
	$label     = $method->get_label();
	$has_cost  = 0 < $method->cost;
	$hide_cost = ! $has_cost && in_array( $method->get_method_id(), array( 'free_shipping', 'local_pickup' ), true );

	if ( $has_cost && ! $hide_cost ) {
		if ( WC()->cart->display_prices_including_tax() ) {
			$label .= wc_price( $method->cost + $method->get_shipping_tax() );
			if ( $method->get_shipping_tax() > 0 && ! wc_prices_include_tax() ) {
				$label .= ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>';
			}
		} else {
			$label .= wc_price( $method->cost );
			if ( $method->get_shipping_tax() > 0 && wc_prices_include_tax() ) {
				$label .= ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
			}
		}
	}

	return apply_filters( 'woocommerce_cart_shipping_method_full_label', $label, $method );
}

function get_delivery_markup() {
  // define markup
	$delivery_murkup = ['in_mkad'=>0, 'out_mkad'=>0, 'urg'=>0, 'exp'=>0 ];

  $min_small_delivery = plnt_delivery_option('min_small_delivery');
  $min_medium_delivery = plnt_delivery_option('min_medium_delivery');


  $large_markup_delivery_in_mkad = plnt_delivery_option('large_markup_delivery_in_mkad');
  $large_markup_delivery_out_mkad = plnt_delivery_option('large_markup_delivery_out_mkad');

  $small_markup_delivery = plnt_delivery_option('small_markup_delivery');
  $medium_markup_delivery = plnt_delivery_option('medium_markup_delivery');

  $urgent_markup_delivery = plnt_delivery_option('urgent_markup_delivery');
  $urgent_markup_delivery_large = plnt_delivery_option('urgent_markup_delivery_large');




  // проверяем крупногабаритную доставку
  if (check_if_large_delivery()) {
    $delivery_murkup['in_mkad'] = $large_markup_delivery_in_mkad;
    $delivery_murkup['out_mkad'] = $large_markup_delivery_out_mkad;
  } 
  // проверяем маленькие суммы заказов
  else {
      if ( WC()->cart->subtotal < $min_small_delivery ) {
        $delivery_murkup['in_mkad'] = $small_markup_delivery;
        $delivery_murkup['out_mkad'] = $small_markup_delivery;
      } else if (WC()->cart->subtotal < $min_medium_delivery) {
        $delivery_murkup['in_mkad'] = $medium_markup_delivery;
        $delivery_murkup['out_mkad'] = $medium_markup_delivery;
      }
  }

  //проверяем срочную доставку 

  if (check_if_large_delivery()) {
    $delivery_murkup['urg'] =  $urgent_markup_delivery_large;
  } else {
    $delivery_murkup['urg'] =  $urgent_markup_delivery;
  }




  // обнуляем СРОЧНУЮ надбавку для предзаказа
  if (plnt_delivery_has_backorder()) {
    $delivery_murkup['urg'] =  0;
    $delivery_murkup['exp'] =  0;
  }

  return $delivery_murkup;
}

/** Стоимость доставки с учётом условий выбранной даты. */
function plnt_delivery_rate_cost($base, $zone_markup, $urgent_markup, $conditions, $interval = '', $zone = 'InMkad') {
    if (!empty($conditions['courier'])) return 0.0;
    $base = $conditions['cost' . $zone] ?? $base;
    if (check_if_large_delivery()) {
        $zone_markup = $conditions['largeMarkup' . $zone] ?? $zone_markup;
    }
    if (!empty($conditions['urgent'])) {
        $urgent_cost = $conditions['urgentCost' . $zone] ?? null;
        if ($urgent_cost !== null) {
            $base = $urgent_cost;
            $extra = 0;
        } else {
            $extra = (float) $urgent_markup;
        }
    } else {
        $extra = in_array($interval, $conditions['intervals'], true)
            ? (float) ($conditions['intervalMarkups'][$interval] ?? 0) : 0;
    }
    return max(0, (float) $base + (float) $zone_markup + $extra);
}

// Только платные фиксированные способы: бесплатные и согласуемые тарифы не переопределяем.
function plnt_delivery_base_cost_methods() {
    static $methods = null;
    if ($methods !== null) return $methods;
    global $local_pickup, $delivery_free, $delivery_courier, $delivery_long_dist;
    $methods = array();
    $zones = WC_Shipping_Zones::get_zones();
    $zone_ids = array_merge(array_keys($zones), array(0));
    foreach ($zone_ids as $id) {
        $zone = new WC_Shipping_Zone($id);
        foreach ($zone->get_shipping_methods(true, 'values') as $method) {
            $key = $method->id . ':' . $method->get_instance_id();
            if ($method->id !== 'flat_rate' || in_array($key, array($local_pickup, $delivery_free, $delivery_courier, $delivery_long_dist), true)) continue;
            $methods[$key] = $method->get_title() . ' — ' . $zone->get_zone_name() . ' (' . $key . ')';
        }
    }
    return $methods;
}

add_filter('acf/load_field/key=field_shipping_cost_method', function($field) {
    if (class_exists('WC_Shipping_Zones')) $field['choices'] = plnt_delivery_base_cost_methods();
    return $field;
});

add_filter('acf/validate_value/key=field_shipping_costs', function($valid, $value, $field, $input) {
    if ($valid !== true || !is_array($value)) return $valid;
    $seen = array();
    foreach ($value as $row) {
        if (!is_array($row)) continue;
        $method = $row['field_shipping_cost_method'] ?? '';
        if (!$method) continue;
        if (isset($seen[$method])) return 'Укажите стоимость каждого способа доставки только один раз.';
        $seen[$method] = true;
    }
    return $valid;
}, 10, 4);

function plnt_delivery_base_cost_overrides() {
    static $overrides = null;
    if ($overrides !== null) return $overrides;
    $overrides = array();
    $methods = plnt_delivery_base_cost_methods();
    foreach ((array) plnt_delivery_option('shipping_costs', array()) as $row) {
        if (!is_array($row)) continue;
        $method = $row['method'] ?? '';
        $cost = $row['cost'] ?? null;
        if (isset($methods[$method]) && is_numeric($cost) && (float)$cost >= 0) $overrides[$method] = (float)$cost;
    }
    return $overrides;
}

function plnt_delivery_base_cost_override($method) {
    return plnt_delivery_base_cost_overrides()[$method] ?? null;
}

function plnt_delivery_set_rate_cost($rate, $cost) {
    $cost = max(0, (float)$cost);
    // Сохраняем налоговую логику тарифа, пересчитывая налоги при изменении цены.
    $old_cost = (float)$rate->get_cost();
    $taxes = $rate->get_taxes();
    if ($cost === 0.0) {
        $rate->set_taxes(array());
    } elseif ($old_cost > 0 && $taxes) {
        $rate->set_taxes(array_map(static function($tax) use ($old_cost, $cost) {
            return (float)$tax * $cost / $old_cost;
        }, $taxes));
    } elseif (wc_tax_enabled() && method_exists($rate, 'get_tax_status') && $rate->get_tax_status() === 'taxable') {
        $rate->set_taxes(WC_Tax::calc_shipping_tax($cost, WC_Tax::get_shipping_tax_rates()));
    }
    $rate->set_cost($cost);
}

function check_if_large_delivery() {
  $cart_weight = WC()->cart->cart_contents_weight;

  $isLargeDelivery = false;

  if ($cart_weight >= 11) {
     $isLargeDelivery = true;
  }

  return $isLargeDelivery;
}

// получаем стоимость способов доставки по ИД
function plnt_get_shiping_costs() {
  static $shipping_costs = null;

  if ( null !== $shipping_costs ) {
    return $shipping_costs;
  }

  $shipping_costs = [];
  $shipping_zones = WC_Shipping_Zones::get_zones();
  $shipping_zones[0] = array();

  if ( $shipping_zones ) {
    foreach ( $shipping_zones as $shipping_zone_id => $shipping_zone ) {
      $shipping_zone = new WC_Shipping_Zone( $shipping_zone_id );
      $shipping_methods = $shipping_zone->get_shipping_methods( true, 'values' );

      if ( $shipping_methods ) {
        foreach ( $shipping_methods as $shipping_method_id => $shipping_method ) {
          $shipping_id = $shipping_method->id . ':' . $shipping_method_id;
          $shipping_costs[ $shipping_id ] = plnt_delivery_base_cost_override($shipping_id) ?? ('free_shipping' === $shipping_method->id ? 0 : ($shipping_method->cost ?? 0));
        }
      }
    }
  }

  return $shipping_costs;
}

function get_backorder_info_snippet($_product, $qty) {
    global $plants_cat_id;
    global $peresadka_cat_id;
    $stock_qty = $_product->get_stock_quantity();
    if (check_category($_product) !== $peresadka_cat_id) {
        if ( check_is_treez($_product) || check_is_lechuza($_product) ) {
            ?><p class="card__stockstatus card__stockstatus_out icon icon--pre icon--plane">Доставка со склада 3 - 7 дней</p>
            <?php
        } else {
            if ( $_product->backorders_allowed() && $qty > $stock_qty ) {
                if (check_category($_product) === $plants_cat_id) {
                ?><p class="card__stockstatus card__stockstatus_out icon icon--pre icon--plane">Доставка после <?php echo plnt_set_backorders_date();?></p>
                <?php } else {
                    ?><p class="card__stockstatus card__stockstatus_out icon icon--pre icon--plane">Доставка со склада 3 - 7 дней</p>
                    <?php
                }
            } else {
                ?><p class="card__stockstatus card__stockstatus_in icon icon--pre icon--clock">Доставка от 2 часов</p>
                <?php
            }
        }
    }
}

/** Проверка: есть ли в корзине хоть один товар НЕ типа gift-card*/
function is_not_gift_card_checkout() {
  $notOnlyGiftCardInCart = false;


  foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
      $product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
      $type = $product->get_type();
      if ($type !== 'gift-card' ){
          $notOnlyGiftCardInCart = true;
          break;
      } 
  }
  return $notOnlyGiftCardInCart;
}

/** Проверка: есть ли в заказе (на странице оплаты) хоть один товар НЕ типа gift-card*/
function is_not_gift_card_order_pay() {
    // На всякий случай убеждаемся, что мы вообще на endpoint'е оплаты
    if ( ! is_wc_endpoint_url( 'order-pay' ) ) {
        return false;
    }

    // ID заказа берём из query var 'order-pay'
    $order_id = absint( get_query_var( 'order-pay' ) );
    if ( ! $order_id ) {
        return false;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return false;
    }

    // Перебираем товары в заказе
    foreach ( $order->get_items( 'line_item' ) as $item ) {
        $product = $item->get_product();

        if ( ! $product ) {
            continue;
        }

        $type = $product->get_type();

        if ( $type !== 'gift-card' ) {
            // Нашёлся хотя бы один товар, который не gift-card
            return true;
        }
    }

    // В заказе только gift-card'ы (или он пустой)
    return false;
}


function plnt_delivery_dates() {
    static $dates = null;
    if ($dates !== null) return $dates;
    $now = plnt_delivery_now();
    $dates = array();
    $start = (int) $now->format('G') >= 18 ? 1 : 0;
    for ($i = $start; $i < $start + 14; $i++) {
        $day = $now->modify('+' . $i . ' days');
        $dates[$day->format('d.m')] = $day->format('Y-m-d');
    }
    return $dates;
}

function plnt_delivery_intervals() {
    return array_keys(plnt_get_delivery_interval_markups());
}

function plnt_delivery_rules() {
    static $rules = null;
    if ($rules !== null) return $rules;
    $rules = array();
    $rows = function_exists('get_field') ? get_field('delivery_date_rules', 'option') : array();
    foreach ((array) $rows as $row) {
        if (!is_array($row)) continue;
        $date = (string) ($row['date'] ?? '');
        if (preg_match('/^\d{8}$/D', $date)) {
            $date = substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2);
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) continue;
        $rules[$date] = $row;
    }
    return $rules;
}

// Одна дата может иметь только один набор индивидуальных настроек.
add_filter('acf/validate_value/key=field_delivery_date_rules', function($valid, $value, $field, $input) {
    if ($valid !== true || !is_array($value)) return $valid;
    $seen = array();
    foreach ($value as $row) {
        if (!is_array($row)) continue;
        $date = str_replace('-', '', (string) ($row['field_delivery_date_date'] ?? $row['date'] ?? ''));
        if (!preg_match('/^\d{8}$/D', $date)) continue;
        if (empty($row['field_delivery_date_disable_delivery']) && in_array('custom', (array)($row['field_delivery_date_intervals'] ?? array()), true)) {
            $custom = plnt_normalize_custom_delivery_interval($row['field_delivery_date_custom_interval'] ?? '');
            if ($custom === '') return 'Укажите корректный индивидуальный интервал: ЧЧ:ММ - ЧЧ:ММ, начало раньше окончания.';
            if (in_array($custom, plnt_delivery_intervals(), true)) return 'Индивидуальный интервал совпадает со стандартным. Выберите стандартный интервал.';
        }
        if (isset($seen[$date])) return 'Настройки для одной даты можно добавить только один раз.';
        $seen[$date] = true;
    }
    return $valid;
}, 10, 4);




function plnt_delivery_conditions($date) {
    $now = plnt_delivery_now();
    $full_date = plnt_delivery_dates()[$date] ?? '';
    $date_settings = plnt_delivery_rules()[$full_date] ?? array();
    $urgent_date = (int) $now->format('G') >= 20 ? $now->modify('+1 day') : $now;
    $urgent = $full_date !== '' && $full_date === $urgent_date->format('Y-m-d');
    $subtotal = WC()->cart ? (float) WC()->cart->subtotal : 0;
    $tariff = $date_settings['tariff'] ?? 'standard';
    $threshold = (float) ($date_settings['courier_order_threshold'] ?? 0);
    $courier = $tariff === 'courier' && (!$threshold || $subtotal < $threshold)
        && (empty($date_settings['courier_urgent_only']) || $urgent);
    $intervals = plnt_delivery_intervals();
    $markups = plnt_get_delivery_interval_markups();
    foreach ($intervals as $interval) {
        $slug = str_replace(array(':', ' - '), array('', '_'), $interval);
        $value = $date_settings['interval_markup_' . $slug] ?? '';
        if ($value !== '' && $value !== false) {
            $markups[$interval] = (float) $value;
        }
    }
    $selected_intervals = (array) ($date_settings['intervals'] ?? []);
    $custom_key = array_search('custom', $selected_intervals, true);

    if ($custom_key !== false) {
        $custom_interval = plnt_normalize_custom_delivery_interval($date_settings['custom_interval'] ?? '');

        if ($custom_interval !== '') {
            $selected_intervals[$custom_key] = $custom_interval;
            $markups[$custom_interval] = (float) ($date_settings['custom_interval_markup'] ?? 0);
        } else {
            unset($selected_intervals[$custom_key]);
            $selected_intervals = array_values($selected_intervals);
        }
    }

    if ($selected_intervals) {
        $intervals = $selected_intervals;
    }

    $delivery_blocked = !empty($date_settings['disable_delivery'])
        || (
            $full_date !== ''
            && $full_date === $now->format('Y-m-d')
            && (
                !empty($date_settings['disable_urgent_delivery'])
                || (!empty($date_settings['disable_urgent_large_delivery']) && WC()->cart && check_if_large_delivery())
            )
        );
    return array(
        'urgent' => $urgent, 'courier' => $courier, 'tariff' => $tariff,
        'courierThreshold' => $threshold,
        'intervals' => $intervals, 'intervalMarkups' => $markups,
        'deliveryBlocked' => $delivery_blocked,
        'pickupBlocked' => !empty($date_settings['disable_pickup']),
        'costInMkad' => ($date_settings['cost_in_mkad'] ?? '') !== ''
            ? (float) $date_settings['cost_in_mkad']
            : null,
        'costOutMkad' => ($date_settings['cost_out_mkad'] ?? '') !== ''
            ? (float) $date_settings['cost_out_mkad']
            : null,
        'urgentCostInMkad' => ($date_settings['urgent_cost_in_mkad'] ?? '') !== ''
            ? (float) $date_settings['urgent_cost_in_mkad']
            : null,
        'urgentCostOutMkad' => ($date_settings['urgent_cost_out_mkad'] ?? '') !== ''
            ? (float) $date_settings['urgent_cost_out_mkad']
            : null,
        'largeMarkupInMkad' => ($date_settings['large_markup_in_mkad'] ?? '') !== ''
            ? (float) $date_settings['large_markup_in_mkad']
            : null,
        'largeMarkupOutMkad' => ($date_settings['large_markup_out_mkad'] ?? '') !== ''
            ? (float) $date_settings['large_markup_out_mkad']
            : null,
    );
}

// Все возможные интервалы текущего горизонта дат для первоначальной разметки.
function plnt_delivery_interval_options() {
    $options = plnt_delivery_intervals();
    foreach (plnt_delivery_dates() as $date => $full_date) {
        $options = array_merge($options, plnt_delivery_conditions($date)['intervals']);
    }
    $options = array_values(array_unique($options));
    return array_combine($options, $options);
}


// Для интерфейса нужны только итоговые цены без надбавки за интервал,
// доступность даты, интервалы и их надбавки. Внутренние параметры остаются в PHP.
function plnt_delivery_display_conditions($date, $base, $markups) {
    global $delivery_inMKAD, $delivery_outMKAD;
    $conditions = plnt_delivery_conditions($date);
    return array(
        'urgent' => $conditions['urgent'],
        'courier' => $conditions['courier'],
        'deliveryBlocked' => $conditions['deliveryBlocked'],
        'pickupBlocked' => $conditions['pickupBlocked'],
        'intervals' => $conditions['intervals'],
        'intervalMarkups' => $conditions['intervalMarkups'],
        'priceInMkad' => plnt_delivery_rate_cost(
            $base[$delivery_inMKAD] ?? 0, $markups['in_mkad'], $markups['urg'], $conditions, '', 'InMkad'
        ),
        'priceOutMkad' => plnt_delivery_rate_cost(
            $base[$delivery_outMKAD] ?? 0, $markups['out_mkad'], $markups['urg'], $conditions, '', 'OutMkad'
        ),
    );
}

// Общие условия передаются один раз. В календаре остаются только отличия.
function plnt_delivery_data() {
    $data = array('defaults' => (object) array(), 'dates' => (object) array());
    if (!WC()->cart || !WC()->cart->needs_shipping()) return $data;

    $base = plnt_get_shiping_costs();
    $markups = get_delivery_markup();
    $defaults = plnt_delivery_display_conditions('', $base, $markups);
    $dates = array();

    foreach (plnt_delivery_dates() as $day => $full_date) {
        $conditions = plnt_delivery_display_conditions($day, $base, $markups);
        $overrides = array();
        foreach ($conditions as $key => $value) {
            if ($key === 'intervalMarkups') {
                // Передаём только новые или изменённые надбавки, включая явный ноль.
                $interval_overrides = array();
                foreach ($value as $interval => $markup) {
                    if (!array_key_exists($interval, $defaults[$key]) || $markup !== $defaults[$key][$interval]) {
                        $interval_overrides[$interval] = $markup;
                    }
                }
                if ($interval_overrides) $overrides[$key] = $interval_overrides;
            } elseif ($value !== $defaults[$key]) {
                $overrides[$key] = $value;
            }
        }
        if ($overrides) $dates[$day] = $overrides;
    }

    return array('defaults' => $defaults, 'dates' => (object) $dates);
}

// Контекст передаётся только при загрузке страницы через PLNT_Delivery_Data.
function plnt_delivery_context() {
    return array_merge(plnt_delivery_data(), array(
        'hasBackorder' => plnt_delivery_has_backorder(),
        'today' => plnt_delivery_now()->format('d.m'),
        'tomorrow' => plnt_delivery_now()->modify('+1 day')->format('d.m'),
    ));
}

function plnt_delivery_method() {
    $chosen = WC()->session ? (array) WC()->session->get('chosen_shipping_methods', array()) : array();
    return $chosen[0] ?? '';
}

function plnt_delivery_uses_date($method) {
    global $delivery_pochta;
    return WC()->cart && WC()->cart->needs_shipping() && $method !== $delivery_pochta
        && !plnt_delivery_has_backorder();
}

function plnt_delivery_date_allowed($date, $method) {
    global $local_pickup;
    if (!isset(plnt_delivery_dates()[$date])) return false;
    $conditions = plnt_delivery_conditions($date);
    return $method === $local_pickup ? !$conditions['pickupBlocked'] : !$conditions['deliveryBlocked'];
}

function plnt_delivery_default_date($method) {
    $tomorrow = plnt_delivery_now()->modify('+1 day')->format('d.m');
    if (plnt_delivery_date_allowed($tomorrow, $method)) return $tomorrow;
    foreach (plnt_delivery_dates() as $date => $full_date) {
        if (plnt_delivery_date_allowed($date, $method)) return $date;
    }
    return '';
}

function plnt_delivery_uses_interval($date, $method) {
    global $local_pickup;
    return $date !== '' && plnt_delivery_uses_date($method) && $method !== $local_pickup
        && !plnt_delivery_conditions($date)['urgent'];
}

function plnt_delivery_update_session($fields, $method = '') {
    if (!WC()->session || !WC()->cart) return;
    if (!$method) $method = plnt_delivery_method();
    $date = sanitize_text_field($fields['delivery_dates'] ?? '');
    $interval = sanitize_text_field($fields['additional_delivery_interval'] ?? '');
    if (!plnt_delivery_uses_date($method) || !plnt_delivery_date_allowed($date, $method)) $date = '';
    $conditions = plnt_delivery_conditions($date);
    if (!plnt_delivery_uses_interval($date, $method) || !in_array($interval, $conditions['intervals'], true)) $interval = '';
    WC()->session->set('plnt_delivery_date', $date);
    WC()->session->set('isUrgent', $conditions['urgent'] ? '1' : '0');
    WC()->session->set('isExpensive', '0');
    WC()->session->set('additional_delivery_interval', $interval);
    global $delivery_inMKAD, $delivery_outMKAD, $delivery_long_dist, $delivery_courier;
    $courier = $method && in_array($method, array($delivery_long_dist, $delivery_courier), true)
        || (in_array($method, array($delivery_inMKAD, $delivery_outMKAD), true) && $conditions['courier']);
    WC()->session->set('is_courier_deliv_flag', $courier ? '1' : '0');
    foreach (WC()->cart->get_shipping_packages() as $key => $package) {
        WC()->session->__unset('shipping_for_package_' . $key);
    }
}

// В стоимости, способах оплаты и уведомлениях используем одно и то же условие.
function plnt_delivery_current() {
    $date = WC()->session ? WC()->session->get('plnt_delivery_date', '') : '';
    $method = plnt_delivery_method();
    if (!plnt_delivery_uses_date($method) || !plnt_delivery_date_allowed($date, $method)) $date = '';
    return plnt_delivery_conditions($date);
}

function plnt_delivery_courier_flag($method) {
    global $delivery_inMKAD, $delivery_outMKAD, $delivery_long_dist, $delivery_courier;
    return ($method && in_array($method, array($delivery_long_dist, $delivery_courier), true))
        || (in_array($method, array($delivery_inMKAD, $delivery_outMKAD), true) && plnt_delivery_current()['courier']);
}