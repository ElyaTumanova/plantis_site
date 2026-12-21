<?php
/** Глобальные атрибуты WooCommerce в категориях комнатных растений. */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function plnt_category_attrs_is_plant( int $term_id ): bool {
    $root = get_term_by( 'slug', 'komnatnye-rasteniya', 'product_cat' );

    if ( ! $root || is_wp_error( $root ) ) {
        return false;
    }

    $root_id = (int) $root->term_id;

    return $term_id === $root_id
        || in_array( $root_id, array_map( 'intval', get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ), true );
}

function plnt_category_attrs_get_attributes(): array {
    if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
        return array();
    }

    $attributes = array();

    foreach ( wc_get_attribute_taxonomies() as $attribute ) {
        $taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );

        if ( taxonomy_exists( $taxonomy ) && ! in_array( rawurldecode( $taxonomy ), array( rawurldecode( wc_attribute_taxonomy_name( 'полив_фильтр' ) ), rawurldecode( wc_attribute_taxonomy_name( 'фосвещение' ) ) ), true ) ) {
            $attributes[ $taxonomy ] = $attribute->attribute_label ?: $attribute->attribute_name;
        }
    }

    return $attributes;
}

/**
 * Атрибуты, настроенные у категорий и их родителей.
 * Возвращает [taxonomy => [term_id, ...]] без изменения товаров.
 */
function plnt_get_category_attributes( array $category_ids ): array {
    $all_category_ids = array();

    foreach ( array_unique( array_map( 'absint', $category_ids ) ) as $category_id ) {
        $category = $category_id ? get_term( $category_id, 'product_cat' ) : null;

        if ( ! $category || is_wp_error( $category ) ) {
            continue;
        }

        $all_category_ids[ $category_id ] = $category_id;

        foreach ( get_ancestors( $category_id, 'product_cat', 'taxonomy' ) as $parent_id ) {
            $parent_id = absint( $parent_id );

            if ( $parent_id ) {
                $all_category_ids[ $parent_id ] = $parent_id;
            }
        }
    }

    $allowed    = plnt_category_attrs_get_attributes();
    $configured = array();

    foreach ( $all_category_ids as $category_id ) {
        $rows = get_term_meta( $category_id, 'plnt_plant_category_attributes', true );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $taxonomy = sanitize_text_field( (string) ( $row['taxonomy'] ?? '' ) );
            $term_id  = absint( $row['term_id'] ?? 0 );

            if ( ! $term_id || ! isset( $allowed[ $taxonomy ] ) ) {
                continue;
            }

            $term = get_term( $term_id, $taxonomy );

            if ( $term && ! is_wp_error( $term ) ) {
                $configured[ $taxonomy ][ $term_id ] = $term_id;
            }
        }
    }

    foreach ( $configured as $taxonomy => $term_ids ) {
        $configured[ $taxonomy ] = array_values( $term_ids );
    }

    return $configured;
}

/** Значения настроек категорий растений и их родителей, без дубликатов. */
function plnt_get_category_default_terms( array $category_ids, string $taxonomy, string $meta_key ): array {
    if ( ! taxonomy_exists( $taxonomy ) ) { return array(); }
    $ids = array();
    foreach ( array_unique( array_map( 'absint', $category_ids ) ) as $id ) {
        if ( ! $id || ! plnt_category_attrs_is_plant( $id ) ) { continue; }
        $ids = array_merge( $ids, array( $id ), get_ancestors( $id, 'product_cat', 'taxonomy' ) );
    }
    $result = array();
    foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
        if ( ! plnt_category_attrs_is_plant( $id ) ) { continue; }
        $saved = get_term_meta( $id, $meta_key, true );
        foreach ( is_array( $saved ) ? $saved : array() as $term_id ) {
            $term_id = absint( $term_id );
            $term = $term_id ? get_term( $term_id, $taxonomy ) : null;
            if ( $term && ! is_wp_error( $term ) ) {
                $result[(int) $term->term_id] = (int) $term->term_id;
            }
        }
    }
    return array_values( $result );
}

/** Метки, заданные в выбранных категориях растений и их родителях. */
function plnt_get_category_tags( array $category_ids ): array {
    return plnt_get_category_default_terms( $category_ids, 'product_tag', 'plnt_plant_category_tags' );
}

/** Бренды, заданные в выбранных категориях растений и их родителях. */
function plnt_get_category_brands( array $category_ids ): array {
    return plnt_get_category_default_terms( $category_ids, 'product_brand', 'plnt_plant_category_brands' );
}

