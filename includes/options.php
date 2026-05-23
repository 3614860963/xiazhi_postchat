<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('zib_require_end', 'xiazhi_postchat_register_admin_options');
add_action('admin_enqueue_scripts', 'xiazhi_postchat_admin_enqueue_scripts');
add_filter('csf_' . XIAZHI_POSTCHAT_OPTION_KEY . '_save', 'xiazhi_postchat_sanitize_csf_options', 10, 2);
add_action('csf_' . XIAZHI_POSTCHAT_OPTION_KEY . '_saved', 'xiazhi_postchat_reset_options_cache');

function xiazhi_postchat_register_admin_options()
{
    if (!is_admin() || !class_exists('CSF')) {
        return;
    }

    $prefix = XIAZHI_POSTCHAT_OPTION_KEY;

    CSF::createOptions($prefix, array(
        'menu_title'         => '夏稚 PostChat',
        'menu_slug'          => $prefix,
        'menu_type'          => 'menu',
        'menu_icon'          => 'dashicons-format-chat',
        'menu_position'      => 58,
        'menu_capability'    => 'manage_options',
        'framework_title'    => '夏稚 PostChat <small>v' . XIAZHI_POSTCHAT_VERSION . '</small>',
        'framework_class'    => 'xiazhi-postchat-options',
        'show_in_customizer' => false,
        'show_bar_menu'      => false,
        'show_sub_menu'      => false,
        'show_search'        => false,
        'show_footer'        => true,
        'footer_text'        => '夏稚 PostChat',
        'footer_credit'      => 'Powered by Zibll CSF',
        'theme'              => 'light',
        'defaults'           => xiazhi_postchat_get_default_options(),
    ));

    CSF::createSection($prefix, array(
        'title'  => 'OpenAI 接口',
        'icon'   => 'fa fa-fw fa-plug',
        'fields' => xiazhi_postchat_openai_fields(),
    ));

    CSF::createSection($prefix, array(
        'title'  => '文章摘要',
        'icon'   => 'fa fa-fw fa-file-text-o',
        'fields' => xiazhi_postchat_summary_fields(),
    ));

}

function xiazhi_postchat_openai_fields()
{
    $cache        = get_option(XIAZHI_POSTCHAT_MODELS_CACHE_KEY, array());
    $cached_time  = !empty($cache['updated_at']) ? date_i18n('Y-m-d H:i:s', (int) $cache['updated_at']) : '尚未获取';
    $fetch_button = xiazhi_postchat_fetch_models_button_html($cached_time);

    return array(
        array(
            'id'      => 'openai_base_url',
            'type'    => 'text',
            'title'   => 'API 地址',
            'default' => 'https://api.openai.com/v1',
            'desc'    => '填写 OpenAI 官方或兼容服务的 /v1 地址，例如：https://api.openai.com/v1。插件会自动请求 /models 和 /chat/completions。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
        ),
        array(
            'id'      => 'openai_api_key',
            'type'    => 'text',
            'title'   => 'API Key',
            'default' => '',
            'desc'    => '用于服务端请求模型列表和生成私有化摘要。该密钥只在后台保存和服务器端使用，请勿公开展示。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
        ),
        array(
            'id'      => 'openai_organization',
            'type'    => 'text',
            'title'   => 'Organization',
            'default' => '',
            'desc'    => 'OpenAI 官方组织 ID。大多数兼容中转服务不需要填写，留空即可。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
        ),
        array(
            'id'          => 'openai_model',
            'type'        => 'select',
            'title'       => '模型',
            'chosen'      => true,
            'placeholder' => '请选择已获取的模型',
            'options'     => xiazhi_postchat_model_options(),
            'default'     => '',
            'desc'        => '用于生成文章摘要的模型。下方点击“获取模型”后，会把接口返回的模型写入缓存并刷新此下拉框。',
            'class'       => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes'  => array(
                'class' => 'xiazhi-postchat-select',
            ),
        ),
        array(
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field xiazhi-postchat-model-tools-row',
            'type'    => 'content',
            'title'   => ' ',
            'content' => $fetch_button,
        ),
        array(
            'id'      => 'openai_model_custom',
            'type'    => 'text',
            'title'   => '自定义模型',
            'default' => '',
            'desc'    => '可选。填写后会优先使用这里的模型名，并忽略上方“模型”下拉框。适合接口不支持 /models 但支持固定模型名的服务。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
        ),
        array(
            'id'      => 'openai_temperature',
            'type'    => 'spinner',
            'title'   => 'Temperature',
            'min'     => 0,
            'max'     => 2,
            'step'    => 0.1,
            'default' => 0.4,
            'desc'    => '控制摘要随机性。数值越低越稳定，数值越高越发散；文章摘要建议 0.2-0.6。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
        ),
        array(
            'id'      => 'openai_max_tokens',
            'type'    => 'spinner',
            'title'   => '输出 Tokens 上限',
            'min'     => 80,
            'max'     => 2000,
            'step'    => 10,
            'default' => 500,
            'desc'    => '作为摘要输出的最高上限。实际请求会按文章长度自动适配：短文约 120，中文章约 180-260，长文约 360-480，并且不会超过这里设置的上限。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
        ),
        array(
            'id'      => 'openai_timeout',
            'type'    => 'spinner',
            'title'   => '请求超时',
            'unit'    => '秒',
            'min'     => 10,
            'max'     => 180,
            'step'    => 5,
            'default' => 60,
            'desc'    => '服务器请求 OpenAI 兼容接口的最长等待时间。接口较慢或文章较长时可适当调大。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
        ),
        array(
            'id'         => 'summary_prompt',
            'type'       => 'textarea',
            'title'      => 'AI 系统提示词',
            'default'    => xiazhi_postchat_get_recommended_summary_prompt(),
            'desc'       => '作为 system message 发送给模型，用来告诉 AI 它是谁、要做什么、摘要风格和输出规则。默认已填入推荐提示词，可按站点风格自行修改。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'rows' => 12,
                'class' => 'xiazhi-postchat-input',
            ),
        ),
        array(
            'id'      => 'debug_log',
            'type'    => 'switcher',
            'title'   => '调试日志',
            'default' => false,
            'desc'    => '开启后在 WP_DEBUG 与 WP_DEBUG_LOG 生效时写入 wp-content/debug.log。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
        ),
    );
}

