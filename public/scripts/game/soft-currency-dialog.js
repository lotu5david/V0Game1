document.addEventListener('click', function (event) {
  const trigger = event.target.closest('[data-action="dialog-soft-currency"]');
  if (!trigger) return;
  event.preventDefault();
  const existing = document.getElementById('soft-currency-dialog');
  if (existing) existing.remove();
  const dialog = document.createElement('dialog');
  dialog.id = 'soft-currency-dialog';
  dialog.className = 'modal';
  dialog.innerHTML = `
    <form method="dialog" class="modal__body">
      <header class="modal__head">
        <h2>\u661f\u5fbd</h2>
        <button type="submit" class="modal__close" aria-label="\u5173\u95ed">\u00d7</button>
      </header>
      <div class="modal__content">
        <p><strong>\u7528\u9014\uff1a</strong>\u652f\u4ed8\u4ea4\u6613\u6302\u5355\u8d39\u7528\u3001\u9886\u53d6\u6307\u6325\u76ee\u6807\u5956\u52b1\u53ca\u5176\u4ed6\u8d26\u53f7\u7ea7\u529f\u80fd\u3002</p>
        <p><strong>\u6765\u6e90\uff1a</strong>\u9886\u53d6\u6bcf\u65e5\u6307\u6325\u76ee\u6807\u3001\u81ea\u7136\u5468\u52e4\u52e1\u5956\u52b1\u3001\u8d26\u53f7\u91cc\u7a0b\u7891\u5956\u52b1\u3002</p>
        <p><strong>\u6bcf\u65e5\u4e0a\u9650\uff1a</strong>\u6bcf\u65e5\u76ee\u6807\u6700\u591a\u9886\u53d6 80 \u661f\u5fbd\uff1b\u6bcf\u5468\u52e4\u52e1\u4e0e\u91cc\u7a0b\u7891\u4e0d\u8ba1\u5165\u8be5\u4e0a\u9650\u3002</p>
        <p><strong>\u4f59\u989d\u5c5e\u6027\uff1a</strong>\u661f\u5fbd\u662f\u8d26\u53f7\u5171\u4eab\u4f59\u989d\uff0c\u4e0d\u5b58\u5165\u884c\u661f\u8d44\u6e90\u4ed3\u5e93\uff0c\u4e0d\u4f1a\u88ab\u822f\u961f\u6380\u593a\uff0c\u4e0d\u8ba1\u6218\u6597\u79ef\u5206\u3002</p>
        <a class="btn btn--primary" href="/game/command-goals">\u67e5\u770b\u6307\u6325\u76ee\u6807</a>
      </div>
    </form>`;
  document.body.appendChild(dialog);
  if (typeof dialog.showModal === 'function') dialog.showModal();
});
