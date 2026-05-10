<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function waicb_log_usage( $model ) {
    $today = gmdate( 'Y-m-d' );
    $log   = get_option( 'waicb_usage_log', array() );

    foreach ( array_keys( $log ) as $date ) {
        if ( $date < gmdate( 'Y-m-d', strtotime( '-7 days' ) ) ) {
            unset( $log[ $date ] );
        }
    }

    if ( ! isset( $log[ $today ] ) )          $log[ $today ] = array();
    if ( ! isset( $log[ $today ][ $model ] ) ) $log[ $today ][ $model ] = 0;

    $log[ $today ][ $model ]++;
    update_option( 'waicb_usage_log', $log );
}

function waicb_get_today_usage() {
    $today = gmdate( 'Y-m-d' );
    $log   = get_option( 'waicb_usage_log', array() );
    return isset( $log[ $today ] ) ? $log[ $today ] : array();
}

function waicb_get_known_limits() {
    return array(
        'gemini-2.5-flash'      => array( 'rpm' => 5,  'rpd' => 20   ),
        'gemini-2.5-pro'        => array( 'rpm' => 5,  'rpd' => 25   ),
        'gemini-2.0-flash'      => array( 'rpm' => 15, 'rpd' => 1500 ),
        'gemini-2.0-flash-lite' => array( 'rpm' => 30, 'rpd' => 1500 ),
        'gemini-2.5-flash-lite' => array( 'rpm' => 10, 'rpd' => 500  ),
    );
}
