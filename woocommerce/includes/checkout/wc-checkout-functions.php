<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/*--------------------------------------------------------------
Contents
# Backorders
# Checkout page adjustments
# Delivery date & Interval fields
# Notifications
# Treez & Lechuza notifications
# Checkout form fields
# Dont call me radio buttons
# INN field
# Billing adress field
# T Bank
# Payment method
# Thankyou page & email
--------------------------------------------------------------*/

/*--------------------------------------------------------------
# Backorders
--------------------------------------------------------------*/

    // проверка наличия товара Backorders в корзине

    function plnt_is_backorder() {
        $qty = 0; // обязательно сначала ставим 0
        $isbackorders = false;
        
        if( is_checkout( ) && ! is_wc_endpoint_url()) {
            foreach ( WC()->cart->get_cart() as $cart_item ) {
                $_product = $cart_item['data'];
                $_product_id = $_product->get_id();
                $qty = $cart_item[ 'quantity' ];
                $stock_qty = $_product->get_stock_quantity();
                
                if ( $_product->backorders_allowed() && $qty > $stock_qty ) {
                    $isbackorders = true;
                }	
            }
        }      
        
        return $isbackorders;
    }

    //отключаем способ оплаты для Backorders
    add_filter( 'woocommerce_available_payment_gateways', 'plnt_disable_payment_backorders' );

    function plnt_disable_payment_backorders( $available_gateways ) {
        if (is_admin()) {
            return $available_gateways;
        } else {
            $isbackorders = plnt_is_backorder();
            if( $isbackorders) {
                unset( $available_gateways['tbank'] ); //to do change to tbank
                unset( $available_gateways['cop'] ); 
            }
            return $available_gateways;
        }
    }

    // меняем название и описание способа оплаты для Backorders
    add_filter( 'woocommerce_gateway_title', 'change_payment_gateway_title_backorders', 100, 2 );

    function change_payment_gateway_title_backorders( $title, $payment_id ){
        $targeted_payment_id = 'cod'; // Задайте идентификатор вашего способа оплаты
        // Только на странице оформления заказа для определённого идентификатора способа оплаты
        if( is_checkout( ) && ! is_wc_endpoint_url() && $payment_id === $targeted_payment_id ) {
            $isbackorders = plnt_is_backorder();
            if( $isbackorders) {
                return __("Оплата после подтверждения заказа менеджером", "woocommerce" );
            }
        }
        return $title;
    }

    add_filter( 'woocommerce_gateway_description', 'change_payment_gateway_description_backorders', 100, 2 );

    function change_payment_gateway_description_backorders( $description, $payment_id ){
        $targeted_payment_id = 'cod'; // Задайте идентификатор вашего способа оплаты
        // Только на странице оформления заказа для определённого идентификатора способа оплаты
        if( is_checkout( ) && ! is_wc_endpoint_url() && $payment_id === $targeted_payment_id ) {
            $isbackorders = plnt_is_backorder();
            if( $isbackorders) {
                return __("Наш менеджер свяжется с Вами для подтверждения заказа и направит ссылку для оплаты картой.", "woocommerce" );
            }
        }
        return $description;
    }


