<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('xiazhi_postchat_add_summary_event', 'xiazhi_postchat_add_article_summary', 10, 3);
add_action('wp_insert_post', 'xiazhi_postchat_article_publish_listener', 20, 3);
add_action('init', 'xiazhi_postchat_register_runtime_hooks');
add_action('xiazhi_postchat_maintenance_cleanup', 'xiazhi_postchat_maintenance_cleanup');

function xiazhi_postchat_should_enable_listener()
{
    $options = xiazhi_postchat_get_options();

    return (
        !empty($options['enable_summary'])
        && !empty($options['private_summary'])
        && !empty($options['openai_api_key'])
        && xiazhi_postchat_get_openai_model() !== ''
    );
}

function xiazhi_postchat_article_publish_listener($post_ID, $post, $update)
{
    static $is_processing = array();

    if (!empty($GLOBALS['xiazhi_postchat_updating_excerpt'])) {
        return;
    }

    if (!empty($is_processing[$post_ID])) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (wp_is_post_revision($post_ID) || wp_is_post_autosave($post_ID)) {
        return;
    }

    if (!xiazhi_postchat_should_enable_listener()) {
        return;
    }

    if ($post->post_status !== 'publish' || $post->post_type !== 'post') {
        return;
    }

    $is_processing[$post_ID] = true;

    try {
        $content_hash     = md5($post->post_content . $post->post_title);
        $stored_hash      = get_post_meta($post_ID, '_xiazhi_postchat_content_hash', true);
        $existing_summary = get_post_meta($post_ID, '_xiazhi_postchat_summary', true);

        if ($existing_summary !== '' && $content_hash === $stored_hash) {
            xiazhi_postchat_log('文章内容未变化，跳过摘要生成', array('post_id' => $post_ID));
            return;
        }

        $scheduled = xiazhi_postchat_schedule_summary_generation($post_ID, $post, 5, $content_hash);

        if ($scheduled) {
            xiazhi_postchat_log('已安排异步任务生成摘要', array('post_id' => $post_ID));
        } else {
            xiazhi_postchat_log('安排异步任务失败', array('post_id' => $post_ID));
        }
    } finally {
        $is_processing[$post_ID] = false;
    }
}

function xiazhi_postchat_schedule_summary_generation($post_ID, $post = null, $delay = 5, $content_hash = '', $force = false)
{
    $post_ID = (int) $post_ID;
    $post    = $post ?: get_post($post_ID);

    if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'post') {
        xiazhi_postchat_log('加入摘要队列失败：文章不存在或不是已发布文章', array('post_id' => $post_ID));
        return false;
    }

    if ($content_hash === '') {
        $content_hash = md5($post->post_content . $post->post_title);
    }

    $force_int = $force ? 1 : 0;
    if ($force_int) {
        xiazhi_postchat_clear_pending_summary_events($post_ID);
    }

    if (xiazhi_postchat_has_pending_summary_event($post_ID, $force_int ? '' : $content_hash, $force_int)) {
        return true;
    }

    update_post_meta($post_ID, '_xiazhi_postchat_pending_hash', $content_hash);

    $args = array($post_ID, $content_hash, $force_int);
    $scheduled = (bool) wp_schedule_single_event(time() + max(1, (int) $delay), 'xiazhi_postchat_add_summary_event', $args);

    if ($scheduled) {
        xiazhi_postchat_log('摘要任务已加入队列', array(
            'post_id' => $post_ID,
            'delay'   => max(1, (int) $delay),
            'force'   => $force_int,
        ));
    } else {
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
    }

    return $scheduled;
}

