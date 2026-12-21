<?php
/** Экспресс-создание простого товара из списка товаров WooCommerce. */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Фильтровые атрибуты вычисляются только при создании товара. */
function plnt_express_is_derived_taxonomy( string $taxonomy ): bool {
    return in_array( rawurldecode( $taxonomy ), array(
        rawurldecode( wc_attribute_taxonomy_name( 'полив_фильтр' ) ),
        rawurldecode( wc_attribute_taxonomy_name( 'фосвещение' ) ),
    ), true );
}

/** Зарегистрированные глобальные атрибуты для интерфейса. */
function plnt_express_product_attribute_choices(): array {
    if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
        return array();
    }

    $choices = array();

    foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
        $taxonomy = wc_attribute_taxonomy_name( (string) $attribute->attribute_name );

        if ( taxonomy_exists( $taxonomy ) && ! plnt_express_is_derived_taxonomy( $taxonomy ) ) {
            $choices[] = array(
                'taxonomy' => $taxonomy,
                'label'    => (string) $attribute->attribute_label,
            );
        }
    }

    return $choices;
}

/** Проверка таксономий, доступных для выбора через поиск. */
function plnt_express_product_allowed_taxonomy( string $taxonomy ): bool {
    if ( plnt_express_is_derived_taxonomy( $taxonomy ) ) { return false; }
    return in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true )
        || ( taxonomy_exists( $taxonomy ) && (bool) wc_attribute_taxonomy_id_by_name( $taxonomy ) );
}

/** Пустые строки атрибутов, которые предлагаем для комнатных растений. */
function plnt_express_product_plant_attribute_presets(): array {
    $wanted = array(
        array( 'type' => 'global', 'slug' => 'size', 'visible' => false ),
        array( 'type' => 'custom', 'name' => 'Высота растения', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'poliv', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'vlazhnost', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'svet', 'visible' => true ),
        array( 'type' => 'custom', 'name' => 'Транспортировочный горшок', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'для-пересадки', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'country', 'visible' => true ),
        array( 'type' => 'global', 'slug' => 'sadovnik', 'visible' => true ),
    );
    $available = array();

    foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
        $slug = (string) $attribute->attribute_name;
        $available[ $slug ] = wc_attribute_taxonomy_name( $slug );
    }

    $result = array();
    foreach ( $wanted as $preset ) {
        if ( 'custom' === $preset['type'] ) {
            $result[] = $preset;
            continue;
        }
        $slug = $preset['slug'];
        if ( ! empty( $available[ $slug ] ) && taxonomy_exists( $available[ $slug ] ) ) {
            $result[] = array(
                'type'     => 'global',
                'taxonomy' => $available[ $slug ],
                'visible'  => $preset['visible'],
            );
        }
    }
    return $result;
}

/** Пресеты атрибутов для горшков и кашпо. */
function plnt_express_product_pot_attribute_presets(): array {
    $groups = array(
        'base' => array(
            array( 'type' => 'global', 'slug' => 'категория', 'visible' => false ),
            array( 'type' => 'global', 'slug' => 'diametr', 'visible' => false ),
            array( 'type' => 'global', 'slug' => 'форма', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'material', 'visible' => true ),
            array( 'type' => 'custom', 'name' => 'Размер', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'объём', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'teh-gorshok', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'avtopoliv', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'страна', 'visible' => true ),
            array( 'type' => 'global', 'slug' => 'color', 'visible' => false ),
        ),
        'avtopoliv' => array(
            array( 'type' => 'custom', 'name' => 'Посадочный объем при использовании системы полива', 'visible' => true ),
            array( 'type' => 'custom', 'name' => 'Объем вставки для кашпо', 'visible' => true ),
        ),
        'technical_pot' => array(
            array( 'type' => 'custom', 'name' => 'Объём горшка', 'visible' => true ),
            array( 'type' => 'custom', 'name' => 'Размер технического горшка', 'visible' => true ),
            array( 'type' => 'custom', 'name' => 'Объём технического горшка', 'visible' => true ),
        ),
    );
    $available = array();
    foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
        $slug = (string) $attribute->attribute_name;
        $available[ $slug ] = wc_attribute_taxonomy_name( $slug );
    }
    foreach ( $groups as &$presets ) {
        $resolved = array();
        foreach ( $presets as $preset ) {
            if ( 'custom' === $preset['type'] ) {
                $resolved[] = $preset;
            } elseif ( ! empty( $available[ $preset['slug'] ] ) && taxonomy_exists( $available[ $preset['slug'] ] ) ) {
                $resolved[] = array(
                    'type' => 'global',
                    'taxonomy' => $available[ $preset['slug'] ],
                    'visible' => $preset['visible'],
                );
            }
        }
        $presets = $resolved;
    }
    unset( $presets );
    return $groups;
}

