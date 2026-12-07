const bcrypt = require('bcryptjs');
const crypto = require('crypto');
const express = require('express');
const pool = require('../db');
const { requireLogin, requireRole } = require('../middleware/auth');

const router = express.Router();
const orderStatuses = [
  'pending',
  'confirmed',
  'packed',
  'shipped',
  'delivered',
  'cancelled',
];
const phonePattern = /^09\d{9}$/;

function isObject(value) {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function validId(value) {
  return /^[1-9]\d*$/.test(String(value));
}

function validateVariant(variant) {
  if (!isObject(variant)) {
    return 'Each variant must be an object';
  }
  if (variant.size !== null && variant.size !== undefined
      && (typeof variant.size !== 'string' || variant.size.length > 30)) {
    return 'Variant size must be 30 characters or fewer';
  }
  if (variant.color !== null && variant.color !== undefined
      && (typeof variant.color !== 'string' || variant.color.length > 50)) {
    return 'Variant color must be 50 characters or fewer';
  }
  if (!Number.isInteger(variant.price) || variant.price <= 0) {
    return 'Variant price must be a positive integer';
  }
  if (!Number.isInteger(variant.stock) || variant.stock < 0) {
    return 'Variant stock must be a non-negative integer';
  }
  return null;
}

function createSku(productId) {
  return `ADM-${productId}-${crypto.randomBytes(12).toString('hex')}`;
}

function isDuplicateEntry(error) {
  return error.code === 'ER_DUP_ENTRY';
}

function parsePositiveInt(value, fallback, max) {
  if (value === undefined || value === '') {
    return fallback;
  }
  if (!/^[1-9]\d*$/.test(String(value))) {
    return null;
  }
  const num = Number(value);
  if (!Number.isSafeInteger(num) || num < 1) {
    return null;
  }
  return max ? Math.min(num, max) : num;
}

async function getProducts(req, res) {
  const page = parsePositiveInt(req.query.page, 1);
  const limit = parsePositiveInt(req.query.limit, 10, 50);
  if (page === null || limit === null) {
    return res.status(400).json({ error: 'Invalid pagination parameters' });
  }

  const conditions = [];
  const params = [];
  if (req.query.category !== undefined && req.query.category !== '') {
    if (!validId(req.query.category)) {
      return res.status(400).json({ error: 'Invalid category filter' });
    }
    conditions.push('p.category_id = ?');
    params.push(Number(req.query.category));
  }
  if (typeof req.query.q === 'string' && req.query.q.trim()) {
    conditions.push('p.name LIKE ?');
    params.push(`%${req.query.q.trim()}%`);
  }

  const whereClause = conditions.length > 0 ? `WHERE ${conditions.join(' AND ')}` : '';
  const [[countRow]] = await pool.execute(
    `SELECT COUNT(*) AS total FROM products p ${whereClause}`,
    params
  );
  const total = Number(countRow.total);
  const pages = Math.max(1, Math.ceil(total / limit));
  const safePage = Math.min(page, pages);
  const offset = (safePage - 1) * limit;

  const [products] = await pool.execute(
    `SELECT p.id, p.name, p.description, p.category_id AS categoryId,
            c.name AS categoryName, p.is_active AS active
     FROM products p
     JOIN categories c ON c.id = p.category_id
     ${whereClause}
     ORDER BY p.id
     LIMIT ${limit} OFFSET ${offset}`,
    params
  );

  const productIds = products.map((p) => Number(p.id));
  const variantsByProduct = new Map();
  if (productIds.length > 0) {
    const placeholders = productIds.map(() => '?').join(', ');
    const [variants] = await pool.execute(
      `SELECT id, product_id AS productId, size, color, price, stock, is_active AS active
       FROM product_variants
       WHERE product_id IN (${placeholders})
       ORDER BY product_id, id`,
      productIds
    );
    variants.forEach((variant) => {
      const productId = String(variant.productId);
      if (!variantsByProduct.has(productId)) {
        variantsByProduct.set(productId, []);
      }
      variantsByProduct.get(productId).push({
        id: Number(variant.id),
        size: variant.size,
        color: variant.color,
        price: Number(variant.price),
        stock: Number(variant.stock),
        active: Boolean(variant.active),
      });
    });
  }

  res.json({
    items: products.map((product) => ({
      id: Number(product.id),
      name: product.name,
      description: product.description,
      category: {
        id: Number(product.categoryId),
        name: product.categoryName,
      },
      active: Boolean(product.active),
      variants: variantsByProduct.get(String(product.id)) || [],
    })),
    total,
    page: safePage,
    pages,
  });
}

async function createProduct(req, res) {
  const body = req.body;
  if (!isObject(body)
      || typeof body.name !== 'string'
      || !body.name.trim()
      || body.name.trim().length > 150) {
    return res.status(400).json({ error: 'Product name is required and must be 150 characters or fewer' });
  }
  if (body.description !== null && body.description !== undefined
      && typeof body.description !== 'string') {
    return res.status(400).json({ error: 'Product description must be a string or null' });
  }
  if (!Number.isInteger(body.categoryId) || body.categoryId < 1) {
    return res.status(400).json({ error: 'Category ID must be a positive integer' });
  }
  if (!Array.isArray(body.variants) || body.variants.length === 0) {
    return res.status(400).json({ error: 'At least one product variant is required' });
  }
  for (const variant of body.variants) {
    const validationError = validateVariant(variant);
    if (validationError) {
      return res.status(400).json({ error: validationError });
    }
  }

  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [categories] = await connection.execute(
      'SELECT id FROM categories WHERE id = ? LIMIT 1',
      [body.categoryId]
    );
    if (categories.length === 0) {
      await connection.rollback();
      return res.status(400).json({ error: 'Category not found' });
    }

    const [result] = await connection.execute(
      'INSERT INTO products (category_id, name, description) VALUES (?, ?, ?)',
      [body.categoryId, body.name.trim(), body.description ?? null]
    );
    const productId = result.insertId;
    for (const variant of body.variants) {
      await connection.execute(
        `INSERT INTO product_variants
           (product_id, sku, size, color, price, stock)
         VALUES (?, ?, ?, ?, ?, ?)`,
        [
          productId,
          createSku(productId),
          variant.size ?? null,
          variant.color ?? null,
          variant.price,
          variant.stock,
        ]
      );
    }

    await connection.commit();
    res.status(201).json({ id: Number(productId), message: 'Product created' });
  } catch (error) {
    await connection.rollback();
    if (isDuplicateEntry(error)) {
      return res.status(409).json({ error: 'A product variant with the same size and color already exists' });
    }
    throw error;
  } finally {
    connection.release();
  }
}

