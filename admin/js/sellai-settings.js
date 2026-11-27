jQuery(function($){
    // Icon picker
    document.querySelectorAll('#sellai-icon-picker input[type=radio]').forEach(function(r){
        r.addEventListener('change',function(){
            document.querySelectorAll('.sellai-icon-option').forEach(function(el){el.classList.remove('is-selected');});
            r.closest('.sellai-icon-option').classList.add('is-selected');
            var wrap=document.getElementById('sellai-custom-icon-wrap');
            if(wrap) wrap.style.display = r.value==='custom' ? '' : 'none';
        });
    });

    // Lead capture trigger toggle
    $('#sellai_lead_capture_trigger').on('change', function(){
        $('#sellai-lead-delay-row').toggle($(this).val() === 'after_n_messages');
    });

    // Smart triggers body toggle
    $('#sellai-triggers-master').on('change',function(){ $('#sellai-triggers-body').toggle(this.checked); });

    // Range sliders
    $('#chat_width_range').on('input', function() { $('#chat_width_val').val($(this).val()); });
    $('#chat_width_val').on('input', function() {
        var v = parseInt($(this).val(), 10);
        if (!isNaN(v) && v >= 280 && v <= 900) $('#chat_width_range').val(v);
    });
    $('#chat_height_range').on('input', function() { $('#chat_height_val').val($(this).val()); });
    $('#chat_height_val').on('input', function() {
        var v = parseInt($(this).val(), 10);
        if (!isNaN(v) && v >= 300 && v <= 900) $('#chat_height_range').val(v);
    });

    // Live preview
    $('#sellai_chat_title').on('input',function(){ $('#sellai-preview-title').text($(this).val()||'AI Chatbot'); });
    $('#sellai_welcome_message').on('input',function(){ $('#sellai-preview-bubble').text($(this).val().substring(0,80)); });

    // API test
    $('#sellai-test-btn').on('click',function(){
        var key = $('#sellai_api_key').val().trim();
        // Empty field + saved key = test the saved key on the server.
        if(!key && String($('#sellai_api_key').data('has-key')) !== '1'){ $('#sellai-test-result').text(SellAI_Admin.i18n.enter_api_key).css('color','var(--sa-red)'); return; }
        var $b = $(this).prop('disabled',true).text(SellAI_Admin.i18n.testing);
        $('#sellai-test-result').text(SellAI_Admin.i18n.testing).css('color','var(--sa-text-3)');
        $.post(SellAI_Admin.ajaxurl,{action:'sellai_test_api',nonce:SellAI_Admin.nonce,api_key:key},function(r){
            if(r.success){ $('#sellai-test-result').text('✓ ' + SellAI_Admin.i18n.test_ok).css('color','var(--sa-green)'); }
            else { $('#sellai-test-result').text('✗ ' + SellAI_Admin.i18n.error_label + ' ' + (r.data && r.data.message ? r.data.message : SellAI_Admin.i18n.invalid_key)).css('color','var(--sa-red)'); }
        }).fail(function(){ $('#sellai-test-result').text('✗ ' + SellAI_Admin.i18n.connection_error).css('color','var(--sa-red)'); })
          .always(function(){ $b.prop('disabled',false).text(SellAI_Admin.i18n.test_btn); });
    });

    // Track admin locale for reload detection
    var _prevLocale = $('#sellai_admin_locale').val();

    // Save form
    $('#sellai-settings-form').on('submit',function(e){
        e.preventDefault();
        var $btn=$('[type=submit]',this).prop('disabled',true).text(SellAI_Admin.i18n.saving);
        var $st=$('#sellai-save-status');
        $.post(SellAI_Admin.ajaxurl, $(this).serialize()+'&action=sellai_save_tab', function(r){
            if(r.success){
                var newLocale = $('#sellai_admin_locale').val();
                if ( _prevLocale !== undefined && _prevLocale !== newLocale ) {
                    window.location.reload();
                    return;
                }
                // API key: clear the field and untick "remove" so a later save cannot remove the key again.
                if (r.data && typeof r.data.has_key !== 'undefined' && $('#sellai_api_key').length) {
                    $('#sellai_api_key').val('').attr('placeholder', r.data.key_hint).data('has-key', r.data.has_key ? '1' : '0');
                    $('#sellai_api_key_remove').prop('checked', false).val('');
                    $('#sellai-api-key-saved').toggle(!!r.data.has_key);
                }
                $st.text('✓ ' + SellAI_Admin.i18n.saved).css('color','var(--sa-green)');
            }
            else{$st.text('✗ ' + SellAI_Admin.i18n.save_error).css('color','var(--sa-red)');}
            $btn.prop('disabled',false).text(SellAI_Admin.i18n.btn_save);
            setTimeout(function(){$st.text('');},3000);
        });
    });
});
