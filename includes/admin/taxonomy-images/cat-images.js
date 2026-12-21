jQuery(function($) {
    let frame;

    $(document).on('click', '.plnt-upload-front-image', function(e) {
        e.preventDefault();

        frame = wp.media({
            title: 'Выберите изображение',
            button: { text: 'Использовать' },
            multiple: false
        });

        frame.on('select', function() {
            const attachment = frame.state().get('selection').first().toJSON();

            $('#front_image').val(attachment.id);
            $('#front_image_preview').html('<img src="' + attachment.sizes.thumbnail.url + '" style="max-width:150px;height:auto;" />');
        });

        frame.open();
    });

    $(document).on('click', '.plnt-remove-front-image', function(e) {
        e.preventDefault();

        $('#front_image').val('');
        $('#front_image_preview').html('');
    });
});

jQuery(function($) {

	$(document).on('click', '.plnt-upload-catalog-image', function(e) {
		e.preventDefault();

		const frame = wp.media({
			title: 'Выберите изображение',
			button: { text: 'Использовать' },
			multiple: false
		});

		frame.on('select', function() {
			const attachment = frame.state().get('selection').first().toJSON();

			$('#catalog_image').val(attachment.id);
			$('#catalog_image_preview').html(
				'<img src="' + attachment.sizes.thumbnail.url + '" style="max-width:150px;height:auto;" />'
			);
		});

		frame.open();
	});

	$(document).on('click', '.plnt-remove-catalog-image', function(e) {
		e.preventDefault();

		$('#catalog_image').val('');
		$('#catalog_image_preview').html('');
	});

});
