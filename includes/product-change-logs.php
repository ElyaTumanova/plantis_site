<?php
/**
 * ЛОГИРОВАНИЕ ИЗМЕНЕНИЙ ТОВАРОВ WOOCOOMMERCE
 * ----------------------------------------------------------
 * Отслеживает: создание, обновление, удаление товаров.
 * Логирует: название, цены, остатки, категории, метки, контекст (вручную / импорт / заказ).
 * Подавляет дубли после заказов.
 * ----------------------------------------------------------
 * Новое:
 *  - Время через wp_date()
 *  - Ежедневная ротация логов
 *  - Включатель через константу WC_PRODUCT_CHANGE_LOG_ENABLED
 */

if (!defined('ABSPATH')) exit;

// --- включатель логирования ---
if (!defined('WC_PRODUCT_CHANGE_LOG_ENABLED')) {
    define('WC_PRODUCT_CHANGE_LOG_ENABLED', true);
}
if (!WC_PRODUCT_CHANGE_LOG_ENABLED) {
    return; // мгновенно выходим, если выключено
}

// --- глобальные переменные ---
$GLOBALS['wc_product_snapshots']   = [];
$GLOBALS['wc_change_context']      = 'manual';
$GLOBALS['wc_context_per_id']      = [];
$GLOBALS['wc_suppress_after_save'] = [];

// Изменения запасов из приходной накладной собираем до фиксации транзакции.
$GLOBALS['wc_pa_invoice_logging'] = null;
$GLOBALS['wc_pa_invoice_log_queue'] = [];
$GLOBALS['wc_pa_stock_before'] = [];

// --- инициализация ---
add_action('init', function () {
    if (!class_exists('WooCommerce')) return;

    // Снимки и сравнение
    add_action('woocommerce_before_product_object_save', 'wc_log_snapshot_before_save', 10, 2);
    add_action('woocommerce_after_product_object_save',  'wc_log_compare_after_save',   10, 2);

    // wc_update_product_stock() меняет _stock напрямую перед сохранением объекта.
    // Запоминаем старое значение на штатном хуке WooCommerce, пока оно ещё в БД.
    add_action('woocommerce_product_before_set_stock', 'wc_log_stock_before_set', 5, 1);

    // Интеграция с Plantis Purchase Accounting без прямой зависимости от плагина.
    // Логи записываются только после COMMIT, а при ROLLBACK отбрасываются.
    add_action('plnt_pa_invoice_post_started', 'wc_log_invoice_post_started', 10, 3);
    add_action('plnt_pa_invoice_post_committed', 'wc_log_invoice_post_committed', 10, 1);
    add_action('plnt_pa_invoice_post_rolled_back', 'wc_log_invoice_post_rolled_back', 10, 1);
    add_action('plnt_pa_reservation_event', 'wc_log_reservation_event', 10, 6);
    add_action('plnt_pa_order_actual_event', 'wc_log_order_actual_event', 10, 5);
    add_filter('woocommerce_prevent_adjust_line_item_product_stock', 'wc_log_native_adjust_before', 99, 3);
    add_action('woocommerce_after_order_item_object_save', 'wc_log_native_adjust_after', 10, 1);
    add_action('plnt_pa_opening_committed', 'wc_log_pa_opening_committed', 10, 2);
    add_action('plnt_pa_adjustment_started', 'wc_log_adjustment_started', 10, 2);
    add_action('plnt_pa_adjustment_rolled_back', 'wc_log_adjustment_clear', 10, 1);
    add_action('plnt_pa_adjustment_committed', 'wc_log_adjustment_committed', 10, 4);

    // Удаление
    add_action('before_delete_post', 'log_wc_product_delete');

    // Импорт (CSV)
    add_action('woocommerce_product_import_pre_insert_product_object', function($product){
        if ($product && $product->get_id()) {
            $GLOBALS['wc_context_per_id'][$product->get_id()] = 'import';
        }
        $GLOBALS['wc_change_context'] = 'import';
        return $product;
    }, 5, 1);

    add_action('woocommerce_product_import_inserted_product_object', function($product){
        if ($product && $product->get_id()) {
            $GLOBALS['wc_context_per_id'][$product->get_id()] = 'import';
        }
    }, 5, 1);

    // WP All Import
    add_action('pmxi_saved_post', function($post_id){
        if (get_post_type($post_id) === 'product') {
            $GLOBALS['wc_context_per_id'][$post_id] = 'import';
            $GLOBALS['wc_change_context'] = 'import';
        }
    }, 10, 1);

    // Фактические движения каждой позиции, без повторного подсчёта всего заказа.
    if (defined('WC_VERSION') && version_compare(WC_VERSION, '7.6.0', '>=')) {
        add_action('woocommerce_reduce_order_item_stock', function($item, $change, $order) {
            wc_log_order_item_stock_movement($item, $order, (float)$change['to'] - (float)$change['from']);
        }, 10, 3);
    } else {
        add_action('woocommerce_reduce_order_stock', function($order) {
            wc_log_order_stock_movement($order, 'reduce');
        }, 10, 1);
    }

    if (defined('WC_VERSION') && version_compare(WC_VERSION, '9.1.0', '>=')) {
        add_action('woocommerce_restore_order_item_stock', function($item, $new_stock, $old_stock, $order) {
            wc_log_order_item_stock_movement($item, $order, (float)$new_stock - (float)$old_stock);
        }, 10, 4);
    } else {
        // В старых версиях после восстановления метаполе уже удалено.
        add_filter('woocommerce_can_restore_order_stock', function($allowed, $order) {
            if ($allowed && $order instanceof WC_Order) {
                $GLOBALS['wc_pa_restore_qty'][$order->get_id()] = [];
                foreach ($order->get_items('line_item') as $item) {
                    $GLOBALS['wc_pa_restore_qty'][$order->get_id()][$item->get_id()] = (float)$item->get_meta('_reduced_stock', true);
                }
            }
            return $allowed;
        }, 10, 2);
        add_action('woocommerce_restore_order_stock', function($order) {
            if (!$order instanceof WC_Order) return;
            $saved = $GLOBALS['wc_pa_restore_qty'][$order->get_id()] ?? [];
            unset($GLOBALS['wc_pa_restore_qty'][$order->get_id()]);
            foreach ($order->get_items('line_item') as $item) {
                $qty = (float)($saved[$item->get_id()] ?? 0);
                if ($qty > 0 && !(float)$item->get_meta('_reduced_stock', true)) {
                    wc_log_order_item_stock_movement($item, $order, $qty);
                }
            }
        }, 10, 1);
    }

    // Очистка контекста
    add_action('shutdown', function(){
        $GLOBALS['wc_change_context']      = 'manual';
        $GLOBALS['wc_context_per_id']      = [];
        $GLOBALS['wc_suppress_after_save'] = [];
        $GLOBALS['wc_pa_invoice_logging']  = null;
        $GLOBALS['wc_pa_invoice_log_queue'] = [];
        $GLOBALS['wc_pa_stock_before']     = [];
    });
});