function xiazhi_postchat_summary_fields()
{
    return array(
        array(
            'id'      => 'enable_summary',
            'type'    => 'switcher',
            'title'   => '开启文章摘要',
            'default' => true,
            'desc'    => '关闭后前台不加载摘要组件，私有化摘要监听也会停止执行。',
            'class'   => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
        ),
        array(
            'id'         => 'private_summary',
            'type'       => 'switcher',
            'title'      => '私有化摘要',
            'default'    => false,
            'desc'       => '开启后，文章发布或更新时通过 OpenAI 兼容接口生成摘要，保存到文章摘要字段和 _xiazhi_postchat_summary 文章 meta。前台只展示这份已保存的摘要。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'post_selector',
            'type'       => 'text',
            'title'      => '文章选择器',
            'default'    => '#xiazhi-postchat-summary-anchor',
            'desc'       => '摘要组件插入位置。子比主题默认会在正文顶部输出专用锚点，一般无需修改。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'summary_title',
            'type'       => 'text',
            'title'      => '摘要标题',
            'default'    => '文章摘要',
            'desc'       => '显示在前台摘要组件顶部的标题文字。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'          => 'summary_ui',
            'type'        => 'select',
            'title'       => '摘要样式',
            'chosen'      => false,
            'default'     => 'default',
            'options'     => array(
                'default' => '默认深色',
                'glass'   => '清透玻璃',
                'paper'   => '纸张便签',
            ),
            'desc'        => '选择前台摘要卡片的视觉样式。默认深色适合暗色页面；清透玻璃更轻盈；纸张便签适合内容型博客。',
            'class'       => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes'  => array(
                'class' => 'xiazhi-postchat-select',
            ),
            'dependency'  => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'post_url',
            'type'       => 'text',
            'title'      => '文章路由',
            'default'    => '*',
            'desc'       => '控制前台摘要组件在哪些 URL 生效。默认 * 表示全部页面交给脚本判断，通常无需修改。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'word_limit',
            'type'       => 'spinner',
            'title'      => '字数限制',
            'min'        => 100,
            'max'        => 10000,
            'step'       => 100,
            'default'    => 1000,
            'desc'       => '提交给摘要接口的正文长度上限。短文会完整提交；长文会在此上限内智能抽取开头、中段和结尾，避免只总结文章开头。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'show_summary_tokens',
            'type'       => 'switcher',
            'title'      => '显示 Tokens 消耗',
            'default'    => false,
            'desc'       => '开启后，前台摘要框会显示本篇摘要生成时的输入、输出和总 Tokens。只有重新生成摘要后才会有准确数据。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'typing_animate',
            'type'       => 'switcher',
            'title'      => '打字动画效果',
            'default'    => true,
            'desc'       => '控制前台摘要组件是否使用模拟打字动画，只影响展示效果。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'beginning_text',
            'type'       => 'text',
            'title'      => '开头文本',
            'default'    => '这篇文章介绍了',
            'desc'       => '私有化摘要生成后会尝试替换默认开头，使摘要文案更符合站点风格。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
            'dependency' => array('enable_summary', '!=', ''),
        ),
        array(
            'id'         => 'tianli_gpt_name',
            'type'       => 'text',
            'title'      => 'AI 名称',
            'default'    => 'AI生成',
            'desc'       => '显示在摘要组件中的 AI 名称。建议包含“AI生成”等提示，明确告知用户摘要由 AI 生成。',
            'class'      => 'xiazhi-postchat-field xiazhi-postchat-openai-field',
            'attributes' => array(
                'class' => 'xiazhi-postchat-input',
            ),
            'dependency' => array('enable_summary', '!=', ''),
        ),
    );
}