/** Префикс по выбранным категориям с учётом их родителей. */
function plnt_express_product_sku_prefix( array $category_ids ): string {
    $prefixes = array(
        'komnatnye-rasteniya' => 'P',
        'gorshki_i_kashpo'   => 'G',
        'ukhod'             => 'L',
    );
    $matches = array();

    foreach ( $category_ids as $category_id ) {
        $category_id = absint( $category_id );
        $term = $category_id ? get_term( $category_id, 'product_cat' ) : null;
        if ( ! $term || is_wp_error( $term ) ) {
            continue;
        }
        $lineage = array_merge( array( $category_id ), array_map( 'intval', get_ancestors( $category_id, 'product_cat', 'taxonomy' ) ) );
        foreach ( $lineage as $term_id ) {
            $node = get_term( $term_id, 'product_cat' );
            if ( $node && ! is_wp_error( $node ) && isset( $prefixes[ $node->slug ] ) ) {
                $matches[ $prefixes[ $node->slug ] ] = true;
            }
        }
    }

    // Не угадываем префикс, если товар назначен одновременно в разные ветки.
    return 1 === count( $matches ) ? (string) array_key_first( $matches ) : '';
}

/** Последний по дате артикул с нужным префиксом в соответствующей ветке категорий. */
function plnt_express_product_next_sku( string $prefix, array $category_ids ): array {
    global $wpdb;

    $root_slug = array( 'P' => 'komnatnye-rasteniya', 'G' => 'gorshki_i_kashpo', 'L' => 'ukhod' )[ $prefix ] ?? '';
    $root = $root_slug ? get_term_by( 'slug', $root_slug, 'product_cat' ) : false;
    if ( ! $root || is_wp_error( $root ) ) {
        return array( 'last' => '', 'next' => '', 'name' => '' );
    }

    $children = get_term_children( $root->term_id, 'product_cat' );
    $children = is_wp_error( $children ) ? array() : $children;
    $term_ids = array_merge( array( (int) $root->term_id ), array_map( 'intval', $children ) );
    $placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
    $regexp = '^' . $prefix . '[0-9]+$';

    // Запрашиваем именно товар с самой поздней датой создания и числовой частью артикула.
    // Используем метаданные _sku, не меняя алгоритм артикула у других категорий.
    $sql = "SELECT p.ID, m.meta_value AS sku, p.post_title
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku'
            INNER JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id
            WHERE p.post_type = 'product'
              AND p.post_status IN ('publish', 'private', 'draft', 'pending', 'future')
              AND tt.taxonomy = 'product_cat' AND tt.term_id IN ($placeholders)
              AND m.meta_value REGEXP %s
            ORDER BY
                CAST(SUBSTRING(m.meta_value, 2) AS UNSIGNED) DESC,
                p.ID DESC
            LIMIT 1";
    $args = array_merge( $term_ids, array( $regexp ) );
    $latest = $wpdb->get_row( $wpdb->prepare( $sql, $args ) );

    $last = $latest ? (string) $latest->sku : '';
    $next_number = 1;
    $width = 5;
    if ( preg_match( '/^' . preg_quote( $prefix, '/' ) . '(\d+)/', $last, $parts ) ) {
        $next_number = (int) $parts[1] + 1;
        $width = max( 5, strlen( $parts[1] ) );
    }

    do {
        $next = $prefix . str_pad( (string) $next_number++, $width, '0', STR_PAD_LEFT );
    } while ( wc_get_product_id_by_sku( $next ) && $next_number < 10000000 );

    return array( 'last' => $last, 'next' => $next, 'name' => $latest ? (string) $latest->post_title : '' );
}

/** Подсказка следующего артикула при изменении категории. */
function plnt_express_product_check_nonce(): bool {
    $nonce = isset( $_REQUEST['nonce'] ) && is_scalar( $_REQUEST['nonce'] )
        ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
    $is_invoice = (bool) wp_verify_nonce( $nonce, 'plnt_express_product_invoice' );
    if ( ! $is_invoice && ! wp_verify_nonce( $nonce, 'plnt_express_product' ) ) {
        wp_send_json_error( array( 'message' => 'Ошибка безопасности. Обновите страницу.' ), 403 );
    }
    return $is_invoice;
}

