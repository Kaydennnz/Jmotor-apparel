# Jmotor Apparel

A motorcycle apparel e-commerce web application built with Node.js, Express 5, MySQL (`mysql2`), `express-session`, `bcryptjs`, and a vanilla HTML/CSS/JS frontend.

## Prerequisites

- Node.js (v18+ recommended)
- MySQL Server running locally

## Setup

1. Install dependencies:

   ```bash
   npm install
   ```

2. Create your environment file from `.env.example`:

   ```bash
   cp .env.example .env
   ```

   Update `.env` with your MySQL password (`DB_PASSWORD`) and a secure `SESSION_SECRET`. Keep `OTP_MODE=demo` for local testing so verification codes are returned in the registration response.

3. Initialize and seed the `motorshop` database (warning: drops and recreates `motorshop`):

   ```bash
   npm run setup
   ```

4. Start the development server:

   ```bash
   npm run dev
   ```

5. Open `http://localhost:3000` in your browser.

## Demo Accounts

| Role  | Phone         | Password     |
| ----- | ------------- | ------------ |
| Admin | `09000000001` | `Admin@12345` |
| Staff | `09000000002` | `Staff@12345` |

Customers can register a new account from `/register.html` using any valid `09XXXXXXXXX` phone number.