async function updateProduct(req, res) {
  if (!validId(req.params.id)) {
    return res.status(404).json({ error: 'Product not found' });
  }
  const body = req.body;
  if (!isObject(body)) {
    return res.status(400).json({ error: 'Product details are required' });
  }
  if (Object.keys(body).some((key) => !['name', 'description', 'categoryId', 'active'].includes(key))) {
    return res.status(400).json({ error: 'Only name, description, categoryId, and active can be updated' });
  }

  const updates = [];
  const values = [];
  if (Object.prototype.hasOwnProperty.call(body, 'name')) {
    if (typeof body.name !== 'string' || !body.name.trim() || body.name.trim().length > 150) {
      return res.status(400).json({ error: 'Product name is required and must be 150 characters or fewer' });
    }
    updates.push('name = ?');
    values.push(body.name.trim());
  }
  if (Object.prototype.hasOwnProperty.call(body, 'description')) {
    if (body.description !== null && typeof body.description !== 'string') {
      return res.status(400).json({ error: 'Product description must be a string or null' });
    }
    updates.push('description = ?');
    values.push(body.description);
  }
  if (Object.prototype.hasOwnProperty.call(body, 'categoryId')) {
    if (!Number.isInteger(body.categoryId) || body.categoryId < 1) {
      return res.status(400).json({ error: 'Category ID must be a positive integer' });
    }
    const [categories] = await pool.execute(
      'SELECT id FROM categories WHERE id = ? LIMIT 1',
      [body.categoryId]
    );
    if (categories.length === 0) {
      return res.status(400).json({ error: 'Category not found' });
    }
    updates.push('category_id = ?');
    values.push(body.categoryId);
  }
  if (Object.prototype.hasOwnProperty.call(body, 'active')) {
    if (typeof body.active !== 'boolean') {
      return res.status(400).json({ error: 'Active must be a boolean' });
    }
    updates.push('is_active = ?');
    values.push(body.active);
  }
  if (updates.length === 0) {
    return res.status(400).json({ error: 'At least one product field is required' });
  }

  const [products] = await pool.execute(
    'SELECT id FROM products WHERE id = ? LIMIT 1',
    [req.params.id]
  );
  if (products.length === 0) {
    return res.status(404).json({ error: 'Product not found' });
  }
  values.push(req.params.id);
  await pool.execute(
    `UPDATE products SET ${updates.join(', ')} WHERE id = ?`,
    values
  );
  res.json({ message: 'Product updated' });
}