/**
 * Контекст проведения накладной: не пишем текстовые логи до COMMIT.
 */
function wc_log_invoice_post_started($invoice_id, $invoice_number, $invoice_date): void {
    $GLOBALS['wc_pa_invoice_logging'] = [
        'id'     => (int) $invoice_id,
        'number' => (string) $invoice_number,
        'date'   => (string) $invoice_date,
    ];

    $GLOBALS['wc_pa_invoice_log_queue'] = [];
    $GLOBALS['wc_pa_stock_before'] = [];
}

function wc_log_invoice_post_committed($invoice_id): void {
    $invoice = $GLOBALS['wc_pa_invoice_logging'] ?? null;
    if (!$invoice || (int) $invoice['id'] !== (int) $invoice_id) {
        return;
    }

    $entries = $GLOBALS['wc_pa_invoice_log_queue'];
    wc_log_invoice_clear_context();

    foreach ($entries as $entry) {
        wc_write_product_log($entry);
    }
}

function wc_log_invoice_post_rolled_back($invoice_id): void {
    $invoice = $GLOBALS['wc_pa_invoice_logging'] ?? null;
    if ($invoice && (int) $invoice['id'] === (int) $invoice_id) {
        wc_log_invoice_clear_context();
    }
}

function wc_log_invoice_clear_context(): void {
    $GLOBALS['wc_pa_invoice_logging'] = null;
    $GLOBALS['wc_pa_invoice_log_queue'] = [];
    $GLOBALS['wc_pa_stock_before'] = [];
}

/**
 * WooCommerce вызывает этот хук ПЕРЕД прямой записью нового _stock в БД.
 * Ограничиваем перехват приходной накладной, чтобы не дублировать логи заказов.
 */
function wc_log_stock_before_set($product): void {
    if (!($product instanceof WC_Product) || !$product->get_id()
        || empty($GLOBALS['wc_pa_invoice_logging'])) {
        return;
    }

    $id = (int) $product->get_id();
    if (array_key_exists($id, $GLOBALS['wc_pa_stock_before'])) {
        return;
    }

    global $wpdb;
    $previous = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock' ORDER BY meta_id DESC LIMIT 1",
        $id
    ));
    $GLOBALS['wc_pa_stock_before'][$id] = $previous === null ? '' : $previous;
}

/** Сохранить строку в буфер накладной либо сразу в журнал. */
function wc_log_write_or_buffer($entry): void {
    if (!empty($GLOBALS['wc_pa_invoice_logging'])) {
        $GLOBALS['wc_pa_invoice_log_queue'][] = $entry;
    } else {
        wc_write_product_log($entry);
    }
}

add_action('post_updated', 'wc_log_title_change', 10, 3);

function wc_log_title_change($post_ID, $post_after, $post_before) {
    // только для товаров
    if ($post_after->post_type !== 'product') return;

    $old = (string) $post_before->post_title;
    $new = (string) $post_after->post_title;
    if ($old === $new || isset($GLOBALS['wc_product_snapshots'][$post_ID])) return;

    // контекст и пользователь
    $ctx      = wc_detect_context_for_product($post_ID);
    $user     = wp_get_current_user();
    $username = ($user && $user->exists()) ? $user->user_login : 'system';

    $log_entry = sprintf(
        "[%s] Обновление товара #%d (%s) пользователем %s | Способ: %s | Изменения: Название: \"%s\" → \"%s\"\n",
        wp_date('Y-m-d H:i:s'),
        $post_ID,
        $new !== '' ? $new : '(без названия)',
        $username,
        wc_context_label($ctx),
        wc_stringify($old),
        wc_stringify($new)
    );
    wc_log_write_or_buffer($log_entry);
}


// ======================================================
//  ЛОГИКА СОХРАНЕНИЙ
// ======================================================

