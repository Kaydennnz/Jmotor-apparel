const checkoutMessage = document.getElementById('checkout-message');
const emptyCart = document.getElementById('empty-cart');
const checkoutContent = document.getElementById('checkout-content');
const checkoutItems = document.getElementById('checkout-items');
const checkoutTotal = document.getElementById('checkout-total');
const checkoutForm = document.getElementById('checkout-form');
const addressFields = document.getElementById('address-fields');
const savedAddress = document.getElementById('saved-address');
const editAddressButton = document.getElementById('edit-address');
const gcashFields = document.getElementById('gcash-fields');
const gcashInstructions = document.getElementById('gcash-instructions');
const referenceInput = document.getElementById('reference-number');
const cardFields = document.getElementById('card-fields');
const cardNumberInput = document.getElementById('card-number');
const cardExpiryInput = document.getElementById('card-expiry');
const cardCvvInput = document.getElementById('card-cvv');
const cardError = document.getElementById('card-error');
const noPaymentMethods = document.getElementById('no-payment-methods');
const placeOrderButton = document.getElementById('place-order');

let hasSavedAddress = false;
let editingAddress = false;
let currentCartTotal = 0;
let shopSettings = null;

// Format an amount in Philippine pesos.
function formatPrice(amount) {
  return `₱${Number(amount).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

// Redirect to login when a protected API says the session is missing.
function redirectIfUnauthorized(response) {
  if (response.status === 401) {
    window.location.assign('/login.html');
    return true;
  }
  return false;
}

// Load the cart summary, saved shipping address, and public shop settings.
async function loadCheckout() {
  checkoutMessage.textContent = 'Loading checkout...';

  try {
    const [cartResponse, addressResponse, settingsResponse] = await Promise.all([
      fetch('/api/cart'),
      fetch('/api/address'),
      fetch('/api/settings/public'),
    ]);

    if (redirectIfUnauthorized(cartResponse) || redirectIfUnauthorized(addressResponse)) {
      return;
    }

    const cart = await cartResponse.json();
    const address = await addressResponse.json();
    if (!cartResponse.ok) {
      throw new Error(cart.error || 'Could not load your cart.');
    }
    if (!addressResponse.ok) {
      throw new Error(address.error || 'Could not load your saved address.');
    }
    if (settingsResponse.ok) {
      shopSettings = await settingsResponse.json();
    }

    checkoutMessage.textContent = '';
    if (cart.items.length === 0) {
      emptyCart.hidden = false;
      checkoutContent.hidden = true;
      return;
    }

    currentCartTotal = Number(cart.total);
    emptyCart.hidden = true;
    checkoutContent.hidden = false;
    renderCartSummary(cart);
    showAddress(address);
    applyPaymentSettings();
    updatePaymentFields();
  } catch (error) {
    checkoutMessage.textContent = error.message;
  }
}

// Render the items returned by the cart API.
function renderCartSummary(cart) {
  checkoutItems.replaceChildren();

  cart.items.forEach((item) => {
    const row = document.createElement('div');
    row.className = 'checkout-item';

    const details = document.createElement('div');
    const name = document.createElement('p');
    name.className = 'checkout-item-name';
    name.textContent = item.productName;

    const options = document.createElement('p');
    options.className = 'checkout-item-options';
    options.textContent = `${item.size || 'Default size'} · ${item.color || 'Default color'} · Qty ${item.quantity}`;
    details.append(name, options);

    const lineTotal = document.createElement('strong');
    lineTotal.textContent = formatPrice(item.lineTotal);

    row.append(details, lineTotal);
    checkoutItems.append(row);
  });

  checkoutTotal.textContent = formatPrice(cart.total);
}

// Show a saved address or require the customer to enter one.
function showAddress(address) {
  if (!address) {
    hasSavedAddress = false;
    editingAddress = true;
    addressFields.hidden = false;
    setAddressFieldsDisabled(false);
    savedAddress.hidden = true;
    editAddressButton.hidden = true;
    return;
  }

  hasSavedAddress = true;
  editingAddress = false;
  setAddressField('recipientName', address.recipient_name);
  setAddressField('phone', address.recipient_phone);
  setAddressField('street', address.street_address);
  setAddressField('barangay', address.barangay);
  setAddressField('city', address.city);
  setAddressField('province', address.province);
  setAddressField('postalCode', address.postal_code);

  savedAddress.replaceChildren();
  [
    address.recipient_name,
    address.recipient_phone,
    address.street_address,
    address.barangay,
    address.city,
    address.province,
    address.postal_code,
  ].forEach((value) => {
    const line = document.createElement('p');
    line.textContent = value;
    savedAddress.append(line);
  });

  savedAddress.hidden = false;
  addressFields.hidden = true;
  setAddressFieldsDisabled(true);
  editAddressButton.hidden = false;
}

// Keep hidden address inputs out of validation and submitted form data.
function setAddressFieldsDisabled(disabled) {
  addressFields.querySelectorAll('input').forEach((input) => {
    input.disabled = disabled;
  });
}

// Fill one address form input.
function setAddressField(name, value) {
  checkoutForm.elements[name].value = value || '';
}

// Toggle between the saved address and editable address fields.
function toggleAddressEdit() {
  editingAddress = !editingAddress;
  addressFields.hidden = !editingAddress;
  setAddressFieldsDisabled(!editingAddress);
  savedAddress.hidden = editingAddress;
  editAddressButton.textContent = editingAddress ? 'Use saved address' : 'Edit address';
}

// Luhn check for simulated card validation (browser only).
function passesLuhn(digits) {
  let sum = 0;
  let shouldDouble = false;
  for (let i = digits.length - 1; i >= 0; i -= 1) {
    let digit = Number(digits[i]);
    if (shouldDouble) {
      digit *= 2;
      if (digit > 9) {
        digit -= 9;
      }
    }
    sum += digit;
    shouldDouble = !shouldDouble;
  }
  return sum % 10 === 0;
}

// Validate demo card fields in the browser only; never send them to the server.
function validateCardFields() {
  const digits = cardNumberInput.value.replace(/[\s-]/g, '');
  if (!/^\d{13,19}$/.test(digits) || !passesLuhn(digits)) {
    return 'Enter a valid card number.';
  }

  const expiryMatch = /^(\d{2})\/(\d{2})$/.exec(cardExpiryInput.value.trim());
  if (!expiryMatch) {
    return 'Enter expiry as MM/YY.';
  }
  const month = Number(expiryMatch[1]);
  const year = 2000 + Number(expiryMatch[2]);
  if (month < 1 || month > 12) {
    return 'Enter a valid expiry month (01-12).';
  }
  const now = new Date();
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth() + 1;
  if (year < currentYear || (year === currentYear && month < currentMonth)) {
    return 'Card expiry must be in the future.';
  }

  if (!/^\d{3,4}$/.test(cardCvvInput.value.trim())) {
    return 'Enter a 3- or 4-digit CVV.';
  }
  return '';
}

// Hide disabled payment methods based on public shop settings.
function applyPaymentSettings() {
  if (!shopSettings) {
    return;
  }
  const enabledMap = {
    cod: Boolean(shopSettings.payment_cod_enabled),
    gcash: Boolean(shopSettings.payment_gcash_enabled),
    card: Boolean(shopSettings.payment_card_enabled),
  };

  let enabledCount = 0;
  let firstEnabled = null;
  checkoutForm.querySelectorAll('[data-payment-option]').forEach((optionEl) => {
    const method = optionEl.dataset.paymentOption;
    const enabled = enabledMap[method] !== false;
    const radio = optionEl.querySelector('input[type="radio"]');
    optionEl.hidden = !enabled;
    if (radio) {
      radio.disabled = !enabled;
      if (!enabled && radio.checked) {
        radio.checked = false;
      }
      if (enabled) {
        enabledCount += 1;
        if (!firstEnabled) {
          firstEnabled = radio;
        }
        radio.required = enabledCount === 1;
      }
    }
  });

  if (noPaymentMethods) {
    noPaymentMethods.hidden = enabledCount > 0;
  }
  placeOrderButton.disabled = enabledCount === 0;
  if (firstEnabled && !checkoutForm.elements.paymentMethod.value) {
    firstEnabled.required = true;
  }
}

// Show GCash instructions or simulated Card fields based on selection.
function updatePaymentFields() {
  const paymentMethod = checkoutForm.elements.paymentMethod.value;
  const isGcash = paymentMethod === 'gcash';
  const isCard = paymentMethod === 'card';

  gcashFields.hidden = !isGcash;
  referenceInput.required = isGcash;
  if (isGcash && shopSettings) {
    gcashInstructions.textContent = `Send ${formatPrice(currentCartTotal)} to ${shopSettings.gcash_name} (${shopSettings.gcash_number}), then enter your reference number below.`;
  } else if (isGcash) {
    gcashInstructions.textContent = `Send ${formatPrice(currentCartTotal)} via GCash, then enter your reference number below.`;
  }

  cardFields.hidden = !isCard;
  cardNumberInput.required = isCard;
  cardExpiryInput.required = isCard;
  cardCvvInput.required = isCard;
  cardError.textContent = '';
}

// Place an order with the fields accepted by the checkout endpoint.
async function placeOrder(event) {
  event.preventDefault();
  checkoutMessage.textContent = '';
  cardError.textContent = '';

  const formData = new FormData(checkoutForm);
  const paymentMethod = formData.get('paymentMethod');

  if (paymentMethod === 'card') {
    const cardValidationError = validateCardFields();
    if (cardValidationError) {
      cardError.textContent = cardValidationError;
      return;
    }
  }

  placeOrderButton.disabled = true;

  const body = { paymentMethod };
  if (paymentMethod === 'gcash') {
    body.referenceNumber = formData.get('referenceNumber');
  }
  if (!hasSavedAddress || editingAddress) {
    body.address = {
      recipientName: formData.get('recipientName'),
      phone: formData.get('phone'),
      street: formData.get('street'),
      barangay: formData.get('barangay'),
      city: formData.get('city'),
      province: formData.get('province'),
      postalCode: formData.get('postalCode'),
    };
  }

  try {
    const response = await fetch('/api/checkout', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const result = await response.json();

    if (redirectIfUnauthorized(response)) {
      return;
    }
    if (!response.ok) {
      checkoutMessage.textContent = result.error || result.message || 'Could not place your order.';
      return;
    }

    window.location.assign(`/orders.html?new=${encodeURIComponent(result.orderId)}`);
  } catch (error) {
    checkoutMessage.textContent = 'Could not reach the server. Please try again.';
  } finally {
    placeOrderButton.disabled = false;
  }
}

editAddressButton.addEventListener('click', toggleAddressEdit);
checkoutForm.querySelectorAll('input[name="paymentMethod"]').forEach((input) => {
  input.addEventListener('change', updatePaymentFields);
});
checkoutForm.addEventListener('submit', placeOrder);

loadCheckout();
