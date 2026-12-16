<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

//СПОСОБЫ ДОСТАВКИ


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
