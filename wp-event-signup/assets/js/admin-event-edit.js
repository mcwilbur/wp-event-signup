(function($){
    $(document).ready(function(){
        var $table = $('#wes-tickets-table');
        var $tbody = $table.find('tbody');

        $('#wes-add-ticket').on('click', function(e){
            e.preventDefault();
            var tpl = WES_EVENT_EDIT.row_template;
            $tbody.append(tpl);
        });

        // Delegate remove
        $tbody.on('click', '.wes-remove-ticket', function(e){
            e.preventDefault();
            $(this).closest('tr').remove();
        });
    });
})(jQuery);
