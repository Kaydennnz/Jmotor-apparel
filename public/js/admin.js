const adminMessage = document.getElementById('admin-message');
const adminApp = document.getElementById('admin-app');
const adminDashboard = document.getElementById('admin-dashboard');
const adminProducts = document.getElementById('admin-products');
const adminStaffList = document.getElementById('admin-staff-list');
const adminReports = document.getElementById('admin-reports');
const productDialog = document.getElementById('product-dialog');
const productForm = document.getElementById('product-form');
const variantDialog = document.getElementById('variant-dialog');
const variantForm = document.getElementById('variant-form');
const staffDialog = document.getElementById('staff-dialog');
const staffForm = document.getElementById('staff-form');
const settingsForm = document.getElementById('settings-form');
const productSearchInput = document.getElementById('product-search');
const productCategoryFilter = document.getElementById('product-category-filter');
const productsPaginationEl = document.getElementById('admin-products-pagination');
const reportsRangeSelect = document.getElementById('reports-range');
const reportsCustomDates = document.getElementById('reports-custom-dates');
const reportsStartDate = document.getElementById('reports-start-date');
const reportsEndDate = document.getElementById('reports-end-date');
const reportsApplyDates = document.getElementById('reports-apply-dates');
const reportsExportCsvBtn = document.getElementById('reports-export-csv');

let categories = [];
let editingProductId = null;
let editingVariantId = null;
let editingVariantOriginal = null;
let variantProductId = null;
let orderManager = null;
let panelShell = null;
let productsPage = 1;
let reportsPage = 1;
let productSearchTimer = null;
let dashboardChart = null;
let dashboardChartDays = 7;
const expandedProductIds = new Set();

function setMessage(message) {
  adminMessage.textContent = message;
}

function clearFormErrors(form) {
  form.querySelectorAll('.field-error').forEach((el) => {
    el.textContent = '';
  });
}

function setFieldError(form, field, message) {
  const el = form.querySelector(`[data-error-for="${field}"]`);
  if (el) {
    el.textContent = message;
  }
}

function createTextElement(tag, className, text) {
  const element = document.createElement(tag);
  if (className) {
    element.className = className;
  }
  element.textContent = text;
  return element;
}

function createButton(label, action, className = 'admin-small-button') {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = className;
  button.textContent = label;
  button.addEventListener('click', action);
  return button;
}

async function initializeAdminPage() {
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
    if (user.role !== 'admin') {
      setMessage('Access denied');
      return;
    }

    panelShell = initPanelShell({
      user,
      onSectionChange: (section) => loadSection(section),
    });

    adminApp.hidden = false;
    categories = await requestJson('/api/categories');
    populateCategoryOptions();
    orderManager = initOrderManager(document.getElementById('admin-orders-root'), {
      onOrderUpdated: () => loadDashboard(),
    });
    await loadDashboard();
  } catch (error) {
    setMessage(error.message);
  }
}

async function loadSection(section) {
  setMessage(`Loading ${section}...`);
  try {
    if (section === 'dashboard') {
      await loadDashboard();
    } else if (section === 'orders' && orderManager) {
      await orderManager.reload();
    } else if (section === 'products') {
      await loadProducts();
    } else if (section === 'staff') {
      await loadStaff();
    } else if (section === 'reports') {
      await loadReports();
    } else if (section === 'settings') {
      await loadSettings();
    }
    setMessage('');
  } catch (error) {
    setMessage(error.message);
  }
}

