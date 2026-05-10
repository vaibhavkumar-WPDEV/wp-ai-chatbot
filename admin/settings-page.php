<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'waicb_add_settings_page' );
function waicb_add_settings_page() {
    add_options_page(
        'WordPress AI Chatbot Settings',
        'AI Chatbot',
        'manage_options',
        'wp-ai-chatbot',
        'waicb_render_settings_page'
    );
}

add_action( 'admin_init', 'waicb_register_settings' );
function waicb_register_settings() {
    $fields = array(
        'waicb_gemini_api_key', 'waicb_gemini_model', 'waicb_gemini_custom_model',
        'waicb_enabled', 'waicb_bot_name', 'waicb_welcome_message',
        'waicb_system_prompt', 'waicb_primary_color', 'waicb_position', 'waicb_avatar',
    );
    foreach ( $fields as $field ) {
        register_setting( 'waicb_settings_group', $field, array( 'sanitize_callback' => 'sanitize_text_field' ) );
    }
    // System prompt needs textarea sanitization
    register_setting( 'waicb_settings_group', 'waicb_system_prompt', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
}

add_action( 'wp_ajax_waicb_test_connection', 'waicb_handle_test_connection' );
function waicb_handle_test_connection() {
    check_ajax_referer( 'waicb_test_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
    if ( empty( $api_key ) ) {
        wp_send_json_error( array( 'message' => 'Please enter your API key first.' ) );
    }

    $response = wp_remote_get(
        'https://generativelanguage.googleapis.com/v1beta/models?key=' . $api_key,
        array( 'timeout' => 30 )
    );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( array( 'message' => 'Connection failed: ' . $response->get_error_message() ) );
    }

    $status = wp_remote_retrieve_response_code( $response );
    $body   = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $status !== 200 ) {
        $error = isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unknown error';
        wp_send_json_error( array( 'message' => 'Error (' . $status . '): ' . $error ) );
    }

    $models = array();
    if ( isset( $body['models'] ) ) {
        foreach ( $body['models'] as $m ) {
            if ( isset( $m['supportedGenerationMethods'] ) && in_array( 'generateContent', $m['supportedGenerationMethods'], true ) ) {
                $id       = str_replace( 'models/', '', $m['name'] );
                $models[] = array( 'id' => $id, 'display' => isset( $m['displayName'] ) ? $m['displayName'] : $id );
            }
        }
    }

    wp_send_json_success( array( 'models' => $models ) );
}

