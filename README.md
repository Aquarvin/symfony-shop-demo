# Symfony Shop Demo

A small but production-style REST API built with Symfony 7, demonstrating a typical e-commerce backend flow: product catalog, order placement with stock validation, JWT-protected endpoints, asynchronous payment processing via a message queue, and a payment-provider webhook with idempotent handling.

This project was built as a focused portfolio piece to demonstrate hands-on Symfony 7 / PHP 8.3 experience, including patterns that don't always come up in tutorials: service-layer business logic, price snapshotting, async messaging, and webhook idempotency.

## Tech Stack

- **PHP 8.3**, **Symfony 7**
- **Doctrine ORM** + migrations (PostgreSQL 16)
- **LexikJWTAuthenticationBundle** — stateless JWT authentication
- **Symfony Messenger** + **RabbitMQ** — asynchronous payment processing
- **Symfony Validator** + **Serializer** — request validation and JSON (de)serialization
- **PHPUnit 12** — unit tests (mocked dependencies) and functional tests (real HTTP cycle against a test database)
- **Docker Compose** — PHP-FPM, Nginx, PostgreSQL, RabbitMQ, and a dedicated Messenger worker container

## Architecture Decisions

A few choices worth calling out, since they're the kind of thing that doesn't show up in a quick code skim:

- **Money is stored as integer cents** (`priceCents`, `totalCents`), never as `float`. Floating-point arithmetic introduces rounding errors that are unacceptable for currency.
- **Order line items snapshot the unit price** at the time of purchase (`OrderItem::unitPriceCents`), rather than referencing the live `Product` price. If a product's price changes later, historical orders stay accurate.
- **Business logic lives in a service layer** (`OrderService`), not in controllers. Controllers are thin: deserialize → validate → delegate → respond. This keeps the logic unit-testable without booting the framework or touching a database.
- **Payment processing is asynchronous.** Creating an order dispatches a message to a queue (RabbitMQ via Symfony Messenger) instead of blocking the HTTP response on a (simulated) external payment call. A dedicated `worker` container consumes the queue continuously, with automatic restart on failure.
- **The payment webhook is idempotent.** A real payment provider may retry a webhook call. `WebhookController` checks the order's current status before applying a change, so a duplicate "paid" notification is a safe no-op rather than a bug.
- **The webhook is authenticated via a shared secret** (`X-Webhook-Secret` header, compared with `hash_equals()` to avoid timing attacks), not JWT — an external payment provider has no way to obtain a user JWT, so a different authentication mechanism is appropriate here.
- **Doctrine migrations are explicit and reviewed before applying** (`make:migration` generates a diff, `doctrine:migrations:migrate` applies it as a separate step) — standard practice for catching unintended schema changes (e.g. an accidental `DROP COLUMN`) before they hit a database.

## Project Structure

```
src/
├── Controller/       # Thin HTTP layer: deserialize, validate, delegate, respond
├── Service/          # Business logic (OrderService)
├── Entity/            # Doctrine entities
├── Repository/        # Doctrine repositories
├── Dto/               # Request payload objects, validated via Symfony Validator
├── Enum/               # OrderStatus backed enum
├── Exception/          # Domain exceptions (ProductNotFoundException, InsufficientStockException, OrderNotFoundException)
├── Message/             # Async message classes
└── MessageHandler/      # Messenger consumers
```

## Getting Started

### Prerequisites

- Docker and Docker Compose

### Setup

1. Clone the repository and install dependencies:

```bash
git clone <repo-url> symfony-shop-demo
cd symfony-shop-demo
docker compose up -d --build
docker compose exec php composer install
```

2. Generate JWT keys (not committed to the repository for security reasons):

```bash
docker compose exec php php bin/console lexik:jwt:generate-keypair
```

3. Create `.env.local` in the project root with the values needed locally:

```
DATABASE_URL="postgresql://app:!ChangeMe!@database:5432/app?serverVersion=16&charset=utf8"
JWT_PASSPHRASE=<paste the passphrase printed by the keypair generation command>
WEBHOOK_SECRET=<any string of your choice>
```

4. Run migrations and load demo fixtures (3 sample products, 1 test user):

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

5. The API is now available at `http://localhost:8080`. The RabbitMQ management UI is at `http://localhost:15673` (login `app` / `app`).

Test user credentials (from fixtures): `test@example.com` / `password123`.

## API Reference

### Authentication

```bash
curl -X POST http://localhost:8080/api/login_check \
  -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password123"}'
```

Returns `{"token": "..."}`. Pass this token as `Authorization: Bearer <token>` on protected endpoints.

### Products (public)

```bash
# List all products
curl http://localhost:8080/api/products

# Get a single product
curl http://localhost:8080/api/products/1
```

### Orders (requires authentication)

```bash
# Create an order
curl -X POST http://localhost:8080/api/orders \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <token>" \
  -d '{"customerEmail":"buyer@example.com","items":[{"productId":1,"quantity":2}]}'

# Get an order
curl http://localhost:8080/api/orders/1 \
  -H "Authorization: Bearer <token>"
```

Validation errors return `422` with a per-field error map. Insufficient stock or a missing product also return `422` with a descriptive message. Missing/invalid token returns `401`.

### Payment Webhook (mock payment provider callback)

```bash
curl -X POST http://localhost:8080/api/webhook/payment \
  -H "Content-Type: application/json" \
  -H "X-Webhook-Secret: <your WEBHOOK_SECRET value>" \
  -d '{"orderId": 1, "status": "paid"}'
```

`status` is either `paid` or `failed`, mapping to order status `paid` / `cancelled`. Calling this twice with the same `orderId` is safe — the second call is a no-op once the order has a final status.

## Running Tests

```bash
docker compose exec php php bin/console doctrine:database:create --env=test
docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php php bin/phpunit
```

The suite includes:

- **Unit tests** (`tests/Service/OrderServiceTest.php`) — business rules in isolation, with all dependencies mocked. No database involved.
- **Functional tests** (`tests/Functional/`) — full HTTP request cycle against a real (test) database: authentication, validation, order creation, stock reduction, and webhook idempotency.

## Known Simplifications

This is a focused portfolio demo, not a production system. A few deliberate simplifications:

- `Order.customerEmail` is a plain string, not a foreign key to `User` — any authenticated user can view any order by ID. In production this would be scoped to the order's owner.
- The payment webhook uses a single shared secret rather than per-provider HMAC request signing.
- No pagination on the product list endpoint.