async function loadDashboard() {
  const data = await requestJson('/api/admin/dashboard');
  adminDashboard.replaceChildren();

  const cardsGrid = createEl('div', 'dashboard-grid');
  const cardSpecs = [
    {
      label: 'Sales today',
      value: formatPrice(data.cards.salesToday),
      sub: 'Delivered today (PH time)',
      onClick: () => {
        panelShell.switchSection('orders', { skipCallback: true });
        orderManager.applyFilters({ status: 'delivered', range: 'today' });
      },
    },
    {
      label: 'Orders today',
      value: String(data.cards.ordersToday),
      sub: 'Placed today (PH time)',
      onClick: () => {
        panelShell.switchSection('orders', { skipCallback: true });
        orderManager.applyFilters({ range: 'today' });
      },
    },
    {
      label: 'Pending orders',
      value: String(data.cards.pendingOrders),
      sub: 'Awaiting confirmation',
      onClick: () => {
        panelShell.switchSection('orders', { skipCallback: true });
        orderManager.applyFilters({ status: 'pending' });
      },
    },
    {
      label: 'Refunds pending',
      value: String(data.cards.refundsPending),
      sub: 'Awaiting refund',
      onClick: () => {
        panelShell.switchSection('orders', { skipCallback: true });
        orderManager.applyFilters({ payment: 'refund_pending' });
      },
    },
    {
      label: 'Low stock',
      value: String(data.cards.lowStockCount),
      sub: `Variants with stock < ${data.lowStockThreshold ?? 5}`,
      onClick: () => {
        panelShell.switchSection('products');
      },
    },
  ];

  cardSpecs.forEach((spec) => {
    const card = createEl('button', 'admin-card dashboard-stat-card dashboard-stat-link');
    card.type = 'button';
    card.append(
      createTextElement('span', 'dashboard-stat-label', spec.label),
      createTextElement('span', 'dashboard-stat-value', spec.value),
      createTextElement('span', 'dashboard-stat-sub', spec.sub)
    );
    card.addEventListener('click', spec.onClick);
    cardsGrid.append(card);
  });

  const lowerGrid = createEl('div', 'dashboard-lower-grid');

  // Today's activity feed
  const activityCard = createEl('section', 'admin-card');
  activityCard.append(createTextElement('h2', '', "Today's activity"));
  if (data.activityFeed.length === 0) {
    activityCard.append(createTextElement('p', 'admin-empty', 'No activity recorded today.'));
  } else {
    const feedList = createEl('ul', 'dashboard-feed-list');
    data.activityFeed.forEach((item) => {
      const li = document.createElement('li');
      const time = formatDate(item.createdAt);
      if (item.type === 'order') {
        const transition = item.oldStatus ? `${item.oldStatus} → ${item.newStatus}` : item.newStatus;
        const reason = item.reason ? ` (${item.reason})` : '';
        li.textContent = `${time} · Order #${item.orderId} ${transition} by ${item.changedByName}${reason}`;
      } else {
        const variantDesc = [item.productName, item.size, item.color].filter(Boolean).join(' ');
        li.textContent = `${time} · Stock: ${variantDesc} ${item.oldStock} → ${item.newStock} by ${item.changedByName} (${item.reason})`;
      }
      feedList.append(li);
    });
    activityCard.append(feedList);
  }

  // Low stock list
  const threshold = data.lowStockThreshold ?? 5;
  const lowStockCard = createEl('section', 'admin-card');
  lowStockCard.append(createTextElement('h2', '', `Low-stock variants (< ${threshold})`));
  if (data.lowStockVariants.length === 0) {
    lowStockCard.append(createTextElement('p', 'admin-empty', `All variants have ${threshold} or more in stock.`));
  } else {
    const list = createEl('ul', 'dashboard-feed-list');
    data.lowStockVariants.forEach((v) => {
      const li = document.createElement('li');
      li.textContent = `#${v.id} · ${v.productName} · ${v.size || 'Default size'} · ${v.color || 'Default color'} · Stock: ${v.stock}`;
      list.append(li);
    });
    lowStockCard.append(list);
  }

  // 5 most recent orders
  const recentCard = createEl('section', 'admin-card dashboard-recent-card');
  recentCard.append(createTextElement('h2', '', 'Recent orders'));
  if (data.recentOrders.length === 0) {
    recentCard.append(createTextElement('p', 'admin-empty', 'No orders yet.'));
  } else {
    const tableWrap = createEl('div', 'table-scroll');
    const table = createEl('table', 'panel-table');
    const thead = document.createElement('thead');
    const hRow = document.createElement('tr');
    ['Order #', 'Date', 'Customer', 'Status', 'Total', 'Payment'].forEach((col) => {
      const th = createEl('th', '', col);
      th.scope = 'col';
      hRow.append(th);
    });
    thead.append(hRow);
    const tbody = document.createElement('tbody');
    data.recentOrders.forEach((order) => {
      const row = createEl('tr', 'panel-clickable-row');
      row.tabIndex = 0;
      row.append(
        createTextElement('td', '', `#${order.id}`),
        createTextElement('td', '', formatDate(order.created_at)),
        createTextElement('td', '', order.customerName || '—'),
        createTextElement('td', '', order.status),
        createTextElement('td', '', formatPrice(order.total)),
        createTextElement('td', '', `${order.paymentMethod || '—'} · ${order.paymentStatus || '—'}`)
      );
      const open = () => orderManager.openOrder(order.id);
      row.addEventListener('click', open);
      row.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          open();
        }
      });
      tbody.append(row);
    });
    table.append(thead, tbody);
    tableWrap.append(table);
    recentCard.append(tableWrap);
  }

  // Daily sales chart (7d / 30d)
  const chartCard = createEl('section', 'admin-card dashboard-chart-card');
  const chartHeader = createEl('div', 'dashboard-chart-header');
  chartHeader.append(createTextElement('h2', '', 'Daily delivered sales'));

  const toggleGroup = createEl('div', 'dashboard-chart-toggle');
  const btn7 = createButton('Last 7 days', () => {
    dashboardChartDays = 7;
    renderSalesChart();
  }, 'secondary-button admin-small-button');
  const btn30 = createButton('Last 30 days', () => {
    dashboardChartDays = 30;
    renderSalesChart();
  }, 'secondary-button admin-small-button');
  toggleGroup.append(btn7, btn30);
  chartHeader.append(toggleGroup);

  const chartWrap = createEl('div', 'dashboard-chart-wrap');
  const canvas = document.createElement('canvas');
  canvas.setAttribute('aria-label', 'Daily delivered sales chart');
  chartWrap.append(canvas);
  chartCard.append(chartHeader, chartWrap);

  function renderSalesChart() {
    btn7.classList.toggle('is-active', dashboardChartDays === 7);
    btn30.classList.toggle('is-active', dashboardChartDays === 30);

    if (dashboardChart) {
      dashboardChart.destroy();
      dashboardChart = null;
    }

    const series = dashboardChartDays === 30 ? data.dailySales30 : data.dailySales7;
    if (typeof window.Chart !== 'function') {
      chartWrap.replaceChildren(createTextElement('p', 'admin-empty', 'Chart library could not be loaded.'));
      return;
    }

    dashboardChart = new window.Chart(canvas, {
      type: 'bar',
      data: {
        labels: series.map((d) => d.date.slice(5)),
        datasets: [{
          label: 'Sales (PHP)',
          data: series.map((d) => d.sales),
          backgroundColor: '#1f4f38',
          borderRadius: 4,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: (ctx) => formatPrice(ctx.parsed.y),
            },
          },
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: {
              callback: (val) => `₱${Number(val).toLocaleString('en-PH')}`,
            },
          },
        },
      },
    });
  }

  lowerGrid.append(activityCard, lowStockCard);
  adminDashboard.append(cardsGrid, chartCard, lowerGrid, recentCard);
  renderSalesChart();
}

