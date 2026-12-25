<?php
/**
 * Применение подарочных сертификатов к сохранённому заказу в админке.
 * Совместимость с форматом заказа YITH WooCommerce Gift Cards Premium 4.26.0.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function plnt_admin_gc_available() {
    return function_exists( 'YITH_YWGC' ) &&
        function_exists( 'YITH_YWGC_Cart_Checkout' ) &&
        class_exists( 'YWGC_Gift_Card_Premium' ) &&
        class_exists( 'YITH_Gift_Card_Order_Item' ) &&
        defined( 'YWGC_META_GIFT_CARD_ORDERS' );
}

/** Все проверки и суммы выполняются на сервере, в минимальных единицах валюты. */
function plnt_admin_gc_minor( $value ) {
    return (int) round( (float) $value * pow( 10, wc_get_price_decimals() ) );
}

function plnt_admin_gc_decimal( $value ) {
    return wc_format_decimal( $value / pow( 10, wc_get_price_decimals() ), wc_get_price_decimals() );
}

function plnt_admin_gc_price( $value, $order ) {
    return html_entity_decode(
        wp_strip_all_tags( wc_price( plnt_admin_gc_decimal( $value ), array( 'currency' => $order->get_currency() ) ) ),
        ENT_QUOTES,
        'UTF-8'
    );
}

function plnt_admin_gc_error( $message ) {
    return new WP_Error( 'plnt_admin_gift_card', $message );
}

/** Не полагаемся только на статус «processing» как на подтверждение банком. */
function plnt_admin_gc_order_error( $order ) {
    if ( ! $order instanceof WC_Order || ! $order->get_id() ||
        $order->has_status( array( 'auto-draft', 'checkout-draft' ) ) ) {
        return 'Сначала сохраните заказ.';
    }

    if ( $order->has_status( array( 'completed', 'cancelled', 'refunded', 'failed', 'trash' ) ) ) {
        return 'Изменение сертификатов недоступно для заказа в этом статусе.';
    }

    if ( 'yes' === $order->get_meta( '_ywgc_is_gift_card_amount_refunded', true ) ) {
        return 'YITH уже обработал возврат сертификата по этому заказу. Требуется ручная сверка.';
    }

    if ( $order->get_created_via() === 'yith_wcmv_vendor_suborder' ) {
        return 'Сертификаты необходимо применять к основному заказу.';
    }

    if ( ! $order->get_items( 'line_item' ) ) {
        return 'Сначала добавьте товары и сохраните заказ.';
    }

    // Не меняем сумму при потенциально действующей или подтверждённой ссылке Т-Банка.
    // UNKNOWN и просроченные NEW тоже нужно проверить в банке перед изменением суммы.
    $history = $order->get_meta( '_plnt_tbank_links', true );
    foreach ( is_array( $history ) ? $history : array() as $link ) {
        if ( ! is_array( $link ) || ! in_array(
            strtoupper( (string) ( $link['status'] ?? '' ) ),
            array( 'ERROR', 'REJECTED', 'CANCELED', 'CANCELLED', 'DEADLINE_EXPIRED', 'AUTH_FAIL', 'REVERSED' ),
            true
        ) ) {
            return 'Есть платёжная ссылка Т-Банка с незавершённым или подтверждённым платежом. Сначала проверьте её статус и отмените неоплаченный платёж.';
        }
    }

    return '';
}

