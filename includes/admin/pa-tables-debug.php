<?php
/** Plantis — просмотр таблиц закупок и себестоимости (только чтение). */
if (!defined('ABSPATH')) exit;

add_action('admin_init', function () {
    if (!isset($_GET['plnt_pa_table'])) return;
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }

    global $wpdb;

    // Разрешены только таблицы плагина. Имена из GET в SQL не передаются.
    $tables = [
        'suppliers'             => ['Контрагенты', 'id'],
        'invoices'              => ['Накладные', 'id'],
        'invoice_items'         => ['Позиции накладных', 'id'],
        'ledger'                => ['Учётные движения', 'id'],
        'balances'              => ['Учётные и фактические остатки', 'product_id'],
        'closings'              => ['Закрытия месяцев', 'period'],
        'adjustments'           => ['Корректировки', 'id'],
        'reservations'          => ['Под заказ', 'id'],
        'reservation_movements' => ['Движения резервов и запаса под заказы', 'id'],
    ];

    $get = static function ($key) {
        return isset($_GET[$key]) && is_string($_GET[$key])
            ? trim(wp_unslash($_GET[$key])) : '';
    };

    $key = $get('plnt_pa_table');
    if (!isset($tables[$key])) {
        wp_die('Неизвестная таблица.', '', ['response' => 400]);
    }

    [$title, $sort] = $tables[$key];
    $table = $wpdb->prefix . 'plnt_pa_' . $key;
    // Префикс WordPress и суффикс из белого списка.
    $sql_table = '`' . str_replace('`', '``', $table) . '`';

    $schema = $wpdb->get_results("SHOW COLUMNS FROM {$sql_table}", ARRAY_A);
    if ($wpdb->last_error || !$schema) {
        wp_die('Не удалось прочитать структуру таблицы: ' . esc_html($wpdb->last_error), '', ['response' => 500]);
    }
    $columns = array_column($schema, 'Field');

    $filter_labels = [
        'id' => 'ID записи', 'product_id' => 'ID товара',
        'order_id' => 'ID заказа', 'order_item_id' => 'ID позиции заказа',
        'invoice_id' => 'ID накладной', 'invoice_item_id' => 'ID позиции накладной',
        'supplier_id' => 'ID контрагента', 'reservation_id' => 'ID резерва',
        'adjustment_id' => 'ID корректировки', 'period' => 'Период (ГГГГ-ММ)',
        'status' => 'Статус', 'movement_type' => 'Тип движения',
        'kind' => 'Вид корректировки', 'invoice_date' => 'Дата накладной (ГГГГ-ММ-ДД)',
        'effective_date' => 'Учётная дата (ГГГГ-ММ-ДД)',
    ];
    $filters = array_intersect_key($filter_labels, array_fill_keys($columns, true));
    $where = []; $params = []; $active = [];

    foreach ($filter_labels as $field => $label) {
        $value = $get($field);
        if ($value === '') continue;
        if (!isset($filters[$field])) {
            wp_die('Этот фильтр недоступен для таблицы: ' . esc_html($field), '', ['response' => 400]);
        }
        if ($field === 'id' || substr($field, -3) === '_id') {
            if (!ctype_digit($value) || (int)$value < 1 || (string)(int)$value !== ltrim($value, '0')) {
                wp_die('Некорректный ID: ' . esc_html($field), '', ['response' => 400]);
            }
            $where[] = "`{$field}` = %d";
            $params[] = (int)$value;
        } else {
            $where[] = "`{$field}` = %s";
            $params[] = $value;
        }
        $active[$field] = $value;
    }

    $condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $query = static function ($sql, $args) use ($wpdb) {
        return $args ? $wpdb->prepare($sql, $args) : $sql;
    };
    $total = (int)$wpdb->get_var($query("SELECT COUNT(*) FROM {$sql_table}{$condition}", $params));
    if ($wpdb->last_error) wp_die(esc_html($wpdb->last_error), '', ['response' => 500]);

    $per_page = 100;
    $pages = max(1, (int)ceil($total / $per_page));
    $page = min($pages, max(1, (int)$get('pg')));
    $offset = ($page - 1) * $per_page;
    $rows = $wpdb->get_results($query(
        "SELECT * FROM {$sql_table}{$condition} ORDER BY `{$sort}` DESC LIMIT %d OFFSET %d",
        array_merge($params, [$per_page, $offset])
    ), ARRAY_A);
    if ($wpdb->last_error) wp_die(esc_html($wpdb->last_error), '', ['response' => 500]);

    $url = static function ($name, $args = []) {
        return add_query_arg(array_merge(['plnt_pa_table' => $name], $args), admin_url('admin.php'));
    };
    $linked_fields = [
        'supplier_id' => ['suppliers', 'id'],
        'invoice_id' => ['invoices', 'id'],
        'invoice_item_id' => ['invoice_items', 'id'],
        'reservation_id' => ['reservations', 'id'],
        'adjustment_id' => ['adjustments', 'id'],
    ];

    ob_start();
    ?>
    <style>
        body { max-width: none !important; }
        .pa-db-nav, .pa-db-filters, .pa-db-pages { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; margin: 16px 0; }
        .pa-db-nav a, .pa-db-pages a { display: inline-block; padding: 6px 10px; border: 1px solid #dcdcde; text-decoration: none; border-radius: 3px; }
        .pa-db-nav a.active { background: #2271b1; color: #fff; border-color: #2271b1; }
        .pa-db-filters label { display: flex; flex-direction: column; gap: 4px; font-size: 12px; }
        .pa-db-filters input { width: 140px; padding: 6px; border: 1px solid #8c8f94; border-radius: 3px; }
        .pa-db-scroll { overflow: auto; }
        .pa-db-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .pa-db-table th, .pa-db-table td { border: 1px solid #dcdcde; padding: 8px 10px; text-align: left; vertical-align: top; white-space: nowrap; }
        .pa-db-table th { background: #f0f0f1; }
        .pa-db-table tbody tr:nth-child(even) { background: #f6f7f7; }
        .pa-db-table pre { white-space: pre-wrap; overflow-wrap: anywhere; min-width: 220px; max-width: 600px; margin: 4px 0; }
        .pa-db-table details { min-width: 110px; }
        .pa-db-null { color: #646970; }
        .pa-db-pos { color: #008a20; }
        .pa-db-neg { color: #d63638; }
    </style>
    <h1><?php echo esc_html($title); ?></h1>
    <p><code><?php echo esc_html($table); ?></code> — только чтение.</p>

    <nav class="pa-db-nav">
        <?php foreach ($tables as $name => $info): ?>
            <?php $carry = isset($active['product_id']) && in_array($name, ['invoice_items','ledger','balances','reservations','reservation_movements'], true) ? ['product_id' => $active['product_id']] : []; ?>
            <a class="<?php echo $name === $key ? 'active' : ''; ?>" href="<?php echo esc_url($url($name, $name === $key ? $active : $carry)); ?>"><?php echo esc_html($name); ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (isset($active['product_id']) && function_exists('wc_get_product')): ?>
        <?php $product = wc_get_product((int)$active['product_id']); ?>
        <?php if ($product): ?>
            <h2><a href="<?php echo esc_url(get_edit_post_link($product->get_id(), 'raw')); ?>">#<?php echo esc_html($product->get_id() . ' — ' . $product->get_name()); ?></a></h2>
            <p><a href="<?php echo esc_url(admin_url('admin.php?plnt_orders_debug=' . $product->get_id())); ?>">Диагностика заказов товара</a></p>
        <?php endif; ?>
    <?php endif; ?>

    <form class="pa-db-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
        <input type="hidden" name="plnt_pa_table" value="<?php echo esc_attr($key); ?>">
        <?php foreach ($filters as $field => $label): ?>
            <label><?php echo esc_html($label); ?>
                <input type="text" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($active[$field] ?? ''); ?>">
            </label>
        <?php endforeach; ?>
        <button type="submit" class="button">Фильтровать</button>
        <a href="<?php echo esc_url($url($key)); ?>">Сбросить</a>
    </form>

    <p>Найдено записей: <strong><?php echo esc_html($total); ?></strong>. <?php echo esc_html($total ? ($offset + 1) . '–' . ($offset + count($rows)) : '0'); ?>. Страница <?php echo esc_html($page . ' из ' . $pages); ?>.</p>

    <div class="pa-db-scroll">
        <table class="pa-db-table">
            <thead><tr>
                <?php foreach ($columns as $column): ?><th><?php echo esc_html($column); ?></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($columns as $column): ?>
                            <?php
                            $value = $row[$column];
                            $link = '';
                            if (isset($linked_fields[$column]) && (int)$value > 0) {
                                [$target, $field] = $linked_fields[$column];
                                $link = $url($target, [$field => (int)$value]);
                            } elseif ($column === 'product_id' && (int)$value > 0) {
                                $link = $url('ledger', ['product_id' => (int)$value]);
                            } elseif ($column === 'order_id' && (int)$value > 0 && function_exists('wc_get_order')) {
                                $order = wc_get_order((int)$value);
                                if ($order) $link = $order->get_edit_order_url();
                            }
                            $class = '';
                            if (in_array($column, ['quantity','amount','actual_quantity','allocated_delta','reserved_delta'], true) && is_numeric($value)) {
                                $class = (float)$value < 0 ? 'pa-db-neg' : ((float)$value > 0 ? 'pa-db-pos' : '');
                            }
                            ?>
                            <td class="<?php echo esc_attr($class); ?>">
                                <?php if ($value === null): ?>
                                    <span class="pa-db-null">NULL</span>
                                <?php elseif ($link): ?>
                                    <a href="<?php echo esc_url($link); ?>"><?php echo esc_html($value); ?></a>
                                <?php elseif (in_array($column, ['items_json','results_json'], true) || strlen((string)$value) > 160): ?>
                                    <details><summary>Посмотреть</summary><pre><?php echo esc_html($value); ?></pre></details>
                                <?php else: ?>
                                    <?php echo esc_html($value); ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="<?php echo esc_attr(count($columns)); ?>">Записей нет.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="pa-db-pages">
            <?php if ($page > 1): ?>
                <a href="<?php echo esc_url($url($key, $active + ['pg' => 1])); ?>">В начало</a>
                <a href="<?php echo esc_url($url($key, $active + ['pg' => $page - 1])); ?>">Назад</a>
            <?php endif; ?>
            <?php if ($page < $pages): ?>
                <a href="<?php echo esc_url($url($key, $active + ['pg' => $page + 1])); ?>">Далее</a>
                <a href="<?php echo esc_url($url($key, $active + ['pg' => $pages])); ?>">В конец</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php
    wp_die(ob_get_clean(), $title, ['response' => 200]);
});