function populateCategoryOptions() {
  const select = document.getElementById('product-category');
  select.replaceChildren();
  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = 'Choose a category';
  placeholder.disabled = true;
  placeholder.selected = true;
  select.append(placeholder);

  productCategoryFilter.replaceChildren();
  const allOpt = document.createElement('option');
  allOpt.value = '';
  allOpt.textContent = 'All categories';
  productCategoryFilter.append(allOpt);

  categories.forEach((category) => {
    const option = document.createElement('option');
    option.value = String(category.id);
    option.textContent = category.name;
    select.append(option);

    const filterOpt = document.createElement('option');
    filterOpt.value = String(category.id);
    filterOpt.textContent = category.name;
    productCategoryFilter.append(filterOpt);
  });
}

async function loadProducts() {
  const params = new URLSearchParams({
    page: String(productsPage),
    limit: '10',
  });
  if (productCategoryFilter.value) {
    params.set('category', productCategoryFilter.value);
  }
  if (productSearchInput.value.trim()) {
    params.set('q', productSearchInput.value.trim());
  }

  const data = await requestJson(`/api/admin/products?${params.toString()}`);
  productsPage = data.page;
  renderProducts(data.items);
  renderPagination(productsPaginationEl, data, (nextPage) => {
    productsPage = nextPage;
    loadProducts();
  });
}

function renderProducts(products) {
  adminProducts.replaceChildren();
  if (products.length === 0) {
    adminProducts.append(createTextElement('p', 'panel-empty', 'No products match the current filters.'));
    return;
  }

  const table = createEl('table', 'panel-table');
  const thead = document.createElement('thead');
  const hRow = document.createElement('tr');
  ['Product', 'Category', 'Status', 'Variants', 'Actions'].forEach((col) => {
    const th = createEl('th', '', col);
    th.scope = 'col';
    hRow.append(th);
  });
  thead.append(hRow);

  const tbody = document.createElement('tbody');
  products.forEach((product) => {
    const isExpanded = expandedProductIds.has(product.id);
    const row = document.createElement('tr');

    const nameCell = document.createElement('td');
    nameCell.append(createTextElement('strong', '', product.name));
    if (product.description) {
      nameCell.append(createTextElement('p', 'admin-muted', product.description));
    }

    const catCell = createTextElement('td', '', product.category.name);

    const statusCell = document.createElement('td');
    statusCell.append(createTextElement(
      'span',
      `status-badge ${product.active ? 'status-paid' : 'status-cancelled'}`,
      product.active ? 'Active' : 'Inactive'
    ));

    const varCountCell = document.createElement('td');
    const toggleBtn = createButton(
      `${isExpanded ? 'Hide' : 'Show'} (${product.variants.length})`,
      () => {
        if (expandedProductIds.has(product.id)) {
          expandedProductIds.delete(product.id);
        } else {
          expandedProductIds.add(product.id);
        }
        renderProducts(products);
      },
      'secondary-button admin-small-button'
    );
    varCountCell.append(toggleBtn);

    const actionsCell = document.createElement('td');
    const actionsWrap = createEl('div', 'table-actions');
    actionsWrap.append(
      createButton('Edit', () => openProductDialog(product)),
      createButton('Add variant', () => openVariantDialog(product.id))
    );
    actionsCell.append(actionsWrap);

    row.append(nameCell, catCell, statusCell, varCountCell, actionsCell);
    tbody.append(row);

    if (isExpanded) {
      const detailRow = createEl('tr', 'variant-expand-row');
      const detailCell = document.createElement('td');
      detailCell.colSpan = 5;

      if (product.variants.length === 0) {
        detailCell.append(createTextElement('p', 'admin-muted', 'No variants yet.'));
      } else {
        const list = createEl('div', 'admin-variant-list');
        product.variants.forEach((variant) => {
          const vRow = createEl('div', 'admin-variant-item');
          const desc = createTextElement(
            'p',
            '',
            `#${variant.id} · ${variant.size || 'Default size'} · ${variant.color || 'Default color'} · ${formatPrice(variant.price)} · Stock: ${variant.stock} · ${variant.active ? 'Active' : 'Inactive'}`
          );
          const vActions = createEl('div', 'table-actions');
          vActions.append(
            createButton('Edit', () => openVariantDialog(product.id, variant)),
            createButton(
              variant.active ? 'Deactivate' : 'Reactivate',
              () => toggleVariantActive(variant),
              variant.active ? 'danger-button admin-small-button' : 'admin-small-button'
            )
          );
          vRow.append(desc, vActions);
          list.append(vRow);
        });
        detailCell.append(list);
      }

      detailRow.append(detailCell);
      tbody.append(detailRow);
    }
  });

  table.append(thead, tbody);
  adminProducts.append(table);
}

