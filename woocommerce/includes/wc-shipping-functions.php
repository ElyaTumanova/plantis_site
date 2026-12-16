<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

//СПОСОБЫ ДОСТАВКИ

// Индивидуальные условия доставки по датам.
function plnt_delivery_now() {
    static $now = null;
    if ($now === null) $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));
    return $now;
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

// Выбранная по умолчанию дата — завтра либо ближайшая доступная.
add_action('wp_head', 'plnt_set_initials');
function plnt_set_initials() {
    if (!is_checkout() || is_wc_endpoint_url() || !WC()->cart || !WC()->session) return;
    $method = plnt_delivery_method();
    $date = plnt_delivery_uses_date($method) ? plnt_delivery_default_date($method) : '';
    $conditions = plnt_delivery_conditions($date);
    plnt_delivery_update_session(array('delivery_dates' => $date, 'additional_delivery_interval' => $conditions['intervals'][0] ?? ''), $method);
    WC()->cart->calculate_totals();
}

//for dev

//add_action('woocommerce_review_order_before_shipping','plnt_check');
//add_action('wp_head','plnt_check');

function plnt_check() {
  
    global $local_pickup;
    global $delivery_pochta;
    // echo '<br>';
    $packages = WC()->shipping()->get_packages();
    $chosen_methods = WC()->session->get( 'chosen_shipping_methods' );
    // foreach ( $packages as $package_index => $package ) {
    //   if ( empty( $package['rates'] ) ) {
    //       continue;
    //   }

    //     foreach ( $package['rates'] as $rate_id => $rate ) {
    //         echo '<pre>';
    //         print_r( array(
    //             'package_index' => $package_index,
    //             'rate_id'      => $rate_id,
    //             'method_id'    => $rate->get_method_id(),
    //             'instance_id'  => $rate->get_instance_id(),
    //             'label'        => $rate->get_label(),
    //             'cost'         => $rate->get_cost(),
    //             'taxes'        => $rate->get_taxes(),
    //         ) );
    //         echo '</pre>';
    //     }
    // }
    // print_r( $packages);
    // echo '<br>';
    //echo $delivery_pochta;
    echo $chosen_methods[0];
    echo '<br>';

    // if($local_pickup === $chosen_methods[0]) {
    //     echo 'hi';
    // }
    // $isbackorders = plnt_is_backorder();
    // echo 'isback '.$isbackorders.'  ';
    echo 'isUrgent '.(WC()->session->get('isUrgent' )).'  ';
    
    // echo 'hiAjax '.(WC()->session->get('hiAjax' )).'  ';
    // echo 'hiInit '.(WC()->session->get('hiInit' )).'  ';
    // echo 'isback2 '.(WC()->session->get('isBackorder' )).'  ';
    echo 'deliveryInterval ' . esc_html( WC()->session->get( 'additional_delivery_interval', '' ) ) . '  ';
    echo 'isExpensive '.(WC()->session->get('isExpensive' )).'  ';
    echo '<br>';
    date_default_timezone_set('Europe/Moscow');
    // $hour = date("H");
    // if ( is_checkout() && ($hour<18 || $hour>=20)) {
    //     echo $hour;
    // }
    $today = date("d.m");
    echo $today;

    $delivery_murkup = get_delivery_markup();
    // print_r ($delivery_murkup);

    //echo 'isCourier '.(WC()->session->get('is_courier_deliv_flag' )).'  ';

}


add_action('woocommerce_checkout_update_order_review', 'plnt_refresh_shipping_methods', 10, 1);
function plnt_refresh_shipping_methods($post_data) {
    parse_str($post_data, $fields);
    $method = sanitize_text_field($fields['shipping_method'][0] ?? '');
    plnt_delivery_update_session($fields, $method);
    // WooCommerce пересчитывает доставку и итоги после этого хука.
}

// Перед окончательным расчётом заказа заново определяем условия из отправленной формы.
add_action('woocommerce_checkout_process', function() {
    $fields = wp_unslash($_POST);
    plnt_delivery_update_session($fields, sanitize_text_field($fields['shipping_method'][0] ?? ''));
}, 5);


/* выбираем способ доставки в зависимости от условий*/

