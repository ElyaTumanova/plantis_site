
<?php
/**
 * Управление пользователями и административным интерфейсом.
 *
 * - Выбор ранее использованных логинов.
 * - Создание менеджеров магазина без email.
 * - Настройка административного меню менеджеров.
 * - Дополнительные ссылки в административной панели.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/** Выбор ранее использованных логинов */

add_action( 'wp_login', function( $user_login, $user ) {

    if (
        headers_sent()
        || (
            ! user_can( $user, 'edit_posts' )
            && ! user_can( $user, 'manage_woocommerce' )
        )
    ) {
        return;
    }

    setcookie( 'plnt_last_login', $user_login, [
        'expires'  => time() + 300,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ] );

}, 10, 2 );


/** Сохранение подтверждённого логина в браузере */

function plnt_save_login_to_storage() {

    if (
        empty( $_COOKIE['plnt_last_login'] )
        || ! is_user_logged_in()
    ) {
        return;
    }

    $user = wp_get_current_user();
    $login = $user->user_login;

    if ( wp_unslash( $_COOKIE['plnt_last_login'] ) !== $login ) {
        return;
    }

    if (
        ! user_can( $user, 'edit_posts' )
        && ! user_can( $user, 'manage_woocommerce' )
    ) {
        return;
    }

    ?>
    <script>
    (function () {
        try {
            const key = 'plnt_saved_logins';
            const login = <?php echo wp_json_encode(
                $login,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ); ?>;

            let users = JSON.parse(localStorage.getItem(key) || '[]');

            if (!Array.isArray(users)) users = [];

            users = users.filter(user =>
                typeof user === 'string' && user !== login && user
            );

            users.unshift(login);

            localStorage.setItem(
                key,
                JSON.stringify(users.slice(0, 10))
            );

        } catch (e) {}
    })();
    </script>
    <?php
}

add_action( 'admin_footer', 'plnt_save_login_to_storage' );
add_action( 'wp_footer', 'plnt_save_login_to_storage' );


/** Выпадающий список на странице входа */

add_action( 'login_footer', function() {
    ?>
    <script>
    (function () {

        const loginInput = document.getElementById('user_login');
        const passwordInput = document.getElementById('user_pass');

        if (
            !loginInput
            || !passwordInput
            || !document.getElementById('loginform')
        ) return;

        let users;

        try {
            users = JSON.parse(
                localStorage.getItem('plnt_saved_logins') || '[]'
            );
        } catch (e) {
            return;
        }

        if (!Array.isArray(users)) return;

        users = [...new Set(
            users.filter(user => typeof user === 'string' && user)
        )].slice(0, 10);

        if (!users.length) return;

        const select = document.createElement('select');

        select.id = 'plnt-login-select';
        select.setAttribute('aria-label', 'Выбрать пользователя');

        select.add(new Option('Выбрать пользователя', ''));

        users.forEach(login => {
            select.add(new Option(login, login));
        });

        select.value = users.includes(loginInput.value)
            ? loginInput.value
            : '';

        loginInput.insertAdjacentElement('beforebegin', select);

        select.addEventListener('change', function () {

            if (loginInput.value !== this.value) {
                passwordInput.value = '';
            }

            loginInput.value = this.value;

            loginInput.dispatchEvent(
                new Event('input', { bubbles: true })
            );

            loginInput.dispatchEvent(
                new Event('change', { bubbles: true })
            );

            (this.value ? passwordInput : loginInput).focus();

        });

        loginInput.addEventListener('input', function () {

            select.value = users.includes(this.value)
                ? this.value
                : '';

        });

    })();
    </script>
    <?php
} );


/** Стили выпадающего списка */

add_action( 'login_enqueue_scripts', function() {
    ?>
    <style>
        #plnt-login-select {
            display: block;
            width: 100%;
            min-height: 40px;
            margin: 4px 0 8px;
            padding: 5px 12px;
            font-size: 16px;
            border: 1px solid #8c8f94;
            border-radius: 4px;
            background-color: #fff;
            box-sizing: border-box;
        }
    </style>
    <?php
} );


/** Создание менеджера магазина без email */

add_action( 'user_profile_update_errors', function( $errors, $update, $user ) {

    if ( $update || ! current_user_can( 'create_users' ) ) {
        return;
    }

    if ( ( $user->role ?? '' ) !== 'shop_manager' ) {
        return;
    }

    if ( empty( $user->user_email ) ) {
        $errors->remove( 'empty_email' );
    }

}, 10, 3 );