add_action( 'wp_ajax_plnt_express_suggest_sku', 'plnt_express_product_suggest_sku_ajax' );
function plnt_express_product_suggest_sku_ajax(): void {
    if ( ! current_user_can( 'edit_products' ) ) {
        wp_send_json_error( array( 'message' => 'Недостаточно прав.' ), 403 );
    }
    plnt_express_product_check_nonce();
    $categories = plnt_express_product_term_ids( $_POST['categories'] ?? array(), 'product_cat' );
    $prefix = plnt_express_product_sku_prefix( $categories );
    $plant_root = get_term_by( 'slug', 'komnatnye-rasteniya', 'product_cat' );
    $plant_id = $plant_root && ! is_wp_error( $plant_root ) ? (int) $plant_root->term_id : 0;
    $is_plant = false;
    $is_pot = false;
    $pot_slugs = array( 'gorshki_i_kashpo', 'kashpo-treez', 'kashpo-lechuza' );
    foreach ( $categories as $id ) {
        if ( $plant_id && ( $id === $plant_id || in_array( $plant_id, array_map( 'intval', get_ancestors( $id, 'product_cat', 'taxonomy' ) ), true ) ) ) {
            $is_plant = true;
        }
        foreach ( array_merge( array( $id ), array_map( 'intval', get_ancestors( $id, 'product_cat', 'taxonomy' ) ) ) as $term_id ) {
            $term = get_term( $term_id, 'product_cat' );
            if ( $term && ! is_wp_error( $term ) && in_array( $term->slug, $pot_slugs, true ) ) {
                $is_pot = true;
                break;
            }
        }
    }
    $default_tags = array();
    if ( function_exists( 'plnt_get_category_tags' ) ) {
        foreach ( plnt_get_category_tags( $categories ) as $tag_id ) {
            $tag = get_term( $tag_id, 'product_tag' );
            if ( $tag && ! is_wp_error( $tag ) ) {
                $default_tags[] = array( 'id' => (int) $tag->term_id, 'text' => $tag->name );
            }
        }
    }
    $default_brands = array();
    if ( taxonomy_exists( 'product_brand' ) && function_exists( 'plnt_get_category_brands' ) ) {
        foreach ( plnt_get_category_brands( $categories ) as $brand_id ) {
            $brand = get_term( $brand_id, 'product_brand' );
            if ( $brand && ! is_wp_error( $brand ) ) {
                $default_brands[] = array( 'id' => (int) $brand->term_id, 'text' => $brand->name );
            }
        }
    }
    if ( ! $prefix ) {
        wp_send_json_success( array( 'prefix' => '', 'last' => '', 'next' => '', 'name' => '', 'isPlant' => $is_plant, 'isPot' => $is_pot, 'defaultTags' => $default_tags, 'defaultBrands' => $default_brands ) );
    }
    wp_send_json_success( array_merge( array( 'prefix' => $prefix, 'isPlant' => $is_plant, 'isPot' => $is_pot, 'defaultTags' => $default_tags, 'defaultBrands' => $default_brands ), plnt_express_product_next_sku( $prefix, $categories ) ) );
}

add_action( 'admin_enqueue_scripts', 'plnt_express_product_enqueue' );

/** Экспресс-форма доступна в списке товаров и при редактировании приходной накладной. */
function plnt_express_product_is_admin_screen(): bool {
    $screen = get_current_screen();

    if ( ! $screen || ! current_user_can( 'edit_products' ) || ! class_exists( 'WooCommerce' ) ) {
        return false;
    }

    if ( 'edit' === $screen->base && 'product' === $screen->post_type ) {
        return true;
    }

    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

    return 'plnt-pa-edit' === $page;
}

/** Рекомендованная цена продажи по настройкам ACF.
 *
 * @return float|null Цена или null, если подходящий диапазон не найден.
 */
function plnt_express_recommended_price( float $purchase_price ): ?float {

    if ( $purchase_price < 0 || ! function_exists( 'get_field' ) ) {
        return null;
    }

    $tiers = get_field( 'pricing_tiers', 'option' );

    if ( ! is_array( $tiers ) || ! $tiers ) {
        return null;
    }

    foreach ( $tiers as $tier ) {

        $max_cost   = $tier['max_cost'] ?? '';
        $multiplier = $tier['multiplier'] ?? '';
        $extra      = $tier['extra'] ?? '';

        // Коэффициент должен быть заполнен.
        if ( ! is_numeric( $multiplier ) || (float) $multiplier < 0 ) {
            continue;
        }

        // Пустая надбавка считается нулевой.
        if ( $extra === '' || $extra === null ) {
            $extra = 0;
        }

        if ( ! is_numeric( $extra ) || (float) $extra < 0 ) {
            continue;
        }

        // Пустая граница — последний диапазон без ограничения.
        if (
            $max_cost !== '' &&
            $max_cost !== null &&
            ( ! is_numeric( $max_cost ) || $purchase_price >= (float) $max_cost )
        ) {
            continue;
        }

        $price = $purchase_price * (float) $multiplier + (float) $extra;

        // Округляем вверх до 10 рублей.
        return ceil( $price / 10 ) * 10;
    }

    return null;
}

$GLOBALS['plnt_express_pricing_tiers'] = array();

add_action( 'acf/init', function () {

    $pricing_tiers = get_field( 'pricing_tiers', 'option' );

    $GLOBALS['plnt_express_pricing_tiers'] = is_array( $pricing_tiers )
        ? array_values( $pricing_tiers )
        : array();

} );