/*--------------------------------------------------------------
# Delivery date & Interval fields
--------------------------------------------------------------*/

    // // добавляем новые поля для нтервала и даты доставки

    add_action( 'woocommerce_checkout_order_review', 'plnt_add_delivery_interval_field', 20 );

    function plnt_add_delivery_interval_field() {
       if (! WC()->cart->needs_shipping()) {
        return;
      }
      
        // выводим поле функцией woocommerce_form_field()
        woocommerce_form_field( 
            'additional_delivery_interval', 
            array(
                'type'          => 'radio', // text, textarea, select, radio, checkbox, password
                'required'	=> false, // по сути только добавляет значок "*" и всё
                'class'         => array( 'additional_delivery_interval' ), // массив классов поля
                'label'         => 'Интервал',
                'label_class'   => '', // класс лейбла
                'options' => plnt_delivery_interval_options(),
            ),
        );
        echo "</div>";
    }

    function plnt_is_same_day_delivery_blocked() {
        global $local_pickup, $delivery_pochta;
        $method = plnt_delivery_method();
        return WC()->cart && WC()->cart->needs_shipping() && $method !== $local_pickup && $method !== $delivery_pochta
            && plnt_delivery_conditions(plnt_delivery_now()->format('d.m'))['deliveryBlocked'];
    }

    // Проверяем дату и интервал на сервере, после объединения стандартных ошибок.
    add_action('woocommerce_after_checkout_validation', 'plnt_validate_urgent_delivery_date', 10000, 2);
    function plnt_validate_urgent_delivery_date($data, $errors) {
        $method = sanitize_text_field($data['shipping_method'][0] ?? plnt_delivery_method());
        if (!plnt_delivery_uses_date($method)) return;
        $date = sanitize_text_field(wp_unslash($_POST['delivery_dates'] ?? ''));
        if (!plnt_delivery_date_allowed($date, $method)) {
            $errors->add('plnt_delivery_date', 'Выберите доступную дату доставки или самовывоза.');
            return;
        }
        if (plnt_delivery_uses_interval($date, $method)) {
            $interval = sanitize_text_field(wp_unslash($_POST['additional_delivery_interval'] ?? ''));
            if (!in_array($interval, plnt_delivery_conditions($date)['intervals'], true)) {
                $errors->add('plnt_delivery_interval', 'Выберите доступный интервал доставки.');
            }
        }
        if (plnt_delivery_courier_flag($method) && ($data['payment_method'] ?? '') === 'tbank') {
            $errors->add('plnt_delivery_payment', 'Для доставки по тарифу курьерской службы выберите другой способ оплаты.');
        }
    }

    add_action( 'woocommerce_checkout_order_review', 'plnt_add_delivery_dates', 15 );

    function plnt_add_delivery_dates() {
      if (! WC()->cart->needs_shipping()) {
        return;
      }

        $days = plnt_delivery_dates();
        echo '<div class="delivery_wrap">';
        echo '<h3 class="delivery_wrap__title">Дата доставки (самовывоза)</h3>';
        echo '<div class="delivery_slider-wrap">';
        
        // выводим поле функцией woocommerce_form_field()
        woocommerce_form_field( 
            'delivery_dates', 
            array(
                'type'          => 'radio', // text, textarea, select, radio, checkbox, password
                'required'	=> false, // по сути только добавляет значок "*" и всё
                'class'         => array( 'delivery_dates', 'swiper' ), // массив классов поля
                'label'         => 'Дата доставки (самовывоза)',
                'label_class'   => array( 'delivery_dates_label', 'swiper-slide' ), // класс лейбла
                'options' => array_combine(array_keys($days), array_keys($days)),
            ),
        );
        echo '<div class="swiper-button-prev"></div>';
        echo '<div class="swiper-button-next"></div>';
        echo '</div>';
    }

    add_filter( 'woocommerce_form_field' , 'elex_remove_checkout_optional_text', 10, 4 );
    function elex_remove_checkout_optional_text( $field, $key, $args, $value ) {
        if( is_checkout() && ! is_wc_endpoint_url() ) {
            $optional = '&nbsp;<span class="optional">(' . esc_html__( 'optional', 'woocommerce' ) . ')</span>';
            $field = str_replace( $optional, '', $field );
        }
        return $field;
    } 

    // // сохряняем новое поле в заказе


    add_action( 'woocommerce_checkout_update_order_meta', 'plnt_save_delivery_fields', 25 );
    
    function plnt_save_delivery_fields($order_id) {
        $method = plnt_delivery_method();
        $date = WC()->session->get('plnt_delivery_date', '');
        $interval = WC()->session->get('additional_delivery_interval', '');
        if (plnt_delivery_uses_date($method) && $date !== '') {
            update_post_meta($order_id, 'delivery_dates', $date);
        } else {
            delete_post_meta($order_id, 'delivery_dates');
        }
        if (plnt_delivery_uses_interval($date, $method) && $interval !== '') {
            update_post_meta($order_id, 'additional_delivery_interval', $interval);
        } else {
            delete_post_meta($order_id, 'additional_delivery_interval');
        }

    }

    // // добавляем поле дата доставки в админку

    add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_editable_delivery_field_value', 25 );
    
    function plnt_print_editable_delivery_field_value( $order ){
    
        $method = get_post_meta( $order->get_id(), 'delivery_dates', true );
    
        echo '<div class="address">
            <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
                <strong>Дата доставки (самовывоза)</strong>
                ' . ( $method ? $method : 'Не указан.' ) . '
            </p>
        </div>
        <div class="edit_address">';
        woocommerce_wp_text_input( array(
            'id' => 'delivery_dates',
            'label' => 'Дата доставки (самовывоза)',
            'wrapper_class' => 'form-field-wide',
        ) );
        echo '</div>';
    }

    // // добавляем поле интервал доставки в админку
    add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_editable_delivery_interval_field_value', 25 );
    
    function plnt_delivery_admin_interval_options() {
        $options = plnt_delivery_intervals();
        foreach (plnt_delivery_rules() as $row) {
            if (!in_array('custom', (array)($row['intervals'] ?? array()), true)) continue;
            $value = plnt_normalize_custom_delivery_interval($row['custom_interval'] ?? '');
            if ($value !== '') $options[] = $value;
        }
        $options = array_values(array_unique($options));
        return array_combine($options, $options);
    }

    function plnt_print_editable_delivery_interval_field_value( $order ){
    
        $method = get_post_meta( $order->get_id(), 'additional_delivery_interval', true );
    
        echo '<div class="address">
            <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
                <strong>Интервал доставки</strong>
                ' . ( $method ? $method : 'Не указан.' ) . '
            </p>
        </div>
        <div class="edit_address">';
        woocommerce_wp_select( array(
            'id' => 'additional_delivery_interval',
            'label' => 'Интервал доставки',
            'wrapper_class' => 'form-field-wide',
            'value' => $method,
            'options' => array('' => '— Не выбран —') + plnt_delivery_admin_interval_options() + ($method ? array($method => $method) : array()),
        ) );
        echo '</div>';
    }
    
    // и сохраняем поля доставки в заказе после редактирования
    add_action( 'woocommerce_process_shop_order_meta', 'plnt_save_delivery_field_value' );
    
    function plnt_save_delivery_field_value( $order_id ){
        update_post_meta( $order_id, 'delivery_dates', wc_clean( $_POST[ 'delivery_dates' ] ) );
        update_post_meta( $order_id, 'additional_delivery_interval', wc_clean( $_POST[ 'additional_delivery_interval' ] ) );
    }


    // // добавляем новые поля в письма

    add_filter( 'woocommerce_get_order_item_totals', 'plnt_delivery_fields_in_email', 25, 2 );
    
    function plnt_delivery_fields_in_email( $rows, $order ) {
    
        // удалите это условие, если хотите добавить значение поля и на страницу "Заказ принят"
        // if( is_order_received_page() ) {
        // 	return $rows;
        // }

        global $delivery_pochta;

        foreach ($order->get_shipping_methods() as $shipping_item) {
            if ($shipping_item->get_method_id() === 'flat_rate'
                && $shipping_item->get_instance_id() === 4) {
                return $rows;
            }
        }
            
        $rows[ 'delivery_dates' ] = array(
            'label' => 'Дата доставки (самовывоза)',
            'value' => get_post_meta( $order->get_id(), 'delivery_dates', true )
        );

        $rows[ 'additional_delivery_interval' ] = array(
            'label' => 'Интервал доставки',
            'value' => get_post_meta( $order->get_id(), 'additional_delivery_interval', true )
        );
    
        return $rows;
    
    }

    // // добавляем в админку флаг доставка по тарифу курьерской службы
     add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_courier_deliv_flag_field_value', 25 );
    
    function plnt_print_courier_deliv_flag_field_value( $order ){
    
        $method = get_post_meta( $order->get_id(), '_is_courier_deliv_flag', true ) == '1';
    
        echo '<div class="address">
            <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
                <strong>Доставка по тарифу курьерской службы</strong>
                ' . ( $method ? 'Да' : 'Нет' ) . '
            </p>
        </div>';
    }