add_action( 'wp_ajax_waicb_reset_usage', 'waicb_handle_reset_usage' );
function waicb_handle_reset_usage() {
    check_ajax_referer( 'waicb_reset_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }
    $log   = get_option( 'waicb_usage_log', array() );
    $today = gmdate( 'Y-m-d' );
    if ( isset( $log[ $today ] ) ) {
        unset( $log[ $today ] );
        update_option( 'waicb_usage_log', $log );
    }
    wp_send_json_success();
}

function waicb_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $today_usage  = waicb_get_today_usage();
    $known_limits = waicb_get_known_limits();
    $current_model = get_option( 'waicb_gemini_model', 'gemini-2.0-flash-lite' );
    $custom_model  = get_option( 'waicb_gemini_custom_model', '' );
    $active_model  = ! empty( $custom_model ) ? $custom_model : $current_model;
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

        <?php if ( isset( $_GET['settings-updated'] ) ) : ?>
            <div class="notice notice-success is-dismissible"><p><strong>Settings saved.</strong></p></div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'waicb_settings_group' ); ?>

            <h2>⚙️ API Settings</h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="waicb_gemini_api_key">Gemini API Key</label></th>
                    <td>
                        <input type="password" id="waicb_gemini_api_key" name="waicb_gemini_api_key"
                            value="<?php echo esc_attr( get_option( 'waicb_gemini_api_key' ) ); ?>"
                            class="regular-text" placeholder="AIzaSy..." />
                        <p class="description">Free key at <a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com</a></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_gemini_model">Model</label></th>
                    <td>
                        <select id="waicb_gemini_model" name="waicb_gemini_model">
                            <option value="gemini-2.0-flash-lite" <?php selected( $current_model, 'gemini-2.0-flash-lite' ); ?>>Gemini 2.0 Flash Lite — 1500/day (Recommended)</option>
                            <option value="gemini-2.0-flash"      <?php selected( $current_model, 'gemini-2.0-flash' ); ?>>Gemini 2.0 Flash — 1500/day</option>
                            <option value="gemini-2.5-flash"      <?php selected( $current_model, 'gemini-2.5-flash' ); ?>>Gemini 2.5 Flash — 20/day</option>
                            <option value="gemini-2.5-pro"        <?php selected( $current_model, 'gemini-2.5-pro' ); ?>>Gemini 2.5 Pro — 25/day</option>
                        </select>
                        <p class="description">Active: <strong><?php echo esc_html( $active_model ); ?></strong></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_gemini_custom_model">Custom Model ID</label></th>
                    <td>
                        <input type="text" id="waicb_gemini_custom_model" name="waicb_gemini_custom_model"
                            value="<?php echo esc_attr( $custom_model ); ?>"
                            class="regular-text" placeholder="e.g. gemini-3.1-flash-lite" />
                        <p class="description">Overrides dropdown above.</p>
                    </td>
                </tr>
            </table>

            <h2>💬 Chatbot Settings</h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="waicb_enabled">Enable Chatbot</label></th>
                    <td>
                        <select id="waicb_enabled" name="waicb_enabled">
                            <option value="1" <?php selected( get_option( 'waicb_enabled', '1' ), '1' ); ?>>Enabled — show on all pages</option>
                            <option value="0" <?php selected( get_option( 'waicb_enabled', '1' ), '0' ); ?>>Disabled</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_bot_name">Bot Name</label></th>
                    <td>
                        <input type="text" id="waicb_bot_name" name="waicb_bot_name"
                            value="<?php echo esc_attr( get_option( 'waicb_bot_name', 'AI Assistant' ) ); ?>"
                            class="regular-text" placeholder="AI Assistant" />
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_avatar">Bot Avatar (emoji or letter)</label></th>
                    <td>
                        <input type="text" id="waicb_avatar" name="waicb_avatar"
                            value="<?php echo esc_attr( get_option( 'waicb_avatar', '🤖' ) ); ?>"
                            class="small-text" placeholder="🤖" maxlength="4" />
                        <p class="description">Emoji or 1-2 letters shown in the chat button and bot messages.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_welcome_message">Welcome Message</label></th>
                    <td>
                        <input type="text" id="waicb_welcome_message" name="waicb_welcome_message"
                            value="<?php echo esc_attr( get_option( 'waicb_welcome_message', 'Hi! How can I help you today?' ) ); ?>"
                            class="large-text" />
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_system_prompt">Bot Instructions</label></th>
                    <td>
                        <textarea id="waicb_system_prompt" name="waicb_system_prompt" rows="5" class="large-text"><?php echo esc_textarea( get_option( 'waicb_system_prompt', 'You are a helpful AI assistant on a WordPress website. Answer visitor questions clearly and concisely. Be friendly and professional. If you don\'t know something specific about this website, say so honestly and suggest they contact the site owner directly.' ) ); ?></textarea>
                        <p class="description">Tell the bot what it should know about your business and how to respond.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_primary_color">Chat Color</label></th>
                    <td>
                        <input type="color" id="waicb_primary_color" name="waicb_primary_color"
                            value="<?php echo esc_attr( get_option( 'waicb_primary_color', '#2271b1' ) ); ?>" />
                        <p class="description">Header and send button color.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="waicb_position">Widget Position</label></th>
                    <td>
                        <select id="waicb_position" name="waicb_position">
                            <option value="right" <?php selected( get_option( 'waicb_position', 'right' ), 'right' ); ?>>Bottom Right</option>
                            <option value="left"  <?php selected( get_option( 'waicb_position', 'right' ), 'left' ); ?>>Bottom Left</option>
                        </select>
                    </td>
                </tr>
            </table>

            <?php submit_button( 'Save Settings' ); ?>
        </form>

        <hr>
        <h2>📊 Today's Usage</h2>
        <?php if ( empty( $today_usage ) ) : ?>
            <p style="color:#646970;">No chat messages today yet.</p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="max-width:600px;">
                <thead><tr><th>Model</th><th>Messages</th><th>Daily Limit</th><th>Remaining</th></tr></thead>
                <tbody>
                    <?php foreach ( $today_usage as $mid => $count ) :
                        $limit     = isset( $known_limits[ $mid ] ) ? $known_limits[ $mid ]['rpd'] : null;
                        $remaining = $limit ? max( 0, $limit - $count ) : '—';
                        $color     = $limit ? ( ( $count / $limit ) >= 0.9 ? '#d63638' : ( ( $count / $limit ) >= 0.6 ? '#dba617' : '#00a32a' ) ) : '#646970';
                        ?>
                        <tr>
                            <td><code><?php echo esc_html( $mid ); ?></code></td>
                            <td><?php echo esc_html( $count ); ?></td>
                            <td><?php echo $limit ? esc_html( $limit ) : '—'; ?></td>
                            <td style="color:<?php echo esc_attr( $color ); ?>;font-weight:600;"><?php echo esc_html( $remaining ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="button" id="waicb-reset-btn" class="button">🔄 Reset Counter</button></p>
        <?php endif; ?>

        <hr>
        <h2>🔌 Test API Connection</h2>
        <button type="button" id="waicb-test-btn" class="button button-secondary">Test Connection & List Models</button>
        <div id="waicb-test-loading" style="display:none;margin-top:8px;"><span class="spinner is-active" style="float:none;margin:0 5px 0 0;"></span></div>
        <div id="waicb-test-result" style="margin-top:12px;display:none;"></div>

        <hr>
        <p>Built by <strong>Vaibhav Kumar</strong> — WordPress &amp; AI Integration Developer.
        <a href="https://www.upwork.com/freelancers/vaibhavkumar" target="_blank">Upwork Profile</a></p>
    </div>

    <script>
    jQuery(document).ready(function($) {
        $('#waicb-test-btn').on('click', function() {
            var key = $('#waicb_gemini_api_key').val().trim();
            if (!key) { alert('Enter your API key first.'); return; }
            $(this).prop('disabled', true);
            $('#waicb-test-loading').show();
            $('#waicb-test-result').hide().html('');
            $.ajax({
                url: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                method: 'POST',
                data: { action: 'waicb_test_connection', nonce: '<?php echo esc_js( wp_create_nonce( 'waicb_test_nonce' ) ); ?>', api_key: key },
                success: function(r) {
                    if (r.success) {
                        var html = '<div style="background:#d1fae5;border-left:4px solid #10b981;padding:10px 14px;margin-bottom:10px;"><strong>✅ ' + r.data.models.length + ' models found</strong></div>';
                        html += '<table class="wp-list-table widefat fixed striped" style="max-width:600px;"><thead><tr><th>Model ID</th><th>Name</th><th></th></tr></thead><tbody>';
                        $.each(r.data.models, function(i, m) {
                            html += '<tr><td><code>' + m.id + '</code></td><td>' + m.display + '</td><td><button type="button" class="button button-small waicb-use-model" data-model="' + m.id + '">✓ Use</button></td></tr>';
                        });
                        html += '</tbody></table>';
                        $('#waicb-test-result').html(html).show();
                    } else {
                        $('#waicb-test-result').html('<div style="background:#fee2e2;border-left:4px solid #ef4444;padding:10px 14px;">❌ ' + r.data.message + '</div>').show();
                    }
                },
                complete: function() { $('#waicb-test-btn').prop('disabled', false); $('#waicb-test-loading').hide(); }
            });
        });

        $(document).on('click', '.waicb-use-model', function() {
            $('#waicb_gemini_custom_model').val($(this).data('model'));
            $(this).text('✅ Selected').prop('disabled', true);
            $('html,body').animate({scrollTop:0}, 400);
        });

        $('#waicb-reset-btn').on('click', function() {
            if (!confirm('Reset today\'s counter?')) return;
            $.ajax({
                url: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                method: 'POST',
                data: { action: 'waicb_reset_usage', nonce: '<?php echo esc_js( wp_create_nonce( 'waicb_reset_nonce' ) ); ?>' },
                success: function() { location.reload(); }
            });
        });
    });
    </script>
    <?php
}