async function addVariant(req, res) {
  if (!validId(req.params.id)) {
    return res.status(404).json({ error: 'Product not found' });
  }
  const validationError = validateVariant(req.body);
  if (validationError) {
    return res.status(400).json({ error: validationError });
  }

  const [products] = await pool.execute(
    'SELECT id FROM products WHERE id = ? LIMIT 1',
    [req.params.id]
  );
  if (products.length === 0) {
    return res.status(404).json({ error: 'Product not found' });
  }

  try {
    const [result] = await pool.execute(
      `INSERT INTO product_variants
         (product_id, sku, size, color, price, stock)
       VALUES (?, ?, ?, ?, ?, ?)`,
      [
        req.params.id,
        createSku(req.params.id),
        req.body.size ?? null,
        req.body.color ?? null,
        req.body.price,
        req.body.stock,
      ]
    );
    res.status(201).json({ id: Number(result.insertId), message: 'Variant created' });
  } catch (error) {
    if (isDuplicateEntry(error)) {
      return res.status(409).json({ error: 'A variant with the same size and color already exists for this product' });
    }
    throw error;
  }
}

async function updateVariant(req, res) {
  if (!validId(req.params.id)) {
    return res.status(404).json({ error: 'Product variant not found' });
  }
  if (!isObject(req.body)) {
    return res.status(400).json({ error: 'Variant details are required' });
  }
  if (Object.keys(req.body).some((key) => !['size', 'color', 'price', 'stock', 'reason'].includes(key))) {
    return res.status(400).json({ error: 'Only size, color, price, stock, and reason can be updated' });
  }
  if (Object.keys(req.body).length === 0) {
    return res.status(400).json({ error: 'At least one variant field is required' });
  }

  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [variants] = await connection.execute(
      'SELECT size, color, price, stock FROM product_variants WHERE id = ? FOR UPDATE',
      [req.params.id]
    );
    if (variants.length === 0) {
      await connection.rollback();
      return res.status(404).json({ error: 'Product variant not found' });
    }
    const current = variants[0];
    const oldStock = Number(current.stock);
    const updated = {
      size: Object.prototype.hasOwnProperty.call(req.body, 'size') ? req.body.size : current.size,
      color: Object.prototype.hasOwnProperty.call(req.body, 'color') ? req.body.color : current.color,
      price: Object.prototype.hasOwnProperty.call(req.body, 'price') ? req.body.price : Number(current.price),
      stock: Object.prototype.hasOwnProperty.call(req.body, 'stock') ? req.body.stock : oldStock,
    };
    const validationError = validateVariant(updated);
    if (validationError) {
      await connection.rollback();
      return res.status(400).json({ error: validationError });
    }

    const stockChanged = updated.stock !== oldStock;
    let reason = null;
    if (stockChanged) {
      if (typeof req.body.reason !== 'string' || !req.body.reason.trim()) {
        await connection.rollback();
        return res.status(400).json({ error: 'A stock change reason is required' });
      }
      reason = req.body.reason.trim();
      if (reason.length > 255) {
        await connection.rollback();
        return res.status(400).json({ error: 'Reason must be 255 characters or fewer' });
      }
    }

    await connection.execute(
      `UPDATE product_variants
       SET size = ?, color = ?, price = ?, stock = ?
       WHERE id = ?`,
      [updated.size, updated.color, updated.price, updated.stock, req.params.id]
    );
    if (stockChanged) {
      await connection.execute(
        `INSERT INTO stock_logs (variant_id, changed_by, old_stock, new_stock, reason)
         VALUES (?, ?, ?, ?, ?)`,
        [req.params.id, req.session.userId, oldStock, updated.stock, reason]
      );
    }

    await connection.commit();
    res.json({ message: 'Variant updated' });
  } catch (error) {
    await connection.rollback();
    if (isDuplicateEntry(error)) {
      return res.status(409).json({ error: 'A variant with the same size and color already exists for this product' });
    }
    throw error;
  } finally {
    connection.release();
  }
}