function wc_log_snapshot_before_save($product) {
    if ( ! $product || ! $product->get_id() ) {
        return;
    }

    $id = $product->get_id();
    if (!empty($GLOBALS['wc_pa_adjustment_products'][$id]) || wc_log_pa_stock_in_progress()) return;

    // Берём "старое" состояние ИЗ БД, а не из объекта продукта
    $post = get_post($id);

    // Название до сохранения
    $old_name = $post ? $post->post_title : '';

    // Старые мета-значения
    $old_regular_price = get_post_meta($id, '_regular_price', true);
    $old_sale_price    = get_post_meta($id, '_sale_price', true);
    $old_price         = get_post_meta($id, '_price', true);
    $old_stock_qty     = get_post_meta($id, '_stock', true);
    // При проведении накладной _stock уже обновлён через прямой SQL WooCommerce.
    // Значение ДО обновления сохранено на woocommerce_product_before_set_stock.
    if (!empty($GLOBALS['wc_pa_invoice_logging'])
        && array_key_exists($id, $GLOBALS['wc_pa_stock_before'])) {
        $old_stock_qty = $GLOBALS['wc_pa_stock_before'][$id];
    }
    $old_stock_status  = get_post_meta($id, '_stock_status', true);

    // Старые категории и метки по термам
    $old_cat_names = [];
    $terms = get_the_terms($id, 'product_cat');
    if ( ! is_wp_error($terms) && ! empty($terms) ) {
        foreach ($terms as $t) {
            $old_cat_names[] = $t->name;
        }
        sort($old_cat_names, SORT_NATURAL | SORT_FLAG_CASE);
    }

    $old_tag_names = [];
    $terms = get_the_terms($id, 'product_tag');
    if ( ! is_wp_error($terms) && ! empty($terms) ) {
        foreach ($terms as $t) {
            $old_tag_names[] = $t->name;
        }
        sort($old_tag_names, SORT_NATURAL | SORT_FLAG_CASE);
    }

    $GLOBALS['wc_product_snapshots'][$id] = [
        'name'           => $old_name,
        'regular_price'  => $old_regular_price,
        'sale_price'     => $old_sale_price,
        'price'          => $old_price,
        'stock_status'   => $old_stock_status,
        'stock_quantity' => $old_stock_qty,
        'categories'     => $old_cat_names,
        'tags'           => $old_tag_names,
    ];
}


function wc_log_compare_after_save($product) {
    if (!$product || !$product->get_id()) return;

    $id = $product->get_id();
    if (!empty($GLOBALS['wc_pa_adjustment_products'][$id]) || wc_log_pa_stock_in_progress()) {
        unset($GLOBALS['wc_product_snapshots'][$id], $GLOBALS['wc_pa_stock_before'][$id]);
        return;
    }
    $before = $GLOBALS['wc_product_snapshots'][$id] ?? null;
    $after  = wc_collect_product_state($product);
    unset($GLOBALS['wc_product_snapshots'][$id]);
    unset($GLOBALS['wc_pa_stock_before'][$id]);

    $user = wp_get_current_user();
    $username = ($user && $user->exists()) ? $user->user_login : 'system';
    $action = $before ? 'Обновление' : 'Создание';

    $changes = wc_diff_product_state($before, $after);

    // Подавление дублей складских изменений
    $context = wc_detect_context_for_product($id);
    if ($context !== 'purchase_invoice'
        && ($context === 'order' || !empty($GLOBALS['wc_suppress_after_save'][$id]))) {
        $changes = wc_filter_out_stock_changes($changes);
    }
    if ($action === 'Обновление' && empty($changes)) return;

    $lines = [];
    foreach ($changes as $label => $pair) {
        [$old, $new] = $pair;
        $lines[] = sprintf('%s: "%s" → "%s"', $label, wc_stringify($old), wc_stringify($new));
    }
    $summary = $lines ? ' | Изменения: ' . implode('; ', $lines) : '';
    // At invoice posting the invoice details are known. During product creation
    // from the invoice modal there may be no saved invoice yet.
    if ($context === 'purchase_invoice' && !empty($GLOBALS['wc_pa_invoice_logging'])) {
        $invoice = $GLOBALS['wc_pa_invoice_logging'];

        $summary .= sprintf(
            ' | Накладная №%s от %s [invoice_id:%d]',
            wc_stringify($invoice['number']),
            mysql2date('d.m.Y', $invoice['date']),
            (int) $invoice['id']
        );
    }

    $log_entry = sprintf(
        "[%s] %s товара #%d (%s) пользователем %s | Способ: %s%s\n",
        wp_date("Y-m-d H:i:s"),
        $action,
        $id,
        $after['name'],
        $username,
        wc_context_label($context),
        $summary
    );

    wc_log_write_or_buffer($log_entry);
}

// ======================================================
//  УДАЛЕНИЕ
// ======================================================

function log_wc_product_delete($post_id) {
    if (get_post_type($post_id) !== 'product') return;
    $user = wp_get_current_user();
    $username = ($user && $user->exists()) ? $user->user_login : 'system';
    $title = get_the_title($post_id) ?: '(без названия)';
    $context = wc_detect_context_for_product($post_id);

    $log_entry = sprintf(
        "[%s] Удаление товара #%d (%s) пользователем %s | Способ: %s\n",
        wp_date("Y-m-d H:i:s"),
        $post_id,
        $title,
        $username,
        wc_context_label($context)
    );

    wc_write_product_log($log_entry);
}

// ======================================================
//  ЗАКАЗЫ
// ======================================================

