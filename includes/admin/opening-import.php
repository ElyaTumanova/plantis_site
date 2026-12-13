<?php
/** Служебный ввод начальных остатков Plantis Purchase Accounting 0.1.38. */
if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'plnt_opening_import_register');
add_action('admin_init', 'plnt_opening_import_legacy_url');

function plnt_opening_import_register(): void {
    if (!current_user_can('manage_options') || !current_user_can('manage_woocommerce')) return;
    $hook = add_submenu_page('admin.php', 'Начальные остатки', 'Начальные остатки', 'manage_woocommerce', 'plnt-opening-import', 'plnt_opening_import_render');
    if ($hook) add_action('load-' . $hook, 'plnt_opening_import_page');
}

function plnt_opening_import_legacy_url(): void {
    global $pagenow;
    if ($pagenow !== 'admin.php' || !isset($_GET['plnt_opening_import']) || isset($_GET['page'])) return;
    if (!current_user_can('manage_options') || !current_user_can('manage_woocommerce')) wp_die('Нет доступа', '', ['response'=>403]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') wp_die('Откройте страницу импорта заново.');
    $mode = sanitize_key(wp_unslash($_GET['plnt_opening_import']));
    if (!in_array($mode, ['woo','json'], true)) wp_die('Неизвестный режим');
    wp_safe_redirect(admin_url('admin.php?page=plnt-opening-import&plnt_opening_import=' . $mode));
    exit;
}

function plnt_opening_import_error(int $id): string {
    global $wpdb;
    $product = wc_get_product($id);
    if (!$product || !$product->is_type('simple') || in_array(get_post_status($id), ['trash', 'auto-draft'], true)) return 'Не действующий простой товар';
    if (!current_user_can('edit_post', $id)) return 'Нет прав на товар';
    if (PLNT_PA_Accounting::is_service($id)) return 'Услуга';
    if (!$product->managing_stock()) return 'Управление запасами выключено';
    return '';
}

function plnt_opening_import_rows(string $mode, string $json = ''): array {
    global $wpdb;
    $rows = [];
    if ($mode === 'woo') {
        $ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID");
        if ($wpdb->last_error) throw new RuntimeException('Ошибка получения товаров');
        $orders = PLNT_PA_Accounting::order_quantities(array_map('intval', $ids));
        foreach ($ids as $id) {
            $id = (int) $id;
            $p = wc_get_product($id);
            $qty = $p ? $p->get_stock_quantity('edit') : null;
            $reserve = (float)($orders[$id]['stock_reserved'] ?? 0);
            $error = plnt_opening_import_error($id);
            if (!$error && (!is_numeric($qty) || (float)$qty < 0)) $error = 'Некорректный или отрицательный остаток WooCommerce';
            $rows[] = ['id'=>$id, 'name'=>get_the_title($id), 'woo'=>$qty, 'reserve'=>$reserve, 'qty'=>is_numeric($qty) ? (float)$qty + $reserve : null, 'cost'=>0, 'error'=>$error];
        }
    } else {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !array_is_list($data) || !$data) throw new RuntimeException('Ожидается непустой JSON-массив объектов.');
        foreach ($data as $item) {
            $row = ['id'=>0, 'name'=>'', 'qty'=>null, 'cost'=>null, 'error'=>''];
            if (!is_array($item) || !isset($item['name']) || !is_string($item['name']) || trim($item['name']) === '') {
                $row['error'] = 'Не указано название';
            } else {
                $row['name'] = $item['name'];
                $row['qty'] = $item['quantity'] ?? null;
                $row['cost'] = $item['cost'] ?? null;
                $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status NOT IN ('trash','auto-draft','inherit') AND BINARY post_title = BINARY %s", $row['name']));
                if ($wpdb->last_error) throw new RuntimeException('Ошибка поиска товара');
                if (count($ids) !== 1) $row['error'] = $ids ? 'Несколько товаров с таким названием: ' . implode(', ', $ids) : 'Точное совпадение не найдено';
                else {
                    $row['id'] = (int) $ids[0];
                    $row['error'] = plnt_opening_import_error($row['id']);
                }
            }
            $rows[] = $row;
        }
    }
    $counts = array_count_values(array_filter(array_column($rows, 'id')));
    foreach ($rows as &$row) {
        if ($row['id'] && ($counts[$row['id']] ?? 0) > 1) $row['error'] = 'Товар повторяется в JSON';
        if ($row['error']) continue;
        if (!is_numeric($row['qty']) || !is_numeric($row['cost'])) { $row['error'] = 'Количество и стоимость должны быть числами'; continue; }
        $q = (float) $row['qty']; $a = (float) $row['cost'];
        if (!is_finite($q) || !is_finite($a) || $q < 0 || floor($q) !== $q || $q >= 1e15 || $a < 0 || $a >= 1e16 || ($q == 0 && $a > 0)) { $row['error'] = 'Недопустимое количество или общая стоимость'; continue; }
        $row['qty'] = $q; $row['cost'] = round($a, 4);
        $row['date'] = PLNT_PA_Accounting::opening_date($row['id']);
    }
    unset($row);
    return $rows;
}

