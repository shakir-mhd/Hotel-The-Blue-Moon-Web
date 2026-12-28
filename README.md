# 🏨 Hotel The Blue Moon — Luxury Resort & Staff Operations Hub

> **Academic Project Submission**  
> **Frontend Stack:** Pure **HTML5 • CSS3 • Vanilla JavaScript (ES6) • Bootstrap 5.3.3** (Zero frameworks / Zero build step)  
> **Backend & Cloud Hosting:** **Supabase (PostgreSQL 17 SQL, 3NF Schema, `pgcrypto` Bcrypt, RLS)** & **Vercel Static Edge CDN**  
> **Offline MySQL Equivalent:** Normalized MySQL schema available in [database/blue_moon_mysql.sql](database/blue_moon_mysql.sql)  
> **Budget:** **$0.00 Zero-Cost Architecture**

---

## 🌐 Live Deployments

| Interface | URL | Access Description |
| :--- | :--- | :--- |
| **Public Guest Experience** | [https://hotel-the-blue-moon-web.vercel.app](https://hotel-the-blue-moon-web.vercel.app) | Live MySQL/PostgreSQL tariffs, booking wizard with anti-overbooking locks, gallery lightbox, guest reservation & printable receipt lookup |
| **Staff Operations Hub** | [https://hotel-the-blue-moon-web.vercel.app/admin](https://hotel-the-blue-moon-web.vercel.app/admin) | Role-based multi-department portal (**Receptionist**, **Room Keeper**, **General Manager**) |

---

## 🗄️ 3NF Relational Database Normalization

- **`customer`**: Guest identity (`customer_id` PK, `national_id` UK, `email` UK, `username` UK, `password_hash`).
- **`room`**: Physical sanctuaries (`room_no` PK, `room_type`, `status`).
- **`room_pricing`**: Composite PK `(room_no, period)` -> `price` (2NF/3NF compliant: supports independent `night` and `day` tariffs per room).
- **`booking`**: Links `customer_id` -> `customer` and `room_no` -> `room` with date validity constraints.
- **`invoice`**: 1-to-1 unique FK `booking_id` -> `booking` (`amount >= 0`).
- **`employee` & `salary`**: Separated 1-to-1 compensation table (`salary.employee_id` PK/FK) enforcing Principle of Least Privilege.
- **`login_history` & `staff_session`**: Immutable login audit trail and 256-bit cryptographically random session tokens (`expires_at` enforced on the database server).
- **`contact_messages`**: Public guest inquiries.

---

## 🔒 Security Controls

1. **Server-Side Session Authentication (`staff_session`) & RBAC:** Staff login returns a random 256-bit session token checked by `_require_staff_role(...)` on every staff/manager RPC. Unauthenticated callers receive errors even if using the public Supabase anon key.
2. **Principle of Least Privilege (Server-Filtered):** Room Keepers receive only turnover queue & room state (no salaries, financial revenue, invoices, or guest PII); Receptionists cannot view payroll or financial ledgers; Manager-only operations verify General Manager credentials on the database server.
3. **Authoritative Server-Side Pricing & Anti-Overbooking:** Online and walk-in bookings compute totals directly from `room_pricing` (`FOR UPDATE` row locks prevent concurrent double-booking).
4. **DOM XSS & Header Hardening:** Untrusted strings pass through `escapeHtml()`, tables use delegated `data-*` click handlers, CSV exports neutralize formula prefixes, and `vercel.json` enforces `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, and `Referrer-Policy`.