async function toggleVariantActive(variant) {
  const nextActive = !variant.active;
  const label = `${variant.size || 'Default size'} · ${variant.color || 'Default color'}`;
  const { confirmed } = await confirmDialog({
    title: nextActive ? 'Reactivate variant' : 'Deactivate variant',
    message: `${nextActive ? 'Reactivate' : 'Deactivate'} variant #${variant.id} (${label})?`,
    confirmText: nextActive ? 'Reactivate' : 'Deactivate',
    danger: !nextActive,
    onConfirm: () => requestJson(
      `/api/admin/variants/${encodeURIComponent(variant.id)}/active`,
      jsonOptions('PATCH', { active: nextActive })
    ),
  });
  if (confirmed) {
    await refreshProducts();
  }
}

function openProductDialog(product = null) {
  editingProductId = product ? product.id : null;
  document.getElementById('product-dialog-title').textContent = product ? 'Edit product' : 'Add product';
  productForm.elements.name.value = product ? product.name : '';
  productForm.elements.description.value = product ? product.description || '' : '';
  productForm.elements.categoryId.value = product ? String(product.category.id) : '';
  document.getElementById('active-field').hidden = !product;
  document.getElementById('product-active').checked = product ? product.active : true;
  document.getElementById('new-variants-field').hidden = Boolean(product);
  document.getElementById('new-variant-rows').replaceChildren();
  clearFormErrors(productForm);
  if (!product) {
    addVariantRow();
  }
  productDialog.showModal();
}

function addVariantRow(variant = {}) {
  const row = document.createElement('fieldset');
  row.className = 'admin-variant-row';
  const legend = document.createElement('legend');
  legend.textContent = 'Variant';
  row.append(legend);

  const fields = [
    ['size', 'Size', 'text', 30],
    ['color', 'Color', 'text', 50],
    ['price', 'Price (whole number)', 'number', null],
    ['stock', 'Stock', 'number', null],
  ];
  fields.forEach(([name, labelText, type, maxLength]) => {
    const wrapper = document.createElement('div');
    const label = document.createElement('label');
    const input = document.createElement('input');
    const id = `new-variant-${name}-${Math.random().toString(36).slice(2)}`;
    label.htmlFor = id;
    label.textContent = labelText;
    input.id = id;
    input.name = name;
    input.type = type;
    if (maxLength) {
      input.maxLength = maxLength;
    } else {
      input.min = name === 'price' ? '1' : '0';
      input.step = '1';
      input.required = true;
    }
    if (variant[name] !== null && variant[name] !== undefined) {
      input.value = String(variant[name]);
    }
    wrapper.append(label, input);
    row.append(wrapper);
  });

  const remove = createButton('Remove row', () => {
    row.remove();
    updateVariantRowRemoveButtons();
  }, 'admin-remove-button');
  remove.hidden = document.querySelectorAll('.admin-variant-row').length === 0;
  row.append(remove);
  document.getElementById('new-variant-rows').append(row);
  updateVariantRowRemoveButtons();
}

function updateVariantRowRemoveButtons() {
  const rows = document.querySelectorAll('.admin-variant-row');
  rows.forEach((row) => {
    row.querySelector('.admin-remove-button').hidden = rows.length <= 1;
  });
}

function readVariantRow(row) {
  const price = row.querySelector('[name="price"]').valueAsNumber;
  const stock = row.querySelector('[name="stock"]').valueAsNumber;
  return {
    size: row.querySelector('[name="size"]').value.trim() || null,
    color: row.querySelector('[name="color"]').value.trim() || null,
    price,
    stock,
  };
}