add_filter( 'woocommerce_package_rates', 'plnt_shipping_conditions', 25, 2 );
 
function plnt_shipping_conditions( $rates, $package ) {

    //переменные
    global $local_pickup;
        
    global $delivery_inMKAD;
    global $delivery_outMKAD;

    global $delivery_long_dist;
    global $delivery_pochta;

    $conditions = plnt_delivery_current();
    $selected_interval = WC()->session->get('additional_delivery_interval', '');
    $delivery_murkup = get_delivery_markup();
    $delivery_markup_in_mkad = (float) ($delivery_murkup['in_mkad'] ?? 0);
    $delivery_markup_out_mkad = (float) ($delivery_murkup['out_mkad'] ?? 0);

    if (plnt_delivery_has_backorder() || !in_array($selected_interval, $conditions['intervals'], true)) $selected_interval = '';

    foreach ($rates as $rate) {
        $override = plnt_delivery_base_cost_override($rate->get_id());
        if ($override !== null) plnt_delivery_set_rate_cost($rate, $override);
        if ($rate->id !== $delivery_inMKAD && $rate->id !== $delivery_outMKAD) continue;
        $zone_markup = $rate->id === $delivery_inMKAD ? $delivery_markup_in_mkad : $delivery_markup_out_mkad;
        $cost = plnt_delivery_rate_cost($rate->get_cost(), $zone_markup, $delivery_murkup['urg'] ?? 0, $conditions, $selected_interval, $rate->id === $delivery_inMKAD ? 'InMkad' : 'OutMkad');
        plnt_delivery_set_rate_cost($rate, $cost);
        if ($conditions['courier']) {
            $rate->set_taxes(array());
        }
    }

    /*ПОЧТА РОССИИ*/
    
    if (check_if_large_delivery()) {
        unset( $rates[ $delivery_pochta ] );
    }
 
    global $plants_cat_id;
    $plantsQty = 0;
    $notPlantsInCartQty = 0;
    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
        $_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
		    $parentCatId = check_category($_product);
        if ($parentCatId == $plants_cat_id ){
            $plantsQty =  $plantsQty + $cart_item['quantity'];
        } else {
            $notPlantsInCartQty++;
        }
    }

    foreach ($rates as $rate) {
        if ($rate->id == $delivery_pochta){
            plnt_delivery_set_rate_cost($rate, $rate->get_cost() * $plantsQty);
        }
    }      

	return $rates;
}

//убираем способ онлайн-оплаты, если маленькая сумма заказа или далекая доставка или Срочная доставка по тарифу курьерской службы
add_filter( 'woocommerce_available_payment_gateways', 'plnt_disable_payment_small_order' );

function plnt_disable_payment_small_order( $available_gateways ) {
    if (!WC()->session || !WC()->cart || (is_admin() && !wp_doing_ajax()) || is_wc_endpoint_url('order-pay')) {
        return $available_gateways;
    }
    global $delivery_pochta;
    $method = plnt_delivery_method();
    $courier = plnt_delivery_courier_flag($method);
    WC()->session->set('is_courier_deliv_flag', $courier ? '1' : '0');
    if ($courier || $method === $delivery_pochta) unset($available_gateways['tbank']);

    return $available_gateways;
}


//сохраняем в заказ флаг доставки по тарифу курьерской службы

add_action('woocommerce_checkout_create_order', function( $order, $data ) {

    $method = plnt_delivery_method();
    $order->update_meta_data('_is_courier_deliv_flag', plnt_delivery_courier_flag($method) ? '1' : '0');

}, 20, 2);


// Условия доставки входят в ключ кэша тарифов WooCommerce.
add_filter('woocommerce_cart_shipping_packages', function($packages) {
    if (!WC()->session || !WC()->cart) return $packages;
    $signature = md5(wp_json_encode(array(plnt_delivery_base_cost_overrides(),
        plnt_delivery_current(), get_delivery_markup(),
        WC()->session->get('additional_delivery_interval', ''), plnt_delivery_method())));
    foreach ($packages as &$package) $package['plnt_delivery_signature'] = $signature;
    unset($package);
    return $packages;
});
