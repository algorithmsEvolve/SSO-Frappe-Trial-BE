# Laravel Backend Setup for Iarpi Login

Backend folder:

```bash
cd backend
```

## 1. Configure environment

Edit `.env` manually and set at least:

```env
APP_URL=http://localhost:8008
FRONTEND_URL=http://localhost:5173
FRONTEND_CALLBACK_URL=http://localhost:5173/callback

IARPI_BASE_URL=http://frappe.iarpi.orb.local
IARPI_CLIENT_ID=your_client_id
IARPI_CLIENT_SECRET=your_client_secret
IARPI_REDIRECT_URI=http://localhost:8008/auth/iarpi/callback
IARPI_SCOPE="openid all"
```

For database, choose one:

### SQLite (quick local dev)
```env
DB_CONNECTION=sqlite
```

### MySQL
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sso_frappe_react
DB_USERNAME=root
DB_PASSWORD=
```

## 2. Run migrations

```bash
php artisan migrate
```

Tables created:
- `users`
- `oauth_accounts`
- `password_reset_tokens`
- `sessions`
- cache/jobs tables from Laravel default

Important custom column:
- `users.signup_source`
  - `local`
  - `iarpi`

## 3. Run Laravel backend

```bash
php artisan serve --host=127.0.0.1 --port=8008
```

## 4. Run React frontend

From project root (`sso-frappe-react/`):

```bash
npm install
npm run dev
```

## 5. OAuth Client in Iarpi

Create/update OAuth Client in Iarpi with redirect URI:

```text
http://localhost:8008/auth/iarpi/callback
```

Recommended values:
- Grant Type: Authorization Code
- Response Type: Code
- Token Endpoint Auth Method: Client Secret Post
- Scope: `all openid`

## 6. Flow

1. React button opens `http://localhost:8008/auth/iarpi/redirect`
2. Laravel redirects to Iarpi
3. Iarpi redirects back to Laravel callback
4. Laravel exchanges code for token
5. Laravel fetches profile
6. Laravel creates/updates local user and `oauth_accounts`
7. Laravel logs user into session
8. Laravel redirects back to React `/callback`
9. React fetches `GET /api/auth/me`

## 7. Signup source behavior

- Local/manual signup user: `signup_source = local`
- Iarpi login/signup user: `signup_source = iarpi`

## 8. Main endpoints

- `GET /auth/iarpi/redirect`
- `GET /auth/iarpi/callback`
- `GET /api/auth/me`
- `GET /api/auth/logout`