function validateVariants(variants) {
  if (variants.length === 0) {
    return 'At least one variant is required.';
  }
  if (variants.some((variant) => !Number.isInteger(variant.price) || variant.price <= 0)) {
    return 'Variant price must be a positive whole number.';
  }
  if (variants.some((variant) => !Number.isInteger(variant.stock) || variant.stock < 0)) {
    return 'Variant stock must be a non-negative whole number.';
  }
  return '';
}

async function saveProduct(event) {
  event.preventDefault();
  clearFormErrors(productForm);
  const name = productForm.elements.name.value.trim();
  const description = productForm.elements.description.value;
  const categoryId = Number(productForm.elements.categoryId.value);
  let valid = true;

  if (!name) {
    setFieldError(productForm, 'name', 'Product name is required.');
    valid = false;
  } else if (name.length > 150) {
    setFieldError(productForm, 'name', 'Name must be 150 characters or fewer.');
    valid = false;
  }
  if (!Number.isInteger(categoryId) || categoryId < 1) {
    setFieldError(productForm, 'categoryId', 'Choose a category.');
    valid = false;
  }

  const body = { name, description, categoryId };
  if (editingProductId !== null) {
    body.active = document.getElementById('product-active').checked;
  } else {
    body.variants = Array.from(
      document.querySelectorAll('.admin-variant-row'),
      readVariantRow
    );
    const validationError = validateVariants(body.variants);
    if (validationError) {
      setFieldError(productForm, 'variants', validationError);
      valid = false;
    }
  }

  if (!valid) {
    return;
  }

  const submitButton = productForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  try {
    if (editingProductId === null) {
      await requestJson('/api/admin/products', jsonOptions('POST', body));
    } else {
      await requestJson(
        `/api/admin/products/${encodeURIComponent(editingProductId)}`,
        jsonOptions('PATCH', body)
      );
    }
    productDialog.close();
    await refreshProducts();
  } catch (error) {
    setFieldError(productForm, 'form', error.message);
  } finally {
    submitButton.disabled = false;
  }
}

async function refreshProducts() {
  setMessage('Refreshing products...');
  try {
    await loadProducts();
    setMessage('');
  } catch (error) {
    setMessage(error.message);
  }
}

function openVariantDialog(productId, variant = null) {
  variantProductId = productId;
  editingVariantId = variant ? variant.id : null;
  editingVariantOriginal = variant ? { price: Number(variant.price), stock: Number(variant.stock) } : null;
  document.getElementById('variant-dialog-title').textContent = variant ? 'Edit variant' : 'Add variant';
  variantForm.elements.size.value = variant ? variant.size || '' : '';
  variantForm.elements.color.value = variant ? variant.color || '' : '';
  variantForm.elements.price.value = variant ? String(variant.price) : '';
  variantForm.elements.stock.value = variant ? String(variant.stock) : '';
  clearFormErrors(variantForm);
  variantDialog.showModal();
}

async function saveVariant(event) {
  event.preventDefault();
  clearFormErrors(variantForm);

  const size = variantForm.elements.size.value.trim() || null;
  const color = variantForm.elements.color.value.trim() || null;
  const price = variantForm.elements.price.valueAsNumber;
  const stock = variantForm.elements.stock.valueAsNumber;
  let valid = true;

  if (size && size.length > 30) {
    setFieldError(variantForm, 'size', 'Size must be 30 characters or fewer.');
    valid = false;
  }
  if (color && color.length > 50) {
    setFieldError(variantForm, 'color', 'Color must be 50 characters or fewer.');
    valid = false;
  }
  if (!Number.isInteger(price) || price <= 0) {
    setFieldError(variantForm, 'price', 'Price must be a positive whole number.');
    valid = false;
  }
  if (!Number.isInteger(stock) || stock < 0) {
    setFieldError(variantForm, 'stock', 'Stock must be a non-negative whole number.');
    valid = false;
  }
  if (!valid) {
    return;
  }

  const variant = { size, color, price, stock };

  if (editingVariantId !== null && editingVariantOriginal) {
    const priceChanged = variant.price !== editingVariantOriginal.price;
    const stockChanged = variant.stock !== editingVariantOriginal.stock;
    const changes = [];
    if (priceChanged) {
      changes.push(`Price: ${formatPrice(editingVariantOriginal.price)} → ${formatPrice(variant.price)}`);
    }
    if (stockChanged) {
      changes.push(`Stock: ${editingVariantOriginal.stock} → ${variant.stock}`);
    }
    if (changes.length > 0) {
      variantDialog.close();
      const { confirmed } = await confirmDialog({
        title: 'Confirm variant changes',
        message: changes.join(' · '),
        confirmText: 'Save changes',
        reasonLabel: stockChanged ? 'Reason for stock change' : '',
        reasonRequired: stockChanged,
        maxLength: 255,
        onConfirm: (reason) => requestJson(
          `/api/admin/variants/${encodeURIComponent(editingVariantId)}`,
          jsonOptions('PATCH', stockChanged ? { ...variant, reason } : variant)
        ),
      });
      if (confirmed) {
        await refreshProducts();
      }
      return;
    }
  }

  const submitButton = variantForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  try {
    if (editingVariantId === null) {
      await requestJson(
        `/api/admin/products/${encodeURIComponent(variantProductId)}/variants`,
        jsonOptions('POST', variant)
      );
    } else {
      await requestJson(
        `/api/admin/variants/${encodeURIComponent(editingVariantId)}`,
        jsonOptions('PATCH', variant)
      );
    }
    variantDialog.close();
    await refreshProducts();
  } catch (error) {
    setFieldError(variantForm, 'form', error.message);
  } finally {
    submitButton.disabled = false;
  }
}

