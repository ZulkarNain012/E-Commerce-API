# Laravel Ecommerce REST API

A production-oriented RESTful Ecommerce API built with Laravel 13, Sanctum authentication, role-based authorization, transactional checkout with stock locking, queued email notifications, and API rate limiting.

## 1. Technology Stack

- **PHP:** 8.5+
- **Framework:** Laravel 13 (`laravel/framework`)
- **Authentication:** Laravel Sanctum (`laravel/sanctum` ^4.0)
- **API Documentation:** Scramble (`dedoc/scramble` ^0.13)
- **Testing:** PHPUnit 12 (`phpunit/phpunit`) with SQLite `:memory:`
- **Database:** MySQL (local/production) / SQLite `:memory:` (automated tests)

## 2. Installation & Database Setup

```bash
git clone <repository-url> ecommerce-api
cd ecommerce-api
composer install
cp .env.example .env
php artisan key:generate
```

Configure your local database in `.env` (for example MySQL):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ecommerce_db
DB_USERNAME=root
DB_PASSWORD=
```

Run migrations, create the storage symlink, and start the server:

```bash
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan serve
```

The API will be available at `http://127.0.0.1:8000/api/v1`.

## 3. Sanctum Authentication & Roles

- Protected routes use `auth:sanctum` with `Authorization: Bearer <token>` headers.
- Roles are stored on `users.role` (`customer` default, `admin` for management endpoints).
- `POST /api/v1/register` creates a customer account; `POST /api/v1/login` issues a Sanctum personal access token; `POST /api/v1/logout` revokes the current token.

## 4. API Endpoint Overview (`/api/v1`)

- **System:** `GET /health`, `GET /rates`
- **Authentication:** `POST /register`, `POST /login`, `POST /logout`, `GET /me`, `PUT /profile`, `PUT /change-password`
- **Categories:** `GET /categories`, `GET /categories/{category}`, `GET /categories/{category}/products`, plus admin-only `POST /categories`, `PUT/PATCH /categories/{category}`, `DELETE /categories/{category}`
- **Products:** `GET /products` (search, `category_id`, `min_price`, `max_price`, `sort`, `per_page`), `GET /products/{product}`, plus admin-only `POST /products` (multipart image), `PUT/PATCH /products/{product}`, `DELETE /products/{product}`
- **Cart:** `GET /cart`, `POST /cart/items`, `PUT /cart/items/{cartItem}`, `DELETE /cart/items/{cartItem}`, `DELETE /cart`
- **Orders & Status:** `GET /orders`, `POST /orders`, `GET /orders/{order}`, `PATCH /orders/{order}/status` (admin), `POST /orders/{order}/cancel` (owning customer)

All endpoints follow a standard JSON envelope:
- Success: `{"success": true, "message": "...", "data": ..., "errors": null}` (paginated endpoints also include `links` and `meta`).
- Error: `{"success": false, "message": "...", "data": null, "errors": null | {...}}`.

## 5. Cart & Checkout Workflow

1. Authenticated customers add active products to their cart (`POST /api/v1/cart/items`) and update quantities (`PUT /api/v1/cart/items/{cartItem}`). Cart totals are always calculated from current database prices; stock is never deducted during cart operations.
2. Checkout (`POST /api/v1/orders`) runs inside `DB::transaction()`:
   - Locks the user's cart (`lockForUpdate()`) to prevent duplicate concurrent checkouts.
   - Locks all purchased products in ascending `id` order (`lockForUpdate()`).
   - Validates active status and stock, computes `unit_price`, `subtotal`, and `total_amount` in integer cents, creates `orders` and `order_items`, deducts `products.quantity`, and clears `cart_items`.

## 6. Order Status Lifecycle

Allowed transitions:
- `pending` -> `confirmed` | `cancelled`
- `confirmed` -> `processing` | `cancelled`
- `processing` -> `shipped` | `cancelled`
- `shipped` -> `delivered`
- `delivered` and `cancelled` are terminal.

Customers can cancel only their own `pending` orders via `POST /api/v1/orders/{order}/cancel`. Admins can transition orders via `PATCH /api/v1/orders/{order}/status`. Both paths use `OrderCancellationService` to lock the order row, restore product stock once, preserve `order_items`, and dispatch `OrderStatusUpdated` after commit.

Scheduled command `orders:cancel-unpaid` runs hourly ([routes/console.php](file:///c:/xampp/htdocs/ecommerce-api/routes/console.php)) to cancel unpaid `pending` orders older than 24 hours with full stock restoration.

## 7. Queues & Email Notifications

- Queue driver: `QUEUE_CONNECTION=database` (using `jobs` and `failed_jobs` tables).
- Mail driver: `MAIL_MAILER=log` for local development (SMTP is not configured yet; generated emails are written to `storage/logs/laravel.log`).
- Queued listeners (`SendOrderConfirmationEmail`, `SendOrderStatusUpdatedEmail`) implement `ShouldQueueAfterCommit` with `$tries = 3`, `$backoff = [10, 30, 60]`, and `$timeout = 90`.

Queue worker commands:

```bash
php artisan queue:work database --tries=3 --timeout=90
php artisan queue:failed
php artisan queue:retry {id}
php artisan queue:retry all
php artisan queue:forget {id}
```

## 8. Rate Limiting

- `POST /api/v1/login`: 5 requests/minute per IP (`throttle:login`)
- `POST /api/v1/register`: 5 requests/minute per IP (`throttle:register`)
- `POST /api/v1/cart/items`, `PUT /api/v1/cart/items/{cartItem}`: 60 requests/minute per user (`throttle:cart`)
- `POST /api/v1/orders`: 10 requests/minute per user (`throttle:checkout`)

## 9. Running Automated Tests

```bash
php artisan test
```

Tests run against SQLite `:memory:` as configured in `phpunit.xml` without touching local MySQL databases.

## 10. Postman Collection & Scramble API Docs

- **Postman Collection:** Import `docs/postman/ecommerce-api.postman_collection.json` into Postman. Collection variables include `base_url = http://127.0.0.1:8000/api/v1` and `token = your_sanctum_token`.
- **Scramble OpenAPI Docs:** Start the app (`php artisan serve`) and open:
  - Interactive UI: `http://127.0.0.1:8000/docs/api`
  - OpenAPI JSON: `http://127.0.0.1:8000/docs/api.json`