function xiazhi_postchat_has_pending_summary_event($post_ID, $content_hash = '', $force = 0)
{
    $crons   = _get_cron_array();
    $post_ID = (int) $post_ID;
    $force   = (int) $force;

    if (empty($crons)) {
        return false;
    }

    foreach ($crons as $cron) {
        if (empty($cron['xiazhi_postchat_add_summary_event'])) {
            continue;
        }

        foreach ($cron['xiazhi_postchat_add_summary_event'] as $event) {
            $args = isset($event['args']) && is_array($event['args']) ? $event['args'] : array();
            if ((int) ($args[0] ?? 0) !== $post_ID) {
                continue;
            }

            $event_hash  = (string) ($args[1] ?? '');
            $event_force = (int) ($args[2] ?? 0);

            if ($force && $event_force) {
                return true;
            }

            if (!$force && !$event_force && ($content_hash === '' || $event_hash === $content_hash)) {
                return true;
            }
        }
    }

    return false;
}

function xiazhi_postchat_clear_pending_summary_events($post_ID)
{
    $crons    = _get_cron_array();
    $post_ID  = (int) $post_ID;
    $modified = false;

    if (empty($crons)) {
        return;
    }

    foreach ($crons as $timestamp => $cron) {
        if (empty($cron['xiazhi_postchat_add_summary_event'])) {
            continue;
        }

        foreach ($cron['xiazhi_postchat_add_summary_event'] as $key => $event) {
            $args = isset($event['args']) && is_array($event['args']) ? $event['args'] : array();
            if ((int) ($args[0] ?? 0) === $post_ID) {
                unset($crons[$timestamp]['xiazhi_postchat_add_summary_event'][$key]);
                $modified = true;
            }
        }

        if (empty($crons[$timestamp]['xiazhi_postchat_add_summary_event'])) {
            unset($crons[$timestamp]['xiazhi_postchat_add_summary_event']);
        }

        if (empty($crons[$timestamp])) {
            unset($crons[$timestamp]);
        }
    }

    if ($modified) {
        _set_cron_array($crons);
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
    }
}

function xiazhi_postchat_add_article_summary($post_ID, $content_hash = '', $force = 0)
{
    static $is_updating = false;

    if ($is_updating) {
        return;
    }

    if (!xiazhi_postchat_should_enable_listener()) {
        xiazhi_postchat_log('未满足摘要生成条件，已跳过', array('post_id' => $post_ID));
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
        return;
    }

    $post = get_post($post_ID);
    if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'post') {
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
        return;
    }

    if (!$force && $content_hash !== '') {
        $current_hash = md5($post->post_content . $post->post_title);
        if ($content_hash !== $current_hash) {
            xiazhi_postchat_log('队列任务内容已过期，跳过摘要生成', array('post_id' => $post_ID));
            delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
            return;
        }

        $stored_hash      = get_post_meta($post_ID, '_xiazhi_postchat_content_hash', true);
        $existing_summary = get_post_meta($post_ID, '_xiazhi_postchat_summary', true);
        if ($existing_summary !== '' && $content_hash === $stored_hash) {
            xiazhi_postchat_log('内容哈希未变化，跳过摘要生成', array('post_id' => $post_ID));
            delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
            return;
        }
    }

    $lock_key = 'xiazhi_postchat_generating_' . (int) $post_ID;
    if (get_transient($lock_key)) {
        xiazhi_postchat_log('摘要正在生成中，跳过重复任务', array('post_id' => $post_ID));
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
        return;
    }

    set_transient($lock_key, 1, 10 * MINUTE_IN_SECONDS);

    $is_updating = true;

    try {
        xiazhi_postchat_generate_and_save_summary($post_ID, $content_hash);
    } finally {
        delete_transient($lock_key);
        delete_post_meta($post_ID, '_xiazhi_postchat_pending_hash');
        $is_updating = false;
    }
}