function wc_log_pa_stock_in_progress(): bool {
    return class_exists('PLNT_PA_Reservations') && method_exists('PLNT_PA_Reservations','stock_update_in_progress') && PLNT_PA_Reservations::stock_update_in_progress();
}

/** Native admin line adjustment has no reduce_order_item_stock event. */
function wc_log_native_adjust_before($prevent, $item, $qty) {
    if (!$prevent && $item instanceof WC_Order_Item_Product && $item->get_id()) {
        $old = (float)$item->get_meta('_reduced_stock', true);
        $target = (float)$qty === -1.0 ? (float)$item->get_quantity() : (float)$qty;
        $product = $item->get_product();
        if ($product && $old !== $target) {
            $GLOBALS['wc_pa_native_adjust'][$item->get_id()] = ['old'=>$old,'pid'=>$product->get_id()];
            $GLOBALS['wc_pa_native_adjust_product'][$product->get_id()] = true;
        }
    }
    return $prevent;
}
function wc_log_native_adjust_after($item): void {
    if (!$item instanceof WC_Order_Item_Product || !isset($GLOBALS['wc_pa_native_adjust'][$item->get_id()])) { return; }
    $before = $GLOBALS['wc_pa_native_adjust'][$item->get_id()];
    unset($GLOBALS['wc_pa_native_adjust'][$item->get_id()], $GLOBALS['wc_pa_native_adjust_product'][$before['pid']]);
    $delta = $before['old'] - (float)$item->get_meta('_reduced_stock', true);
    if ($delta) { wc_log_order_item_stock_movement($item, $item->get_order(), $delta); }
}

function wc_log_order_actual_event($product_id, $order_id, $before, $after, $status): void {
    if ((float)$before === (float)$after) { return; }
    $product = wc_get_product($product_id); $who = wp_get_current_user();
    $label = $status === 'completed' ? 'Выполнение заказа' : ($status === 'written-off' ? 'Списание товара' : 'Изменение фактического остатка по заказу');
    wc_write_product_log(sprintf("[%s] %s: товар #%d (%s) %+g шт. | Заказ #%d | Фактический остаток: %g → %g шт. | Пользователь: %s\n", wp_date('Y-m-d H:i:s'), $label, $product_id, $product ? $product->get_name() : '—', $after-$before, $order_id, $before, $after, $who && $who->exists() ? $who->user_login : 'system'));
}

function wc_log_order_item_stock_movement($item, $order, $delta) {
    if (!$order instanceof WC_Order || !(float)$delta) return;
    $product = $item->get_product();
    if (!$product) return;
    $pid = $product->get_id();
    $user = wp_get_current_user();
    $username = ($user && $user->exists()) ? $user->user_login : 'system';
    $GLOBALS['wc_suppress_after_save'][$pid] = true;
    wc_write_product_log(sprintf(
        "[%s] Движение остатков (Заказ #%d): товар #%d (%s) %+g шт. пользователем %s | Способ: %s\n",
        wp_date('Y-m-d H:i:s'), $order->get_id(), $pid, $product->get_name(), $delta, $username, wc_context_label('order')
    ));
}

/** Совместимость с WooCommerce до появления события отдельной позиции. */
function wc_log_order_stock_movement($order, $mode) {
    if (!$order instanceof WC_Order) return;
    foreach ($order->get_items('line_item') as $item) {
        $qty = (float)$item->get_meta('_reduced_stock', true);
        if ($qty > 0) wc_log_order_item_stock_movement($item, $order, $mode === 'restore' ? $qty : -$qty);
    }
}

/** Record reservation changes even when free WooCommerce stock stays unchanged. */
function wc_log_reservation_event($type, $product_id, $order_id, $quantity, $invoice_item_id = 0, $details = []) {
    if (!(float)$quantity) { return; }
    $product = wc_get_product($product_id);
    $name = $product ? $product->get_name() : '—';
    $who = wp_get_current_user();
    $user = $who && $who->exists() ? $who->user_login : 'system';
    $labels = [
        'invoice' => 'Поступление под заказы',
        'ensure' => 'Обеспечение заказа',
        'stock_reserve' => 'Изменение резерва со склада',
        'release' => 'Возврат запаса под заказы на свободный склад',
        'cancel' => 'Отмена закупки под заказ',
    ];
    $label = $labels[$type] ?? 'Изменение количества под заказ';
    $extra = '';
    if ($invoice_item_id) {
        global $wpdb;
        $invoices = $wpdb->prefix . 'plnt_pa_invoices';
        $items = $wpdb->prefix . 'plnt_pa_invoice_items';
        $invoice = $wpdb->get_row($wpdb->prepare(
            "SELECT i.id,i.invoice_number,i.invoice_date FROM {$invoices} i INNER JOIN {$items} ii ON ii.invoice_id=i.id WHERE ii.id=%d",
            $invoice_item_id
        ));
        if ($invoice) {
            $extra = ' | Накладная №' . $invoice->invoice_number . ' от ' . date_i18n('d.m.Y', strtotime($invoice->invoice_date));
            $extra .= ' [invoice_id:' . (int) $invoice->id . ']';
        }
    }
    if ($type === 'ensure') {
        $extra .= sprintf(' | Запас под заказы: %g → %g шт. | Под заказ по позиции: %g → %g шт. | В резерве по позиции: %g → %g шт. | Остаток WooCommerce не изменился', $details['allocated_before'], $details['allocated_after'], $details['old'], $details['new'], $details['reduced_before'], $details['reduced_after']);
    } elseif ($type === 'invoice' && isset($details['allocated_before'], $details['allocated_after'])) {
        $extra .= sprintf(' | Запас под заказы: %g → %g шт.', $details['allocated_before'], $details['allocated_after']);
    } elseif ($type === 'stock_reserve' && isset($details['reduced_before'], $details['reduced_after'])) {
        $extra .= ' | В резерве: ' . $details['reduced_before'] . ' → ' . $details['reduced_after'] . ' шт. | Изменение остатка WooCommerce: ' . sprintf('%+g', -$quantity) . ' шт.';
    } elseif ($type === 'release' && isset($details['allocated_before'], $details['allocated_after'])) {
        $extra .= ' | Запас под заказы: ' . $details['allocated_before'] . ' → ' . $details['allocated_after'] . ' шт. | Изменение остатка WooCommerce: ' . sprintf('%+g', -$quantity) . ' шт.';
    } elseif (is_array($details) && isset($details['old'], $details['new'])) {
        $extra .= ' | Под заказ: ' . $details['old'] . ' → ' . $details['new'] . ' шт.';
        if (isset($details['reduced_before'])) {
            // Stock and allocated changes have their own events.
        } elseif (isset($details['stock_before'], $details['stock_after'])) {
            $extra .= ' | Свободный остаток: ' . $details['stock_before'] . ' → ' . $details['stock_after'] . ' шт.';
        } elseif (isset($details['stock_change'])) {
            $extra .= ' | Изменение свободного остатка: ' . sprintf('%+g', $details['stock_change']) . ' шт.';
        }
    }
    wc_write_product_log(sprintf(
        "[%s] %s: товар #%d (%s) %+g шт.%s%s | Пользователь: %s\n",
        wp_date('Y-m-d H:i:s'), $label, (int) $product_id, $name, (float) $quantity, $order_id ? ' | Заказ #' . (int)$order_id : '', $extra, $user
    ));
}

