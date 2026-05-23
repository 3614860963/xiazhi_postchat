<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_xiazhi_postchat_fetch_models', 'xiazhi_postchat_ajax_fetch_models');
add_action('wp_ajax_xiazhi_postchat_regenerate_summary', 'xiazhi_postchat_ajax_regenerate_summary');

function xiazhi_postchat_ajax_fetch_models()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => '权限不足。'), 403);
    }

    check_ajax_referer('xiazhi_postchat_fetch_models', 'nonce');

    $base_url     = isset($_POST['base_url']) ? sanitize_text_field(wp_unslash($_POST['base_url'])) : '';
    $api_key      = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
    $organization = isset($_POST['organization']) ? sanitize_text_field(wp_unslash($_POST['organization'])) : '';

    $models = xiazhi_postchat_fetch_openai_models($base_url, $api_key, $organization, false);
    if (is_wp_error($models)) {
        wp_send_json_error(array('message' => $models->get_error_message()), 400);
    }

    update_option(XIAZHI_POSTCHAT_MODELS_CACHE_KEY, array(
        'base_url'   => xiazhi_postchat_normalize_base_url($base_url, false),
        'models'     => $models,
        'updated_at' => time(),
    ), false);

    $options = xiazhi_postchat_get_options();
    if (!empty($models) && empty($options['openai_model']) && empty($options['openai_model_custom'])) {
        $options['openai_model'] = $models[0];
        update_option(XIAZHI_POSTCHAT_OPTION_KEY, $options, false);
        xiazhi_postchat_reset_options_cache();
    }

    wp_send_json_success(array(
        'message' => '获取成功，共 ' . count($models) . ' 个模型。',
        'models'  => array_map(static function ($model) {
            return array(
                'id'   => $model,
                'text' => $model,
            );
        }, $models),
    ));
}

function xiazhi_postchat_ajax_regenerate_summary()
{
    $post_ID = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;

    if (!$post_ID || !current_user_can('manage_options') || !current_user_can('edit_post', $post_ID)) {
        wp_send_json_error(array('message' => '权限不足。'), 403);
    }

    check_ajax_referer('xiazhi_postchat_regenerate_summary_' . $post_ID, 'nonce');

    if (!function_exists('xiazhi_postchat_should_enable_listener') || !xiazhi_postchat_should_enable_listener()) {
        wp_send_json_error(array('message' => '请先确认已开启私有化摘要，并配置 OpenAI API Key 和模型。'), 400);
    }

    $post = get_post($post_ID);
    if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'post') {
        wp_send_json_error(array('message' => '文章不存在或不是已发布文章。'), 400);
    }

    xiazhi_postchat_log('管理员请求重新生成摘要', array('post_id' => $post_ID));

    $scheduled = xiazhi_postchat_schedule_summary_generation($post_ID, $post, 3, '', true);
    if (!$scheduled) {
        wp_send_json_error(array('message' => '加入生成队列失败，请稍后重试。'), 400);
    }

    wp_send_json_success(array(
        'message' => '已加入重新生成队列，请稍后手动刷新页面查看。',
    ));
}
