/* global SellAI_Admin */
(function ($) {
    'use strict';

    var step  = 1;
    var total = 6;

    // Tracks the industry selected in step 2 (null = skipped / none chosen)
    var selectedIndustry = null;

    $(function () {
        if ( ! $('.sa-wizard').length ) return;
        updateNav();
        bindColor();
        bindPosition();
        bindApiTest();
        bindIndustry();
    });

    // ── Navigation ───────────────────────────────────────────────
    $('#wizard_next').on('click', function () {
        if ( step === total ) return;
        if ( step === 3 && ! validateKey() ) return;
        save(step, function () { goto(step + 1); });
    });

    $('#wizard_prev').on('click', function () {
        if ( step > 1 ) goto(step - 1);
    });

    function goto(n) {
        $('.sa-wiz-panel[data-panel="' + step + '"]').removeClass('active');
        step = n;
        $('.sa-wiz-panel[data-panel="' + step + '"]').addClass('active');
        updateSteps();
        updateNav();
        if ( step === total ) fillSummary();
    }

    function updateSteps() {
        $('.sa-wiz-step').each(function () {
            var s = parseInt($(this).data('step'));
            $(this)
                .toggleClass('active', s === step)
                .toggleClass('done',   s < step);
            $(this).find('.sa-wiz-step-dot').text( s < step ? '✓' : s );
        });
        $('.sa-wiz-step-line').each(function () {
            $(this).toggleClass('done', parseInt($(this).data('after')) < step);
        });
    }

    function updateNav() {
        $('#wizard_prev').toggle(step > 1 && step < total);
        var $n = $('#wizard_next');
        if ( step === total ) {
            $n.hide();
        } else {
            $n.show().text( step === total - 1 ? SellAI_Admin.i18n.finish_btn : SellAI_Admin.i18n.next_btn );
        }
    }

    // ── Industry picker (step 2) ──────────────────────────────────
    function bindIndustry() {
        $(document).on('click', '.sa-wiz-industry-tile', function () {
            var $tile = $(this);
            var industry = $tile.data('industry');

            // Toggle selection
            if ( $tile.hasClass('sel') ) {
                $tile.removeClass('sel');
                selectedIndustry = null;
                return;
            }

            $('.sa-wiz-industry-tile').removeClass('sel');
            $tile.addClass('sel');
            selectedIndustry = industry;

            // Pre-fill appearance + behaviour fields with industry presets
            var welcome   = $tile.data('welcome')   || '';
            var questions = $tile.data('questions') || '';
            var faq       = $tile.data('faq')       || '';

            if ( welcome   ) $('#wizard_welcome_message').val(welcome);
            if ( questions ) $('#wizard_suggested_questions').val(questions);
            if ( faq       ) $('#wizard_store_faq').val(faq);
        });

        // "Skip" link advances without saving an industry
        $(document).on('click', '#wizard_skip_industry', function (e) {
            e.preventDefault();
            selectedIndustry = null;
            save(2, function () { goto(3); });
        });
    }

    // ── Validation ───────────────────────────────────────────────
    function hasSavedKey() {
        return String($('#wizard_api_key').data('has-key')) === '1';
    }

    function validateKey() {
        var k = $('#wizard_api_key').val().trim();
        if ( ! k && hasSavedKey() ) return true;
        if ( ! k ) { apiMsg('err', SellAI_Admin.i18n.enter_api_key); return false; }
        if ( ! k.startsWith('sk-') ) { apiMsg('err', SellAI_Admin.i18n.key_must_start); return false; }
        return true;
    }

    // ── Save ─────────────────────────────────────────────────────
    function save(s, cb) {
        var data = collect(s);
        if ( ! data ) { if (cb) cb(); return; }

        $('#wizard_saving').show();
        $.post(SellAI_Admin.ajaxurl, {
            action:          'sellai_wizard_save',
            nonce:           SellAI_Admin.nonce,
            wizard_step:     s,
            wizard_data:     data,
            wizard_complete: s === 5 ? 1 : 0,
        }).always(function () {
            $('#wizard_saving').hide();
            if (cb) cb();
        });
    }

    function collect(s) {
        switch (s) {
            case 2:
                if ( ! selectedIndustry ) return null;
                var $tile = $('.sa-wiz-industry-tile.sel');
                return {
                    industry_template:    selectedIndustry,
                    welcome_message:      $tile.data('welcome')   || '',
                    suggested_questions:  ($tile.data('questions') || '').split('\n').filter(function (l) { return l.trim(); }),
                    store_faq:            $tile.data('faq')        || '',
                };
            case 3: return { openai_api_key: $('#wizard_api_key').val(), openai_model: $('#wizard_model').val() };
            case 4: return {
                chat_title:      $('#wizard_chat_title').val(),
                welcome_message: $('#wizard_welcome_message').val(),
                primary_color:   $('#wizard_primary_color').val(),
                button_position: $('input[name="wizard_position"]:checked').val(),
            };
            case 5: return {
                suggested_questions:  $('#wizard_suggested_questions').val().split('\n').filter(function (l) { return l.trim(); }),
                auto_open:            $('#wizard_auto_open').is(':checked') ? 1 : 0,
                product_carousel:     $('#wizard_product_carousel').is(':checked') ? 1 : 0,
                lead_capture_enabled: $('#wizard_lead_capture').is(':checked') ? 1 : 0,
            };
            default: return null;
        }
    }

    // ── API Test ─────────────────────────────────────────────────
    function bindApiTest() {
        $('#wizard_test_api').on('click', function () {
            var k = $('#wizard_api_key').val().trim();
            if (!k && !hasSavedKey()) { apiMsg('err', SellAI_Admin.i18n.enter_key); return; }
            var $b = $(this).prop('disabled', true).text('…');
            apiMsg('info', SellAI_Admin.i18n.connecting);
            $.post(SellAI_Admin.ajaxurl, { action: 'sellai_test_api', nonce: SellAI_Admin.nonce, api_key: k })
                .done(function (r) {
                    if (r.success) apiMsg('ok', SellAI_Admin.i18n.connected_ok);
                    else apiMsg('err', '✗ ' + (r.data && r.data.message ? r.data.message : SellAI_Admin.i18n.invalid_key));
                })
                .fail(function () { apiMsg('err', SellAI_Admin.i18n.connection_error); })
                .always(function () { $b.prop('disabled', false).text(SellAI_Admin.i18n.test_btn); });
        });
    }

    function apiMsg(type, txt) {
        $('#wizard_api_test_result').removeClass('ok err info').addClass(type).html(txt).show();
    }

    // ── Colour swatch ────────────────────────────────────────────
    function bindColor() {
        $('#wizard_primary_color').on('input change', function () {
            $('#wizard_primary_color_val').text($(this).val());
        });
    }

    // ── Position picker ──────────────────────────────────────────
    function bindPosition() {
        $('input[name="wizard_position"]').on('change', function () {
            $('.sa-wiz-pos-opt').removeClass('sel');
            $(this).closest('.sa-wiz-pos-opt').addClass('sel');
        });
    }

    // ── Summary (step 6) ─────────────────────────────────────────
    function fillSummary() {
        var k = $('#wizard_api_key').val() || hasSavedKey();
        var t = $('#wizard_chat_title').val() || '—';
        var c = $('#wizard_primary_color').val() || '#7c3aed';
        $('#wizard_summary_api').html(SellAI_Admin.i18n.api_key_label + ' <strong>' + (k ? SellAI_Admin.i18n.configured : SellAI_Admin.i18n.not_configured) + '</strong>');
        $('#wizard_summary_title').html(SellAI_Admin.i18n.name_label + ' <strong>' + $('<span>').text(t).html() + '</strong>');
        $('#wizard_summary_color').html(
            SellAI_Admin.i18n.color_label + ' <strong>' + $('<span>').text(c).html() + '</strong> ' +
            '<span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:' + $('<span>').text(c).html() + ';vertical-align:middle;margin-left:4px;border:1px solid #e0e0e0;"></span>'
        );
    }

}(jQuery));
