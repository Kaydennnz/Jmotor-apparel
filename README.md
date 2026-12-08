# Jmotor Apparel (Laravel + PHP + MySQL)

A motorcycle apparel e-commerce web application built with **Laravel 13 (PHP 8.3)**, **Blade** server-rendered templates, and **MySQL 8** (`motorshop`).

## Prerequisites

- PHP 8.3+ (with `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `zip`)
- Composer 2.x
- MySQL Server 8.0+ running locally

## Setup

1. Install PHP dependencies:

   ```bash
   composer install
   ```

2. Create your `.env` file from `.env.example` and set your MySQL credentials:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Update `DB_DATABASE=motorshop`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Keep `OTP_MODE=demo` for local testing so registration OTP codes are displayed on the verification step.

3. Run migrations and seed the `motorshop` database (categories, 12 products, 62 variants, default shop settings, and demo accounts):

   ```bash
   php artisan migrate:fresh --seed
   ```

4. Start the Laravel development server:

   ```bash
   php artisan serve
   ```

5. Open `http://localhost:8000` in your browser.

## Demo Accounts

| Role  | Phone         | Password      | Panel URL |
| ----- | ------------- | ------------- | --------- |
| Admin | `09000000001` | `Admin@12345` | `/admin`  |
| Staff | `09000000002` | `Staff@12345` | `/staff`  |

Customers can register a new account from `/register` using any valid `09XXXXXXXXX` Philippine mobile number.

## Running Tests

```bash
php artisan test
```
