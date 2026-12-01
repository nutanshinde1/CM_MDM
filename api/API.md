# PHP API quick reference

Serve this folder as /api using Apache. Example base URL: http://localhost/cafeteria-management/api. PHP 8.1+ with PDO MySQL is required. Requests and responses use JSON. PHP session cookies authenticate users; frontend requests must use credentials (credentials: 'include').

## Environment variables
Set the following (via Apache env, system env, or `api/.env` loaded by env-loader.php):
- DB_HOST, DB_NAME, DB_USER, DB_PASSWORD
- CAFETERIA_UPI_ID (optional legacy/manual UPI)
- CORS_ORIGIN

Never commit real secrets. Use .env.example as template.

## Endpoints
| Method | Endpoint | Access | Purpose |
|---|---|---|---|
| POST | /auth/register | Public | Customer registration with password_hash |
| POST | /auth/login | Public | Login and session creation |
| POST | /auth/logout | Session | Destroy session |
| GET | /auth/me | Session | Current user |
| GET | /categories | Public | Active categories |
| GET | /food-items | Public | Available menu |
| GET | /food-items/{id} | Public | Available item |
| POST | /orders/place | Customer | Validate cart server-side and place a confirmed order directly with no online payment. |
| POST | /orders | Customer | Legacy/manual flow (INITIATED/AWAITING_PAYMENT). |
| POST | /payments/{orderRef}/claim | Owner | Submit UPI transaction reference for manual review (legacy). |
| GET | /orders/my | Customer | Order history |
| GET | /orders/{orderRef} | Owner/admin | Order and item snapshots |
| GET | /admin/payments/pending | Admin | Verification queue |
| POST | /admin/payments/{paymentId}/decision | Admin | Approve/reject after checking merchant account |
| GET | /admin/orders | Admin | List orders |
| PATCH | /admin/orders/{orderRef}/status | Admin | Valid preparation transition only; requires paid payment |
| GET | /admin/dashboard | Admin | Database-backed summary |
| POST | /feedback | Customer | Submit rating and feedback |

## Checkout flow notes
- Amounts are calculated server-side from DB prices; client totals/prices are ignored.
- POST /orders/place creates the order and payment records directly as confirmed with no payment gateway.
- No online payment credentials are required. Orders can be paid at the counter.
