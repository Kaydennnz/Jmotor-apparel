const pool = require('../db');

function destroySession(req) {
  return new Promise((resolve) => {
    if (!req.session) {
      return resolve();
    }
    req.session.destroy(() => resolve());
  });
}

// Load the user from DB and verify they exist and are active.
async function loadActiveUser(req, res) {
  if (!req.session || !req.session.userId) {
    res.status(401).json({ error: 'Login required' });
    return null;
  }

  const [users] = await pool.execute(
    'SELECT id, role, is_active FROM users WHERE id = ? LIMIT 1',
    [req.session.userId]
  );

  if (users.length === 0 || !users[0].is_active) {
    await destroySession(req);
    res.clearCookie('connect.sid');
    res.status(401).json({ error: 'Login required' });
    return null;
  }

  req.session.role = users[0].role;
  return users[0];
}

// Require an active user session before continuing.
async function requireLogin(req, res, next) {
  const user = await loadActiveUser(req, res);
  if (!user) {
    return;
  }
  next();
}

// Require an active logged-in user with one of the allowed DB roles.
function requireRole(...roles) {
  return async function checkRole(req, res, next) {
    const user = await loadActiveUser(req, res);
    if (!user) {
      return;
    }

    if (!roles.includes(user.role)) {
      return res.status(403).json({ error: 'Access denied' });
    }

    next();
  };
}

module.exports = { requireLogin, requireRole };
