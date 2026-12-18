# DOSTED MARKET — InfinityFree Deployment Guide

This project is pre-configured and security-hardened for **InfinityFree** shared hosting.

---

## 1. Configured Database Credentials

| Setting | Value |
|---|---|
| **MySQL Hostname** | `sql110.infinityfree.com` |
| **MySQL Port** | `3306` |
| **Database Name** | `if0_43627485_marketdb` |
| **MySQL Username** | `if0_43627485` |
| **MySQL Password** | Stored securely in `.env` (not committed to Git) |

---

## 2. Step 1 — Import the Database Schema

1. Log in to your **InfinityFree Client Area** -> **Control Panel** -> **MySQL Databases**.
2. Locate **`if0_43627485_marketdb`** and click **phpMyAdmin**.
3. Confirm `if0_43627485_marketdb` is selected in the left sidebar.
4. Open the **Import** tab, choose **`database/dosted_market.sql`** (also copied at `deploy/dosted_market_infinityfree.sql`), and click **Go** / **Import**.
   - `CREATE DATABASE` and `USE` statements have already been removed so the script imports cleanly without shared-hosting permission errors.
   - All tables specify `utf8mb4` / `utf8mb4_unicode_ci`.

---

## 3. Step 2 — Upload Application Files to `htdocs/`

A clean deployment archive has been generated at **`deploy/dosted_market_htdocs.zip`** (all files are well under InfinityFree's **10 MB** single-file limit and exclude `.sql` dumps and documentation).

### Option A: Upload via FTP (Recommended — FileZilla)
1. Extract `deploy/dosted_market_htdocs.zip` to a temporary folder on your computer.
2. In **FileZilla**, enable **Server -> Force showing hidden files** so `.htaccess`, `.env`, and `.user.ini` are visible.
3. Connect to your InfinityFree FTP account (host, username, and password from your InfinityFree Account Details) and open `/htdocs/`.
4. Upload **all extracted files and folders** directly into `/htdocs/` (so `index.php`, `.htaccess`, and `.env` live directly inside `/htdocs/`).
5. Ensure `/htdocs/uploads/` has directory permissions `755`.

### Option B: Rebuild Package Anytime
If you edit project files later, run:
```powershell
powershell -ExecutionPolicy Bypass -File .\prepare_deploy.ps1
```

---

## 4. Step 3 — Verify InfinityFree Panel & SSL Settings

1. **SSL / HTTPS**: Ensure a Free SSL certificate is installed and active for your domain in the InfinityFree **Free SSL Certificates** panel (or Cloudflare SSL set to Full). `.htaccess` automatically redirects HTTP -> HTTPS while exempting `/.well-known/` for certificate verification.
2. **PHP Error Display**:
   - Application code forces `display_errors = Off` in both `includes/config.php` and `.user.ini`.
   - In InfinityFree **Control Panel -> Alter PHP Config**, confirm **Display Errors** is also set to **Off** and **PHP Version** is **8.1+** (recommended **8.2**).

---

## 5. Step 4 — Security Verification Checklist

After uploading, test these URLs in your browser (replace `yourdomain.com`):

- `https://yourdomain.com/` -> Storefront loads over HTTPS with seeded products.
- `http://yourdomain.com/` -> Redirects `301` to `https://yourdomain.com/`.
- `https://yourdomain.com/.env` -> Returns **403 Forbidden** (never downloads).
- `https://yourdomain.com/.user.ini` -> Returns **403 Forbidden**.
- `https://yourdomain.com/includes/config.php` -> Returns **403 Forbidden**.
- `https://yourdomain.com/assets/` -> Returns **403 Forbidden** (directory browsing disabled).
- `https://yourdomain.com/uploads/` -> Returns **403 Forbidden** (directory browsing disabled).
- `https://yourdomain.com/nonexistent-page` -> Displays custom `404.php` page.

> [!IMPORTANT]
> Before opening the site to the public, log in to the admin account (`admin@dosted.com`) and update or remove the demo test accounts and the quick-fill demo card in `login.php`.