async function loadStaff() {
  const staff = await requestJson('/api/admin/staff');
  adminStaffList.replaceChildren();
  if (staff.length === 0) {
    adminStaffList.append(createTextElement('p', 'panel-empty', 'No staff accounts.'));
    return;
  }

  const table = createEl('table', 'panel-table');
  const thead = document.createElement('thead');
  const hRow = document.createElement('tr');
  ['Name', 'Phone', 'Status', 'Actions'].forEach((col) => {
    const th = createEl('th', '', col);
    th.scope = 'col';
    hRow.append(th);
  });
  thead.append(hRow);

  const tbody = document.createElement('tbody');
  staff.forEach((user) => {
    const row = document.createElement('tr');
    const statusCell = document.createElement('td');
    statusCell.append(createTextElement(
      'span',
      `status-badge ${user.active ? 'status-paid' : 'status-cancelled'}`,
      user.active ? 'Active' : 'Inactive'
    ));

    const actionsCell = document.createElement('td');
    actionsCell.append(createButton(
      user.active ? 'Deactivate' : 'Reactivate',
      () => toggleStaffActive(user),
      user.active ? 'danger-button admin-small-button' : 'admin-small-button'
    ));

    row.append(
      createTextElement('td', '', user.displayName),
      createTextElement('td', '', user.phone),
      statusCell,
      actionsCell
    );
    tbody.append(row);
  });

  table.append(thead, tbody);
  adminStaffList.append(table);
}

async function toggleStaffActive(user) {
  const nextActive = !user.active;
  const { confirmed } = await confirmDialog({
    title: nextActive ? 'Reactivate staff account' : 'Deactivate staff account',
    message: `${nextActive ? 'Reactivate' : 'Deactivate'} ${user.displayName} (${user.phone})?`,
    confirmText: nextActive ? 'Reactivate' : 'Deactivate',
    danger: !nextActive,
    onConfirm: () => requestJson(
      `/api/admin/staff/${encodeURIComponent(user.id)}/active`,
      jsonOptions('PATCH', { active: nextActive })
    ),
  });
  if (confirmed) {
    await loadStaff();
  }
}

function openStaffDialog() {
  staffForm.reset();
  clearFormErrors(staffForm);
  staffDialog.showModal();
}

async function createStaff(event) {
  event.preventDefault();
  clearFormErrors(staffForm);
  setMessage('');

  const displayName = staffForm.elements.displayName.value.trim();
  const phone = staffForm.elements.phone.value.trim();
  const password = staffForm.elements.password.value;
  let valid = true;

  if (!displayName) {
    setFieldError(staffForm, 'displayName', 'Display name is required.');
    valid = false;
  } else if (displayName.length > 100) {
    setFieldError(staffForm, 'displayName', 'Display name must be 100 characters or fewer.');
    valid = false;
  }
  if (!/^09\d{9}$/.test(phone)) {
    setFieldError(staffForm, 'phone', 'Enter a valid 11-digit Philippine mobile number (09XXXXXXXXX).');
    valid = false;
  }
  if (password.length < 8) {
    setFieldError(staffForm, 'password', 'Password must be at least 8 characters.');
    valid = false;
  }
  if (!valid) {
    return;
  }

  const submitButton = staffForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  try {
    const result = await requestJson(
      '/api/admin/staff',
      jsonOptions('POST', { phone, password, displayName })
    );
    staffDialog.close();
    staffForm.reset();
    await loadStaff();
    setMessage(result.message || 'Staff account created.');
  } catch (error) {
    setFieldError(staffForm, 'form', error.message);
  } finally {
    submitButton.disabled = false;
  }
}

function getReportFilterParams() {
  const range = reportsRangeSelect.value || 'all';
  const params = new URLSearchParams({ range });
  if (range === 'custom') {
    if (reportsStartDate.value) {
      params.set('startDate', reportsStartDate.value);
    }
    if (reportsEndDate.value) {
      params.set('endDate', reportsEndDate.value);
    }
  }
  return params;
}

