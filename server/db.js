require('dotenv').config();

const mysql = require('mysql2/promise');

if (!process.env.DB_USER) {
  throw new Error('Missing DB_USER in .env. Copy .env.example to .env and set DB_USER.');
}
if (!process.env.SESSION_SECRET) {
  throw new Error('Missing SESSION_SECRET in .env. Copy .env.example to .env and set SESSION_SECRET.');
}

const pool = mysql.createPool({
  host: process.env.DB_HOST,
  port: Number(process.env.DB_PORT),
  user: process.env.DB_USER,
  password: process.env.DB_PASSWORD,
  database: process.env.DB_NAME,
  connectionLimit: 10,
});

// Ensure CURDATE() and timestamps use Philippine time (+08:00).
pool.pool.on('connection', (conn) => {
  conn.query("SET time_zone = '+08:00'");
});

module.exports = pool;