function xiazhi_postchat_model_options()
{
    $models  = xiazhi_postchat_get_cached_models();
    $current = trim((string) xiazhi_postchat_get_option('openai_model', ''));

    if ($current !== '' && !in_array($current, $models, true)) {
        array_unshift($models, $current);
    }

    $options = array();
    foreach ($models as $model) {
        $options[$model] = $model;
    }

    return $options;
}

function xiazhi_postchat_fetch_models_button_html($cached_time)
{
    $nonce = wp_create_nonce('xiazhi_postchat_fetch_models');

    return '<div class="xiazhi-postchat-fetch-models" data-nonce="' . esc_attr($nonce) . '">
        <p>
            <a href="javascript:;" class="but jb-blue padding-lg xiazhi-postchat-fetch-models-button">获取模型</a>
            <span class="xiazhi-postchat-models-status">最后获取：' . esc_html($cached_time) . '</span>
        </p>
        <p class="description">获取模型会读取当前页面表单里的 API 地址、API Key 和 Organization。若刚修改过接口配置，可以不先保存，直接点击获取。</p>
    </div>';
}

function xiazhi_postchat_sanitize_csf_options($data, $instance)
{
    $defaults = xiazhi_postchat_get_default_options();
    $data     = wp_parse_args((array) $data, $defaults);

    $data['openai_max_tokens']  = min(2000, max(80, (int) ($data['openai_max_tokens'] ?? 500)));
    $data['openai_timeout']     = min(180, max(10, (int) ($data['openai_timeout'] ?? 60)));
    $data['openai_temperature'] = min(2, max(0, (float) ($data['openai_temperature'] ?? 0.4)));
    $data['word_limit']         = min(10000, max(100, (int) ($data['word_limit'] ?? 1000)));
    $data['openai_base_url']    = xiazhi_postchat_normalize_base_url($data['openai_base_url'] ?? '');

    return $data;
}