/*--------------------------------------------------------------
# Notifications
--------------------------------------------------------------*/
    // // до бесплатной доставки осталось
    add_action( 'woocommerce_checkout_order_review', 'my_delivery_small_oder_info', 40 );

    function my_delivery_small_oder_info () {
        global $delivery_inMKAD, $delivery_outMKAD;
        $method = plnt_delivery_method();
        if (!in_array($method, array($delivery_inMKAD, $delivery_outMKAD), true) || check_if_large_delivery() || plnt_delivery_courier_flag($method)) return;
        $threshold = (float) plnt_delivery_option('min_small_delivery');
        $subtotal = (float) WC()->cart->subtotal;
        if ($threshold > $subtotal && (float) plnt_delivery_option('small_markup_delivery') > (float) plnt_delivery_option('medium_markup_delivery')) {
            echo '<div class="checkout__free-delivery-text">Добавьте товаров на <span>' . esc_html($threshold - $subtotal) . '</span> рублей, чтобы стоимость доставки уменьшилась!</div>';
        }
    }

    // сообщение о крупногабартной доставке (с машинкой)

    add_action('plnt_large_delivery_notice', 'plnt_large_delivery_notice');

    function plnt_large_delivery_notice() {
      if (check_if_large_delivery()) {
        ?>
          <div class=large_delivery_notice>
          <?php echo plnt_icon('car');?>
          <p>Для заказа предусмотрена крупногабаритная доставка!</p></div>
        <?php
      }
    }
    
    //комментарий к выбранному способу доставки

    add_action( 'woocommerce_checkout_order_review', 'delivery_info', 14 );
   
    // Тексты комментариев передаются один раз при загрузке оформления заказа.
    function plnt_delivery_comment_templates() {
        return array(
            'urgent-courier' => '<div class="checkout__text checkout__text_urgent" data-comment-key="urgent-courier">Срочная доставка осуществляется по тарифам курьерской службы. Наш менеджер свяжется с Вами для расчета стоимости доставки.</div>',
            'urgent' => '<div class="checkout__text checkout__text_urgent" data-comment-key="urgent">Срочную доставку можно оформить до 18:00. После оформления заказа мы свяжемся с вами для его подтверждения. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки и самовывоза.</a></div>',
            'late' => '<div class="checkout__text checkout__text_normal-late" data-comment-key="late">При оформлении после 20:00 доставки на следующий день стоимость рассчитывается по тарифу срочной доставки. После оформления заказа мы свяжемся с вами в рабочее время для его подтверждения.</div>',
            'date-courier' => '<div class="checkout__text checkout__text_holiday" data-comment-key="date-courier">В выбранную дату доставка осуществляется по тарифу курьерской службы. Мы свяжемся с Вами после оформления заказа и произведем расчет стоимости доставки. Также можно выбрать самовывоз, если он доступен.</div>',
            'normal' => '<div class="checkout__text checkout__text_normal" data-comment-key="normal">После оформления заказа мы свяжемся с вами в рабочее время с 10:00 до 20:00 для его подтверждения. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки и самовывоза.</a></div>',
            'small-order' => '<div class="checkout__text checkout__text_small-order" data-comment-key="small-order">При заказе на сумму менее <span style="font: inherit" data-comment-value="threshold"></span> рублей стоимость доставки увеличена. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки.</a></div>',
            'long-distance' => '<div class="checkout__text checkout__text_long-dist" data-comment-key="long-distance">Доставка на расстояние свыше 5км от МКАД осуществляется по тарифам курьерской службы. Мы свяжемся с Вами после оформления заказа в рабочее время с 10:00 до 20:00 и рассчитаем стоимость доставки. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки и самовывоза.</a></div>',
            'post' => '<div class="checkout__text checkout__text_long-dist" data-comment-key="post">Стоимость упаковки и доставки до отделения почты — <span style="font: inherit" data-comment-value="postalCost"></span> рублей за каждое растение. Получатель также оплачивает услугу пересылки. Рассчитать стоимость и срок доставки вы можете на <a href="https://www.pochta.ru/shipment?type=PARCEL">сайте</a> "Почты России". Оплатить заказ можно будет после его оформления. Мы свяжемся с Вами после оформления заказа в рабочее время с 10:00 до 20:00. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки и самовывоза.</a></div>',
            'pickup' => '<div class="checkout__text checkout__text_local-pickup" data-comment-key="pickup">После оформления заказа мы свяжемся с вами в рабочее время с 10:00 до 20:00 для его подтверждения. <a href="https://plantis-shop.ru/delivery/">Подробнее об условиях доставки и самовывоза.</a></div>',
            'courier' => '<div class="checkout__text checkout__text_holiday" data-comment-key="courier">В связи с высокой загрузкой курьеров в праздничные дни заказы доставляются по тарифу курьерской службы. Мы свяжемся с Вами после оформления заказа и произведем расчет стоимости доставки. Также, вы можете самостоятельно бесплатно забрать заказ в нашем магазине, оформив самовывоз.</div>',
        );
    }

    function plnt_delivery_comment_state($initial = false) {
        global $delivery_inMKAD, $delivery_outMKAD, $delivery_long_dist, $delivery_pochta, $local_pickup, $delivery_courier;

        $state = array(
            'enabled' => WC()->cart && is_not_gift_card_checkout(),
            'hour' => (int) plnt_delivery_now()->format('G'),
            'threshold' => 0,
            'keys' => array(),
        );
        if (!$state['enabled']) return $state;

        $method = plnt_delivery_method();
        $subtotal = (float) WC()->cart->subtotal;
        $min_small = (float) plnt_delivery_option('min_small_delivery');
        $min_medium = (float) plnt_delivery_option('min_medium_delivery');

        // Порог нужен и при выборе другой даты до ответа сервера.
        if (!check_if_large_delivery()) {
            if ($subtotal < $min_small && (float) plnt_delivery_option('small_markup_delivery') > 0) {
                $state['threshold'] = $min_small;
            } elseif ($subtotal >= $min_small && $subtotal < $min_medium && (float) plnt_delivery_option('medium_markup_delivery') > 0) {
                $state['threshold'] = $min_medium;
            }
        }

        // Стоимость почтовой доставки не нужна при каждом пересчёте.
        if ($initial || $method === $delivery_pochta) {
            $costs = plnt_get_shiping_costs();
            $state['postalCost'] = (string) ($costs[$delivery_pochta] ?? '');
        }

        $keys = array();
        if ($method && in_array($method, array($delivery_inMKAD, $delivery_outMKAD), true)) {
            $conditions = plnt_delivery_current();
            if ($conditions['urgent']) {
                if ($conditions['courier']) $keys[] = 'urgent-courier';
                if ($state['hour'] < 18) $keys[] = 'urgent';
                if ($state['hour'] >= 20) $keys[] = 'late';
            } else {
                if ($conditions['courier']) $keys[] = 'date-courier';
                $keys[] = $state['hour'] < 20 ? 'normal' : 'late';
            }
            if (!$conditions['courier'] && $state['threshold'] > 0) $keys[] = 'small-order';
        } elseif ($method && $method === $delivery_long_dist) {
            $keys[] = 'long-distance';
        } elseif ($method && $method === $delivery_pochta) {
            $keys[] = 'post';
        } elseif ($method && $method === $local_pickup) {
            $keys[] = 'pickup';
        } elseif ($method && $method === $delivery_courier) {
            $keys[] = 'courier';
        }
        $state['keys'] = $keys;
        return $state;
    }

    function plnt_delivery_comment_state_markup($state) {
        return '<template id="plnt-delivery-comment-state" data-state="' . esc_attr(wp_json_encode($state)) . '"></template>';
    }

    function delivery_info() {
        $state = plnt_delivery_comment_state(true);
        $templates = plnt_delivery_comment_templates();

        echo '<div class="checkout__comment"' . (empty($state['keys']) ? ' hidden style="display: none"' : '') . '>';
        foreach ($state['keys'] as $key) {
            echo strtr($templates[$key], array(
                'data-comment-value="threshold"></span>' => 'data-comment-value="threshold">' . esc_html($state['threshold']) . '</span>',
                'data-comment-value="postalCost"></span>' => 'data-comment-value="postalCost">' . esc_html($state['postalCost'] ?? '') . '</span>',
            ));
        }
        echo '</div>';
        echo '<template id="plnt-delivery-comment-templates">' . implode('', $templates) . '</template>';
        echo plnt_delivery_comment_state_markup($state);
    }

    // AJAX обновляет только состояние, а не видимый блок комментария.
    add_action('woocommerce_update_order_review_fragments', 'update_order_review_notifications_fragments', 20, 1);
    function update_order_review_notifications_fragments($fragments) {
        $fragments['#plnt-delivery-comment-state'] = plnt_delivery_comment_state_markup(plnt_delivery_comment_state());
        return $fragments;
    }

    /* Уведомление об ошибке в оформлении заказа */
    add_action( 'woocommerce_after_checkout_validation', 'checkout_validation_unique_error', 9999, 2 );
    function checkout_validation_unique_error( $data, $errors ){
        // Check for any validation errors
        if( ! empty( $errors->get_error_codes() ) ) {

            // Remove all validation errors
            foreach( $errors->get_error_codes() as $code ) {
                $errors->remove( $code );
            }

            // Add a unique custom one
            $errors->add( 'validation', 'Упс! Не все обязательные поля были заполнены' );
        }
    }

    //уведомление для доставки Почтой России
    add_action( 'woocommerce_checkout_process', 'delivery_pochta_error_notification');

    function delivery_pochta_error_notification() {
        global $delivery_pochta;
        global $plants_cat_id;
        $notOnlyPlantsInCart = false;
        $chosen_methods = WC()->session->get( 'chosen_shipping_methods' );

        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
            $_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
            $parentCatId = check_category($_product);
            if ($parentCatId !== $plants_cat_id ){
                $notOnlyPlantsInCart = true;
                break;
            } 
        }

        if( ( is_cart() || is_checkout() ) && $notOnlyPlantsInCart && $delivery_pochta == $chosen_methods[0]) {
            wc_print_notice(
                sprintf( 'Почтой России мы доставляем только комнатные растения.'  ,
                    // wc_price( $min_treez_delivery ),
                    // wc_price( WC()->cart->total )
                ), 'error'
            );
        }

        if( $notOnlyPlantsInCart && $delivery_pochta == $chosen_methods[0]) {
            wc_add_notice( 
                sprintf( 
                    'Почтой России мы доставляем только комнатные растения.',
                    // wc_price( $min_treez_delivery ),
                    // wc_price( WC()->cart->subtotal )
                ),
                'error'
            );
        }
    }

    add_action( 'woocommerce_checkout_order_review', 'delivery_pochta_info', 11 ); //встраиваем в таблицу, использовать теги таблицы

    function delivery_pochta_info() {
        global $delivery_pochta;
        global $plants_cat_id;
        $notOnlyPlantsInCart = false;
        $chosen_methods = WC()->session->get( 'chosen_shipping_methods' );

        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
            $_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
            $parentCatId = check_category($_product);
            if ($parentCatId !== $plants_cat_id ){
                $notOnlyPlantsInCart = true;
                break;
            } 
        }

        if( $notOnlyPlantsInCart && $delivery_pochta == $chosen_methods[0]) {
            echo '<div class="checkout__text checkout__text_pochta checkout__text_alarm">
            Почтой России мы доставляем только комнатные растения.</div>';
        }
    }

