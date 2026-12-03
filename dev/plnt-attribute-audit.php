<?php
/**
 * Plugin Name: Plantis — аудит атрибутов (только чтение)
 * Description: Разовый отчёт по фактически используемым атрибутам товаров выбранной категории.
 * Version: 1.0.0
 */

defined( 'ABSPATH' ) || exit;

// В обычной админке плагин ничего не делает. Страница открывается только по GET.
if ( ! is_admin() || ! isset( $_GET['plnt_attr_audit'] ) || '1' !== (string) $_GET['plnt_attr_audit'] ) {
    return;
}

add_action( 'load-index.php', 'plnt_dev_attribute_audit_page' );

function plnt_dev_attribute_audit_page(): void {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'Недостаточно прав.', '', array( 'response' => 403 ) );
    }

    if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
        wp_die( 'Для отчёта необходим WooCommerce.' );
    }

    // Параметр обязателен: случайно запустить сканирование всех товаров нельзя.
    $slug = isset( $_GET['category'] ) && is_scalar( $_GET['category'] )
        ? sanitize_title( wp_unslash( (string) $_GET['category'] ) )
        : '';

    if ( '' === $slug ) {
        wp_die( 'Передайте slug категории: /wp-admin/?plnt_attr_audit=1&category=komnatnye-rasteniya' );
    }

    $category = get_term_by( 'slug', $slug, 'product_cat' );
    if ( ! $category || is_wp_error( $category ) ) {
        wp_die( 'Категория с таким slug не найдена.' );
    }

    $children = get_term_children( (int) $category->term_id, 'product_cat' );
    if ( is_wp_error( $children ) ) {
        wp_die( esc_html( $children->get_error_message() ) );
    }

    $category_ids = array_values( array_unique( array_map( 'intval', array_merge(
        array( (int) $category->term_id ),
        $children
    ) ) ) );

    global $wpdb;

    $holders = implode( ',', array_fill( 0, count( $category_ids ), '%d' ) );

    // Учитываем товары выбранной категории и всех её потомков, в любом статусе.
    // Вариации (post_type = product_variation) не включаем.
    $category_filter = "EXISTS (
        SELECT 1
        FROM {$wpdb->term_relationships} cr
        INNER JOIN {$wpdb->term_taxonomy} ct ON ct.term_taxonomy_id = cr.term_taxonomy_id
        WHERE cr.object_id = p.ID
          AND ct.taxonomy = 'product_cat'
          AND ct.term_id IN ($holders)
    )";

    $product_filter = "p.post_type = 'product' AND $category_filter";

    // Общее число уникальных товаров, независимо от их статуса.
    $total_sql = "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $product_filter";
    $total_products = (int) $wpdb->get_var( $wpdb->prepare( $total_sql, $category_ids ) );

    // Справочник названий глобальных атрибутов.
    $labels = array();
    foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
        $labels[ wc_attribute_taxonomy_name( $attribute->attribute_name ) ] = $attribute->attribute_label;
    }

    $report = array();

    // 1. Глобальные атрибуты: значения из связей product ↔ terms.
    // Одним SELECT получаем также ID товаров, без загрузки объектов WC_Product.
    $global_sql = "SELECT DISTINCT p.ID AS product_id, tt.taxonomy, t.name AS value
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
        INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
        WHERE $product_filter
          AND tt.taxonomy LIKE %s";

    $global_args = array_merge( $category_ids, array( $wpdb->esc_like( 'pa_' ) . '%' ) );
    $global_rows = $wpdb->get_results( $wpdb->prepare( $global_sql, $global_args ) );

    foreach ( (array) $global_rows as $row ) {
        $key = 'global:' . $row->taxonomy;
        if ( ! isset( $report[ $key ] ) ) {
            $report[ $key ] = array(
                'type'   => 'Глобальный',
                'name'   => $labels[ $row->taxonomy ] ?? $row->taxonomy,
                'slug'   => $row->taxonomy,
                'products' => array(),
                'values' => array(),
            );
        }
        $report[ $key ]['products'][ (int) $row->product_id ] = true;
        if ( ! isset( $report[ $key ]['values'][ $row->value ] ) ) {
            $report[ $key ]['values'][ $row->value ] = array( 'count' => 0, 'ids' => array() );
        }
        ++$report[ $key ]['values'][ $row->value ]['count'];
        $report[ $key ]['values'][ $row->value ]['ids'][] = (int) $row->product_id;
    }

    // 2. Присутствие всех атрибутов (включая глобальные без значений)
    // и значения произвольных атрибутов находятся в _product_attributes.
    $custom_sql = "SELECT p.ID, pm.meta_value
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} pm
            ON pm.post_id = p.ID AND pm.meta_key = '_product_attributes'
        WHERE $product_filter";

    $custom_rows = $wpdb->get_results( $wpdb->prepare( $custom_sql, $category_ids ) );

    foreach ( (array) $custom_rows as $product_row ) {
        $attributes = maybe_unserialize( $product_row->meta_value );
        if ( ! is_array( $attributes ) ) {
            continue;
        }

        // Один товар учитываем не больше одного раза для каждого значения.
        $seen = array();

        foreach ( $attributes as $fallback_name => $attribute ) {
            if ( ! is_array( $attribute ) ) {
                continue;
            }

            $name = trim( (string) ( $attribute['name'] ?? $fallback_name ) );
            if ( '' === $name ) {
                continue;
            }

            if ( ! empty( $attribute['is_taxonomy'] ) ) {
                $key = 'global:' . $name;
                if ( ! isset( $report[ $key ] ) ) {
                    $report[ $key ] = array(
                        'type'     => 'Глобальный',
                        'name'     => $labels[ $name ] ?? $name,
                        'slug'     => $name,
                        'products' => array(),
                        'values'   => array(),
                    );
                }
                $report[ $key ]['products'][ (int) $product_row->ID ] = true;
                continue;
            }

            $key = 'custom:' . $name;
            if ( ! isset( $report[ $key ] ) ) {
                $report[ $key ] = array(
                    'type'   => 'Произвольный',
                    'name'   => $name,
                    'slug'   => '—',
                    'products' => array(),
                    'values' => array(),
                );
            }
            $report[ $key ]['products'][ (int) $product_row->ID ] = true;

            $raw = (string) ( $attribute['value'] ?? '' );
            $values = function_exists( 'wc_get_text_attributes' )
                ? wc_get_text_attributes( $raw )
                : array_map( 'trim', explode( '|', $raw ) );

            if ( ! $values ) {
                $values = array( '(пустое значение)' );
            }

            foreach ( $values as $value ) {
                $value = trim( (string) $value );
                if ( '' === $value || isset( $seen[ $key ][ $value ] ) ) {
                    continue;
                }
                $seen[ $key ][ $value ] = true;
                if ( ! isset( $report[ $key ]['values'][ $value ] ) ) {
                    $report[ $key ]['values'][ $value ] = array( 'count' => 0, 'ids' => array() );
                }
                ++$report[ $key ]['values'][ $value ]['count'];
                $report[ $key ]['values'][ $value ]['ids'][] = (int) $product_row->ID;
            }
        }
    }

    uasort( $report, static function ( array $a, array $b ): int {
        return strcmp( $a['name'], $b['name'] );
    } );

    // Без admin-header, JavaScript, CSS-файлов и подключения отчёта к меню.
    // Только простая HTML-страница по ручной ссылке.
    header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
    nocache_headers();
    ?>
    <!doctype html>
    <html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Атрибуты товаров — <?php echo esc_html( $category->name ); ?></title>
        <style>
            body { max-width: 1100px; margin: 25px auto; padding: 0 20px; font: 15px/1.5 Arial, sans-serif; color: #222; }
            details { border: 1px solid #ccc; margin: 9px 0; padding: 9px 12px; }
            summary { cursor: pointer; font-weight: bold; }
            table { width: 100%; border-collapse: collapse; margin: 10px 0; }
            th, td { padding: 5px 10px; border: 1px solid #ddd; text-align: left; overflow-wrap: anywhere; }
            th { background: #f5f5f5; }
            td:nth-child(2) { width: 90px; }
            .product-ids { width: 40%; }
            .product-ids a { display: inline-block; margin: 0 7px 3px 0; }
            .product-ids details { border: 0; margin: 0; padding: 0; }
            .product-ids summary { font-weight: normal; }
            .muted { color: #777; font-weight: normal; }
        </style>
    </head>
    <body>
        <h1>Атрибуты товаров</h1>
        <p><strong>Категория:</strong> <?php echo esc_html( $category->name ); ?>
            <span class="muted">(<?php echo esc_html( $slug ); ?>, включая дочерние категории)</span></p>
        <p><strong>Всего товаров в категории:</strong> <?php echo $total_products; ?>
            <span class="muted">(все статусы, включая корзину)</span></p>
        <p>Найдено атрибутов: <strong><?php echo count( $report ); ?></strong>.
            Только чтение. ID товаров ведут на их редактирование.</p>

        <?php if ( ! $report ) : ?>
            <p>Назначенные атрибуты не найдены.</p>
        <?php endif; ?>

        <?php foreach ( $report as $item ) : ?>
            <?php
            $products_with_attribute = count( $item['products'] );
            $percentage = $total_products > 0 ? 100 * $products_with_attribute / $total_products : 0;
            ?>
            <?php uasort( $item['values'], static function ( array $a, array $b ): int {
                return $b['count'] <=> $a['count'];
            } ); ?>
            <details>
                <summary><?php echo esc_html( $item['name'] ); ?>
                    <span class="muted">— <?php echo esc_html( $item['slug'] ); ?>,
                    <?php echo esc_html( $item['type'] ); ?>,
                    товаров с атрибутом: <?php echo $products_with_attribute; ?>
                    (<?php echo number_format_i18n( $percentage, 1 ); ?>%),
                    значений: <?php echo count( $item['values'] ); ?></span>
                </summary>
                <table>
                    <thead><tr><th>Значение</th><th>Товаров</th><th>Ссылки на товары (ID)</th></tr></thead>
                    <tbody>
                    <?php foreach ( $item['values'] as $value => $entry ) : ?>
                        <tr><td><?php echo esc_html( $value ); ?></td>
                            <td><?php echo (int) $entry['count']; ?></td>
                            <td class="product-ids">
                                <?php if ( count( $entry['ids'] ) > 6 ) : ?>
                                    <details><summary>Показать все ID (<?php echo count( $entry['ids'] ); ?>)</summary>
                                <?php endif; ?>
                                <?php foreach ( $entry['ids'] as $product_id ) : ?>
                                    <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $product_id . '&action=edit' ) ); ?>"
                                       target="_blank" rel="noopener noreferrer">#<?php echo (int) $product_id; ?></a>
                                <?php endforeach; ?>
                                <?php if ( count( $entry['ids'] ) > 6 ) : ?>
                                    </details>
                                <?php endif; ?>
                            </td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php endforeach; ?>
    </body>
    </html>
    <?php
    exit;
}
