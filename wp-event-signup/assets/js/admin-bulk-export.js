(function($){
    $(function(){
        // Find the form that wraps the WP_List_Table - adjust selector if needed
        var $form = $('form').has('.wp-list-table');
        if ( $form.length === 0 ) {
            $form = $('form').first();
        }

        $form.on('submit', function(e){
            // handle top bulk select
            var $action = $form.find('select[name="action"]').first();
            if ( !$action.length ) {
                $action = $form.find('select[name="action2"]').first();
            }
            if ( !$action.length ) {
                return true; // not a list table form
            }
            var actionVal = $action.val();
            if ( actionVal !== 'export' ) {
                return true; // let WP handle non-export actions
            }

            e.preventDefault();

            var ids = [];
            $form.find('input[name="registrations[]"]:checked').each(function(){
                ids.push($(this).val());
            });
            if ( ids.length === 0 ) {
                alert( WES_ADMIN.i18n.select_at_least_one || 'Please select at least one registration.' );
                return false;
            }

            var postUrl = WES_ADMIN.admin_post_url || (location.origin + '/wp-admin/admin-post.php');
            var nonce = WES_ADMIN.export_nonce || '';

            var $f = $('<form/>', {
                method: 'post',
                action: postUrl,
                css: { display: 'none' }
            });
            $f.append($('<input/>', { type: 'hidden', name: 'action', value: 'wes_export_registrations' }));
            $f.append($('<input/>', { type: 'hidden', name: 'wes_export_nonce', value: nonce }));
            ids.forEach(function(id){
                $f.append($('<input/>', { type: 'hidden', name: 'registrations[]', value: id }));
            });

            $(document.body).append($f);
            $f.submit();
            return false;
        });
    });
})(jQuery);
