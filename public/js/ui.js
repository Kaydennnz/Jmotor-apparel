// Shared UI helpers: confirm modal, pagination, formatting, and panel shell.

let confirmDialogEl = null;
let activeConfirmResolve = null;

function formatPrice(amount) {
  return `₱${Number(amount).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

function formatDate(value) {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString();
}

async function requestJson(url, options) {
  const response = await fetch(url, options);
  const result = await response.json();
  if (!response.ok) {
    if (response.status === 401) {
      window.location.assign('/login.html');
    }
    throw new Error(result.error || result.message || 'The request could not be completed.');
  }
  return result;
}

function jsonOptions(method, body) {
  return {
    method,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  };
}

function createEl(tag, className, text) {
  const el = document.createElement(tag);
  if (className) {
    el.className = className;
  }
  if (text !== undefined && text !== null) {
    el.textContent = text;
  }
  return el;
}

function ensureConfirmDialog() {
  if (confirmDialogEl) {
    return confirmDialogEl;
  }

  const dialog = document.createElement('dialog');
  dialog.className = 'ui-dialog ui-confirm-dialog';
  dialog.setAttribute('aria-labelledby', 'ui-confirm-title');

  const header = createEl('div', 'ui-dialog-header');
  const title = createEl('h2', 'ui-dialog-title');
  title.id = 'ui-confirm-title';
  const closeBtn = createEl('button', 'ui-dialog-close', '×');
  closeBtn.type = 'button';
  closeBtn.setAttribute('aria-label', 'Close');
  header.append(title, closeBtn);

  const body = createEl('div', 'ui-dialog-body');
  const message = createEl('p', 'ui-confirm-message');
  const reasonWrap = createEl('div', 'ui-field');
  reasonWrap.hidden = true;
  const reasonLabel = createEl('label');
  reasonLabel.htmlFor = 'ui-confirm-reason';
  const reasonInput = document.createElement('textarea');
  reasonInput.id = 'ui-confirm-reason';
  reasonInput.rows = 3;
  reasonInput.maxLength = 500;
  const errorText = createEl('p', 'field-error');
  errorText.setAttribute('aria-live', 'polite');
  reasonWrap.append(reasonLabel, reasonInput);
  body.append(message, reasonWrap, errorText);

  const footer = createEl('div', 'ui-dialog-footer');
  const cancelBtn = createEl('button', 'secondary-button ui-btn', 'Cancel');
  cancelBtn.type = 'button';
  const confirmBtn = createEl('button', 'add-button ui-btn', 'Confirm');
  confirmBtn.type = 'button';
  footer.append(cancelBtn, confirmBtn);

  dialog.append(header, body, footer);
  document.body.append(dialog);

  const cancelAction = () => {
    if (confirmBtn.disabled) {
      return;
    }
    dialog.close();
    if (activeConfirmResolve) {
      const resolve = activeConfirmResolve;
      activeConfirmResolve = null;
      resolve({ confirmed: false, reason: '' });
    }
  };

  closeBtn.addEventListener('click', cancelAction);
  cancelBtn.addEventListener('click', cancelAction);
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    cancelAction();
  });

  confirmDialogEl = {
    dialog,
    title,
    message,
    reasonWrap,
    reasonLabel,
    reasonInput,
    errorText,
    cancelBtn,
    confirmBtn,
  };
  return confirmDialogEl;
}

/**
 * Open the shared confirmation modal.
 * @returns {Promise<{confirmed: boolean, reason: string}>}
 */
function confirmDialog({
  title = 'Confirm action',
  message = '',
  confirmText = 'Confirm',
  danger = false,
  reasonLabel = '',
  reasonRequired = false,
  maxLength = 500,
  onConfirm = null,
} = {}) {
  const ui = ensureConfirmDialog();
  if (activeConfirmResolve) {
    activeConfirmResolve({ confirmed: false, reason: '' });
    activeConfirmResolve = null;
  }

  ui.title.textContent = title;
  ui.message.textContent = message;
  ui.confirmBtn.textContent = confirmText;
  ui.confirmBtn.className = danger ? 'danger-button ui-btn' : 'add-button ui-btn';
  ui.confirmBtn.disabled = false;
  ui.cancelBtn.disabled = false;
  ui.errorText.textContent = '';

  const hasReason = Boolean(reasonLabel);
  ui.reasonWrap.hidden = !hasReason;
  ui.reasonLabel.textContent = reasonLabel || '';
  ui.reasonInput.value = '';
  ui.reasonInput.maxLength = maxLength;
  ui.reasonInput.required = Boolean(reasonRequired);

  return new Promise((resolve) => {
    activeConfirmResolve = resolve;

    const handleConfirm = async () => {
      const reason = hasReason ? ui.reasonInput.value.trim() : '';
      ui.errorText.textContent = '';

      if (hasReason && reasonRequired && !reason) {
        ui.errorText.textContent = `${reasonLabel} is required.`;
        ui.reasonInput.focus();
        return;
      }
      if (hasReason && reason.length > maxLength) {
        ui.errorText.textContent = `Must be ${maxLength} characters or fewer.`;
        ui.reasonInput.focus();
        return;
      }

      ui.confirmBtn.disabled = true;
      ui.cancelBtn.disabled = true;

      if (typeof onConfirm === 'function') {
        try {
          await onConfirm(reason);
        } catch (error) {
          ui.errorText.textContent = error.message || 'Action failed.';
          ui.confirmBtn.disabled = false;
          ui.cancelBtn.disabled = false;
          return;
        }
      }

      ui.confirmBtn.removeEventListener('click', handleConfirm);
      ui.dialog.close();
      activeConfirmResolve = null;
      resolve({ confirmed: true, reason });
    };

    ui.confirmBtn.onclick = handleConfirm;
    ui.dialog.showModal();
    if (hasReason) {
      ui.reasonInput.focus();
    } else {
      ui.confirmBtn.focus();
    }
  });
}

/**
 * Render Previous / "Page X of Y" / Next pagination controls.
 */
function renderPagination(container, { page, pages, total }, onPageChange) {
  if (!container) {
    return;
  }
  container.replaceChildren();
  if (!total && pages <= 1) {
    return;
  }

  const nav = createEl('div', 'ui-pagination');
  const prevBtn = createEl('button', 'secondary-button ui-page-btn', 'Previous');
  prevBtn.type = 'button';
  prevBtn.disabled = page <= 1;
  prevBtn.addEventListener('click', () => onPageChange(page - 1));

  const info = createEl('span', 'ui-page-info', `Page ${page} of ${pages} (${total})`);

  const nextBtn = createEl('button', 'secondary-button ui-page-btn', 'Next');
  nextBtn.type = 'button';
  nextBtn.disabled = page >= pages;
  nextBtn.addEventListener('click', () => onPageChange(page + 1));

  nav.append(prevBtn, info, nextBtn);
  container.append(nav);
}

/**
 * Wire up the responsive sidebar drawer and logout button for panel pages.
 */
function initPanelShell({ user, onSectionChange } = {}) {
  const sidebar = document.getElementById('panel-sidebar');
  const backdrop = document.getElementById('panel-backdrop');
  const toggleBtn = document.getElementById('sidebar-toggle');
  const userNameEl = document.getElementById('panel-user-name');
  const userRoleEl = document.getElementById('panel-user-role');
  const logoutBtn = document.getElementById('panel-logout');

  if (userNameEl && user) {
    userNameEl.textContent = user.displayName;
  }
  if (userRoleEl && user) {
    userRoleEl.textContent = user.role;
  }

  const closeSidebar = () => {
    if (sidebar) {
      sidebar.classList.remove('is-open');
    }
    if (backdrop) {
      backdrop.hidden = true;
    }
    if (toggleBtn) {
      toggleBtn.setAttribute('aria-expanded', 'false');
    }
  };

  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', () => {
      const opening = !sidebar.classList.contains('is-open');
      sidebar.classList.toggle('is-open', opening);
      if (backdrop) {
        backdrop.hidden = !opening;
      }
      toggleBtn.setAttribute('aria-expanded', String(opening));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', closeSidebar);
  }

  if (logoutBtn) {
    logoutBtn.addEventListener('click', async () => {
      logoutBtn.disabled = true;
      try {
        await fetch('/api/auth/logout', { method: 'POST' });
        window.location.assign('/login.html');
      } catch (error) {
        logoutBtn.disabled = false;
      }
    });
  }

  const navButtons = document.querySelectorAll('.panel-nav-item[data-section]');
  const switchSection = (target, { skipCallback = false } = {}) => {
    navButtons.forEach((b) => {
      const active = b.dataset.section === target;
      b.classList.toggle('is-active', active);
      b.setAttribute('aria-current', active ? 'page' : 'false');
    });
    document.querySelectorAll('.panel-section[data-section]').forEach((sec) => {
      sec.hidden = sec.dataset.section !== target;
    });
    closeSidebar();
    if (!skipCallback && typeof onSectionChange === 'function') {
      onSectionChange(target);
    }
  };

  navButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      switchSection(btn.dataset.section);
    });
  });

  return { switchSection };
}