/** Сверяем строки YITH с картой фактических списаний, используемой при отмене заказа. */
function plnt_admin_gc_state( $order ) {
    $rows = array();
    $map  = array();
    $sum  = 0;

    foreach ( $order->get_items( 'yith_gift_card' ) as $item_id => $item ) {
        if ( ! $item instanceof YITH_Gift_Card_Order_Item ) {
            return plnt_admin_gc_error( 'Не удалось прочитать строку сертификата YITH.' );
        }

        $code   = (string) $item->get_code();
        $amount = -plnt_admin_gc_minor( $item->get_amount() );
        $key    = strtoupper( $code );

        if ( '' === $code || $amount <= 0 || isset( $rows[ $key ] ) ) {
            return plnt_admin_gc_error( 'Строки сертификатов заказа некорректны. Требуется сверка.' );
        }

        $rows[ $key ] = array(
            'id'     => (int) $item_id,
            'code'   => $code,
            'amount' => $amount,
        );
        $map[ $code ] = plnt_admin_gc_decimal( $amount );
        $sum += $amount;
    }

    $stored = $order->get_meta( '_ywgc_applied_gift_cards', true );
    $stored = empty( $stored ) ? array() : $stored;

    if ( ! is_array( $stored ) || count( $stored ) !== count( $map ) ) {
        return plnt_admin_gc_error( 'Строки и история списаний сертификатов YITH не совпадают. Требуется сверка.' );
    }

    foreach ( $map as $code => $amount ) {
        if ( ! isset( $stored[ $code ] ) || ! is_numeric( $stored[ $code ] ) ||
            plnt_admin_gc_minor( $stored[ $code ] ) !== plnt_admin_gc_minor( $amount ) ) {
            return plnt_admin_gc_error( 'Суммы списаний сертификатов YITH не совпадают. Требуется сверка.' );
        }
    }

    $stored_sum = $order->get_meta( '_ywgc_applied_gift_cards_totals', true );
    if ( ( '' !== $stored_sum || $sum ) && plnt_admin_gc_minor( $stored_sum ) !== $sum ) {
        return plnt_admin_gc_error( 'Итог списаний сертификатов YITH не совпадает. Требуется сверка.' );
    }

    // Сумма до вычета сертификата (но после обычных купонов).
    $gross = 0;
    foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item ) {
        $gross += (float) $item->get_total();
    }
    $gross += (float) $order->get_shipping_total() + (float) $order->get_cart_tax() + (float) $order->get_shipping_tax();
    $gross = max( 0, plnt_admin_gc_minor( $gross ) );
    $total = plnt_admin_gc_minor( $order->get_total() );

    if ( $total !== max( 0, $gross - $sum ) ) {
        return plnt_admin_gc_error( 'Итог заказа не соответствует его позициям. Сначала пересчитайте и сохраните заказ.' );
    }

    return array( 'rows' => $rows, 'map' => $map, 'sum' => $sum, 'gross' => $gross, 'total' => $total );
}

/** Ищем точный код, включая неактивные карты для операции возврата. */
function plnt_admin_gc_find_id( $code ) {
    global $wpdb;

    $ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title = %s AND post_status NOT IN ('trash', 'auto-draft') LIMIT 2",
        'gift_card',
        $code
    ) );

    if ( count( $ids ) !== 1 ) {
        return plnt_admin_gc_error( 'Сертификат не найден или код не уникален.' );
    }

    return (int) $ids[0];
}

/** Штатный объект YITH по ID. Проверяем, что считывается текущий, а не кешированный баланс. */
function plnt_admin_gc_get_card( $id, $code ) {
    clean_post_cache( $id );
    wp_cache_delete( $id, 'post_meta' );

    // Не запускаем автоматическую миграцию старого/некорректного номинала при проверке.
    $nominal = get_post_meta( $id, YITH_YWGC_Gift_Card::META_AMOUNT_TOTAL, true );
    if ( ! is_numeric( $nominal ) || plnt_admin_gc_minor( $nominal ) <= 0 ) {
        return plnt_admin_gc_error( 'Не удалось определить номинал сертификата. Требуется сверка.' );
    }

    $gift = new YWGC_Gift_Card_Premium( array( 'ID' => $id ) );
    if ( ! $gift->exists() || 0 !== strcasecmp( $gift->get_code(), $code ) ) {
        return plnt_admin_gc_error( 'Сертификат не найден.' );
    }
    return $gift;
}

/** Этот запрос используется также для проверки фактической записи баланса после вызова YITH. */
function plnt_admin_gc_db_balance( $id, $lock = false ) {
    global $wpdb;

    $sql = $wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s",
        $id,
        YITH_YWGC_Gift_Card::META_BALANCE_TOTAL
    );
    $values = $wpdb->get_col( $sql . ( $lock ? ' FOR UPDATE' : '' ) );

    if ( count( $values ) !== 1 || ! is_numeric( $values[0] ) ) {
        return plnt_admin_gc_error( 'У сертификата отсутствует однозначная запись баланса. Требуется сверка.' );
    }
    return plnt_admin_gc_minor( $values[0] );
}

