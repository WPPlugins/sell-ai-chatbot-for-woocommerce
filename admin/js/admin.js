/* global SellAI_Admin, jQuery */
/* WooCommerce AI Sales Assistant — admin.js v2.1.0 */
(function ($) {
    'use strict';

    // Icon SVGs for preview
    var icons = {
        chat:      '&#128172;',
        robot:     '&#129302;',
        star:      '&#11088;',
        lightning: '&#9889;',
    };

    var $preview = null;

    function buildPreview() {
        $preview = $(
            '<div id="sellai-live-preview">' +
            '  <div class="sellai-preview-label">Live Preview</div>' +
            '  <div class="sellai-preview-window">' +
            '    <div class="sellai-preview-header">' +
            '      <div class="sellai-preview-avatar"></div>' +
            '      <div>' +
            '        <div class="sellai-preview-title">AI Assistant</div>' +
            '        <div class="sellai-preview-status">&#9679; Online</div>' +
            '      </div>' +
            '    </div>' +
            '    <div class="sellai-preview-messages">' +
            '      <div class="sellai-preview-bubble">Welcome message appears here.</div>' +
            '    </div>' +
            '    <div class="sellai-preview-input">' +
            '      <div class="sellai-preview-placeholder">Ask me anything...</div>' +
            '      <div class="sellai-preview-send-btn">&#9658;</div>' +
            '    </div>' +
            '  </div>' +
            '  <div class="sellai-preview-toggle"><span class="sellai-preview-icon">&#128172;</span></div>' +
            '</div>'
        );
        $('body').append($preview);
    }

    function updatePreview() {
        if (!$preview) return;

        // Colour
        var color   = '#7c3aed';
        var $ci     = $('input[name="sellai_settings[primary_color]"]');
        var bgColor = $ci.closest('.wp-picker-container').find('.wp-color-result').css('background-color');
        if (bgColor && bgColor !== 'rgba(0, 0, 0, 0)') {
            var m = bgColor.match(/\d+/g);
            if (m && m.length >= 3) {
                color = '#' + m.slice(0,3).map(function(x){ return ('0'+parseInt(x).toString(16)).slice(-2); }).join('');
            }
        } else if ($ci.val()) {
            color = $ci.val();
        }

        var title   = $('input[name="sellai_settings[chat_title]"]').val()        || 'AI Assistant';
        var welcome = $('textarea[name="sellai_settings[welcome_message]"]').val() || '';
        var ph      = $('input[name="sellai_settings[placeholder_text]"]').val()   || 'Ask me anything...';

        // Icon
        var iconVal = $('input[name="sellai_settings[chat_icon]"]:checked').val() || 'chat';
        var iconHtml;
        if (iconVal === 'custom') {
            var customUrl = $('input[name="sellai_settings[chat_icon_url]"]').val();
            iconHtml = customUrl
                ? '<img src="' + customUrl + '" style="width:26px;height:26px;object-fit:contain;border-radius:50%;" />'
                : icons['chat'];
        } else {
            iconHtml = icons[iconVal] || icons['chat'];
        }

        $preview.find('.sellai-preview-header, .sellai-preview-send-btn, .sellai-preview-toggle')
                .css('background-color', color);
        $preview.find('.sellai-preview-avatar')
                .css('background-color', 'rgba(255,255,255,.2)');
        $preview.find('.sellai-preview-title').text(title);
        $preview.find('.sellai-preview-placeholder').text(ph);
        $preview.find('.sellai-preview-icon').html(iconHtml);
        if (welcome) $preview.find('.sellai-preview-bubble').text(welcome.substring(0, 100) + (welcome.length > 100 ? '…' : ''));
    }

    $(document).ready(function () {

        // ---- Color picker ---------------------------------------------------
        $('.sellai-color-field, .sellai-color-picker').wpColorPicker({
            change: function(event, ui) {
                if ($preview) {
                    $preview.find('.sellai-preview-header, .sellai-preview-send-btn, .sellai-preview-toggle')
                            .css('background-color', ui.color.toString());
                    $preview.find('.sellai-preview-avatar')
                            .css('background-color', 'rgba(255,255,255,.2)');
                }
            },
            clear: function() { updatePreview(); }
        });

        // ---- Test API -------------------------------------------------------
        $('#sellai-test-api').on('click', function () {
            var $btn    = $(this);
            var $result = $('#sellai-test-result');
            $btn.prop('disabled', true).text('Testing...');
            $result.removeClass('success error').text('');
            $.ajax({
                url: SellAI_Admin.ajaxurl, method: 'POST',
                data: { action: 'sellai_test_api', nonce: SellAI_Admin.nonce },
                success: function (res) {
                    if (res.success) $result.addClass('success').text('Connected: ' + res.data.message);
                    else             $result.addClass('error').text('Error: ' + (res.data.message || 'Failed'));
                },
                error:    function () { $result.addClass('error').text('Request failed'); },
                complete: function () { $btn.prop('disabled', false).text('Test Connection'); }
            });
        });

        // ---- Live preview (Appearance tab only) ----------------------------
        if (window.location.search.indexOf('tab=design') > -1 || window.location.search.indexOf('tab=appearance') > -1) {
            // Don't rebuild if static preview already exists in page
            if (!$('#sellai-live-preview').length) {
                buildPreview();
            } else {
                $preview = $('#sellai-live-preview');
            }
            updatePreview();

            $('input[name="sellai_settings[chat_title]"], textarea[name="sellai_settings[welcome_message]"], input[name="sellai_settings[placeholder_text]"]')
                .on('input', updatePreview);

            // Icon radio change
            $(document).on('change', 'input[name="sellai_settings[chat_icon]"]', updatePreview);
            $(document).on('input', 'input[name="sellai_settings[chat_icon_url]"]', updatePreview);
        }

        // ---- Document upload (Privacy Policy / Terms) ----------------------
        $(document).on('click', '.sellai-upload-doc-btn', function () {
            var $btn    = $(this);
            var inputId = $btn.data('input');
            var docKey  = $btn.data('doc-key');
            var fileInput = document.getElementById(inputId);

            if (!fileInput || !fileInput.files || !fileInput.files[0]) {
                alert('Najpierw wybierz plik.');
                return;
            }

            var $status = $('#sellai-doc-status-' + docKey);
            $btn.prop('disabled', true).text('Wysylanie...');
            $status.css('color', '#888').text('Trwa wgrywanie...');

            var fd = new FormData();
            fd.append('action',   'sellai_upload_doc');
            fd.append('nonce',    SellAI_Admin.nonce);
            fd.append('doc_key',  docKey);
            fd.append('doc_file', fileInput.files[0], fileInput.files[0].name);

            $.ajax({
                url:         SellAI_Admin.ajaxurl,
                method:      'POST',
                data:        fd,
                processData: false,
                contentType: false,
                success: function (res) {
                    if (res.success) {
                        $status.css('color', '#16a34a').text('✓ ' + res.data.message);
                        // Refresh page to show "active" block
                        setTimeout(function () { location.reload(); }, 1200);
                    } else {
                        var msg = res.data && res.data.message ? res.data.message : 'Upload failed.';
                        $status.css('color', '#dc2626').text('✗ ' + msg);
                        $btn.prop('disabled', false).text('↑ Wgraj dokument');
                    }
                },
                error: function (xhr) {
                    $status.css('color', '#dc2626').text('✗ Blad polaczenia (' + xhr.status + ').');
                    $btn.prop('disabled', false).text('↑ Wgraj dokument');
                }
            });
        });

    });

}(jQuery));
