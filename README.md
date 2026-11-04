# TruthLens PHP Backend

This backend is located at `C:\xampp\htdocs\Truthlense_backened`. The local Apache configuration uses port **80**, so the base URL is:

```text
http://localhost/Truthlense_backened
```

The APIs use the existing MySQL database `truthlense` and the shared connection in `config/db.php`. `setup_database.php` only creates missing tables or missing profile columns; it does not drop tables, truncate tables, or delete user records.

## Configuration and prerequisites

- Start Apache and MySQL from the XAMPP Control Panel.
- Ensure the existing `truthlense` database is present. The default local connection is `localhost:3306`, user `root`, with an empty password.
- If your MySQL credentials or database name differ, set `TRUTHLENS_DB_HOST`, `TRUTHLENS_DB_PORT`, `TRUTHLENS_DB_USER`, `TRUTHLENS_DB_PASSWORD`, and `TRUTHLENS_DB_NAME` in the Apache/PHP environment, or update `.env` or `config/db.php`.
- For profile-picture uploads, PHP must have `fileinfo` enabled. In `C:\xampp\php\php.ini`, set `upload_max_filesize` to at least `5M` and `post_max_size` to at least `6M`, then restart Apache. The endpoint rejects files larger than 5 MB.
- For physical Android devices connected via USB, run `adb reverse tcp:80 tcp:80` so the phone can reach Apache at `http://127.0.0.1/Truthlense_backened/`.

## Initial schema check

Run this only from Postman on the same machine as XAMPP. The endpoint rejects non-local requests. In Postman, send:

```http
GET http://localhost/Truthlense_backened/setup_database.php
Accept: application/json
```

Expected response:

```json
{
  "success": true,
  "message": "TruthLens database schema verified. Existing records were preserved.",
  "tables": ["users", "scans", "saved_articles", "user_settings", "password_resets"]
}
```

## Postman setup

Create a collection or use the URLs below directly. For JSON requests, choose **Body → raw → JSON** and send `Content-Type: application/json` plus `Accept: application/json`. Use the `id` returned by signup or login as `user_id` in profile, upload, and settings requests.

### 1. Sign up

```http
POST http://localhost/Truthlense_backened/auth/signup.php
Content-Type: application/json
Accept: application/json
```

Body:

```json
{
  "name": "Alex Morgan",
  "email": "alex@example.com",
  "password": "SecurePass123!"
}
```

A successful request returns HTTP `201` and does not include the password or its hash:

```json
{
  "success": true,
  "message": "Signup successful",
  "data": {
    "id": 1,
    "name": "Alex Morgan",
    "email": "alex@example.com",
    "bio": "",
    "avatar_url": ""
  }
}
```

Name is required (up to 100 characters), email must be valid and no longer than 150 characters, and password must contain at least 8 characters. Reusing an email returns HTTP `409`.

### 2. Log in

```http
POST http://localhost/Truthlense_backened/auth/login.php
Content-Type: application/json
Accept: application/json
```

Body:

```json
{
  "email": "alex@example.com",
  "password": "SecurePass123!"
}
```

On success, HTTP `200` returns the user profile fields (including `id` and `avatar_url`) but never the password or password hash. Invalid credentials return HTTP `401`.

### 3. Get a profile

```http
GET http://localhost/Truthlense_backened/profile/get_profile.php?user_id=1
Accept: application/json
```

Replace `1` with the ID from signup/login. Success returns HTTP `200`.

### 4. Update a profile

```http
POST http://localhost/Truthlense_backened/profile/update_profile.php
Content-Type: application/json
Accept: application/json
```

Body:

```json
{
  "user_id": 1,
  "name": "Alex Morgan",
  "bio": "Digital media researcher"
}
```

### 5. Upload a profile picture

```http
POST http://localhost/Truthlense_backened/upload_profile_picture.php
Accept: application/json
```

In Postman select **Body → form-data** and add `user_id` and `profile_picture`.

### 6. Update settings

```http
POST http://localhost/Truthlense_backened/settings/update_settings.php
Content-Type: application/json
Accept: application/json
```

Body:

```json
{
  "user_id": 1,
  "theme": "dark",
  "notifications_enabled": true,
  "language": "English (US)",
  "interests": ["SCIENCE", "TECHNOLOGY", "HEALTH"]
}
```

### 7. Forgot password, OTP verification, and password reset

The OTP and password reset system is powered by PHPMailer via SMTP, secure random OTP generation with `random_int()`, hashed storage using `password_hash()`, attempt rate limiting, and single-use verification.

#### SMTP Configuration
Copy `.env.example` to `.env` in `C:\xampp\htdocs\Truthlense_backened\.env` and configure your SMTP credentials:

```ini
TRUTHLENS_SMTP_HOST=smtp.gmail.com
TRUTHLENS_SMTP_PORT=587
TRUTHLENS_SMTP_USER=your-email@gmail.com
TRUTHLENS_SMTP_PASS=your-16-character-app-password
TRUTHLENS_SMTP_SECURE=tls
TRUTHLENS_SMTP_FROM_EMAIL=your-email@gmail.com
TRUTHLENS_SMTP_FROM_NAME="TruthLens Support"
```

> **Note for Gmail users:** Google accounts require an **App Password** (Google Account -> Security -> 2-Step Verification -> App Passwords).

#### 7.1 Request OTP / Forgot Password

```http
POST http://localhost/Truthlense_backened/auth/forgot_password.php
Content-Type: application/json
Accept: application/json
```

Body:
```json
{
  "email": "alex@example.com"
}
```

Response (`200 OK`):
```json
{
  "success": true,
  "message": "Verification OTP has been sent to your registered email address.",
  "data": {
    "email": "alex@example.com",
    "expires_in_minutes": 10
  }
}
```

*(Note: `POST http://localhost/Truthlense_backened/auth/send_otp.php` is also available as an alias.)*

#### 7.2 Verify OTP

```http
POST http://localhost/Truthlense_backened/auth/verify_otp.php
Content-Type: application/json
Accept: application/json
```

Body:
```json
{
  "email": "alex@example.com",
  "otp": "123456"
}
```

Response (`200 OK`):
```json
{
  "success": true,
  "message": "OTP verified successfully. You may now reset your password.",
  "data": {
    "email": "alex@example.com",
    "reset_token": "a1b2c3d4..."
  }
}
```

- If incorrect OTP is entered, response is `400 Bad Request` with remaining attempts count.
- Maximum 5 attempts allowed; exceeding 5 attempts invalidates the OTP (`429 Too Many Requests`).
- OTP expires automatically after 10 minutes (`410 Gone`).

#### 7.3 Reset Password

```http
POST http://localhost/Truthlense_backened/auth/reset_password.php
Content-Type: application/json
Accept: application/json
```

Body:
```json
{
  "email": "alex@example.com",
  "new_password": "NewSecurePass123!",
  "confirm_password": "NewSecurePass123!"
}
```

Response (`200 OK`):
```json
{
  "success": true,
  "message": "Password has been reset successfully. You can now log in with your new password."
}
```

- Can only be performed after successful OTP verification.
- Once reset, the verification token/OTP is immediately consumed and cannot be reused.

## Other available endpoints

- `POST /analysis/analyze_claim.php` — analyze claim text.
- `GET /analysis/get_recent_scans.php?user_id=1` — list scans.
- `POST /articles/save_article.php` — save an article.
- `GET /articles/get_saved.php?user_id=1` — list saved articles.
- `POST /articles/remove_saved.php` — remove an article with `user_id` and `article_id` in a JSON body.