/** Ограничения YITH, относящиеся к товарам и заказу, а не к WC()->cart. */
function plnt_admin_gc_apply_limit( $order, $gift, $state, $balance ) {
    if ( ! $gift->can_be_used() || $gift->is_dismissed() ) {
        return plnt_admin_gc_error( 'Сертификат неактивен или срок его действия истёк.' );
    }

    if ( ! $gift->is_owner( $order->get_customer_id() ) ) {
        return plnt_admin_gc_error( 'Сертификат недоступен этому покупателю.' );
    }

    if ( $gift->currency && $gift->currency !== $order->get_currency() ) {
        return plnt_admin_gc_error( 'Валюта сертификата не совпадает с валютой заказа.' );
    }

    if ( $balance <= 0 ) {
        return plnt_admin_gc_error( 'На сертификате нет доступных средств.' );
    }
    if ( $balance > plnt_admin_gc_minor( $gift->total_amount ) ) {
        return plnt_admin_gc_error( 'Баланс сертификата превышает номинал. Требуется сверка.' );
    }

    if ( isset( $state['rows'][ strtoupper( $gift->get_code() ) ] ) ) {
        return plnt_admin_gc_error( 'Этот сертификат уже применён к заказу.' );
    }

    // Обычные купоны допустимы, но не смешиваем два разных способа применения YITH.
    foreach ( $order->get_items( 'coupon' ) as $coupon ) {
        $coupon_id = plnt_admin_gc_find_id( $coupon->get_code() );
        if ( ! is_wp_error( $coupon_id ) || 0 === strcasecmp( $coupon->get_code(), $gift->get_code() ) ) {
            return plnt_admin_gc_error( 'В заказе есть сертификат, применённый как купон. Сначала проверьте его.' );
        }
    }

    if ( $state['total'] <= 0 ) {
        return plnt_admin_gc_error( 'В заказе нет суммы к оплате.' );
    }

    if ( $state['total'] < plnt_admin_gc_minor( get_option( 'ywgc_minimal_cart_total_value', 0 ) ) ) {
        return plnt_admin_gc_error( 'Сумма заказа меньше минимальной суммы для применения сертификата в настройках YITH.' );
    }

    $excluded = array();
    if ( ! $gift->product_as_present && $gift->product_id ) {
        $gc_product = wc_get_product( $gift->product_id );
        if ( $gc_product instanceof WC_Product_Gift_Card && $gc_product->get_exclude_categories_settings_status() ) {
            $excluded = (array) $gc_product->get_excluded_categories();
        }
    }

    foreach ( $order->get_items( 'line_item' ) as $item ) {
        $product = $item->get_product();
        if ( ! $product ) {
            return plnt_admin_gc_error( 'В заказе есть удалённый товар. Проверьте состав заказа.' );
        }

        // Не позволяем оплатить покупку другого сертификата сертификатом.
        if ( $product->is_type( 'gift-card' ) ) {
            return plnt_admin_gc_error( 'Сертификат нельзя использовать для покупки другого сертификата.' );
        }

        if ( class_exists( 'WC_Subscriptions_Product' ) &&
            apply_filters( 'yith_ywgc_check_subscription_product_on_cart', true ) &&
            WC_Subscriptions_Product::is_subscription( $product ) ) {
            return plnt_admin_gc_error( 'Сертификат недоступен для товара с подпиской.' );
        }

        if ( $product->is_type( 'variation' ) ) {
            $product = wc_get_product( $product->get_parent_id() );
        }

        if ( $product && array_intersect( $excluded, $product->get_category_ids() ) ) {
            return plnt_admin_gc_error( 'В заказе есть товары из запрещённых для этого сертификата категорий.' );
        }
    }

    $allowed = plnt_admin_gc_minor( apply_filters(
        'yith_ywgc_gift_card_coupon_amount', $gift->get_balance(), $gift
    ) );
    $limit = min( $state['total'], $balance, $allowed );

    return $limit > 0 ? $limit : plnt_admin_gc_error( 'Сертификат нельзя применить к этому заказу.' );
}

