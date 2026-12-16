<?php
/**
 * Plantis — выбор ранее использованных логинов WordPress.
 * Подключается из functions.php активной темы.
 */
if (!defined('ABSPATH')) exit;

/** Сохраняем маркер только после успешной авторизации. */
add_action('wp_login', function ($user_login, $user) {
    if (headers_sent() || !user_can($user, 'edit_posts') && !user_can($user, 'manage_woocommerce')) {
        return;
    }

    setcookie('plnt_last_login', $user_login, [
        'expires'  => time() + 300,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}, 10, 2);

/** Переносим подтверждённый логин в локальное хранилище браузера. */
function plnt_save_login_to_storage() {
    if (empty($_COOKIE['plnt_last_login']) || !is_user_logged_in()) return;

    $user = wp_get_current_user();
    $login = $user->user_login;
    if (wp_unslash($_COOKIE['plnt_last_login']) !== $login) return;
    ?>
    <script>
    (function () {
        try {
            const key = 'plnt_saved_logins';
            const login = <?php echo wp_json_encode($login, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            let users = JSON.parse(localStorage.getItem(key) || '[]');
            if (!Array.isArray(users)) users = [];
            users = users.filter(user => typeof user === 'string' && user !== login && user);
            users.unshift(login);
            localStorage.setItem(key, JSON.stringify(users.slice(0, 10)));
        } catch (e) {}
        document.cookie = 'plnt_last_login=; Max-Age=0; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    })();
    </script>
    <?php
}
add_action('admin_footer', 'plnt_save_login_to_storage');
add_action('wp_footer', 'plnt_save_login_to_storage');

/** Выпадающий список на стандартной странице входа. */
add_action('login_footer', function () {
    ?>
    <script>
    (function () {
        const loginInput = document.getElementById('user_login');
        const passwordInput = document.getElementById('user_pass');
        if (!loginInput || !passwordInput || !document.getElementById('loginform')) return;

        let users;
        try {
            users = JSON.parse(localStorage.getItem('plnt_saved_logins') || '[]');
        } catch (e) { return; }
        if (!Array.isArray(users)) return;
        users = [...new Set(users.filter(user => typeof user === 'string' && user))].slice(0, 10);
        if (!users.length) return;

        const select = document.createElement('select');
        select.id = 'plnt-login-select';
        select.setAttribute('aria-label', 'Выбрать пользователя');
        select.add(new Option('Выбрать пользователя', ''));
        users.forEach(login => select.add(new Option(login, login)));
        select.value = users.includes(loginInput.value) ? loginInput.value : '';
        loginInput.insertAdjacentElement('beforebegin', select);

        select.addEventListener('change', function () {
            if (loginInput.value !== this.value) passwordInput.value = '';
            loginInput.value = this.value;
            loginInput.dispatchEvent(new Event('input', { bubbles: true }));
            loginInput.dispatchEvent(new Event('change', { bubbles: true }));
            (this.value ? passwordInput : loginInput).focus();
        });
        loginInput.addEventListener('input', function () {
            select.value = users.includes(this.value) ? this.value : '';
        });
    })();
    </script>
    <?php
});

/** Стили списка в стандартном интерфейсе WordPress. */
add_action('login_enqueue_scripts', function () {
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
});


/** Разрешаем создание менеджера магазина без email */

add_action( 'user_profile_update_errors', function( $errors, $update, $user ) {

    if ( ! current_user_can( 'create_users' ) ) {
        return;
    }

    $role = $user->role ?? '';

    if ( $role !== 'shop_manager' ) {
        return;
    }

    if ( empty( $user->user_email ) ) {
        $errors->remove( 'empty_email' );
    }

}, 10, 3 );


/** Убираем обязательность email в интерфейсе создания пользователя */

add_action( 'admin_footer-user-new.php', function() {
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function () {

        const role = document.getElementById('role');
        const email = document.getElementById('email');

        if (!role || !email) return;

        const row = email.closest('tr');
        const required = row?.querySelector('label span');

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
    });
    </script>
    <?php
} );