/*--------------------------------------------------------------
# Treez & Lechuza notifications
--------------------------------------------------------------*/

/*минимальная сумма заказа для кашпо Treez & Lechuza*/
    //add_action( 'woocommerce_checkout_process', 'min_amount_for_category_treez' );
    //add_action( 'woocommerce_checkout_process', 'min_amount_for_category_lechuza' );

    function min_amount_for_category_treez(){
        $min_treez_delivery = plnt_delivery_option('min_treez_delivery');
        $qty = 0; // обязательно сначала ставим 0
        $cat_amount = 0;
        $products_min = false;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
          $_product = $cart_item['data'];
          $isTreez = check_is_treez($_product);
          if ( $isTreez) {
              $products_min = true;
              $qty = $cart_item[ 'quantity' ];
              $price = $cart_item['data']->get_price();
              $cat_amount = $cat_amount + $price*$qty;
          }	
        }
    
        if( ( is_cart() || is_checkout() ) && $cat_amount < $min_treez_delivery && $products_min) {
            wc_print_notice(
                sprintf( 'Минимальная сумма заказа для кашпо и искусственных растений Treez %s (без учета стоимости других товаров).'  ,
                    wc_price( $min_treez_delivery ),
                    wc_price( WC()->cart->total )
                ), 'error'
            );
        } 

        if ( $cat_amount < $min_treez_delivery && $products_min) {

            wc_add_notice( 
                sprintf( 
                    'Минимальная сумма заказа для кашпо и искусственных растений Treez %s (без учета стоимости других товаров).',
                    wc_price( $min_treez_delivery ),
                    wc_price( WC()->cart->subtotal )
                ),
                'error'
            );

        }
    }

    function min_amount_for_category_lechuza(){
        $min_lechuza_delivery = plnt_delivery_option('min_lechuza_delivery');
        $qty = 0; // обязательно сначала ставим 0
        $cat_amount = 0;
        $products_min = false;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
          $_product = $cart_item['data'];
          $isLechuza = check_is_lechuza($_product);
          if ( $isLechuza) {
              $products_min = true;
              $qty = $cart_item[ 'quantity' ];
              $price = $cart_item['data']->get_price();
              $cat_amount = $cat_amount + $price*$qty;
          }	
        }
    
        if( ( is_cart() || is_checkout() ) && $cat_amount < $min_lechuza_delivery && $products_min) {
            wc_print_notice(
                sprintf( 'Минимальная сумма заказа для кашпо Lechuza %s (без учета стоимости других товаров).'  ,
                    wc_price( $min_lechuza_delivery ),
                    wc_price( WC()->cart->total )
                ), 'error'
            );
        } 

        if ( $cat_amount < $min_lechuza_delivery && $products_min) {

            wc_add_notice( 
                sprintf( 
                    'Минимальная сумма заказа для кашпо Lechuza %s (без учета стоимости других товаров).',
                    wc_price( $min_lechuza_delivery ),
                    wc_price( WC()->cart->subtotal )
                ),
                'error'
            );

        }
    }