function plnt_admin_gc_snapshot( $order, $state ) {
    return hash( 'sha256', wp_json_encode( array(
        $order->get_id(),
        $order->get_status(),
        $order->get_currency(),
        $order->get_customer_id(),
        $state,
    ) ) );
}

function plnt_admin_gc_preview_action( $order, $gift, $state, $balance, $limit ) {
    return 'plnt_gc_preview_' . hash( 'sha256', wp_json_encode( array(
        plnt_admin_gc_snapshot( $order, $state ),
        $gift->ID,
        $gift->get_code(),
        $balance,
        $limit,
    ) ) );
}

function plnt_admin_gc_read_amount( $raw ) {
    $raw = str_replace( ',', '.', trim( $raw ) );
    if ( ! preg_match( '/^\d+(?:\.\d+)?$/D', $raw ) || strlen( $raw ) > 18 ) {
        return 0;
    }
    $parts = explode( '.', $raw, 2 );
    if ( isset( $parts[1] ) && strlen( $parts[1] ) > wc_get_price_decimals() ) {
        return 0;
    }
    return plnt_admin_gc_minor( $raw );
}

/** Работаем только с собственными строками YITH, не с купонами или отрицательными комиссиями. */
function plnt_admin_gc_save_state( $order, $map ) {
    if ( $map ) {
        $order->update_meta_data( '_ywgc_applied_gift_cards', $map );
        $order->update_meta_data( '_ywgc_applied_gift_cards_totals', array_sum( $map ) );
    } else {
        $order->delete_meta_data( '_ywgc_applied_gift_cards' );
        $order->delete_meta_data( '_ywgc_applied_gift_cards_totals' );
    }

    // YITH сам вычитает отрицательную строку yith_gift_card в своём хуке after_calculate_totals.
    // Не вычитаем её второй раз и не изменяем налоги/доставку.
    $order->calculate_totals( false );
}