/** URL каталога этого PHP-файла внутри активной (или родительской) темы. */
function plnt_express_product_asset_base_url(): string {
    $module_dir = wp_normalize_path( __DIR__ );
    $themes = array(
        array( get_stylesheet_directory(), get_stylesheet_directory_uri() ),
        array( get_template_directory(), get_template_directory_uri() ),
    );
    foreach ( $themes as $theme ) {
        $root = rtrim( wp_normalize_path( realpath( $theme[0] ) ?: $theme[0] ), '/' );
        if ( $module_dir === $root ) {
            return untrailingslashit( $theme[1] );
        }
        if ( 0 === strpos( $module_dir, $root . '/' ) ) {
            $relative = substr( $module_dir, strlen( $root ) + 1 );
            return untrailingslashit( $theme[1] ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
        }
    }
    return '';
}

function plnt_express_product_enqueue( string $hook ): void {
    if ( ! plnt_express_product_is_admin_screen() ) {
        return;
    }

    $base_url = plnt_express_product_asset_base_url();
    $script_path = __DIR__ . '/product-express-create.js';
    $style_path  = __DIR__ . '/product-express-create.css';
    if ( '' === $base_url || ! is_readable( $script_path ) || ! is_readable( $style_path ) ) {
        return;
    }

    wp_enqueue_script( 'selectWoo' );
    wp_enqueue_style( 'select2' );

    wp_enqueue_script(
        'plnt-express-product',
        $base_url . '/product-express-create.js',
        array( 'jquery', 'selectWoo' ),
        filemtime( $script_path ),
        true
    );

    wp_localize_script( 'plnt-express-product', 'plntExpressProduct', array(
        'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
        'nonce'      => wp_create_nonce( isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'plnt-pa-edit' ? 'plnt_express_product_invoice' : 'plnt_express_product' ),
        'isInvoice'  => isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'plnt-pa-edit',
        'attributes' => plnt_express_product_attribute_choices(),
        'presetAttributes' => plnt_express_product_plant_attribute_presets(),
        'potPresetAttributes' => plnt_express_product_pot_attribute_presets(),
        'pricingTiers' => $GLOBALS['plnt_express_pricing_tiers'] ?? array(),
    ) );

    wp_enqueue_style(
        'plnt-express-product',
        $base_url . '/product-express-create.css',
        array(), // Не блокируем CSS модалки из-за отсутствующей регистрации стиля select2.
        filemtime( $style_path )
    );
}

/** Выводим одно и то же окно и в списке товаров, и в редакторе накладной. */
add_action( 'admin_footer', 'plnt_express_product_render_modal' );

function plnt_express_product_render_modal(): void {
    if ( ! plnt_express_product_is_admin_screen() ) {
        return;
    }
    $is_invoice = isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'plnt-pa-edit';
    ?>
    <div id="plnt-express-modal" class="plnt-express-modal" hidden>
        <div class="plnt-express-modal__backdrop"></div>
        <div class="plnt-express-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="plnt-express-heading" tabindex="-1">
            <header class="plnt-express-modal__header">
                <h2 id="plnt-express-heading">Добавить товар — экспресс</h2>
                <span class="plnt-express-modal__status">Статус: Личное</span>
                <button type="button" class="plnt-express-modal__close" aria-label="Закрыть окно">×</button>
            </header>

            <nav class="plnt-express-modal__steps" aria-label="Шаги создания товара">
                <span class="plnt-express-modal__step-indicator is-active" data-step-indicator="1" aria-current="step"><span class="plnt-express-modal__step-number">1</span> Основное</span>
                <span class="plnt-express-modal__step-indicator" data-step-indicator="2"><span class="plnt-express-modal__step-number">2</span> Атрибуты</span>
            </nav>

            <form id="plnt-express-form" class="plnt-express-modal__form">
                <div class="plnt-express-modal__content">
                    <section class="plnt-express-modal__step" data-step="1" aria-label="Основные данные товара">
                     <div class="plnt-express-modal__grid plnt-express-modal__grid--main">
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-name">Название <span class="required">*</span></label>
                             <input id="plnt-express-name" name="name" type="text" maxlength="200" required placeholder="Название товара">
                         </div>
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-latin">Латинское наименование</label>
                             <input id="plnt-express-latin" name="latin_name" type="text" placeholder="Латинское наименование">
                         </div>
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-cost">Цена закупки, ₽</label>
                             <input id="plnt-express-cost" name="cost" type="text" inputmode="decimal" placeholder="0" <?php if ( $is_invoice ) { echo 'value="0" disabled'; } ?>>
                         </div>
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-price">Цена продажи, ₽ <?php if ( ! $is_invoice ) { echo '<span class="required">*</span>'; } ?></label>
                             <input id="plnt-express-price" name="price" type="text" inputmode="decimal" placeholder="0" <?php echo $is_invoice ? 'value="0" disabled' : 'required'; ?>>
                         </div>
                     </div>

                     <div class="plnt-express-modal__grid plnt-express-modal__grid--category">
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-categories">Категории <span class="required">*</span></label>
                             <select id="plnt-express-categories" class="plnt-express-modal__search" multiple data-taxonomy="product_cat" aria-label="Поиск категорий"></select>
                         </div>
                     </div>

                     <div class="plnt-express-modal__grid plnt-express-modal__grid--details">
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-tags">Метки</label>
                             <select id="plnt-express-tags" class="plnt-express-modal__search" multiple data-taxonomy="product_tag" aria-label="Поиск меток"></select>
                         </div>
                         <div class="plnt-express-modal__field">
                             <label for="plnt-express-brands">Бренды</label>
                             <select id="plnt-express-brands" class="plnt-express-modal__search" multiple data-taxonomy="product_brand" aria-label="Поиск брендов" <?php disabled( ! taxonomy_exists( 'product_brand' ) ); ?>></select>
                         </div>
                         <div class="plnt-express-modal__field plnt-express-modal__field--sku">
                             <label for="plnt-express-sku">Артикул</label>
                             <input id="plnt-express-sku" name="sku" type="text" placeholder="Выберите категорию">
                             <span id="plnt-express-sku-hint" class="description" aria-live="polite">Для P, G и L артикул предлагается автоматически; его можно изменить.</span>
                             <div class="plnt-express-modal__sku-reference">
                                 <span class="plnt-express-modal__sku-reference-label">Последний артикул:</span>
                                 <span id="plnt-express-last-sku" class="plnt-express-modal__sku-reference-value" aria-live="polite">Выберите категорию</span>
                                 <span id="plnt-express-last-sku-name" class="description" aria-live="polite"></span>
                             </div>
                         </div>
                         <div class="plnt-express-modal__field plnt-express-modal__field--weight">
                             <label for="plnt-express-weight">Вес (кг)</label>
                             <input id="plnt-express-weight" name="weight" type="text" inputmode="decimal" placeholder="0">
                         </div>
                     </div>
                    </section>

                    <section class="plnt-express-modal__step" data-step="2" aria-label="Атрибуты товара" hidden>
                    <h3>Атрибуты товара</h3>
                    <div class="plnt-express-modal__attribute-actions">
                        <button type="button" id="plnt-express-import-attributes" class="button">Подтянуть атрибуты из категорий</button>
                        <span id="plnt-express-import-result" role="status" aria-live="polite"></span>
                    </div>

                    <div id="plnt-express-attributes" class="plnt-express-modal__attributes"></div>
                    <div class="plnt-express-modal__add-attribute-action">
                        <button type="button" id="plnt-express-add-attribute" class="button">Добавить из списка</button>
                        <button type="button" id="plnt-express-add-custom-attribute" class="button">Добавить произвольный</button>
                    </div>
                    <p class="description">Для атрибутов из списка можно выбрать несколько значений. Произвольные атрибуты заполняются текстом. Галочка управляет отображением на странице товара.</p>
                    </section>

                    <div id="plnt-express-error" class="notice notice-error inline" role="alert" hidden></div>
                </div>

                <footer class="plnt-express-modal__footer">
                    <span id="plnt-express-footer-hint">Шаг 1 из 2. Товар будет создан со статусом «Личное».</span>
                    <div class="plnt-express-modal__footer-actions">
                        <button type="button" class="button plnt-express-modal__cancel">Отмена</button>
                        <button type="button" id="plnt-express-back" class="button" hidden>Назад</button>
                        <button type="button" id="plnt-express-next" class="button button-primary">Далее: атрибуты</button>
                        <button type="submit" id="plnt-express-save" class="button button-primary" hidden>Сохранить товар</button>
                    </div>
                </footer>
            </form>

            <div id="plnt-express-success" class="plnt-express-modal__success" hidden>
                <h3>Товар успешно создан</h3>
                <p id="plnt-express-success-message">Статус: «Личное».</p>
                <div class="plnt-express-modal__footer-actions">
                    <a id="plnt-express-edit-link" class="button button-primary" target="_blank" rel="noopener noreferrer">Открыть товар</a>
                    <button type="button" id="plnt-express-add-another" class="button">Добавить ещё один</button>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/** Поиск категорий, меток и значений глобальных атрибутов WooCommerce. */
add_action( 'wp_ajax_plnt_express_search_terms', 'plnt_express_product_search_terms' );

function plnt_express_product_search_terms(): void {
    if ( ! current_user_can( 'edit_products' ) ) {
        wp_send_json_error( array( 'message' => 'Недостаточно прав.' ), 403 );
    }

    plnt_express_product_check_nonce();

    // sanitize_key() удаляет кириллицу; WooCommerce допускает кириллические ярлыки атрибутов.
    $taxonomy = isset( $_GET['taxonomy'] ) && is_string( $_GET['taxonomy'] )
        ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) )
        : '';

    if ( ! plnt_express_product_allowed_taxonomy( $taxonomy ) ) {
        wp_send_json_error( array( 'message' => 'Недопустимая таксономия.' ), 400 );
    }

    $search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
    // Метки, бренды и значения атрибутов можно загрузить разом для локального поиска.
    $all_attribute_terms = isset( $_GET['all'] ) && '1' === (string) $_GET['all']
        && 'product_cat' !== $taxonomy;
    $terms  = get_terms( array(
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'search'     => $search,
        'number'     => $all_attribute_terms ? 0 : 30,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ) );

    if ( is_wp_error( $terms ) ) {
        wp_send_json_error( array( 'message' => $terms->get_error_message() ), 500 );
    }

    $items = array();

    foreach ( $terms as $term ) {
        $title = $term->name;

        if ( 'product_cat' === $taxonomy ) {
            $parent_names = array();

            foreach ( array_reverse( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ) as $parent_id ) {
                $parent = get_term( $parent_id, $taxonomy );

                if ( $parent && ! is_wp_error( $parent ) ) {
                    $parent_names[] = $parent->name;
                }
            }

            if ( $parent_names ) {
                $title = implode( ' / ', $parent_names ) . ' / ' . $title;
            }
        }

        $items[] = array( 'id' => (int) $term->term_id, 'text' => $title );
    }

    wp_send_json_success( array( 'results' => $items ) );
}

