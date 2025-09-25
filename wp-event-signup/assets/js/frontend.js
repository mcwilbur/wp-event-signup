(function ($) {
    $(document).ready(function () {
        // Modal open
        $('body').on('click', '.wes-open-modal', function (e) {
            e.preventDefault();
            var id = $(this).data('event-id');
            $('.wes-modal-' + id).show();
        });


        // Modal close
        $('body').on('click', '.wes-modal-close', function (e) {
            e.preventDefault();
            $(this).closest('.wes-modal').hide();
        });


        // Submit handler
        $('body').on('submit', '.wes-event-form', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $msg = $form.find('.wes-form-message');
            var formData = $form.serializeArray();
            formData.push({ name: 'action', value: 'es_register' });
            // include the nonce if WP localized it
            if (typeof WES_FRONTEND !== 'undefined' && WES_FRONTEND.nonce) {
                // if a nonce field already exists we don't need to add
            }


            $msg.attr('aria-hidden', 'false').text(WES_FRONTEND.i18n.sending);


            $.post(WES_FRONTEND.ajax_url, $.param(formData), function (resp) {
                if (resp && resp.success) {
                    $msg.text(WES_FRONTEND.i18n.success);
                    $form.trigger('reset');
                } else if (resp && resp.data && resp.data.message) {
                    $msg.text(resp.data.message);
                } else {
                    $msg.text(WES_FRONTEND.i18n.error);
                }
            }).fail(function (xhr) {
                var message = WES_FRONTEND.i18n.error;
                if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    message = xhr.responseJSON.data.message;
                }
                $msg.text(message);
            });
        });
    });
})(jQuery);