/** Операция изменения заказа. Вызывается с блокировкой заказа и карты, внутри транзакции. */
function plnt_admin_gc_change( $order, $gift, $state, $balance, $operation, $amount_raw, $token, $item_id ) {
    $code = $gift->get_code();
    $key  = strtoupper( $code );
    $map  = $state['map'];

    if ( $operation === 'apply' ) {
        $limit = plnt_admin_gc_apply_limit( $order, $gift, $state, $balance );
        if ( is_wp_error( $limit ) ) {
            return $limit;
        }

        if ( ! wp_verify_nonce( $token, plnt_admin_gc_preview_action( $order, $gift, $state, $balance, $limit ) ) ) {
            return plnt_admin_gc_error( 'Заказ или баланс изменились. Проверьте сертификат заново.' );
        }

        $amount = plnt_admin_gc_read_amount( $amount_raw );
        if ( $amount <= 0 || $amount > $limit ) {
            return plnt_admin_gc_error( 'Сумма списания превышает доступный баланс или сумму заказа либо введена некорректно.' );
        }

        // Если сторонний фильтр изменяет списание относительно выбранной суммы, не записываем
        // противоречивые данные: строка, баланс и метаданные должны содержать одну сумму.
        $deduct = apply_filters( 'yith_ywgc_gift_card_amount_before_deduct', -(float) plnt_admin_gc_decimal( $amount ), $gift, $order );
        $new_balance = $balance - $amount;
        $filtered_balance = apply_filters( 'yith_ywgc_new_balance_before_update_balance',
            (float) plnt_admin_gc_decimal( $new_balance ), $gift, $deduct );

        if ( plnt_admin_gc_minor( $deduct ) !== -$amount || plnt_admin_gc_minor( $filtered_balance ) !== $new_balance ) {
            return plnt_admin_gc_error( 'Дополнительные правила YITH изменили сумму списания. Требуется проверка настроек.' );
        }

        $item = new YITH_Gift_Card_Order_Item();
        $item->set_code( $code );
        $item->set_amount( plnt_admin_gc_decimal( -$amount ) );
        $order->add_item( $item );
        $map[ $code ] = plnt_admin_gc_decimal( $amount );
        $expected_total = $state['total'] - $amount;

        plnt_admin_gc_save_state( $order, $map );
        $gift->update_balance( (float) plnt_admin_gc_decimal( $new_balance ) );
        $gift->register_order( $order->get_id() );
        $note = sprintf( 'Менеджер %s применил подарочный сертификат %s на сумму %s.',
            wp_get_current_user()->user_login, $code, plnt_admin_gc_price( $amount, $order ) );
    } else {
        $row = $state['rows'][ $key ] ?? null;

        if ( ! $row || $row['id'] !== $item_id ||
            ! wp_verify_nonce( $token, 'plnt_gc_remove_' . plnt_admin_gc_snapshot( $order, $state ) . '_' . $item_id ) ) {
            return plnt_admin_gc_error( 'Состав заказа изменился. Обновите страницу перед удалением сертификата.' );
        }

        $amount = $row['amount'];
        $new_balance = $balance + $amount;
        if ( $balance < 0 || $new_balance > plnt_admin_gc_minor( $gift->total_amount ) ) {
            return plnt_admin_gc_error( 'Возврат превышает номинал сертификата. Проверьте историю его операций.' );
        }

        $order->remove_item( $item_id );
        unset( $map[ $row['code'] ] );
        $expected_total = max( 0, $state['gross'] - ( $state['sum'] - $amount ) );

        plnt_admin_gc_save_state( $order, $map );
        $gift->update_balance( (float) plnt_admin_gc_decimal( $new_balance ) );

        // Из списка использований убираем только этот заказ.
        $registered = array_values( array_filter( $gift->get_registered_orders(), function( $id ) use ( $order ) {
            return (int) $id !== $order->get_id();
        } ) );
        update_post_meta( $gift->ID, YWGC_META_GIFT_CARD_ORDERS, $registered );
        $note = sprintf( 'Менеджер %s удалил подарочный сертификат %s; на баланс возвращено %s.',
            wp_get_current_user()->user_login, $code, plnt_admin_gc_price( $amount, $order ) );
    }

    // Контроль результата до фиксации транзакции.
    $actual = plnt_admin_gc_db_balance( $gift->ID );
    $registered = array_map( 'intval', $gift->get_registered_orders() );
    if ( is_wp_error( $actual ) || $actual !== $new_balance ||
        plnt_admin_gc_minor( $order->get_total() ) !== $expected_total ||
        ( in_array( $order->get_id(), $registered, true ) !== ( 'apply' === $operation ) ) ) {
        return plnt_admin_gc_error( 'Не удалось согласованно сохранить баланс и заказ. Операция отменена.' );
    }

    $after = plnt_admin_gc_state( $order );
    if ( is_wp_error( $after ) || $after['sum'] !== $state['sum'] + ( 'apply' === $operation ? $amount : -$amount ) ) {
        return plnt_admin_gc_error( 'Не удалось согласованно сохранить строки сертификатов. Операция отменена.' );
    }

    // Сверяем повторно из хранилища, а не только по изменённому объекту.
    plnt_admin_gc_clear_order_cache( $order->get_id() );
    $saved_order = new WC_Order( $order->get_id() );
    $saved_state = plnt_admin_gc_state( $saved_order );
    if ( is_wp_error( $saved_state ) || $saved_state !== $after ) {
        return plnt_admin_gc_error( 'Не удалось подтвердить сохранение заказа. Операция отменена.' );
    }

    if ( ! $order->add_order_note( $note ) ) {
        return plnt_admin_gc_error( 'Не удалось сохранить примечание об операции. Операция отменена.' );
    }
    return array(
        'message' => $operation === 'apply' ? 'Сертификат применён.' : 'Сертификат удалён. Сумма возвращена на баланс.',
    );
}

/** Очистка кеша заказа при чтении после блокировки и после записи/отката. */
function plnt_admin_gc_clear_order_cache( $order_id ) {
    clean_post_cache( $order_id );
    wp_cache_delete( $order_id, 'post_meta' );
    if ( class_exists( 'Automattic\\WooCommerce\\Caches\\OrderCache' ) && function_exists( 'wc_get_container' ) ) {
        $cache = wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class );
        if ( is_callable( array( $cache, 'remove' ) ) ) {
            $cache->remove( $order_id );
        }
    }
}

