const DELIVERY = window.PLNT_Delivery_Data || {};

let checkedShippingMethod = '';
let checkedDate = '';
let checkedInterval = '';
const deliveryContext = DELIVERY.deliveryContext || {};
const deliveryDefaults = deliveryContext.defaults || {};
const deliveryDateSettings = deliveryContext.dates || {};
let lastRequested = '';
const tomorrow = deliveryContext.tomorrow || '';

const checkoutForm = document.querySelector('form[name="checkout"]');
let deliveryDates, deliveryDatesInput, deliveryDatesLables;
let deliveryInterval, deliveryIntervalInput, deliveryIntervalLabels;

function refreshDeliveryElements() {
  deliveryDates = document.querySelector('.delivery_wrap');
  deliveryDatesInput = Array.from(document.querySelectorAll('.delivery_dates input'));
  deliveryDatesLables = Array.from(document.querySelectorAll('.delivery_dates .woocommerce-input-wrapper label'));
  deliveryInterval = document.querySelector('#additional_delivery_interval_field');
  deliveryIntervalInput = Array.from(document.querySelectorAll('input[name="additional_delivery_interval"]'));
  deliveryIntervalLabels = Array.from(document.querySelectorAll('#additional_delivery_interval_field .woocommerce-input-wrapper label'));
}

function getCheckedShippingMethod() {
  const input = document.querySelector('.woocommerce-shipping-methods input:checked') ||
    document.querySelector('.woocommerce-shipping-methods input[type="hidden"]');
  return input?.value || '';
}

function getCheckedDate() {
  return deliveryDatesInput.find(input => input.checked && !input.disabled)?.value || '';
}

function getCheckedInterval() {
  if (!deliveryInterval || deliveryInterval.classList.contains('d-none')) return '';
  return deliveryIntervalInput.find(input => input.checked && !input.disabled)?.value || '';
}

function isMkadMethod(method) {
  return method === DELIVERY.deliveryInMKAD || method === DELIVERY.deliveryOutMKAD;
}

function getDeliveryConditions(date) {
  const overrides = deliveryDateSettings[date] || {};
  return {
    ...deliveryDefaults,
    ...overrides,
    intervalMarkups: {
      ...deliveryDefaults.intervalMarkups,
      ...overrides.intervalMarkups
    }
  };
}

function dateFieldsVisible() {
  return !deliveryContext.hasBackorder && checkedShippingMethod !== DELIVERY.deliveryPochtaId;
}

function selectDefaultDeliveryDate() {
  const selected = deliveryDatesInput.find(input => input.value === tomorrow && !input.disabled) ||
    deliveryDatesInput.find(input => !input.disabled);
  deliveryDatesInput.forEach(input => { input.checked = input === selected; });
}

function applyDateRestrictions() {
  const pickup = checkedShippingMethod === DELIVERY.localPickupId;
  deliveryDatesInput.forEach(input => {
    const conditions = getDeliveryConditions(input.value);
    const unavailable = pickup ? conditions.pickupBlocked : conditions.deliveryBlocked;
    input.disabled = !!unavailable;
    if (unavailable) input.checked = false;
    const label = deliveryDatesLables.find(el => el.htmlFor === input.id);
    if (label) {
      label.classList.remove('d-none');
      label.setAttribute('aria-disabled', String(!!unavailable));
    }
  });
  const visible = dateFieldsVisible();
  deliveryDates?.classList.toggle('d-none', !visible);
  if (!visible) {
    deliveryDatesInput.forEach(input => { input.checked = false; });
  } else if (!getCheckedDate()) {
    selectDefaultDeliveryDate();
  }
  if (deliveryDates) {
    let notice = deliveryDates.querySelector('.delivery-dates-unavailable');
    if (visible && !getCheckedDate()) {
      if (!notice) {
        notice = document.createElement('p');
        notice.className = 'delivery-dates-unavailable checkout__text';
        deliveryDates.appendChild(notice);
      }
      notice.textContent = 'Нет доступных дат. Выберите другой способ доставки или свяжитесь с нами.';
    } else {
      notice?.remove();
    }
  }
}

// Даты могут обновиться при AJAX-запросе, даже если исходная разметка интервалов не заменена.
function ensureDeliveryIntervalOptions() {
  const wrapper = deliveryInterval?.querySelector('.woocommerce-input-wrapper');
  if (!wrapper) return;
  const values = new Set(deliveryDefaults.intervals || []);
  Object.values(deliveryDateSettings).forEach(rule => (rule.intervals || []).forEach(value => values.add(value)));
  values.forEach(value => {
    if (deliveryIntervalInput.some(input => input.value === value)) return;
    const input = document.createElement('input');
    input.type = 'radio';
    input.name = 'additional_delivery_interval';
    input.value = value;
    input.id = `additional_delivery_interval_custom_${value.replace(/[^0-9]/g, '')}`;
    input.className = deliveryIntervalInput[0]?.className || 'input-radio';
    input.classList.remove('d-none');
    const label = document.createElement('label');
    label.htmlFor = input.id;
    label.className = deliveryIntervalLabels[0]?.className || 'radio';
    label.classList.remove('d-none');
    label.textContent = value;
    wrapper.append(input, label);
    deliveryIntervalInput.push(input);
    deliveryIntervalLabels.push(label);
  });
}

