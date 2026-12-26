<?php

/** Константы и вспомогательные функции */

require get_template_directory() . '/includes/constants.php';
require get_template_directory() . '/includes/helpers.php';


/** Отладка */

// require get_template_directory() . '/includes/server-debug.php';
require get_template_directory() . '/includes/dev-support.php';


/** Переводы */

add_action( 'after_setup_theme', function() {
    load_theme_textdomain( 'plantis-theme', get_template_directory() . '/languages' );
} );


/** Базовые настройки темы */

require get_template_directory() . '/includes/theme-support.php';
require get_template_directory() . '/includes/navigation.php';
require get_template_directory() . '/includes/cleanup.php';


/** WooCommerce */

if ( in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {

    require get_template_directory() . '/woocommerce/includes/wc-bootstrap.php';
    require get_template_directory() . '/woocommerce/includes/wc-menu-functions.php';
    require get_template_directory() . '/woocommerce/includes/wc-card-function.php';

    /** Избранное и подарочные сертификаты */

    require get_template_directory() . '/woocommerce/includes/wc-yith-wishlist-finctions.php';
    require get_template_directory() . '/woocommerce/includes/wc-yith-giftcards-functions.php';

    /** Личный кабинет */

    require get_template_directory() . '/woocommerce/includes/wc-account-functions.php';
}


/** Административная часть */

require get_template_directory() . '/includes/shop-manager.php';
require get_template_directory() . '/includes/admin-fields.php';
require get_template_directory() . '/includes/admin/accounting-tools/opening-import.php';
require get_template_directory() . '/includes/admin/taxonomy-images/cat-images.php';
require get_template_directory() . '/includes/admin/taxonomy-images/tags-image.php';
require get_template_directory() . '/includes/admin/product-sale-tag.php';
require get_template_directory() . '/includes/admin/product-kashpo-category.php';
require get_template_directory() . '/includes/admin/admin-order-peresadka/admin-order-peresadka.php';
require get_template_directory() . '/includes/admin/admin-order-gift-card/admin-order-gift-card.php';
require get_template_directory() . '/includes/admin/accounting-tools/pa-tables-debug.php';


/** Журнал изменений товаров */

require get_template_directory() . '/includes/product-change-logs.php';


/** Статистика товаров и сигналы */

require get_template_directory() . '/includes/signals/product-expo.php';
require get_template_directory() . '/includes/signals/signals.php';


/** Автоматизация работы с товарами */

require get_template_directory() . '/includes/admin/product-category-attributes/product-category-attributes.php';

require get_template_directory() . '/includes/admin/product-cross-sells/product-cross-sells.php';
require get_template_directory() . '/includes/admin/product-cross-sells/product-cross-sells-settings.php';

require get_template_directory() . '/includes/admin/product-up-sells/product-up-sells.php';
require get_template_directory() . '/includes/admin/product-up-sells/product-upsells-settings.php';

require get_template_directory() . '/includes/admin/product-plant-autofill/product-plant-autofill.php';
require get_template_directory() . '/includes/admin/product-express-create/product-express-create.php';


/** Платёжные интеграции */

require get_template_directory() . '/includes/tbank/tbank-payment-links.php';


/** Функции интерфейса */

require get_template_directory() . '/includes/front/icons.php';
require get_template_directory() . '/includes/front/template-functions.php';


/** AJAX и поиск */

require get_template_directory() . '/includes/search-synonims.php';
require get_template_directory() . '/includes/ajax.php';
require get_template_directory() . '/includes/ajax-search.php';


/** SEO и микроразметка */

require get_template_directory() . '/includes/seo-support.php';
require get_template_directory() . '/includes/schema-support.php';
require get_template_directory() . '/includes/yoast-breadcrumb.php';


/** XML-фиды */

require get_template_directory() . '/includes/xml/create_xml_task.php';
require get_template_directory() . '/includes/xml/avito-description.php';
require get_template_directory() . '/includes/xml/create_avito_xml.php';


/** Аналитика */

require get_template_directory() . '/includes/metrika.php';


/** Подключение стилей и скриптов */

require get_template_directory() . '/includes/enqueue-scripts-style.php';