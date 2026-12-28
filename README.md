# 🏨 Hotel The Blue Moon — Pure PHP & MySQL Academic Edition (`php-mysql` branch)

> **Stack:** **HTML5 • CSS3 • Vanilla JavaScript (ES6) • Bootstrap 5 • PHP 8 PDO • MySQL / MariaDB**  
> **Note:** Your live Vercel + Supabase cloud deployment runs from the **`main`** branch. This **`php-mysql`** branch provides the 100% classic XAMPP/WAMP PHP + MySQL implementation matching coursework requirements.

---

## 🚀 Running Locally with XAMPP / WAMP

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Import [database/blue_moon_mysql.sql](database/blue_moon_mysql.sql) in **phpMyAdmin** (creates database `hotel_blue_moon`), or run:
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < database\blue_moon_mysql.sql
   ```
3. Serve via XAMPP (`C:\xampp\htdocs\blue-moon-web`) or PHP's built-in server:
   ```bat
   C:\xampp\php\php.exe -S 127.0.0.1:8080
   ```
4. Open:
   - Guest Portal: `http://127.0.0.1:8080/index.html`
   - Staff Hub: `http://127.0.0.1:8080/admin.html`
