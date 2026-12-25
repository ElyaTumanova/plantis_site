jQuery(function ($) {
    'use strict';

    function message($box, text, error) {
        $box.find('.plnt-admin-gc-message').text(text).css('color', error ? '#b32d2e' : '#008a20');
    }

    function resetPreview($box) {
        $box.removeData('preview');
        $box.find('.plnt-admin-gc-preview').prop('hidden', true);
        $box.find('.plnt-admin-gc-amount').val('');
    }

    function request($box, data, callback, reload) {
        if ($box.data('busy')) return;

        const $controls = $box.find('button, input');
        $box.data('busy', true);
        $controls.prop('disabled', true);
        message($box, 'Выполняется запрос…', false);

        let success = false;
        $.ajax({
            url: window.ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: $.extend({
                action: 'plnt_admin_gc',
                order_id: $box.attr('data-order'),
                nonce: $box.attr('data-nonce')
            }, data)
        }).done(function (response) {
            if (response && response.success && response.data) {
                success = true;
                callback(response.data);
            } else {
                message($box, response && response.data && response.data.message || 'Не удалось выполнить операцию.', true);
            }
        }).fail(function (xhr) {
            const response = xhr.responseJSON;
            message($box,
                response && response.data && response.data.message ||
                'Нет ответа сервера. Обновите заказ и проверьте баланс перед повторной попыткой.',
                true);
        }).always(function () {
            if (!success || !reload) {
                $box.removeData('busy');
                $controls.prop('disabled', false);
            }
        });
    }

    function readyToChange() {
        const $items = $('#woocommerce-order-items');
        if ($items.find('button.cancel-action[data-reload="true"]:visible').length ||
            $items.find('button.save-action:visible').length) {
            window.alert('Сначала сохраните изменения товаров и сумм в заказе.');
            return false;
        }
        // После операции обновляется вся страница, включая итог заказа, примечания и блок Т-Банка.
        return true;
    }

    $(document).on('click', '.plnt-admin-gc-toggle', function () {
        const $button = $(this);
        const $box = $button.closest('.plnt-admin-gc');
        const $form = $box.find('.plnt-admin-gc-form');
        const open = $form.prop('hidden');
        $form.prop('hidden', !open);
        $button.attr('aria-expanded', open ? 'true' : 'false');
        if (open) $form.find('.plnt-admin-gc-code').trigger('focus');
    });

    $(document).on('input', '.plnt-admin-gc-code', function () {
        const $box = $(this).closest('.plnt-admin-gc');
        resetPreview($box);
        $box.find('.plnt-admin-gc-message').empty();
    });

    $(document).on('keydown', '.plnt-admin-gc-code, .plnt-admin-gc-amount', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault(); // Не отправляем форму редактирования заказа.
        const $box = $(this).closest('.plnt-admin-gc');
        $box.find($(this).hasClass('plnt-admin-gc-code') ? '.plnt-admin-gc-check' : '.plnt-admin-gc-apply').trigger('click');
    });

    $(document).on('click', '.plnt-admin-gc-check', function () {
        const $box = $(this).closest('.plnt-admin-gc');
        const code = $.trim($box.find('.plnt-admin-gc-code').val());
        resetPreview($box);

        if (!code) {
            message($box, 'Введите номер сертификата.', true);
            return;
        }
        if (!readyToChange()) return;

        request($box, { operation: 'check', code: code }, function (data) {
            $box.data('preview', data);
            $box.find('.plnt-admin-gc-code').val(data.code);
            $box.find('.plnt-admin-gc-balance').text(data.balance);
            $box.find('.plnt-admin-gc-max').text(data.max_text);
            $box.find('.plnt-admin-gc-amount').val(data.maximum);
            $box.find('.plnt-admin-gc-preview').prop('hidden', false);
            $box.find('.plnt-admin-gc-message').empty();
        }, false);
    });

    $(document).on('click', '.plnt-admin-gc-apply', function () {
        const $box = $(this).closest('.plnt-admin-gc');
        const preview = $box.data('preview');
        const amount = $.trim($box.find('.plnt-admin-gc-amount').val()).replace(',', '.');

        if (!preview || !/^\d+(?:\.\d+)?$/.test(amount) || Number(amount) <= 0 ||
            Number(amount) > Number(preview.maximum)) {
            message($box, 'Укажите сумму не больше доступной и суммы к оплате.', true);
            return;
        }

        if (!readyToChange() || !window.confirm(
            'Применить сертификат ' + preview.code + ' на сумму ' + amount + '?\n' +
            'Страница будет обновлена. Убедитесь, что все изменения заказа сохранены и оплата ещё не получена.'
        )) return;

        request($box, { operation: 'apply', code: preview.code, amount: amount, token: preview.token }, function (data) {
            message($box, data.message, false);
            window.location.reload();
        }, true);
    });

    $(document).on('click', '.plnt-admin-gc-remove', function () {
        const $button = $(this);
        const $box = $button.closest('.plnt-admin-gc');

        if (!readyToChange() || !window.confirm(
            'Удалить сертификат ' + $button.attr('data-code') + ' из заказа и вернуть списанную сумму на его баланс?\n' +
            'Страница будет обновлена. Убедитесь, что все изменения заказа сохранены.'
        )) return;

        request($box, {
            operation: 'remove',
            code: $button.attr('data-code'),
            item_id: $button.attr('data-item'),
            token: $button.attr('data-token')
        }, function (data) {
            message($box, data.message, false);
            window.location.reload();
        }, true);
    });
});