function plnt_opening_import_page(): void {
    if (!isset($_GET['plnt_opening_import'])) return;
    if (!current_user_can('manage_options') || !current_user_can('manage_woocommerce')) wp_die('Нет доступа', '', ['response'=>403]);
    $mode = sanitize_key(wp_unslash($_GET['plnt_opening_import']));
    if (!in_array($mode, ['woo','json'], true)) wp_die('Неизвестный режим');
    if (!class_exists('PLNT_PA_Accounting') || !class_exists('PLNT_PA_DB') || !method_exists('PLNT_PA_Accounting', 'require_actual_schema')) wp_die('Требуется активный Plantis Purchase Accounting 0.1.35 или совместимый.');
    // Hidden admin page: provide an explicit title before admin-header.php.
    $GLOBALS['title'] = $mode === 'woo' ? 'Начальные остатки из WooCommerce' : 'Начальные остатки из JSON';
    $url = admin_url('admin.php?page=plnt-opening-import&plnt_opening_import=' . $mode);
    $action = isset($_POST['plnt_action']) ? sanitize_key(wp_unslash($_POST['plnt_action'])) : '';
    $nonce_action = 'plnt_opening_import_' . $mode;
    try {
        PLNT_PA_Accounting::require_actual_schema();
        if (PLNT_PA_Accounting::needs_reset()) throw new RuntimeException('Сначала выполните служебный сброс учётных остатков.');
        if ($mode === 'woo' && !PLNT_PA_Accounting::preparing()) throw new RuntimeException('Импорт WooCommerce с нулевой стоимостью разрешён только до начала финансового учёта.');
        global $wpdb;
        $closed = $wpdb->get_var('SELECT period FROM ' . PLNT_PA_DB::table('closings') . ' LIMIT 1');
        if ($wpdb->last_error || $closed) throw new RuntimeException('Импорт недоступен: есть закрытый месяц или ошибка проверки.');
        if ($action) check_admin_referer($nonce_action);
        if ($action === 'write') {
            $token = sanitize_key(wp_unslash($_POST['token'] ?? ''));
            $key = 'plnt_oi_' . get_current_user_id() . '_' . $token;
            $preview = get_transient($key);
            if (!$preview || $preview['mode'] !== $mode || $preview['prep'] !== PLNT_PA_Accounting::preparing() || $preview['period'] !== PLNT_PA_Accounting::start_period()) throw new RuntimeException('Предпросмотр устарел. Сформируйте заново.');
            $offset = absint($_POST['offset'] ?? 0);
            $out = [];
            $batch = array_slice($preview['rows'], $offset, 20, true);
            $orders = $mode === 'woo' ? PLNT_PA_Accounting::order_quantities(array_column($batch, 'id')) : [];
            foreach ($batch as $index=>$row) {
                if ($row['error']) continue;
                try {
                    $error = plnt_opening_import_error($row['id']);
                    if ($error) throw new RuntimeException($error);
                    $p = wc_get_product($row['id']);
                    if ($mode === 'json' && get_post_field('post_title', $row['id'], 'raw') !== $row['name']) throw new RuntimeException('Название изменилось после проверки');
                    if ($mode === 'json') {
                        $matches = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status NOT IN ('trash','auto-draft','inherit') AND BINARY post_title = BINARY %s", $row['name']));
                        if ($wpdb->last_error || count($matches) !== 1 || (int)$matches[0] !== $row['id']) throw new RuntimeException('Точное совпадение больше не уникально');
                    }
                    if ($mode === 'woo') {
                        $woo = $p->get_stock_quantity('edit');
                        $reserve = (float)($orders[$row['id']]['stock_reserved'] ?? 0);
                        if (!isset($row['woo'], $row['reserve']) || !is_numeric($woo) || (float)$woo !== (float)$row['woo'] || $reserve !== (float)$row['reserve']) throw new RuntimeException('Остаток WooCommerce или резерв изменился; повторите проверку');
                    }
                    PLNT_PA_Accounting::add_opening($row['id'], (float)$row['qty'], (float)$row['cost'], $row['date']);
                    $out[] = ['index'=>$index,'ok'=>true,'message'=>'Записано'];
                } catch (Throwable $e) { $out[] = ['index'=>$index,'ok'=>false,'message'=>$e->getMessage()]; }
            }
            $next = min(count($preview['rows']), $offset+20);
            if ($next >= count($preview['rows'])) delete_transient($key);
            wp_send_json_success(['rows'=>$out,'next'=>$next,'done'=>$next >= count($preview['rows'])]);
        }
        $rows = null;
        $token = null;
        if ($action === 'preview') {
            $rows = plnt_opening_import_rows($mode, $mode === 'json' ? (string)wp_unslash($_POST['json'] ?? '') : '');
            $token = wp_generate_password(24, false, false);
            $token = strtolower($token);
            if (!set_transient('plnt_oi_' . get_current_user_id() . '_' . $token, ['mode'=>$mode,'prep'=>PLNT_PA_Accounting::preparing(),'period'=>PLNT_PA_Accounting::start_period(),'rows'=>$rows], HOUR_IN_SECONDS)) throw new RuntimeException('Не удалось сохранить предпросмотр.');
        }
    } catch (Throwable $e) {
        if ($action === 'write') wp_send_json_error(['message'=>$e->getMessage()]);
        wp_die(esc_html($e->getMessage()));
    }
    $GLOBALS['plnt_opening_import_view'] = compact('mode', 'url', 'nonce_action', 'rows', 'token');
}