//уведомление о минимальной сумме заказа для Treez & Lechuza
    //add_action( 'woocommerce_checkout_order_review', 'min_amount_for_treez_info', 40 );
    add_action( 'woocommerce_checkout_order_review', 'min_amount_for_treez_info', 11 ); //встраиваем в таблицу, использовать теги таблицы
    add_action( 'woocommerce_checkout_order_review', 'min_amount_for_lechuza_info', 11 ); //встраиваем в таблицу, использовать теги таблицы

    function min_amount_for_treez_info(){
        $min_treez_delivery = plnt_delivery_option('min_treez_delivery');
        $qty = 0; // обязательно сначала ставим 0
        $cat_amount = 0;
        $products_min = false;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            $_product = $cart_item['data'];
            $isTreez = check_is_treez($_product);
            if ( $isTreez) {
                $products_min = true;
                $qty = $cart_item[ 'quantity' ];
                $price = $cart_item['data']->get_price();
                $cat_amount = $cat_amount + $price*$qty;
            }	
        }
        if( $products_min) {
            echo '<div class="checkout__text checkout__text_treez checkout__text_alarm">
            Доставка кашпо и искусственных растений Treez осуществляется со склада в течение 3-7 дней. 
            <br>Оплатить заказ с кашпо и искусственными растениями Treez можно будет после подтверждения их наличия. 
            Наш менеджер свяжется с Вами после оформления заказа.</div>';
        }   
    }

    function min_amount_for_lechuza_info(){
        $min_lechuza_delivery = plnt_delivery_option('min_lechuza_delivery');
        $qty = 0; // обязательно сначала ставим 0
        $cat_amount = 0;
        $products_min = false;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
          $_product = $cart_item['data'];
          $isLechuza = check_is_lechuza($_product);
          if ( $isLechuza) {
              $products_min = true;
              $qty = $cart_item[ 'quantity' ];
              $price = $cart_item['data']->get_price();
              $cat_amount = $cat_amount + $price*$qty;
          }	
        }

        if( $products_min) {
            echo '<div class="checkout__text checkout__text_treez checkout__text_alarm">
            Доставка кашпо Lechuza осуществляется со склада в течение 3-7 дней. 
            <br> Оплатить заказ с кашпо Lechuza можно будет после подтверждения их наличия. 
            Наш менеджер свяжется с Вами после оформления заказа.</div>';
        }   
    }

//отключаем способ оплаты для Treez & Lechuza
    add_filter( 'woocommerce_available_payment_gateways', 'plnt_disable_payment_treez' );
    add_filter( 'woocommerce_available_payment_gateways', 'plnt_disable_payment_lechuza' );

    function plnt_disable_payment_treez( $available_gateways ) {
        $products_min = false;
        if (is_admin()) {
            return $available_gateways;
        } else {
            foreach ( WC()->cart->get_cart() as $cart_item ) {
                    $_product = $cart_item['data'];
                    $isTreez = check_is_treez($_product);
        
                    if ( $isTreez) {
                        $products_min = true;
                    }	
            }
        
            if( $products_min) {
                unset( $available_gateways['tbank'] );
                //unset( $available_gateways['bacs'] );
            }
            return $available_gateways;
        }
    }

    function plnt_disable_payment_lechuza( $available_gateways ) {
        $products_min = false;
        if (is_admin()) {
            return $available_gateways;
        } else {
            foreach ( WC()->cart->get_cart() as $cart_item ) {
              $_product = $cart_item['data'];
              $isLechuza = check_is_lechuza($_product);
  
              if ( $isLechuza) {
                  $products_min = true;
              }	
            }
        
            if( $products_min) {
                unset( $available_gateways['tbank'] );
            }
            return $available_gateways;
        }
    }

     // проверка наличия товара treez & Lechuza под заказ в корзине

     function plnt_is_treez_backorder() {
        //$qty = 0; // обязательно сначала ставим 0
        $isTreezBackorders = false;
        
        if( is_checkout( ) && ! is_wc_endpoint_url()) {
            foreach ( WC()->cart->get_cart() as $cart_item ) {
                $_product = $cart_item['data'];
                //$_product_id = $_product->id;
                //$qty = $cart_item[ 'quantity' ];
                //$stock_qty = $_product->get_stock_quantity();
                
                if (check_is_treez($_product) || check_is_lechuza($_product)) {
                    $isTreezBackorders = true;
                }	
            }
        }      
        
        return $isTreezBackorders;
    }

/*--------------------------------------------------------------
# Checkout form fields
--------------------------------------------------------------*/
// редактируем поля формы
add_filter( 'woocommerce_checkout_fields', 'plnt_override_checkout_fields' );