/** Opening data is emitted by the accounting plugin only after commit. */
function wc_log_pa_opening_committed($product_id, $event): void {
    if (isset($event['old_qty'], $event['old_amount'], $event['old_date']) && (float)$event['old_qty']===(float)$event['qty'] && (float)$event['old_amount']===(float)$event['amount'] && $event['old_date']===$event['date']) { return; }
    $product = wc_get_product($product_id);
    $who = wp_get_current_user();
    $user = $who && $who->exists() ? $who->user_login : 'system';
    $name = $product ? $product->get_name() : '—';
    $clean = static function($value) { return trim(preg_replace('/[\r\n]+/u', ' ', (string) $value)); };
    $old_qty = isset($event['old_qty']) ? (string) $event['old_qty'] : '—';
    $old_amount = isset($event['old_amount']) ? (string) $event['old_amount'] : '—';
    wc_write_product_log(sprintf(
        "[%s] Начальный остаток: товар #%d (%s) | %s от %s | Количество: %s → %g шт. | %s: %s → %g ₽ | Пользователь: %s\n",
        wp_date('Y-m-d H:i:s'), (int) $product_id, $clean($name), !empty($event['preparation']) ? 'Подготовительный' : 'Основной', mysql2date('d.m.Y', $event['date']), $old_qty, $event['qty'], !empty($event['preparation']) ? 'Стоимость справочно' : 'Учётная стоимость', $old_amount, $event['amount'], $clean($user)
    ));
}

/** Explicit correction events; ordinary Woo stock snapshots are suppressed only for these products. */
function wc_log_adjustment_started($id, $products): void {
    $GLOBALS['wc_pa_adjustment_id'] = (int) $id;
    $GLOBALS['wc_pa_adjustment_products'] = array_fill_keys(array_map('intval', $products), true);
}
function wc_log_adjustment_clear($id): void {
    if ((int) ($GLOBALS['wc_pa_adjustment_id'] ?? 0) !== (int) $id) return;
    unset($GLOBALS['wc_pa_adjustment_id'], $GLOBALS['wc_pa_adjustment_products']);
}
function wc_log_adjustment_committed($id, $date, $reason, $entries): void {
    wc_log_adjustment_clear($id);
    $who = wp_get_current_user();
    $user = $who && $who->exists() ? $who->user_login : 'system';
    $clean = static function($value) { return trim(preg_replace('/[\r\n]+/u', ' ', (string) $value)); };
    $labels = ['surplus'=>'Оприходование излишка', 'transfer_out'=>'Пересорт — выбытие', 'transfer_in'=>'Пересорт — поступление', 'woo'=>'Корректировка WooCommerce'];
    foreach ($entries as $r) {
        $other = !empty($r['other_id']) ? ' | Связанный товар #' . (int) $r['other_id'] : '';
        $actual = isset($r['actual_before'], $r['actual_after']) ? sprintf(' | Фактический остаток: %g → %g шт.', $r['actual_before'], $r['actual_after']) : '';
        $valuation = array_key_exists('valuation_enabled', $r) && !$r['valuation_enabled'] ? '— (не рассчитывается)' : sprintf('%.4f → %.4f ₽', $r['amount_before'], $r['amount_after']);
        if (!wc_write_product_log(sprintf(
            "[%s] Корректировка остатков: товар #%d (%s) | Способ: %s | Корректировка №%d от %s [adjustment_id:%d] | WooCommerce: %g → %g шт. | Учётный остаток: %g → %g шт.%s | Учётная стоимость: %s%s | Причина: %s | Пользователь: %s\n",
            wp_date('Y-m-d H:i:s'), (int) $r['product_id'], $clean($r['name']), $labels[$r['type']] ?? 'Корректировка', (int) $id, mysql2date('d.m.Y', $date), (int) $id, $r['woo_before'], $r['woo_after'], $r['qty_before'], $r['qty_after'], $actual, $valuation, $other, $clean($reason), $clean($user)
        ))) {
            throw new RuntimeException('Не удалось записать лог корректировки #' . (int) $id);
        }
    }
}

