<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'xiazhi_postchat_register_logs_menu');
add_action('admin_post_xiazhi_postchat_clear_summary_logs', 'xiazhi_postchat_handle_clear_summary_logs');

function xiazhi_postchat_register_logs_menu()
{
    add_menu_page(
        '夏稚文章摘要日志',
        '文章摘要日志',
        'manage_options',
        'xiazhi-postchat-summary-logs',
        'xiazhi_postchat_render_logs_page',
        'dashicons-list-view',
        59
    );
}

function xiazhi_postchat_handle_clear_summary_logs()
{
    if (!current_user_can('manage_options')) {
        wp_die('权限不足。');
    }

    check_admin_referer('xiazhi_postchat_clear_summary_logs');
    xiazhi_postchat_clear_summary_logs();

    wp_safe_redirect(add_query_arg(array(
        'page'    => 'xiazhi-postchat-summary-logs',
        'cleared' => 1,
    ), admin_url('admin.php')));
    exit;
}

function xiazhi_postchat_get_log_status($message)
{
    return function_exists('xiazhi_postchat_detect_log_status') ? xiazhi_postchat_detect_log_status($message) : 'info';
}

function xiazhi_postchat_get_log_row_status($log)
{
    $allowed = array('success', 'error', 'queued', 'skipped', 'info');
    $status  = isset($log['status']) ? sanitize_key($log['status']) : '';

    if ($status === '' && !empty($log['level'])) {
        $status = sanitize_key($log['level']);
    }

    if (in_array($status, $allowed, true)) {
        return $status;
    }

    return xiazhi_postchat_get_log_status($log['message'] ?? '');
}

function xiazhi_postchat_get_log_status_label($status)
{
    $labels = array(
        'success' => '成功',
        'error'   => '错误',
        'queued'  => '队列',
        'skipped' => '跳过',
        'info'    => '信息',
    );

    return $labels[$status] ?? '信息';
}