function plnt_override_checkout_fields( $fields ) {
    //убираем ненужные поля
    unset( $fields['billing']['billing_last_name'] );
    unset( $fields['billing']['billing_city'] );
    unset( $fields['billing']['billing_state'] );
    unset( $fields['billing']['billing_postcode'] );

    //меняем порядок вывода полей
    $fields['billing']['billing_phone']['priority'] = 20;
    $fields['billing']['billing_email']['priority'] = 20;
    $fields['billing']['billing_address_2']['priority'] = 40;

    //добавляем placeholder
    $fields['billing']['billing_first_name']['placeholder'] = 'Ваше имя';
    $fields['billing']['billing_phone']['placeholder'] = '+7 999 999-99-99';
    $fields['billing']['billing_email']['placeholder'] = 'example@yandex.com';
    //делаем обязательным
    $fields['billing']['billing_first_name']['required'] = true;
    $fields['billing']['billing_phone']['required'] = true;
    $fields['billing']['billing_email']['required'] = true;
    $fields['billing']['billing_address_1']['required'] = false;
    $fields['billing']['billing_address_2']['required'] = false;

    //поле комментрай к заказу

    $fields['order']['order_comments']['label'] = 'Дополнительная информация';

    $fields['order']['order_comments']['placeholder'] = 'Примечания к заказу, например, указания по доставке';

    if (! WC()->cart->needs_shipping()) {
      unset( $fields['billing']['billing_address_1'] );
      unset( $fields['billing']['billing_address_2'] );
      unset( $fields['order']['order_comments'] );
    }
    

    return $fields;
}

//убираем заголовки
//add_filter( 'woocommerce_checkout_fields', 'hide_all_billing_field_labels' );
function hide_all_billing_field_labels( $fields ) {
    foreach ( $fields['billing'] as $key => &$field ) {
        $field['label'] = ''; // Удаляем заголовок
    }

    if ( isset( $fields['order']['order_comments'] ) ) {
        $fields['order']['order_comments']['label'] = '';
    }

    return $fields;
}

//добавляем поле с примечанием в админку
add_action( 'woocommerce_checkout_create_order', 'plnt_save_order_comments_field', 10, 2 );
function plnt_save_order_comments_field( $order, $data ) {
	if ( isset( $_POST['order_comments'] ) ) {
		$order->update_meta_data( '_order_comments', sanitize_textarea_field( $_POST['order_comments'] ) );
	}
}

/*--------------------------------------------------------------
# Dont call me radio buttons
--------------------------------------------------------------*/

add_filter( 'woocommerce_checkout_fields', 'plnt_add_dontcallme_field_to_checkout' );

function plnt_add_dontcallme_field_to_checkout( $fields ) {
    $fields['billing']['dontcallme'] = array(
        'type'        => 'radio',
        'label'       => 'К с вами связаться?',
        'required'    => true,
        'class'       => array( 'form-row dontcallme' ),
        'options'     => array(
            'Позвонить' => 'По телефону',
            'Написать в Max'   => 'Max',
            'Написать в Telegram'   => 'Telegram',
            'Написать в Whatsapp'   => 'Whatsapp',
        ),
        'default'     => 'Позвонить',
    );

    $fields['billing']['dontcallme']['priority'] = 30;

    return $fields;
}

// // сохряняем новое поле в заказе


add_action( 'woocommerce_checkout_update_order_meta', 'plnt_save_dontcallme_fields', 25 );

function plnt_save_dontcallme_fields( $order_id ){

    if( ! empty( $_POST[ 'dontcallme' ] ) ) {
        update_post_meta( $order_id, 'dontcallme', sanitize_text_field( $_POST[ 'dontcallme' ] ) );
    }
}

// // добавляем поле в админку

add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_doncallme_field_value', 20 );

function plnt_print_doncallme_field_value( $order ){

    $method = get_post_meta( $order->get_id(), 'dontcallme', true );

    echo '<div class="address">
        <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
            <strong>Способ связи</strong>
            ' . ( $method ? $method : 'Не указан.' ) . '
        </p>
    </div>
    <div class="edit_address">';
    woocommerce_wp_select( array(
        'id' => 'dontcallme',
        'label' => 'Способ связи',
        'wrapper_class' => 'form-field-wide',
        'value' => $method,
        'options' => array(
            ''                   => '— Не выбран —', // значение по умолчанию "пусто"
            'Позвонить' => 'Позвонить',
            'Написать в Max'   => 'Написать в Max',
            'Написать в Telegram'   => 'Написать в Telegram',
            'Написать в Whatsapp'   => 'Написать в Whatsapp',
        )
    ) );
    echo '</div>';
}


// // добавляем новые поля в письма

add_filter( 'woocommerce_get_order_item_totals', 'plnt_dontcallme_field_in_email', 20, 2 );
    
function plnt_dontcallme_field_in_email( $rows, $order ) {

    // удалите это условие, если хотите добавить значение поля и на страницу "Заказ принят"
    // if( is_order_received_page() ) {
    // 	return $rows;
    // }

    $rows[ 'dontcallme' ] = array(
        'label' => 'Способ связи:',
        'value' => get_post_meta( $order->get_id(), 'dontcallme', true )
    );

    return $rows;

}

/*--------------------------------------------------------------
# INN field
--------------------------------------------------------------*/

add_filter( 'woocommerce_checkout_fields', 'plnt_add_inn_field_to_checkout' );

function plnt_add_inn_field_to_checkout( $fields ) {
    $fields['order']['additional_inn'] = array(
        'type'        => 'text',
        'label'       => '',
        'placeholder' => 'ИНН (для оплаты по счету)',
        'required'    => false,
        'class'       => array( 'form-row inn' )
    );

    return $fields;
}

// // сохряняем новое поле в заказе

add_action( 'woocommerce_checkout_update_order_meta', 'plnt_save_inn_fields', 25 );

function plnt_save_inn_fields( $order_id ){

    if( ! empty( $_POST[ 'additional_inn' ] ) ) {
        update_post_meta( $order_id, 'additional_inn', sanitize_text_field( $_POST[ 'additional_inn' ] ) );
    }
}

// // добавляем поле в админку

add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_inn_field_value', 40 );

function plnt_print_inn_field_value( $order ){

    $method = get_post_meta( $order->get_id(), 'additional_inn', true );

    echo '<div class="address">
        <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
            <strong>ИНН (для оплаты по счету)</strong>
            ' . ( $method ? $method : 'Не указан.' ) . '
        </p>
    </div>
    <div class="edit_address">';
    woocommerce_wp_text_input( array(
        'id' => 'additional_inn',
        'label' => 'ИНН',
        'value'         => get_post_meta( $order->get_id(), 'additional_inn', true ),
        'wrapper_class' => 'form-field-wide',
    ) );
    echo '</div>';
}

//сохранение полей из админки
add_action( 'woocommerce_process_shop_order_meta', 'plnt_save_custom_order_admin_fields', 45, 2 );

