export function validateBookingFields(fields) {
  const errors = {};
  if (!String(fields.name ?? '').trim()) errors.name = 'Введите имя.';
  const phone = String(fields.phone ?? '').trim();
  if (!phone) errors.phone = 'Введите номер телефона.';
  else if (phone.replace(/\D/g, '').length < 11) errors.phone = 'Введите номер телефона полностью.';
  if (!fields.vehicle) errors.vehicle = 'Выберите тип автомобиля.';
  if (!fields.service) errors.service = 'Выберите услугу.';
  if (!fields.date) errors.date = 'Выберите дату.';
  return errors;
}

export function formatBookingPrice(value) {
  const parts = /^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/.exec(String(value));
  if (!parts) return '';
  const fraction = (parts[2] ?? '').padEnd(2, '0');
  return `${parts[1].replace(/\B(?=(?:[0-9]{3})+(?![0-9]))/g, ' ')}${fraction === '00' ? '' : `,${fraction}`} ₽`;
}

export function bookingOptions(data, vehicle, department = 'wash') {
  if (department === 'repair') return [{ value: 'repair', label: 'Ремонтный цех' }];
  if (!Object.hasOwn(data.wash_prices ?? {}, vehicle)) return [];
  return Object.entries(data.wash_services ?? {}).flatMap(([value, name]) => {
    const price = formatBookingPrice(data.wash_prices[vehicle][value]);
    return price ? [{ value, label: `${name} — ${price}` }] : [];
  });
}

function initializeBooking() {
  const form = document.querySelector('#booking-form');
  const config = document.querySelector('#md-booking-data');
  if (!form || !config) return;
  let data;
  try { data = JSON.parse(config.textContent); } catch { return; }
  const vehicle = form.elements.namedItem('vehicle');
  const service = form.elements.namedItem('service');
  const submit = form.querySelector('[type="submit"]');
  const fieldset = form.querySelector('fieldset');
  const message = document.querySelector('#booking-message');
  const dialog = document.querySelector('#booking-confirmation');
  if (!vehicle || !service || !submit || !fieldset || !message || !dialog) return;
  vehicle.replaceChildren(new Option('Выберите автомобиль', ''));
  for (const [value, name] of Object.entries(data.vehicles ?? {})) vehicle.add(new Option(name, value));
  function updateServices() {
    const options = bookingOptions(data, vehicle.value, data.department);
    service.replaceChildren(new Option('Выберите услугу', ''));
    for (const option of options) service.add(new Option(option.label, option.value));
    if (data.department === 'repair') service.value = 'repair';
    service.disabled = options.length === 0;
  }
  updateServices();
  vehicle.addEventListener('change', updateServices);
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const errors = validateBookingFields(Object.fromEntries(new FormData(form)));
    form.querySelectorAll('[data-error-for]').forEach((node) => { node.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
    message.textContent = '';
    message.classList.remove('form-message--success');
    for (const [name, text] of Object.entries(errors)) {
      form.querySelector(`[data-error-for="${name}"]`).textContent = text;
      form.elements.namedItem(name).setAttribute('aria-invalid', 'true');
    }
    if (Object.keys(errors).length) {
      form.elements.namedItem(Object.keys(errors)[0]).focus();
      return;
    }
    message.textContent = 'Заявка отправлена. Для подтверждения записи, наш менеджер свяжется с Вами в течении 10 мин.';
    message.classList.add('form-message--success');
    if (typeof dialog.showModal === 'function') dialog.showModal();
  });
  dialog.addEventListener('close', () => submit.focus());
  fieldset.disabled = false;
  submit.disabled = false;
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeBooking, { once: true });
  else initializeBooking();
}