function xiazhi_postchat_admin_enqueue_scripts($hook)
{
    if (empty($_GET['page']) || $_GET['page'] !== XIAZHI_POSTCHAT_OPTION_KEY) {
        return;
    }

    wp_enqueue_script(
        'xiazhi-postchat-admin',
        XIAZHI_POSTCHAT_URL . 'assets/js/admin.js',
        array('jquery'),
        XIAZHI_POSTCHAT_VERSION,
        true
    );

    wp_localize_script('xiazhi-postchat-admin', 'xiazhiPostchatAdmin', array(
        'ajaxUrl'   => admin_url('admin-ajax.php'),
        'nonce'     => wp_create_nonce('xiazhi_postchat_fetch_models'),
        'optionKey' => XIAZHI_POSTCHAT_OPTION_KEY,
    ));

    $css = '
        .xiazhi-postchat-options .csf-content {
            background: #fff;
        }
        .xiazhi-postchat-options .csf-field {
            padding-top: 28px;
            padding-bottom: 28px;
        }
        .xiazhi-postchat-options .csf-field-notice {
            padding: 16px 44px;
            background: #fff;
        }
        .xiazhi-postchat-options .csf-field-notice .csf-notice {
            max-width: 1280px;
            margin: 0;
            padding: 18px 22px;
            border-width: 0 0 0 5px;
            border-style: solid;
            border-color: #35a6dc;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
            color: #1f2937;
            font-size: 16px;
            line-height: 1.7;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-title {
            width: 250px;
            padding-right: 30px;
            box-sizing: border-box;
            text-align: right;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-title h4 {
            color: #0073ff;
            font-size: 16px;
            font-weight: 700;
            line-height: 34px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-fieldset {
            margin-left: 250px;
            max-width: 920px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-input,
        .xiazhi-postchat-options .xiazhi-postchat-field select,
        .xiazhi-postchat-options .xiazhi-postchat-field textarea {
            width: min(900px, 100%);
            max-width: 900px;
            min-height: 42px;
            font-size: 16px;
            line-height: 1.45;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field textarea {
            min-height: 120px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-desc-text,
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-subtitle-text,
        .xiazhi-postchat-options .xiazhi-postchat-field .csf-fieldset > p.description {
            margin-top: 10px;
            color: #8a929c;
            font-size: 15px;
            line-height: 1.7;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .chosen-container {
            width: min(260px, 100%) !important;
            min-width: 260px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .chosen-container-single .chosen-single {
            min-height: 38px;
            line-height: 36px;
            font-size: 15px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-field .chosen-container-single .chosen-single div b:before {
            line-height: 36px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-model-tools-row {
            padding-top: 18px;
            padding-bottom: 28px;
            background: #fff;
        }
        .xiazhi-postchat-options .xiazhi-postchat-model-tools-row .csf-title h4 {
            color: transparent;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models {
            max-width: 1280px;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models p {
            margin: 0;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models .description {
            margin-top: 12px;
            color: #4b5563;
            font-size: 15px;
            line-height: 1.7;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 170px;
            min-height: 50px;
            padding: 0 34px;
            margin: 0 10px 0 0;
            border: 0;
            border-radius: 4px;
            color: #fff;
            background: linear-gradient(135deg, #59c3fb 10%, #268df7 100%);
            box-shadow: none;
            font-size: 18px;
            font-weight: 700;
            line-height: 1.2;
            text-decoration: none;
            cursor: pointer;
            transition: opacity .15s ease;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models-button:hover,
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models-button:focus {
            color: #fff;
            opacity: .88;
            box-shadow: none;
            outline: none;
        }
        .xiazhi-postchat-options .xiazhi-postchat-fetch-models-button[disabled] {
            opacity: .65;
            pointer-events: none;
        }
        .xiazhi-postchat-models-status {
            display: inline-flex;
            align-items: center;
            min-height: 50px;
            color: #1f2937;
            font-size: 15px;
            vertical-align: top;
        }
        .xiazhi-postchat-models-status.is-error { color: #d63638; }
        .xiazhi-postchat-models-status.is-success { color: #008a20; }
        @media only screen and (max-width: 1200px) {
            .xiazhi-postchat-options .xiazhi-postchat-field .csf-title {
                width: 190px;
            }
            .xiazhi-postchat-options .xiazhi-postchat-field .csf-fieldset {
                margin-left: 190px;
            }
        }
        @media only screen and (max-width: 782px) {
            .xiazhi-postchat-options .csf-field,
            .xiazhi-postchat-options .csf-field-notice {
                padding: 20px;
            }
            .xiazhi-postchat-options .xiazhi-postchat-field .csf-title {
                width: auto;
                padding-right: 0;
                text-align: left;
            }
            .xiazhi-postchat-options .xiazhi-postchat-field .csf-fieldset {
                margin-left: 0;
                max-width: none;
            }
            .xiazhi-postchat-options .xiazhi-postchat-fetch-models-button {
                width: 100%;
                margin-right: 0;
            }
            .xiazhi-postchat-models-status {
                display: block;
                min-height: 0;
                margin-top: 10px;
            }
        }
    ';

    if (wp_style_is('csf_custom_css', 'enqueued')) {
        wp_add_inline_style('csf_custom_css', $css);
    } else {
        wp_add_inline_style('csf', $css);
    }
}