function plnt_save_custom_order_admin_fields( $order_id, $post ) {
    if ( isset( $_POST['additional_inn'] ) ) {
        update_post_meta(
            $order_id,
            'additional_inn',
            sanitize_text_field( wp_unslash( $_POST['additional_inn'] ) )
        );
    }

    if ( isset( $_POST['additional_tg_nik'] ) ) {
        update_post_meta(
            $order_id,
            'additional_tg_nik',
            sanitize_text_field( wp_unslash( $_POST['additional_tg_nik'] ) )
        );
    }
}

// // добавляем новые поля в письма

add_filter( 'woocommerce_get_order_item_totals', 'plnt_inn_field_in_email', 20, 2 );
    
function plnt_inn_field_in_email( $rows, $order ) {

    // удалите это условие, если хотите добавить значение поля и на страницу "Заказ принят"
    // if( is_order_received_page() ) {
    // 	return $rows;
    // }

    $rows[ 'additional_inn' ] = array(
        'label' => 'ИНН (для оплаты по счету)',
        'value' => get_post_meta( $order->get_id(), 'additional_inn', true )
    );

    return $rows;
}

/*--------------------------------------------------------------
# Billing adress field
--------------------------------------------------------------*/
    // делим поле billing_address_2 на несколько полей//

    add_filter( 'woocommerce_form_field_text', 'true_fields', 25, 4 );
    
    function true_fields( $field, $key, $args, $value ) {
    
        if( 'billing_address_2' === $key ) {
    
            $field = '<p class="form-row address-field additional-address-field form-row-wide" data-priority="60">
                <span class="woocommerce-input-wrapper true-wrapper woocommerce-address-wrapper">
                    <input type="text" name="billing_address_2" id="billing_address_2" placeholder="Квартира (если есть)" value="">
                    <input type="text" name="billing_address_3" id="billing_address_3" placeholder="Подъезд (если есть)" value="">
                    <input type="text" name="billing_address_4" id="billing_address_4" placeholder="Этаж (если есть)" value="">
                    <input class="d-none" type="text" name="billing_address_5" id="billing_address_5" placeholder="Примечания к заказу, например, указания по доставке" value="">
                </span>
            </p>';
    
        }
    
        return $field;
    
    }

    add_filter( 'woocommerce_checkout_posted_data', 'true_process_fields' );
    function true_process_fields( $data ) {
    
        // в поле billing_address_2 мы и будем записывать новые значения полей
        $data[ 'billing_address_2' ] = '';
        $fields = array();
    
        // получаем данные из глобального $_POST, сначала парадную (подъезд)
        if( ! empty( $_POST[ 'billing_address_2' ] ) ) {
            $fields[] = 'квартира ' . $_POST[ 'billing_address_2' ];
        }

        if( ! empty( $_POST[ 'billing_address_3' ] ) ) {
            $fields[] = 'подъезд ' . $_POST[ 'billing_address_3' ];
        }
        // затем этаж
        if( ! empty( $_POST[ 'billing_address_4' ] ) ) {
            $fields[] = 'этаж ' . $_POST[ 'billing_address_4' ];
        }

        // затем доп поля
        if( ! empty( $_POST[ 'billing_address_5' ] ) ) {
            $fields[] = ' ' . $_POST[ 'billing_address_5' ];
        }

        // объединяем все заполненные данные запятой
        $data[ 'billing_address_2' ] = join( ', ', $fields );
    
        // возвращаем результат
        return $data;
    
    }

    add_action( 'woocommerce_checkout_update_order_meta', 'true_save_combined_address' );
    function true_save_combined_address( $order_id ) {
        $fields = [];

        if ( ! empty( $_POST['billing_address_2'] ) ) {
            $fields[] = 'квартира ' . sanitize_text_field( $_POST['billing_address_2'] );
        }
        if ( ! empty( $_POST['billing_address_3'] ) ) {
            $fields[] = 'подъезд ' . sanitize_text_field( $_POST['billing_address_3'] );
        }
        if ( ! empty( $_POST['billing_address_4'] ) ) {
            $fields[] = 'этаж ' . sanitize_text_field( $_POST['billing_address_4'] );
        }
        if ( ! empty( $_POST['billing_address_5'] ) ) {
            $fields[] = sanitize_text_field( $_POST['billing_address_5'] );
        }

        $address = implode( ', ', $fields );

        update_post_meta( $order_id, '_billing_address_2', $address );
    }

  /*--------------------------------------------------------------
  # Telegram nikname field
  --------------------------------------------------------------*/

  add_filter( 'woocommerce_checkout_fields', 'plnt_add_tg_nik_field_to_checkout' );

  function plnt_add_tg_nik_field_to_checkout( $fields ) {
      $fields['billing']['additional_tg_nik'] = array(
          'type'        => 'text',
          'label'       => '',
          'placeholder' => 'Ник в Telegram',
          'required'    => false,
          'class'       => array( 'form-row tg-nik d-none' ),
          'priority'    => 40,
      );

      return $fields;
  }

  // // сохряняем новое поле в заказе

  add_action( 'woocommerce_checkout_update_order_meta', 'plnt_save_tg_nik_fields', 25 );

  function plnt_save_tg_nik_fields( $order_id ){

      if( ! empty( $_POST[ 'additional_tg_nik' ] ) ) {
          update_post_meta( $order_id, 'additional_tg_nik', sanitize_text_field( $_POST[ 'additional_tg_nik' ] ) );
      }
  }

  // // добавляем поле в админку

  add_action( 'woocommerce_admin_order_data_after_billing_address', 'plnt_print_tg_nik_field_value', 40 );

  function plnt_print_tg_nik_field_value( $order ){

      $method = get_post_meta( $order->get_id(), 'additional_tg_nik', true );

      echo '<div class="address">
          <p' . ( ! $method ? ' class="none_set"' : '' ) . '>
              <strong>Ник в Telegram</strong>
              ' . ( $method ? $method : 'Не указан.' ) . '
          </p>
      </div>
      <div class="edit_address">';
      woocommerce_wp_text_input( array(
          'id' => 'additional_tg_nik',
          'label' => 'Ник в TG',
          'value'         => get_post_meta( $order->get_id(), 'additional_tg_nik', true ),
          'wrapper_class' => 'form-field-wide',
      ) );
      echo '</div>';
  }


  // // добавляем новые поля в письма

  add_filter( 'woocommerce_get_order_item_totals', 'plnt_tg_nik_field_in_email', 20, 2 );
      
  function plnt_tg_nik_field_in_email( $rows, $order ) {
    $tg_nik = get_post_meta( $order->get_id(), 'additional_tg_nik', true );

    if ( ! empty( $tg_nik ) ) {
      $rows['additional_tg_nik'] = array(
          'label' => 'Ник в Telegram',
          'value' => esc_html( $tg_nik ),
      );
    }

    return $rows;
  }