function xiazhi_postchat_generate_and_save_summary($post_ID, $content_hash = '')
{
    $post = get_post($post_ID);
    if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'post') {
        xiazhi_postchat_log('摘要生成失败：文章不存在或不是已发布文章', array('post_id' => $post_ID));
        return new WP_Error('invalid_post', '文章不存在或不是已发布文章。');
    }

    xiazhi_postchat_log('开始生成文章摘要', array('post_id' => $post_ID));

    update_post_meta($post_ID, '_xiazhi_postchat_generation_started_at', time());

    $title          = get_the_title($post_ID);
    $permalink      = get_permalink($post_ID);
    $summary_result = xiazhi_postchat_get_summary_from_openai($title, $post->post_content, $permalink);

    if ($summary_result === false) {
        xiazhi_postchat_log('获取摘要失败，处理终止', array('post_id' => $post_ID));
        delete_post_meta($post_ID, '_xiazhi_postchat_generation_started_at');
        return new WP_Error('summary_failed', '摘要生成失败，请检查 OpenAI 接口配置或稍后重试。');
    }

    if (is_array($summary_result)) {
        $summary = (string) ($summary_result['summary'] ?? '');
        $usage   = isset($summary_result['usage']) && is_array($summary_result['usage']) ? $summary_result['usage'] : array();
    } else {
        $summary = (string) $summary_result;
        $usage   = array();
    }

    if ($summary === '') {
        delete_post_meta($post_ID, '_xiazhi_postchat_generation_started_at');
        return new WP_Error('empty_summary', '模型返回了空摘要。');
    }

    update_post_meta($post_ID, '_xiazhi_postchat_content_hash', $content_hash !== '' ? $content_hash : md5($post->post_content . $title));
    update_post_meta($post_ID, '_xiazhi_postchat_summary', $summary);

    if (!empty($usage)) {
        update_post_meta($post_ID, '_xiazhi_postchat_summary_usage', $usage);
    } else {
        delete_post_meta($post_ID, '_xiazhi_postchat_summary_usage');
    }

    $result = xiazhi_postchat_update_post_excerpt_without_modified_time($post_ID, $summary);

    if (!$result) {
        xiazhi_postchat_log('更新文章摘要失败', array(
            'post_id' => $post_ID,
            'error'   => '数据库更新 post_excerpt 失败',
        ));
        delete_post_meta($post_ID, '_xiazhi_postchat_generation_started_at');
        return new WP_Error('excerpt_update_failed', '更新文章摘要失败。');
    }

    xiazhi_postchat_log('已成功为文章添加摘要', array('post_id' => $post_ID));
    delete_post_meta($post_ID, '_xiazhi_postchat_generation_started_at');

    return array(
        'summary' => $summary,
        'usage'   => $usage,
    );
}

function xiazhi_postchat_update_post_excerpt_without_modified_time($post_ID, $summary)
{
    global $wpdb;

    $post_ID = (int) $post_ID;
    $summary = (string) $summary;

    if (!$post_ID) {
        return false;
    }

    $result = $wpdb->update(
        $wpdb->posts,
        array('post_excerpt' => $summary),
        array('ID' => $post_ID),
        array('%s'),
        array('%d')
    );

    if ($result === false) {
        return false;
    }

    clean_post_cache($post_ID);

    return true;
}

function xiazhi_postchat_register_runtime_hooks()
{
    if (xiazhi_postchat_should_enable_listener()) {
        if (!wp_next_scheduled('xiazhi_postchat_maintenance_cleanup')) {
            wp_schedule_event(time(), 'daily', 'xiazhi_postchat_maintenance_cleanup');
        }

        return;
    }

    xiazhi_postchat_unschedule_hook('xiazhi_postchat_add_summary_event');
    xiazhi_postchat_unschedule_hook('xiazhi_postchat_maintenance_cleanup');
}

function xiazhi_postchat_maintenance_cleanup()
{
    $crons    = _get_cron_array();
    $now      = time();
    $modified = false;

    if (empty($crons)) {
        return;
    }

    foreach ($crons as $timestamp => $cron) {
        if ($timestamp < ($now - DAY_IN_SECONDS) && isset($cron['xiazhi_postchat_add_summary_event'])) {
            unset($crons[$timestamp]['xiazhi_postchat_add_summary_event']);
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