/** URL каталога этого PHP-файла внутри активной (или родительской) темы. */
function plnt_category_attrs_asset_base_url(): string {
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

add_action( 'admin_enqueue_scripts', 'plnt_category_attrs_enqueue_assets' );

function plnt_category_attrs_enqueue_assets( string $hook ): void {
    if ( 'term.php' !== $hook ) {
        return;
    }

    $screen = get_current_screen();

    if ( ! $screen || 'product_cat' !== $screen->taxonomy ) {
        return;
    }

    $term_id = absint( $_GET['tag_ID'] ?? 0 );
    if ( ! $term_id || ! plnt_category_attrs_is_plant( $term_id ) ) {
        return;
    }

    $base_url = plnt_category_attrs_asset_base_url();
    $js = __DIR__ . '/product-category-attributes.js';
    $css = __DIR__ . '/product-category-attributes.css';
    if ( '' === $base_url || ! is_readable( $js ) || ! is_readable( $css ) ) {
        return;
    }

    wp_enqueue_script( 'selectWoo' );
    wp_enqueue_style( 'woocommerce_admin_styles' );
    wp_enqueue_style( 'select2' );
    wp_enqueue_style( 'plnt-category-attributes', $base_url . '/product-category-attributes.css', array(), filemtime( $css ) );
    wp_enqueue_script( 'plnt-category-attributes', $base_url . '/product-category-attributes.js', array( 'jquery', 'selectWoo' ), filemtime( $js ), true );
}

add_action( 'product_cat_edit_form_fields', 'plnt_category_attrs_render' );

function plnt_category_attrs_render( $term ): void {
    if ( ! plnt_category_attrs_is_plant( (int) $term->term_id ) ) {
        return;
    }

    $saved = get_term_meta( $term->term_id, 'plnt_plant_category_attributes', true );
    $saved = is_array( $saved ) ? $saved : array();
    $data  = array();

    // В этих строках атрибут задан заранее, а значения выбираются для категории при необходимости.
    $default_slugs = array( 'poliv', 'vlazhnost', 'svet' );
    $default_taxonomies = array();
    foreach ( $default_slugs as $slug ) {
        $default_taxonomies[] = wc_attribute_taxonomy_name( $slug );
    }

    foreach ( plnt_category_attrs_get_attributes() as $taxonomy => $label ) {
        $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
        $values = array();

        foreach ( is_wp_error( $terms ) ? array() : $terms as $value ) {
            $values[] = array( 'id' => (int) $value->term_id, 'name' => $value->name );
        }

        $data[ $taxonomy ] = array( 'label' => $label, 'values' => $values );
    }
    $saved_brands = get_term_meta( $term->term_id, 'plnt_plant_category_brands', true );
    $saved_brands = is_array( $saved_brands ) ? array_map( 'intval', $saved_brands ) : array();
    $brands = taxonomy_exists( 'product_brand' ) ? get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => false, 'orderby' => 'name' ) ) : array();
    $saved_tags = get_term_meta( $term->term_id, 'plnt_plant_category_tags', true );
    $saved_tags = is_array( $saved_tags ) ? array_map( 'intval', $saved_tags ) : array();
    $tags = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false, 'orderby' => 'name' ) );
    ?>
    <?php if ( ! is_wp_error( $tags ) ) : ?>
    <tr class="form-field">
        <th scope="row"><label for="plnt-category-tags">Метки товаров</label></th>
        <td>
            <input type="hidden" name="plnt_category_tags_present" value="1">
            <select id="plnt-category-tags" name="plnt_category_tags[]" multiple class="plnt-category-default-select">
                <?php foreach ( is_wp_error( $tags ) ? array() : $tags as $tag ) : ?>
                    <option value="<?php echo (int) $tag->term_id; ?>" <?php selected( in_array( (int) $tag->term_id, $saved_tags, true ) ); ?>><?php echo esc_html( $tag->name ); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description">Метки подставляются при экспресс-создании нового товара из этой категории.</p>
        </td>
    </tr>
    <?php endif; ?>
    <?php if ( taxonomy_exists( 'product_brand' ) && ! is_wp_error( $brands ) ) : ?>
    <tr class="form-field">
        <th scope="row"><label for="plnt-category-brands">Бренды товаров</label></th>
        <td>
            <input type="hidden" name="plnt_category_brands_present" value="1">
            <select id="plnt-category-brands" name="plnt_category_brands[]" multiple class="plnt-category-default-select">
                <?php foreach ( $brands as $brand ) : ?>
                    <option value="<?php echo (int) $brand->term_id; ?>" <?php selected( in_array( (int) $brand->term_id, $saved_brands, true ) ); ?>><?php echo esc_html( $brand->name ); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description">Бренды подставляются при экспресс-создании нового товара из этой категории.</p>
        </td>
    </tr>
    <?php endif; ?>
    <tr class="form-field">
        <th scope="row"><label>Атрибуты товаров</label></th>
        <td>
            <div id="plnt-category-attributes"></div>
            <p><button type="button" class="button" id="plnt-category-attribute-add">Добавить атрибут</button></p>
            <p class="description">Добавьте атрибут и выберите одно или несколько значений. Выбранные значения можно убрать крестиком.</p>
            <?php wp_nonce_field( 'plnt_category_attrs_save', 'plnt_category_attrs_nonce' ); ?>

            <script type="application/json" id="plnt-category-attributes-data"><?php echo wp_json_encode( array( 'attributes' => (object) $data, 'saved' => array_values( $saved ), 'defaultTaxonomies' => $default_taxonomies ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
        </td>
    </tr>
    <?php
}

add_action( 'edited_product_cat', 'plnt_category_attrs_save' );

function plnt_category_attrs_save( int $term_id ): void {
    if ( ! current_user_can( 'manage_woocommerce' ) || ! plnt_category_attrs_is_plant( $term_id ) ) {
        return;
    }

    if ( ! isset( $_POST['plnt_category_attrs_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['plnt_category_attrs_nonce'] ) ), 'plnt_category_attrs_save' ) ) {
        return;
    }

    if ( isset( $_POST['plnt_category_tags_present'] ) ) {
        $tags = array();
        foreach ( isset( $_POST['plnt_category_tags'] ) && is_array( $_POST['plnt_category_tags'] ) ? wp_unslash( $_POST['plnt_category_tags'] ) : array() as $raw_id ) {
            $id = absint( $raw_id );
            $tag = $id ? get_term( $id, 'product_tag' ) : null;
            if ( $tag && ! is_wp_error( $tag ) ) { $tags[$id] = $id; }
        }
        if ( $tags ) {
            update_term_meta( $term_id, 'plnt_plant_category_tags', array_values( $tags ) );
        } else {
            delete_term_meta( $term_id, 'plnt_plant_category_tags' );
        }
    }

    // Отдельный признак присутствия поля защищает данные, если таксономия недоступна.
    if ( taxonomy_exists( 'product_brand' ) && isset( $_POST['plnt_category_brands_present'] ) ) {
        $brands = array();
        foreach ( isset( $_POST['plnt_category_brands'] ) && is_array( $_POST['plnt_category_brands'] ) ? wp_unslash( $_POST['plnt_category_brands'] ) : array() as $raw_id ) {
            $id = absint( $raw_id );
            $brand = $id ? get_term( $id, 'product_brand' ) : null;
            if ( $brand && ! is_wp_error( $brand ) ) { $brands[$id] = $id; }
        }
        if ( $brands ) {
            update_term_meta( $term_id, 'plnt_plant_category_brands', array_values( $brands ) );
        } else {
            delete_term_meta( $term_id, 'plnt_plant_category_brands' );
        }
    }

    if ( ! isset( $_POST['plnt_category_attrs_present'] ) ) { return; }
    $taxonomies = isset( $_POST['plnt_category_attr_taxonomy'] ) && is_array( $_POST['plnt_category_attr_taxonomy'] )
        ? wp_unslash( $_POST['plnt_category_attr_taxonomy'] ) : array();
    $terms_by_index = isset( $_POST['plnt_category_attr_term_ids'] ) && is_array( $_POST['plnt_category_attr_term_ids'] )
        ? wp_unslash( $_POST['plnt_category_attr_term_ids'] ) : array();
    $allowed = plnt_category_attrs_get_attributes();
    $result  = array();

    foreach ( $taxonomies as $index => $taxonomy ) {
        $taxonomy = sanitize_text_field( (string) $taxonomy );

        if ( ! isset( $allowed[ $taxonomy ] ) ) {
            continue;
        }

        foreach ( (array) ( $terms_by_index[ $index ] ?? array() ) as $raw_id ) {
            $value_id = absint( $raw_id );
            $value = $value_id ? get_term( $value_id, $taxonomy ) : false;

            if ( ! $value || is_wp_error( $value ) ) {
                continue;
            }

            $result[ $taxonomy . ':' . $value_id ] = array(
                'taxonomy' => $taxonomy,
                'term_id'  => $value_id,
            );
        }
    }

    if ( $result ) {
        update_term_meta( $term_id, 'plnt_plant_category_attributes', array_values( $result ) );
    } else {
        delete_term_meta( $term_id, 'plnt_plant_category_attributes' );
    }
}
