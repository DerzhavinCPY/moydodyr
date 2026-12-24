(() => {
  const root = document.querySelector('#md-gallery-items');
  const select = document.querySelector('#md-gallery-select');
  if (!root || !select || !window.wp?.media) return;
  const rows = () => [...root.querySelectorAll('.md-gallery-item')];
  function refresh() {
    root.querySelector('[data-gallery-empty]')?.remove();
    const items = rows();
    if (!items.length) {
      const empty = document.createElement('input');
      empty.type = 'hidden';
      empty.name = 'md_site_settings[gallery]';
      empty.value = '';
      empty.dataset.galleryEmpty = '';
      root.append(empty);
    }
    items.forEach((row, index) => {
      row.querySelector('[data-gallery-action="up"]').disabled = index === 0;
      row.querySelector('[data-gallery-action="down"]').disabled = index === items.length - 1;
    });
  }
  root.addEventListener('click', (event) => {
    const button = event.target.closest('[data-gallery-action]');
    if (!button) return;
    const row = button.closest('.md-gallery-item');
    if (button.dataset.galleryAction === 'up' && row.previousElementSibling) root.insertBefore(row, row.previousElementSibling);
    if (button.dataset.galleryAction === 'down' && row.nextElementSibling) root.insertBefore(row.nextElementSibling, row);
    if (button.dataset.galleryAction === 'remove') row.remove();
    refresh();
  });
  select.addEventListener('click', () => {
    const frame = wp.media({ title: 'Изображения галереи', button: { text: 'Использовать изображения' }, library: { type: 'image' }, multiple: true });
    frame.on('open', () => {
      const selection = frame.state().get('selection');
      rows().forEach((row) => selection.add(wp.media.attachment(Number(row.dataset.id))));
    });
    frame.on('select', () => {
      root.replaceChildren();
      frame.state().get('selection').toJSON().forEach((item) => {
        if (!Number.isSafeInteger(item.id) || item.id <= 0) return;
        const row = document.createElement('div');
        row.className = 'md-gallery-item';
        row.dataset.id = String(item.id);
        const image = document.createElement('img');
        image.src = item.sizes?.thumbnail?.url ?? item.url;
        image.alt = '';
        const label = document.createElement('span');
        label.textContent = item.title || item.filename;
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = 'md_site_settings[gallery][]'; input.value = String(item.id);
        const edit = document.createElement('a');
        const url = new URL(root.dataset.editUrl);
        url.searchParams.set('post', item.id); url.searchParams.set('action', 'edit');
        edit.href = url.href; edit.textContent = 'Подпись и alt';
        row.append(image, label, input, edit);
        for (const [action, text] of [['up', 'Выше'], ['down', 'Ниже'], ['remove', 'Убрать']]) {
          const button = document.createElement('button');
          button.type = 'button'; button.className = 'button'; button.dataset.galleryAction = action; button.textContent = text;
          row.append(button);
        }
        root.append(row);
      });
      refresh();
    });
    frame.open();
  });
  refresh();
})();
