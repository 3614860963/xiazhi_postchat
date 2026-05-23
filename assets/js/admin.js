(function ($) {
  'use strict';

  function fieldSelector(name) {
    return '[name="' + xiazhiPostchatAdmin.optionKey + '[' + name + ']"]';
  }

  function readField(name) {
    return $(fieldSelector(name)).val() || '';
  }

  function setStatus($wrap, message, type) {
    var $status = $wrap.find('.xiazhi-postchat-models-status');
    $status.removeClass('is-error is-success');
    if (type) {
      $status.addClass('is-' + type);
    }
    $status.text(message);
  }

  $(document).on('click', '.xiazhi-postchat-fetch-models-button', function (event) {
    event.preventDefault();

    var $button = $(this);
    var $wrap = $button.closest('.xiazhi-postchat-fetch-models');
    var $model = $(fieldSelector('openai_model'));
    var nonce = $wrap.data('nonce') || xiazhiPostchatAdmin.nonce;

    $button.attr('disabled', 'disabled').text('获取中...');
    setStatus($wrap, '正在请求模型接口...', '');

    $.ajax({
      url: xiazhiPostchatAdmin.ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: {
        action: 'xiazhi_postchat_fetch_models',
        nonce: nonce,
        base_url: readField('openai_base_url'),
        api_key: readField('openai_api_key'),
        organization: readField('openai_organization')
      }
    }).done(function (res) {
      if (!res || !res.success) {
        setStatus($wrap, (res && res.data && res.data.message) ? res.data.message : '获取失败。', 'error');
        return;
      }

      var current = $model.val();
      $model.empty();

      $.each(res.data.models || [], function (_, item) {
        $('<option/>').val(item.id).text(item.text).appendTo($model);
      });

      if (current) {
        $model.val(current);
      }
      if (!$model.val() && (res.data.models || []).length) {
        $model.val(res.data.models[0].id);
      }

      $model.trigger('chosen:updated').trigger('change');
      setStatus($wrap, res.data.message + ' 请保存设置。', 'success');
    }).fail(function (xhr) {
      var message = '获取失败。';
      if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
        message = xhr.responseJSON.data.message;
      }
      setStatus($wrap, message, 'error');
    }).always(function () {
      $button.removeAttr('disabled').text('获取模型');
    });
  });
})(jQuery);
