<?php
if (!defined('ABSPATH')) {
    exit;
}

function xiazhi_postchat_get_recommended_summary_prompt()
{
    return "你是一名专业的中文博客文章摘要编辑，负责为网站前台生成可直接展示的文章摘要。\n\n请严格遵守以下规则：\n1. 只基于用户提供的标题、链接和正文进行总结，不得编造作者、数据、结论或正文中不存在的信息。\n2. 优先提炼文章的核心主题、关键观点、主要过程、结论或实用价值，过滤导航、广告、版权声明、无关闲聊和重复内容。\n3. 使用自然、简洁、准确的中文表达，适合显示在文章顶部给读者快速了解内容。\n4. 输出一段完整摘要，建议 80-140 个中文字符，最多 3 句话；不要分点，不要 Markdown，不要标题，不要引号。\n5. 避免空泛套话，例如“本文主要讲述了很多内容”；要具体说明文章到底讲了什么。\n6. 如果正文信息不足或字数很少，请给出温和提示，说明内容较短，读者可以直接阅读全文。";
}

function xiazhi_postchat_get_default_options()
{
    return array(
        'enable_summary'           => true,
        'private_summary'          => false,
        'post_selector'            => '#xiazhi-postchat-summary-anchor',
        'summary_title'            => '文章摘要',
        'summary_ui'               => 'default',
        'show_summary_tokens'      => false,
        'post_url'                 => '*',
        'word_limit'               => '1000',
        'typing_animate'           => true,
        'beginning_text'           => '这篇文章介绍了',
        'tianli_gpt_name'          => 'AI生成',
        'openai_base_url'          => 'https://api.openai.com/v1',
        'openai_api_key'           => '',
        'openai_organization'      => '',
        'openai_model'             => '',
        'openai_model_custom'      => '',
        'openai_temperature'       => '0.4',
        'openai_max_tokens'        => 500,
        'openai_timeout'           => 60,
        'summary_prompt'           => xiazhi_postchat_get_recommended_summary_prompt(),
        'debug_log'                => false,
    );
}

function xiazhi_postchat_get_options($force = false)
{
    static $options = null;

    if ($force || $options === null) {
        $saved   = get_option(XIAZHI_POSTCHAT_OPTION_KEY, array());
        $saved   = is_array($saved) ? $saved : array();
        $options = wp_parse_args($saved, xiazhi_postchat_get_default_options());

        unset($options['summary_user_prompt']);
    }

    return $options;
}

function xiazhi_postchat_reset_options_cache()
{
    xiazhi_postchat_get_options(true);
}

function xiazhi_postchat_detect_log_status($message)
{
    $message = (string) $message;

    if (
        strpos($message, '失败') !== false
        || strpos($message, '错误') !== false
        || strpos($message, '未配置') !== false
        || strpos($message, '没有可用内容') !== false
        || strpos($message, '未满足') !== false
    ) {
        return 'error';
    }

    if (strpos($message, '成功') !== false || strpos($message, '已成功') !== false) {
        return 'success';
    }

    if (strpos($message, '队列') !== false || strpos($message, '安排') !== false) {
        return 'queued';
    }

    if (strpos($message, '跳过') !== false || strpos($message, '未变化') !== false) {
        return 'skipped';
    }

    return 'info';
}

function xiazhi_postchat_get_option($key, $default = false)
{
    $options = xiazhi_postchat_get_options();
    return array_key_exists($key, $options) ? $options[$key] : $default;
}

function xiazhi_postchat_activate()
{
    $defaults = xiazhi_postchat_get_default_options();
    $saved    = get_option(XIAZHI_POSTCHAT_OPTION_KEY, array());

    if (!is_array($saved) || empty($saved)) {
        add_option(XIAZHI_POSTCHAT_OPTION_KEY, $defaults, '', false);
        return;
    }

    update_option(XIAZHI_POSTCHAT_OPTION_KEY, wp_parse_args($saved, $defaults));
}