/** Финансовые записи должны находиться в транзакционных таблицах MySQL. */
function plnt_admin_gc_transactional_tables( $hpos ) {
    global $wpdb;
    $tables = array(
        $wpdb->posts, $wpdb->postmeta, $wpdb->comments,
        $wpdb->prefix . 'woocommerce_order_items', $wpdb->prefix . 'woocommerce_order_itemmeta',
    );

    if ( $hpos ) {
        $tables[] = $wpdb->prefix . 'wc_orders';
        $tables[] = $wpdb->prefix . 'wc_orders_meta';
        $tables[] = $wpdb->prefix . 'wc_order_operational_data';
        $tables[] = $wpdb->prefix . 'wc_order_addresses';
    }

    $placeholders = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})",
        $tables
    ), ARRAY_A );

    if ( count( $rows ) !== count( $tables ) ) {
        return false;
    }
    foreach ( $rows as $row ) {
        if ( 'INNODB' !== strtoupper( (string) $row['ENGINE'] ) ) {
            return false;
        }
    }
    return true;
}

/** Проверка, применение и удаление — AJAX только для пользователя с правом редактирования заказов. */
add_action( 'wp_ajax_plnt_admin_gc', 'plnt_admin_gc_ajax' );
function plnt_admin_gc_ajax() {
    $param = function( $name ) {
        return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ?
            sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
    };

    $order_id  = absint( $param( 'order_id' ) );
    $operation = $param( 'operation' );
    $code      = trim( $param( 'code' ) );

    if ( ! $order_id || ! current_user_can( 'edit_shop_orders' ) ||
        ! wp_verify_nonce( $param( 'nonce' ), 'plnt_admin_gc_' . $order_id ) ) {
        wp_send_json_error( array( 'message' => 'Нет доступа или истекла сессия.' ), 403 );
    }
    if ( ! plnt_admin_gc_available() || ! in_array( $operation, array( 'check', 'apply', 'remove' ), true ) ||
        '' === $code || strlen( $code ) > 128 ) {
        wp_send_json_error( array( 'message' => 'Некорректный запрос или плагин YITH недоступен.' ), 400 );
    }

    global $wpdb;
    $locks = array();
    $transaction = false;
    $bank_lock = false;
    $gift_id = 0;
    $order = null;
    $result = null;

    // Блокировки MySQL сериализуют действия этого модуля; срок жизни — соединение с БД.
    $lock = function( $type, $id ) use ( $wpdb, &$locks ) {
        $name = 'plnt_gc_' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $type . ':' . $id );
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) {
            return false;
        }
        $locks[] = $name;
        return true;
    };

    try {
        $result = ( function() use ( $wpdb, $lock, $order_id, $operation, $code, $param, &$transaction, &$bank_lock, &$gift_id, &$order ) {
            $mutate = 'check' !== $operation;

            if ( $mutate ) {
                if ( ! $lock( 'order', $order_id ) ) {
                    return plnt_admin_gc_error( 'Заказ уже изменяется. Повторите проверку позже.' );
                }

                // Тот же ключ, который использует модуль создания ссылок Т-Банка.
                $bank_lock_name = 'plnt_tbank_links_lock_' . $order_id;
                $lock_started = (int) get_option( $bank_lock_name, 0 );
                if ( $lock_started && $lock_started < time() - 120 ) {
                    delete_option( $bank_lock_name );
                }
                if ( ! add_option( $bank_lock_name, time(), '', false ) ) {
                    return plnt_admin_gc_error( 'По заказу выполняется запрос Т-Банка. Повторите позже.' );
                }
                $bank_lock = true;
            }

            $id = plnt_admin_gc_find_id( $code );
            if ( is_wp_error( $id ) ) {
                return $id;
            }
            $gift_id = $id;

            if ( $mutate ) {
                if ( ! $lock( 'card', $gift_id ) ) {
                    return plnt_admin_gc_error( 'С сертификатом уже выполняется операция. Повторите проверку позже.' );
                }
                $hpos = class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' ) &&
                    \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
                if ( ! plnt_admin_gc_transactional_tables( $hpos ) ) {
                    return plnt_admin_gc_error( 'Не удалось подтвердить поддержку транзакций InnoDB для таблиц заказа и сертификата.' );
                }
                if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                    return plnt_admin_gc_error( 'Не удалось начать транзакцию базы данных.' );
                }
                $transaction = true;

                // Блокируем актуальную строку заказа (HPOS или классическое хранилище).
                $table = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
                $column = $hpos ? 'id' : 'ID';
                if ( $order_id !== (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT {$column} FROM {$table} WHERE {$column} = %d FOR UPDATE", $order_id
                ) ) ) {
                    return plnt_admin_gc_error( 'Заказ не найден.' );
                }
                if ( $gift_id !== (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $gift_id
                ) ) ) {
                    return plnt_admin_gc_error( 'Сертификат не найден.' );
                }
                plnt_admin_gc_clear_order_cache( $order_id );
            }

            $balance = plnt_admin_gc_db_balance( $gift_id, $mutate );
            if ( is_wp_error( $balance ) ) {
                return $balance;
            }

            $order = wc_get_order( $order_id );
            $error = plnt_admin_gc_order_error( $order );
            if ( $error ) {
                return plnt_admin_gc_error( $error );
            }

            $state = plnt_admin_gc_state( $order );
            if ( is_wp_error( $state ) ) {
                return $state;
            }

            // Конструктор YITH может мигрировать старые метаданные при нулевом балансе.
            // Для проверки/применения нулевой карты не загружаем его вообще.
            if ( 'remove' !== $operation && $balance <= 0 ) {
                return plnt_admin_gc_error( 'На сертификате нет доступных средств.' );
            }
            $gift = plnt_admin_gc_get_card( $gift_id, $code );
            if ( is_wp_error( $gift ) ) {
                return $gift;
            }
            if ( plnt_admin_gc_minor( $gift->get_balance() ) !== $balance ) {
                return plnt_admin_gc_error( 'Баланс сертификата изменился или преобразуется другим модулем. Повторите проверку.' );
            }

            if ( ! $mutate ) {
                $limit = plnt_admin_gc_apply_limit( $order, $gift, $state, $balance );
                if ( is_wp_error( $limit ) ) {
                    return $limit;
                }
                return array(
                    'code'    => $gift->get_code(),
                    'balance' => plnt_admin_gc_price( $balance, $order ),
                    'maximum' => plnt_admin_gc_decimal( $limit ),
                    'max_text'=> plnt_admin_gc_price( $limit, $order ),
                    'token'   => wp_create_nonce( plnt_admin_gc_preview_action( $order, $gift, $state, $balance, $limit ) ),
                );
            }

            return plnt_admin_gc_change( $order, $gift, $state, $balance, $operation, $param( 'amount' ), $param( 'token' ), absint( $param( 'item_id' ) ) );
        } )();

        if ( $transaction && ! is_wp_error( $result ) ) {
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                $result = plnt_admin_gc_error( 'Не удалось зафиксировать изменения. Проверьте заказ и баланс.' );
            } else {
                $transaction = false;
            }
        }
    } catch ( Throwable $e ) {
        error_log( '[PLNT admin gift card] ' . $e->getMessage() );
        $result = plnt_admin_gc_error( 'Ошибка операции. Проверьте заказ и журнал PHP перед повторной попыткой.' );
    } finally {
        if ( $transaction ) {
            $wpdb->query( 'ROLLBACK' );
        }

        try {
            if ( 'check' !== $operation ) {
                if ( $gift_id ) {
                    clean_post_cache( $gift_id );
                    wp_cache_delete( $gift_id, 'post_meta' );
                }
                plnt_admin_gc_clear_order_cache( $order_id );
            }
        } catch ( Throwable $cache_error ) {
            error_log( '[PLNT admin gift card cache] ' . $cache_error->getMessage() );
        } finally {
            if ( $bank_lock ) {
                delete_option( 'plnt_tbank_links_lock_' . $order_id );
            }
            foreach ( array_reverse( $locks ) as $name ) {
                $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
            }
        }
    }

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
    }
    wp_send_json_success( $result );
}