function xiazhi_postchat_filter_summary_logs($logs, $status, $keyword, $post_id)
{
    $allowed_statuses = array('success', 'error', 'queued', 'skipped', 'info');
    $status = in_array($status, $allowed_statuses, true) ? $status : '';
    $keyword = trim((string) $keyword);
    $post_id = absint($post_id);
    $keyword_lower = function_exists('mb_strtolower') ? mb_strtolower($keyword, 'UTF-8') : strtolower($keyword);

    return array_values(array_filter($logs, static function ($log) use ($status, $keyword, $keyword_lower, $post_id) {
        $message = (string) ($log['message'] ?? '');
        $log_post_id = isset($log['post_id']) ? absint($log['post_id']) : 0;
        $log_status = xiazhi_postchat_get_log_row_status($log);

        if ($status !== '' && $status !== $log_status) {
            return false;
        }

        if ($post_id && $post_id !== $log_post_id) {
            return false;
        }

        if ($keyword !== '') {
            $haystack = $message . ' ' . $log_status . ' ' . xiazhi_postchat_get_log_status_label($log_status) . ' ' . wp_json_encode($log['data'] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($log_post_id) {
                $haystack .= ' ' . get_the_title($log_post_id) . ' ' . $log_post_id;
            }

            $haystack = wp_strip_all_tags((string) $haystack);
            $haystack_lower = function_exists('mb_strtolower') ? mb_strtolower($haystack, 'UTF-8') : strtolower($haystack);

            if (strpos($haystack_lower, $keyword_lower) === false) {
                return false;
            }
        }

        return true;
    }));
}

function xiazhi_postchat_get_log_stats($logs)
{
    $stats = array(
        'total'   => count($logs),
        'success' => 0,
        'error'   => 0,
        'queued'  => 0,
        'skipped' => 0,
        'latest'  => 0,
    );

    foreach ($logs as $log) {
        $status = xiazhi_postchat_get_log_row_status($log);
        if (isset($stats[$status])) {
            $stats[$status]++;
        }

        if (!empty($log['time'])) {
            $stats['latest'] = max($stats['latest'], (int) $log['time']);
        }
    }

    return $stats;
}

function xiazhi_postchat_render_logs_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $all_logs = xiazhi_postchat_get_summary_logs(200);
    $status   = isset($_GET['log_status']) ? sanitize_key(wp_unslash($_GET['log_status'])) : '';
    $keyword  = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $post_id  = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
    $status   = in_array($status, array('success', 'error', 'queued', 'skipped', 'info'), true) ? $status : '';
    $logs     = xiazhi_postchat_filter_summary_logs($all_logs, $status, $keyword, $post_id);
    $stats    = xiazhi_postchat_get_log_stats($all_logs);
    ?>
    <div class="wrap xiazhi-postchat-logs-wrap">
        <h1 class="wp-heading-inline">摘要日志</h1>
        <a href="<?php echo esc_url(admin_url('admin.php?page=' . XIAZHI_POSTCHAT_OPTION_KEY)); ?>" class="page-title-action">插件设置</a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=xiazhi-postchat-summary-logs')); ?>" class="page-title-action">刷新</a>
        <hr class="wp-header-end">

        <?php if (!empty($_GET['cleared'])) : ?>
            <div class="notice notice-success is-dismissible"><p>摘要日志已清空。</p></div>
        <?php endif; ?>

        <div class="xiazhi-log-cards">
            <div class="xiazhi-log-card">
                <span>日志总数</span>
                <strong><?php echo esc_html((string) $stats['total']); ?></strong>
            </div>
            <div class="xiazhi-log-card is-success">
                <span>成功</span>
                <strong><?php echo esc_html((string) $stats['success']); ?></strong>
            </div>
            <div class="xiazhi-log-card is-error">
                <span>错误</span>
                <strong><?php echo esc_html((string) $stats['error']); ?></strong>
            </div>
            <div class="xiazhi-log-card is-queued">
                <span>队列</span>
                <strong><?php echo esc_html((string) $stats['queued']); ?></strong>
            </div>
            <div class="xiazhi-log-card">
                <span>最近记录</span>
                <strong><?php echo esc_html($stats['latest'] ? date_i18n('m-d H:i', $stats['latest']) : '-'); ?></strong>
            </div>
        </div>

        <div class="xiazhi-log-toolbar">
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="xiazhi-postchat-summary-logs">
                <select name="log_status">
                    <option value="">全部状态</option>
                    <?php foreach (array('success', 'error', 'queued', 'skipped', 'info') as $item) : ?>
                        <option value="<?php echo esc_attr($item); ?>" <?php selected($status, $item); ?>><?php echo esc_html(xiazhi_postchat_get_log_status_label($item)); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="post_id" value="<?php echo esc_attr((string) $post_id); ?>" placeholder="文章 ID" min="1">
                <input type="search" name="s" value="<?php echo esc_attr($keyword); ?>" placeholder="搜索事件、标题或详情">
                <button type="submit" class="button button-primary">筛选</button>
                <?php if ($status !== '' || $keyword !== '' || $post_id) : ?>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=xiazhi-postchat-summary-logs')); ?>">重置</a>
                <?php endif; ?>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('xiazhi_postchat_clear_summary_logs'); ?>
                <input type="hidden" name="action" value="xiazhi_postchat_clear_summary_logs">
                <button type="submit" class="button button-link-delete" onclick="return confirm('确定清空摘要日志吗？');">清空日志</button>
            </form>
        </div>

        <p class="description">
            这里显示文章摘要生成、重新生成、队列和接口错误等记录，最多保留最近 200 条。
            当前显示 <?php echo esc_html((string) count($logs)); ?> 条 / 共 <?php echo esc_html((string) count($all_logs)); ?> 条。
        </p>

        <table class="widefat striped xiazhi-log-table">
            <thead>
                <tr>
                    <th style="width:170px;">时间</th>
                    <th style="width:90px;">级别</th>
                    <th style="width:260px;">文章</th>
                    <th>事件</th>
                    <th style="width:28%;">详情</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)) : ?>
                    <tr>
                        <td colspan="5">暂无日志。</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($logs as $log) : ?>
                        <?php
                        $post_id = isset($log['post_id']) ? absint($log['post_id']) : 0;
                        $data    = isset($log['data']) && is_array($log['data']) ? $log['data'] : array();
                        $row_status = xiazhi_postchat_get_log_row_status($log);
                        unset($data['post_id']);
                        ?>
                        <tr>
                            <td><?php echo esc_html(!empty($log['time']) ? date_i18n('Y-m-d H:i:s', (int) $log['time']) : '-'); ?></td>
                            <td><span class="xiazhi-log-badge is-<?php echo esc_attr($row_status); ?>"><?php echo esc_html(xiazhi_postchat_get_log_status_label($row_status)); ?></span></td>
                            <td>
                                <?php if ($post_id && get_post($post_id)) : ?>
                                    <a href="<?php echo esc_url(get_edit_post_link($post_id)); ?>">
                                        <?php echo esc_html(get_the_title($post_id)); ?>
                                    </a>
                                    <div style="color:#8c8f94;">ID: <?php echo esc_html((string) $post_id); ?></div>
                                <?php elseif ($post_id) : ?>
                                    ID: <?php echo esc_html((string) $post_id); ?>
                                <?php else : ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($log['message'] ?? ''); ?></td>
                            <td>
                                <?php if (!empty($data)) : ?>
                                    <code><?php echo esc_html(wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></code>
                                <?php else : ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <style>
        .xiazhi-log-cards {
            display: grid;
            grid-template-columns: repeat(5, minmax(140px, 1fr));
            gap: 14px;
            margin: 18px 0;
        }
        .xiazhi-log-card {
            padding: 18px;
            border: 1px solid #dcdcde;
            border-radius: 4px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        }
        .xiazhi-log-card span {
            display: block;
            color: #646970;
            margin-bottom: 8px;
        }
        .xiazhi-log-card strong {
            color: #1d2327;
            font-size: 24px;
            line-height: 1.2;
        }
        .xiazhi-log-card.is-success strong {
            color: #008a20;
        }
        .xiazhi-log-card.is-error strong {
            color: #d63638;
        }
        .xiazhi-log-card.is-queued strong {
            color: #2271b1;
        }
        .xiazhi-log-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 16px 0;
            padding: 14px;
            border: 1px solid #dcdcde;
            background: #fff;
        }
        .xiazhi-log-toolbar form {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .xiazhi-log-toolbar input[type="search"] {
            min-width: 260px;
        }
        .xiazhi-log-table {
            margin-top: 12px;
        }
        .xiazhi-log-table td {
            vertical-align: top;
            padding-top: 14px;
            padding-bottom: 14px;
        }
        .xiazhi-log-table code {
            display: inline-block;
            max-width: 100%;
            white-space: pre-wrap;
            word-break: break-word;
            line-height: 1.6;
        }
        .xiazhi-log-badge {
            display: inline-flex;
            min-width: 42px;
            justify-content: center;
            padding: 3px 8px;
            border-radius: 999px;
            background: #f0f0f1;
            color: #3c434a;
            font-size: 12px;
            line-height: 1.5;
            font-weight: 600;
        }
        .xiazhi-log-badge.is-success {
            background: #edfaef;
            color: #008a20;
        }
        .xiazhi-log-badge.is-error {
            background: #fcf0f1;
            color: #b32d2e;
        }
        .xiazhi-log-badge.is-queued {
            background: #eef6fc;
            color: #2271b1;
        }
        .xiazhi-log-badge.is-skipped {
            background: #fcf9e8;
            color: #996800;
        }
        @media (max-width: 960px) {
            .xiazhi-log-cards {
                grid-template-columns: repeat(2, minmax(140px, 1fr));
            }
            .xiazhi-log-toolbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
    <?php
}