function buildReportTable(headers, rows, emptyText) {
  if (rows.length === 0) {
    return createTextElement('p', 'admin-empty', emptyText);
  }
  const wrap = createEl('div', 'table-scroll');
  const table = createEl('table', 'panel-table');
  const thead = document.createElement('thead');
  const hRow = document.createElement('tr');
  headers.forEach((col) => {
    const th = createEl('th', '', col);
    th.scope = 'col';
    hRow.append(th);
  });
  thead.append(hRow);

  const tbody = document.createElement('tbody');
  rows.forEach((cells) => {
    const tr = document.createElement('tr');
    cells.forEach((cell) => {
      tr.append(createTextElement('td', '', String(cell)));
    });
    tbody.append(tr);
  });

  table.append(thead, tbody);
  wrap.append(table);
  return wrap;
}

async function loadReports() {
  const range = reportsRangeSelect.value || 'all';
  reportsCustomDates.hidden = range !== 'custom';
  if (range === 'custom' && (!reportsStartDate.value || !reportsEndDate.value)) {
    setMessage('Choose a start and end date, then click Apply.');
    return;
  }

  const params = getReportFilterParams();
  params.set('page', String(reportsPage));
  params.set('pageSize', '10');

  const report = await requestJson(`/api/admin/reports?${params.toString()}`);
  reportsPage = report.items.page;

  adminReports.replaceChildren();

  // Summary cards
  const summaryGrid = createEl('div', 'dashboard-grid');
  [
    ['Total sales (delivered)', formatPrice(report.totalSales)],
    ['Units sold', String(report.totalUnits)],
    ['Delivered orders', String(report.deliveredOrderCount)],
  ].forEach(([label, value]) => {
    const card = createEl('section', 'admin-card dashboard-stat-card');
    card.append(
      createTextElement('p', 'dashboard-stat-label', label),
      createTextElement('p', 'dashboard-stat-value', value)
    );
    summaryGrid.append(card);
  });

  // Status + Category + Payment Method grid
  const grid = createEl('div', 'admin-report-grid');

  const countsCard = createEl('section', 'admin-card');
  countsCard.append(createTextElement('h2', '', 'Orders placed in range'));
  const counts = createEl('dl', 'admin-count-list');
  report.orderCounts.forEach((entry) => {
    counts.append(
      createTextElement('dt', '', entry.status),
      createTextElement('dd', '', String(entry.count))
    );
  });
  countsCard.append(counts);

  const catCard = createEl('section', 'admin-card');
  catCard.append(
    createTextElement('h2', '', 'Revenue by category'),
    buildReportTable(
      ['Category', 'Units', 'Revenue'],
      report.byCategory.map((c) => [c.categoryName, c.unitsSold, formatPrice(c.revenue)]),
      'No delivered sales in this range.'
    )
  );

  const payCard = createEl('section', 'admin-card');
  payCard.append(
    createTextElement('h2', '', 'Revenue by payment method'),
    buildReportTable(
      ['Method', 'Orders', 'Revenue'],
      report.byPaymentMethod.map((p) => [p.method, p.orderCount, formatPrice(p.revenue)]),
      'No delivered sales in this range.'
    )
  );

  grid.append(countsCard, catCard, payCard);

  // Sales per product
  const productCard = createEl('section', 'admin-card report-table-card');
  productCard.append(
    createTextElement('h2', '', 'Sales per product'),
    buildReportTable(
      ['Rank', 'Product', 'Category', 'Units sold', 'Revenue'],
      report.byProduct.map((p) => [`#${p.rank}`, p.productName, p.categoryName, p.unitsSold, formatPrice(p.revenue)]),
      'No delivered product sales in this range.'
    )
  );

  // Sales per variant (paginated)
  const variantCard = createEl('section', 'admin-card report-table-card');
  variantCard.append(
    createTextElement('h2', '', 'Sales per variant'),
    buildReportTable(
      ['Rank', 'Product', 'Variant', 'Category', 'Units sold', 'Revenue'],
      report.items.items.map((v) => [
        `#${v.rank}`,
        v.productName,
        `${v.size || 'Default size'} · ${v.color || 'Default color'}`,
        v.categoryName,
        v.unitsSold,
        formatPrice(v.revenue),
      ]),
      'No delivered variant sales in this range.'
    )
  );
  const pagWrap = createEl('div', 'pagination-container');
  renderPagination(pagWrap, report.items, (nextPage) => {
    reportsPage = nextPage;
    loadReports().catch((err) => setMessage(err.message));
  });
  variantCard.append(pagWrap);

  adminReports.append(summaryGrid, grid, productCard, variantCard);
}

