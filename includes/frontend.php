<?php
if (!defined('ABSPATH')) {
    exit;
}

add_filter('the_content', 'xiazhi_postchat_add_content_markers');
add_action('zib_single_box_content_before', 'xiazhi_postchat_render_zibll_summary_anchor', 0);
add_action('zib_posts_content_before', 'xiazhi_postchat_render_zibll_summary_anchor', 0);
add_action('wp_enqueue_scripts', 'xiazhi_postchat_enqueue_frontend_scripts');

function xiazhi_postchat_add_content_markers($content)
{
    if (is_singular('post') && in_the_loop() && get_the_ID() === get_queried_object_id() && !xiazhi_postchat_is_zibll_single_content()) {
        return '<!-- @xiazhi_postchat_postcontent start -->' . $content . '<!-- @xiazhi_postchat_postcontent end -->';
    }

    return $content;
}

function xiazhi_postchat_is_zibll_single_content()
{
    return function_exists('zib_single_box_content');
}

function xiazhi_postchat_render_zibll_summary_anchor($post = null)
{
    static $rendered = false;

    if ($rendered) {
        return;
    }

    if (!$post || !is_object($post)) {
        global $post;
    }

    if (!is_singular('post') || empty($post->ID) || (int) $post->ID !== (int) get_queried_object_id()) {
        return;
    }

    $options = xiazhi_postchat_get_options();
    if (empty($options['enable_summary'])) {
        return;
    }

    $rendered = true;

    echo '<div id="xiazhi-postchat-summary-anchor" class="xiazhi-postchat-summary-anchor"></div>';
}

function xiazhi_postchat_enqueue_frontend_scripts()
{
    $options = xiazhi_postchat_get_options();

    $enable_summary = !empty($options['enable_summary']);

    if (!$enable_summary || !is_singular('post')) {
        return;
    }

    wp_enqueue_style(
        'xiazhi-postchat-summary-style',
        XIAZHI_POSTCHAT_URL . 'assets/css/tianli_gpt.css',
        array(),
        XIAZHI_POSTCHAT_VERSION
    );

    wp_enqueue_script(
        'xiazhi-postchat-main',
        XIAZHI_POSTCHAT_URL . 'assets/js/tianli_gpt.min.js',
        array(),
        XIAZHI_POSTCHAT_VERSION,
        true
    );

    $summary     = '';
    $token_usage = array();
    $empty_text  = '摘要暂未生成，请检查 OpenAI 接口配置后更新文章。';
    $post_ID     = 0;
    $can_regen   = false;

    if (is_single()) {
        global $post;
        if ($post) {
            $post_ID = (int) $post->ID;
            $summary = get_post_meta($post->ID, '_xiazhi_postchat_summary', true);
            $usage   = get_post_meta($post->ID, '_xiazhi_postchat_summary_usage', true);
            if (is_array($usage)) {
                $token_usage = array(
                    'prompt_tokens'     => max(0, (int) ($usage['prompt_tokens'] ?? 0)),
                    'completion_tokens' => max(0, (int) ($usage['completion_tokens'] ?? 0)),
                    'total_tokens'      => max(0, (int) ($usage['total_tokens'] ?? 0)),
                );
            }

            if ($summary === '' && function_exists('xiazhi_postchat_should_enable_listener') && xiazhi_postchat_should_enable_listener()) {
                xiazhi_postchat_schedule_summary_generation($post->ID, $post, 10);
                $empty_text = '摘要正在生成中，请稍后刷新查看。';
            }

            $can_regen = current_user_can('manage_options') && current_user_can('edit_post', $post_ID);
        }

        if ($summary === '' && function_exists('xiazhi_postchat_should_enable_listener') && xiazhi_postchat_should_enable_listener()) {
            $empty_text = '摘要正在生成中，请稍后刷新查看。';
        } elseif (empty($options['private_summary'])) {
            $empty_text = '请在后台开启“私有化摘要”，并更新文章生成摘要。';
        } elseif (empty($options['openai_api_key']) || xiazhi_postchat_get_openai_model() === '') {
            $empty_text = '请先配置 OpenAI API Key 和模型，然后更新文章生成摘要。';
        }
    } else {
        $empty_text = '文章摘要仅在文章详情页显示。';
    }

    $post_selector = (string) $options['post_selector'];
    if ($post_selector === '@xiazhi_postchat_postcontent' && xiazhi_postchat_is_zibll_single_content()) {
        $post_selector = '#xiazhi-postchat-summary-anchor';
    }

    $regenerate_config = array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'postId'  => 0,
        'nonce'   => '',
    );

    if ($can_regen && $post_ID) {
        $regenerate_config['postId'] = $post_ID;
        $regenerate_config['nonce']  = wp_create_nonce('xiazhi_postchat_regenerate_summary_' . $post_ID);
    }

    $inline = 'let tianliGPT_postSelector = ' . wp_json_encode($post_selector, JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_Title = ' . wp_json_encode((string) $options['summary_title'], JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_postURL = ' . wp_json_encode((string) $options['post_url'], JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_wordLimit = ' . wp_json_encode((string) $options['word_limit'], JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_typingAnimate = ' . (!empty($options['typing_animate']) ? 'true' : 'false') . ';
        let tianliGPT_ui = ' . wp_json_encode((string) ($options['summary_ui'] ?? 'default'), JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_summary = ' . wp_json_encode((string) $summary, JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_showTokens = ' . (!empty($options['show_summary_tokens']) ? 'true' : 'false') . ';
        let tianliGPT_tokenUsage = ' . wp_json_encode($token_usage, JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_canRegenerate = ' . ($can_regen ? 'true' : 'false') . ';
        let tianliGPT_regenerate = ' . wp_json_encode($regenerate_config, JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_emptyText = ' . wp_json_encode($empty_text, JSON_UNESCAPED_UNICODE) . ';
        let tianliGPT_Name = ' . wp_json_encode((string) $options['tianli_gpt_name'], JSON_UNESCAPED_UNICODE) . ';
        var postChatConfig = ' . wp_json_encode(array(
            'beginningText' => $options['beginning_text'],
        ), JSON_UNESCAPED_UNICODE) . ';';

    wp_add_inline_script('xiazhi-postchat-main', $inline, 'before');
}