function updateDeliveryIntervalVisibility() {
  if (!deliveryInterval) return;
  const conditions = getDeliveryConditions(checkedDate);
  const visible = !!checkedDate && dateFieldsVisible() && checkedShippingMethod !== DELIVERY.localPickupId && !conditions.urgent;
  deliveryInterval.classList.toggle('d-none', !visible);
  deliveryIntervalInput.forEach(input => {
    const allowed = visible && (conditions.intervals || []).includes(input.value);
    input.disabled = !allowed;
    input.classList.toggle('d-none', visible && !allowed);
    if (!allowed) input.checked = false;
    const label = deliveryIntervalLabels.find(el => el.htmlFor === input.id);
    label?.classList.toggle('d-none', visible && !allowed);
  });
  if (visible && !getCheckedInterval()) {
    const first = deliveryIntervalInput.find(input => !input.disabled);
    if (first) first.checked = true;
  }
}

function renderDeliveryDates(shippingValue) {
  deliveryDatesLables.forEach(label => {
    const input = deliveryDatesInput.find(el => el.id === label.htmlFor);
    if (!input) return;
    // Не дублируем стоимость при повторной отрисовке фрагментов.
    label.querySelector('.delivery-date-price')?.remove();
    // Сохраняем исходную разметку даты и добавляем стоимость отдельным элементом.
    if (!isMkadMethod(shippingValue)) return;
    const conditions = getDeliveryConditions(input.value);
    const inMkad = shippingValue === DELIVERY.deliveryInMKAD;
    const amount = inMkad ? conditions.priceInMkad : conditions.priceOutMkad;
    if (!conditions.courier && amount == null) return;
    const price = document.createElement('span');
    price.className = 'delivery-date-price';
    price.textContent = conditions.courier ? 'по тарифу КС' : `${amount}₽`;
    label.appendChild(price);
  });
}

function renderDeliveryIntervals(shippingValue) {
  const conditions = getDeliveryConditions(checkedDate);
  deliveryIntervalLabels.forEach(label => {
    label.querySelector('.delivery-interval-markup')?.remove();
    const input = deliveryIntervalInput.find(el => el.id === label.htmlFor);
    if (!input || input.disabled || !isMkadMethod(shippingValue) || conditions.courier) return;
    const price = document.createElement('span');
    price.className = 'delivery-interval-markup';
    price.textContent = `+${conditions.intervalMarkups?.[input.value] ?? 0}₽`;
    label.appendChild(price);
  });
}

function hideCheckoutFields() {
  const pickup = checkedShippingMethod === DELIVERY.localPickupId;
  document.querySelector('#billing_address_1_field')?.classList.toggle('d-none', pickup);
  document.querySelector('.additional-address-field')?.classList.toggle('d-none', pickup);
  const inn = document.querySelector('#additional_inn');
  if (inn) {
    const cheque = document.querySelector('input[name="payment_method"]:checked')?.value === 'cheque';
    inn.classList.toggle('d-none', !cheque);
    if (!cheque) inn.value = '';
  }
}

function deliverySignature() {
  return JSON.stringify([checkedShippingMethod, checkedDate, checkedInterval]);
}

function requestDeliveryUpdate() {
  lastRequested = deliverySignature();
  // WooCommerce отправит выбранную дату и интервал в update_order_review.
  // Дополнительный AJAX-запрос не нужен: он мог конкурировать с пересчётом WooCommerce.
  jQuery(document.body).trigger('update_checkout');
}

function getOrderParametrs(event, restore = false) {
  const previousDate = checkedDate;
  const previousInterval = checkedInterval;
  refreshDeliveryElements();
  checkedShippingMethod = getCheckedShippingMethod();
  ensureDeliveryIntervalOptions();
  if (restore) {
    const date = deliveryDatesInput.find(input => input.value === previousDate);
    if (date) date.checked = true;
    const interval = deliveryIntervalInput.find(input => input.value === previousInterval);
    if (interval) interval.checked = true;
  }
  applyDateRestrictions();
  checkedDate = getCheckedDate();
  updateDeliveryIntervalVisibility();
  checkedInterval = getCheckedInterval();
  hideCheckoutFields();
  renderDeliveryDates(checkedShippingMethod);
  renderDeliveryIntervals(checkedShippingMethod);
  if (!event || event.target?.matches?.('input.shipping_method, input[name="delivery_dates"], input[name="additional_delivery_interval"]')) {
    requestDeliveryUpdate();
  } else if (restore && deliverySignature() !== lastRequested) {
    // Если выбранная дата или интервал исчезли после обновления, отправляем новую комбинацию один раз.
    requestDeliveryUpdate();
  }
}

if (checkoutForm) {
  const initializeDelivery = () => {
    refreshDeliveryElements();
    selectDefaultDeliveryDate();
    getOrderParametrs();
    checkoutForm.addEventListener('change', getOrderParametrs);
    jQuery(document.body).on('updated_checkout', function(event) {
      getOrderParametrs(event, true);
    });
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeDelivery);
  } else {
    initializeDelivery();
  }
}

function updatePaymentNotice() {
  const payment = document.querySelector('#payment');
  if (!payment) return;
  const notice = payment.querySelector('.payment-notice');
  if (!notice) return;
  const selected = payment.querySelector('input[name="payment_method"]:checked');
  notice.classList.toggle('is-visible', selected?.value === 'tbank');
}

document.addEventListener('DOMContentLoaded', updatePaymentNotice);
document.addEventListener('change', function(event) {
  if (event.target.matches('input[name="payment_method"]')) updatePaymentNotice();
});
jQuery(document.body).on('updated_checkout', updatePaymentNotice);