/** Escaped text with a safe admin link; internal invoice ID stays invisible. */
function wc_render_product_log_text($text) {
    $html = esc_html($text);
    if (preg_match('/\s*\[adjustment_id:(\d+)\]/', $html, $adjustment)) {
        $html = str_replace($adjustment[0], '', $html);
        $url = add_query_arg(['page' => 'plnt-pa-adjustments', 'id' => (int) $adjustment[1]], admin_url('admin.php'));
        return preg_replace('/Корректировка №(\d+) от (\d{2}\.\d{2}\.\d{4})/u', '<a href="' . esc_url($url) . '">Корректировка №$1</a> от $2', $html, 1);
    }
    if (!preg_match('/\s*\[invoice_id:(\d+)\]/', $html, $match)
        && !preg_match('/Накладная №[^|]+? от \d{2}\.\d{2}\.\d{4}(\s*\(ID (\d+)\))/', $html, $legacy)) return $html;
    if (empty($match)) $match = [$legacy[1], $legacy[2]];
    $id = (int) $match[1];
    $html = str_replace($match[0], '', $html);
    $url = add_query_arg(['page' => 'plnt-pa-edit', 'id' => $id], admin_url('admin.php'));
    return preg_replace('/Накладная №([^|]+?) от (\d{2}\.\d{2}\.\d{4})/u',
        '<a href="' . esc_url($url) . '">Накладная №$1</a> от $2', $html, 1);
}

// ======================================================
//  ВСПОМОГАТЕЛЬНЫЕ
// ======================================================

function wc_collect_product_state(WC_Product $product) {
    static $term_cache = [];

    $get_terms_cached = function($ids) use (&$term_cache) {
        $key = implode(',', (array)$ids);
        if (isset($term_cache[$key])) return $term_cache[$key];
        $names = [];
        foreach ((array)$ids as $tid) {
            $term = get_term($tid);
            if ($term && !is_wp_error($term)) $names[] = $term->name;
        }
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $term_cache[$key] = $names;
    };

    return [
        'name'           => $product->get_name(),
        'regular_price'  => $product->get_regular_price(),
        'sale_price'     => $product->get_sale_price(),
        'price'          => $product->get_price(),
        'stock_status'   => $product->get_stock_status(),
        'stock_quantity' => $product->get_stock_quantity(),
        'categories'     => $get_terms_cached($product->get_category_ids()),
        'tags'           => $get_terms_cached($product->get_tag_ids()),
    ];
}

function wc_diff_product_state($before, $after) {
    $diff = [];
    if (!$before) {
        foreach ($after as $k => $v) {
            if (wc_has_meaningful_value($v)) $diff[wc_label($k)] = ['', $v];
        }
        return $diff;
    }
    foreach ($after as $k => $new) {
        $old = $before[$k] ?? null;
        if (is_array($new) || is_array($old)) {
            $oldStr = implode(', ', (array)$old);
            $newStr = implode(', ', (array)$new);
            if ($oldStr !== $newStr) $diff[wc_label($k)] = [$oldStr, $newStr];
        } elseif ((string)$old !== (string)$new) {
            $diff[wc_label($k)] = [$old, $new];
        }
    }
    return $diff;
}

function wc_filter_out_stock_changes($changes) {
    $stock = ['Статус наличия', 'Остаток на складе'];
    foreach ($stock as $s) unset($changes[$s]);
    return $changes;
}

function wc_label($key) {
    return [
        'name'           => 'Название',
        'regular_price'  => 'Базовая цена (regular)',
        'sale_price'     => 'Цена со скидкой (sale)',
        'price'          => 'Текущая цена (price)',
        'stock_status'   => 'Статус наличия',
        'stock_quantity' => 'Остаток на складе',
        'categories'     => 'Категории',
        'tags'           => 'Метки',
    ][$key] ?? $key;
}

function wc_stringify($v) {
    if (is_array($v)) return implode(', ', $v);
    if ($v === null || $v === '') return '—';
    return (string)$v;
}

function wc_has_meaningful_value($v) {
    return is_array($v) ? !empty($v) : !($v === null || $v === '');
}

function wc_detect_context_for_product($id) {
    if (!empty($GLOBALS['wc_pa_native_adjust_product'][$id])) { return 'order'; }

    if (!empty($GLOBALS['wc_pa_invoice_logging'])) {
        return 'purchase_invoice';
    }

    if (wp_doing_ajax() && isset($_POST['action'])) {

        $action = sanitize_key(wp_unslash($_POST['action']));

        // Экспресс-создание товара из накладной.
        if ($action === 'plnt_express_create_product') {

            $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce'])
                ? sanitize_text_field(wp_unslash($_POST['nonce']))
                : '';

            if (wp_verify_nonce($nonce, 'plnt_express_product_invoice')) {
                return 'purchase_invoice';
            }
        }
    }

    if (!empty($GLOBALS['wc_context_per_id'][$id])) {
        return $GLOBALS['wc_context_per_id'][$id];
    }

    return $GLOBALS['wc_change_context'] ?? 'manual';
}

