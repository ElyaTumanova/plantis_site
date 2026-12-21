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

let deliveryCommentState = null;
let deliveryCommentAnimation = null;

function refreshDeliveryCommentState() {
  const node = document.querySelector('#plnt-delivery-comment-state');
  if (!node) return;
  try {
    deliveryCommentState = { ...deliveryCommentState, ...JSON.parse(node.dataset.state) };
  } catch (error) {
    // При отсутствии корректного состояния оставляем текущий комментарий.
  }
}

function getDeliveryCommentKeys() {
  if (!deliveryCommentState?.enabled || !checkedShippingMethod) return [];
  const { hour, threshold } = deliveryCommentState;
  const conditions = getDeliveryConditions(checkedDate);
  const keys = [];
  if (isMkadMethod(checkedShippingMethod)) {
    if (conditions.urgent) {
      if (conditions.courier) keys.push('urgent-courier');
      if (hour < 18) keys.push('urgent');
      if (hour >= 20) keys.push('late');
    } else {
      if (conditions.courier) keys.push('date-courier');
      keys.push(hour < 20 ? 'normal' : 'late');
    }
    if (!conditions.courier && threshold > 0) keys.push('small-order');
  } else if (checkedShippingMethod === DELIVERY.deliveryLongId) {
    keys.push('long-distance');
  } else if (checkedShippingMethod === DELIVERY.deliveryPochtaId) {
    keys.push('post');
  } else if (checkedShippingMethod === DELIVERY.localPickupId) {
    keys.push('pickup');
  } else if (checkedShippingMethod === DELIVERY.deliveryCourierId) {
    keys.push('courier');
  }
  return keys;
}

function updateDeliveryComment(fromServer = false) {
  const block = document.querySelector('.checkout__comment');
  const templates = document.querySelector('#plnt-delivery-comment-templates');
  if (!block || !templates || !deliveryCommentState) return;

  const keys = fromServer ? deliveryCommentState.keys : getDeliveryCommentKeys();
  const nodes = keys.map(key => {
    const source = templates.content.querySelector(`[data-comment-key="${key}"]`);
    if (!source) return null;
    const node = source.cloneNode(true);
    node.querySelectorAll('[data-comment-value]').forEach(value => {
      value.textContent = deliveryCommentState[value.dataset.commentValue] ?? '';
    });
    return node;
  }).filter(Boolean);

  // Не меняем DOM, если текст уже актуален (в том числе после AJAX).
  if (block.hidden === !nodes.length && block.children.length === nodes.length && nodes.every((node, i) => node.isEqualNode(block.children[i]))) return;

  const oldHeight = block.hidden ? 0 : block.getBoundingClientRect().height;
  deliveryCommentAnimation?.cancel();
  deliveryCommentAnimation = null;
  block.replaceChildren(...nodes);
  block.hidden = !nodes.length;
  block.style.display = nodes.length ? '' : 'none';
  if (!nodes.length || !block.animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const newHeight = block.getBoundingClientRect().height;
  if (oldHeight !== newHeight) {
    deliveryCommentAnimation = block.animate([
      { height: `${oldHeight}px`, overflow: 'hidden', boxSizing: 'border-box' },
      { height: `${newHeight}px`, overflow: 'hidden', boxSizing: 'border-box' }
    ], { duration: 180, easing: 'ease-out' });
  }
  nodes.forEach(node => node.animate([{ opacity: 0.65 }, { opacity: 1 }], { duration: 150, easing: 'ease-out' }));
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
  if (restore || !deliveryCommentState) refreshDeliveryCommentState();
  if (!event || event.target?.matches?.('input.shipping_method, input[name="delivery_dates"], input[name="additional_delivery_interval"]')) {
    updateDeliveryComment();
    requestDeliveryUpdate();
  } else if (restore && deliverySignature() !== lastRequested) {
    // Если выбранная дата или интервал исчезли после обновления, отправляем новую комбинацию один раз.
    updateDeliveryComment();
    requestDeliveryUpdate();
  } else if (restore) {
    // Сервер подтверждает фактические условия доставки после пересчёта.
    updateDeliveryComment(true);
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


// Плавное изменение высоты AJAX-фрагментов чекаута.
if (checkoutForm) {
  const checkoutFragments = [
    '#payment',
    '.cart_totals__wrap'
  ];

  const fragmentHeights = new Map();
  const fragmentAnimations = new Map();

  jQuery(document).on('ajaxSend', function(event, xhr, settings) {
    if (!settings.url?.includes('wc-ajax=update_order_review')) return;

    fragmentHeights.clear();

    checkoutFragments.forEach(selector => {
      const element = document.querySelector(selector);
      if (!element) return;

      fragmentHeights.set(
        selector,
        element.getBoundingClientRect().height
      );

      fragmentAnimations.get(selector)?.cancel();
    });
  });

  jQuery(document.body).on('updated_checkout', function() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      fragmentHeights.clear();
      return;
    }

    checkoutFragments.forEach(selector => {
      const element = document.querySelector(selector);
      const oldHeight = fragmentHeights.get(selector);

      if (!element || !element.animate || oldHeight === undefined) return;

      const newHeight = element.getBoundingClientRect().height;

      if (Math.abs(oldHeight - newHeight) < 1) return;

      const animation = element.animate([
        {
          height: `${oldHeight}px`,
          overflow: 'hidden',
          boxSizing: 'border-box'
        },
        {
          height: `${newHeight}px`,
          overflow: 'hidden',
          boxSizing: 'border-box'
        }
      ], {
        duration: 200,
        easing: 'ease-out'
      });

      fragmentAnimations.set(selector, animation);
    });

    fragmentHeights.clear();
  });
}