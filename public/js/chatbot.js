( function ( $ ) {
    'use strict';

    var config   = window.waicb_config || {};
    var history  = [];
    var isOpen   = false;
    var isTyping = false;

    var primaryColor = config.primary_color || '#2271b1';
    var botName      = config.bot_name      || 'AI Assistant';
    var avatar       = config.avatar        || '🤖';
    var position     = config.position      || 'right';
    var welcome      = config.welcome_message || 'Hi! How can I help you today?';

    // ── Build Widget HTML ──────────────────────────────────────────
    function buildWidget() {
        var posStyle = position === 'left'
            ? 'left:24px;right:auto;'
            : 'right:24px;left:auto;';

        var html = '<div id="waicb-widget" style="' + posStyle + '">';

        // Chat Window
        html += '<div id="waicb-window" style="display:none;">';
        html += '  <div id="waicb-header" style="background:' + primaryColor + ';">';
        html += '    <span class="waicb-avatar">' + escHtml( avatar ) + '</span>';
        html += '    <span class="waicb-bot-name">' + escHtml( botName ) + '</span>';
        html += '    <button id="waicb-close" title="Close">✕</button>';
        html += '  </div>';
        html += '  <div id="waicb-messages"></div>';
        html += '  <div id="waicb-input-area">';
        html += '    <input type="text" id="waicb-input" placeholder="Type a message..." maxlength="500" />';
        html += '    <button id="waicb-send" style="background:' + primaryColor + ';">➤</button>';
        html += '  </div>';
        html += '</div>';

        // Trigger Button
        html += '<button id="waicb-trigger" style="background:' + primaryColor + ';" title="Chat with us">';
        html += '  <span class="waicb-trigger-icon">' + escHtml( avatar ) + '</span>';
        html += '  <span class="waicb-trigger-close" style="display:none;">✕</span>';
        html += '</button>';

        html += '</div>';

        $( 'body' ).append( html );
    }

    // ── Open / Close ───────────────────────────────────────────────
    function openChat() {
        isOpen = true;
        $( '#waicb-window' ).fadeIn( 200 );
        $( '.waicb-trigger-icon' ).hide();
        $( '.waicb-trigger-close' ).show();

        // Show welcome message on first open
        if ( history.length === 0 ) {
            addBotMessage( welcome );
        }

        setTimeout( function () {
            $( '#waicb-input' ).focus();
        }, 300 );
    }

    function closeChat() {
        isOpen = false;
        $( '#waicb-window' ).fadeOut( 200 );
        $( '.waicb-trigger-icon' ).show();
        $( '.waicb-trigger-close' ).hide();
    }

    // ── Send Message ───────────────────────────────────────────────
    function sendMessage() {
        if ( isTyping ) return;

        var text = $( '#waicb-input' ).val().trim();
        if ( ! text ) return;

        $( '#waicb-input' ).val( '' );
        addUserMessage( text );
        showTyping();

        isTyping = true;
        $( '#waicb-send' ).prop( 'disabled', true );

        $.ajax( {
            url:    config.ajax_url,
            method: 'POST',
            data: {
                action:  'waicb_chat',
                nonce:   config.nonce,
                message: text,
                history: history.slice( -10 ),
            },
            success: function ( r ) {
                hideTyping();
                if ( r.success ) {
                    var reply = r.data.reply;
                    addBotMessage( reply );
                    history.push( { role: 'user',  content: text  } );
                    history.push( { role: 'model', content: reply } );
                } else {
                    addBotMessage( '⚠️ ' + ( r.data.message || 'Something went wrong. Please try again.' ) );
                }
            },
            error: function () {
                hideTyping();
                addBotMessage( '⚠️ Connection error. Please check your internet and try again.' );
            },
            complete: function () {
                isTyping = false;
                $( '#waicb-send' ).prop( 'disabled', false );
                $( '#waicb-input' ).focus();
            }
        } );
    }

    // ── Message Rendering ──────────────────────────────────────────
    function addUserMessage( text ) {
        var $msg = $( '<div class="waicb-msg waicb-user"><span>' + escHtml( text ) + '</span></div>' );
        $( '#waicb-messages' ).append( $msg );
        scrollToBottom();
    }

    function addBotMessage( text ) {
        var $msg = $( '<div class="waicb-msg waicb-bot"><span class="waicb-msg-avatar">' + escHtml( avatar ) + '</span><span class="waicb-msg-text">' + formatText( text ) + '</span></div>' );
        $( '#waicb-messages' ).append( $msg );
        scrollToBottom();
    }

    function showTyping() {
        var $typing = $( '<div class="waicb-msg waicb-bot waicb-typing" id="waicb-typing-indicator"><span class="waicb-msg-avatar">' + escHtml( avatar ) + '</span><span class="waicb-msg-text"><span class="waicb-dots"><span></span><span></span><span></span></span></span></div>' );
        $( '#waicb-messages' ).append( $typing );
        scrollToBottom();
    }

    function hideTyping() {
        $( '#waicb-typing-indicator' ).remove();
    }

    function scrollToBottom() {
        var $msgs = $( '#waicb-messages' );
        $msgs.scrollTop( $msgs[ 0 ].scrollHeight );
    }

    // ── Helpers ────────────────────────────────────────────────────
    function escHtml( str ) {
        return $( '<div>' ).text( String( str ) ).html();
    }

    function formatText( text ) {
        // Convert **bold** to <strong>, newlines to <br>
        return escHtml( text )
            .replace( /\*\*(.*?)\*\*/g, '<strong>$1</strong>' )
            .replace( /\n/g, '<br>' );
    }

    // ── Init ───────────────────────────────────────────────────────
    $( document ).ready( function () {
        buildWidget();

        $( '#waicb-trigger' ).on( 'click', function () {
            if ( isOpen ) { closeChat(); } else { openChat(); }
        } );

        $( '#waicb-close' ).on( 'click', function () {
            closeChat();
        } );

        $( '#waicb-send' ).on( 'click', function () {
            sendMessage();
        } );

        $( '#waicb-input' ).on( 'keydown', function ( e ) {
            if ( e.key === 'Enter' && ! e.shiftKey ) {
                e.preventDefault();
                sendMessage();
            }
        } );
    } );

} )( jQuery );
