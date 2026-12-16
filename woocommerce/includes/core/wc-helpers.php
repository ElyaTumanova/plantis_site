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

/**
 * Проверка: есть ли в корзине хоть один товар НЕ типа gift-card
 */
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

/**
 * Проверка: есть ли в заказе (на странице оплаты) хоть один товар НЕ типа gift-card
 */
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



