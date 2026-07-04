jQuery(function($){
    $(document).on('click keydown','.sellai-log-toggle',function(e){
        if(e.type==='keydown'&&e.key!=='Enter'&&e.key!==' ')return;
        e.preventDefault();
        var $card=$(this).closest('.sellai-log-session-card, .sellai-log-session');
        $card.toggleClass('is-open');
        $card.find('.sellai-log-messages').slideToggle(200);
    });
    $('.sellai-lead-status-select').on('change',function(){
        var $sel=$(this);
        $.post(SellAI_Admin.ajaxurl,{action:'sellai_update_lead_status',nonce:SellAI_Admin.nonce,lead_id:$sel.data('lead-id'),status:$sel.val()},function(r){
            if(r.success){var $badge=$sel.closest('tr').find('.sa-lead-badge');$badge.attr('class','sa-lead-badge sa-lead-'+$sel.val()).text($sel.val().charAt(0).toUpperCase()+$sel.val().slice(1));}
        });
    });
});
