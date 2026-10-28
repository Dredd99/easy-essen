<?php
/**
 * Easy Essen - Online Food Ordering Web Application
 * Shared Project Foundation
 *
 * Sprint 1 Architecture & Team Responsibilities:
 * - US-01: Browse Available Food Items (Member 1)
 * - US-02: Customize Food Items (Member 2)
 * - US-03: Place an Order (Member 3 / Team Lead)
 *
 * Currency: Thai Baht (THB ฿)
 */

require_once __DIR__ . '/config/db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Easy Essen - Authentic Food Ordering</title>
  
  <!-- Shared Stylesheet -->
  <link rel="stylesheet" href="assets/css/style.css">
  
  <!-- Feature Stylesheets (To be enabled as members deliver their modules) -->
  <!-- <link rel="stylesheet" href="assets/css/menu.css"> -->
  <!-- <link rel="stylesheet" href="assets/css/customize.css"> -->
  <!-- <link rel="stylesheet" href="assets/css/cart.css"> -->
</head>
<body>

  <!-- ========================================================
       SITE HEADER
       ======================================================== -->
  <header class="site-header">
    <div class="container header-inner">
      <a href="index.php" class="brand">
        <span class="brand-icon">🍲</span>
        <div class="brand-text">
          <h1>Easy Essen</h1>
          <span class="brand-tagline">Authentic Food Ordering</span>
        </div>
      </a>

      <div class="header-actions">
        <!-- Currency Notice -->
        <span class="currency-badge">All Prices in <?= htmlspecialchars(APP_CURRENCY_CODE); ?> (<?= htmlspecialchars(APP_CURRENCY_SYMBOL); ?>)</span>
        
        <!-- Cart Trigger Placeholder (US-03) -->
        <button id="cart-toggle-btn" class="cart-button-trigger" type="button" aria-label="View Shopping Cart">
          <span>🛒 Cart</span>
          <span class="cart-counter" id="cart-count">0</span>
        </button>
      </div>
    </div>
  </header>

  <!-- ========================================================
       HERO / WELCOME BANNER
       ======================================================== -->
  <section class="hero-section">
    <div class="container">
      <h2 class="hero-title">Delicious Meals, Cooked Fresh For You</h2>
      <p class="hero-subtitle">Browse our authentic Thai delicacies, customize your portion and spice level, and order with ease.</p>
      <div class="hero-meta">
        <span>📍 Bangkok, Thailand</span>
        <span>•</span>
        <span>⚡ Fresh & Fast Preparation</span>
        <span>•</span>
        <span>💳 Cash on Delivery & QR PromptPay</span>
      </div>
    </div>
  </section>

  <!-- ========================================================
       MAIN CONTENT CONTAINER
       ======================================================== -->
  <main class="main-content">
    <div class="container content-grid">

      <!-- LEFT COLUMN: MENU & BROWSING (US-01) -->
      <div class="primary-column">

        <!-- ====================================================
             PLACEHOLDER 1: FOOD MENU (US-01)
             Assigned to: Member 1
             Scope:
               - Category tabs / filter buttons
               - Food item cards with name, description, price (THB)
               - Availability indicators
               - "Add to Order" / "Customize" action triggers
             ==================================================== -->
        <section id="food-menu-section" class="placeholder-section">
          <div class="placeholder-header">
            <h3 class="placeholder-title">
              <span>📋</span> Menu Items
            </h3>
            <span class="placeholder-tag tag-us01">US-01: Member 1</span>
          </div>

          <div class="placeholder-notice" id="food-menu-placeholder">
            <span class="placeholder-icon">🍛</span>
            <p><strong>Food Menu Module Placeholder</strong></p>
            <p>Member 1 will implement the category filter and food items grid here.</p>
            <div class="placeholder-role">Features: Browse categories, list items with THB prices, availability check.</div>
          </div>

          <!-- Dynamic container where food cards will be injected by Member 1 -->
          <div id="food-menu-container" style="display: none;"></div>
        </section>

      </div><!-- /.primary-column -->

      <!-- RIGHT COLUMN: SHOPPING CART & CHECKOUT (US-03) -->
      <aside class="sidebar-column">

        <!-- ====================================================
             PLACEHOLDER 2: SHOPPING CART (US-03)
             Assigned to: Member 3 / Team Lead (Integration)
             Scope:
               - Selected food items and customization summaries
               - Quantities (+ / -)
               - Subtotal & total price calculations in Thai Baht (THB)
             ==================================================== -->
        <section id="shopping-cart-section" class="placeholder-section">
          <div class="placeholder-header">
            <h3 class="placeholder-title">
              <span>🛒</span> Your Cart
            </h3>
            <span class="placeholder-tag tag-us03">US-03: Team Lead</span>
          </div>

          <div class="placeholder-notice" id="shopping-cart-placeholder">
            <span class="placeholder-icon">🛍️</span>
            <p><strong>Shopping Cart Module Placeholder</strong></p>
            <p>Your cart is currently empty.</p>
            <div class="placeholder-role">Features: Item listing, selected add-ons, quantity controls, THB subtotal.</div>
          </div>

          <!-- Dynamic container where cart items will be injected -->
          <div id="cart-items-container" style="display: none;"></div>
        </section>

        <!-- ====================================================
             PLACEHOLDER 3: CHECKOUT (US-03)
             Assigned to: Member 3 / Team Lead (Integration)
             Scope:
               - Customer info: Name, Phone number, Delivery address
               - Special instructions / notes
               - Backend validation & order submission to database
             ==================================================== -->
        <section id="checkout-section" class="placeholder-section">
          <div class="placeholder-header">
            <h3 class="placeholder-title">
              <span>📦</span> Checkout & Delivery
            </h3>
            <span class="placeholder-tag tag-us03">US-03: Team Lead</span>
          </div>

          <div class="placeholder-notice" id="checkout-placeholder">
            <span class="placeholder-icon">📝</span>
            <p><strong>Checkout Module Placeholder</strong></p>
            <p>Customer details form and order placement will appear here.</p>
            <div class="placeholder-role">Features: Customer delivery form, total confirmation, order submission.</div>
          </div>

          <!-- Dynamic container where checkout form will be injected -->
          <div id="checkout-form-container" style="display: none;"></div>
        </section>

      </aside><!-- /.sidebar-column -->

    </div><!-- /.container.content-grid -->
  </main>

  <!-- ========================================================
       PLACEHOLDER 4: CUSTOMIZATION MODAL (US-02)
       Assigned to: Member 2
       Scope:
         - Modal overlay for selecting food customizations
         - Customization groups (Size, Spice Level, Add-ons)
         - Single-choice restrictions (radio) & multiple-choice (checkbox)
         - Real-time THB price calculation
         - Add configured item to shopping cart
       ======================================================== -->
  <div id="customization-modal-overlay" class="modal-overlay" aria-hidden="true">
    <div class="modal-container" role="dialog" aria-labelledby="customization-modal-title">
      <div class="placeholder-section" style="margin-bottom: 0;">
        <div class="placeholder-header">
          <h3 class="placeholder-title" id="customization-modal-title">
            <span>⚙️</span> Customize Food Item
          </h3>
          <span class="placeholder-tag tag-us02">US-02: Member 2</span>
        </div>

        <div class="placeholder-notice">
          <span class="placeholder-icon">🌶️</span>
          <p><strong>Customization Modal Placeholder</strong></p>
          <p>Member 2 will implement the dynamic customization options dialog here.</p>
          <div class="placeholder-role">Features: Option ownership, single-choice restrictions, add-on pricing in THB.</div>
        </div>

        <!-- Dynamic container where item options will be injected by Member 2 -->
        <div id="customization-content" style="display: none;"></div>
      </div>
    </div>
  </div>

  <!-- ========================================================
       SITE FOOTER
       ======================================================== -->
  <footer class="site-footer">
    <div class="container footer-content">
      <p><strong>Easy Essen</strong> &copy; <?= date('Y'); ?> &bull; Agile Software Development Project</p>
      <p class="footer-meta">Currency: Thai Baht (THB ฿) &bull; Built with PHP, MySQL, HTML5, CSS3, JavaScript</p>
    </div>
  </footer>

  <!-- Shared JavaScript Foundation -->
  <script src="assets/js/main.js"></script>

  <!-- Feature Scripts (To be added as members deliver their modules) -->
  <!-- <script src="assets/js/menu.js"></script> -->
  <!-- <script src="assets/js/customize.js"></script> -->
  <!-- <script src="assets/js/cart.js"></script> -->
</body>
</html>
