<?php
/**
 * Plugin Name: WordPress AI Chatbot
 * Plugin URI:  https://github.com/vaibhavkumar-WPDEV/wp-ai-chatbot
 * Description: Add a Gemini AI-powered chat widget to any WordPress site. Answers visitor questions 24/7 — fully customizable and free to run.
 * Version:     1.0.0
 * Author:      Vaibhav Kumar
 * Author URI:  https://www.upwork.com/freelancers/vaibhavkumar
 * License:     GPL v2 or later
 * Text Domain: wp-ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WAICB_VERSION',    '1.0.0' );
define( 'WAICB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WAICB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WAICB_PLUGIN_DIR . 'includes/gemini-api.php';
require_once WAICB_PLUGIN_DIR . 'includes/usage-tracker.php';
require_once WAICB_PLUGIN_DIR . 'admin/settings-page.php';

// Enqueue frontend chatbot assets
add_action( 'wp_enqueue_scripts', 'waicb_enqueue_frontend_assets' );
function waicb_enqueue_frontend_assets() {
    if ( get_option( 'waicb_enabled', '1' ) !== '1' ) {
        return;
    }

    $api_key = get_option( 'waicb_gemini_api_key' );
    if ( empty( $api_key ) ) {
        return;
    }

    wp_enqueue_style(
        'waicb-chatbot-css',
        WAICB_PLUGIN_URL . 'public/css/chatbot.css',
        array(),
        WAICB_VERSION
    );

    wp_enqueue_script(
        'waicb-chatbot-js',
        WAICB_PLUGIN_URL . 'public/js/chatbot.js',
        array( 'jquery' ),
        WAICB_VERSION,
        true
    );

    wp_localize_script( 'waicb-chatbot-js', 'waicb_config', array(
        'ajax_url'        => admin_url( 'admin-ajax.php' ),
        'nonce'           => wp_create_nonce( 'waicb_chat_nonce' ),
        'bot_name'        => get_option( 'waicb_bot_name', 'AI Assistant' ),
        'welcome_message' => get_option( 'waicb_welcome_message', 'Hi! How can I help you today?' ),
        'primary_color'   => get_option( 'waicb_primary_color', '#2271b1' ),
        'position'        => get_option( 'waicb_position', 'right' ),
        'avatar'          => get_option( 'waicb_avatar', '🤖' ),
    ) );
}

// AJAX: Handle chat message — logged in users
add_action( 'wp_ajax_waicb_chat', 'waicb_handle_chat' );
// AJAX: Handle chat message — guests
add_action( 'wp_ajax_nopriv_waicb_chat', 'waicb_handle_chat' );

function waicb_handle_chat() {
    check_ajax_referer( 'waicb_chat_nonce', 'nonce' );

    $message = isset( $_POST['message'] )
        ? sanitize_text_field( wp_unslash( $_POST['message'] ) )
        : '';

    // Sanitize history array
    $raw_history = isset( $_POST['history'] ) ? wp_unslash( $_POST['history'] ) : array();
    $history     = array();

    if ( is_array( $raw_history ) ) {
        foreach ( $raw_history as $item ) {
            if ( isset( $item['role'], $item['content'] ) ) {
                $history[] = array(
                    'role'    => sanitize_text_field( $item['role'] ),
                    'content' => sanitize_textarea_field( $item['content'] ),
                );
            }
        }
    }

    // Limit history to last 10 exchanges
    $history = array_slice( $history, -10 );

    if ( empty( $message ) ) {
        wp_send_json_error( array( 'message' => 'Empty message.' ) );
    }

    // Simple rate limiting — 30 messages per IP per hour
    $ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
    $rate_key = 'waicb_rate_' . md5( $ip );
    $count    = (int) get_transient( $rate_key );

    if ( $count >= 30 ) {
        wp_send_json_error( array( 'message' => 'Too many messages. Please wait a while and try again.' ) );
    }

    set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );

    $result = waicb_call_gemini_api( $message, $history );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    wp_send_json_success( array( 'reply' => $result ) );
}