/** Блок внутри стандартных итогов заказа. YITH уже выводит строки применённых карт выше. */
add_action( 'woocommerce_admin_order_totals_after_total', 'plnt_admin_gc_render', 20 );
function plnt_admin_gc_render( $order_id ) {
    if ( ! plnt_admin_gc_available() || ! current_user_can( 'edit_shop_orders' ) ) {
        return;
    }
    $order = wc_get_order( $order_id );
    if ( ! $order instanceof WC_Order ) {
        return;
    }
    $error = plnt_admin_gc_order_error( $order );
    $state = $error ? null : plnt_admin_gc_state( $order );
    if ( is_wp_error( $state ) ) {
        $error = $state->get_error_message();
    }
    ?>
    <tr>
        <td colspan="3" style="text-align:left;padding-top:12px">
            <div class="plnt-admin-gc" data-order="<?php echo esc_attr( $order->get_id() ); ?>"
                 data-nonce="<?php echo esc_attr( wp_create_nonce( 'plnt_admin_gc_' . $order->get_id() ) ); ?>">
                <strong>Подарочные сертификаты</strong>
                <?php if ( $error ) : ?>
                    <p class="description"><?php echo esc_html( $error ); ?></p>
                <?php else : ?>
                    <?php if ( $state['sum'] > $state['gross'] ) : ?>
                        <p style="color:#b32d2e">Сумма списаний больше текущей стоимости заказа. Удалите лишний сертификат и при необходимости примените его на меньшую сумму.</p>
                    <?php endif; ?>
                    <?php foreach ( $state['rows'] as $row ) : ?>
                        <p>
                            <?php echo esc_html( $row['code'] . ' — ' . plnt_admin_gc_price( $row['amount'], $order ) ); ?>
                            <button type="button" class="button button-small plnt-admin-gc-remove"
                                    data-code="<?php echo esc_attr( $row['code'] ); ?>"
                                    data-item="<?php echo esc_attr( $row['id'] ); ?>"
                                    data-token="<?php echo esc_attr( wp_create_nonce( 'plnt_gc_remove_' . plnt_admin_gc_snapshot( $order, $state ) . '_' . $row['id'] ) ); ?>">Удалить</button>
                        </p>
                    <?php endforeach; ?>
                    <?php if ( $state['total'] > 0 ) : ?>
                        <p>
                            <button type="button" class="button plnt-admin-gc-toggle" aria-expanded="false">Применить подарочный сертификат</button>
                        </p>
                        <div class="plnt-admin-gc-form" hidden>
                            <p><label for="plnt-admin-gc-code">Номер сертификата</label></p>
                            <p><input type="text" id="plnt-admin-gc-code" class="plnt-admin-gc-code" autocomplete="off" maxlength="128" style="width:100%" />
                                <button type="button" class="button plnt-admin-gc-check" style="margin-top:5px">Проверить</button></p>
                            <div class="plnt-admin-gc-preview" hidden>
                                <p>Доступный баланс: <strong class="plnt-admin-gc-balance"></strong></p>
                                <p>Можно списать: <strong class="plnt-admin-gc-max"></strong></p>
                                <p><label for="plnt-admin-gc-amount">Сумма списания</label></p>
                                <p><input type="text" inputmode="decimal" id="plnt-admin-gc-amount" class="plnt-admin-gc-amount" autocomplete="off" style="width:100%" /></p>
                                <p><button type="button" class="button button-primary plnt-admin-gc-apply">Применить</button></p>
                            </div>
                            <p class="description">Перед применением сохраните изменения заказа.</p>
                        </div>
                    <?php endif; ?>
                    <p class="plnt-admin-gc-message" role="status" aria-live="polite"></p>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php
}

add_action( 'admin_enqueue_scripts', 'plnt_admin_gc_assets' );
function plnt_admin_gc_assets() {
    $screen = get_current_screen();
    if ( ! plnt_admin_gc_available() || ! $screen ||
        ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders', 'admin_page_wc-orders' ), true ) ) {
        return;
    }
    $file = __DIR__ . '/admin-order-gift-card.js';
    wp_enqueue_script(
        'plnt-admin-order-gift-card',
        get_template_directory_uri() . '/includes/admin/admin-order-gift-card/admin-order-gift-card.js',
        array( 'jquery' ),
        filemtime( $file ),
        true
    );
}
