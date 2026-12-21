jQuery(function($) {
    $(document).on('click', '.plnt-admin-add-peresadka', function(e) {
        e.preventDefault();

        const $button = $(this);
        const $panel = $('#woocommerce-order-items');
        const settings = window.woocommerce_admin_meta_boxes;
        const productId = parseInt($button.attr('data-peresadka-id'), 10);
        const orderId = parseInt(settings && settings.post_id, 10);

        if ($button.prop('disabled')) {
            return;
        }

        if (!settings || !settings.order_item_nonce || !orderId || !productId) {
            window.alert('Не удалось определить заказ. Обновите страницу.');
            return;
        }

        const originalText = $button.html();
        $button.prop('disabled', true).text('Добавление...');
        $panel.block({ message: null, overlayCSS: { background: '#fff', opacity: 0.6 } });

        const data = {
            action: 'woocommerce_add_order_item',
            order_id: orderId,
            security: settings.order_item_nonce,
            plnt_admin_peresadka: '1',
            data: [{ id: productId, qty: 1 }]
        };

        // Как у штатной кнопки добавления товара: сохраняем незавершённые
        // правки количества/цен, чтобы не потерять их при обновлении списка.
        if ($panel.find('button.cancel-action[data-reload="true"]').length) {
            data.items = $('table.woocommerce_order_items :input[name], .wc-order-totals-items :input[name]').serialize();
        }

        $.ajax({
            url: settings.ajax_url || ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: data
        })
        .done(function(response) {
            if (!response || !response.success || !response.data || !response.data.html) {
                const message = response && response.data && response.data.error
                    ? response.data.error
                    : 'Не удалось добавить пересадку.';
                window.alert(message);
                return;
            }

            // Без перезагрузки страницы: иначе новый auto-draft заказ
            // может открыться как другая новая форма.
            $panel.find('.inside').empty().append(response.data.html);
            $panel.trigger('wc_order_items_reloaded');

            // Обновляем историю заказа, если WooCommerce вернул её разметку.
            if (response.data.notes_html && $('#woocommerce-order-notes ul.order_notes').length) {
                $('#woocommerce-order-notes ul.order_notes').replaceWith(response.data.notes_html);
            }
        })
        .fail(function(xhr) {
            const message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error
                ? xhr.responseJSON.data.error
                : 'Ошибка AJAX при добавлении пересадки.';
            window.alert(message);
        })
        .always(function() {
            $panel.unblock();
            $button.prop('disabled', false).html(originalText);
        });
    });
});
