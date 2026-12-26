<?php
defined( 'ABSPATH' ) || exit;
/**
 * Автоматическое добавление и удаление категории «Горшки и кашпо»
 * для товаров Treez и Lechuza при изменении остатка.
 */
add_action('woocommerce_product_set_stock', 'plnt_sync_kashpo_category', 20);

function plnt_sync_kashpo_category($product) {

    $product_id = $product->get_id();

    $terms = get_the_terms($product_id, 'product_cat');

    if (empty($terms) || is_wp_error($terms)) {
        return;
    }

    $categories = wp_list_pluck($terms, 'term_id', 'slug');

    // Только Treez и Lechuza.
    if (
        !isset($categories['kashpo-treez']) &&
        !isset($categories['kashpo-lechuza'])
    ) {
        return;
    }

    $stock = $product->get_stock_quantity();
    $target_slug = 'gorshki_i_kashpo';

    // Остаток больше нуля — добавляем категорию.
    if ($stock > 0 && !isset($categories[$target_slug])) {

        $target = get_term_by('slug', $target_slug, 'product_cat');

        if ($target) {
            wp_add_object_terms(
                $product_id,
                (int) $target->term_id,
                'product_cat'
            );
        }
    }

    // Остаток меньше или равен нулю — удаляем категорию.
    if ($stock <= 0 && isset($categories[$target_slug])) {

        wp_remove_object_terms(
            $product_id,
            (int) $categories[$target_slug],
            'product_cat'
        );
    }
}