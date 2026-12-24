export function nextGalleryIndex(current, delta, count) {
  if (![current, delta, count].every(Number.isInteger) || count <= 0) return -1;
  return ((current + delta) % count + count) % count;
}

function initializeGallery() {
  const buttons = [...document.querySelectorAll('[data-gallery-image]')];
  const dialog = document.querySelector('#md-gallery-dialog');
  if (!buttons.length || !dialog || typeof dialog.showModal !== 'function') return;
  const image = dialog.querySelector('img');
  const caption = dialog.querySelector('[data-gallery-caption]');
  const count = dialog.querySelector('[data-gallery-count]');
  let index = 0;
  let opener;
  function display(next) {
    index = next;
    image.src = buttons[index].dataset.galleryImage;
    image.alt = buttons[index].dataset.galleryAlt ?? '';
    image.title = buttons[index].dataset.galleryTitle || image.alt;
    caption.textContent = buttons[index].dataset.galleryCaption ?? '';
    count.textContent = `${index + 1} / ${buttons.length}`;
  }
  buttons.forEach((button, position) => button.addEventListener('click', () => {
    opener = button;
    display(position);
    dialog.showModal();
  }));
  dialog.querySelector('[data-gallery-prev]').addEventListener('click', () => display(nextGalleryIndex(index, -1, buttons.length)));
  dialog.querySelector('[data-gallery-next]').addEventListener('click', () => display(nextGalleryIndex(index, 1, buttons.length)));
  dialog.querySelector('[data-gallery-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      display(nextGalleryIndex(index, event.key === 'ArrowLeft' ? -1 : 1, buttons.length));
    }
  });
  dialog.addEventListener('click', (event) => {
    const rect = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
  });
  dialog.addEventListener('close', () => {
    if (opener?.isConnected) opener.focus();
  });
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeGallery, { once: true });
  else initializeGallery();
}
