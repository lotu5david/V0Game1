(() => {
  function format(seconds) {
    seconds = Math.max(0, Math.floor(seconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    return h > 0
      ? h + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')
      : m + ':' + String(s).padStart(2, '0');
  }
  function startCountdown(root = document) {
    root.querySelectorAll('.countdown[data-time]').forEach((el) => {
      if (el.dataset.countdownStarted === '1') return;
      el.dataset.countdownStarted = '1';
      let left = parseInt(el.dataset.time, 10) || 0;
      el.textContent = format(left);
      const timer = setInterval(() => {
        left = Math.max(0, left - 1);
        el.textContent = format(left);
        if (left <= 0) clearInterval(timer);
      }, 1000);
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => startCountdown());
  } else {
    startCountdown();
  }
  document.addEventListener('turbo:load', () => startCountdown());
  window.addEventListener('pageshow', () => startCountdown());
})();