function xiazhi_postchat_log($message, $data = null)
{
    xiazhi_postchat_add_summary_log($message, $data, xiazhi_postchat_detect_log_status($message));

    if (!defined('WP_DEBUG') || !WP_DEBUG || !xiazhi_postchat_get_option('debug_log', false)) {
        return;
    }

    $log_message = 'Xiazhi PostChat: ' . $message;

    if ($data !== null) {
        $log_message .= ' - ' . (is_scalar($data) ? (string) $data : wp_json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) {
        return;
    }

    $debug_log_path = WP_CONTENT_DIR . '/debug.log';
    if (is_string(WP_DEBUG_LOG) && WP_DEBUG_LOG !== '1') {
        $debug_log_path = WP_DEBUG_LOG;
    }

    @file_put_contents($debug_log_path, '[' . gmdate('Y-m-d H:i:s') . '] ' . $log_message . "\n", FILE_APPEND);
}

function xiazhi_postchat_add_summary_log($message, $data = null, $level = 'info')
{
    $logs = get_option(XIAZHI_POSTCHAT_SUMMARY_LOGS_KEY, array());
    $logs = is_array($logs) ? $logs : array();

    $data = is_array($data) ? $data : ($data !== null ? array('message' => (string) $data) : array());
    $data = xiazhi_postchat_normalize_log_data($data);

    $logs[] = array(
        'time'    => current_time('timestamp'),
        'level'   => sanitize_key($level),
        'status'  => sanitize_key($level),
        'message' => sanitize_text_field((string) $message),
        'post_id' => isset($data['post_id']) ? absint($data['post_id']) : 0,
        'data'    => $data,
    );

    if (count($logs) > 200) {
        $logs = array_slice($logs, -200);
    }

    update_option(XIAZHI_POSTCHAT_SUMMARY_LOGS_KEY, $logs, false);
}

function xiazhi_postchat_normalize_log_data($data)
{
    if (!is_array($data)) {
        return array();
    }

    $normalized = array();
    foreach ($data as $key => $value) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            continue;
        }

        if (is_scalar($value) || $value === null) {
            $normalized[$key] = xiazhi_postchat_limit_text(wp_strip_all_tags((string) $value), 800);
            continue;
        }

        $normalized[$key] = xiazhi_postchat_limit_text(wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 800);
    }

    return $normalized;
}

function xiazhi_postchat_get_summary_logs($limit = 100)
{
    $logs = get_option(XIAZHI_POSTCHAT_SUMMARY_LOGS_KEY, array());
    $logs = is_array($logs) ? $logs : array();
    $logs = array_reverse($logs);

    return array_slice($logs, 0, max(1, (int) $limit));
}

function xiazhi_postchat_clear_summary_logs()
{
    delete_option(XIAZHI_POSTCHAT_SUMMARY_LOGS_KEY);
}

function xiazhi_postchat_clean_text($content, $limit = 1000)
{
    if ($content === '' || $content === null) {
        return '';
    }

    $content = xiazhi_postchat_strip_code_block_regions($content);
    $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $content = preg_replace('/<!--\s*wp:(.*?)-->/', '', $content);
    $content = preg_replace('/<!--\s*\/wp:(.*?)-->/', '', $content);
    $content = preg_replace('/<!--(.*?)-->/', '', $content);
    $content = strip_shortcodes($content);
    $content = str_replace(array('</p>', '</h1>', '</h2>', '</h3>', '</h4>', '</h5>', '</h6>', '<br>', '<br />'), "\n", $content);
    $content = wp_strip_all_tags($content, true);
    $content = urldecode($content);
    $content = preg_replace('/\s+/', ' ', $content);
    $content = trim($content);
    $content = preg_replace('/[^\p{L}\p{N}\p{P}\p{Z}]/u', '', $content);
    $content = str_replace(array('<', '>', '&lt;', '&gt;', '&amp;', '&quot;', '&#039;'), '', $content);

    return xiazhi_postchat_limit_text($content, $limit);
}

function xiazhi_postchat_text_length($content)
{
    $content = (string) $content;

    if (function_exists('mb_strlen')) {
        return mb_strlen($content, 'UTF-8');
    }

    if (function_exists('preg_match_all')) {
        return preg_match_all('/./us', $content, $matches);
    }

    return strlen($content);
}

function xiazhi_postchat_limit_text($content, $limit)
{
    $content = trim((string) $content);
    $limit   = max(0, (int) $limit);

    if ($limit <= 0 || $content === '') {
        return $content;
    }

    if (xiazhi_postchat_text_length($content) <= $limit) {
        return $content;
    }

    $suffix       = '...';
    $suffix_len   = strlen($suffix);
    $slice_length = max(1, $limit - $suffix_len);

    if (function_exists('mb_substr')) {
        return rtrim(mb_substr($content, 0, $slice_length, 'UTF-8')) . $suffix;
    }

    if (function_exists('preg_match_all') && preg_match_all('/./us', $content, $matches)) {
        return rtrim(implode('', array_slice($matches[0], 0, $slice_length))) . $suffix;
    }

    return rtrim(substr($content, 0, $slice_length)) . $suffix;
}

