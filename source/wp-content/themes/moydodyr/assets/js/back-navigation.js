export function canUseBackHistory(length, referrer, currentUrl) {
  if (length <= 1 || !referrer) return false;
  try { return new URL(referrer).origin === new URL(currentUrl).origin; } catch { return false; }
}

const backLink = typeof document === 'undefined' ? null : document.querySelector('[data-page-back]');
if (backLink) {
  backLink.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (canUseBackHistory(window.history.length, document.referrer, window.location.href)) {
      event.preventDefault();
      window.history.back();
    }
  });
}
