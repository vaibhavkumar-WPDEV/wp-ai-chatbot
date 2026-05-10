<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function waicb_call_gemini_api( $message, $history = array() ) {
    $api_key = get_option( 'waicb_gemini_api_key' );
    $model   = get_option( 'waicb_gemini_model', 'gemini-2.0-flash-lite' );

    $custom = get_option( 'waicb_gemini_custom_model', '' );
    if ( ! empty( $custom ) ) {
        $model = $custom;
    }

    if ( empty( $api_key ) ) {
        return new WP_Error( 'no_api_key', 'API key not configured.' );
    }

    $system_prompt = get_option( 'waicb_system_prompt',
        'You are a helpful AI assistant on a WordPress website. Answer visitor questions clearly and concisely. Be friendly and professional. If you don\'t know something specific about this website, say so honestly and suggest they contact the site owner directly.'
    );

    // Build conversation history for Gemini
    $contents = array();

    foreach ( $history as $item ) {
        $role       = ( $item['role'] === 'user' ) ? 'user' : 'model';
        $contents[] = array(
            'role'  => $role,
            'parts' => array( array( 'text' => $item['content'] ) ),
        );
    }

    // Add current message
    $contents[] = array(
        'role'  => 'user',
        'parts' => array( array( 'text' => $message ) ),
    );

    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";

    $request_body = array(
        'system_instruction' => array(
            'parts' => array( array( 'text' => $system_prompt ) ),
        ),
        'contents'           => $contents,
        'generationConfig'   => array(
            'temperature'     => 0.7,
            'maxOutputTokens' => 500,
        ),
    );

    $response = wp_remote_post( $endpoint, array(
        'headers' => array( 'Content-Type' => 'application/json' ),
        'body'    => wp_json_encode( $request_body ),
        'timeout' => 30,
    ) );

    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'connection_error', 'Could not connect to AI service.' );
    }

    $status   = wp_remote_retrieve_response_code( $response );
    $raw_body = wp_remote_retrieve_body( $response );
    $body     = json_decode( $raw_body, true );

    $google_error = isset( $body['error']['message'] ) ? ' — ' . $body['error']['message'] : '';

    if ( $status === 403 ) return new WP_Error( 'invalid_key', 'Invalid API key' . $google_error );
    if ( $status === 404 ) return new WP_Error( 'not_found', 'AI model not found. Update model in Settings' . $google_error );
    if ( $status === 429 ) return new WP_Error( 'rate_limit', 'AI service is busy. Please try again in a moment' . $google_error );
    if ( $status !== 200 ) return new WP_Error( 'api_error', 'AI service error (Status ' . $status . ')' . $google_error );

    if ( ! isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
        return new WP_Error( 'empty_response', 'No response from AI. Please try again.' );
    }

    $reply = $body['candidates'][0]['content']['parts'][0]['text'];

    // Log usage
    waicb_log_usage( $model );

    return $reply;
}
