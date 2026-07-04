(function($){
    var nonce=SellAI_Admin.nonce,ajaxurl=SellAI_Admin.ajaxurl;
    function escHtml(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
    function renderIdxStats(s){
        $('#sellai-idx-products').text(s.indexed_products!==undefined?s.indexed_products.toLocaleString():'—');
        $('#sellai-idx-tokens').text(s.total_tokens!==undefined?s.total_tokens.toLocaleString():'—');
        var stale=s.stale_products!==undefined?s.stale_products:'—';
        $('#sellai-idx-stale').text(stale).css('color',stale>0?'#dc2626':'#16a34a');
    }
    function idxMsg(text,type){
        var bg=type==='ok'?'#dcfce7':type==='err'?'#fef2f2':'#eff6ff';
        var clr=type==='ok'?'#166534':type==='err'?'#991b1b':'#1d4ed8';
        $('#sellai-idx-msg').css({display:'block',background:bg,border:'1px solid '+clr,color:clr,padding:'10px 14px',borderRadius:'8px'}).text(text);
    }
    $('#sellai-idx-status-btn').on('click',function(){
        var btn=$(this).text(SellAI_Admin.i18n.checking).prop('disabled',true);
        $.post(ajaxurl,{action:'sellai_index_status',nonce:nonce},function(r){
            btn.text(SellAI_Admin.i18n.check_status).prop('disabled',false);
            if(r.success)renderIdxStats(r.data);
            else idxMsg(SellAI_Admin.i18n.error_label+(r.data&&r.data.message?r.data.message:'?'),'err');
        }).fail(function(){btn.text(SellAI_Admin.i18n.check_status).prop('disabled',false);});
    });
    $('#sellai-idx-rebuild-btn').on('click',function(){
        if(!confirm(SellAI_Admin.i18n.rebuild_confirm))return;
        var btn=$(this).text(SellAI_Admin.i18n.rebuilding).prop('disabled',true);
        $('#sellai-idx-clear-lock-btn').hide();
        $.post(ajaxurl,{action:'sellai_index_rebuild',nonce:nonce},function(r){
            btn.text(SellAI_Admin.i18n.rebuild_index).prop('disabled',false);
            if(r.success){idxMsg(r.data.message,'ok');if(r.data.stats)renderIdxStats(r.data.stats);}
            else{idxMsg(SellAI_Admin.i18n.error_label+(r.data&&r.data.message?r.data.message:'?'),'err');$('#sellai-idx-clear-lock-btn').show();}
        }).fail(function(){btn.text(SellAI_Admin.i18n.rebuild_index).prop('disabled',false);});
    });
    $('#sellai-idx-reconcile-btn').on('click',function(){
        var btn=$(this).text(SellAI_Admin.i18n.syncing).prop('disabled',true);
        $.post(ajaxurl,{action:'sellai_index_reconcile',nonce:nonce},function(r){
            btn.text(SellAI_Admin.i18n.synchronize).prop('disabled',false);
            if(r.success){idxMsg(r.data.message,'ok');if(r.data.stats)renderIdxStats(r.data.stats);}
            else idxMsg(SellAI_Admin.i18n.error_label+(r.data&&r.data.message?r.data.message:'?'),'err');
        }).fail(function(){btn.text(SellAI_Admin.i18n.synchronize).prop('disabled',false);});
    });
    $('#sellai-idx-clear-lock-btn').on('click',function(){
        var btn=$(this).prop('disabled',true);
        $.post(ajaxurl,{action:'sellai_index_clear_lock',nonce:nonce},function(r){
            btn.prop('disabled',false).hide();
            if(r.success)idxMsg(r.data.message,'ok');
            else idxMsg(SellAI_Admin.i18n.error_label+(r.data&&r.data.message?r.data.message:'?'),'err');
        }).fail(function(){btn.prop('disabled',false);});
    });
    function synMsg(text,ok){$('#sellai-syn-msg').css('color',ok?'#16a34a':'#dc2626').text(text);setTimeout(function(){$('#sellai-syn-msg').text('');},4000);}
    function renderSynRow(item){
        return '<tr style="border-bottom:1px solid var(--sa-border)" data-id="'+escHtml(item.id)+'">'
            +'<td style="padding:7px 0"><strong>'+escHtml(item.entity_name)+'</strong></td>'
            +'<td style="padding:7px 0;font-size:12px">'+escHtml(item.related_name)+'</td>'
            +'<td style="padding:7px 0;font-size:11px;color:var(--sa-text-2)">'+escHtml(item.language||'—')+'</td>'
            +'<td style="padding:7px 0">'
            +'<a href="#" class="sellai-syn-edit" style="margin-right:8px;font-size:12px">'+escHtml(SellAI_Admin.i18n.edit)+'</a>'
            +'<a href="#" class="sellai-syn-del" style="color:#dc2626;font-size:12px">'+escHtml(SellAI_Admin.i18n.delete)+'</a>'
            +'</td></tr>';
    }
    function loadSynonyms(){
        $.post(ajaxurl,{action:'sellai_synonym_list',nonce:nonce},function(r){
            if(!r.success)return;
            var items=r.data.items||[];
            if(items.length===0){$('#sellai-syn-table').hide();$('#sellai-syn-empty').show();}
            else{$('#sellai-syn-empty').hide();var html='';items.forEach(function(i){html+=renderSynRow(i);});$('#sellai-syn-tbody').html(html);$('#sellai-syn-table').show();}
        });
    }
    $('#sellai-syn-load-btn').on('click',function(){
        $(this).text(SellAI_Admin.i18n.loading).prop('disabled',true);
        loadSynonyms();
        setTimeout(function(){$('#sellai-syn-load-btn').text(SellAI_Admin.i18n.load_synonym_list).prop('disabled',false);},1000);
    });
    $('#sellai-syn-save-btn').on('click',function(){
        var term=$('#sellai-syn-term').val().trim(),related=$('#sellai-syn-related').val().trim();
        var lang=$('#sellai-syn-lang').val(),id=parseInt($('#sellai-syn-edit-id').val())||0;
        if(!term||!related){synMsg(SellAI_Admin.i18n.term_required,false);return;}
        var btn=$(this).text(SellAI_Admin.i18n.saving).prop('disabled',true);
        $.post(ajaxurl,{action:'sellai_synonym_save',nonce:nonce,term:term,related:related,lang:lang,id:id},function(r){
            btn.prop('disabled',false);
            if(r.success){synMsg(r.data.message,true);$('#sellai-syn-term,#sellai-syn-related').val('');$('#sellai-syn-lang').val('');$('#sellai-syn-edit-id').val('0');$('#sellai-syn-save-btn').text(SellAI_Admin.i18n.add);$('#sellai-syn-cancel-btn').hide();loadSynonyms();}
            else{btn.text(SellAI_Admin.i18n.add);synMsg(r.data&&r.data.message?r.data.message:'Error.',false);}
        }).fail(function(){btn.text(SellAI_Admin.i18n.add).prop('disabled',false);synMsg(SellAI_Admin.i18n.network_error,false);});
    });
    $('#sellai-syn-cancel-btn').on('click',function(){
        $('#sellai-syn-term,#sellai-syn-related').val('');$('#sellai-syn-lang').val('');$('#sellai-syn-edit-id').val('0');$('#sellai-syn-save-btn').text(SellAI_Admin.i18n.add);$(this).hide();
    });
    $('#sellai-syn-tbody').on('click','.sellai-syn-del',function(e){
        e.preventDefault();if(!confirm(SellAI_Admin.i18n.delete_synonym_confirm))return;
        var id=$(this).closest('tr').data('id');
        $.post(ajaxurl,{action:'sellai_synonym_delete',nonce:nonce,id:id},function(r){
            if(r.success){synMsg(r.data.message,true);loadSynonyms();}
            else synMsg(r.data&&r.data.message?r.data.message:'Error.',false);
        });
    });
    $('#sellai-syn-tbody').on('click','.sellai-syn-edit',function(e){
        e.preventDefault();var row=$(this).closest('tr');
        $('#sellai-syn-edit-id').val(row.data('id'));
        $('#sellai-syn-term').val(row.find('td:eq(0) strong').text());
        $('#sellai-syn-related').val(row.find('td:eq(1)').text());
        $('#sellai-syn-lang').val(row.find('td:eq(2)').text().replace('—',''));
        $('#sellai-syn-save-btn').text(SellAI_Admin.i18n.save_changes);$('#sellai-syn-cancel-btn').show();
        $('html,body').animate({scrollTop:$('#sellai-syn-term').offset().top-100},300);
    });
    $('#sa-diag-test-api').on('click',function(){
        var btn=$(this).text(SellAI_Admin.i18n.testing).prop('disabled',true);
        var res=$('#sa-api-test-result');res.text('').css('color','');
        $.post(ajaxurl,{action:'sellai_test_api',nonce:$(this).data('nonce')},function(r){
            btn.text(SellAI_Admin.i18n.test_btn).prop('disabled',false);
            if(r.success)res.css('color','#16a34a').text('✓ '+SellAI_Admin.i18n.connected);
            else res.css('color','#dc2626').text('✗ '+(r.data&&r.data.message?r.data.message:SellAI_Admin.i18n.error_label));
        }).fail(function(){btn.text(SellAI_Admin.i18n.test_btn).prop('disabled',false);res.css('color','#dc2626').text('✗ '+SellAI_Admin.i18n.network_error);});
    });
    $('#sa-debug-refresh').on('click',function(){
        var nonce2=$(this).data('nonce');
        var btn=$(this).text(SellAI_Admin.i18n.loading).prop('disabled',true);
        $.post(ajaxurl,{action:'sellai_debug_reports',nonce:nonce2},function(r){
            btn.text(SellAI_Admin.i18n.refresh).prop('disabled',false);
            var wrap=$('#sa-debug-reports-wrap');
            if(!r.success){wrap.html('<p style="color:#dc2626;font-size:13px">'+escHtml(SellAI_Admin.i18n.error_loading_reports)+'</p>');return;}
            var reports=r.data.reports||[];
            if(!reports.length){wrap.html('<p style="color:var(--sa-text-2);font-style:italic;font-size:13px">'+escHtml(SellAI_Admin.i18n.no_reports)+'</p>');return;}
            var html='';
            reports.forEach(function(report){
                html+='<div style="border:1px solid var(--sa-border);border-radius:8px;margin-bottom:10px;overflow:hidden">';
                html+='<div style="background:var(--sa-bg);padding:10px 14px;cursor:pointer;display:flex;justify-content:space-between;align-items:center" class="sa-drpt-toggle">';
                html+='<strong style="font-size:13px">'+escHtml(report.query||'—')+'</strong>';
                html+='<span style="font-size:11px;color:var(--sa-text-2)">'+escHtml(report.timestamp||'')+(report.selection_stats?' · '+report.selection_stats.candidates+' '+escHtml(SellAI_Admin.i18n.candidates)+report.selection_stats.final_selected+' '+escHtml(SellAI_Admin.i18n.selected):'')+'</span>';
                html+='</div>';
                html+='<div class="sa-drpt-body" style="display:none;padding:14px;font-size:13px">';
                if(report.tokens)html+='<p style="margin:0 0 8px"><strong>'+escHtml(SellAI_Admin.i18n.tokens)+'</strong> '+escHtml(report.tokens.join(', '))+'</p>';
                if(report.ranked_products&&report.ranked_products.length){
                    html+='<table style="width:100%;border-collapse:collapse;font-size:12px">';
                    html+='<thead><tr style="border-bottom:1px solid var(--sa-border)"><th style="text-align:left;padding:5px 0;color:var(--sa-text-2)">ID</th><th style="text-align:left;padding:5px 0;color:var(--sa-text-2)">'+escHtml(SellAI_Admin.i18n.col_title)+'</th><th style="text-align:left;padding:5px 0;color:var(--sa-text-2)">'+escHtml(SellAI_Admin.i18n.col_score)+'</th></tr></thead><tbody>';
                    report.ranked_products.slice(0,8).forEach(function(p){
                        html+='<tr style="border-bottom:1px solid var(--sa-border);'+(p.selected?'background:#f0fdf4':'')+'">'
                            +'<td style="padding:5px 0">'+(p.product_id||'—')+(p.selected?' ✓':'')+'</td>'
                            +'<td style="padding:5px 0">'+escHtml(p.title||'—')+'</td>'
                            +'<td style="padding:5px 0"><strong>'+(p.score?p.score.toFixed(1):'—')+'</strong></td></tr>';
                    });
                    html+='</tbody></table>';
                }
                html+='</div></div>';
            });
            wrap.html(html);
            wrap.find('.sa-drpt-toggle').on('click',function(){$(this).next('.sa-drpt-body').toggle();});
        }).fail(function(){btn.text(SellAI_Admin.i18n.refresh).prop('disabled',false);});
    });
    var toggle=document.getElementById('sellai-debug-toggle');
    var body=document.getElementById('sellai-debug-body');
    if(toggle&&body){toggle.addEventListener('click',function(){toggle.classList.toggle('is-open');body.classList.toggle('is-open');});}
})(jQuery);