async function toggleVariantActive(req, res) {
  if (!validId(req.params.id)) {
    return res.status(404).json({ error: 'Product variant not found' });
  }
  const body = req.body || {};
  if (typeof body.active !== 'boolean') {
    return res.status(400).json({ error: 'Active must be a boolean' });
  }

  const [variants] = await pool.execute(
    'SELECT id FROM product_variants WHERE id = ? LIMIT 1',
    [req.params.id]
  );
  if (variants.length === 0) {
    return res.status(404).json({ error: 'Product variant not found' });
  }

  await pool.execute(
    'UPDATE product_variants SET is_active = ? WHERE id = ?',
    [body.active ? 1 : 0, req.params.id]
  );
  res.json({ message: body.active ? 'Variant activated' : 'Variant deactivated', active: body.active });
}

async function createStaff(req, res) {
  const body = req.body;
  if (!isObject(body)
      || typeof body.phone !== 'string'
      || !phonePattern.test(body.phone)) {
    return res.status(400).json({ error: 'Enter a valid Philippine mobile number' });
  }
  if (typeof body.password !== 'string' || body.password.length < 8) {
    return res.status(400).json({ error: 'Password must be at least 8 characters' });
  }
  if (typeof body.displayName !== 'string'
      || !body.displayName.trim()
      || body.displayName.trim().length > 100) {
    return res.status(400).json({ error: 'Display name is required and must be 100 characters or fewer' });
  }

  const passwordHash = await bcrypt.hash(body.password, 10);
  try {
    const [result] = await pool.execute(
      `INSERT INTO users (phone, password_hash, display_name, role, phone_verified)
       VALUES (?, ?, ?, ?, ?)`,
      [body.phone, passwordHash, body.displayName.trim(), 'staff', 1]
    );
    res.status(201).json({
      id: Number(result.insertId),
      phone: body.phone,
      displayName: body.displayName.trim(),
      role: 'staff',
    });
  } catch (error) {
    if (isDuplicateEntry(error)) {
      return res.status(409).json({ error: 'Phone number is already registered' });
    }
    throw error;
  }
}

async function getStaff(req, res) {
  const [staff] = await pool.execute(
    `SELECT id, display_name AS displayName, phone, role, is_active AS active
     FROM users
     WHERE role = ?
     ORDER BY display_name, id`,
    ['staff']
  );
  res.json(staff.map((user) => ({
    ...user,
    id: Number(user.id),
    active: Boolean(user.active),
  })));
}

