<?php
/**
 * Plugin Name: Plantis — перенос настроек главной страницы
 * Description: Одноразовое копирование полей SCF главной страницы в настройки сайта.
 */
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_management_page('Перенос главной страницы', 'Перенос главной страницы', 'manage_options', 'plantis-front-migrate', function () {
        if (!current_user_can('manage_options')) return;
        $fields = ['banners', 'tiles', 'popular_cats', 'assort', 'promo-banners', 'front_services_title', 'front_services'];
        $source = 6320;
        echo '<div class="wrap"><h1>Перенос главной страницы</h1>';
        if (isset($_POST['plantis_front_migrate'])) {
            check_admin_referer('plantis_front_migrate');
            global $wpdb;
            $rows = [];
            foreach (get_post_meta($source) as $key => $values) {
                foreach ($fields as $field) {
                    if (preg_match('/^_?' . preg_quote($field, '/') . '(?:_|$)/D', $key)) {
                        $reference = $key[0] === '_';
                        $target = ($reference ? '_options_' : 'options_') . ($reference ? substr($key, 1) : $key);
                        $rows[$target] = maybe_unserialize($values[0]);
                        break;
                    }
                }
            }
            $missing = [];
            foreach ($fields as $field) {
                if (!array_key_exists('options_' . $field, $rows)) $missing[] = $field;
            }
            if (!get_post($source) || !$rows) {
                echo '<div class="notice notice-error"><p>Исходные данные не найдены.</p></div>';
            } else {
                $conflicts = [];
                foreach ($rows as $key => $value) {
                    $exists = $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $key));
                    if ($exists !== null && maybe_serialize(get_option($key)) !== maybe_serialize($value)) $conflicts[] = $key;
                }
                if ($conflicts) {
                    echo '<div class="notice notice-error"><p>Перенос остановлен: в настройках уже есть отличающиеся значения: ' . esc_html(implode(', ', $conflicts)) . '</p></div>';
                } else {
                    $failed = [];
                    foreach ($rows as $key => $value) {
                        update_option($key, $value, false);
                        if (maybe_serialize(get_option($key)) !== maybe_serialize($value)) $failed[] = $key;
                    }
                    if ($failed) {
                        echo '<div class="notice notice-error"><p>Не удалось подтвердить запись: ' . esc_html(implode(', ', $failed)) . '. Можно повторить перенос.</p></div>';
                    } else {
                        echo '<div class="notice notice-success"><p>Перенос завершён. Проверено записей: ' . count($rows) . '. Исходные данные сохранены.</p></div>';
                    }
                    if ($missing) echo '<div class="notice notice-warning"><p>На исходной странице отсутствуют поля: ' . esc_html(implode(', ', $missing)) . '.</p></div>';
                }
            }
        }
        echo '<p>Источник: страница ID 6320. Назначение: стандартное хранилище SCF options. Копируются значения и служебные ссылки на ключи полей, включая репитеры и ID изображений. Исходные данные не удаляются.</p><form method="post">';
        wp_nonce_field('plantis_front_migrate');
        submit_button('Перенести данные', 'primary', 'plantis_front_migrate');
        echo '</form></div>';
    });
});