/** Собрать атрибуты выбранных категорий и их родителей для предпросмотра формы. */
add_action( 'wp_ajax_plnt_express_import_attributes', 'plnt_express_product_import_attributes' );

function plnt_express_product_import_attributes(): void {
    if ( ! current_user_can( 'edit_products' ) ) {
        wp_send_json_error( array( 'message' => 'Недостаточно прав.' ), 403 );
    }

    plnt_express_product_check_nonce();

    $ids = isset( $_POST['categories'] ) && is_array( $_POST['categories'] )
        ? array_map( 'absint', $_POST['categories'] )
        : array();
    $category_ids = array();

    foreach ( $ids as $id ) {
        $term = get_term( $id, 'product_cat' );

        if ( ! $term || is_wp_error( $term ) ) {
            continue;
        }

        $category_ids[] = $id;
        $category_ids   = array_merge( $category_ids, array_map(
            'intval', get_ancestors( $id, 'product_cat', 'taxonomy' )
        ) );
    }

    $configured = array();

    foreach ( array_unique( $category_ids ) as $category_id ) {
        $rows = get_term_meta( $category_id, 'plnt_plant_category_attributes', true );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $taxonomy = sanitize_text_field( (string) ( $row['taxonomy'] ?? '' ) );
            $term_id  = absint( $row['term_id'] ?? 0 );

            if ( ! plnt_express_product_allowed_taxonomy( $taxonomy )
                || in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true ) ) {
                continue;
            }

            $term = $term_id ? get_term( $term_id, $taxonomy ) : null;

            if ( $term && ! is_wp_error( $term ) ) {
                $configured[ $taxonomy ][ $term_id ] = array(
                    'id'   => $term_id,
                    'text' => $term->name,
                );
            }
        }
    }

    $attributes = array();

    foreach ( $configured as $taxonomy => $terms ) {
        $attributes[] = array(
            'taxonomy' => $taxonomy,
            'label'    => wc_attribute_label( $taxonomy ),
            'terms'    => array_values( $terms ),
        );
    }

    wp_send_json_success( array( 'attributes' => $attributes ) );
}

