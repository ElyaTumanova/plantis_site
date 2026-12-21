jQuery(function($){
    var frame;
    function openFrame(){
        if (frame) { frame.open(); return; }
        frame = wp.media({
            title: plntTagImageSettings.title,
            button: { text: plntTagImageSettings.buttonText },
            multiple: false
        });
        frame.on('select', function(){
            var attachment = frame.state().get('selection').first().toJSON();
            $('#product_tag_thumb_id').val(attachment.id);
            $('#product_tag_thumb_preview').html('<img src="'+attachment.sizes.thumbnail.url+'" style="max-width:150px;height:auto;"/>');
            $('.remove_product_tag_image').show();
        });
        frame.open();
    }
    $(document).on('click', '.upload_product_tag_image', function(e){
        e.preventDefault();
        openFrame();
    });
    $(document).on('click', '.remove_product_tag_image', function(e){
        e.preventDefault();
        $('#product_tag_thumb_id').val('');
        $('#product_tag_thumb_preview').empty();
        $(this).hide();
    });
});
