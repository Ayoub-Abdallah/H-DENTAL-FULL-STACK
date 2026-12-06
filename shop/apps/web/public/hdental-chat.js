/*!
 * H Dental Products — chat widget of the online shop (assistant hosted with the shop, managed from the POS).
 * <script src="/hdental-chat.js" data-key="site" data-api="/api/chat" defer></script>
 */
( function () {
    'use strict';

    var script = document.currentScript || document.querySelector( 'script[data-key][src*="hdental-chat"]' );

    if ( ! script || window.__hdentalChat ) {
        return;
    }

    window.__hdentalChat = true;

    var KEY = script.getAttribute( 'data-key' ) || '';
    var API = ( script.getAttribute( 'data-api' ) || script.src.replace( /\/hdental-chat\.js.*$/, '/api/chat' ) ).replace( /\/+$/, '' );
    var STORE = 'hdchat:' + KEY.slice( -10 );
    var fixedLang = script.getAttribute( 'data-lang' );
    var lang = ( fixedLang || document.documentElement.lang || navigator.language || 'fr' ).slice( 0, 2 ).toLowerCase();

    var I18N = {
        fr: { open: 'Ouvrir le chat', close: 'Fermer', placeholder: 'Écrivez votre message…', send: 'Envoyer', error: 'Message non envoyé, réessayez.', slow: 'Trop de messages, patientez quelques secondes.', human: 'Un conseiller a pris le relais et vous répond ici.', whatsapp: 'Continuer sur WhatsApp', powered: 'Assistant H Dental · réponses générées automatiquement', restart: 'Nouvelle conversation', view: 'Voir' },
        en: { open: 'Open chat', close: 'Close', placeholder: 'Type your message…', send: 'Send', error: 'Message not sent, please retry.', slow: 'Too many messages, please wait a few seconds.', human: 'An advisor took over and will reply here.', whatsapp: 'Continue on WhatsApp', powered: 'H Dental assistant · automated answers', restart: 'New conversation', view: 'View', greeting: 'Hello 👋 I\'m {name}, the H Dental Products assistant. I can help you find a product, check availability or prepare your order.' },
        ar: { open: 'افتح الدردشة', close: 'إغلاق', placeholder: 'اكتب رسالتك…', send: 'إرسال', error: 'لم يتم إرسال الرسالة، حاول مجددًا.', slow: 'رسائل كثيرة، انتظر بضع ثوانٍ.', human: 'تولى أحد المستشارين المحادثة وسيرد عليك هنا.', whatsapp: 'المتابعة عبر واتساب', powered: 'مساعد H Dental · ردود آلية', restart: 'محادثة جديدة', view: 'عرض', greeting: 'مرحبًا 👋 أنا {name}، مساعدة H Dental Products. يمكنني مساعدتك في إيجاد منتج أو التحقق من توفره أو تحضير طلبك.' },
    };
    var t = I18N[ lang ] || I18N.fr;
    var rtl = lang === 'ar';

    var state = { config: null, token: null, messages: [], lastId: 0, status: 'bot', open: false, busy: false, unread: 0, pollTimer: null };

    try {
        var saved = JSON.parse( localStorage.getItem( STORE ) || 'null' );
        if ( saved && saved.token ) {
            state.token = saved.token;
            state.messages = saved.messages || [];
            state.lastId = saved.lastId || 0;
            state.status = saved.status || 'bot';
        }
    } catch ( e ) { /* storage unavailable */ }

    function persist() {
        try {
            localStorage.setItem( STORE, JSON.stringify( { token: state.token, messages: state.messages.slice( -60 ), lastId: state.lastId, status: state.status } ) );
        } catch ( e ) { /* ignore */ }
    }

    function request( method, path, body ) {
        var url = API + path;
        var options = { method: method, headers: { Accept: 'application/json' } };

        if ( method === 'GET' ) {
            url += ( url.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'key=' + encodeURIComponent( KEY );
        } else {
            options.headers[ 'Content-Type' ] = 'application/json';
            options.body = JSON.stringify( Object.assign( { key: KEY }, body || {} ) );
        }

        return fetch( url, options ).then( function ( response ) {
            return response.json().catch( function () { return {}; } ).then( function ( data ) {
                if ( ! response.ok ) {
                    var error = new Error( data.message || 'HTTP ' + response.status );
                    error.status = response.status;
                    throw error;
                }
                return data;
            } );
        } );
    }

    function escapeHtml( text ) {
        return String( text == null ? '' : text ).replace( /[&<>"']/g, function ( c ) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
        } );
    }

    function render( text ) {
        return escapeHtml( text )
            .replace( /\*\*(.+?)\*\*/g, '<b>$1</b>' )
            .replace( /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>' )
            .replace( /(^|\s)(https?:\/\/[^\s<]+)/g, '$1<a href="$2" target="_blank" rel="noopener">$2</a>' )
            .replace( /^\s*[-•]\s+/gm, '• ' )
            .replace( /\n/g, '<br>' );
    }

    function money( value ) {
        var amount = Number( value || 0 );
        return amount.toLocaleString( 'fr-FR', { maximumFractionDigits: amount % 1 ? 2 : 0 } ).replace( / | /g, ' ' ) + ' DA';
    }

    /* ------------------------------------------------------------------ */

    var host = document.createElement( 'div' );
    host.id = 'hdental-chat';
    host.style.cssText = 'position:fixed;z-index:2147483000;bottom:0;right:0;width:0;height:0;';
    var root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;

    /**
     * Shop theme: navy → cyan gradient for the launcher, header, send button and customer bubbles,
     * cyan accent for links, focus and hover (colour and accent come from the shop configuration).
     */
    function css( color, accent, position ) {
        var side = position === 'left' ? 'left' : 'right';
        var gradient = 'linear-gradient(135deg,' + color + ' 0%,' + accent + ' 100%)';
        return '' +
            ':host{all:initial}' +
            '*{box-sizing:border-box;font-family:Inter,Cairo,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}' +
            '.launcher{position:fixed;bottom:20px;' + side + ':20px;width:58px;height:58px;border-radius:50%;border:0;background:' + gradient + ';color:#fff;cursor:pointer;box-shadow:0 10px 30px rgba(10,14,69,.28);display:flex;align-items:center;justify-content:center;transition:transform .2s ease}' +
            '.launcher:hover{transform:scale(1.06)}' +
            '.launcher svg{width:28px;height:28px}' +
            '.badge{position:absolute;top:-2px;' + ( side === 'left' ? 'left' : 'right' ) + ':-2px;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#ef4444;color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;border:2px solid #fff}' +
            '.badge[hidden]{display:none}' +
            '.panel{position:fixed;bottom:92px;' + side + ':20px;width:380px;max-width:calc(100vw - 24px);height:600px;max-height:calc(100vh - 120px);background:#fff;border-radius:20px;box-shadow:0 24px 70px rgba(10,14,69,.25);display:flex;flex-direction:column;overflow:hidden;opacity:0;transform:translateY(12px) scale(.98);pointer-events:none;transition:opacity .2s ease,transform .2s ease}' +
            '.panel.open{opacity:1;transform:none;pointer-events:auto}' +
            '.head{background:' + gradient + ';color:#fff;padding:16px 16px 14px;display:flex;align-items:center;gap:12px}' +
            '.logo{width:40px;height:40px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0}' +
            '.logo img{max-width:80%;max-height:80%;object-fit:contain}' +
            '.title{font-size:15px;font-weight:700;line-height:1.2}' +
            '.subtitle{font-size:12px;opacity:.85;margin-top:2px;display:flex;align-items:center;gap:6px}' +
            '.dot{width:7px;height:7px;border-radius:50%;background:#4ade80;display:inline-block}' +
            '.icon-btn{margin-' + ( rtl ? 'right' : 'left' ) + ':auto;background:rgba(255,255,255,.16);border:0;color:#fff;width:32px;height:32px;border-radius:10px;cursor:pointer;display:flex;align-items:center;justify-content:center}' +
            '.icon-btn+.icon-btn{margin-' + ( rtl ? 'right' : 'left' ) + ':6px}' +
            '.icon-btn:hover{background:rgba(255,255,255,.28)}' +
            '.icon-btn svg{width:16px;height:16px}' +
            '.body{flex:1;overflow-y:auto;padding:16px;background:#f7f9fd;display:flex;flex-direction:column;gap:10px}' +
            '.row{display:flex;flex-direction:column;max-width:86%}' +
            '.row.me{align-self:flex-end;align-items:flex-end}' +
            '.row.bot{align-self:flex-start;align-items:flex-start}' +
            '.bubble{padding:10px 13px;border-radius:16px;font-size:14px;line-height:1.5;color:#1d2554;background:#fff;box-shadow:0 1px 2px rgba(10,14,69,.06);word-wrap:break-word;overflow-wrap:anywhere}' +
            '.row.me .bubble{background:' + gradient + ';color:#fff;border-bottom-' + ( rtl ? 'left' : 'right' ) + '-radius:5px}' +
            '.row.bot .bubble{border-bottom-' + ( rtl ? 'right' : 'left' ) + '-radius:5px}' +
            '.row.agent .bubble{border:1px solid #e6defe}' +
            '.bubble a{color:inherit;text-decoration:underline}' +
            '.who{font-size:11px;color:#8a93b8;margin:4px 4px 0}' +
            '.cards{display:flex;gap:8px;overflow-x:auto;max-width:100%;padding:6px 2px 4px}' +
            '.card{flex:0 0 150px;background:#fff;border:1px solid #e6ecfa;border-radius:14px;padding:8px;text-decoration:none;color:#1d2554;display:flex;flex-direction:column;gap:5px}' +
            'a.card:hover{border-color:' + accent + ';box-shadow:0 6px 18px ' + accent + '22}' +
            '.thumb{height:84px;border-radius:10px;background:#f3f6fc;display:flex;align-items:center;justify-content:center;overflow:hidden}' +
            '.thumb img{max-width:100%;max-height:100%;object-fit:contain}' +
            '.pname{font-size:12.5px;font-weight:600;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}' +
            '.pmeta{display:flex;justify-content:space-between;gap:6px;font-size:11.5px}' +
            '.price{font-weight:700;direction:ltr;unicode-bidi:isolate}' +
            '.ok{color:#0e9f6e}.low{color:#e0590a}.out{color:#dc2626}' +
            '.note{align-self:center;font-size:12px;color:#5b6690;background:#eef2fb;border-radius:10px;padding:6px 10px;text-align:center}' +
            '.typing{display:flex;gap:4px;padding:12px 14px}' +
            '.typing span{width:7px;height:7px;border-radius:50%;background:#9aa6c8;animation:b 1s infinite}' +
            '.typing span:nth-child(2){animation-delay:.15s}.typing span:nth-child(3){animation-delay:.3s}' +
            '@keyframes b{0%,80%,100%{transform:translateY(0);opacity:.5}40%{transform:translateY(-4px);opacity:1}}' +
            '.foot{border-top:1px solid #eef2fb;padding:10px;background:#fff}' +
            '.form{display:flex;gap:8px;align-items:flex-end}' +
            'textarea{flex:1;resize:none;border:1px solid #dfe6f5;border-radius:14px;padding:10px 12px;font-size:14px;line-height:1.4;max-height:110px;min-height:42px;outline:none;color:#1d2554;background:#fff;direction:' + ( rtl ? 'rtl' : 'ltr' ) + '}' +
            'textarea:focus{border-color:' + accent + ';box-shadow:0 0 0 3px ' + accent + '26}' +
            '.send{width:42px;height:42px;border-radius:12px;border:0;background:' + gradient + ';color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0}' +
            '.send:disabled{opacity:.45;cursor:default}' +
            '.send svg{width:18px;height:18px;' + ( rtl ? 'transform:scaleX(-1);' : '' ) + '}' +
            '.wa{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:8px;font-size:12.5px;color:#1faa59;text-decoration:none;font-weight:600}' +
            '.powered{margin-top:6px;text-align:center;font-size:10.5px;color:#9aa3c4}' +
            '[dir=rtl]{direction:rtl}' +
            '@media (max-width:480px){.panel{bottom:0;' + side + ':0;width:100vw;max-width:100vw;height:100%;max-height:100%;border-radius:0}.launcher{bottom:16px;' + side + ':16px}.panel.open~.launcher{display:none}}';
    }

    var ICONS = {
        chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8.5 8.5 0 0 1-12.3 7.6L3 21l1.4-5.4A8.5 8.5 0 1 1 21 12z"/></svg>',
        close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
        send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>',
        restart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>',
        tooth: '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="#b6c2dd" stroke-width="1.6"><path d="M7 3c-2.5 0-4 2-4 4.5 0 3 1.5 4.5 2 7.5.4 2.6.9 6 2.6 6 1.6 0 1.6-4 3.4-4s1.8 4 3.4 4c1.7 0 2.2-3.4 2.6-6 .5-3 2-4.5 2-7.5C21 5 19.5 3 17 3c-2 0-3 1-5 1S9 3 7 3z"/></svg>',
        whatsapp: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M17.5 14.4c-.3-.1-1.7-.8-2-.9-.3-.1-.5-.1-.7.1-.2.3-.8.9-.9 1.1-.2.2-.3.2-.6.1-.3-.1-1.2-.5-2.3-1.4-.9-.8-1.4-1.7-1.6-2-.2-.3 0-.5.1-.6l.4-.5c.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1 2.8 1.2 3c.1.2 2 3.1 4.9 4.3 2.4 1 2.9.8 3.4.7.5-.1 1.7-.7 2-1.4.2-.7.2-1.2.2-1.4-.1-.1-.3-.2-.6-.3zM12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/></svg>',
    };

    var els = {};

    function build( config ) {
        var color = /^#[0-9a-f]{6}$/i.test( config.color || '' ) ? config.color : '#1b266e';
        var accent = /^#[0-9a-f]{6}$/i.test( config.accent || '' ) ? config.accent : '#0f96c7';
        var style = document.createElement( 'style' );
        style.textContent = css( color, accent, config.position );
        root.appendChild( style );

        var wrap = document.createElement( 'div' );
        wrap.setAttribute( 'dir', rtl ? 'rtl' : 'ltr' );
        wrap.innerHTML = '' +
            '<div class="panel" role="dialog" aria-label="' + escapeHtml( config.title ) + '">' +
                '<div class="head">' +
                    '<span class="logo">' + ( config.logo ? '<img alt="" src="' + escapeHtml( config.logo ) + '">' : '' ) + '</span>' +
                    '<div><div class="title">' + escapeHtml( config.title ) + '</div><div class="subtitle"><span class="dot"></span>' + escapeHtml( config.subtitle || '' ) + '</div></div>' +
                    '<button class="icon-btn restart" type="button" title="' + t.restart + '" aria-label="' + t.restart + '">' + ICONS.restart + '</button>' +
                    '<button class="icon-btn close" type="button" title="' + t.close + '" aria-label="' + t.close + '">' + ICONS.close + '</button>' +
                '</div>' +
                '<div class="body" aria-live="polite"></div>' +
                '<div class="foot">' +
                    '<form class="form"><textarea rows="1" maxlength="1000" placeholder="' + t.placeholder + '" aria-label="' + t.placeholder + '"></textarea><button class="send" type="submit" aria-label="' + t.send + '" disabled>' + ICONS.send + '</button></form>' +
                    ( config.whatsapp ? '<a class="wa" target="_blank" rel="noopener" href="https://wa.me/' + escapeHtml( config.whatsapp ) + '">' + ICONS.whatsapp + t.whatsapp + '</a>' : '' ) +
                    '<div class="powered">' + t.powered + '</div>' +
                '</div>' +
            '</div>' +
            '<button class="launcher" type="button" aria-label="' + t.open + '">' + ICONS.chat + '<span class="badge" hidden></span></button>';
        root.appendChild( wrap );

        els.panel = wrap.querySelector( '.panel' );
        els.body = wrap.querySelector( '.body' );
        els.form = wrap.querySelector( '.form' );
        els.input = wrap.querySelector( 'textarea' );
        els.send = wrap.querySelector( '.send' );
        els.launcher = wrap.querySelector( '.launcher' );
        els.badge = wrap.querySelector( '.badge' );

        els.launcher.addEventListener( 'click', function () { toggle( ! state.open ); } );
        wrap.querySelector( '.close' ).addEventListener( 'click', function () { toggle( false ); } );
        wrap.querySelector( '.restart' ).addEventListener( 'click', restart );
        els.input.addEventListener( 'input', function () {
            els.send.disabled = ! els.input.value.trim() || state.busy;
            els.input.style.height = 'auto';
            els.input.style.height = Math.min( 110, els.input.scrollHeight ) + 'px';
        } );
        els.input.addEventListener( 'keydown', function ( event ) {
            if ( event.key === 'Enter' && ! event.shiftKey ) {
                event.preventDefault();
                submit();
            }
            if ( event.key === 'Escape' ) {
                toggle( false );
            }
        } );
        els.form.addEventListener( 'submit', function ( event ) {
            event.preventDefault();
            submit();
        } );

        document.body.appendChild( host );
        renderAll();

        if ( state.token && state.status === 'human' ) {
            schedulePoll();
        }
    }

    function greetingText() {
        if ( lang !== 'fr' && t.greeting ) {
            return t.greeting.replace( '{name}', ( state.config && state.config.name ) || 'Lina' );
        }
        return ( state.config && state.config.greeting ) || '';
    }

    /**
     * Follows the language of the page (shop language switch) without
     * losing the conversation.
     */
    function setLanguage( next ) {
        if ( ! next || next === lang || ! state.config ) {
            return;
        }
        lang = next;
        t = I18N[ lang ] || I18N.fr;
        rtl = lang === 'ar';
        var wasOpen = state.open;
        root.innerHTML = '';
        els = {};
        state.open = false;
        build( state.config );
        if ( wasOpen ) {
            toggle( true );
        }
    }

    function toggle( open ) {
        state.open = open;
        els.panel.classList.toggle( 'open', open );
        els.launcher.innerHTML = ( open ? ICONS.close : ICONS.chat ) + '<span class="badge" hidden></span>';
        els.badge = els.launcher.querySelector( '.badge' );

        if ( open ) {
            state.unread = 0;
            updateBadge();
            setTimeout( function () { els.input.focus(); }, 150 );
            scrollDown();
            poll();
        }
    }

    function updateBadge() {
        if ( ! els.badge ) {
            return;
        }
        els.badge.hidden = state.unread === 0 || state.open;
        els.badge.textContent = String( state.unread );
    }

    function scrollDown() {
        els.body.scrollTop = els.body.scrollHeight;
    }

    function messageNode( message ) {
        var row = document.createElement( 'div' );
        var mine = message.role === 'user';
        row.className = 'row ' + ( mine ? 'me' : 'bot' ) + ( message.role === 'agent' ? ' agent' : '' );

        var html = '<div class="bubble" dir="auto">' + render( message.content ) + '</div>';

        if ( message.products && message.products.length ) {
            html += '<div class="cards">' + message.products.map( function ( product ) {
                var tag = product.url ? 'a' : 'div';
                var cls = product.status === 'out' ? 'out' : ( product.status === 'ok' ? 'ok' : 'low' );
                return '<' + tag + ' class="card"' + ( product.url ? ' href="' + escapeHtml( product.url ) + '" target="_blank" rel="noopener"' : '' ) + '>' +
                    '<span class="thumb">' + ( product.image ? '<img alt="" loading="lazy" src="' + escapeHtml( product.image ) + '">' : ICONS.tooth ) + '</span>' +
                    '<span class="pname" dir="auto">' + escapeHtml( product.name ) + '</span>' +
                    '<span class="pmeta">' + ( product.price != null ? '<span class="price">' + money( product.price ) + '</span>' : '<span></span>' ) + '<span class="' + cls + '">' + escapeHtml( product.availability || '' ) + '</span></span>' +
                '</' + tag + '>';
            } ).join( '' ) + '</div>';
        }

        if ( message.role === 'agent' ) {
            html += '<div class="who">' + escapeHtml( ( state.config && state.config.title ) || 'H Dental' ) + '</div>';
        }

        row.innerHTML = html;
        return row;
    }

    function renderAll() {
        els.body.innerHTML = '';
        els.body.appendChild( messageNode( { role: 'assistant', content: greetingText() } ) );
        state.messages.forEach( function ( message ) {
            els.body.appendChild( messageNode( message ) );
        } );
        if ( state.status === 'human' ) {
            addNote( t.human );
        }
        scrollDown();
    }

    function addNote( text ) {
        var note = document.createElement( 'div' );
        note.className = 'note';
        note.textContent = text;
        els.body.appendChild( note );
        scrollDown();
        return note;
    }

    function append( message ) {
        if ( message.id && state.messages.some( function ( m ) { return m.id === message.id; } ) ) {
            return;
        }
        state.messages.push( message );
        if ( message.id && message.id > state.lastId ) {
            state.lastId = message.id;
        }
        els.body.appendChild( messageNode( message ) );
        scrollDown();
        persist();
    }

    function typing( show ) {
        var existing = els.body.querySelector( '.typing-row' );
        if ( existing ) {
            existing.remove();
        }
        if ( show ) {
            var row = document.createElement( 'div' );
            row.className = 'row bot typing-row';
            row.innerHTML = '<div class="bubble typing"><span></span><span></span><span></span></div>';
            els.body.appendChild( row );
            scrollDown();
        }
    }

    function ensureSession() {
        if ( state.token ) {
            return Promise.resolve( state.token );
        }
        return request( 'POST', '/session', { page_url: location.href, language: lang } ).then( function ( data ) {
            state.token = data.token;
            persist();
            return state.token;
        } );
    }

    function submit( retried ) {
        var text = els.input.value.trim();
        if ( ! text || state.busy ) {
            return;
        }

        state.busy = true;
        els.send.disabled = true;

        if ( ! retried ) {
            append( { id: null, role: 'user', content: text } );
            els.input.value = '';
            els.input.style.height = 'auto';
        }

        typing( true );

        ensureSession()
            .then( function ( token ) {
                return request( 'POST', '/message', { token: token, message: text, language: lang } );
            } )
            .then( function ( data ) {
                typing( false );
                state.status = data.status || 'bot';
                if ( data.reply ) {
                    append( data.reply );
                } else if ( state.status === 'human' ) {
                    if ( ! els.body.querySelector( '.note' ) ) {
                        addNote( t.human );
                    }
                }
                if ( data.last_id ) {
                    state.lastId = Math.max( state.lastId, data.last_id );
                }
                persist();
                schedulePoll();
            } )
            .catch( function ( error ) {
                typing( false );
                if ( error.status === 404 && ! retried ) {
                    state.token = null;
                    state.busy = false;
                    els.input.value = text;
                    return submit( true );
                }
                addNote( error.status === 429 ? t.slow : t.error );
            } )
            .then( function () {
                state.busy = false;
                els.send.disabled = ! els.input.value.trim();
            } );
    }

    function poll() {
        if ( ! state.token ) {
            return;
        }
        request( 'GET', '/messages?token=' + encodeURIComponent( state.token ) + '&after=' + state.lastId )
            .then( function ( data ) {
                var wasHuman = state.status === 'human';
                state.status = data.status || state.status;
                ( data.data || [] ).forEach( function ( message ) {
                    if ( message.id > state.lastId ) {
                        append( message );
                        if ( ! state.open ) {
                            state.unread++;
                        }
                    }
                } );
                if ( ! wasHuman && state.status === 'human' ) {
                    addNote( t.human );
                }
                updateBadge();
                persist();
            } )
            .catch( function ( error ) {
                if ( error.status === 404 ) {
                    restart();
                }
            } );
    }

    function schedulePoll() {
        clearInterval( state.pollTimer );
        state.pollTimer = setInterval( function () {
            if ( document.hidden || ! state.token ) {
                return;
            }
            if ( state.open || state.status === 'human' ) {
                poll();
            }
        }, state.status === 'human' ? 6000 : 15000 );
    }

    function restart() {
        state.token = null;
        state.messages = [];
        state.lastId = 0;
        state.status = 'bot';
        persist();
        renderAll();
    }

    function boot() {
        request( 'GET', '/config' )
            .then( function ( config ) {
                state.config = config;
                build( config );

                if ( ! fixedLang && window.MutationObserver ) {
                    new MutationObserver( function () {
                        setLanguage( ( document.documentElement.lang || 'fr' ).slice( 0, 2 ).toLowerCase() );
                    } ).observe( document.documentElement, { attributes: true, attributeFilter: [ 'lang' ] } );
                }
            } )
            .catch( function ( error ) {
                if ( window.console ) {
                    console.warn( '[H Dental chat] ' + error.message );
                }
            } );
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', boot );
    } else {
        boot();
    }
} )();