async function toggleStaffActive(req, res) {
  if (!validId(req.params.id)) {
    return res.status(404).json({ error: 'User not found' });
  }
  const body = req.body || {};
  if (typeof body.active !== 'boolean') {
    return res.status(400).json({ error: 'Active must be a boolean' });
  }

  const targetId = Number(req.params.id);
  if (targetId === Number(req.session.userId) && !body.active) {
    return res.status(409).json({ error: 'You cannot deactivate your own account' });
  }

  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [users] = await connection.execute(
      'SELECT id, role, is_active FROM users WHERE id = ? FOR UPDATE',
      [targetId]
    );
    if (users.length === 0) {
      await connection.rollback();
      return res.status(404).json({ error: 'User not found' });
    }

    if (users[0].role === 'admin' && !body.active) {
      const [[adminCount]] = await connection.execute(
        'SELECT COUNT(*) AS cnt FROM users WHERE role = ? AND is_active = 1 AND id != ?',
        ['admin', targetId]
      );
      if (Number(adminCount.cnt) < 1) {
        await connection.rollback();
        return res.status(409).json({ error: 'At least one active admin must remain' });
      }
    }

    await connection.execute(
      'UPDATE users SET is_active = ? WHERE id = ?',
      [body.active ? 1 : 0, targetId]
    );
    await connection.commit();
    res.json({
      message: body.active ? 'Staff account reactivated' : 'Staff account deactivated',
      active: body.active,
    });
  } catch (error) {
    await connection.rollback();
    throw error;
  } finally {
    connection.release();
  }
}

async function getReports(req, res) {
  const range = req.query.range || 'all';
  if (!['today', '7d', '30d', 'all'].includes(range)) {
    return res.status(400).json({ error: 'Invalid date range' });
  }

  const page = parsePositiveInt(req.query.page, 1);
  const limit = parsePositiveInt(req.query.limit, 10, 50);
  if (page === null || limit === null) {
    return res.status(400).json({ error: 'Invalid pagination parameters' });
  }

  let dateCondition = '';
  if (range === 'today') {
    dateCondition = 'DATE(created_at) = CURDATE()';
  } else if (range === '7d') {
    dateCondition = 'created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)';
  } else if (range === '30d') {
    dateCondition = 'created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)';
  }

  const salesWhere = dateCondition
    ? `WHERE status = ? AND ${dateCondition}`
    : 'WHERE status = ?';
  const [sales] = await pool.execute(
    `SELECT COALESCE(SUM(total_amount), 0) AS totalSales
     FROM orders
     ${salesWhere}`,
    ['delivered']
  );

  const countsWhere = dateCondition ? `WHERE ${dateCondition}` : '';
  const [counts] = await pool.execute(
    `SELECT status, COUNT(*) AS orderCount FROM orders ${countsWhere} GROUP BY status`
  );
  const countByStatus = new Map(
    counts.map((row) => [row.status, Number(row.orderCount)])
  );

  const [[lowCountRow]] = await pool.execute(
    'SELECT COUNT(*) AS total FROM product_variants WHERE stock < ?',
    [5]
  );
  const lowTotal = Number(lowCountRow.total);
  const lowPages = Math.max(1, Math.ceil(lowTotal / limit));
  const safeLowPage = Math.min(page, lowPages);
  const lowOffset = (safeLowPage - 1) * limit;

  const [lowStock] = await pool.execute(
    `SELECT pv.id, pv.product_id AS productId, p.name AS productName,
            pv.size, pv.color, pv.price, pv.stock
     FROM product_variants pv
     JOIN products p ON p.id = pv.product_id
     WHERE pv.stock < ?
     ORDER BY pv.stock, p.name, pv.id
     LIMIT ${limit} OFFSET ${lowOffset}`,
    [5]
  );

  res.json({
    range,
    totalSales: Number(sales[0].totalSales),
    orderCounts: orderStatuses.map((status) => ({
      status,
      count: countByStatus.get(status) || 0,
    })),
    lowStock: {
      items: lowStock.map((variant) => ({
        ...variant,
        id: Number(variant.id),
        productId: Number(variant.productId),
        price: Number(variant.price),
        stock: Number(variant.stock),
      })),
      total: lowTotal,
      page: safeLowPage,
      pages: lowPages,
    },
  });
}