/** Разрешить только реально существующие термины заданной таксономии. */
function plnt_express_product_term_ids( $raw, string $taxonomy ): array {
    $result = array();

    foreach ( is_array( $raw ) ? $raw : array() as $id ) {
        $id   = absint( $id );
        $term = $id ? get_term( $id, $taxonomy ) : null;

        if ( $term && ! is_wp_error( $term ) ) {
            $result[ $id ] = $id;
        }
    }

    return array_values( $result );
}

function plnt_express_money_input( $value ): ?string {
    if ( ! is_scalar( $value ) ) { return null; }
    $s = preg_replace( '/[\s\x{00a0}\x{202f}]+/u', '', (string) $value );
    if ( ! is_string( $s ) || ! preg_match( '/^\d+(?:[.,]\d+)*$/D', $s ) ) { return null; }
    $dot = strrpos( $s, '.' );
    $comma = strrpos( $s, ',' );
    if ( false !== $dot && false !== $comma ) {
        $pos = max( $dot, $comma );
        $whole = substr( $s, 0, $pos );
        $fraction = substr( $s, $pos + 1 );
        $group = $s[$pos] === '.' ? ',' : '.';
        if ( ! preg_match( '/^\d{1,3}(?:' . preg_quote( $group, '/' ) . '\d{3})+$/D', $whole ) ) { return null; }
        $s = str_replace( $group, '', $whole ) . '.' . $fraction;
    } elseif ( false !== $dot || false !== $comma ) {
        $separator = false !== $dot ? '.' : ',';
        $parts = explode( $separator, $s );
        if ( count( $parts ) > 2 || ( strlen( $parts[1] ) === 3 && strlen( $parts[0] ) <= 3 && $parts[0][0] !== '0' ) ) {
            if ( ! preg_match( '/^\d{1,3}(?:' . preg_quote( $separator, '/' ) . '\d{3})+$/D', $s ) ) { return null; }
            $s = implode( '', $parts );
        } else {
            $s = implode( '.', $parts );
        }
    }
    $parts = explode( '.', $s, 2 );
    $whole = ltrim( $parts[0], '0' );
    $whole = $whole === '' ? '0' : $whole;
    $fraction = rtrim( $parts[1] ?? '', '0' );
    if ( strlen( $fraction ) > 2 || strlen( $whole ) > 16 ) { return null; }
    return $whole . ( $fraction === '' ? '' : '.' . $fraction );
}


