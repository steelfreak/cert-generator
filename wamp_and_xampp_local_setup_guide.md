# Setting Up the Event Certificate Portal on WampServer or XAMPP

This guide walks you through setting up, configuring, and verifying the PHP + MySQL Event Certificate Generation and Verification Portal locally on **WampServer** or **XAMPP** (Windows).

---

## 1. Prerequisites & PHP Extensions

Before copying project files, make sure your WampServer or XAMPP stack has:

- **PHP 8.1+** (PHP 8.2/8.3 recommended) with **PDO MySQL** enabled.
- **GD Extension with FreeType support** enabled (required by `renderCertificate()` in `includes/cert_renderer.php` to draw TrueType text and composite PNG backgrounds).
- **Apache `mod_rewrite` and `mod_headers`** enabled (used by `.htaccess` for clean `/verify/CERT-ID` URLs, access control, and security headers).
- **MySQL 8.0+** (or MariaDB compatible with `utf8mb4` and the project's `schema.sql`).

### Enabling Extensions in WampServer or XAMPP

1. **WampServer:**
   - Left-click the WampServer tray icon -> **PHP** -> **PHP extensions** -> check **`php_gd2` / `gd`**, **`php_pdo_mysql`**, and **`php_mbstring`**.
   - Left-click the WampServer tray icon -> **Apache** -> **Apache modules** -> ensure **`rewrite_module`** and **`headers_module`** are checked.
2. **XAMPP:**
   - Open `C:\xampp\php\php.ini` and ensure these lines are uncommented (no leading `;`):
     ```ini
     extension=gd
     extension=pdo_mysql
     extension=mbstring
     ```
   - Open `C:\xampp\apache\conf\httpd.conf` and ensure `mod_rewrite` and `mod_headers` are enabled:
     ```apache
     LoadModule rewrite_module modules/mod_rewrite.so
     LoadModule headers_module modules/mod_headers.so
     ```
   - Restart Apache and MySQL from the control panel.

---

## 2. Place Project Files in the Web Root

Choose your web root directory:
- **WampServer:** `C:\wamp64\www\cert-generator\`
- **XAMPP:** `C:\xampp\htdocs\cert-generator\`

Place all project files and folders inside `cert-generator/`:

```text
cert-generator/
├── .htaccess
├── index.php
├── apply.php
├── claim.php
├── download.php
├── verify.php
├── config/
│   ├── app.php
│   ├── db.php
│   └── mail.php
├── includes/
│   ├── auth_guard.php
│   ├── csrf.php
│   ├── cert_renderer.php
│   ├── header.php
│   └── footer.php
├── auth/
│   ├── register.php
│   ├── verify_email.php
│   ├── login.php
│   ├── logout.php
│   ├── forgot_password.php
│   └── reset_password.php
├── admin/
│   ├── dashboard.php
│   ├── events.php
│   ├── event_form.php
│   ├── profiles.php
│   ├── canvas_builder.php
│   └── save_canvas.php
├── assets/
│   ├── css/
│   │   ├── app.css
│   │   └── builder.css
│   ├── js/
│   │   ├── canvas_builder.js
│   │   └── claim_form.js
│   └── fonts/
│       ├── DejaVuSans.ttf
│       ├── DejaVuSans-Bold.ttf
│       └── PlayfairDisplay-Bold.ttf
└── storage/
    ├── backgrounds/
    └── certs/
```

---

## 3. Add TrueType Fonts (`.ttf`)

`includes/cert_renderer.php` uses `imagettfbbox()` and `imagettftext()`, which require real TrueType font files in `assets/fonts/`:

- `assets/fonts/DejaVuSans.ttf`
- `assets/fonts/DejaVuSans-Bold.ttf`
- `assets/fonts/PlayfairDisplay-Bold.ttf`

Do not place empty or HTML/text files under `assets/fonts/`; each `.ttf` file must be a valid TrueType binary.

---

## 4. Create the Database & Import `schema.sql`

1. Start **MySQL** in WampServer or XAMPP.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) or run the MySQL client.
3. Create the database (for example, `cert_portal`) using `utf8mb4_unicode_ci` and import `schema.sql`:
   ```sql
   CREATE DATABASE IF NOT EXISTS cert_portal
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_unicode_ci;
   USE cert_portal;
   SOURCE C:/wamp64/www/cert-generator/database/schema.sql;
   ```
   *(Adjust the file path if your `schema.sql` is in a different folder or on XAMPP.)*

---

## 5. Configure Database, Base URL, and Mail

1. **`config/db.php`:** Set your local MySQL host, database name (`cert_portal`), username (`root`), and password (`""` by default on WampServer/XAMPP).
2. **`config/app.php`:** Set `base_url` to match your local URL:
   - WampServer: `http://localhost/cert-generator`
   - XAMPP: `http://localhost/cert-generator`
3. **`config/mail.php`:** Configure SMTP or local mail settings for registration email verification and password resets. (During local testing, you can also inspect or verify users directly in the `users` table if needed.)

---

## 6. `.htaccess` Rules for Local Development

Ensure `.htaccess` in `cert-generator/` allows `storage/backgrounds/` to load in the browser for the canvas builder while blocking `storage/certs/` and internal directories:

```apache
Options -Indexes

<IfModule mod_rewrite.c>
    RewriteEngine On

    # Block direct HTTP access to internal directories
    RewriteRule ^(config|includes|database)(/|$) - [F,L,NC]

    # Allow event background images in storage/backgrounds/, block storage/certs/ and other storage paths
    RewriteRule ^storage/(?!backgrounds/) - [F,L,NC]

    # Clean verification URL: /verify/CERT-ID -> verify.php?cert=CERT-ID
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^verify/([A-Za-z0-9_-]+)/?$ verify.php?cert=$1 [L,QSA]
</IfModule>

<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
</IfModule>
```

> **Note on LinkedIn Link Previews:** Because `http://localhost/...` is only reachable on your local machine, LinkedIn's cloud crawler cannot fetch Open Graph previews from `localhost`. To test LinkedIn link preview cards before deploying to a live server, expose your local site temporarily via an HTTPS tunnel (such as ngrok or Cloudflare Tunnel) and set `base_url` to that HTTPS URL.

---

## 7. End-to-End Local Verification Checklist

1. **Check PHP, GD, and Fonts:** Run a quick CLI check from your project folder:
   ```bash
   php -r '
   echo "GD: " . (function_exists("imagettftext") ? "OK" : "MISSING") . PHP_EOL;
   foreach (["DejaVuSans.ttf", "DejaVuSans-Bold.ttf", "PlayfairDisplay-Bold.ttf"] as $f) {
       $p = __DIR__ . "/assets/fonts/" . $f;
       echo $f . ": " . (is_file($p) && filesize($p) > 10000 ? "OK" : "CHECK") . PHP_EOL;
   }
   '
   ```
2. **Create & Design an Event:** Sign in as an `Admin`, create an event in `admin/event_form.php` (uploading a PNG/JPG background), and open `admin/canvas_builder.php` to position fields and save the layout.
3. **Apply & Approve:** Register a test user (`auth/register.php`), log in, submit an application on `apply.php`, and approve it (`status = 'Approved'`) in `admin/profiles.php`.
4. **Claim & Verify:** Open `claim.php`, submit **Event + Date + Email** to generate `storage/certs/<CERT-ID>.png`, download it via `download.php`, and confirm public verification on `verify.php?cert=<CERT-ID>`.