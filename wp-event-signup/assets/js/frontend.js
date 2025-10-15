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

            // client-side check: ensure no selected ticket is already marked sold-out
            var soldOutSelected = [];
            $form.find('input[name="ticket_key"], input[name="ticket_keys[]"]').filter(':checked').each(function () {
                var $inp = $(this);
                var sold = $inp.data('soldout');
                var remaining = $inp.data('remaining');
                if (sold === '1' || sold === 1 || (typeof remaining !== 'undefined' && remaining !== '' && parseInt(remaining, 10) <= 0)) {
                    soldOutSelected.push($inp.val());
                }
            });

            if (soldOutSelected.length > 0) {
                $msg.attr('aria-hidden', 'false').text(WES_FRONTEND.i18n.sold_out || 'One or more selected tickets are sold out. Please adjust your selection.');
                return;
            }

            var formData = $form.serializeArray();
            formData.push({ name: 'action', value: 'es_register' });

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