/* global SellAI, jQuery */
/* WooCommerce AI Sales Assistant — chatbot.js v2.6.0 */
(function ($) {
    'use strict';

    var loading    = false;
    var staged     = {};
    // Per-chat-instance last quantity from conversation
    var sessionQty = {};
    // Per-chat lead capture message counter
    var leadMsgCount  = {};
    var leadFormShown = {};
    // 2.1: stops the answer being streamed (null = nothing to stop).
    var stopCurrent   = null;
    var EXPAND_KEY    = 'sellai_expanded';

    /* ═══════════════════════════════════════════════════════ INIT ══ */
    function init() {
        var $chats = $('.sellai-chat');
        if (!$chats.length) return;
        // "Ask AI" buttons of [sellai_recommendations] show only where a chat is on the page.
        document.documentElement.classList.add('sellai-has-chat');

        // A/B test (Sell.AI Pro): pick / restore the visitor's variant before
        // the welcome message is shown, then count the impression.
        abInit();

        $chats.filter(':not(.sellai-inline)').each(function () {
            var $chat = $(this);
            var id    = $chat.attr('id');
            [$chat, $('[data-sellai-target="' + id + '"]'), $('#sellai-overlay-' + id)].forEach(function ($el) {
                if ($el.length && $el.parent()[0] !== document.body) {
                    document.body.appendChild($el[0]);
                }
            });
        });

        // Contact bar of an offer made earlier in this browser session (2.0).
        $chats.each(function () { updateEnqBar($(this)); });

        $chats.each(function () {
            var $chat = $(this);
            sessionQty[$chat.attr('id')] = 1;
            renderQuickBtns($chat);
            bindEvents($chat);
            // Restore history from server session (survives page navigation)
            fillLauncherThumbs($chat);
            if (!$chat.hasClass('sellai-inline')) {
                var expanded = false;
                try { expanded = window.localStorage.getItem(EXPAND_KEY) === '1'; } catch (e) { /* ignore */ }
                if (expanded) setExpanded($chat, true);
            }
            restoreSessionHistory($chat, function(hadHistory) {
                if (!hadHistory) {
                    renderWelcome($chat);
                }
                if (SellAI.auto_open && !$chat.hasClass('sellai-inline')) {
                    setTimeout(function () { openChat($chat); }, (parseInt(SellAI.auto_open_delay, 10) || 5) * 1000);
                }
            });
        });

        if (SellAI.product_id) trackEvent('product_viewed', SellAI.product_id);
    }

    /* ══════════════════════════════════ RESTORE SESSION ══ */
    function restoreSessionHistory($chat, callback) {
        $.post(SellAI.ajaxurl,
            { action: 'sellai_restore_session', nonce: SellAI.nonce },
            function(res) {
                if (!res.success || !res.data.messages || !res.data.messages.length) {
                    callback(false);
                    return;
                }
                res.data.messages.forEach(function(msg) {
                    if (msg.role === 'user') {
                        appendUserMsg($chat, msg.content);
                    } else if (msg.role === 'assistant') {
                        // PHP already cleaned the text and extracted cards
                        var cards = (msg.cards && msg.cards.length) ? msg.cards : null;
                        if (msg.content || cards) {
                            appendBotMsg($chat, msg.content || '', cards, 1);
                        }
                    }
                });
                callback(true);
            }
        ).fail(function() { callback(false); });
    }

    /* ══════════════════════════════════════ WELCOME SCREEN (2.1) ══ */
    /**
     * Welcome message, the shop's products as a fanned stack (tap = ask the
     * assistant about them) and a short note that an AI answers.
     */
    function renderWelcome($chat) {
        if ($chat.hasClass('sellai-fullpage')) return renderFpStart($chat);
        var $wrap = appendBotMsg($chat, SellAI.welcome);
        $wrap.addClass('sellai-welcome');
        var $time = $wrap.find('.sellai-msg-time');
        var sc = SellAI.showcase;
        if (sc && sc.items && sc.items.length && sc.ask && !$chat.hasClass('sellai-fullpage')) {
            var items = sc.items.slice(0, 3);
            var $btn  = $('<button type="button" class="sellai-showcase"></button>')
                .attr('aria-label', sc.title + ': ' + sc.ask).data('message', sc.ask);
            var $fan  = $('<span class="sellai-showcase-fan" aria-hidden="true"></span>').addClass('is-' + items.length);
            items.forEach(function (p) {
                $('<img alt="" loading="lazy" decoding="async">').attr('src', p.image).appendTo($fan);
            });
            var $text = $('<span class="sellai-showcase-text"></span>');
            $('<strong></strong>').text(sc.title).appendTo($text);
            $('<span class="sellai-showcase-names"></span>').text(items.map(function (p) { return decodeHtml(p.name); }).join(' · ')).appendTo($text);
            $btn.append($fan, $text, '<span class="sellai-showcase-go" aria-hidden="true">&rsaquo;</span>');
            if ($time.length) { $btn.insertBefore($time); } else { $wrap.append($btn); }
        }
        if (SellAI.ai_notice) {
            var $note = $('<div class="sellai-ai-notice"></div>').text(i18n('ai_notice') + ' ');
            if (SellAI.privacy_url) {
                $('<a target="_blank" rel="noopener"></a>').attr('href', SellAI.privacy_url).text(i18n('privacy_link')).appendTo($note);
            }
            if ($time.length) { $note.insertBefore($time); } else { $wrap.append($note); }
        }
        $time.remove();
        return $wrap;
    }

    /**
     * Full-page chat start screen (2.1, [sellai_fullpage]): icon, heading,
     * welcome text, the question field in the middle, suggested questions as
     * cards and the shop's products as tiles. Removed with the first message.
     */
    function renderFpStart($chat) {
        $chat.addClass('is-empty');
        $chat.find('.sellai-fp-start, .sellai-fp-below').remove();
        // [sellai_chatbot] (compact): a search bar; heading and text only when given.
        var compact = $chat.hasClass('sellai-fp-compact');
        var title   = $chat.data('fp-title') || (compact ? '' : $chat.find('.sellai-title').first().text());
        var welcome = $chat.data('fp-welcome') || (compact ? '' : SellAI.welcome);
        if ($chat.data('fp-placeholder')) $chat.find('.sellai-input').attr('placeholder', $chat.data('fp-placeholder'));
        var $start  = $('<div class="sellai-fp-start"></div>');
        if (!compact) {
            $('<div class="sellai-fp-icon" aria-hidden="true"></div>').append($chat.find('.sellai-avatar').first().children().clone()).appendTo($start);
        }
        if (title) $start.append($('<h2 class="sellai-fp-title"></h2>').text(title));
        if (welcome) $('<div class="sellai-fp-welcome"></div>').html(fmt(welcome)).appendTo($start);
        $chat.find('.sellai-messages').append($start);

        var $below = $('<div class="sellai-fp-below"></div>');
        var btns = (SellAI.quick_btns || []).slice(0, 4);
        if (btns.length) {
            var $grid = $('<div class="sellai-fp-suggest-grid" role="list"></div>');
            btns.forEach(function (b) {
                $('<button type="button" class="sellai-fp-suggest" role="listitem"></button>').data('message', b.message)
                    .append($('<span class="sellai-fp-suggest-text"></span>').text(b.label), '<span class="sellai-fp-suggest-go" aria-hidden="true">&#8599;</span>')
                    .appendTo($grid);
            });
            $below.append($grid);
        }
        var sc = SellAI.showcase;
        if (sc && sc.items && sc.items.length && String($chat.data('fp-products')) !== '0') {
            var $sc = $('<div class="sellai-fp-products-row"></div>');
            $('<div class="sellai-fp-label"></div>').text(sc.title).appendTo($sc);
            var $tiles = $('<div class="sellai-fp-tiles"></div>').appendTo($sc);
            sc.items.slice(0, 4).forEach(function (p) {
                var name = decodeHtml(p.name);
                $('<button type="button" class="sellai-fp-tile"></button>')
                    .data('message', i18n('showcase_item_ask').replace('%s', name))
                    .attr('aria-label', i18n('showcase_item_ask').replace('%s', name))
                    .append($('<span class="sellai-fp-tile-img"></span>').append($('<img alt="" loading="lazy" decoding="async">').attr('src', p.image)),
                        $('<span class="sellai-fp-tile-name"></span>').text(name),
                        $('<span class="sellai-fp-tile-price"></span>').text(decodeHtml(p.price || '')))
                    .appendTo($tiles);
            });
            $below.append($sc);
        }
        if (SellAI.ai_notice) {
            var $note = $('<div class="sellai-ai-notice"></div>').text(i18n('ai_notice') + ' ');
            if (SellAI.privacy_url) $('<a target="_blank" rel="noopener"></a>').attr('href', SellAI.privacy_url).text(i18n('privacy_link')).appendTo($note);
            $below.append($note);
        }
        $chat.append($below);
        return $start;
    }
    /** First message of a full-page chat: the start screen gives way to the conversation. */
    function leaveFpStart($chat) {
        if (!$chat.hasClass('is-empty')) return;
        $chat.removeClass('is-empty');
        $chat.find('.sellai-fp-start, .sellai-fp-below').remove();
        // Phones: bring the whole chat into view, so the answer and the field are on screen.
        if (window.innerWidth <= 768 && $chat[0].scrollIntoView) {
            var top = $chat[0].getBoundingClientRect().top;
            if (Math.abs(top) > 8) $chat[0].scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    }

    /** Product photos in the round chat button on phones, only when the shop turned it on (otherwise the chosen icon). */
    function fillLauncherThumbs($chat) {
        var $toggle = $('[data-sellai-target="' + $chat.attr('id') + '"]');
        var sc = SellAI.showcase;
        if (!SellAI.launcher_thumbs || !$toggle.length || !sc || !sc.items || sc.items.length < 2) return;
        var $t = $toggle.find('.sellai-toggle-thumbs').empty();
        sc.items.slice(0, 2).forEach(function (p) {
            $('<img alt="" loading="lazy" decoding="async">').attr('src', p.image).appendTo($t);
        });
        $toggle.addClass('has-thumbs');
    }

    /** Larger window on computers (2.1); remembered in this browser. */
    function setExpanded($chat, on) {
        $chat.toggleClass('is-expanded', !!on);
        var $b = $chat.find('.sellai-btn-expand');
        var title = on ? $b.data('title-collapse') : $b.data('title-expand');
        $b.attr({ 'aria-pressed': on ? 'true' : 'false', title: title, 'aria-label': title });
        try { window.localStorage.setItem(EXPAND_KEY, on ? '1' : '0'); } catch (e) { /* ignore */ }
        scrollBottom($chat);
    }

    /* ══════════════════════════════════════ QUICK ACTION BUTTONS ══ */
    function renderQuickBtns($chat) {
        var $qa  = $chat.find('.sellai-quick-actions');
        var btns = SellAI.quick_btns || [];
        $qa.empty().removeClass('sellai-qa-used');
        if (!btns.length) { $qa.hide(); return; }
        btns.forEach(function (b) {
            $('<div>', { role: 'button', tabindex: '0', 'class': 'sellai-quick-btn', 'aria-label': b.label })
                .text(b.label).data('message', b.message).appendTo($qa);
        });
        $qa.css('display', '');
    }

    /* ══════════════════════════════════════════ EVENT BINDING ══ */
    function bindEvents($chat) {
        var id       = $chat.attr('id');
        var $toggle  = $('[data-sellai-target="' + id + '"]');
        var $overlay = $('#sellai-overlay-' + id);
        var isInline = $chat.hasClass('sellai-inline');

        if (!isInline) {
            $toggle.on('click keydown', function (e) {
                if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
                if (e.type === 'keydown') e.preventDefault();
                isOpen($chat) ? closeChat($chat) : openChat($chat);
            });
            $overlay.on('click', function () { closeChat($chat); });
            $(document).on('keydown.sellai-' + id, function (e) {
                if (e.key === 'Escape' && isOpen($chat)) closeChat($chat);
            });
        }

        $chat.on('click keydown', '.sellai-btn-close', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter') return;
            closeChat($chat);
        });
        $chat.on('click keydown', '.sellai-btn-clear', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter') return;
            clearChat($chat);
        });
        $chat.on('click keydown', '.sellai-btn-send', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            if (e.type === 'keydown') e.preventDefault();
            if ($(this).hasClass('is-stop')) { if (stopCurrent) stopCurrent(); return; }
            if (!$(this).hasClass('is-disabled')) sendMessage($chat);
        });
        $chat.on('click keydown', '.sellai-btn-expand', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            if (e.type === 'keydown') e.preventDefault();
            setExpanded($chat, !$chat.hasClass('is-expanded'));
        });
        // Full-page start screen: suggested questions and product tiles.
        $chat.on('click', '.sellai-fp-suggest, .sellai-fp-tile', function () {
            if (loading) return;
            var msg = $(this).data('message');
            if (msg) { $chat.find('.sellai-input').val(msg); sendMessage($chat); }
        });
        // Welcome screen products: ask the assistant about them.
        $chat.on('click', '.sellai-showcase', function () {
            if (loading) return;
            var msg = $(this).data('message');
            if (msg) { $chat.find('.sellai-input').val(msg); sendMessage($chat); }
        });
        // Product carousel arrows.
        $chat.on('click', '.sellai-carousel-btn', function () {
            var track = $(this).closest('.sellai-carousel').find('.sellai-carousel-track')[0];
            if (!track) return;
            var card = track.querySelector('.sellai-pcard');
            var step = card ? card.getBoundingClientRect().width + 10 : track.clientWidth * 0.8;
            var dir  = $(this).hasClass('sellai-carousel-prev') ? -1 : 1;
            if (document.documentElement.dir === 'rtl') dir = -dir;
            track.scrollBy({ left: dir * step, behavior: 'smooth' });
        });
        // Photo button on a carousel card = the card's own "Add to cart" button.
        $chat.on('click', '.sellai-quick-add', function () {
            var $main = $(this).closest('.sellai-pcard').find('button.sellai-btn-cart').first();
            if ($main.length && !$main.prop('disabled') && !$main.hasClass('added')) addToCart($chat, $main);
        });
        // Order lookup form (2.1, Sell.AI Pro order status).
        $chat.on('submit', '.sellai-order-form', function (e) { e.preventDefault(); submitOrderForm($chat, $(this)); });
        // Answer feedback (2.1).
        $chat.on('click', '.sellai-fb-btn', function () { sendFeedback($chat, $(this)); });
        $chat.on('submit', '.sellai-fb-form', function (e) { e.preventDefault(); sendFeedbackComment($(this)); });
        $chat.on('keydown', '.sellai-input', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage($chat); }
        });
        $chat.on('input', '.sellai-input', function () {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 100) + 'px';
            // Typing an own answer dismisses the suggested replies.
            if (String(this.value || '').trim()) removeQuickReplies($chat);
        });
        // Quick reply chip: send its text as the visitor's message (buttons → Enter/Space work natively).
        $chat.on('click', '.sellai-quick-reply', function () {
            if (loading) return;
            var reply = $(this).data('reply');
            if (typeof reply !== 'string' || !reply) return;
            $chat.find('.sellai-input').val(reply);
            sendMessage($chat);
        });
        $chat.on('click keydown', '.sellai-quick-btn', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter') return;
            var msg = $(this).data('message');
            if (msg) { $chat.find('.sellai-input').val(msg); sendMessage($chat); }
        });
        $chat.on('click', '.sellai-btn-cart',     function () { addToCart($chat, $(this)); });
        $chat.on('click', '.sellai-btn-add-all',  function () { addAllToCart($chat, $(this)); });
        $chat.on('click', '.sellai-btn-wishlist', function () { addToWishlist($chat, $(this)); });
        $chat.on('change', '.sellai-file-input',  function () { addFiles($chat, this.files); });
        $chat.on('click', '.sellai-file-remove',  function () { removeFile($chat, parseInt($(this).data('idx'), 10)); });
        // Variant selects inside product cards
        $chat.on('change', '.sellai-variant-select', function () { checkVariantReady($chat, $(this)); });

        // Qty stepper on cards
        $chat.on('click', '.sellai-qty-btn', function () {
            var $btn   = $(this);
            var $input = $btn.closest('.sellai-qty-wrap').find('.sellai-qty-input');
            var val    = parseInt($input.val(), 10) || 1;
            var delta  = $btn.hasClass('sellai-qty-plus') ? 1 : -1;
            $input.val(Math.max(1, val + delta));
        });
    }

    /* ═══════════════════════════════════════ OPEN / CLOSE ══ */
    function isOpen($chat) { return $chat.hasClass('is-open'); }
    function openChat($chat) {
        var id = $chat.attr('id');
        $chat.addClass('is-open');
        $('[data-sellai-target="' + id + '"]').addClass('is-open').find('.sellai-badge').hide();
        $('#sellai-overlay-' + id).addClass('is-open');
        // Block page scrolling on mobile when chat is open
        if (window.innerWidth <= 768 && !$chat.hasClass('sellai-inline')) {
            document.body.classList.add('sellai-no-scroll');
            document.documentElement.classList.add('sellai-no-scroll');
        }
        scrollBottom($chat);
        setTimeout(function () { $chat.find('.sellai-input').focus(); }, 260);
    }
    function closeChat($chat) {
        var id = $chat.attr('id');
        $chat.removeClass('is-open');
        $('[data-sellai-target="' + id + '"]').removeClass('is-open');
        $('#sellai-overlay-' + id).removeClass('is-open');
        // Restore page scrolling
        document.body.classList.remove('sellai-no-scroll');
        document.documentElement.classList.remove('sellai-no-scroll');
    }

    /* ════════════════════════════════════ QTY DETECTION ══ */
    /**
     * Parse quantity from user text — multi-language patterns.
     * Returns integer or null.
     */
    function parseQtyFromText(text) {
        var lower = text.toLowerCase();
        var m;
        // "20 szt" / "20 sztuk" / "20 pcs" / "20 pieces" / "20 ks" / "20 stk" / "20 st"
        m = lower.match(/(\d+)\s*(?:szt(?:uk(?:i|ę)?)?|piece?s?|pcs?|ks\.?|stk\.?)\b/);
        if (m) return parseInt(m[1], 10);
        // "potrzebuje 20" / "need 20" / "chce 20" / "want 20" / "order 20" / "zamów 20" / "kup 20"
        m = lower.match(/(?:potrzebu(?:je|ję)|need|chc(?:e|ę)|want|order|zam(?:ów|ow)|buy|kup|please\s+\w+)\s+(\d+)/);
        if (m) return parseInt(m[1], 10);
        // "20 x produkt" / "x20"
        m = lower.match(/(?:^|[\s,])(\d+)\s*x\b/);
        if (m) return parseInt(m[1], 10);
        m = lower.match(/\bx\s*(\d+)\b/);
        if (m) return parseInt(m[1], 10);
        // "ilosc: 20" / "qty: 20" / "quantity: 20" / "ilość: 20"
        m = lower.match(/(?:ilo[sś][cć][:\s]+|qty[:\s]+|quantity[:\s]+|menge[:\s]+|anzahl[:\s]+)(\d+)/);
        if (m) return parseInt(m[1], 10);
        return null;
    }

    /* ══════════════════════════════════════════ SEND MESSAGE ══ */
    function sendMessage($chat) {
        if (loading) return;
        var text  = String($chat.find('.sellai-input').val() || '').trim();
        var files = getStaged($chat);
        if (!text && !files.length) return;

        // Detect qty from message and store in session
        if (text) {
            var detectedQty = parseQtyFromText(text);
            if (detectedQty) {
                sessionQty[$chat.attr('id')] = detectedQty;
            }
        }

        trackEvent('chat_started');
        leaveFpStart($chat);
        removeQuickReplies($chat);
        $chat.find('.sellai-input').val('').css('height', '');
        // A class, not .hide(): the stylesheet sets display:flex !important on the strip.
        $chat.find('.sellai-quick-actions').addClass('sellai-qa-used');
        if (text)         appendUserMsg($chat, text);
        if (files.length) appendFileThumbs($chat, files);

        setLoading($chat, true);

        // after_n_messages lead capture trigger
        var chatId = $chat.attr('id');
        if (SellAI.lead_capture_enabled && SellAI.lead_capture_trigger === 'after_n_messages' && !leadFormShown[chatId]) {
            leadMsgCount[chatId] = (leadMsgCount[chatId] || 0) + 1;
            if (leadMsgCount[chatId] >= (SellAI.lead_capture_delay || 3)) {
                leadFormShown[chatId] = true;
                // Show lead form after the bot responds (small delay so bot message renders first)
                setTimeout(function () { showLeadForm($chat); }, 1500);
            }
        }

        if (files.length) {
            sendClassic($chat, text, files);
        } else {
            sendStreaming($chat, text);
        }
        clearStaged($chat);
    }

    /* ── Strip AI directives from text ── */
    function stripDirectives(text) {
        text = text.replace(/PRODUCT:\[ID:\d+\][^\n]*/gi, '');
        text = text.replace(/ADD[_\s]?TO[_\s]?CART[:\s]\{?\d+\}?(?:[:\s]QTY[:\s]\{?\d+\})?[^\n]*/gi, '');
        text = text.replace(/ADD[_\s]?TO[_\s]?WISHLIST[:\s]\{?\d+\}?[^\n]*/gi, '');
        text = text.replace(/SET_QTY[:\s]\{?\d+\}?[^\n]*/gi, '');
        text = text.replace(/LEAD_CAPTURE[^\n]*/gi, '');
        text = text.replace(/PRICE_FILTER:[^\n]*/gi, '');
        text = text.replace(/SORT:[^\n]*/gi, '');
        text = text.replace(/INTENT:[^\n]*/gi, '');
        text = text.replace(/\bSTAGE:\s*(?:browsing|comparing|deciding|ready)\b[^\n]*/gi, '');
        text = text.replace(/\bSTAGE:[^\n]*/g, '');
        text = text.replace(/\bQUICK_REPLIES:[^\n]*/g, '');
        text = text.replace(/\bFOLLOW_UPS:[^\n]*/g, '');
        // Remove bare [ID:xxx] references GPT may write inline
        text = text.replace(/\[ID:\d+\]/gi, '');
        text = text.replace(/\n{3,}/g, '\n\n');
        return text.trim();
    }

    /*
     * While streaming, a directive can arrive split over several chunks
     * ("STA" + "GE:ready"). Hide a trailing word that is the start of a
     * directive (or a directive still missing its end) until the next chunk
     * shows what it is, so tags never flash on screen.
     */
    var DIRECTIVE_HEADS = ['PRODUCT:[ID:', 'ADD_TO_CART', 'ADD_TO_WISHLIST', 'SET_QTY', 'LEAD_CAPTURE',
        'PRICE_FILTER:', 'SORT:', 'INTENT:', 'STAGE:', 'QUICK_REPLIES:', 'FOLLOW_UPS:'];
    function hidePartialDirective(text) {
        var m = /(^|[^A-Za-z0-9_])([A-Z][A-Z0-9_:\[\]]*)$/.exec(text);
        if (!m) return text;
        var tail = m[2];
        for (var i = 0; i < DIRECTIVE_HEADS.length; i++) {
            var head = DIRECTIVE_HEADS[i];
            if (head.indexOf(tail) === 0 || tail.indexOf(head) === 0) {
                return text.slice(0, text.length - tail.length).replace(/\s+$/, '');
            }
        }
        return text;
    }

    /* ── Quick replies (chips the visitor can tap to answer a question) ── */
    var QUICK_REPLIES_MAX = 5, QUICK_REPLY_MAX_LENGTH = 60;
    function removeQuickReplies($chat) {
        $chat.find('.sellai-quick-replies').remove();
    }
    /** Render up to 5 plain-text options as buttons under $msgWrap (text only, never HTML). */
    function renderQuickReplies($chat, $msgWrap, options, followUps) {
        removeQuickReplies($chat);
        if (!Array.isArray(options) || !options.length) return;
        var $group = $('<div class="sellai-quick-replies" role="group"></div>').attr('aria-label', i18n(followUps ? 'follow_ups_label' : 'quick_replies_label'));
        if (followUps) $group.addClass('is-follow-ups');
        options.forEach(function (o) {
            if (typeof o !== 'string' || $group.children().length >= QUICK_REPLIES_MAX) return;
            var t = String(o == null ? '' : o).trim();
            if (!t || t.length > QUICK_REPLY_MAX_LENGTH) return;
            $('<button type="button" class="sellai-quick-reply"></button>').text(t).data('reply', t).appendTo($group);
        });
        if (!$group.children().length) return;
        $msgWrap.append($group);
        scrollBottom($chat);
    }

    /* ── Handle AI directives from final response data ── */
    function processAiDirectives($chat, data) {
        var id = $chat.attr('id');
        // SET_QTY — update stepper defaults for this session
        if (data.set_qty && parseInt(data.set_qty, 10) > 0) {
            sessionQty[id] = parseInt(data.set_qty, 10);
            // Update all visible steppers in this chat that haven't been interacted with
            $chat.find('.sellai-qty-input').each(function() {
                if (!$(this).data('user-set')) {
                    $(this).val(sessionQty[id]);
                }
            });
        }
        // ADD_TO_WISHLIST — trigger wishlist on matching buttons (if visible cards)
        if (data.wishlist_ids && data.wishlist_ids.length) {
            data.wishlist_ids.forEach(function(pid) {
                var $btn = $chat.find('.sellai-btn-wishlist[data-product-id="' + pid + '"]').first();
                if ($btn.length && !$btn.hasClass('added')) {
                    addToWishlist($chat, $btn);
                }
            });
        }
    }

    /* ── Streaming send ── */
    function sendStreaming($chat, text) {
        var $msgWrap = $('<div class="sellai-msg sellai-msg-bot sellai-msg-streaming"></div>');
        var $bubble  = $('<div class="sellai-bubble"></div>').appendTo($msgWrap);
        var $time    = $('<div class="sellai-msg-time">' + hhmm() + '</div>');

        var $dots = $('<div class="sellai-streaming-dots">' +
            '<span class="sellai-tdot"></span>' +
            '<span class="sellai-tdot"></span>' +
            '<span class="sellai-tdot"></span>' +
            '</div>').appendTo($bubble);
        var stopThinking = thinkingText($dots, text);
        $chat.find('.sellai-messages').append($msgWrap);
        scrollBottom($chat);

        var accumulated = '';
        var dotsRemoved = false;
        var finished    = false;
        var stopped     = false;
        var controller  = window.AbortController ? new AbortController() : null;
        if (controller) {
            stopCurrent = function () { stopped = true; controller.abort(); };
            setLoading($chat, true, true);
        }

        var params = new URLSearchParams({
            action:     'sellai_chat_stream',
            nonce:      SellAI.nonce,
            message:    text,
            product_id: SellAI.product_id || 0,
            page_url:   window.location.href
        });
        if (abToken) params.append('sellai_ab', abToken);

        fetch(SellAI.ajaxurl, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    params.toString(),
            signal:  controller ? controller.signal : undefined
        }).then(function(response) {
            var reader  = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer  = '';

            function pump() {
                return reader.read().then(function(result) {
                    if (result.done) {
                        stopThinking();
                        stopCurrent = null;
                        // The server closed without an answer (PHP error, timeout):
                        // never leave the typing dots on screen.
                        if (!accumulated && !finished) {
                            $msgWrap.remove();
                            appendErrMsg($chat, i18n('error_generic'));
                        }
                        setLoading($chat, false);
                        $chat.find('.sellai-input').focus();
                        return;
                    }
                    buffer += decoder.decode(result.value, { stream: true });
                    var lines = buffer.split('\n');
                    buffer = lines.pop();

                    lines.forEach(function(line) {
                        line = line.trim();
                        if (!line || line === 'data: [DONE]') return;
                        if (line.indexOf('data: ') === 0) {
                            try {
                                var obj = JSON.parse(line.slice(6));

                                if (obj.error) {
                                    finished = true;
                                    if (!accumulated) $msgWrap.remove();
                                    appendErrMsg($chat, obj.error);
                                    setLoading($chat, false);
                                    return;
                                }

                                if (obj.done) finished = true;
                                if (obj.done && obj.contact) {
                                    // 2.0: phone / e-mail typed in the chat, not sent to the AI.
                                    $msgWrap.remove();
                                    handleContact($chat, obj.contact);
                                    return;
                                }
                                if (obj.done) {
                                    // Replace bubble with fully cleaned text
                                    var cleanText = stripDirectives(accumulated);
                                    $bubble.html(fmt(cleanText));
                                    $msgWrap.append($time);

                                    var chatQty = sessionQty[$chat.attr('id')] || 1;
                                    if (obj.product_cards && obj.product_cards.length) {
                                        var cardsHtml = obj.is_comparison
                                            ? buildCompareHtml(obj.product_cards)
                                            : buildCardsHtml(obj.product_cards, chatQty, obj.total_found);
                                        $msgWrap.append(cardsHtml);
                                        initCarousels($msgWrap);
                                        updateStickyCartBar($chat, obj.product_cards);
                                    }
                                    if (obj.lead_capture && SellAI.lead_capture_enabled) showLeadForm($chat);
                                    processAiDirectives($chat, obj);
                                    if (obj.quick_replies) {
                                        renderQuickReplies($chat, $msgWrap, obj.quick_replies);
                                    } else if (obj.follow_ups) {
                                        renderQuickReplies($chat, $msgWrap, obj.follow_ups, true);
                                    }
                                    if (obj.form) renderOrderForm($chat, $msgWrap, obj.form);
                                    if (obj.log_id) addFeedback($msgWrap, obj.log_id);
                                    scrollBottom($chat);
                                    return;
                                }

                                if (obj.text !== undefined) {
                                    if (!dotsRemoved) { stopThinking(); $dots.remove(); dotsRemoved = true; }
                                    accumulated += obj.text;
                                    // Show cleaned text while streaming (no partial tags)
                                    $bubble.html(fmt(hidePartialDirective(stripDirectives(accumulated))));
                                    scrollBottom($chat);
                                }
                            } catch(e) { /* ignore parse errors */ }
                        }
                    });
                    return pump();
                });
            }
            return pump();
        }).catch(function() {
            stopThinking();
            stopCurrent = null;
            if (stopped) {
                // Stopped by the visitor: keep what was written so far.
                if (accumulated) {
                    $bubble.html(fmt(stripDirectives(accumulated)));
                    $msgWrap.removeClass('sellai-msg-streaming').append($('<div class="sellai-msg-stopped"></div>').text(i18n('answer_stopped')));
                } else {
                    $msgWrap.remove();
                }
            } else {
                appendErrMsg($chat, i18n('error_connection'));
            }
            setLoading($chat, false);
            $chat.find('.sellai-input').focus();
        });
    }

    /**
     * What the assistant is doing while the visitor waits (2.1): "Thinking…",
     * then "Searching the shop…" or "Checking your order…", then "Writing the
     * answer…". Returns a function that stops the timers.
     */
    function thinkingText($dots, message) {
        var $t = $('<span class="sellai-thinking"></span>').text(i18n('thinking')).appendTo($dots);
        var order = /\b(zam[oó]wieni|order|bestell|commande|pedido|ordine|objedn[aá]vk|best[aä]llning)\w*/i.test(String(message || '')) || /#\d{3,}/.test(String(message || ''));
        var steps = [
            [1400, order ? 'thinking_order' : 'thinking_search'],
            [5200, 'thinking_writing']
        ];
        var timers = steps.map(function (st) {
            return setTimeout(function () { $t.text(i18n(st[1])); }, st[0]);
        });
        return function () { timers.forEach(clearTimeout); };
    }

    /* ── Order lookup form under an answer (2.1) ──
     * Shown when an add-on (Sell.AI Pro order status) asks for the order
     * number and / or e-mail address. Sends them as an ordinary message
     * ("1234 anna@example.com"), the format the add-on reads; typing them in
     * the chat keeps working. */
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    function renderOrderForm($chat, $msgWrap, form) {
        if (!form || form.type !== 'order_lookup' || !Array.isArray(form.fields) || !form.fields.length) return;
        $chat.find('.sellai-order-form:not(.is-sent)').remove(); // only the latest form
        var uid = $chat.attr('id') + '-of-' + Date.now();
        var $f = $('<form class="sellai-order-form" novalidate></form>').data('number', form.number || '');
        if (form.number && form.fields.indexOf('number') === -1) {
            $('<div class="sellai-order-form-for"></div>').text(i18n('order_form_for').replace('%s', form.number)).appendTo($f);
        }
        if (form.fields.indexOf('number') !== -1) {
            $('<label class="sellai-order-form-label"></label>').attr('for', uid + '-n').text(i18n('order_form_number')).appendTo($f);
            $('<input type="text" class="sellai-order-form-input" name="number" maxlength="40" autocomplete="off" inputmode="text" placeholder="1234">').attr('id', uid + '-n').appendTo($f);
        }
        if (form.fields.indexOf('email') !== -1) {
            $('<label class="sellai-order-form-label"></label>').attr('for', uid + '-e').text(i18n('order_form_email')).appendTo($f);
            $('<input type="email" class="sellai-order-form-input" name="email" maxlength="190" autocomplete="email" inputmode="email" placeholder="anna@example.com">').attr('id', uid + '-e').appendTo($f);
        }
        $('<div class="sellai-order-form-error" role="alert"></div>').appendTo($f);
        $('<button type="submit" class="sellai-order-form-btn"></button>').text(i18n('order_form_submit')).appendTo($f);
        var $meta = $msgWrap.children('.sellai-msg-meta, .sellai-msg-time').last();
        if ($meta.length) { $f.insertBefore($meta); } else { $msgWrap.append($f); }
        scrollBottom($chat);
        if (!window.matchMedia || !window.matchMedia('(hover: none)').matches) {
            setTimeout(function () { $f.find('input').first().trigger('focus'); }, 60);
        }
    }
    function submitOrderForm($chat, $f) {
        if (loading || $f.hasClass('is-sent')) return;
        var $n = $f.find('input[name="number"]'), $e = $f.find('input[name="email"]');
        var number = $n.length ? String($n.val() || '').trim() : '';
        var email  = $e.length ? String($e.val() || '').trim() : '';
        var $err   = $f.find('.sellai-order-form-error').text('');
        $f.find('input').removeAttr('aria-invalid');
        if ($n.length && !number) { $err.text(i18n('order_form_no_number')); $n.attr('aria-invalid', 'true').trigger('focus'); return; }
        if ($e.length && !EMAIL_RE.test(email)) { $err.text(i18n('order_form_bad_email')); $e.attr('aria-invalid', 'true').trigger('focus'); return; }
        $f.addClass('is-sent').find('input, button').prop('disabled', true);
        $chat.find('.sellai-input').val([number, email].filter(Boolean).join(' '));
        sendMessage($chat);
    }

    /* ── Answer feedback: thumbs up / down (2.1) ── */
    function addFeedback($msgWrap, logId) {
        if (!SellAI.feedback_enabled || !logId || $msgWrap.find('.sellai-fb').length) return;
        var up   = '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M1 8.25a1.25 1.25 0 1 1 2.5 0v7.5a1.25 1.25 0 1 1-2.5 0v-7.5ZM11 3V1.7c0-.268.14-.526.395-.607A2 2 0 0 1 14 3c0 .995-.182 1.948-.514 2.826-.204.54.166 1.174.744 1.174h2.52c1.243 0 2.261 1.01 2.146 2.247a23.864 23.864 0 0 1-1.341 5.974C17.153 16.323 16.072 17 14.9 17h-3.192a3 3 0 0 1-1.341-.317l-2.734-1.366A3 3 0 0 0 6.292 15H5V8h.963c.685 0 1.258-.483 1.612-1.068a4.011 4.011 0 0 1 2.166-1.73c.432-.143.853-.386 1.011-.814.16-.432.248-.9.248-1.388Z"/></svg>';
        var down = '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M18.905 12.75a1.25 1.25 0 1 1-2.5 0v-7.5a1.25 1.25 0 0 1 2.5 0v7.5ZM8.905 17v1.3c0 .268-.14.526-.395.607A2 2 0 0 1 5.905 17c0-.995.182-1.948.514-2.826.204-.54-.166-1.174-.744-1.174h-2.52c-1.243 0-2.261-1.01-2.146-2.247.193-2.08.651-4.082 1.341-5.974C2.752 3.678 3.833 3 5.005 3h3.192a3 3 0 0 1 1.341.317l2.734 1.366A3 3 0 0 0 13.613 5h1.292v7h-.963c-.685 0-1.258.483-1.612 1.068a4.011 4.011 0 0 1-2.166 1.73c-.432.143-.853.386-1.011.814-.16.432-.248.9-.248 1.388Z"/></svg>';
        var $fb = $('<div class="sellai-fb" role="group"></div>').attr('aria-label', i18n('feedback_label')).data('log', logId);
        $('<button type="button" class="sellai-fb-btn sellai-fb-up" data-rating="1"></button>').attr({ title: i18n('feedback_up'), 'aria-label': i18n('feedback_up') }).html(up).appendTo($fb);
        $('<button type="button" class="sellai-fb-btn sellai-fb-down" data-rating="-1"></button>').attr({ title: i18n('feedback_down'), 'aria-label': i18n('feedback_down') }).html(down).appendTo($fb);
        // Time and thumbs in one row at the end of the answer (after cards and suggestions).
        var $meta = $('<div class="sellai-msg-meta"></div>');
        $meta.append($msgWrap.children('.sellai-msg-time').detach(), $fb);
        $msgWrap.append($meta);
    }
    function sendFeedback($chat, $btn) {
        var $fb = $btn.closest('.sellai-fb');
        if ($fb.hasClass('is-done')) return;
        var rating = parseInt($btn.data('rating'), 10) === 1 ? 1 : -1;
        $fb.addClass('is-done').find('.sellai-fb-btn').prop('disabled', true).attr('aria-pressed', 'false');
        $btn.addClass('is-selected').attr('aria-pressed', 'true');
        $.post(SellAI.ajaxurl, { action: 'sellai_feedback', nonce: SellAI.nonce, log_id: $fb.data('log'), rating: rating });
        var $msg = $fb.closest('.sellai-msg');
        if (rating === -1) {
            var $form = $('<form class="sellai-fb-form"></form>').data('log', $fb.data('log'));
            $('<label class="sellai-fb-q"></label>').text(i18n('feedback_ask')).appendTo($form);
            $('<input type="text" class="sellai-fb-input" maxlength="300">').attr('aria-label', i18n('feedback_ask')).appendTo($form);
            $('<button type="submit" class="sellai-fb-send"></button>').text(i18n('feedback_send')).appendTo($form);
            $msg.append($form);
            setTimeout(function () { $form.find('input').trigger('focus'); }, 50);
        } else {
            $msg.append($('<div class="sellai-fb-thanks"></div>').text(i18n('feedback_thanks')));
        }
        scrollBottom($chat);
    }
    function sendFeedbackComment($form) {
        var comment = String($form.find('input').val() || '').trim();
        if (comment) {
            $.post(SellAI.ajaxurl, { action: 'sellai_feedback', nonce: SellAI.nonce, log_id: $form.data('log'), rating: -1, comment: comment });
        }
        $form.replaceWith($('<div class="sellai-fb-thanks"></div>').text(i18n('feedback_thanks')));
    }

    /* ── Classic AJAX send (for file attachments) ── */
    function sendClassic($chat, text, files) {
        var $typing = showTyping($chat);
        var fd = new FormData();
        fd.append('action',     'sellai_chat');
        fd.append('nonce',      SellAI.nonce);
        fd.append('message',    text);
        fd.append('product_id', SellAI.product_id || 0);
        fd.append('page_url',   window.location.href);
        if (abToken) fd.append('sellai_ab', abToken);
        files.forEach(function (f) { fd.append('sellai_files[]', f, f.name); });

        $.ajax({
            url: SellAI.ajaxurl, method: 'POST',
            data: fd, processData: false, contentType: false,
            success: function (res) {
                $typing.remove();
                if (res.success && res.data && res.data.contact) {
                    handleContact($chat, res.data.contact);
                } else if (res.success) {
                    // set_qty before building cards
                    if (res.data.set_qty) sessionQty[$chat.attr('id')] = parseInt(res.data.set_qty, 10) || sessionQty[$chat.attr('id')];
                    var chatQty = sessionQty[$chat.attr('id')] || 1;
                    var $botMsg = appendBotMsg($chat, res.data.message, res.data.product_cards, chatQty, res.data.is_comparison, res.data.total_found);
                    if (res.data.lead_capture && SellAI.lead_capture_enabled) showLeadForm($chat);
                    processAiDirectives($chat, res.data);
                    if (res.data.quick_replies) {
                        renderQuickReplies($chat, $botMsg, res.data.quick_replies);
                    } else if (res.data.follow_ups) {
                        renderQuickReplies($chat, $botMsg, res.data.follow_ups, true);
                    }
                    if (res.data.form) renderOrderForm($chat, $botMsg, res.data.form);
                    if (res.data.log_id) addFeedback($botMsg, res.data.log_id);
                } else {
                    appendErrMsg($chat, res.data.message || i18n('error_generic'));
                    // If rate limited — disable input so user knows they need to start fresh
                    if (res.data && res.data.rate_limited) {
                        $chat.find('.sellai-input').prop('disabled', true).attr('placeholder', res.data.message);
                        $chat.find('.sellai-send').prop('disabled', true);
                    }
                }
            },
            error: function () { $typing.remove(); appendErrMsg($chat, i18n('error_connection')); },
            complete: function () { setLoading($chat, false); $chat.find('.sellai-input').focus(); }
        });
    }

    /* ═════════════════════════════════════════════ MESSAGES ══ */
    function appendUserMsg($chat, text) {
        $chat.find('.sellai-messages').append(
            '<div class="sellai-msg sellai-msg-user">' +
            '<div class="sellai-bubble">' + esc(text) + '</div>' +
            '<div class="sellai-msg-time">' + hhmm() + '</div></div>'
        );
        scrollBottom($chat);
    }

    function appendBotMsg($chat, text, cards, qty, isComparison, totalFound) {
        var $wrap = $('<div class="sellai-msg sellai-msg-bot"></div>');
        $wrap.append('<div class="sellai-bubble">' + fmt(text) + '</div>');
        if (cards && cards.length) {
            $wrap.append( isComparison ? buildCompareHtml(cards) : buildCardsHtml(cards, qty || 1, totalFound) );
            updateStickyCartBar($chat, cards);
            updateFpProductPanel($chat, cards);
        }
        $wrap.append('<div class="sellai-msg-time">' + hhmm() + '</div>');
        $chat.find('.sellai-messages').append($wrap);
        initCarousels($wrap);
        // Auto-check variant selects that may be pre-selected (e.g. single-option products, no change event fires)
        $wrap.find('.sellai-pcard').each(function() {
            var $firstSelect = $(this).find('.sellai-variant-select').first();
            if ($firstSelect.length) { checkVariantReady($chat, $firstSelect); }
        });
        scrollBottom($chat);
        return $wrap;
    }

    /* ─── Fullpage sidebar product panel ─── */
    function updateFpProductPanel($chat, cards) {
        var $panel = $chat.find('.sellai-fp-products');
        if (!$panel.length || !cards || !cards.length) return;

        cards.forEach(function(p) {
            // Skip duplicates by product id
            if ($panel.find('[data-product-id="' + p.id + '"]').length) return;

            var img = p.image
                ? '<img class="sellai-fp-product-img" src="' + esc(p.image) + '" alt="">'
                : '<div class="sellai-fp-product-img"></div>';

            var addBtn = p.add_to_cart_url
                ? '<button class="sellai-fp-product-add" data-product-id="' + p.id + '" title="' + esc(i18n('btn_add_cart')) + '">+</button>'
                : '';

            var item = $('<div class="sellai-fp-product-item" data-product-id="' + p.id + '">'
                + img
                + '<div class="sellai-fp-product-info">'
                + '<a class="sellai-fp-product-name" href="' + esc(p.url) + '" target="_blank">' + escName(p.name) + '</a>'
                + '<div class="sellai-fp-product-price">' + p.price + '</div>'
                + '</div>'
                + addBtn
                + '</div>');

            $panel.append(item);
        });
    }

    // Add to cart from sidebar panel
    $(document).on('click', '.sellai-fp-product-add', function() {
        var $btn = $(this);
        var pid  = $btn.data('product-id');
        if ($btn.hasClass('added') || $btn.prop('disabled')) return;
        $btn.prop('disabled', true).text('…');
        $.post(SellAI.ajaxurl, {
            action:     'sellai_add_to_cart',
            nonce:      SellAI.nonce,
            product_id: pid,
            qty:        1
        }, function(r) {
            if (r.success) {
                $btn.addClass('added').text('✓');
                trackEvent('add_to_cart', pid);
            } else {
                $btn.prop('disabled', false).text('+');
            }
        }).fail(function() { $btn.prop('disabled', false).text('+'); });
    });


    function buildCompareHtml(cards) {
        if (!cards || !cards.length) return '';
        var html = '<div class="sellai-compare-wrap">';
        cards.forEach(function(p) {
            html += '<div class="sellai-compare-col" data-product-id="' + p.id + '">';
            html += '<a href="' + esc(p.url) + '" target="_blank" class="sellai-pcard-img-wrap">' +
                '<img src="' + esc(p.image) + '" alt="' + escName(p.name) + '" loading="lazy"/></a>';
            html += '<div class="sellai-compare-body">';
            html += '<a href="' + esc(p.url) + '" target="_blank" class="sellai-pcard-name">' + escName(p.name) + '</a>';
            html += '<div class="sellai-pcard-price">' + p.price + '</div>';
            if (p.sku) html += '<div class="sellai-pcard-sku">SKU: ' + esc(p.sku) + '</div>';
            var stockLabel = p.stock_label || (p.in_stock ? i18n('in_stock') : i18n('unavailable'));
            html += '<div class="' + (p.in_stock ? 'sellai-stock-ok' : 'sellai-stock-none') + '">' + esc(stockLabel) + '</div>';
            if (p.delivery) html += '<div class="sellai-pcard-delivery">' + esc(p.delivery) + '</div>';
            if (p.reason) html += '<div class="sellai-compare-reason">' + esc(p.reason) + '</div>';
            if (p.in_stock) {
                html += '<div class="sellai-compare-actions">';
                html += '<div class="sellai-qty-wrap">' +
                    '<button class="sellai-qty-btn sellai-qty-minus" type="button">&#8722;</button>' +
                    '<input class="sellai-qty-input" type="number" value="' + (p.qty || 1) + '" min="1" max="9999">' +
                    '<button class="sellai-qty-btn sellai-qty-plus" type="button">&#43;</button>' +
                    '</div>';
                html += '<button class="sellai-btn-cart" type="button" data-product-id="' + p.id + '">' + esc(i18n('btn_add_cart')) + '</button>';
                html += '</div>';
            } else {
                html += '<a href="' + esc(p.url) + '" class="sellai-btn-view" target="_blank">' + esc(i18n('btn_view')) + '</a>';
            }
            html += '</div></div>';
        });
        html += '</div>';
        return html;
    }

    function appendErrMsg($chat, text) {
        $chat.find('.sellai-messages').append(
            '<div class="sellai-msg sellai-msg-bot sellai-msg-error">' +
            '<div class="sellai-bubble">&#9888; ' + esc(text) + '</div></div>'
        );
        scrollBottom($chat);
    }

    /* ── Product cards HTML builder ── */
    function buildCardsHtml(cards, defaultQty, totalFound) {
        if (!cards || !cards.length) return '';
        var fallbackQty = parseInt(defaultQty, 10) || 1;
        var shown = cards.length;
        var total = parseInt(totalFound, 10) || shown;

        // 2.1: two or more products scroll sideways (carousel) unless the shop chose a list.
        var carousel = SellAI.cards_layout !== 'list' && shown > 1;
        var html = '<div class="sellai-cards-list' + (carousel ? ' sellai-cards-carousel' : '') + '">';

        // Results counter header
        html += '<div class="sellai-cards-header">' +
            '<span class="sellai-cards-label">' + esc(i18n('results_label') || 'Results') + '</span>' +
            '<span class="sellai-cards-counter">' + shown + '/' + total + '</span>' +
            '</div>';
        if (carousel) html += '<div class="sellai-carousel"><div class="sellai-carousel-track" tabindex="0" role="list">';

        cards.forEach(function (p) {
            // Per-product qty: card.qty takes priority, then session default
            var cardQty = (p.qty && parseInt(p.qty, 10) > 0) ? parseInt(p.qty, 10) : fallbackQty;
            html += '<div class="sellai-pcard" data-product-id="' + p.id + '"' + (carousel ? ' role="listitem"' : '') + '>';

            // Image (+ quick "add to cart" on the photo of a simple product in the carousel)
            var quickAdd = carousel && p.in_stock && !(p.type === 'variable' && p.variants && p.variants.length) && SellAI.cart_enabled !== false;
            html += '<div class="sellai-pcard-media">' +
                '<a href="' + esc(p.url) + '" target="_blank" class="sellai-pcard-img-wrap">' +
                '<img src="' + esc(p.image) + '" alt="' + escName(p.name) + '" loading="lazy"/>' +
                '</a>';
            if (quickAdd) {
                html += '<button type="button" class="sellai-quick-add" aria-label="' + esc(i18n('btn_add_cart')) + ': ' + escName(p.name) + '">' +
                    '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M6 5v1H4.667a1.75 1.75 0 0 0-1.743 1.598l-.826 9.5A1.75 1.75 0 0 0 3.84 19H16.16a1.75 1.75 0 0 0 1.743-1.902l-.826-9.5A1.75 1.75 0 0 0 15.333 6H14V5a4 4 0 0 0-8 0Zm4-2.5A2.5 2.5 0 0 0 7.5 5v1h5V5A2.5 2.5 0 0 0 10 2.5ZM7.5 10a2.5 2.5 0 0 0 5 0V8.75a.75.75 0 0 1 1.5 0V10a4 4 0 0 1-8 0V8.75a.75.75 0 0 1 1.5 0V10Z"/></svg>' +
                    '<svg class="sellai-quick-add-ok" viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z"/></svg>' +
                    '</button>';
            }
            html += '</div>';

            html += '<div class="sellai-pcard-body">';
            html += '<a href="' + esc(p.url) + '" target="_blank" class="sellai-pcard-name">' + escName(p.name) + '</a>';
            html += '<div class="sellai-pcard-price">' + p.price + '</div>';

            var stockLabel = p.stock_label || (p.in_stock ? i18n('in_stock') : i18n('unavailable'));
            html += '<div class="' + (p.in_stock ? 'sellai-stock-ok' : 'sellai-stock-none') + '">' + escName(stockLabel) + '</div>';
            if (p.delivery) html += '<div class="sellai-pcard-delivery">' + esc(p.delivery) + '</div>';

            if (p.reason) {
                html += '<div class="sellai-pcard-reason">' + escName(p.reason) + '</div>';
            }
            if (p.short_desc) {
                html += '<div class="sellai-pcard-desc">' + escName(p.short_desc) + '</div>';
            }
            if (p.sku) {
                html += '<div class="sellai-pcard-sku">SKU: ' + esc(p.sku) + '</div>';
            }

            // Variant selectors for variable products
            if (p.variants && p.variants.length) {
                p.variants.forEach(function(v) {
                    html += '<div class="sellai-variant-row">';
                    html += '<label class="sellai-variant-label">' + esc(v.name) + ':</label>';
                    html += '<select class="sellai-variant-select" data-attr="' + esc(v.attr_key) + '" data-product-id="' + p.id + '">';
                    html += '<option value="">-- ' + esc(v.name) + ' --</option>';
                    v.options.forEach(function(opt) {
                        html += '<option value="' + esc(opt) + '">' + esc(opt) + '</option>';
                    });
                    html += '</select></div>';
                });
            }

            html += '<div class="sellai-pcard-actions">';
            if (p.in_stock) {
                // Qty stepper
                html += '<div class="sellai-qty-wrap">' +
                    '<button class="sellai-qty-btn sellai-qty-minus" type="button" aria-label="-">&#8722;</button>' +
                    '<input class="sellai-qty-input" type="number" value="' + cardQty + '" min="1" max="9999" aria-label="' + esc(i18n('qty_label')) + '">' +
                    '<button class="sellai-qty-btn sellai-qty-plus" type="button" aria-label="+">&#43;</button>' +
                    '</div>';
                // For variable products, button links to product page (must choose variant)
                if (p.type === 'variable' && p.variants && p.variants.length) {
                    html += '<a href="' + esc(p.url) + '" class="sellai-btn-cart sellai-btn-choose-variant" target="_blank">' +
                        esc(i18n('btn_choose_variant') || 'Choose options') + '</a>';
                } else {
                    html += '<button class="sellai-btn-cart" type="button" data-product-id="' + p.id + '">' +
                        esc(i18n('btn_add_cart')) + '</button>';
                }
            } else {
                html += '<a href="' + esc(p.url) + '" class="sellai-btn-view" target="_blank">' +
                    esc(i18n('btn_view')) + '</a>';
            }
            if (SellAI.wishlist_enabled) {
                html += '<button class="sellai-btn-wishlist" type="button" data-product-id="' + p.id + '">' +
                    '<svg class="sellai-heart" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
                    '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>' +
                    '</svg>' +
                    '<span class="sellai-wishlist-label">' + esc(i18n('btn_wishlist') || 'Wishlist') + '</span>' +
                    '</button>';
            }
            html += '</div>'; // .sellai-pcard-actions
            html += '</div>'; // .sellai-pcard-body
            html += '</div>'; // .sellai-pcard
        });
        if (carousel) {
            html += '</div>' +
                '<button type="button" class="sellai-carousel-btn sellai-carousel-prev" aria-label="' + esc(i18n('carousel_prev')) + '">&lsaquo;</button>' +
                '<button type="button" class="sellai-carousel-btn sellai-carousel-next" aria-label="' + esc(i18n('carousel_next')) + '">&rsaquo;</button>' +
                '</div>';
        }

        // Estimated total for in-stock products
        var instockCards = cards.filter(function(p) { return p.in_stock && p.type !== 'variable'; });
        if (instockCards.length > 0) {
            var estTotal = 0;
            instockCards.forEach(function(p) {
                var qty = (p.qty && parseInt(p.qty, 10) > 0) ? parseInt(p.qty, 10) : fallbackQty;
                estTotal += (parseFloat(p.price_raw) || 0) * qty;
            });
            if (estTotal > 0) {
                html += '<div class="sellai-est-total">' +
                    '<span class="sellai-est-label">' + esc(i18n('est_total') || 'Est. total') + ':</span> ' +
                    '<span class="sellai-est-value">' + formatPrice(estTotal) + '</span>' +
                    '</div>';
            }
        }

        html += '</div>';
        return html;
    }

    /** Carousel arrows: hidden at the start / end of the row and when everything fits. */
    function updateCarouselArrows(track) {
        if (!track) return;
        var max  = track.scrollWidth - track.clientWidth;
        var x    = Math.abs(track.scrollLeft);
        var $c   = $(track).closest('.sellai-carousel');
        $c.toggleClass('at-start', x <= 2).toggleClass('at-end', x >= max - 2);
    }
    function initCarousels($scope) {
        $scope.find('.sellai-carousel-track').each(function () {
            var track = this;
            updateCarouselArrows(track);
            // Images change the width once loaded.
            $(track).find('img').one('load', function () { updateCarouselArrows(track); });
        });
    }
    document.addEventListener('scroll', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('sellai-carousel-track')) updateCarouselArrows(e.target);
    }, true);

    /** Format price using WooCommerce currency settings from localized data */
    function formatPrice(amount) {
        var c        = SellAI.price_format || {};
        var decimals = typeof c.decimals === 'number' ? c.decimals : 2;
        var parts    = Math.abs(amount).toFixed(decimals).split('.');
        var num      = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, c.thousand_sep !== undefined ? c.thousand_sep : ' ')
                     + (parts[1] ? (c.decimal_sep || '.') + parts[1] : '');
        var sym      = SellAI.currency_symbol || '';
        var out;
        switch (c.position) {
            case 'left':        out = sym + num; break;
            case 'left_space':  out = sym + ' ' + num; break;
            case 'right':       out = num + sym; break;
            default:            out = num + ' ' + sym; // right_space and fallback
        }
        return (amount < 0 ? '-' : '') + out;
    }

    /* ══════════════════════════════ STICKY CART BAR ══ */
    /**
     * Show/update a sticky "Add all to cart" bar above the input area.
     * Displays estimated total + add-all button, persists across messages.
     */
    function updateStickyCartBar($chat, cards) {
        if (!cards || !cards.length) return;
        var instockCards = cards.filter(function(p) { return p.in_stock && p.type !== 'variable'; });
        if (instockCards.length < 2) {
            $chat.find('.sellai-sticky-cart').remove();
            return;
        }

        var estTotal = 0;
        var allIds = [];
        instockCards.forEach(function(p) {
            var qty = (p.qty && parseInt(p.qty, 10) > 0) ? parseInt(p.qty, 10) : 1;
            estTotal += (parseFloat(p.price_raw) || 0) * qty;
            allIds.push(p.id);
        });

        // Remove old bar if exists
        $chat.find('.sellai-sticky-cart').remove();

        var barHtml = '<div class="sellai-sticky-cart">' +
            '<div class="sellai-sticky-cart-info">' +
            '<span class="sellai-sticky-cart-total">' + esc(i18n('est_total') || 'Est. total') + ': <strong>' + formatPrice(estTotal) + '</strong></span>' +
            '<span class="sellai-sticky-cart-count">' + instockCards.length + ' ' + esc(i18n('products_label') || 'products') + '</span>' +
            '</div>' +
            '<button class="sellai-btn-add-all sellai-sticky-btn" type="button" data-product-ids="' + allIds.join(',') + '">' +
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:14px;height:14px;vertical-align:middle;margin-right:4px">' +
            '<path d="M1 1.75A.75.75 0 0 1 1.75 1h1.628a1.75 1.75 0 0 1 1.734 1.51L5.18 3H17.25a.75.75 0 0 1 .727.943l-2.5 9.5A1.75 1.75 0 0 1 13.788 15H7.212a1.75 1.75 0 0 1-1.689-1.307L3.46 3.39a.25.25 0 0 0-.248-.14H1.75A.75.75 0 0 1 1 2.5V1.75ZM8 17.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0ZM14.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z"/>' +
            '</svg>' +
            esc(i18n('btn_add_all') || 'Add all to cart') +
            '</button>' +
            '</div>';

        // Insert before input area
        $chat.find('.sellai-input-area').before(barHtml);
    }

    /* ══════════════════════════════════ TYPING INDICATOR ══ */
    function showTyping($chat) {
        var $t = $('<div class="sellai-msg sellai-msg-bot sellai-msg-typing">' +
            '<div class="sellai-bubble">' +
            '<span class="sellai-tdot"></span><span class="sellai-tdot"></span><span class="sellai-tdot"></span>' +
            '</div></div>');
        var stopThinking = thinkingText($t.find('.sellai-bubble'), '');
        var remove = $t.remove;
        $t.remove = function () { stopThinking(); return remove.apply(this, arguments); };
        $chat.find('.sellai-messages').append($t);
        scrollBottom($chat);
        return $t;
    }

    /* ════════════════════════════════════════════ CLEAR ══ */
    function clearChat($chat) {
        var id = $chat.attr('id');
        sessionQty[id] = 1;
        $chat.find('.sellai-messages').empty();
        $chat.find('.sellai-sticky-cart').remove();
        // New conversation: the contact form offer starts over.
        try { window.sessionStorage.removeItem(ENQ_OFFER); window.sessionStorage.removeItem(ENQ_SENT); } catch (e) { /* ignore */ }
        updateEnqBar($chat);
        renderWelcome($chat);
        renderQuickBtns($chat);
        $.post(SellAI.ajaxurl, { action: 'sellai_clear_chat', nonce: SellAI.nonce });
    }

    /* ══════════════════════════════════ VARIANT SELECTION ══ */
    /**
     * When all variant selects on a card are chosen, swap "Choose options"
     * link for a real "+ Cart" button so the customer can add directly.
     */
    function checkVariantReady($chat, $changedSelect) {
        var $card = $changedSelect.closest('.sellai-pcard');
        if (!$card.length) return;
        var pid = $card.data('product-id');
        if (!pid) return;

        // Check if every variant select on this card has a non-empty value
        var $selects = $card.find('.sellai-variant-select');
        var allChosen = true;
        var attrs = {};
        $selects.each(function() {
            var val = $(this).val();
            if (!val) { allChosen = false; }
            attrs[$(this).data('attr')] = val;
        });

        var $actions = $card.find('.sellai-pcard-actions');
        var $chooseBtn = $actions.find('.sellai-btn-choose-variant');

        if (allChosen) {
            // Replace "Choose options" with "+ Cart" button (cart will receive attrs)
            if ($chooseBtn.length) {
                $chooseBtn.replaceWith(
                    $('<button>', {
                        'class':           'sellai-btn-cart',
                        'type':            'button',
                        'data-product-id': pid,
                        'data-attrs':      JSON.stringify(attrs),
                        text: i18n('btn_add_cart')
                    })
                );
            }
        } else {
            // Revert to "Choose options" if a selection is cleared
            var $cartBtn = $actions.find('.sellai-btn-cart[data-attrs]');
            if ($cartBtn.length) {
                $cartBtn.replaceWith(chooseVariantLink($card, i18n('btn_choose_variant')));
            }
        }
    }

    /**
     * "Choose options" link back to the product page of a card. Uses the card's
     * product URL; without one, the link does not navigate (never a new tab of
     * the current page).
     */
    function chooseVariantLink($card, label) {
        var url = $card.find('a.sellai-pcard-name').attr('href') || $card.find('a.sellai-pcard-img-wrap').attr('href') || '';
        var attrs = { 'class': 'sellai-btn-cart sellai-btn-choose-variant', text: label };
        if (url) {
            attrs.href   = url;
            attrs.target = '_blank';
            attrs.rel    = 'noopener';
        }
        return $('<a>', attrs);
    }

    /* ══════════════════════════════════════ ADD TO CART ══ */
    function addToCart($chat, $btn) {
        var pid  = $btn.data('product-id');
        var $wrap = $btn.closest('.sellai-pcard-actions');
        if (!$wrap.length) $wrap = $btn.closest('.sellai-pcard');
        var qty  = parseInt($wrap.find('.sellai-qty-input').val(), 10) || sessionQty[$chat.attr('id')] || 1;
        if (!pid) return;

        $btn.prop('disabled', true).text(i18n('btn_adding'));
        var attrsRaw = $btn.data('attrs');
        var postData = { action: 'sellai_add_to_cart', nonce: SellAI.nonce, product_id: pid, qty: qty, variation_id: parseInt($btn.data('variation-id') || 0, 10) };
        if (attrsRaw) { postData.variation_attrs = (typeof attrsRaw === 'string') ? attrsRaw : JSON.stringify(attrsRaw); }
        $.post(SellAI.ajaxurl, postData,
            function (res) {
                if (res.success) {
                    var label = qty > 1
                        ? i18n('btn_added_qty').replace('%d', qty)
                        : i18n('btn_added');
                    $btn.addClass('added').text(label);
                    $btn.closest('.sellai-pcard').find('.sellai-quick-add').addClass('added').attr('aria-label', label);
                    if (res.data && res.data.cart_count !== undefined) {
                        $('.cart-contents-count, .woocommerce-cart-count').text(res.data.cart_count);
                    }
                    $(document.body).trigger('wc_fragment_refresh');
                    trackEvent('add_to_cart', pid);
                } else {
                    $btn.prop('disabled', false).text(i18n('btn_add_cart'));
                    appendErrMsg($chat, res.data && res.data.message ? res.data.message : i18n('error_add_cart'));
                }
            }
        ).fail(function() {
            $btn.prop('disabled', false).text(i18n('btn_add_cart'));
            appendErrMsg($chat, i18n('error_add_cart'));
        });
    }

    /* ════════════════════════════════ ADD ALL TO CART ══ */
    function addAllToCart($chat, $btn) {
        var idsStr = $btn.attr('data-product-ids');
        if (!idsStr) { return; }
        var ids = String(idsStr).split(',').map(function(s) { return parseInt(s, 10); }).filter(Boolean);
        if (!ids.length) { return; }
        $btn.prop('disabled', true).text(i18n('btn_adding') || 'Adding...');

        // Collect per-product quantities from the same cards group or the whole chat
        var qtys = [];
        var $cardsList = $btn.closest('.sellai-cards-list');
        // Sticky bar is outside .sellai-cards-list — search in the entire chat
        if (!$cardsList.length) $cardsList = $chat.find('.sellai-cards-list').last();
        ids.forEach(function(pid) {
            var $cartBtn = $cardsList.find('button.sellai-btn-cart[data-product-id="' + pid + '"]');
            var $actions = $cartBtn.closest('.sellai-pcard-actions');
            var qty = parseInt($actions.find('.sellai-qty-input').val(), 10) || 1;
            qtys.push(qty);
        });

        // Single batch request with simple comma-separated values
        $.post(SellAI.ajaxurl,
            { action: 'sellai_add_all_to_cart', nonce: SellAI.nonce, product_ids: ids.join(','), qtys: qtys.join(',') },
            function (res) {
                if (res.success) {
                    var added  = res.data.added || [];
                    var failed = res.data.failed || [];
                    // Mark individual buttons as added
                    added.forEach(function(pid) {
                        trackEvent('add_to_cart', pid);
                        $chat.find('.sellai-btn-cart[data-product-id="' + pid + '"]').addClass('added').text(i18n('btn_added'));
                    });
                    if (failed.length === 0) {
                        $btn.addClass('added').html(
                            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;vertical-align:middle;margin-right:4px">' +
                            '<path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/>' +
                            '</svg>' +
                            esc(i18n('btn_all_added') || 'All added!')
                        );
                        $(document.body).trigger('wc_fragment_refresh');
                        showToast($chat, i18n('btn_all_added') || 'All products added to cart');
                    } else {
                        // Some failed — re-enable button
                        $btn.prop('disabled', false).html(
                            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;vertical-align:middle;margin-right:4px">' +
                            '<path d="M1 1.75A.75.75 0 0 1 1.75 1h1.628a1.75 1.75 0 0 1 1.734 1.51L5.18 3H17.25a.75.75 0 0 1 .727.943l-2.5 9.5A1.75 1.75 0 0 1 13.788 15H7.212a1.75 1.75 0 0 1-1.689-1.307L3.46 3.39a.25.25 0 0 0-.248-.14H1.75A.75.75 0 0 1 1 2.5V1.75ZM8 17.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0ZM14.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z"/>' +
                            '</svg>' +
                            esc(i18n('btn_add_all') || 'Add all to cart')
                        );
                        if (added.length > 0) {
                            $(document.body).trigger('wc_fragment_refresh');
                        }
                    }
                } else {
                    $btn.prop('disabled', false).html(
                        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;vertical-align:middle;margin-right:4px">' +
                        '<path d="M1 1.75A.75.75 0 0 1 1.75 1h1.628a1.75 1.75 0 0 1 1.734 1.51L5.18 3H17.25a.75.75 0 0 1 .727.943l-2.5 9.5A1.75 1.75 0 0 1 13.788 15H7.212a1.75 1.75 0 0 1-1.689-1.307L3.46 3.39a.25.25 0 0 0-.248-.14H1.75A.75.75 0 0 1 1 2.5V1.75ZM8 17.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0ZM14.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z"/>' +
                        '</svg>' +
                        esc(i18n('btn_add_all') || 'Add all to cart')
                    );
                    appendErrMsg($chat, i18n('error_add_cart'));
                }
            }
        ).fail(function() {
            $btn.prop('disabled', false).text(i18n('btn_add_all') || 'Add all to cart');
            appendErrMsg($chat, i18n('error_add_cart'));
        });
    }

    /* ══════════════════════════════════ ADD TO WISHLIST ══ */
    function addToWishlist($chat, $btn) {
        var pid = $btn.data('product-id');
        if (!pid || $btn.hasClass('loading')) return;

        $btn.addClass('loading').prop('disabled', true);

        var wp = SellAI.wishlist_plugin || { type: 'native' };
        var postData = {};

        if (wp.type === 'yith') {
            postData = { action: wp.ajax_action, nonce: wp.nonce, product_id: pid, add_to_wishlist: pid };
        } else if (wp.type === 'tinvwl') {
            postData = { action: wp.ajax_action, _wpnonce: wp.nonce, product_id: pid, wishlist_id: 0, wishlist_name: '', wishlist_token: '' };
        } else if (wp.type === 'wcboost') {
            postData = { action: wp.ajax_action, nonce: wp.nonce, product_id: pid };
        } else if (wp.type === 'wc_wishlists') {
            postData = { action: wp.ajax_action, nonce: wp.nonce, product_id: pid, quantity: 1 };
        } else if (wp.type === 'alg') {
            postData = { action: wp.ajax_action, nonce: wp.nonce, product_id: pid };
        } else if (wp.type === 'woosw') {
            postData = { action: wp.ajax_action, nonce: wp.nonce, id: pid };
        } else {
            postData = { action: 'sellai_wishlist_toggle', nonce: SellAI.nonce, product_id: pid };
        }

        $.post(SellAI.ajaxurl, postData, function(res) {
            $btn.removeClass('loading').prop('disabled', false);
            // Each plugin has its own response shape — treat any non-error as success
            var failed = (typeof res === 'object' && res !== null && res.success === false);
            if (!failed) {
                $btn.addClass('added');
                $btn.find('.sellai-wishlist-label').text(i18n('btn_wishlisted'));
                var wurl = (res && res.data && res.data.wishlist_url) ? res.data.wishlist_url : (wp.wishlist_url || '');
                showToast($chat, i18n('btn_wishlisted') + ' ♥', wurl || null);
                trackEvent('add_to_wishlist', pid);
            } else {
                appendErrMsg($chat, (res.data && res.data.message) || i18n('error_generic'));
            }
        }).fail(function() {
            $btn.removeClass('loading').prop('disabled', false);
            appendErrMsg($chat, i18n('error_connection'));
        });
    }

    /* ── Toast notification ── */
    function showToast($chat, msg, url) {
        var $t = $('<div class="sellai-toast"></div>').text(msg);
        if (url) {
            $t.append(' ').append($('<a>').attr({href: url, target: '_blank'}).text('→'));
        }
        $chat.append($t);
        setTimeout(function() { $t.addClass('sellai-toast-show'); }, 50);
        setTimeout(function() { $t.removeClass('sellai-toast-show'); setTimeout(function(){ $t.remove(); }, 400); }, 3000);
    }

    /* ══════════════════════════════════ FILE ATTACHMENTS ══ */
    function getStaged($chat) { return staged[$chat.attr('id')] || []; }
    function setStaged($chat, arr) { staged[$chat.attr('id')] = arr; }
    function clearStaged($chat) {
        setStaged($chat, []);
        $chat.find('.sellai-file-preview').empty().removeClass('active');
        $chat.find('.sellai-file-input').val('');
    }
    function addFiles($chat, newFiles) {
        var arr = getStaged($chat).slice();
        for (var i = 0; i < newFiles.length && arr.length < 3; i++) arr.push(newFiles[i]);
        setStaged($chat, arr);
        redrawStrip($chat);
        $chat.find('.sellai-file-input').val('');
    }
    function removeFile($chat, idx) {
        setStaged($chat, getStaged($chat).filter(function (_, i) { return i !== idx; }));
        redrawStrip($chat);
    }
    function redrawStrip($chat) {
        var files    = getStaged($chat);
        var $preview = $chat.find('.sellai-file-preview').empty();
        if (!files.length) { $preview.removeClass('active'); return; }
        $preview.addClass('active');
        files.forEach(function (file, idx) {
            var thumb = file.type === 'application/pdf'
                ? '<div class="sellai-chip-pdf"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 18H17V16H7V18M10 14H7V12H10V14M7 10V8H17V10H7M19 3H5C3.89 3 3 3.9 3 5V19C3 20.1 3.89 21 5 21H19C20.1 21 21 20.1 21 19V5C21 3.9 20.1 3 19 3Z"/></svg></div>'
                : '<img class="sellai-chip-thumb" src="' + URL.createObjectURL(file) + '" alt=""/>';
            $preview.append(
                '<div class="sellai-file-chip">' + thumb +
                '<span class="sellai-chip-name">' + esc(file.name) + '</span>' +
                '<button class="sellai-file-remove" data-idx="' + idx + '" type="button">&#10005;</button></div>'
            );
        });
    }
    function appendFileThumbs($chat, files) {
        var html = '';
        files.forEach(function (f) {
            html += f.type === 'application/pdf'
                ? '<div class="sellai-sent-pdf">&#128196; ' + esc(f.name) + '</div>'
                : '<img class="sellai-sent-img" src="' + URL.createObjectURL(f) + '" alt=""/>';
        });
        $chat.find('.sellai-messages').append('<div class="sellai-msg sellai-msg-user">' + html + '</div>');
        scrollBottom($chat);
    }

    /* ══════════════════════════════ CONTACT FORM (2.0, as Sell.AI Services) ══ */
    // The assistant offers the form (LEAD_CAPTURE / trigger mode): a button under
    // the answer, then a bar above the input until an enquiry is sent. The form is
    // pre-filled from the conversation. A phone number or e-mail address typed in
    // the chat is not sent to the AI: the customer gets a one-tap enquiry instead.
    var ENQ_OFFER = 'sellai_enq_offer', ENQ_SENT = 'sellai_enq_sent';
    function enqStore(key, val) {
        try {
            if (val === undefined) { return window.sessionStorage.getItem(key); }
            window.sessionStorage.setItem(key, val);
        } catch (e) { /* storage blocked: the bar just does not persist */ }
        return null;
    }
    function enqOn() { return !!SellAI.lead_capture_enabled; }

    // The server found a phone number or e-mail address in the message (it was
    // not sent to the AI): one-tap enquiry, or a thank-you when one was sent.
    function handleContact($chat, contact) {
        if (enqStore(ENQ_SENT) === '1') {
            appendBotMsg($chat, i18n('enq_sent'));
            return;
        }
        showEnqQuick($chat, contact);
    }

    function updateEnqBar($chat) {
        var hide = !enqOn() || enqStore(ENQ_OFFER) !== '1' || enqStore(ENQ_SENT) === '1'
            || $chat.find('.sellai-enq-card, .sellai-enq-cta').length > 0;
        $chat.find('.sellai-enq-bar').prop('hidden', hide);
    }

    // Kept name: called by the trigger modes and the AI's LEAD_CAPTURE flag.
    function showLeadForm($chat) {
        if (!enqOn() || enqStore(ENQ_SENT) === '1') { return; }
        enqStore(ENQ_OFFER, '1');
        $chat.find('.sellai-enq-cta').remove();
        // "The form opens by itself" (setting, as in Sell.AI Services).
        if (SellAI.enquiry_open === 'auto' && !$chat.find('.sellai-enq-form').length) {
            openEnqForm($chat, {});
            updateEnqBar($chat);
            return;
        }
        var $last = $chat.find('.sellai-msg-bot').last();
        var $cta  = $('<button type="button" class="sellai-enq-cta"></button>').text(i18n('enq_cta'));
        $cta.on('click', function () { $cta.remove(); openEnqForm($chat, {}); });
        ($last.length ? $last : $chat.find('.sellai-messages')).append($cta);
        updateEnqBar($chat);
        scrollBottom($chat);
    }

    function enqPost(action, data) {
        return $.post(SellAI.ajaxurl, $.extend({ action: action, nonce: SellAI.nonce }, data || {}));
    }

    function enqField($form, name, label, type, opts) {
        opts = opts || {};
        var id = 'sellai-enq-' + (opts.prefix || 'f') + '-' + name + '-' + Math.random().toString(36).slice(2, 7);
        var $wrap = $('<div class="sellai-enq-field"></div>');
        $('<label></label>').attr('for', id).text(label + (opts.required ? ' *' : '')).appendTo($wrap);
        var $input = type === 'textarea' ? $('<textarea rows="3"></textarea>') : $('<input>').attr('type', type);
        $input.attr({ id: id, name: name, maxlength: opts.maxLength || 190 });
        if (opts.autocomplete) { $input.attr('autocomplete', opts.autocomplete); }
        $wrap.append($input).append($('<div class="sellai-enq-error"></div>').attr('data-for', name));
        $form.append($wrap);
        return $input;
    }

    function enqConsent($form) {
        var $wrap = $('<div class="sellai-enq-field sellai-enq-consent"></div>');
        var $label = $('<label></label>');
        var $box = $('<input type="checkbox" name="consent" value="1">');
        // Server-escaped HTML with the privacy policy link.
        $label.append($box).append($('<span></span>').html(' ' + (SellAI.enquiry_consent || esc(i18n('lead_consent')))));
        $wrap.append($label).append($('<div class="sellai-enq-error" data-for="consent"></div>'));
        $form.append($wrap);
        return $box;
    }

    function enqErrors($form, data) {
        $form.find('.sellai-enq-error').text('');
        var errs = (data && data.errors) || {};
        var placed = false;
        Object.keys(errs).forEach(function (k) {
            var $e = $form.find('.sellai-enq-error[data-for="' + k + '"]');
            if ($e.length) { $e.text(errs[k]); placed = true; }
        });
        if (!placed) {
            $form.find('.sellai-enq-error[data-for="general"]').text((data && data.message) || i18n('enq_error'));
        }
    }

    function enqSent($chat, $card, message) {
        enqStore(ENQ_SENT, '1');
        $card.remove();
        var $msg = $('<div class="sellai-msg sellai-msg-bot"><div class="sellai-bubble"></div></div>');
        $msg.find('.sellai-bubble').text(message || i18n('enq_sent'));
        $chat.find('.sellai-messages').append($msg);
        updateEnqBar($chat);
        scrollBottom($chat);
    }

    function openEnqForm($chat, preset) {
        if (!enqOn()) { return; }
        preset = preset || {};
        $chat.find('.sellai-enq-quick').remove();
        var $existing = $chat.find('.sellai-enq-card').first();
        if ($existing.length) { $existing.find('input, textarea').first().trigger('focus'); return; }
        enqStore(ENQ_OFFER, '1');

        var $card = $('<div class="sellai-msg sellai-msg-bot sellai-enq-card"><div class="sellai-bubble"></div></div>');
        var $b = $card.find('.sellai-bubble');
        $('<strong class="sellai-enq-title"></strong>').text(i18n('enq_title')).appendTo($b);
        $('<p class="sellai-enq-intro"></p>').text(i18n('enq_intro')).appendTo($b);
        var $form = $('<form class="sellai-enq-form" novalidate></form>').appendTo($b);
        var $subject = enqField($form, 'subject', i18n('enq_subject'), 'text', { maxLength: 190 });
        var $details = enqField($form, 'details', i18n('enq_details'), 'textarea', { maxLength: 2000 });
        var $name    = enqField($form, 'name', i18n('enq_name'), 'text', { required: true, autocomplete: 'name' });
        var $phone   = enqField($form, 'phone', i18n('enq_phone'), 'tel', { autocomplete: 'tel', maxLength: 25 });
        var $email   = enqField($form, 'email', i18n('enq_email'), 'email', { autocomplete: 'email' });
        $name.val(preset.name || ''); $phone.val(preset.phone || ''); $email.val(preset.email || '');
        $('<div class="sellai-enq-hint"></div>').text(i18n('enq_phone_or_mail')).appendTo($form);
        var $pref = $('<fieldset class="sellai-enq-pref"></fieldset>').append($('<legend></legend>').text(i18n('enq_pref')));
        [['phone', 'enq_pref_phone'], ['email', 'enq_pref_email'], ['any', 'enq_pref_any']].forEach(function (c) {
            var $r = $('<input type="radio" name="contact_pref">').val(c[0]).prop('checked', c[0] === (preset.pref || 'any'));
            $('<label></label>').append($r).append(document.createTextNode(' ' + i18n(c[1]))).appendTo($pref);
        });
        $form.append($pref);
        $('<input type="text" name="website" class="sellai-enq-hp" tabindex="-1" autocomplete="off" aria-hidden="true">').appendTo($form);
        var $consent = enqConsent($form);
        $form.append('<div class="sellai-enq-error" data-for="general"></div>');
        var $actions = $('<div class="sellai-enq-actions"></div>').appendTo($form);
        var $submit = $('<button type="submit" class="sellai-enq-btn"></button>').text(i18n('enq_submit')).appendTo($actions);
        $('<button type="button" class="sellai-enq-link"></button>').text(i18n('enq_cancel')).appendTo($actions)
            .on('click', function () { $card.remove(); updateEnqBar($chat); });

        $chat.find('.sellai-messages').append($card);
        updateEnqBar($chat);
        scrollBottom($chat);
        if (window.innerWidth > 768) { $name.trigger('focus'); }

        // Pre-fill "About" and "Details" from the conversation (fields the customer has not typed in).
        enqPost('sellai_lead_prefill').done(function (res) {
            if (!res || !res.success || !res.data) { return; }
            if (!$subject.val() && res.data.subject) { $subject.val(res.data.subject); }
            if (!$details.val() && res.data.details) { $details.val(res.data.details); }
        });

        $form.on('submit', function (e) {
            e.preventDefault();
            $submit.prop('disabled', true).text(i18n('enq_sending'));
            enqPost('sellai_save_lead', {
                subject: $subject.val(), details: $details.val(), name: $name.val(), phone: $phone.val(),
                email: $email.val(), contact_pref: $form.find('input[name="contact_pref"]:checked').val() || 'any',
                website: $form.find('input[name="website"]').val(), consent: $consent.is(':checked') ? 1 : '',
                page_url: window.location.href
            }).done(function (res) {
                if (res && res.success) { enqSent($chat, $card, res.data && res.data.message); return; }
                enqErrors($form, res && res.data);
            }).fail(function () {
                enqErrors($form, { message: i18n('enq_error') });
            }).always(function () {
                $submit.prop('disabled', false).text(i18n('enq_submit'));
            });
        });
    }

    // One-tap enquiry after the customer typed a phone number or e-mail address.
    function showEnqQuick($chat, contact) {
        $chat.find('.sellai-enq-quick, .sellai-enq-card').remove();
        var prefill = enqPost('sellai_lead_prefill').then(function (res) {
            return (res && res.success && res.data) ? res.data : {};
        }, function () { return $.Deferred().resolve({}).promise(); });

        var $card = $('<div class="sellai-msg sellai-msg-bot sellai-enq-card sellai-enq-quick"><div class="sellai-bubble"></div></div>');
        var $b = $card.find('.sellai-bubble');
        $('<strong class="sellai-enq-title"></strong>').text(i18n('enq_quick_title')).appendTo($b);
        var parts = (i18n('enq_quick_intro') || '%s').split('%s');
        $('<p class="sellai-enq-intro"></p>').append(document.createTextNode(parts[0] || ''))
            .append($('<strong></strong>').text(contact.value))
            .append(document.createTextNode(parts.slice(1).join('%s'))).appendTo($b);
        var $form = $('<form class="sellai-enq-form" novalidate></form>').appendTo($b);
        var $name = enqField($form, 'name', i18n('enq_name'), 'text', { required: true, autocomplete: 'name', prefix: 'q' });
        var $consent = enqConsent($form);
        $('<div class="sellai-enq-hint"></div>').text(i18n('enq_quick_note')).appendTo($form);
        $form.append('<div class="sellai-enq-error" data-for="general"></div>');
        var $actions = $('<div class="sellai-enq-actions"></div>').appendTo($form);
        var $submit = $('<button type="submit" class="sellai-enq-btn"></button>').text(i18n('enq_submit')).appendTo($actions);
        var preset = function () {
            var p = { name: $name.val(), pref: contact.type };
            p[contact.type] = contact.value;
            return p;
        };
        $('<button type="button" class="sellai-enq-link"></button>').text(i18n('enq_quick_more')).appendTo($actions)
            .on('click', function () { var p = preset(); $card.remove(); openEnqForm($chat, p); });

        $chat.find('.sellai-messages').append($card);
        updateEnqBar($chat);
        scrollBottom($chat);
        if (window.innerWidth > 768) { $name.trigger('focus'); }

        $form.on('submit', function (e) {
            e.preventDefault();
            $submit.prop('disabled', true).text(i18n('enq_sending'));
            prefill.then(function (pre) {
                return enqPost('sellai_save_lead', {
                    subject: pre.subject || '', details: pre.details || '', name: $name.val(),
                    phone: contact.type === 'phone' ? contact.value : '', email: contact.type === 'email' ? contact.value : '',
                    contact_pref: contact.type, website: '', consent: $consent.is(':checked') ? 1 : '', page_url: window.location.href
                });
            }).done(function (res) {
                if (res && res.success) { enqSent($chat, $card, res.data && res.data.message); return; }
                var errs = (res && res.data && res.data.errors) || {};
                // An error with no field here (phone format …): continue in the full form.
                if (errs.phone || errs.email) { var p = preset(); $card.remove(); openEnqForm($chat, p); return; }
                enqErrors($form, res && res.data);
            }).fail(function () {
                enqErrors($form, { message: i18n('enq_error') });
            }).always(function () {
                $submit.prop('disabled', false).text(i18n('enq_submit'));
            });
        });
    }

    $(document).on('click', '.sellai-enq-bar', function () {
        openEnqForm($(this).closest('.sellai-chat'), {});
    });

    /* ════════════════════════════════ CONVERSION TRACKING ══ */
    // Clicks on recommended products (cards, comparison, full-page panel).
    $(document).on('click', '.sellai-pcard a[href], .sellai-compare-col a[href], .sellai-fp-product-item a[href]', function () {
        var pid = parseInt($(this).closest('[data-product-id]').attr('data-product-id'), 10);
        if (pid) trackEvent('product_click', pid);
    });

    var _started = false;
    function trackEvent(evt, pid) {
        if (evt === 'chat_started') { if (_started) return; _started = true; }
        var data = { action: 'sellai_track', nonce: SellAI.nonce, event: evt, product_id: pid || SellAI.product_id || 0 };
        if (abToken) data.sellai_ab = abToken;
        $.post(SellAI.ajaxurl, data);
    }

    /* ═══════════════════════════════════ A/B TEST (Pro config) ══ */
    // SellAI.ab is added by Sell.AI Pro only while an experiment runs:
    //   { id: 3, variable: 'welcome' | 'persona', expires: <unix s, 0 = no end>,
    //     days: 30, variants: { A: { weight: 50, welcome: '…' }, B: { … } } }
    // The page HTML / config is the same for every visitor (page caching):
    // the variant is picked here, at random by weight, and kept in the
    // first-party cookie sellai_ab = "<id>:<letter>" (no personal data) until
    // the experiment ends, at most `days` days. The server only learns the
    // variant from that cookie / the sellai_ab request field and validates it
    // against the running experiment.
    var AB_COOKIE = 'sellai_ab';
    var AB_SEEN   = 'sellai_ab_seen';
    var abToken   = '';

    function abVariants() {
        var ab = SellAI.ab;
        if (!ab || !ab.variants || typeof ab.variants !== 'object' || !(parseInt(ab.id, 10) > 0)) return null;
        var out = [];
        Object.keys(ab.variants).sort().forEach(function (k) {
            var w = parseFloat(ab.variants[k] && ab.variants[k].weight);
            if (/^[A-C]$/.test(k) && w > 0) out.push({ key: k, weight: w });
        });
        return out.length >= 2 ? out : null;
    }

    // Weighted pick for a random number r in [0, 1).
    function abPick(list, r) {
        var total = 0, i;
        for (i = 0; i < list.length; i++) total += list[i].weight;
        var x = r * total;
        for (i = 0; i < list.length; i++) {
            if (x < list[i].weight) return list[i].key;
            x -= list[i].weight;
        }
        return list[list.length - 1].key;
    }

    function abReadCookie() {
        var m = document.cookie.match(/(?:^|;\s*)sellai_ab=([^;]*)/);
        var v = m ? decodeURIComponent(m[1]) : '';
        return /^[1-9][0-9]{0,9}:[A-C]$/.test(v) ? v : '';
    }

    function abWriteCookie(value, ab) {
        var days   = Math.max(1, Math.min(30, parseInt(ab.days, 10) || 30));
        var maxAge = days * 86400;
        var exp    = parseInt(ab.expires, 10) || 0;
        if (exp > 0) maxAge = Math.min(maxAge, Math.max(60, exp - Math.floor(Date.now() / 1000)));
        document.cookie = AB_COOKIE + '=' + value + '; path=/; max-age=' + maxAge + '; SameSite=Lax' +
            (window.location.protocol === 'https:' ? '; Secure' : '');
    }

    // The visitor's variant letter ('' = no experiment), assigned once and sticky.
    function abAssign() {
        var list = abVariants();
        if (!list) return '';
        var id  = parseInt(SellAI.ab.id, 10);
        var cur = abReadCookie();
        if (cur) {
            var parts = cur.split(':');
            if (parseInt(parts[0], 10) === id && list.some(function (v) { return v.key === parts[1]; })) return parts[1];
        }
        var key = abPick(list, Math.random());
        abWriteCookie(id + ':' + key, SellAI.ab);
        return key;
    }

    // Local calendar day, for counting one impression per visitor per day.
    function abToday() {
        var d = new Date();
        return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
    }

    function abInit() {
        var key = abAssign();
        if (!key) return;
        abToken = parseInt(SellAI.ab.id, 10) + ':' + key;
        var v = SellAI.ab.variants[key] || {};
        if (SellAI.ab.variable === 'welcome' && typeof v.welcome === 'string' && v.welcome !== '') {
            SellAI.welcome = v.welcome;
        }
        var seen = abToken + '|' + abToday(), stored = null;
        try { stored = window.localStorage.getItem(AB_SEEN); } catch (e) { stored = null; }
        if (stored === seen) return;
        try { window.localStorage.setItem(AB_SEEN, seen); } catch (e) { /* storage blocked: the server rate-limits */ }
        $.post(SellAI.ajaxurl, { action: 'sellai_track', nonce: SellAI.nonce, event: 'ab_impression', sellai_ab: abToken });
    }

    // Hook for tests and analytics tags: the picker, the assignment and the current token.
    window.SellAIab = { pick: abPick, assign: abAssign, token: function () { return abToken; } };

    /* ═══════════════════════════════════════════ HELPERS ══ */
    function setLoading($chat, val, stoppable) {
        loading = val;
        var stop = !!(val && stoppable);
        $chat.find('.sellai-btn-send')
            .toggleClass('is-disabled', val && !stop)
            .toggleClass('is-stop', stop)
            .attr('tabindex', val && !stop ? '-1' : '0')
            .attr('aria-label', i18n(stop ? 'stop_label' : 'send_label'));
        $chat.find('.sellai-btn-attach').css({ opacity: val ? '0.38' : '', 'pointer-events': val ? 'none' : '' });
    }
    function scrollBottom($chat) {
        var el = $chat.find('.sellai-messages')[0];
        if (el) el.scrollTop = el.scrollHeight;
    }
    function hhmm() {
        var d = new Date();
        return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    function esc(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function decodeHtml(s) {
        var t = document.createElement('textarea');
        t.innerHTML = String(s);
        return t.value;
    }
    function escName(s) {
        return esc(decodeHtml(s));
    }
    /**
     * Markdown → HTML. Links are taken from the raw text in a single pass and
     * replaced by placeholders, the rest is escaped and formatted, then the
     * placeholders are swapped for the link markup — generated HTML is never
     * rescanned. Only http(s) and same-site relative ("/path") URLs become links.
     */
    /* Consecutive "- item" / "1. item" lines → <ul>/<ol> (a new list starts when the type changes). */
    function listHtml(block) {
        var html = '';
        var type = '';
        block.replace(/\n$/, '').split('\n').forEach(function (line) {
            var t = /^\d+\. /.test(line) ? 'ol' : 'ul';
            if (t !== type) {
                html += (type ? '</' + type + '>' : '') + '<' + t + ' class="sellai-' + t + '">';
                type = t;
            }
            html += '<li>' + line.replace(/^(?:[-*]|\d+\.) /, '') + '</li>';
        });
        return html + '</' + type + '>';
    }
    var LINK_RE = /\[([^\]\n]+)\]\(((?:https?:\/\/|\/(?![\/\\]))[^\s()<>"]*)\)|(https?:\/\/[^\s()<>"]+)/gi;
    function fmt(text) {
        if (!text) return '';
        var links = [];
        // Convert raw HTML <a> tags to markdown so they follow the same link rules
        var s = String(text).replace(/\u0000/g, '')
            .replace(/<a\s[^>]*href=["']([^"']+)["'][^>]*>([\s\S]*?)<\/a>/gi, '[$2]($1)');
        s = s.replace(LINK_RE, function (m, label, href, bare) {
            var url   = href || bare;
            var trail = '';
            if (bare) {
                trail = (bare.match(/[.,;:!?]+$/) || [''])[0];
                url   = bare.slice(0, bare.length - trail.length);
            }
            var external = /^https?:/i.test(url);
            links.push('<a href="' + esc(url) + '"' + (external ? ' target="_blank" rel="noopener"' : '') +
                ' class="sellai-link">' + esc(label || url) + '</a>');
            return '\u0000' + (links.length - 1) + '\u0000' + trail;
        });
        s = esc(s);
        s = s.replace(/^### (.+)$/gm, '<h4 class="sellai-h">$1</h4>');
        s = s.replace(/^## (.+)$/gm,  '<h3 class="sellai-h">$1</h3>');
        s = s.replace(/\*\*\*(.+?)\*\*\*/g, '<strong><em>$1</em></strong>');
        s = s.replace(/\*\*(.+?)\*\*/g,     '<strong>$1</strong>');
        s = s.replace(/\*(.+?)\*/g,          '<em>$1</em>');
        s = s.replace(/__(.+?)__/g,          '<strong>$1</strong>');
        s = s.replace(/_(.+?)_/g,            '<em>$1</em>');
        s = s.replace(/`([^`]+)`/g, '<code class="sellai-code">$1</code>');
        s = s.replace(/(?:^(?:[-*]|\d+\.) .+(?:\n|$))+/gm, listHtml);
        s = s.replace(/((?:^\|.+\|\n?)+)/gm, function(block) {
            var rows = block.trim().split('\n').filter(function(r) {
                return r.trim() && !r.match(/^\|[-:| ]+\|$/);
            });
            var html = '<table class="sellai-table"><tbody>';
            rows.forEach(function(row, idx) {
                var cells = row.split('|').slice(1, -1);
                var tag   = idx === 0 ? 'th' : 'td';
                html += '<tr>' + cells.map(function(c){ return '<' + tag + '>' + c.trim() + '</' + tag + '>'; }).join('') + '</tr>';
            });
            return html + '</tbody></table>';
        });
        s = s.replace(/^---$/gm, '<hr class="sellai-hr">');
        s = s.replace(/\n/g, '<br>');
        return s.replace(/\u0000(\d+)\u0000/g, function (m, i) { return links[+i]; });
    }
    function i18n(key) { return (SellAI.i18n && SellAI.i18n[key]) ? SellAI.i18n[key] : key; }

    /* ═══════════════════════ CONVERSATION HISTORY ══ */
    function loadConversationHistory($chat) {
        if (!SellAI.user_logged_in) return;
        $.post(SellAI.ajaxurl,
            { action: 'sellai_get_history', nonce: SellAI.nonce },
            function(res) {
                if (!res.success || !res.data.history || !res.data.history.length) return;
                renderHistoryPanel($chat, res.data.history);
            }
        );
    }

    function renderHistoryPanel($chat, history) {
        if (!history.length) return;
        var $msgs = $chat.find('.sellai-messages');

        var html = '<div class="sellai-history-panel">'
                 + '<div class="sellai-history-title">' + esc(i18n('history_title')) + '</div>'
                 + '<div class="sellai-history-list">';

        history.forEach(function(conv) {
            var intent_icon = {
                'ordered'   : '&#9989;',
                'wishlist'  : '&#10084;',
                'interested': '&#128204;',
                'comparing' : '&#9878;',
                'browsing'  : '&#128269;'
            }[conv.intent] || '&#128172;';

            var thumbs = '';
            if (conv.products && conv.products.length) {
                thumbs = '<div class="sellai-hist-thumbs">';
                conv.products.slice(0,3).forEach(function(p) {
                    thumbs += '<img src="' + esc(p.image) + '" alt="' + escName(p.name) + '" title="' + escName(p.name) + '" loading="lazy"/>';
                });
                thumbs += '</div>';
            }

            html += '<div class="sellai-history-item" data-session="' + esc(conv.session_id) + '">'
                  + '<div class="sellai-hist-header">'
                  + '<span class="sellai-hist-icon">' + intent_icon + '</span>'
                  + '<span class="sellai-hist-ago">' + esc(conv.ago) + '</span>'
                  + '<span class="sellai-hist-msgs">' + esc(i18n('history_msgs').replace('%d', parseInt(conv.message_count, 10) || 0)) + '</span>'
                  + '</div>'
                  + '<div class="sellai-hist-summary">' + esc(conv.summary || i18n('history_no_summary')) + '</div>'
                  + thumbs
                  + '<button class="sellai-hist-load" data-session="' + esc(conv.session_id) + '">' + esc(i18n('history_load_btn')) + '</button>'
                  + '</div>';
        });

        html += '</div></div>';

        var $panel = $(html);
        $msgs.prepend($panel);
    }

    // Bind history load button
    $(document).on('click', '.sellai-hist-load', function() {
        var $btn     = $(this);
        var sid      = $btn.data('session');
        var $chat    = $btn.closest('.sellai-chat');
        if (!sid || !$chat.length) return;

        $btn.prop('disabled', true).text(i18n('history_loading'));

        $.post(SellAI.ajaxurl,
            { action: 'sellai_load_conversation', nonce: SellAI.nonce, session_id: sid },
            function(res) {
                if (!res.success) { $btn.prop('disabled', false).text(i18n('history_load_btn')); return; }
                var $msgs = $chat.find('.sellai-messages');
                $chat.find('.sellai-history-panel').remove();

                // Re-render messages from log
                (res.data.messages || []).forEach(function(msg) {
                    if (msg.role === 'user') {
                        appendUserMsgRaw($chat, msg.message);
                    } else {
                        appendBotMsgRaw($chat, msg.message);
                    }
                });
                scrollBottom($chat);
            }
        );
    });

    function appendUserMsgRaw($chat, text) {
        $chat.find('.sellai-messages').append(
            '<div class="sellai-msg sellai-msg-user">'
            + '<div class="sellai-bubble">' + esc(text) + '</div></div>'
        );
    }
    function appendBotMsgRaw($chat, text) {
        $chat.find('.sellai-messages').append(
            '<div class="sellai-msg sellai-msg-bot">'
            + '<div class="sellai-bubble">' + fmt(stripDirectives(text)) + '</div></div>'
        );
    }

    /* ═══════════════════════ COMPARISON BADGE ══ */
    // Mark product cards as "being compared" when is_comparison flag received
    function markCompareCards($chat, cards) {
        if (!cards || !cards.length) return;
        cards.forEach(function(card) {
            if (card.compare) {
                $chat.find('.sellai-pcard[data-product-id="' + card.id + '"] .sellai-pcard-name')
                     .prepend('<span class="sellai-compare-badge">VS</span> ');
            }
        });
    }

    /* ═══════════════════════ PROACTIVE TRIGGERS (Pro config) ══ */
    function initTriggers() {
        if (!SellAI.triggers || !SellAI.triggers.enabled) return;

        var T = SellAI.triggers;
        var SUPPRESS_KEY = T.suppress_key || 'sellai_trigger_fired';
        var VISIT_KEY    = 'sellai_visit_ts';

        function triggerFired() {
            return sessionStorage.getItem(SUPPRESS_KEY) === '1';
        }
        function suppressTrigger() {
            sessionStorage.setItem(SUPPRESS_KEY, '1');
        }
        function openAndMessage(msg) {
            if (triggerFired()) return;
            suppressTrigger();
            // Open the chat widget
            var $btn = $('[data-sellai-target]').first();
            if ($btn.length && !$btn.hasClass('is-open')) {
                $btn.trigger('click');
            }
            // Wait for chat to open, then send message as bot
            setTimeout(function(){
                var $chat = $('.sellai-chat:visible').first();
                if (!$chat.length) $chat = $('.sellai-chat').first();
                if ($chat.length) {
                    appendBotMsg($chat, msg);
                    scrollBottom($chat);
                }
            }, 500);
        }

        // ── Return visit detection ───────────────────────────────────
        if (T.return && T.return.active) {
            var lastVisit = localStorage.getItem(VISIT_KEY);
            var now = Date.now();
            var windowMs = (T.return.window || 30) * 24 * 60 * 60 * 1000;
            if (lastVisit && (now - parseInt(lastVisit)) < windowMs) {
                // It's a return visit
                setTimeout(function(){ openAndMessage(T.return.message); }, 1500);
            }
            localStorage.setItem(VISIT_KEY, now);
        }

        // ── Scroll depth trigger ─────────────────────────────────────
        if (T.scroll && T.scroll.active) {
            var scrollDepth  = T.scroll.depth || 60;
            var scrollFired  = false;
            $(window).on('scroll.sellai_trigger', function(){
                if (triggerFired() || scrollFired) { $(window).off('scroll.sellai_trigger'); return; }
                var scrollPct = ($(window).scrollTop() + $(window).height()) / $(document).height() * 100;
                if (scrollPct >= scrollDepth) {
                    scrollFired = true;
                    $(window).off('scroll.sellai_trigger');
                    openAndMessage(T.scroll.message);
                }
            });
        }

        // ── Exit intent trigger (desktop only) ────────────────────────
        if (T.exit && T.exit.active && !/Mobi|Android/i.test(navigator.userAgent)) {
            var exitFired = false;
            $(document).on('mouseleave.sellai_exit', function(e){
                if (e.clientY > 5) return; // only top-of-screen exits
                if (triggerFired() || exitFired) { $(document).off('mouseleave.sellai_exit'); return; }
                exitFired = true;
                $(document).off('mouseleave.sellai_exit');
                openAndMessage(T.exit.message);
            });
        }

        // ── Time on page trigger ─────────────────────────────────────
        if (T.time && T.time.active && T.time.seconds > 0) {
            setTimeout(function(){
                if (!triggerFired()) openAndMessage(T.time.message);
            }, T.time.seconds * 1000);
        }
    }

    // ── Fullpage sidebar quick buttons ───────────────────────────
    $(document).on('click', '.sellai-fp-quick-btn', function(){
        var msg = $(this).data('fp-msg');
        if (!msg) return;
        // Find the chat input inside the nearest fullpage chat
        var $chat = $(this).closest('.sellai-chat.sellai-fullpage');
        var $input = $chat.find('.sellai-input');
        if ($input.length) {
            $input.val(msg).trigger('input').focus();
            // Auto-submit after short delay
            setTimeout(function(){ $chat.find('.sellai-btn-send').trigger('click'); }, 100);
        }
    });

    /* ═══════════════════ VARIATION SELECTION → UPDATE CHAT BUTTON ══ */
    $(document.body).on('found_variation', function(e, variation) {
        if (!variation || !variation.variation_id) return;
        var pid = SellAI && SellAI.product_id ? parseInt(SellAI.product_id, 10) : 0;
        if (!pid) return;
        var label = (SellAI && SellAI.i18n && SellAI.i18n.btn_add_cart) ? SellAI.i18n.btn_add_cart : '+ Cart';
        $('.sellai-btn-choose-variant').each(function() {
            var $btn  = $(this);
            var $card = $btn.closest('[data-product-id]');
            if (parseInt($card.data('product-id'), 10) === pid) {
                $btn.replaceWith(
                    $('<button>', {
                        'class':             'sellai-btn-cart',
                        'type':              'button',
                        'data-product-id':   pid,
                        'data-variation-id': variation.variation_id,
                        text: label
                    })
                );
            }
        });
    });

    $(document.body).on('reset_data', function() {
        var pid = SellAI && SellAI.product_id ? parseInt(SellAI.product_id, 10) : 0;
        if (!pid) return;
        var label = (SellAI && SellAI.i18n && SellAI.i18n.btn_choose_variant) ? SellAI.i18n.btn_choose_variant : 'Choose options';
        $('.sellai-btn-cart[data-product-id="' + pid + '"][data-variation-id]').each(function() {
            var $btn = $(this);
            $btn.replaceWith(chooseVariantLink($btn.closest('.sellai-pcard'), label));
        });
    });

    /* ═══════════════════ [sellai_recommendations] (2.1) ══ */
    $(document).on('click', '.sellai-rec-btn-cart', function () {
        var $btn = $(this), pid = $btn.data('product-id'), $label = $btn.find('span');
        if (!pid || $btn.prop('disabled') || $btn.hasClass('added')) return;
        $btn.prop('disabled', true).addClass('is-busy');
        $.post(SellAI.ajaxurl, { action: 'sellai_add_to_cart', nonce: SellAI.nonce, product_id: pid, qty: 1 }, function (res) {
            $btn.prop('disabled', false).removeClass('is-busy');
            if (res && res.success) {
                $btn.addClass('added');
                $label.text(i18n('btn_added'));
                $(document.body).trigger('wc_fragment_refresh');
                trackEvent('add_to_cart', pid);
            }
        }).fail(function () { $btn.prop('disabled', false).removeClass('is-busy'); });
    });
    // "Ask AI": the question goes to the chat on this page (the floating chat first).
    $(document).on('click', '.sellai-rec-ask', function () {
        var msg = $(this).data('message');
        var $chat = $('.sellai-chat:not(.sellai-inline)').first();
        if (!$chat.length) $chat = $('.sellai-chat').first();
        if (!$chat.length || !msg || loading) return;
        if ($chat.hasClass('sellai-inline')) {
            if ($chat[0].scrollIntoView) $chat[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
        } else if (!isOpen($chat)) {
            openChat($chat);
        }
        $chat.find('.sellai-input').val(msg);
        sendMessage($chat);
    });

    /* ══════════════════════════════════════════════ BOOT ══ */
    $(document).ready(function () {
        init();
        initTriggers();
        if (SellAI.user_logged_in) {
            setTimeout(function () {
                $('.sellai-chat').each(function () {
                    loadConversationHistory($(this));
                });
            }, 600);
        }
    });

}(jQuery));