/** Сохранение экспресс-товара; стандартные сохранения других товаров не меняем. */
add_action( 'wp_ajax_plnt_express_create_product', 'plnt_express_product_create_ajax' );

/** Маппинг только для вновь создаваемого экспресс-товара. */
function plnt_express_derived_term_slug( string $source, string $slug ): string {
    $slug = rawurldecode( $slug );
    if ( 'poliv' === $source ) {
        if ( 'полив-без-подсушивания-земляного-ком' === $slug ) { return 'обильный'; }
        if ( 'редкий-полив-с-просушкой-земляного-ко' === $slug ) { return 'редкий'; }
        return 'умеренный';
    }
    return 'теневыносливые' === $slug ? 'тень' : $slug;
}

function plnt_express_add_derived_attributes( array $attributes ): array {
    foreach ( array( 'poliv' => 'полив_фильтр', 'svet' => 'фосвещение' ) as $source => $target ) {
        $source_taxonomy = wc_attribute_taxonomy_name( $source );
        $target_taxonomy = wc_attribute_taxonomy_name( $target );
        $slugs = array();
        foreach ( $attributes as $attribute ) {
            if ( $attribute->get_id() && $attribute->get_name() === $source_taxonomy ) {
                foreach ( $attribute->get_options() as $term_id ) {
                    $term = get_term( (int) $term_id, $source_taxonomy );
                    if ( $term && ! is_wp_error( $term ) ) {
                        $slugs[] = plnt_express_derived_term_slug( $source, $term->slug );
                    }
                }
            }
        }
        if ( ! $slugs ) { continue; }
        $target_id = (int) wc_attribute_taxonomy_id_by_name( $target_taxonomy );
        if ( ! $target_id || ! taxonomy_exists( $target_taxonomy ) ) {
            throw new RuntimeException( 'Не найден фильтровый атрибут «' . $target . '».' );
        }
        $term_ids = array();
        foreach ( array_unique( $slugs ) as $slug ) {
            $term = get_term_by( 'slug', $slug, $target_taxonomy );
            if ( ! $term || is_wp_error( $term ) ) {
                throw new RuntimeException( 'В атрибуте «' . $target . '» не найдено значение «' . $slug . '».' );
            }
            $term_ids[] = (int) $term->term_id;
        }
        $attribute = new WC_Product_Attribute();
        $attribute->set_id( $target_id );
        $attribute->set_name( $target_taxonomy );
        $attribute->set_options( array_values( array_unique( $term_ids ) ) );
        $attribute->set_visible( false );
        $attribute->set_variation( false );
        $attribute->set_position( count( $attributes ) );
        $attributes[] = $attribute;
    }
    return $attributes;
}