function xiazhi_postchat_substr_text($content, $start, $length)
{
    $content = (string) $content;
    $start   = max(0, (int) $start);
    $length  = max(0, (int) $length);

    if ($length <= 0 || $content === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($content, $start, $length, 'UTF-8');
    }

    if (function_exists('preg_match_all') && preg_match_all('/./us', $content, $matches)) {
        return implode('', array_slice($matches[0], $start, $length));
    }

    return substr($content, $start, $length);
}

function xiazhi_postchat_sample_long_text($content, $limit)
{
    $content = trim((string) $content);
    $limit   = max(0, (int) $limit);
    $length  = xiazhi_postchat_text_length($content);

    if ($limit <= 0 || $content === '' || $length <= $limit) {
        return $content;
    }

    if ($limit < 300) {
        return xiazhi_postchat_limit_text($content, $limit);
    }

    $separator      = "\n\n[中间内容节选]\n";
    $end_separator  = "\n\n[结尾内容节选]\n";
    $separator_size = xiazhi_postchat_text_length($separator . $end_separator);
    $available      = max(60, $limit - $separator_size);
    $head_len       = (int) floor($available * 0.45);
    $middle_len     = (int) floor($available * 0.25);
    $tail_len       = max(1, $available - $head_len - $middle_len);

    $middle_start = max($head_len, (int) floor(($length - $middle_len) / 2));
    $tail_start   = max(0, $length - $tail_len);

    $sample = rtrim(xiazhi_postchat_substr_text($content, 0, $head_len))
        . $separator
        . trim(xiazhi_postchat_substr_text($content, $middle_start, $middle_len))
        . $end_separator
        . ltrim(xiazhi_postchat_substr_text($content, $tail_start, $tail_len));

    return xiazhi_postchat_limit_text($sample, $limit);
}

function xiazhi_postchat_strip_code_block_regions($content)
{
    if ($content === '' || $content === null) {
        return '';
    }

    $gutenberg_block_pairs = array(
        array('wp:code', '/wp:code'),
        array('wp:preformatted', '/wp:preformatted'),
        array('wp:syntaxhighlighter/code', '/wp:syntaxhighlighter/code'),
    );

    foreach ($gutenberg_block_pairs as $pair) {
        $open    = preg_quote($pair[0], '/');
        $close   = preg_quote($pair[1], '/');
        $content = preg_replace('/<!--\s*' . $open . '(?:\s[^>]*)?\s*-->.*?<!--\s*' . $close . '\s*-->/s', '', $content);
    }

    $content = preg_replace('/<pre\b[^>]*>.*?<\/pre>/is', '', $content);
    $content = preg_replace('/```[^`\n]*\n.*?```/s', '', $content);
    $content = preg_replace('/\[code(?:\s[^\]]*)?\].*?\[\/code\]/is', '', $content);
    $content = preg_replace('/\[sourcecode(?:\s[^\]]*)?\].*?\[\/sourcecode\]/is', '', $content);

    return $content;
}

function xiazhi_postchat_normalize_base_url($base_url = '', $use_saved_fallback = true)
{
    $base_url = $base_url !== '' ? $base_url : ($use_saved_fallback ? xiazhi_postchat_get_option('openai_base_url', 'https://api.openai.com/v1') : '');
    $base_url = trim((string) $base_url);
    $base_url = untrailingslashit($base_url);

    return esc_url_raw($base_url);
}

function xiazhi_postchat_openai_url($path, $base_url = '')
{
    $base_url = xiazhi_postchat_normalize_base_url($base_url);
    return $base_url . '/' . ltrim($path, '/');
}

function xiazhi_postchat_openai_headers($api_key = '', $organization = '', $use_saved_fallback = true)
{
    $api_key      = $api_key !== '' ? $api_key : ($use_saved_fallback ? xiazhi_postchat_get_option('openai_api_key', '') : '');
    $organization = $organization !== '' ? $organization : ($use_saved_fallback ? xiazhi_postchat_get_option('openai_organization', '') : '');

    $headers = array(
        'Content-Type' => 'application/json',
    );

    if ($api_key !== '') {
        $headers['Authorization'] = 'Bearer ' . $api_key;
    }

    if ($organization !== '') {
        $headers['OpenAI-Organization'] = $organization;
    }

    return $headers;
}