function wc_context_label($ctx) {
    return [
        'manual' => 'Вручную',
        'import' => 'Импорт',
        'order'  => 'Заказ',
        'purchase_invoice' => 'Накладная',
    ][$ctx] ?? 'Вручную';
}


/**
 * Запись лога с ротацией по дате
 */
function wc_write_product_log($text) {
    $log_dir  = WP_CONTENT_DIR . '/product-logs';
    $log_file = $log_dir . '/product-change-log-' . wp_date('Y-m-d') . '.txt';

    if ( ! file_exists($log_dir) ) {
        if ( ! function_exists('wp_mkdir_p') ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! wp_mkdir_p($log_dir) ) {
            error_log('[WC Product Log] Не удалось создать каталог: ' . $log_dir);
            // фолбэк в uploads
            $upload = wp_get_upload_dir();
            if (!empty($upload['basedir'])) {
                $log_dir  = trailingslashit($upload['basedir']) . 'product-logs';
                $log_file = $log_dir . '/product-change-log-' . wp_date('Y-m-d') . '.txt';
                if ( ! file_exists($log_dir) && ! wp_mkdir_p($log_dir) ) {
                    error_log('[WC Product Log] Не удалось создать uploads каталог: ' . $log_dir);
                    if (function_exists('wc_get_logger')) {
                        $logger = wc_get_logger();
                        $logger->info($text, ['source' => 'product-change-log']);
                        return true;
                    }
                    return false;
                }
            }
        }
    }

    $htaccess = $log_dir . '/.htaccess';
    if ( ! file_exists($htaccess) ) {
        @file_put_contents($htaccess, "<FilesMatch \".*\">\n  Require all denied\n</FilesMatch>\n");
    }

    $ok = @file_put_contents($log_file, $text, FILE_APPEND | LOCK_EX);
    if ($ok === false) {
        error_log('[WC Product Log] Не удалось записать файл: ' . $log_file);
        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->info($text, ['source' => 'product-change-log']);
            return true;
        }
        return false;
    }
    return true;
}

/* ======================================================
 * ВЫВОД ЛОГОВ В АДМИНКЕ
 * ====================================================== */

add_action('admin_menu', function () {
    add_submenu_page(
        'woocommerce',
        'Логи товаров',
        'Логи товаров',
        'manage_woocommerce',
        'wc-product-change-logs',
        'wc_product_change_logs_admin_page'
    );
});


function wc_get_product_log_files() {

    $log_dir = WP_CONTENT_DIR . '/product-logs';

    if (!is_dir($log_dir)) {
        return [];
    }

    $files = glob($log_dir . '/product-change-log-*.txt');

    if (!$files) {
        return [];
    }

    rsort($files, SORT_NATURAL);

    return $files;
}


/**
 * Поиск логов по названию товара
 * во всех файлах.
 */
function wc_get_product_logs_by_name($search) {

    $search = trim((string) $search);

    if ($search === '') {
        return [];
    }

    $result = [];

    foreach (wc_get_product_log_files() as $file) {

        $lines = file(
            $file,
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
        );

        if (!$lines) {
            continue;
        }

        $lines = array_reverse($lines);

        foreach ($lines as $line) {

            /*
             * Ищем название без учета регистра.
             */
            if (mb_stripos($line, $search) !== false) {
                $result[] = $line;
            }
        }
    }

    return $result;
}


function wc_product_change_logs_admin_page() {

    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }

    $log_dir = WP_CONTENT_DIR . '/product-logs';

    $date = isset($_GET['log_date'])
        ? sanitize_text_field(wp_unslash($_GET['log_date']))
        : wp_date('Y-m-d');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = wp_date('Y-m-d');
    }

    $product_search = isset($_GET['product_search'])
        ? sanitize_text_field(wp_unslash($_GET['product_search']))
        : '';

    ?>
    <div class="wrap">

        <h1>Логи изменений товаров</h1>

        <form
            method="get"
            style="display:flex; align-items:flex-end; gap:20px; margin-bottom:20px;"
        >

            <input
                type="hidden"
                name="page"
                value="wc-product-change-logs"
            >

            <div>
                <label
                    for="wc-log-date"
                    style="display:block; margin-bottom:5px;"
                >
                    Дата
                </label>

                <input
                    id="wc-log-date"
                    type="date"
                    name="log_date"
                    value="<?php echo esc_attr($date); ?>"
                >
            </div>

            <div>
                <label
                    for="wc-log-product-search"
                    style="display:block; margin-bottom:5px;"
                >
                    Товар
                </label>

                <input
                    id="wc-log-product-search"
                    type="search"
                    name="product_search"
                    value="<?php echo esc_attr($product_search); ?>"
                    placeholder="Например, Монстера"
                    style="width:320px;"
                >
            </div>

            <div>
                <?php
                submit_button(
                    'Показать',
                    'secondary',
                    '',
                    false
                );
                ?>
            </div>

            <?php if ($product_search !== '') : ?>

                <div>
                    <a
                        href="<?php echo esc_url(
                            admin_url('admin.php?page=wc-product-change-logs')
                        ); ?>"
                        class="button"
                    >
                        Сбросить поиск
                    </a>
                </div>

            <?php endif; ?>

        </form>


        <?php

        if ($product_search !== '') {

            /*
             * Есть поиск по товару —
             * ищем по всем дням.
             */
            $lines = wc_get_product_logs_by_name($product_search);

            echo '<p>';
            echo 'Поиск по товару: <strong>' . esc_html($product_search) . '</strong>';
            echo ' — за все дни';
            echo '</p>';

        } else {

            /*
             * Нет поиска —
             * показываем выбранный день.
             */
            $log_file = $log_dir . '/product-change-log-' . $date . '.txt';

            if (!file_exists($log_file)) {
                echo '<p>За эту дату логов нет.</p>';
                echo '</div>';
                return;
            }

            $lines = file(
                $log_file,
                FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
            );

            if ($lines) {
                $lines = array_reverse($lines);
            }

            echo '<p>';
            echo 'Логи за <strong>' . esc_html($date) . '</strong>';
            echo '</p>';
        }


        if (!$lines) {

            echo '<p>';

            if ($product_search !== '') {
                echo 'По этому названию ничего не найдено.';
            } else {
                echo 'Лог пуст.';
            }

            echo '</p>';
            echo '</div>';

            return;
        }

        ?>


        <table class="widefat striped">

            <thead>
                <tr>
                    <th style="width:170px;">
                        Время
                    </th>

                    <th>
                        Запись
                    </th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($lines as $line) : ?>

                <?php

                $time = '';
                $text = $line;

                if (
                    preg_match(
                        '/^\[([^\]]+)\]\s*(.*)$/',
                        $line,
                        $matches
                    )
                ) {
                    $time = $matches[1];
                    $text = $matches[2];
                }

                ?>

                <tr>

                    <td>
                        <?php echo esc_html($time); ?>
                    </td>

                    <td>
                        <?php echo wp_kses_post(wc_render_product_log_text($text)); ?>
                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>
    <?php
}