/*--------------------------------------------------------------
# T Bank
--------------------------------------------------------------*/
    add_filter('woocommerce_available_payment_gateways', 'plnt_move_tbank_up');
    function plnt_move_tbank_up($available_gateways) {
        if (isset($available_gateways['tbank'])) {
            $tbank = $available_gateways['tbank'];
            unset($available_gateways['tbank']);
            $new_gateways = ['tbank' => $tbank] + $available_gateways;
            return $new_gateways;
        }

        return $available_gateways;
    }

/*--------------------------------------------------------------
# Payment method
--------------------------------------------------------------*/
function check_is_plants_in_cart() {
  global $plants_cat_id;
  $isPlants = false;
  if( is_checkout( ) && ! is_wc_endpoint_url()) {
  foreach ( WC()->cart->get_cart() as $cart_item ) {
        $product = $cart_item['data'];
        $idCats = $product->get_category_ids();
        
        if (in_array($plants_cat_id, $idCats)) {
            $isPlants = true;
            break;
        }	
    }
  }
  return $isPlants;
}

add_filter( 'woocommerce_gateway_title', function( $title, $gateway_id ) {
    if ( ! is_admin() && $gateway_id === 'cod' && !check_is_plants_in_cart()) {
      $title = 'Оплата после подтверждения заказа менеджером';
    }
    return $title;
}, 10, 2 );

add_filter( 'woocommerce_gateway_description', function( $description, $gateway_id ) {
    if (! is_admin() && $gateway_id === 'cod' && !check_is_plants_in_cart()) {
        $description = 'Наш менеджер свяжется с Вами после оформления заказа. После вашего подтверждения мы пришлём ссылку на оплату картой.';
    }
    return $description;
}, 10, 2 );


/*--------------------------------------------------------------
# Thankyou page & email
--------------------------------------------------------------*/

    // уведомление Спасибо за заказ

    add_filter( 'woocommerce_thankyou_order_received_text', 'plnt_custom_ty_msg', 10, 2 );

  

function plnt_custom_ty_msg( $thank_you_msg, $order ) {
  if ( ! $order instanceof WC_Order || $order->has_status( 'failed' ) ) {
    return $thank_you_msg;
  }

  $shop_url   = wc_get_page_permalink( 'shop' );
  $orders_url = wc_get_account_endpoint_url( 'orders' );

  ob_start();
  ?>
  <span class="thankyou-hero__content">
    <span class="thankyou-hero__icon" aria-hidden="true">
     <?php echo plnt_icon('check_white');?>
    </span>

    <span class="thankyou-hero__eyebrow">Заказ успешно оформлен</span>
    <span class="thankyou-hero__title h2">Спасибо за заказ!</span>

    <span class="thankyou-hero__text">
      Мы уже получили заказ и скоро свяжемся с вами, чтобы подтвердить детали. Информация о заказе также отправлена на вашу электронную почту.
    </span>

    <span class="thankyou-hero__actions">
      <a class="thankyou-hero__button button button--green-l" href="<?php echo esc_url( $shop_url ); ?>">Продолжить покупки</a>
      <a class="thankyou-hero__button button button--transparent" href="<?php echo esc_url( $orders_url ); ?>">Мои заказы</a>
    </span>
  </span>
  <?php

  return ob_get_clean();
}

    // Чтобы в письмах выводилась стомость доставки 0 руб при самовывозе
    add_filter( 'woocommerce_get_order_item_totals', function( $totals, $order ) {
        if ( isset( $totals['shipping'] ) ) {

          // Если в заказе стоит флаг курьерской доставки — показываем текст вместо суммы
          if ( (int) $order->get_meta('_is_courier_deliv_flag', true) === 1 ) {
              $totals['shipping']['value'] = esc_html__( 'по тарифу курьерской службы', 'textdomain' );
              return $totals;
          }

          // Узнаём выбранный метод
          $methods = $order->get_shipping_methods();
          if ( $methods ) {
              $method = current( $methods ); // WC_Order_Item_Shipping
              $method_id = $method->get_method_id(); // например: local_pickup
              $shipping_total = (float) $order->get_shipping_total();
              $shipping_tax   = (float) $order->get_shipping_tax();

              // Для самовывоза (local_pickup) показывать 0 ₽ вместо названия
              if ( false !== stripos( $method_id, 'local_pickup' ) ) {
                // Если хотите просто "0 ₽"
                $totals['shipping']['value'] = wc_price( 0, [ 'currency' => $order->get_currency() ] );

                // Если хотите "Самовывоз — 0 ₽", раскомментируйте:
                // $totals['shipping']['value'] = sprintf(
                //     '%s — %s',
                //     wp_kses_post( $method->get_name() ),
                //     wc_price( 0, [ 'currency' => $order->get_currency() ] )
                // );
              } else {
                // Для других методов можно принудительно показать числовую стоимость
                // (учитывая налог, если нужно)
                $amount = $shipping_total + $shipping_tax;
                $totals['shipping']['value'] = wc_price( $amount, [ 'currency' => $order->get_currency() ] );
              }
          }
        }
        return $totals;
    }, 10, 2 );

    //правим стили фотографии товара в письмах
    add_filter( 'woocommerce_order_item_thumbnail', function( $image_html, $item ) {
        $product = is_callable( [$item, 'get_product'] ) ? $item->get_product() : null;
        if ( ! $product ) {
            return $image_html;
        }

        $attachment_id = $product->get_image_id();
        $src = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';

        if ( ! $src ) {
            return $image_html;
        }

        // Возвращаем «чистый» <img> 48×48, без margin-right, с выравниванием по верху
        return sprintf(
            '<img src="%s" alt="%s" width="48" height="48" style="border:none;display:inline-block;font-size:14px;font-weight:bold;height:auto;outline:none;text-decoration:none;text-transform:capitalize;vertical-align:middle;margin-right:24px;max-width:48px;" />',
            esc_url( $src ),
            esc_attr( $product->get_name() )
        );
    }, 999, 2 );