async function getSettings(req, res) {
  const [rows] = await pool.execute(
    'SELECT shop_name, contact_phone, address, gcash_name, gcash_number FROM settings WHERE id = 1 LIMIT 1'
  );
  if (rows.length === 0) {
    return res.status(404).json({ error: 'Shop settings not found' });
  }
  res.json(rows[0]);
}

async function updateSettings(req, res) {
  const body = req.body;
  if (!isObject(body)) {
    return res.status(400).json({ error: 'Settings details are required' });
  }

  const fields = [
    ['shop_name', 'Shop name', 150],
    ['contact_phone', 'Contact phone', 20],
    ['address', 'Shop address', 255],
    ['gcash_name', 'GCash account name', 100],
    ['gcash_number', 'GCash number', 20],
  ];
  const values = {};

  for (const [key, label, maxLen] of fields) {
    if (typeof body[key] !== 'string' || !body[key].trim()) {
      return res.status(400).json({ error: `${label} is required` });
    }
    const trimmed = body[key].trim();
    if (trimmed.length > maxLen) {
      return res.status(400).json({ error: `${label} must be ${maxLen} characters or fewer` });
    }
    values[key] = trimmed;
  }

  if (!phonePattern.test(values.contact_phone)) {
    return res.status(400).json({ error: 'Contact phone must be an 11-digit Philippine mobile number (09XXXXXXXXX)' });
  }
  if (!phonePattern.test(values.gcash_number)) {
    return res.status(400).json({ error: 'GCash number must be an 11-digit Philippine mobile number (09XXXXXXXXX)' });
  }

  await pool.execute(
    `UPDATE settings
     SET shop_name = ?, contact_phone = ?, address = ?, gcash_name = ?, gcash_number = ?
     WHERE id = 1`,
    [values.shop_name, values.contact_phone, values.address, values.gcash_name, values.gcash_number]
  );

  res.json({ message: 'Settings updated', ...values });
}

