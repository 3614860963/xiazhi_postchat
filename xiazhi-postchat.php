<?php
/**
 * Plugin Name:  夏稚 PostChat
 * Plugin URI:   https://www.ksxjy.com/
 * Description:  文章智能摘要与 PostChat 前台组件，支持通过 CSF 配置 OpenAI 兼容接口生成私有化摘要。
 * Version:      1.0.0
 * Author:       子比主题专用
 * Author URI:   https://www.ksxjy.com/
 * Requires at least: 5.8
 * Requires PHP: 7.4-8.4
 * License:      GPLv2
 */

if (!defined('ABSPATH')) {
    exit;
}

define('XIAZHI_POSTCHAT_VERSION', '1.0.0');
define('XIAZHI_POSTCHAT_FILE', __FILE__);
define('XIAZHI_POSTCHAT_DIR', plugin_dir_path(__FILE__));
define('XIAZHI_POSTCHAT_URL', plugin_dir_url(__FILE__));
define('XIAZHI_POSTCHAT_OPTION_KEY', 'xiazhi_postchat_options');
define('XIAZHI_POSTCHAT_MODELS_CACHE_KEY', 'xiazhi_postchat_models_cache');
define('XIAZHI_POSTCHAT_SUMMARY_LOGS_KEY', 'xiazhi_postchat_summary_logs');

require_once XIAZHI_POSTCHAT_DIR . 'includes/functions.php';

register_activation_hook(XIAZHI_POSTCHAT_FILE, 'xiazhi_postchat_activate');
register_deactivation_hook(XIAZHI_POSTCHAT_FILE, 'xiazhi_postchat_deactivation_cleanup');

function xiazhi_postchat_theme_missing_notice()
{
    echo '<div class="notice notice-error is-dismissible"><h3>插件错误！</h3><p>夏稚 PostChat 依赖 zibll 子比主题，请先启用 zibll 主题。</p></div>';
}

if (get_template() !== 'zibll' && get_stylesheet() !== 'zibll') {
    add_action('admin_notices', 'xiazhi_postchat_theme_missing_notice');
    return;
}

require_once XIAZHI_POSTCHAT_DIR . 'includes/options.php';
require_once XIAZHI_POSTCHAT_DIR . 'includes/article-listener.php';
require_once XIAZHI_POSTCHAT_DIR . 'includes/admin-ajax.php';
require_once XIAZHI_POSTCHAT_DIR . 'includes/logs-page.php';
require_once XIAZHI_POSTCHAT_DIR . 'includes/frontend.php';

add_filter('plugin_action_links_' . plugin_basename(XIAZHI_POSTCHAT_FILE), 'xiazhi_postchat_plugin_action_links');

function xiazhi_postchat_plugin_action_links($links)
{
    $settings_url = admin_url('admin.php?page=' . XIAZHI_POSTCHAT_OPTION_KEY);
    array_unshift($links, '<a href="' . esc_url($settings_url) . '">设置</a>');
    return $links;
}