/* ======================================================
 * ИСТОРИЯ ИЗМЕНЕНИЙ НА СТРАНИЦЕ РЕДАКТИРОВАНИЯ ТОВАРА
 * ====================================================== */

add_action('add_meta_boxes_product', 'wc_product_change_logs_add_metabox');

function wc_product_change_logs_add_metabox() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }

    add_meta_box(
        'wc-product-change-history',
        'История изменений товара',
        'wc_product_change_logs_render_metabox',
        'product',
        'normal',
        'default'
    );
}

/**
 * Читает логи по ID товара за все даты, начиная с новых.
 * ID извлекается из служебной части записи, а не из названия товара.
 * Возвращает не более $limit + 1 записей для постраничного вывода.
 */
function wc_get_product_logs_by_id($product_id, $offset = 0, $limit = 25) {
    $product_id = absint($product_id);
    $offset     = max(0, (int) $offset);
    $limit      = max(1, min(100, (int) $limit));

    if (!$product_id) {
        return [];
    }

    // Форматы, которые записываются в этом файле:
    // "Обновление товара #123 (...)" и
    // "Движение остатков (Заказ #456): товар #123 (...)".
    $pattern = '~^\[[^\]]+\]\s*[^|]*?\b(?:товара|товар)\s*#' . $product_id . '\s*\(~ui';

    $result  = [];
    $skipped = 0;

    foreach (wc_get_product_log_files() as $file) {
        if (!is_readable($file)) {
            continue;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            continue;
        }

        // Внутри каждого файла записи идут от старых к новым.
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (!preg_match($pattern, $lines[$i])) {
                continue;
            }

            if ($skipped < $offset) {
                $skipped++;
                continue;
            }

            $result[] = $lines[$i];

            if (count($result) > $limit) {
                break 2;
            }
        }
    }

    return $result;
}

function wc_product_change_logs_render_metabox($post) {
    if (!current_user_can('manage_woocommerce') || !current_user_can('edit_post', $post->ID)) {
        return;
    }

    $per_page = 25;
    $page     = isset($_GET['wc_history_page'])
        ? max(1, absint(wp_unslash($_GET['wc_history_page'])))
        : 1;

    $lines    = wc_get_product_logs_by_id($post->ID, ($page - 1) * $per_page, $per_page);
    $has_next = count($lines) > $per_page;

    if ($has_next) {
        array_pop($lines);
    }

    if (!$lines) {
        echo '<p>Записей об изменениях этого товара нет.</p>';
        return;
    }

    echo '<p>Записи по ID товара за все даты, включая изменения названия и движения остатков по заказам.</p>';
    echo '<table class="widefat striped">';
    echo '<thead><tr><th style="width: 160px;">Дата и время</th><th>Запись</th></tr></thead>';
    echo '<tbody>';

    foreach ($lines as $line) {
        $time = '';
        $text = $line;

        if (preg_match('/^\[([^\]]+)\]\s*(.*)$/u', $line, $matches)) {
            $time = $matches[1];
            $text = $matches[2];
        }

        echo '<tr>';
        echo '<td>' . esc_html($time) . '</td>';
        echo '<td>' . wp_kses_post(wc_render_product_log_text($text)) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    if ($page > 1 || $has_next) {
        $edit_url = get_edit_post_link($post->ID, 'raw');

        echo '<p style="display: flex; align-items: center; gap: 12px; margin-top: 12px;">';

        if ($page > 1) {
            $prev_url = add_query_arg('wc_history_page', $page - 1, $edit_url);
            echo '<a class="button" href="' . esc_url($prev_url . '#wc-product-change-history') . '">← Новые записи</a>';
        }

        echo '<span>Страница ' . esc_html($page) . '</span>';

        if ($has_next) {
            $next_url = add_query_arg('wc_history_page', $page + 1, $edit_url);
            echo '<a class="button" href="' . esc_url($next_url . '#wc-product-change-history') . '">Старые записи →</a>';
        }

        echo '</p>';
    }
}