function plnt_opening_import_render(): void {
    if (!current_user_can('manage_options') || !current_user_can('manage_woocommerce')) wp_die('Нет доступа', '', ['response'=>403]);
    $view = $GLOBALS['plnt_opening_import_view'] ?? null;
    if (!$view) wp_die('Откройте страницу импорта с указанием режима.');
    ['mode'=>$mode, 'url'=>$url, 'nonce_action'=>$nonce_action, 'rows'=>$rows, 'token'=>$token] = $view;
    echo '<div class="wrap"><h1>' . ($mode === 'woo' ? 'Начальные остатки из WooCommerce' : 'Начальные остатки из JSON') . '</h1>';
    echo '<p>Записывается только начальный учётный остаток. WooCommerce и заказы не изменяются. Существующий начальный остаток заменяется; остальные учётные движения сохраняются. Ограничения плагина на изменение начальных остатков действуют. На время импорта остановите проведение накладных и изменение заказов.</p>';
    if ($mode === 'woo') echo '<p><strong>Внимание:</strong> начальный остаток = остаток WooCommerce + фактический складской резерв в открытых заказах. Обеспеченные закупки не включаются. Стоимость — 0 ₽.</p>';
    else echo '<p>Поля JSON: name — точное название, quantity — количество, cost — общая стоимость всех единиц в рублях (не цена за штуку).</p>';
    echo '<form method="post" action="' . esc_url($url) . '">';
    wp_nonce_field($nonce_action);
    echo '<input type="hidden" name="plnt_action" value="preview">';
    if ($mode === 'json') echo '<textarea name="json" rows="12" class="large-text code" required>' . esc_textarea(wp_unslash($_POST['json'] ?? '')) . '</textarea>';
    submit_button('Проверить и показать отчёт');
    echo '</form>';
    if (is_array($rows)) {
        $valid = count(array_filter($rows, static function($r){return !$r['error'];}));
        echo '<p>Готово к записи: ' . $valid . ' из ' . count($rows) . '.</p><table class="widefat striped"><thead><tr><th>Найденный товар</th><th>Исходное название</th>' . ($mode === 'woo' ? '<th>Остаток WooCommerce</th><th>В резерве</th><th>Начальный остаток</th>' : '<th>Количество</th>') . '<th>Общая стоимость, ₽</th><th>Дата остатка</th><th>Результат</th></tr></thead><tbody>';
        foreach ($rows as $i=>$r) {
            $link = $r['id'] ? '<a target="_blank" rel="noopener" href="' . esc_url(get_edit_post_link($r['id'], 'raw')) . '">' . esc_html(get_the_title($r['id']) . ' (#' . $r['id'] . ')') . '</a>' : '—';
            echo '<tr><td>' . $link . '</td><td>' . esc_html($r['name']) . '</td>' . ($mode === 'woo' ? '<td>' . esc_html(is_scalar($r['woo']) ? (string)$r['woo'] : '—') . '</td><td>' . esc_html((string)$r['reserve']) . '</td>' : '') . '<td>' . esc_html(is_scalar($r['qty']) ? (string)$r['qty'] : '—') . '</td><td>' . esc_html(is_scalar($r['cost']) ? (string)$r['cost'] : '—') . '</td><td>' . esc_html($r['date'] ?? '—') . '</td><td id="plnt-oi-' . $i . '">' . esc_html($r['error'] ?: 'Готово') . '</td></tr>';
        }
        echo '</tbody></table>';
        if ($valid) {
            echo '<p><button type="button" class="button button-primary" id="plnt-oi-write">Записать начальные остатки</button> <span id="plnt-oi-progress"></span></p>';
            $config = wp_json_encode(['url'=>$url,'nonce'=>wp_create_nonce($nonce_action),'token'=>$token,'total'=>count($rows)], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
            echo '<script>(function(){const c=' . $config . '; const b=document.getElementById("plnt-oi-write"),p=document.getElementById("plnt-oi-progress"); b.addEventListener("click",async function(){if(!confirm("Записать начальные остатки? Существующие начальные остатки будут заменены, остальные движения сохранятся."))return;b.disabled=true;let offset=0,ok=0,fail=0;try{while(offset<c.total){const body=new URLSearchParams({plnt_action:"write",_wpnonce:c.nonce,token:c.token,offset:String(offset)});const res=await fetch(c.url,{method:"POST",credentials:"same-origin",body});const j=await res.json();if(!j.success)throw Error(j.data?.message||"Ошибка записи");for(const r of j.data.rows){document.getElementById("plnt-oi-"+r.index).textContent=r.message;r.ok?ok++:fail++;}offset=j.data.next;p.textContent="Обработано "+offset+" / "+c.total+"; записано: "+ok+"; ошибок: "+fail;if(j.data.done)break;}p.textContent+=". Завершено.";}catch(e){p.textContent+=". Остановлено: "+e.message+". Сформируйте новый отчёт; существующие начальные остатки будут обновлены.";}});})();</script>';
        }
    }
    echo '</div>';

}