async function loadSettings() {
  clearFormErrors(settingsForm);
  const settings = await requestJson('/api/admin/settings');
  settingsForm.elements.shop_name.value = settings.shop_name || '';
  settingsForm.elements.contact_phone.value = settings.contact_phone || '';
  settingsForm.elements.address.value = settings.address || '';
  settingsForm.elements.gcash_name.value = settings.gcash_name || '';
  settingsForm.elements.gcash_number.value = settings.gcash_number || '';
  settingsForm.elements.low_stock_threshold.value = String(settings.low_stock_threshold ?? 5);
  settingsForm.elements.payment_cod_enabled.checked = settings.payment_cod_enabled !== false;
  settingsForm.elements.payment_gcash_enabled.checked = settings.payment_gcash_enabled !== false;
  settingsForm.elements.payment_card_enabled.checked = settings.payment_card_enabled !== false;
}

async function saveSettings(event) {
  event.preventDefault();
  clearFormErrors(settingsForm);
  setMessage('');

  const thresholdRaw = settingsForm.elements.low_stock_threshold.value;
  const thresholdNum = thresholdRaw === '' ? NaN : Number(thresholdRaw);

  const payload = {
    shop_name: settingsForm.elements.shop_name.value.trim(),
    contact_phone: settingsForm.elements.contact_phone.value.trim(),
    address: settingsForm.elements.address.value.trim(),
    gcash_name: settingsForm.elements.gcash_name.value.trim(),
    gcash_number: settingsForm.elements.gcash_number.value.trim(),
    low_stock_threshold: thresholdNum,
    payment_cod_enabled: settingsForm.elements.payment_cod_enabled.checked,
    payment_gcash_enabled: settingsForm.elements.payment_gcash_enabled.checked,
    payment_card_enabled: settingsForm.elements.payment_card_enabled.checked,
  };

  let valid = true;
  if (!payload.shop_name) {
    setFieldError(settingsForm, 'shop_name', 'Shop name is required.');
    valid = false;
  }
  if (!/^09\d{9}$/.test(payload.contact_phone)) {
    setFieldError(settingsForm, 'contact_phone', 'Enter a valid 11-digit number (09XXXXXXXXX).');
    valid = false;
  }
  if (!payload.address) {
    setFieldError(settingsForm, 'address', 'Shop address is required.');
    valid = false;
  }
  if (!payload.gcash_name) {
    setFieldError(settingsForm, 'gcash_name', 'GCash account name is required.');
    valid = false;
  }
  if (!/^09\d{9}$/.test(payload.gcash_number)) {
    setFieldError(settingsForm, 'gcash_number', 'Enter a valid 11-digit number (09XXXXXXXXX).');
    valid = false;
  }
  if (!Number.isInteger(payload.low_stock_threshold) || payload.low_stock_threshold < 0) {
    setFieldError(settingsForm, 'low_stock_threshold', 'Enter a whole number 0 or greater.');
    valid = false;
  }
  if (!valid) {
    return;
  }

  const { confirmed } = await confirmDialog({
    title: 'Save shop settings',
    message: 'Update shop contact, payment method, and threshold settings?',
    confirmText: 'Save settings',
    onConfirm: () => requestJson('/api/admin/settings', jsonOptions('PUT', payload)),
  });

  if (confirmed) {
    setMessage('Settings saved.');
  }
}

document.getElementById('add-product-button').addEventListener('click', () => openProductDialog());
document.getElementById('open-staff-dialog').addEventListener('click', openStaffDialog);
document.getElementById('add-variant-row').addEventListener('click', () => addVariantRow());
document.querySelectorAll('[data-close-dialog]').forEach((button) => {
  button.addEventListener('click', () => button.closest('dialog').close());
});
productCategoryFilter.addEventListener('change', () => {
  productsPage = 1;
  loadProducts();
});
productSearchInput.addEventListener('input', () => {
  clearTimeout(productSearchTimer);
  productSearchTimer = setTimeout(() => {
    productsPage = 1;
    loadProducts();
  }, 250);
});
reportsRangeSelect.addEventListener('change', () => {
  reportsPage = 1;
  if (reportsRangeSelect.value === 'custom') {
    reportsCustomDates.hidden = false;
    return;
  }
  reportsCustomDates.hidden = true;
  loadReports().catch((err) => setMessage(err.message));
});
reportsApplyDates.addEventListener('click', () => {
  reportsPage = 1;
  setMessage('');
  loadReports().catch((err) => setMessage(err.message));
});
reportsExportCsvBtn.addEventListener('click', () => {
  const range = reportsRangeSelect.value || 'all';
  if (range === 'custom' && (!reportsStartDate.value || !reportsEndDate.value)) {
    setMessage('Choose a start and end date before exporting.');
    return;
  }
  const params = getReportFilterParams();
  window.location.assign(`/api/admin/reports/export?${params.toString()}`);
});
productForm.addEventListener('submit', saveProduct);
variantForm.addEventListener('submit', saveVariant);
staffForm.addEventListener('submit', createStaff);
settingsForm.addEventListener('submit', saveSettings);

initializeAdminPage();
