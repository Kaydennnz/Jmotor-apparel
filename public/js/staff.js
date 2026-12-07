const staffMessage = document.getElementById('staff-message');
const staffApp = document.getElementById('staff-app');
const staffStockForm = document.getElementById('staff-stock-form');
const productSelect = document.getElementById('stock-product');
const variantSelect = document.getElementById('stock-variant');
const stockCurrent = document.getElementById('stock-current');

let orderManager = null;
let staffProducts = [];

function setMessage(message) {
  staffMessage.textContent = message;
}

function clearStockErrors() {
  staffStockForm.querySelectorAll('.field-error').forEach((el) => {
    el.textContent = '';
  });
}

function setStockError(field, message) {
  const el = staffStockForm.querySelector(`[data-error-for="${field}"]`);
  if (el) {
    el.textContent = message;
  }
}

async function initializeStaffPage() {
  try {
    const response = await fetch('/api/auth/me');
    if (response.status === 401) {
      window.location.assign('/login.html');
      return;
    }
    const user = await response.json();
    if (!response.ok) {
      throw new Error(user.error || user.message || 'Could not verify your account.');
    }
    if (user.role !== 'staff' && user.role !== 'admin') {
      setMessage('Access denied');
      return;
    }

    initPanelShell({
      user,
      onSectionChange: (section) => {
        if (section === 'orders' && orderManager) {
          orderManager.reload();
        } else if (section === 'stock') {
          loadStaffProducts();
        }
      },
    });

    staffApp.hidden = false;
    orderManager = initOrderManager(document.getElementById('staff-orders-root'));
    await Promise.all([orderManager.reload(), loadStaffProducts()]);
  } catch (error) {
    setMessage(error.message);
  }
}

async function loadStaffProducts() {
  try {
    staffProducts = await requestJson('/api/staff/products');
    populateProductPicker();
  } catch (error) {
    setMessage(error.message);
  }
}

function populateProductPicker() {
  const prevProductId = productSelect.value;
  productSelect.replaceChildren();

  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = 'Choose a product';
  productSelect.append(placeholder);

  staffProducts.forEach((product) => {
    const option = document.createElement('option');
    option.value = String(product.id);
    option.textContent = product.active ? product.name : `${product.name} (Inactive)`;
    productSelect.append(option);
  });

  if (prevProductId && staffProducts.some((p) => String(p.id) === prevProductId)) {
    productSelect.value = prevProductId;
  }
  populateVariantPicker();
}

function populateVariantPicker() {
  const prevVariantId = variantSelect.value;
  variantSelect.replaceChildren();

  const product = staffProducts.find((p) => String(p.id) === productSelect.value);
  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = product ? 'Choose a variant' : 'Select a product first';
  variantSelect.append(placeholder);

  if (product) {
    product.variants.forEach((v) => {
      const option = document.createElement('option');
      option.value = String(v.id);
      const label = [v.size || 'Default size', v.color || 'Default color'].join(' · ');
      option.textContent = `${label} (Stock: ${v.stock})`;
      variantSelect.append(option);
    });
    if (prevVariantId && product.variants.some((v) => String(v.id) === prevVariantId)) {
      variantSelect.value = prevVariantId;
    }
  }
  updateCurrentStockDisplay();
}

function getSelectedVariant() {
  const product = staffProducts.find((p) => String(p.id) === productSelect.value);
  if (!product) {
    return null;
  }
  return product.variants.find((v) => String(v.id) === variantSelect.value) || null;
}

function updateCurrentStockDisplay() {
  const variant = getSelectedVariant();
  if (!variant) {
    stockCurrent.textContent = 'Select a product and variant to view current stock.';
    return;
  }
  stockCurrent.textContent = `Current stock: ${variant.stock}`;
}

productSelect.addEventListener('change', () => {
  clearStockErrors();
  populateVariantPicker();
});

variantSelect.addEventListener('change', () => {
  clearStockErrors();
  updateCurrentStockDisplay();
});

staffStockForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  clearStockErrors();
  setMessage('');

  const product = staffProducts.find((p) => String(p.id) === productSelect.value);
  if (!product) {
    setStockError('productId', 'Choose a product.');
    return;
  }

  const variant = getSelectedVariant();
  if (!variant) {
    setStockError('variantId', 'Choose a variant.');
    return;
  }

  const stockRaw = staffStockForm.elements.stock.value;
  const newStock = Number(stockRaw);
  if (stockRaw === '' || !Number.isInteger(newStock) || newStock < 0) {
    setStockError('stock', 'Enter a non-negative whole number.');
    return;
  }

  const variantLabel = `${product.name} (${variant.size || 'Default size'} · ${variant.color || 'Default color'})`;

  const { confirmed } = await confirmDialog({
    title: 'Confirm stock update',
    message: `Update stock for ${variantLabel}: ${variant.stock} → ${newStock}?`,
    confirmText: 'Update stock',
    reasonLabel: 'Reason for stock change',
    reasonRequired: true,
    maxLength: 255,
    onConfirm: async (reason) => {
      await requestJson(`/api/staff/variants/${encodeURIComponent(variant.id)}/stock`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ stock: newStock, reason }),
      });
    },
  });

  if (confirmed) {
    staffStockForm.elements.stock.value = '';
    setMessage('Stock updated.');
    await loadStaffProducts();
  }
});

initializeStaffPage();