function xiazhi_postchat_array_is_list($array)
{
    if (!is_array($array)) {
        return false;
    }

    $expected = 0;
    foreach (array_keys($array) as $key) {
        if ($key !== $expected++) {
            return false;
        }
    }

    return true;
}

function xiazhi_postchat_fetch_openai_models($base_url = '', $api_key = '', $organization = '', $use_saved_fallback = true)
{
    $base_url = xiazhi_postchat_normalize_base_url($base_url, $use_saved_fallback);
    $api_key  = $api_key !== '' ? $api_key : ($use_saved_fallback ? xiazhi_postchat_get_option('openai_api_key', '') : '');

    if ($base_url === '') {
        return new WP_Error('missing_base_url', '请先填写 OpenAI API 地址。');
    }

    if ($api_key === '') {
        return new WP_Error('missing_api_key', '请先填写 OpenAI API Key。');
    }

    $response = wp_remote_get(xiazhi_postchat_openai_url('models', $base_url), array(
        'timeout' => max(10, (int) xiazhi_postchat_get_option('openai_timeout', 60)),
        'headers' => xiazhi_postchat_openai_headers($api_key, $organization, $use_saved_fallback),
    ));

    if (is_wp_error($response)) {
        return $response;
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $body        = wp_remote_retrieve_body($response);

    if ($status_code < 200 || $status_code >= 300) {
        return new WP_Error('models_http_error', '模型接口请求失败，HTTP 状态码：' . $status_code . '，响应：' . wp_strip_all_tags($body));
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        return new WP_Error('models_parse_error', '模型接口返回的不是有效 JSON。');
    }

    $items = array();
    if (isset($data['data']) && is_array($data['data'])) {
        $items = $data['data'];
    } elseif (isset($data['models']) && is_array($data['models'])) {
        $items = $data['models'];
    } elseif (xiazhi_postchat_array_is_list($data)) {
        $items = $data;
    }

    $models = array();
    foreach ($items as $item) {
        if (is_array($item)) {
            $id = $item['id'] ?? ($item['name'] ?? '');
        } else {
            $id = is_scalar($item) ? (string) $item : '';
        }

        $id = sanitize_text_field($id);
        if ($id !== '') {
            $models[$id] = $id;
        }
    }

    if (empty($models)) {
        return new WP_Error('models_empty', '模型接口返回成功，但没有解析到模型 ID。');
    }

    natcasesort($models);

    return array_values($models);
}

function xiazhi_postchat_get_cached_models()
{
    $cache = get_option(XIAZHI_POSTCHAT_MODELS_CACHE_KEY, array());

    if (!is_array($cache) || empty($cache['models']) || !is_array($cache['models'])) {
        return array();
    }

    return array_values(array_filter(array_map('sanitize_text_field', $cache['models'])));
}

function xiazhi_postchat_get_openai_model()
{
    $custom = trim((string) xiazhi_postchat_get_option('openai_model_custom', ''));
    if ($custom !== '') {
        return $custom;
    }

    return trim((string) xiazhi_postchat_get_option('openai_model', ''));
}

function xiazhi_postchat_get_adaptive_max_tokens($content_length, $configured_limit)
{
    $configured_limit = max(80, (int) $configured_limit);
    $content_length   = max(0, (int) $content_length);

    if ($content_length <= 300) {
        $adaptive_tokens = 120;
    } elseif ($content_length <= 800) {
        $adaptive_tokens = 180;
    } elseif ($content_length <= 1800) {
        $adaptive_tokens = 260;
    } elseif ($content_length <= 3500) {
        $adaptive_tokens = 360;
    } else {
        $adaptive_tokens = 480;
    }

    return min($configured_limit, $adaptive_tokens);
}

function xiazhi_postchat_get_summary_from_openai($title, $content, $url)
{
    $options       = xiazhi_postchat_get_options();
    $word_limit    = isset($options['word_limit']) ? (int) $options['word_limit'] : 1000;
    $clean_content = xiazhi_postchat_clean_text($content, 0);
    $clean_content = xiazhi_postchat_sample_long_text($clean_content, $word_limit);
    $clean_title   = xiazhi_postchat_clean_text($title, 200);
    $content_len   = xiazhi_postchat_text_length($clean_content);

    if ($content_len < 20) {
        return array(
            'summary' => '这篇文章字数较少，可以直接看文章内容哦',
            'usage'   => array(),
        );
    }

    if (empty($options['openai_api_key'])) {
        xiazhi_postchat_log('OpenAI API Key 未配置，跳过摘要生成');
        return false;
    }

    $model = xiazhi_postchat_get_openai_model();
    if ($model === '') {
        xiazhi_postchat_log('OpenAI 模型未配置，跳过摘要生成');
        return false;
    }

    $user_content = "请根据以下文章信息生成前台展示用中文摘要。\n\n标题：{$clean_title}\n链接：{$url}\n正文：{$clean_content}";
    $messages     = array();

    if (trim((string) ($options['summary_prompt'] ?? '')) !== '') {
        $messages[] = array(
            'role'    => 'system',
            'content' => (string) $options['summary_prompt'],
        );
    }

    $messages[] = array(
        'role'    => 'user',
        'content' => $user_content,
    );

    $body = array(
        'model'       => $model,
        'messages'    => $messages,
        'temperature' => (float) $options['openai_temperature'],
        'max_tokens'  => xiazhi_postchat_get_adaptive_max_tokens($content_len, $options['openai_max_tokens']),
        'stream'      => false,
    );

    $response = wp_remote_post(xiazhi_postchat_openai_url('chat/completions'), array(
        'body'    => wp_json_encode($body),
        'timeout' => max(10, (int) $options['openai_timeout']),
        'headers' => xiazhi_postchat_openai_headers(),
    ));

    if (is_wp_error($response)) {
        xiazhi_postchat_log('OpenAI 摘要请求失败', $response->get_error_message());
        return false;
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $raw_body    = wp_remote_retrieve_body($response);

    if ($status_code < 200 || $status_code >= 300) {
        xiazhi_postchat_log('OpenAI 摘要接口返回错误', array(
            'status_code' => $status_code,
            'body'        => $raw_body,
        ));
        return false;
    }

    $data    = json_decode($raw_body, true);
    $summary = '';

    if (isset($data['choices'][0]['message']['content'])) {
        $summary = $data['choices'][0]['message']['content'];
    } elseif (isset($data['choices'][0]['text'])) {
        $summary = $data['choices'][0]['text'];
    } elseif (isset($data['output_text'])) {
        $summary = $data['output_text'];
    }

    $summary = trim(wp_strip_all_tags((string) $summary));
    $usage   = xiazhi_postchat_normalize_openai_usage($data['usage'] ?? array());

    if ($summary === '') {
        xiazhi_postchat_log('OpenAI 摘要响应中没有可用内容', $raw_body);
        return false;
    }

    if (!empty($options['beginning_text'])) {
        if (preg_match('/^这篇文章[\x{4e00}-\x{9fa5}]{1,2}了/u', $summary)) {
            $summary = preg_replace('/^这篇文章[\x{4e00}-\x{9fa5}]{1,2}了/u', $options['beginning_text'], $summary);
        } elseif (preg_match('/^这篇文章通过/u', $summary)) {
            $summary = preg_replace('/^这篇文章通过/u', $options['beginning_text'] . '通过', $summary);
        }
    }

    return array(
        'summary' => $summary,
        'usage'   => $usage,
    );
}

function xiazhi_postchat_normalize_openai_usage($usage)
{
    if (!is_array($usage)) {
        return array();
    }

    $prompt_tokens     = (int) ($usage['prompt_tokens'] ?? ($usage['input_tokens'] ?? 0));
    $completion_tokens = (int) ($usage['completion_tokens'] ?? ($usage['output_tokens'] ?? 0));
    $total_tokens      = (int) ($usage['total_tokens'] ?? 0);

    if ($total_tokens <= 0 && ($prompt_tokens > 0 || $completion_tokens > 0)) {
        $total_tokens = $prompt_tokens + $completion_tokens;
    }

    return array_filter(array(
        'prompt_tokens'     => max(0, $prompt_tokens),
        'completion_tokens' => max(0, $completion_tokens),
        'total_tokens'      => max(0, $total_tokens),
    ));
}

function xiazhi_postchat_unschedule_hook($hook)
{
    $crons    = _get_cron_array();
    $modified = false;

    if (empty($crons)) {
        return;
    }

    foreach ($crons as $timestamp => $cron) {
        if (isset($cron[$hook])) {
            unset($crons[$timestamp][$hook]);
            if (empty($crons[$timestamp])) {
                unset($crons[$timestamp]);
            }
            $modified = true;
        }
    }

    if ($modified) {
        _set_cron_array($crons);
    }
}

function xiazhi_postchat_deactivation_cleanup()
{
    xiazhi_postchat_unschedule_hook('xiazhi_postchat_add_summary_event');
    xiazhi_postchat_unschedule_hook('xiazhi_postchat_maintenance_cleanup');
}