async function getDashboard(req, res) {
  const [[ordersTodayRow]] = await pool.execute(
    `SELECT COUNT(*) AS ordersToday,
            COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total_amount ELSE 0 END), 0) AS salesToday
     FROM orders
     WHERE DATE(created_at) = CURDATE()`
  );

  const [[needsActionRow]] = await pool.execute(
    `SELECT COUNT(DISTINCT o.id) AS needsAction
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.id AND p.method = 'gcash' AND p.status = 'unpaid'
     WHERE o.status = 'pending'
        OR (o.status != 'cancelled' AND p.id IS NOT NULL)`
  );

  const [[refundsRow]] = await pool.execute(
    `SELECT COUNT(*) AS refundsPending
     FROM payments
     WHERE status = 'refund_pending'`
  );

  const [[lowStockCountRow]] = await pool.execute(
    `SELECT COUNT(*) AS lowStockCount
     FROM product_variants
     WHERE stock < 5`
  );

  const [orderLogs] = await pool.execute(
    `SELECT l.id, l.order_id AS orderId, l.old_status AS oldStatus, l.new_status AS newStatus,
            l.reason, l.created_at AS createdAt, u.display_name AS changedByName
     FROM order_status_logs l
     JOIN users u ON u.id = l.changed_by
     WHERE DATE(l.created_at) = CURDATE()
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT 10`
  );

  const [stockLogs] = await pool.execute(
    `SELECT s.id, s.variant_id AS variantId, s.old_stock AS oldStock, s.new_stock AS newStock,
            s.reason, s.created_at AS createdAt, u.display_name AS changedByName,
            p.name AS productName, pv.size, pv.color
     FROM stock_logs s
     JOIN users u ON u.id = s.changed_by
     JOIN product_variants pv ON pv.id = s.variant_id
     JOIN products p ON p.id = pv.product_id
     WHERE DATE(s.created_at) = CURDATE()
     ORDER BY s.created_at DESC, s.id DESC
     LIMIT 10`
  );

  const activityFeed = [
    ...orderLogs.map((row) => ({
      type: 'order',
      id: Number(row.id),
      orderId: Number(row.orderId),
      oldStatus: row.oldStatus,
      newStatus: row.newStatus,
      reason: row.reason,
      changedByName: row.changedByName,
      createdAt: row.createdAt,
    })),
    ...stockLogs.map((row) => ({
      type: 'stock',
      id: Number(row.id),
      variantId: Number(row.variantId),
      productName: row.productName,
      size: row.size,
      color: row.color,
      oldStock: Number(row.oldStock),
      newStock: Number(row.newStock),
      reason: row.reason,
      changedByName: row.changedByName,
      createdAt: row.createdAt,
    })),
  ]
    .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime())
    .slice(0, 10);

  const [lowStockVariants] = await pool.execute(
    `SELECT pv.id, pv.product_id AS productId, p.name AS productName,
            pv.size, pv.color, pv.price, pv.stock
     FROM product_variants pv
     JOIN products p ON p.id = pv.product_id
     WHERE pv.stock < 5
     ORDER BY pv.stock, p.name, pv.id
     LIMIT 10`
  );

  const [recentOrders] = await pool.execute(
    `SELECT o.id, o.created_at, u.display_name AS customerName,
            o.status, o.total_amount AS total,
            (SELECT p.method FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS paymentMethod,
            (SELECT p.status FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS paymentStatus
     FROM orders o
     JOIN users u ON u.id = o.user_id
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 5`
  );

  res.json({
    cards: {
      ordersToday: Number(ordersTodayRow.ordersToday),
      salesToday: Number(ordersTodayRow.salesToday),
      needsAction: Number(needsActionRow.needsAction),
      refundsPending: Number(refundsRow.refundsPending),
      lowStockCount: Number(lowStockCountRow.lowStockCount),
    },
    activityFeed,
    lowStockVariants: lowStockVariants.map((v) => ({
      ...v,
      id: Number(v.id),
      productId: Number(v.productId),
      price: Number(v.price),
      stock: Number(v.stock),
    })),
    recentOrders: recentOrders.map((o) => ({
      ...o,
      id: Number(o.id),
      total: Number(o.total),
    })),
  });
}

router.get('/dashboard', requireLogin, requireRole('admin'), getDashboard);
router.get('/products', requireLogin, requireRole('admin'), getProducts);
router.post('/products', requireLogin, requireRole('admin'), createProduct);
router.patch('/products/:id', requireLogin, requireRole('admin'), updateProduct);
router.post('/products/:id/variants', requireLogin, requireRole('admin'), addVariant);
router.patch('/variants/:id', requireLogin, requireRole('admin'), updateVariant);
router.patch('/variants/:id/active', requireLogin, requireRole('admin'), toggleVariantActive);
router.post('/staff', requireLogin, requireRole('admin'), createStaff);
router.get('/staff', requireLogin, requireRole('admin'), getStaff);
router.patch('/staff/:id/active', requireLogin, requireRole('admin'), toggleStaffActive);
router.get('/reports', requireLogin, requireRole('admin'), getReports);
router.get('/settings', requireLogin, requireRole('admin'), getSettings);
router.patch('/settings', requireLogin, requireRole('admin'), updateSettings);

module.exports = router;
