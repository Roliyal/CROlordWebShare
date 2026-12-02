(function () {
  'use strict';

  window.EchoesArticleForm = {
    mount: function (root, actions) {
      var dialog = root.querySelector('#fnchat-article-dialog');
      if (!dialog) return null;
      var title = dialog.querySelector('h2');
      var forms = new Map();
      var active = null;
      var opener = null;

      function notice(entry, text) {
        entry.status.textContent = text;
        entry.status.hidden = !text;
      }

      function refresh() {
        if (!active) return;
        active.generate.disabled = !actions.canSubmit() || active.files.some(function (file) { return !file.id || file.removing; });
        if (active.attach) active.attach.disabled = active.files.length >= actions.maxFiles;
      }

      function renderFiles(entry) {
        if (!entry.list) return;
        entry.list.replaceChildren();
        entry.list.hidden = !entry.files.length;
        entry.files.forEach(function (file) {
          entry.list.appendChild(actions.fileChip(file, entry.files, function () { renderFiles(entry); }, function (message) {
            notice(entry, message);
          }));
        });
        refresh();
      }

      function open(skill, button, values, files, expired) {
        var entry = forms.get(skill);
        if (!entry || !actions.canOpen(skill) || dialog.open) return;
        if (values) {
          entry.inputs.forEach(function (input) { input.value = values[input.name] || (input.name === 'operation' ? '买入' : ''); });
          entry.files.splice(0, entry.files.length, ...(files || []));
          renderFiles(entry);
        }
        var first = entry.stock ? entry.stock.open(values, button.dataset.stockView, button.dataset.stockId) : title;
        opener = button;
        active = entry;
        title.textContent = entry.form.dataset.title;
        entry.form.hidden = false;
        dialog.classList.toggle('is-stock-dialog', !!entry.stock);
        notice(entry, expired ? '有附件已过期，可以重新添加。' : '');
        dialog.showModal();
        dialog.scrollTop = 0;
        first.focus({preventScroll: true});
        refresh();
      }

      dialog.querySelectorAll('[data-article-form]').forEach(function (form) {
        var entry = {
          form: form,
          files: [],
          status: form.querySelector('.fnchat-article-status'),
          inputs: Array.from(form.querySelectorAll('[data-label]')),
          generate: form.querySelector('.fnchat-article-submit'),
          attach: form.querySelector('.fnchat-article-attach'),
          list: form.querySelector('.fnchat-article-files')
        };
        forms.set(form.dataset.articleForm, entry);
        var operation = form.elements.namedItem('operation');
        if (operation) {
          entry.stock = window.EchoesStockForm.mount(form, {
            records: actions.stockRecords,
            notice: function (text) { notice(entry, text); },
            publish: function (url) { dialog.close(); actions.stockPublication(url); }
          });
        }
        if (entry.attach) {
          var fileInput = form.querySelector('.fnchat-article-file');
          entry.attach.addEventListener('click', function () { fileInput.click(); });
          fileInput.addEventListener('change', function () {
            notice(entry, '');
            actions.addFiles(fileInput.files, entry.files, function () { renderFiles(entry); }, function (message) {
              notice(entry, message);
            });
            fileInput.value = '';
          });
        }
        form.addEventListener('submit', function (event) {
          event.preventDefault();
          if (!actions.canSubmit() || (entry.stock && entry.stock.isHistory())) return;
          notice(entry, '');
          var empty = entry.inputs.find(function (input) { return !input.disabled && input.required && !input.value.trim(); });
          if (empty) {
            notice(entry, empty.name === 'original' ? '请先选择要更新的原手记。' : '请填写「' + empty.getAttribute('data-label') + '」。');
            empty.focus();
            return;
          }
          var invalid = entry.stock && entry.stock.validate();
          if (invalid) {
            notice(entry, invalid.text);
            invalid.input.focus();
            return;
          }
          var values = {};
          var materials = entry.inputs.filter(function (input) { return !input.disabled && input.value.trim(); }).map(function (input) {
            var value = input.value.trim();
            values[input.name] = value;
            return input.dataset.label + '：' + value;
          });
          var update = operation && {
            '加仓': '请更新原股票手记，记录这次加仓。',
            '卖出': '请更新原股票手记，补写卖出与复盘总结。'
          }[operation.value];
          var command = update || '请写一篇' + form.dataset.title + '，保存为 WordPress 草稿。';
          var text = command + '\n\n素材：\n' + materials.join('\n');
          var packet = entry.stock?.packet?.();
          if (!actions.submit(form.dataset.articleForm, values, text, entry.files.slice(), packet)) {
            notice(entry, '本次素材过长，请精简后再生成。');
            return;
          }
          form.reset();
          if (entry.stock) entry.stock.reset();
          entry.files.length = 0;
          renderFiles(entry);
          dialog.close();
        });
      });
      root.addEventListener('click', function (event) {
        var button = event.target.closest('[data-article-topic]');
        if (button && !button.disabled) open(button.dataset.articleTopic, button);
      });
      dialog.querySelector('.fnchat-article-close').addEventListener('click', function () { dialog.close(); });
      actions.dismissOnBackdrop(dialog);
      dialog.addEventListener('close', function () {
        if (active) {
          active.form.hidden = true;
          if (active.stock) active.stock.close();
        }
        dialog.classList.remove('is-stock-dialog');
        active = null;
        if (opener && opener.isConnected) opener.focus({preventScroll: true});
      });
      return {
        refresh: refresh,
        has: function (skill) { return forms.has(skill); },
        open: open,
        reset: function () {
          forms.forEach(function (entry) {
            entry.form.reset();
            if (entry.stock) entry.stock.reset();
            entry.files.length = 0;
            renderFiles(entry);
            notice(entry, '');
          });
        }
      };
    }
  };
}());