/** Обязательность email в интерфейсе создания пользователя */

add_action( 'admin_footer-user-new.php', function() {
    ?>
    <script>
    (function () {

        const role = document.getElementById('role');
        const email = document.getElementById('email');

        if (!role || !email) return;

        const row = email.closest('tr');
        const required = row?.querySelector('label .description');

        function updateEmailRequirement() {

            const optional = role.value === 'shop_manager';

            email.required = !optional;

            email.setAttribute(
                'aria-required',
                optional ? 'false' : 'true'
            );

            row?.classList.toggle('form-required', !optional);

            if (required) {
                required.hidden = optional;
            }
        }

        role.addEventListener('change', updateEmailRequirement);

        updateEmailRequirement();

    })();
    </script>
    <?php
} );


/** Проверка роли менеджера магазина */

function plnt_is_shop_manager() {

    $roles = wp_get_current_user()->roles;

    return in_array( 'shop_manager', $roles, true )
        && ! in_array( 'administrator', $roles, true );
}


/** Разрешённые разделы меню и порядок их отображения */

function plnt_shop_manager_menu() {

    return [
        [
            'slugs'  => [ 'index.php' ],
            'titles' => [ 'Консоль' ],
        ],
        [
            'slugs'  => [ 'upload.php' ],
            'titles' => [ 'Медиафайлы' ],
        ],
        [
            'slugs'  => [ 'plantis-signals' ],
            'titles' => [ 'Сигналы' ],
        ],
        [
            'slugs'  => [ 'woocommerce' ],
            'titles' => [ 'WooCommerce' ],
        ],
        [
            'slugs'  => [ 'edit.php?post_type=product' ],
            'titles' => [ 'Товары' ],
        ],
        [
            'slugs'  => [],
            'titles' => [ 'Учет', 'Учёт' ],
        ],
        [
            'slugs'  => [ 'plnt-product-links' ],
            'titles' => [ 'Авто связи', 'Автосвязи' ],
        ],
        [
            'slugs'  => [ 'wc-admin&path=/analytics/overview' ],
            'titles' => [ 'Аналитика' ],
        ],
        [
            'slugs'  => [],
            'titles' => [ 'Настройки темы' ],
        ],
    ];
}


/** Определение позиции пункта меню */

function plnt_shop_manager_menu_position( $item ) {

    $slug  = $item[2] ?? '';
    $title = trim( wp_strip_all_tags( $item[0] ?? '' ) );

    foreach ( plnt_shop_manager_menu() as $position => $allowed ) {

        if (
            in_array( $slug, $allowed['slugs'], true )
            || in_array( $title, $allowed['titles'], true )
        ) {
            return $position;
        }
    }

    return null;
}


/** Скрытие остальных разделов меню */

add_action( 'admin_menu', function() {

    if ( ! plnt_is_shop_manager() ) {
        return;
    }

    global $menu;

    foreach ( $menu as $item ) {

        if ( plnt_shop_manager_menu_position( $item ) === null ) {
            remove_menu_page( $item[2] );
        }
    }

}, PHP_INT_MAX );


/** Включение пользовательского порядка меню */

add_filter( 'custom_menu_order', function( $enabled ) {

    return plnt_is_shop_manager() ? true : $enabled;

} );


/** Сортировка разделов меню */

add_filter( 'menu_order', function( $order ) {

    if ( ! plnt_is_shop_manager() ) {
        return $order;
    }

    global $menu;

    $weights = [];

    foreach ( $menu as $item ) {

        $weights[ $item[2] ] =
            plnt_shop_manager_menu_position( $item ) ?? 999;
    }

    usort( $order, function( $a, $b ) use ( $weights ) {

        return ( $weights[$a] ?? 999 )
            <=> ( $weights[$b] ?? 999 );

    } );

    return $order;

}, 999 );


/** Дополнительные ссылки в административной панели */

add_action( 'admin_bar_menu', function( $admin_bar ) {

    if ( ! plnt_is_shop_manager() ) {
        return;
    }

    $admin_bar->add_node( [
        'id'    => 'plnt-fastest-cache',
        'title' => 'WP Fastest Cache',
        'href'  => admin_url(
            'admin.php?page=wpfastestcacheoptions'
        ),
    ] );

}, 999 );