function plnt_express_product_create_ajax(): void {
    if ( ! current_user_can( 'edit_products' ) || ! class_exists( 'WC_Product_Simple' ) ) {
        wp_send_json_error( array( 'message' => 'Нет доступа к созданию товаров.' ), 403 );
    }

    $is_invoice = plnt_express_product_check_nonce();

    $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $sku  = isset( $_POST['sku'] ) ? wc_clean( wp_unslash( $_POST['sku'] ) ) : '';
    $latin_name = isset( $_POST['latin_name'] ) && is_scalar( $_POST['latin_name'] )
        ? sanitize_text_field( wp_unslash( $_POST['latin_name'] ) ) : '';
    $price_raw = $is_invoice ? '0' : plnt_express_money_input( wp_unslash( $_POST['price'] ?? '' ) );
    $weight_raw = isset( $_POST['weight'] ) ? wc_format_decimal( wp_unslash( $_POST['weight'] ) ) : '';

    if ( '' === $name || null === $price_raw || (float) $price_raw >= 1e16 ) {
        wp_send_json_error( array( 'message' => 'Заполните название и корректную цену продажи.' ), 400 );
    }

    if ( '' !== $weight_raw && ( ! is_numeric( $weight_raw ) || (float) $weight_raw < 0 ) ) {
        wp_send_json_error( array( 'message' => 'Укажите корректный вес.' ), 400 );
    }

    if ( '' !== $sku && wc_get_product_id_by_sku( $sku ) ) {
        wp_send_json_error( array( 'message' => 'Товар с таким артикулом уже существует.' ), 409 );
    }

    $categories = plnt_express_product_term_ids( $_POST['categories'] ?? array(), 'product_cat' );

    // Автоматически добавляем все родительские категории.
    foreach ( $categories as $category_id ) {
        $categories = array_merge(
            $categories,
            array_map( 'intval', get_ancestors( $category_id, 'product_cat', 'taxonomy' ) )
        );
    }
    $categories = array_values( array_unique( $categories ) );
    $tags       = plnt_express_product_term_ids( $_POST['tags'] ?? array(), 'product_tag' );
    $brands     = taxonomy_exists( 'product_brand' )
        ? plnt_express_product_term_ids( $_POST['brands'] ?? array(), 'product_brand' ) : array();

    if ( ! $categories ) {
        wp_send_json_error( array( 'message' => 'Выберите хотя бы одну категорию товара.' ), 400 );
    }

    // Пересчитываем подсказку на сервере, если артикул не был введён вручную.
    if ( '' === $sku ) {
        $prefix = plnt_express_product_sku_prefix( $categories );
        if ( $prefix ) {
            $suggestion = plnt_express_product_next_sku( $prefix, $categories );
            $sku = $suggestion['next'];
        }
    }

    if ( '' !== $sku && wc_get_product_id_by_sku( $sku ) ) {
        wp_send_json_error( array( 'message' => 'Артикул уже занят. Повторно выберите категорию или измените артикул.' ), 409 );
    }

    $raw_attributes = isset( $_POST['attributes'] ) && is_string( $_POST['attributes'] )
        ? json_decode( wp_unslash( $_POST['attributes'] ), true )
        : array();
    $attributes = array();

    foreach ( is_array( $raw_attributes ) ? $raw_attributes : array() as $row ) {
        if ( ! is_array( $row ) ) {
            continue;
        }

        $type = isset( $row['type'] ) ? (string) $row['type'] : '';
        $visible = ! empty( $row['visible'] );
        $attribute = new WC_Product_Attribute();

        if ( 'global' === $type ) {
            $taxonomy = isset( $row['taxonomy'] ) ? sanitize_text_field( (string) $row['taxonomy'] ) : '';
            if ( plnt_express_is_derived_taxonomy( $taxonomy ) || ! taxonomy_exists( $taxonomy ) || ! wc_attribute_taxonomy_id_by_name( $taxonomy ) ) {
                continue;
            }
            $terms = plnt_express_product_term_ids( $row['terms'] ?? array(), $taxonomy );
            if ( ! $terms ) {
                continue;
            }
            $attribute->set_id( (int) wc_attribute_taxonomy_id_by_name( $taxonomy ) );
            $attribute->set_name( $taxonomy );
            $attribute->set_options( $terms );
        } elseif ( 'custom' === $type ) {
            $attribute_name = isset( $row['name'] ) && is_scalar( $row['name'] )
                ? sanitize_text_field( (string) $row['name'] ) : '';
            $attribute_value = isset( $row['value'] ) && is_scalar( $row['value'] )
                ? sanitize_text_field( (string) $row['value'] ) : '';
            if ( '' === $attribute_name || '' === $attribute_value ) {
                continue;
            }
            $attribute->set_id( 0 );
            $attribute->set_name( $attribute_name );
            $attribute->set_options( array( $attribute_value ) );
        } else {
            continue;
        }

        $attribute->set_visible( $visible );
        $attribute->set_variation( false );
        $attribute->set_position( count( $attributes ) );
        $attributes[] = $attribute;
    }

    $product = new WC_Product_Simple();

    try {
        $product->set_name( $name );
        $product->set_short_description( $latin_name );
        $product->set_status( 'private' );
        $product->set_slug( sanitize_title( $name ) );
        $product->set_regular_price( $price_raw );
        $product->set_price( $price_raw );
        $product->set_sku( $sku );
        $product->set_category_ids( $categories );
        $product->set_tag_ids( $tags );
        if ( '' !== $weight_raw ) {
            $product->set_weight( $weight_raw );
        }
        $product->set_attributes( plnt_express_add_derived_attributes( $attributes ) );

        // Управление запасами включено всегда; приход из накладной учтётся при её проведении.
        $product->set_manage_stock( true );
        $product->set_stock_quantity( 0 );
        $product->set_stock_status( 'outofstock' );

        $product_id = (int) $product->save();
        if ( $brands && taxonomy_exists( 'product_brand' ) ) {
            wp_set_object_terms( $product_id, $brands, 'product_brand' );
        }
    } catch ( Throwable $error ) {
        wp_send_json_error( array( 'message' => 'Не удалось создать товар: ' . $error->getMessage() ), 400 );
    }

    if ( ! $product_id ) {
        wp_send_json_error( array( 'message' => 'WooCommerce не вернул ID созданного товара.' ), 500 );
    }

    $is_plant = function_exists( 'plnt_plant_cross_sell_is_plant' )
        && plnt_plant_cross_sell_is_plant( $product_id );

    if ( $is_plant ) {
        // Кросс-сейлы добавляются существующим обработчиком при переходе в статус «Личное».
        // Очередь обрабатывается на shutdown после сохранения категорий и меток.

        // Это действие только для экспресс-создания. Обычный «Обновить» не запускает апсейлы.
        if ( function_exists( 'plnt_plant_upsell_update_product' ) ) {
            plnt_plant_upsell_update_product( $product_id );
        }
    }

    wp_send_json_success( array(
        'id'       => $product_id,
        'sku'      => $product->get_sku(),
        'retail_price' => $price_raw,
        'retail_on_sale' => false,
        'editUrl'  => get_edit_post_link( $product_id, '' ),
        'isPlant'  => $is_plant,
        'message'  => $is_plant
            ? 'Товар создан. Апсейлы обработаны, кросс-сейлы будут добавлены штатным обработчиком.'
            : 'Товар создан. Связи растений не запускались.',
    ) );
}
