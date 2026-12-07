// Shared Orders manager for Staff and Admin panels.

function initOrderManager(root, { onOrderUpdated } = {}) {
  if (!root) {
    return null;
  }

  let currentPage = 1;
  let activeOrderId = null;
  let searchTimer = null;

  root.replaceChildren();

  // Filter bar
  const filterBar = createEl('div', 'order-filters');

  const searchInput = document.createElement('input');
  searchInput.type = 'search';
  searchInput.placeholder = 'Search order # or customer...';
  searchInput.setAttribute('aria-label', 'Search order number or customer name');

  const statusSelect = createEl('select');
  statusSelect.setAttribute('aria-label', 'Filter by order status');
  [
    ['', 'All statuses'],
    ['pending', 'Pending'],
    ['confirmed', 'Confirmed'],
    ['packed', 'Packed'],
    ['shipped', 'Shipped'],
    ['delivered', 'Delivered'],
    ['cancelled', 'Cancelled'],
  ].forEach(([val, label]) => {
    const opt = createEl('option', '', label);
    opt.value = val;
    statusSelect.append(opt);
  });

  const paymentSelect = createEl('select');
  paymentSelect.setAttribute('aria-label', 'Filter by payment status');
  [
    ['', 'All payments'],
    ['unpaid', 'Unpaid'],
    ['paid', 'Paid'],
    ['rejected', 'Rejected'],
    ['refund_pending', 'Refund pending'],
    ['refunded', 'Refunded'],
  ].forEach(([val, label]) => {
    const opt = createEl('option', '', label);
    opt.value = val;
    paymentSelect.append(opt);
  });

  const rangeSelect = createEl('select');
  rangeSelect.setAttribute('aria-label', 'Filter by date range');
  [
    ['all', 'All dates'],
    ['today', 'Today'],
    ['7d', 'Last 7 days'],
  ].forEach(([val, label]) => {
    const opt = createEl('option', '', label);
    opt.value = val;
    rangeSelect.append(opt);
  });

  filterBar.append(searchInput, statusSelect, paymentSelect, rangeSelect);

  const messageEl = createEl('p', 'page-message');
  messageEl.setAttribute('role', 'status');
  messageEl.setAttribute('aria-live', 'polite');

  const tableWrap = createEl('div', 'table-scroll');
  const table = createEl('table', 'panel-table');
  const thead = document.createElement('thead');
  const headRow = document.createElement('tr');
  ['Order #', 'Date', 'Customer', 'Status', 'Total', 'Method', 'Payment'].forEach((col) => {
    const th = createEl('th', '', col);
    th.scope = 'col';
    headRow.append(th);
  });
  thead.append(headRow);
  const tbody = document.createElement('tbody');
  table.append(thead, tbody);
  tableWrap.append(table);

  const paginationEl = createEl('div', 'pagination-container');

  // Detail modal
  const detailDialog = createEl('dialog', 'ui-dialog ui-detail-dialog');
  detailDialog.setAttribute('aria-labelledby', 'om-detail-title');

  const dHeader = createEl('div', 'ui-dialog-header');
  const dTitle = createEl('h2', 'ui-dialog-title', 'Order details');
  dTitle.id = 'om-detail-title';
  const dClose = createEl('button', 'ui-dialog-close', '×');
  dClose.type = 'button';
  dClose.setAttribute('aria-label', 'Close');
  dHeader.append(dTitle, dClose);

  const dBody = createEl('div', 'ui-dialog-body');
  const dFooter = createEl('div', 'ui-dialog-footer order-detail-actions');
  detailDialog.append(dHeader, dBody, dFooter);

  dClose.addEventListener('click', () => detailDialog.close());

  root.append(filterBar, messageEl, tableWrap, paginationEl, detailDialog);

  function resetAndLoad() {
    currentPage = 1;
    loadOrders();
  }

  statusSelect.addEventListener('change', resetAndLoad);
  paymentSelect.addEventListener('change', resetAndLoad);
  rangeSelect.addEventListener('change', resetAndLoad);
  searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(resetAndLoad, 250);
  });

  async function loadOrders() {
    messageEl.textContent = 'Loading orders...';
    const params = new URLSearchParams({
      page: String(currentPage),
      pageSize: '10',
    });
    if (statusSelect.value) {
      params.set('status', statusSelect.value);
    }
    if (paymentSelect.value) {
      params.set('payment', paymentSelect.value);
    }
    if (rangeSelect.value && rangeSelect.value !== 'all') {
      params.set('range', rangeSelect.value);
    }
    if (searchInput.value.trim()) {
      params.set('q', searchInput.value.trim());
    }

    try {
      const data = await requestJson(`/api/staff/orders?${params.toString()}`);
      currentPage = data.page;
      tbody.replaceChildren();

      if (data.items.length === 0) {
        const row = document.createElement('tr');
        const cell = createEl('td', 'panel-empty', 'No orders match the current filters.');
        cell.colSpan = 7;
        row.append(cell);
        tbody.append(row);
      } else {
        data.items.forEach((order) => {
          tbody.append(createOrderRow(order));
        });
      }

      renderPagination(paginationEl, data, (nextPage) => {
        currentPage = nextPage;
        loadOrders();
      });
      messageEl.textContent = '';
    } catch (error) {
      messageEl.textContent = error.message;
    }
  }

  function createOrderRow(order) {
    const row = createEl('tr', 'panel-clickable-row');
    row.tabIndex = 0;
    row.setAttribute('aria-label', `View order ${order.id}, ${order.status}`);

    const cells = [
      `#${order.id}`,
      formatDate(order.created_at),
      order.customerName || '—',
      order.status,
      formatPrice(order.total),
      order.paymentMethod || '—',
      order.paymentStatus || '—',
    ];
    cells.forEach((val, idx) => {
      const td = document.createElement('td');
      if (idx === 3 || idx === 6) {
        const badge = createEl('span', `status-badge status-${String(val).replace(/[^a-z_]/g, '')}`, val);
        td.append(badge);
      } else {
        td.textContent = val;
      }
      row.append(td);
    });

    row.addEventListener('click', () => openOrderDetail(order.id));
    row.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        openOrderDetail(order.id);
      }
    });
    return row;
  }

  async function openOrderDetail(orderId) {
    activeOrderId = orderId;
    messageEl.textContent = '';
    try {
      const order = await requestJson(`/api/staff/orders/${encodeURIComponent(orderId)}`);
      renderOrderDetail(order);
      if (!detailDialog.open) {
        detailDialog.showModal();
      }
    } catch (error) {
      messageEl.textContent = error.message;
    }
  }

  function renderOrderDetail(order) {
    dTitle.textContent = `Order #${order.id}`;
    dBody.replaceChildren();
    dFooter.replaceChildren();

    const summary = createEl(
      'p',
      'detail-summary',
      `Customer: ${order.customerName} · Status: ${order.status} · Total: ${formatPrice(order.total)} · Placed: ${formatDate(order.created_at)}`
    );
    dBody.append(summary);

    // Items
    dBody.append(createEl('h3', 'detail-subheading', 'Items'));
    const itemsBox = createEl('div', 'detail-list');
    order.items.forEach((item) => {
      itemsBox.append(createEl(
        'p',
        '',
        `${item.productName} · ${item.size || 'Default size'} · ${item.color || 'Default color'} · Qty ${item.quantity} · ${formatPrice(Number(item.unitPrice) * Number(item.quantity))}`
      ));
    });
    dBody.append(itemsBox);

    // Shipping address
    dBody.append(createEl('h3', 'detail-subheading', 'Shipping address'));
    const addr = createEl(
      'p',
      'detail-address',
      `${order.recipientName} · ${order.recipientPhone}\n${order.shippingAddress}`
    );
    dBody.append(addr);

    // Payments
    dBody.append(createEl('h3', 'detail-subheading', 'Payments'));
    const payBox = createEl('div', 'detail-list');
    if (order.payments.length === 0) {
      payBox.append(createEl('p', '', 'No payment records.'));
    } else {
      order.payments.forEach((p) => {
        payBox.append(createEl(
          'p',
          '',
          `${p.method} · ${p.status} · ${formatPrice(p.amount)} · Ref: ${p.referenceNumber || 'None'}`
        ));
      });
    }
    dBody.append(payBox);

    // Status log
    dBody.append(createEl('h3', 'detail-subheading', 'Status log'));
    const logList = createEl('ol', 'detail-status-log');
    if (order.statusLog.length === 0) {
      logList.append(createEl('li', '', 'No status changes recorded.'));
    } else {
      order.statusLog.forEach((log) => {
        const reason = log.reason ? ` · ${log.reason}` : '';
        logList.append(createEl(
          'li',
          '',
          `${formatDate(log.createdAt)} · ${log.oldStatus} → ${log.newStatus} · ${log.changedByName}${reason}`
        ));
      });
    }
    dBody.append(logList);

    // Actions
    const nextTransition = {
      pending: ['confirmed', 'Confirm order'],
      confirmed: ['packed', 'Pack order'],
      packed: ['shipped', 'Ship order'],
      shipped: ['delivered', 'Mark delivered'],
    }[order.status];

    if (nextTransition) {
      const [nextStatus, label] = nextTransition;
      const btn = createEl('button', 'add-button ui-btn', label);
      btn.type = 'button';
      btn.addEventListener('click', () => {
        confirmDialog({
          title: label,
          message: `Change Order #${order.id} status from ${order.status} → ${nextStatus}?`,
          confirmText: label,
          onConfirm: () => runAction(`/api/staff/orders/${encodeURIComponent(order.id)}/status`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ status: nextStatus }),
          }),
        });
      });
      dFooter.append(btn);
    }

    if (order.payments.some((p) => p.method === 'gcash' && p.status === 'unpaid')) {
      const paidBtn = createEl('button', 'add-button ui-btn', 'Mark as paid');
      paidBtn.type = 'button';
      paidBtn.addEventListener('click', () => {
        confirmDialog({
          title: 'Mark payment as paid',
          message: `Confirm that GCash payment for Order #${order.id} (${formatPrice(order.total)}) has been verified?`,
          confirmText: 'Mark as paid',
          onConfirm: () => runAction(`/api/staff/orders/${encodeURIComponent(order.id)}/mark-paid`, {
            method: 'POST',
          }),
        });
      });
      dFooter.append(paidBtn);

      if (['pending', 'confirmed'].includes(order.status)) {
        const rejectBtn = createEl('button', 'danger-button ui-btn', 'Reject payment');
        rejectBtn.type = 'button';
        rejectBtn.addEventListener('click', () => {
          confirmDialog({
            title: `Reject GCash payment for Order #${order.id}`,
            message: 'Rejecting the payment will cancel the order and restore item stock. Please provide a reason.',
            confirmText: 'Reject payment',
            danger: true,
            reasonLabel: 'Rejection reason',
            reasonRequired: true,
            maxLength: 500,
            onConfirm: (reason) => runAction(`/api/staff/orders/${encodeURIComponent(order.id)}/reject-payment`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ reason }),
            }),
          });
        });
        dFooter.append(rejectBtn);
      }
    }

    if (order.payments.some((p) => p.status === 'refund_pending')) {
      const refundBtn = createEl('button', 'add-button ui-btn', 'Mark refunded');
      refundBtn.type = 'button';
      refundBtn.addEventListener('click', () => {
        confirmDialog({
          title: 'Mark payment as refunded',
          message: `Confirm that the refund for Order #${order.id} (${formatPrice(order.total)}) has been completed?`,
          confirmText: 'Mark refunded',
          onConfirm: () => runAction(`/api/staff/orders/${encodeURIComponent(order.id)}/mark-refunded`, {
            method: 'POST',
          }),
        });
      });
      dFooter.append(refundBtn);
    }

    if (['pending', 'confirmed', 'packed'].includes(order.status)) {
      const cancelBtn = createEl('button', 'danger-button ui-btn', 'Cancel order');
      cancelBtn.type = 'button';
      cancelBtn.addEventListener('click', () => {
        confirmDialog({
          title: `Cancel Order #${order.id}`,
          message: 'Cancelling will restore item stock. Please provide a reason.',
          confirmText: 'Cancel order',
          danger: true,
          reasonLabel: 'Cancellation reason',
          reasonRequired: true,
          maxLength: 500,
          onConfirm: (reason) => runAction(`/api/staff/orders/${encodeURIComponent(order.id)}/cancel`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ reason }),
          }),
        });
      });
      dFooter.append(cancelBtn);
    }
  }

  async function runAction(url, options) {
    await requestJson(url, options);
    await loadOrders();
    if (activeOrderId !== null) {
      const updated = await requestJson(`/api/staff/orders/${encodeURIComponent(activeOrderId)}`);
      renderOrderDetail(updated);
    }
    if (typeof onOrderUpdated === 'function') {
      onOrderUpdated();
    }
  }

  return {
    reload: loadOrders,
    applyFilters({ status = '', payment = '', range = 'all', q = '' } = {}) {
      statusSelect.value = status;
      paymentSelect.value = payment;
      rangeSelect.value = range;
      searchInput.value = q;
      currentPage = 1;
      return loadOrders();
    },
    openOrder(orderId) {
      return openOrderDetail(orderId);
    },
  };
}
