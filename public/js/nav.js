const accountLinks = document.getElementById('account-links');
const roleBanner = document.getElementById('role-banner');
const customerPages = new Set(['/', '/index.html', '/cart.html', '/checkout.html', '/orders.html']);

// Redirect staff or admin away from customer storefront/checkout pages.
function redirectStaffFromStorefront(role) {
  if ((role === 'admin' || role === 'staff') && customerPages.has(window.location.pathname)) {
    window.location.replace(role === 'admin' ? '/admin.html' : '/staff.html');
    return true;
  }
  return false;
}

// Add an account link with a safe text label.
function addAccountLink(label, href) {
  const link = document.createElement('a');
  link.href = href;
  link.textContent = label;
  accountLinks.append(link);
}

// Show a storefront banner when staff or admin views index.html.
function renderRoleBanner(role) {
  if (!roleBanner || (role !== 'staff' && role !== 'admin')) {
    return;
  }

  roleBanner.replaceChildren();
  const message = document.createElement('span');
  message.textContent = `You are logged in as ${role}. `;

  const panelLink = document.createElement('a');
  panelLink.href = role === 'admin' ? '/admin.html' : '/staff.html';
  panelLink.textContent = role === 'admin' ? 'Go to Admin panel' : 'Go to Staff panel';

  roleBanner.append(message, panelLink);
  roleBanner.hidden = false;
}

// Replace the account area with the current session controls.
async function loadAccountNavigation() {
  if (!accountLinks) {
    return;
  }

  accountLinks.replaceChildren();

  try {
    const response = await fetch('/api/auth/me');
    if (response.ok) {
      const user = await response.json();
      if (redirectStaffFromStorefront(user.role)) {
        return;
      }
      const greeting = document.createElement('span');
      greeting.className = 'account-greeting';
      greeting.textContent = `Hi, ${user.displayName}`;

      const logoutButton = document.createElement('button');
      logoutButton.type = 'button';
      logoutButton.className = 'nav-button';
      logoutButton.textContent = 'Logout';
      logoutButton.addEventListener('click', logout);

      if (user.role === 'customer') {
        addAccountLink('Cart', '/cart.html');
        addAccountLink('My orders', '/orders.html');
      } else if (user.role === 'staff') {
        addAccountLink('Staff panel', '/staff.html');
      } else if (user.role === 'admin') {
        addAccountLink('Admin panel', '/admin.html');
      }

      accountLinks.append(greeting, logoutButton);
      renderRoleBanner(user.role);
      return;
    }

    addAccountLink('Login', '/login.html');
    addAccountLink('Register', '/register.html');
  } catch (error) {
    addAccountLink('Login', '/login.html');
    addAccountLink('Register', '/register.html');
  }
}

// Log out and reload the current page.
async function logout() {
  const button = accountLinks.querySelector('button');
  if (button) {
    button.disabled = true;
  }

  try {
    const response = await fetch('/api/auth/logout', { method: 'POST' });
    if (!response.ok) {
      throw new Error('Could not log out. Please try again.');
    }
    window.location.reload();
  } catch (error) {
    if (button) {
      button.disabled = false;
      button.textContent = error.message;
    }
  }
}

loadAccountNavigation();
