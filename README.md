# DOSTED MARKET - Multi-Vendor eCommerce Marketplace

A multi-vendor marketplace platform built with PHP 8+, MySQL/PDO, Bootstrap 5, Bootstrap Icons, and XAMPP.

---

## Features & Capabilities

- **4 Dedicated Roles**:
  - **Admin**: Review & approve/reject product listings, oversee platform orders & deliveries, manage seller commission ledger and mark payouts as settled.
  - **Seller**: List products, edit inventory & stock, track gross and net earnings (after 5% platform commission), and view customer purchase orders.
  - **Customer**: Browse products by category or keyword, add items to cart, select delivery arrangements (Platform vs. Seller), place orders, and print itemized invoices.
  - **Delivery Agent**: View assigned shipments, update status (Assigned, Picked Up, In Transit, Delivered) in real-time.
- **Product Management**:
  - Add listings with automated "pending review" moderation queue.
  - Edit products (`product_edit.php`) to update price, stock, category, or photos.
  - Safe product deletion (`product_delete.php`).
- **Real-Time Order & Delivery Tracking (`track.php`)**:
  - Visual 5-step progress stepper (Order Placed → Assigned → Picked Up → In Transit → Delivered).
  - Searchable by tracking code (e.g., `DST261122000001`).
- **Commission & Payout Engine**:
  - Configurable commission rate (`COMMISSION_PERCENT` in `includes/config.php`, defaults to 5.0%).
  - Automatic calculation of seller net earnings and platform revenue recorded in `seller_payouts` at checkout.
- **Order Details & Invoices (`order_details.php` & `orders.php`)**:
  - Itemized breakdowns with unit pricing, commission breakdown, customer information, and print-ready receipts.

---

## Project Structure

```
DOSTED_MARKET/
├── .htaccess                 # Apache server configuration & file protection
├── 404.php                   # User-friendly 404 error page
├── cart.php                  # Shopping cart management (with stock limits & updates)
├── checkout.php              # Multi-vendor checkout & seller payout generator
├── dashboard.php             # Unified role-based dashboard (Admin, Seller, Customer, Delivery)
├── index.php                 # Marketplace storefront & category search
├── login.php                 # Authentication with 1-click test credential autofill
├── logout.php                # Session destruction & safe redirect
├── order_details.php         # Itemized order invoice & status breakdown
├── order_success.php         # Post-checkout confirmation & tracking code
├── orders.php                # Order history & seller sales received
├── product.php               # Detailed product page with seller preview & stock status
├── product_add.php           # Seller product submission with category suggestions
├── product_edit.php          # Seller/Admin product editor
├── product_delete.php        # Seller/Admin product removal
├── README.md                 # Project documentation
├── robots.txt                # Search engine crawler directives
├── assets/
│   └── style.css             # Custom styles, stepper, cards, and theme variables
├── database/
│   └── dosted_market.sql     # Full SQL schema + demo accounts & sample products
├── includes/
│   ├── config.php            # Dynamic base URL, database connection, and utility functions
│   ├── footer.php            # Global footer component
│   └── header.php            # Responsive navigation bar with role badges and cart counter
└── uploads/                  # Directory for product asset uploads
```

---

## Quick Setup Instructions

### Local XAMPP Development
1. **Start XAMPP**: Start both **Apache** and **MySQL** in the XAMPP Control Panel.
2. **Import Database**:
   - Open phpMyAdmin at `http://localhost/phpmyadmin/`, create a local database (e.g., `dosted_market`), select it, and import `database/dosted_market.sql`.
3. **Environment Configuration**:
   - Copy `.env.example` to `.env` and set your local or production MySQL credentials (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
4. **Access the Storefront**:
   - Open your browser at `http://localhost/DOSTED_MARKET/`.

### InfinityFree Production Deployment
See [DEPLOYMENT.md](DEPLOYMENT.md) for InfinityFree phpMyAdmin import instructions, `deploy/dosted_market_htdocs.zip` upload steps, and security verification.

---

## Demo Test Accounts

The database comes pre-seeded with 4 test accounts ready for instant testing:

| Role | Email | Password | What You Can Test |
|---|---|---|---|
| **Admin** | `admin@dosted.com` | `admin12345` | Approve/reject listings, order statuses, delivery assignments, payout ledger |
| **Seller** | `seller@dosted.com` | `seller12345` | Add/edit products, stock levels, track gross/net earnings and incoming sales |
| **Customer** | `customer@dosted.com` | `customer12345` | Browse catalog, shopping cart, checkout, view order history & print invoices |
| **Delivery** | `delivery@dosted.com` | `delivery12345` | View assigned shipments and update delivery status to Delivered |

*(On `login.php`, click any quick-fill button to auto-populate credentials instantly)*

---

## Production Launch Checklist

- [ ] Connect verified Payment Gateway (Paystack, Hubtel, or Flutterwave) webhooks to auto-mark payments as `paid`.
- [ ] Configure real delivery zones and pricing tiers per region/district.
- [ ] Implement CSRF token validation on all POST forms.
- [ ] Enable HTTPS / SSL certificates.
- [ ] Configure transactional SMTP for order confirmation and shipment tracking emails/SMS.
