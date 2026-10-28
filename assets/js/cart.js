/**
 * Easy Essen - US-03: Shopping Cart, Checkout & Order Processing
 * Food Ordering Web Application (Agile Software Development)
 *
 * Responsibilities:
 * - Listen for US-02 'add-to-cart' custom events
 * - Manage cart state in memory and persist via localStorage
 * - Combine identical items (same food ID and identical customization options)
 * - Render responsive cart UI with quantity steppers and remove triggers
 * - Render checkout form with client-side Thai phone & address validation
 * - Submit orders to api/place_order.php via Fetch API
 * - Prevent duplicate submissions and handle server recalculations
 * - Display order confirmation and clear cart only upon verified server success
 */

(function() {
  'use strict';

  const STORAGE_KEY = 'easy_essen_cart';

  // Thai phone number pattern:
  // Mobile (10 digits: 06X, 08X, 09X or +66 6/8/9...)
  // Landline (9 digits: 02X, 03X, 04X, 05X, 07X or +66 2/3/4/5/7...)
  const THAI_PHONE_REGEX = /^(?:(?:\+66|0)[689]\d{8}|(?:\+66|0)[2-57]\d{7})$/;

  /**
   * Cart State Manager
   */
  const EasyEssenCart = {
    items: [],
    isSubmitting: false,
    lastConfirmedOrder: null,

    /**
     * Initialize cart on page load
     */
    init() {
      this.loadFromStorage();
      this.bindEvents();
      this.render();
    },

    /**
     * Load cart items from localStorage
     */
    loadFromStorage() {
      try {
        const stored = localStorage.getItem(STORAGE_KEY);
        if (stored) {
          const parsed = JSON.parse(stored);
          if (Array.isArray(parsed)) {
            this.items = parsed.filter(item => this.isValidCartItem(item));
          }
        }
      } catch (err) {
        console.warn('EasyEssenCart: Failed to load cart from localStorage', err);
        this.items = [];
      }
    },

    /**
     * Save cart items to localStorage
     */
    saveToStorage() {
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(this.items));
      } catch (err) {
        console.warn('EasyEssenCart: Failed to save cart to localStorage', err);
      }
    },

    /**
     * Validate cart item structure
     */
    isValidCartItem(item) {
      return (
        item &&
        typeof item === 'object' &&
        Number.isInteger(Number(item.food_item_id)) &&
        Number(item.food_item_id) > 0 &&
        typeof item.name === 'string' &&
        item.name.trim().length > 0 &&
        Number(item.quantity) >= 1 &&
        Number(item.base_price) >= 0 &&
        Number(item.unit_price) >= 0 &&
        Array.isArray(item.selected_customization_ids)
      );
    },

    /**
     * Check if two arrays of customization IDs are identical
     */
    areCustomizationsIdentical(idsA, idsB) {
      if (!Array.isArray(idsA) || !Array.isArray(idsB)) return false;
      if (idsA.length !== idsB.length) return false;
      const sortedA = [...idsA].map(Number).sort((a, b) => a - b);
      const sortedB = [...idsB].map(Number).sort((a, b) => a - b);
      return sortedA.every((val, idx) => val === sortedB[idx]);
    },

    /**
     * Format currency using shared helper or fallback
     */
    formatPrice(amount) {
      if (window.EasyEssen && window.EasyEssen.currency && typeof window.EasyEssen.currency.format === 'function') {
        return window.EasyEssen.currency.format(amount);
      }
      const num = Number(amount) || 0;
      return `฿${num.toFixed(2)}`;
    },

    /**
     * Calculate cart totals
     */
    getTotals() {
      let totalCount = 0;
      let totalPrice = 0;

      this.items.forEach(item => {
        const qty = Number(item.quantity) || 1;
        const unit = Number(item.unit_price) || 0;
        totalCount += qty;
        totalPrice += unit * qty;
      });

      return {
        totalCount,
        totalPrice: Number(totalPrice.toFixed(2))
      };
    },

    /**
     * Bind event listeners
     */
    bindEvents() {
      // 1. Integration with US-02: Listen for 'add-to-cart' custom event
      window.addEventListener('add-to-cart', (event) => {
        this.handleAddToCart(event.detail);
      });

      // 2. Header Cart Toggle Trigger (Scroll to cart / focus)
      const cartToggleBtn = document.getElementById('cart-toggle-btn');
      if (cartToggleBtn) {
        cartToggleBtn.addEventListener('click', () => {
          const cartSection = document.getElementById('shopping-cart-section');
          if (cartSection) {
            cartSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        });
      }
    },

    /**
     * Handle incoming item from US-02
     */
    handleAddToCart(detail) {
      if (!detail || typeof detail !== 'object') {
        console.error('EasyEssenCart: Received invalid add-to-cart event payload', detail);
        return false;
      }

      const foodId = parseInt(detail.food_item_id, 10);
      const name = typeof detail.name === 'string' ? detail.name.trim() : '';
      const basePrice = Math.max(0, parseFloat(detail.base_price) || 0);
      const quantity = Math.max(1, Math.min(99, parseInt(detail.quantity, 10) || 1));
      const rawOptionIds = Array.isArray(detail.selected_customization_ids)
        ? detail.selected_customization_ids
        : [];
      const selectedOptionIds = rawOptionIds
        .map(id => parseInt(id, 10))
        .filter(id => !isNaN(id) && id > 0)
        .sort((a, b) => a - b);

      const unitPrice = Math.max(0, parseFloat(detail.unit_price) || basePrice);
      const subtotal = Math.max(0, parseFloat(detail.subtotal) || (unitPrice * quantity));

      // Extract optional customization labels/names if US-02 provides them
      const customizationLabels = Array.isArray(detail.customization_labels)
        ? detail.customization_labels
        : (detail.customizations || null);

      if (isNaN(foodId) || foodId <= 0 || !name) {
        console.error('EasyEssenCart: Missing required food item fields', detail);
        return false;
      }

      // Check if identical item already exists in cart (same food_item_id and same customization IDs)
      const existingIndex = this.items.findIndex(item =>
        item.food_item_id === foodId &&
        this.areCustomizationsIdentical(item.selected_customization_ids, selectedOptionIds)
      );

      if (existingIndex > -1) {
        // Combine identical item
        const existing = this.items[existingIndex];
        const newQty = Math.min(99, existing.quantity + quantity);
        existing.quantity = newQty;
        existing.subtotal = Number((existing.unit_price * newQty).toFixed(2));
      } else {
        // Add as separate item
        this.items.push({
          food_item_id: foodId,
          name: name,
          base_price: basePrice,
          quantity: quantity,
          selected_customization_ids: selectedOptionIds,
          unit_price: unitPrice,
          subtotal: Number(subtotal.toFixed(2)),
          customization_labels: customizationLabels
        });
      }

      this.saveToStorage();
      this.render();

      // Scroll cart into view if requested or on mobile
      const cartSection = document.getElementById('shopping-cart-section');
      if (cartSection && window.innerWidth < 992) {
        cartSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }

      return true;
    },

    /**
     * Update quantity of a cart item
     */
    updateQuantity(index, newQty) {
      if (index < 0 || index >= this.items.length) return;
      const qty = parseInt(newQty, 10);

      if (isNaN(qty) || qty < 1) {
        this.removeItem(index);
        return;
      }

      const safeQty = Math.min(99, qty);
      this.items[index].quantity = safeQty;
      this.items[index].subtotal = Number((this.items[index].unit_price * safeQty).toFixed(2));

      this.saveToStorage();
      this.render();
    },

    /**
     * Remove single item from cart
     */
    removeItem(index) {
      if (index < 0 || index >= this.items.length) return;
      this.items.splice(index, 1);
      this.saveToStorage();
      this.render();
    },

    /**
     * Clear entire cart
     */
    clearCart() {
      this.items = [];
      this.saveToStorage();
      this.render();
    },

    /**
     * Main UI Render function
     */
    render() {
      this.renderCartCounter();
      this.renderCartSection();
      this.renderCheckoutSection();
    },

    /**
     * Update header cart counter badge
     */
    renderCartCounter() {
      const counterEl = document.getElementById('cart-count');
      if (counterEl) {
        const { totalCount } = this.getTotals();
        counterEl.textContent = totalCount;
        counterEl.setAttribute('aria-label', `${totalCount} items in cart`);
      }
    },

    /**
     * Render Shopping Cart Section (#shopping-cart-section & #cart-items-container)
     */
    renderCartSection() {
      const placeholder = document.getElementById('shopping-cart-placeholder');
      const container = document.getElementById('cart-items-container');

      if (!container) return;

      if (this.items.length === 0) {
        // Empty Cart State
        if (placeholder) placeholder.style.display = 'none';
        container.style.display = 'block';
        container.innerHTML = `
          <div class="cart-empty-view">
            <span class="cart-empty-icon" aria-hidden="true">🛍️</span>
            <h4 class="cart-empty-title">Your Cart is Empty</h4>
            <p class="cart-empty-subtitle">Explore our menu and add authentic Thai dishes to your cart.</p>
            <button type="button" class="btn btn-outline" id="cart-browse-menu-btn">Browse Menu</button>
          </div>
        `;

        const browseBtn = document.getElementById('cart-browse-menu-btn');
        if (browseBtn) {
          browseBtn.addEventListener('click', () => {
            const menuSection = document.getElementById('food-menu-section');
            if (menuSection) {
              menuSection.scrollIntoView({ behavior: 'smooth' });
            }
          });
        }
        return;
      }

      // Cart Has Items
      if (placeholder) placeholder.style.display = 'none';
      container.style.display = 'block';

      const { totalCount, totalPrice } = this.getTotals();

      let itemsHtml = '<div class="cart-items-list">';
      this.items.forEach((item, index) => {
        // Render customization summary tags if available
        let customTagsHtml = '';
        if (Array.isArray(item.customization_labels) && item.customization_labels.length > 0) {
          customTagsHtml = `
            <div class="cart-customizations-list">
              ${item.customization_labels.map(label => `<span class="cart-customization-pill">${this.escapeHtml(label)}</span>`).join('')}
            </div>
          `;
        } else if (item.selected_customization_ids && item.selected_customization_ids.length > 0) {
          customTagsHtml = `
            <div class="cart-customizations-list">
              <span class="cart-customization-pill">${item.selected_customization_ids.length} customization(s)</span>
            </div>
          `;
        }

        itemsHtml += `
          <div class="cart-item-card" data-cart-index="${index}">
            <div class="cart-item-header">
              <div class="cart-item-title-wrap">
                <div class="cart-item-name">${this.escapeHtml(item.name)}</div>
                <div class="cart-item-unit-price">${this.formatPrice(item.unit_price)} each</div>
                ${customTagsHtml}
              </div>
              <button type="button" class="cart-item-remove-btn" data-action="remove" data-index="${index}" aria-label="Remove ${this.escapeHtml(item.name)}">
                <span>✕</span> Remove
              </button>
            </div>

            <div class="cart-item-footer">
              <div class="cart-qty-stepper" role="group" aria-label="Quantity for ${this.escapeHtml(item.name)}">
                <button type="button" class="cart-qty-btn" data-action="decrease" data-index="${index}" ${item.quantity <= 1 ? 'disabled' : ''} aria-label="Decrease quantity">−</button>
                <span class="cart-qty-display" aria-live="polite">${item.quantity}</span>
                <button type="button" class="cart-qty-btn" data-action="increase" data-index="${index}" ${item.quantity >= 99 ? 'disabled' : ''} aria-label="Increase quantity">+</button>
              </div>
              <div class="cart-item-subtotal">
                ${this.formatPrice(item.subtotal)}
              </div>
            </div>
          </div>
        `;
      });
      itemsHtml += '</div>';

      // Summary Box & Actions
      const summaryHtml = `
        <div class="cart-summary-box">
          <div class="cart-summary-line">
            <span>Total Items</span>
            <span>${totalCount}</span>
          </div>
          <div class="cart-summary-total">
            <span>Total Amount</span>
            <span class="total-amount">${this.formatPrice(totalPrice)}</span>
          </div>
        </div>

        <div class="cart-actions">
          <button type="button" class="btn-proceed-checkout" id="btn-cart-proceed-checkout">
            <span>Proceed to Checkout</span> ➔
          </button>
          <button type="button" class="btn-clear-cart" id="btn-cart-clear-all">
            Clear Cart
          </button>
        </div>
      `;

      container.innerHTML = itemsHtml + summaryHtml;

      // Attach Stepper & Remove Handlers
      container.querySelectorAll('[data-action]').forEach(btn => {
        btn.addEventListener('click', (e) => {
          const action = btn.getAttribute('data-action');
          const idx = parseInt(btn.getAttribute('data-index'), 10);
          if (isNaN(idx)) return;

          if (action === 'decrease') {
            this.updateQuantity(idx, this.items[idx].quantity - 1);
          } else if (action === 'increase') {
            this.updateQuantity(idx, this.items[idx].quantity + 1);
          } else if (action === 'remove') {
            this.removeItem(idx);
          }
        });
      });

      // Attach Clear Cart Handler
      const clearBtn = document.getElementById('btn-cart-clear-all');
      if (clearBtn) {
        clearBtn.addEventListener('click', () => {
          if (window.confirm('Are you sure you want to clear all items from your cart?')) {
            this.clearCart();
          }
        });
      }

      // Attach Proceed to Checkout Handler
      const checkoutBtn = document.getElementById('btn-cart-proceed-checkout');
      if (checkoutBtn) {
        checkoutBtn.addEventListener('click', () => {
          const checkoutSection = document.getElementById('checkout-section');
          if (checkoutSection) {
            checkoutSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            const nameInput = document.getElementById('customer_name');
            if (nameInput) {
              setTimeout(() => nameInput.focus(), 300);
            }
          }
        });
      }
    },

    /**
     * Render Checkout Section (#checkout-section & #checkout-form-container)
     */
    renderCheckoutSection() {
      const placeholder = document.getElementById('checkout-placeholder');
      const container = document.getElementById('checkout-form-container');

      if (!container) return;

      // If we just had a successful order confirmed and cart is now empty, keep displaying the confirmation card
      if (this.items.length === 0 && this.lastConfirmedOrder) {
        if (placeholder) placeholder.style.display = 'none';
        container.style.display = 'block';
        this.renderOrderConfirmation(container, this.lastConfirmedOrder);
        return;
      }

      if (this.items.length === 0) {
        // Empty Cart: Show helpful notice
        if (placeholder) {
          placeholder.style.display = 'block';
          placeholder.innerHTML = `
            <span class="placeholder-icon">📝</span>
            <p><strong>Checkout & Delivery</strong></p>
            <p>Your cart is currently empty. Add customized food items above to complete checkout.</p>
          `;
        }
        container.style.display = 'none';
        container.innerHTML = '';
        return;
      }

      // Has Items: Show Order Summary and Form
      if (placeholder) placeholder.style.display = 'none';
      container.style.display = 'block';

      const { totalPrice, totalCount } = this.getTotals();

      // Mini Order Summary List
      let miniSummaryItemsHtml = '';
      this.items.forEach(item => {
        miniSummaryItemsHtml += `
          <li class="checkout-item-mini-row">
            <div>
              <span class="checkout-item-mini-title">${item.quantity}× ${this.escapeHtml(item.name)}</span>
              ${item.selected_customization_ids && item.selected_customization_ids.length > 0 ? `<div class="checkout-item-mini-options">(${item.selected_customization_ids.length} custom options)</div>` : ''}
            </div>
            <span class="checkout-item-mini-subtotal">${this.formatPrice(item.subtotal)}</span>
          </li>
        `;
      });

      container.innerHTML = `
        <div class="checkout-wrapper">
          <!-- Live Order Summary -->
          <div class="checkout-order-summary">
            <div class="checkout-summary-header">
              <span>📋</span> Order Review (${totalCount} ${totalCount === 1 ? 'item' : 'items'})
            </div>
            <ul class="checkout-items-mini-list">
              ${miniSummaryItemsHtml}
            </ul>
            <div class="checkout-summary-final-total">
              <span>Total to Pay</span>
              <span class="total-amount">${this.formatPrice(totalPrice)}</span>
            </div>
          </div>

          <!-- Checkout Form -->
          <form id="checkout-order-form" class="checkout-form" novalidate>
            <!-- Error Banner -->
            <div id="checkout-error-msg" class="checkout-alert checkout-alert-error" role="alert">
              <span>⚠️</span>
              <div id="checkout-error-text"></div>
            </div>

            <!-- Customer Name -->
            <div class="form-group">
              <label for="customer_name" class="form-label">
                <span>Customer Name</span>
                <span class="form-label-required">*Required</span>
              </label>
              <input type="text" id="customer_name" name="customer_name" class="form-input" placeholder="e.g. Somchai Prasert" maxlength="100" required autocomplete="name">
              <span class="form-error-text" id="err-customer_name">Please enter your full name.</span>
            </div>

            <!-- Phone Number -->
            <div class="form-group">
              <label for="customer_phone" class="form-label">
                <span>Phone Number</span>
                <span class="form-label-required">*Required (Thai Format)</span>
              </label>
              <input type="tel" id="customer_phone" name="customer_phone" class="form-input" placeholder="e.g. 081-234-5678" maxlength="25" required autocomplete="tel">
              <span class="form-helper">Accepts standard 9 or 10-digit Thai numbers (e.g., 081-234-5678).</span>
              <span class="form-error-text" id="err-customer_phone">Please enter a valid Thai phone number.</span>
            </div>

            <!-- Delivery Address -->
            <div class="form-group">
              <label for="customer_address" class="form-label">
                <span>Delivery Address</span>
                <span class="form-label-required">*Required</span>
              </label>
              <textarea id="customer_address" name="customer_address" rows="3" class="form-textarea" placeholder="e.g. 45/2 Sukhumvit Soi 21, Asok, Bangkok" maxlength="1000" required autocomplete="street-address"></textarea>
              <span class="form-error-text" id="err-customer_address">Please enter your delivery address.</span>
            </div>

            <!-- Order Notes (Optional) -->
            <div class="form-group">
              <label for="order_notes" class="form-label">
                <span>Special Notes / Delivery Instructions</span>
                <span class="form-label-optional">(Optional)</span>
              </label>
              <textarea id="order_notes" name="order_notes" rows="2" class="form-textarea" placeholder="e.g. Ring the doorbell, leave at front door, no plastic cutlery." maxlength="1000"></textarea>
            </div>

            <!-- Submit Button -->
            <button type="submit" id="btn-submit-order" class="btn-submit-order" ${this.isSubmitting ? 'disabled' : ''}>
              ${this.isSubmitting ? '<span class="spinner-icon"></span> Processing Order...' : `<span>Place Order • ${this.formatPrice(totalPrice)}</span>`}
            </button>
          </form>
        </div>
      `;

      this.bindCheckoutForm();
    },

    /**
     * Bind checkout form submission and input validation
     */
    bindCheckoutForm() {
      const form = document.getElementById('checkout-order-form');
      if (!form) return;

      const nameInput = document.getElementById('customer_name');
      const phoneInput = document.getElementById('customer_phone');
      const addressInput = document.getElementById('customer_address');
      const errorBanner = document.getElementById('checkout-error-msg');
      const errorText = document.getElementById('checkout-error-text');

      // Clear field errors on user typing
      [nameInput, phoneInput, addressInput].forEach(input => {
        if (!input) return;
        input.addEventListener('input', () => {
          input.classList.remove('is-invalid');
          const errEl = document.getElementById(`err-${input.id}`);
          if (errEl) errEl.classList.remove('is-visible');
          if (errorBanner) errorBanner.classList.remove('is-visible');
        });
      });

      form.addEventListener('submit', async (e) => {
        e.preventDefault();

        if (this.isSubmitting) return;

        // Reset previous errors
        if (errorBanner) errorBanner.classList.remove('is-visible');

        const name = nameInput ? nameInput.value.trim() : '';
        const phone = phoneInput ? phoneInput.value.trim() : '';
        const address = addressInput ? addressInput.value.trim() : '';
        const notes = document.getElementById('order_notes') ? document.getElementById('order_notes').value.trim() : '';

        let hasError = false;

        // 1. Validate Customer Name
        if (!name) {
          this.showFieldError('customer_name', 'Customer name cannot be empty.');
          hasError = true;
        }

        // 2. Validate Thai Phone Number
        const strippedPhone = phone.replace(/[\s\-\(\)\.]/g, '');
        if (!phone) {
          this.showFieldError('customer_phone', 'Phone number is required.');
          hasError = true;
        } else if (!THAI_PHONE_REGEX.test(strippedPhone)) {
          this.showFieldError('customer_phone', 'Please enter a valid Thai phone number (e.g. 081-234-5678).');
          hasError = true;
        }

        // 3. Validate Delivery Address
        if (!address) {
          this.showFieldError('customer_address', 'Delivery address cannot be empty.');
          hasError = true;
        }

        // 4. Validate Cart
        if (this.items.length === 0) {
          this.showFormError('Your shopping cart is empty. Please add items before checking out.');
          hasError = true;
        }

        if (hasError) return;

        // Prepare Order Payload
        const payload = {
          customer_name: name,
          customer_phone: phone,
          customer_address: address,
          order_notes: notes || null,
          items: this.items.map(item => ({
            food_item_id: item.food_item_id,
            quantity: item.quantity,
            selected_customization_ids: item.selected_customization_ids || []
          }))
        };

        // Set Submitting State
        this.setSubmitting(true);

        try {
          const response = await fetch('/Easy_Essen/api/place_order.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
          });

          let result;
          try {
            result = await response.json();
          } catch (jsonErr) {
            throw new Error(`Server returned status ${response.status} with invalid JSON.`);
          }

          if (!response.ok || !result.success) {
            const errorMsg = result && result.error ? result.error : `Order failed (Status ${response.status}). Please try again.`;
            this.showFormError(errorMsg);
            this.setSubmitting(false);
            return;
          }

          // Order Success Confirmed by Server
          this.lastConfirmedOrder = {
            order_id: result.order_id,
            total_price: result.total_price,
            formatted_total: result.formatted_total || this.formatPrice(result.total_price),
            customer_name: result.customer_name || name,
            customer_phone: phone,
            customer_address: address,
            notes: notes
          };

          // Order successfully completed
          this.isSubmitting = false;

          // Clear cart only on confirmed success
          this.clearCart();

        } catch (netErr) {
          console.error('Order submission network error:', netErr);
          this.showFormError('Network or server connection failed. Your cart has been preserved. Please check your connection and try again.');
          this.setSubmitting(false);
        }
      });
    },

    /**
     * Show validation error for specific form field
     */
    showFieldError(fieldId, message) {
      const field = document.getElementById(fieldId);
      const errEl = document.getElementById(`err-${fieldId}`);
      if (field) {
        field.classList.add('is-invalid');
        field.focus();
      }
      if (errEl) {
        errEl.textContent = message;
        errEl.classList.add('is-visible');
      }
    },

    /**
     * Show general form error banner
     */
    showFormError(message) {
      const errorBanner = document.getElementById('checkout-error-msg');
      const errorText = document.getElementById('checkout-error-text');
      if (errorText) errorText.textContent = message;
      if (errorBanner) {
        errorBanner.classList.add('is-visible');
        errorBanner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    },

    /**
     * Set submitting loading state
     */
    setSubmitting(isSubmitting) {
      this.isSubmitting = isSubmitting;
      const submitBtn = document.getElementById('btn-submit-order');
      if (submitBtn) {
        submitBtn.disabled = isSubmitting;
        if (isSubmitting) {
          submitBtn.innerHTML = '<span class="spinner-icon"></span> Placing Order...';
        } else {
          const { totalPrice } = this.getTotals();
          submitBtn.innerHTML = `<span>Place Order • ${this.formatPrice(totalPrice)}</span>`;
        }
      }
    },

    /**
     * Render Order Confirmation Card
     */
    renderOrderConfirmation(container, order) {
      container.innerHTML = `
        <div class="order-confirmation-card" role="alert" aria-live="assertive">
          <span class="confirmation-badge-icon" aria-hidden="true">🎉</span>
          <h3 class="confirmation-title">Order Confirmed!</h3>
          <p class="confirmation-subtitle">Thank you for your order. Our kitchen has received it and is preparing your meal.</p>

          <div class="order-receipt-box">
            <div class="receipt-row">
              <span class="receipt-label">Order Reference:</span>
              <span class="receipt-value">#${order.order_id}</span>
            </div>
            <div class="receipt-row">
              <span class="receipt-label">Customer Name:</span>
              <span class="receipt-value">${this.escapeHtml(order.customer_name)}</span>
            </div>
            <div class="receipt-row">
              <span class="receipt-label">Phone:</span>
              <span class="receipt-value">${this.escapeHtml(order.customer_phone)}</span>
            </div>
            <div class="receipt-row">
              <span class="receipt-label">Delivery Address:</span>
              <span class="receipt-value">${this.escapeHtml(order.customer_address)}</span>
            </div>
            ${order.notes ? `
            <div class="receipt-row">
              <span class="receipt-label">Special Notes:</span>
              <span class="receipt-value">${this.escapeHtml(order.notes)}</span>
            </div>` : ''}
            <div class="receipt-row">
              <span class="receipt-label">Status:</span>
              <span class="order-status-badge">Pending / In Kitchen</span>
            </div>
            <div class="receipt-row" style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed var(--border-dark);">
              <span class="receipt-label">Confirmed Total:</span>
              <span class="receipt-value receipt-value-highlight">${order.formatted_total}</span>
            </div>
          </div>

          <button type="button" class="btn-order-more" id="btn-order-more">
            🍲 Order More Food
          </button>
        </div>
      `;

      const orderMoreBtn = document.getElementById('btn-order-more');
      if (orderMoreBtn) {
        orderMoreBtn.addEventListener('click', () => {
          this.lastConfirmedOrder = null;
          this.render();
          const menuSection = document.getElementById('food-menu-section');
          if (menuSection) {
            menuSection.scrollIntoView({ behavior: 'smooth' });
          }
        });
      }
    },

    /**
     * Escape HTML helper for XSS prevention
     */
    escapeHtml(str) {
      if (typeof str !== 'string') return '';
      return str
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }
  };

  // Expose on window for testing & integration
  window.EasyEssenCart = EasyEssenCart;

  // Auto-init on DOMContentLoaded
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => EasyEssenCart.init());
  } else {
    EasyEssenCart.init();
  }

})();
