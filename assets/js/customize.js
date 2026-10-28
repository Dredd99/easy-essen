/**
 * Easy Essen - US-02: Customize Food Items
 * Assigned to: Member 2
 *
 * Responsibilities:
 *   - Listen for 'open-customize-modal' application event
 *   - Render customization options (single-choice radio, multiple-choice checkboxes)
 *   - Enforce selection limits (min/max), required fields, and option availability
 *   - Provide interactive quantity controls (1 - 20) with real-time clamping
 *   - Calculate real-time Unit Price and Subtotal in Thai Baht (฿)
 *   - Dispatch 'add-to-cart' event with flat selected customization IDs
 *   - Support closing via Close button, Cancel button, Escape key, or clicking backdrop
 *   - Provide keyboard accessibility & focus management
 */

(() => {
  'use strict';

  // Minimum & Maximum Quantity Limits
  const MIN_QUANTITY = 1;
  const MAX_QUANTITY = 20;

  // DOM Elements
  const overlay = document.getElementById('customization-modal-overlay');
  const content = document.getElementById('customization-content');
  const modalContainer = overlay ? overlay.querySelector('.modal-container') : null;

  if (!overlay || !content) {
    console.warn('Easy Essen US-02: Customization modal overlay or content container not found in DOM.');
    return;
  }

  // Active state
  let currentItem = null;
  let currentQuantity = 1;
  let selectedOptionIds = new Set();
  let previousActiveElement = null;
  let isBackdropMouseDown = false;

  /**
   * Currency formatter helper reusing window.EasyEssen if available
   */
  const formatTHB = (amount) => {
    if (window.EasyEssen && window.EasyEssen.currency && typeof window.EasyEssen.currency.format === 'function') {
      return window.EasyEssen.currency.format(amount);
    }
    const num = Number(amount) || 0;
    return `฿${num.toFixed(2)}`;
  };

  /**
   * Robust boolean helper handling booleans, numbers, and strings ('true', '1', etc.)
   */
  const toBool = (val, defaultVal = false) => {
    if (val === undefined || val === null) return defaultVal;
    if (typeof val === 'boolean') return val;
    if (typeof val === 'number') return val !== 0;
    if (typeof val === 'string') {
      const s = val.trim().toLowerCase();
      return s === '1' || s === 'true' || s === 'yes';
    }
    return Boolean(val);
  };

  /**
   * Robust number helper for prices
   */
  const toPrice = (val, defaultVal = 0) => {
    if (val === undefined || val === null) return defaultVal;
    const num = parseFloat(val);
    return isNaN(num) ? defaultVal : num;
  };

  /**
   * Normalize food item and its customization data structure defensively
   * Supports both US-01 formats:
   *  - { foodItem: { ... }, customizationGroups: [ ... ] }
   *  - { id, name, price, customization_groups: [ ... ] }
   */
  const normalizeFoodItem = (detail) => {
    if (!detail) return null;

    const rawItem = detail.foodItem || detail.item || detail;
    const rawGroups = detail.customizationGroups ||
                      detail.customization_groups ||
                      rawItem.customization_groups ||
                      rawItem.customizationGroups ||
                      rawItem.customizations ||
                      [];

    const normalizedGroups = Array.isArray(rawGroups) ? rawGroups.map((g) => {
      const rawOptions = g.options || g.customization_options || [];
      const selType = (g.selection_type || (g.max_selection === 1 ? 'single' : 'multiple')).toLowerCase();
      const isReq = toBool(g.is_required, false) || (Number(g.min_selection) > 0);
      const minSel = g.min_selection !== undefined ? Number(g.min_selection) : (isReq ? 1 : 0);
      const maxSel = g.max_selection !== null && g.max_selection !== undefined
        ? Number(g.max_selection)
        : (selType === 'single' ? 1 : null);

      return {
        id: Number(g.id),
        foodItemId: Number(g.food_item_id || rawItem.id || 0),
        name: String(g.name || 'Options'),
        selectionType: selType === 'single' ? 'single' : 'multiple',
        isRequired: isReq,
        minSelection: minSel,
        maxSelection: maxSel,
        options: Array.isArray(rawOptions) ? rawOptions.map((opt) => ({
          id: Number(opt.id),
          groupId: Number(opt.group_id || g.id),
          name: String(opt.name || ''),
          price: toPrice(opt.price, 0),
          isAvailable: toBool(opt.is_available, true)
        })) : []
      };
    }) : [];

    return {
      id: Number(rawItem.id || rawItem.food_item_id || 0),
      name: String(rawItem.name || 'Food Item'),
      description: String(rawItem.description || ''),
      price: toPrice(rawItem.price ?? rawItem.base_price, 0),
      imageUrl: rawItem.image_url || rawItem.imageUrl || '',
      isAvailable: toBool(rawItem.is_available, true),
      customizationGroups: normalizedGroups
    };
  };

  /**
   * Calculate live pricing:
   * Unit Price = Base Price + Selected Customization Prices
   * Subtotal = Unit Price * Quantity
   */
  const calculatePricing = () => {
    if (!currentItem) {
      return { basePrice: 0, customizationPrice: 0, unitPrice: 0, subtotal: 0 };
    }

    const basePrice = toPrice(currentItem.price, 0);
    let customizationPrice = 0;

    currentItem.customizationGroups.forEach((group) => {
      group.options.forEach((option) => {
        if (selectedOptionIds.has(option.id)) {
          customizationPrice += toPrice(option.price, 0);
        }
      });
    });

    const unitPrice = basePrice + customizationPrice;
    const subtotal = unitPrice * currentQuantity;

    return {
      basePrice,
      customizationPrice,
      unitPrice: Number(unitPrice.toFixed(2)),
      subtotal: Number(subtotal.toFixed(2))
    };
  };

  /**
   * Update real-time price displays in the modal
   */
  const updatePriceDisplay = () => {
    const { unitPrice, subtotal } = calculatePricing();

    const unitPriceEl = content.querySelector('#customize-unit-price');
    if (unitPriceEl) {
      unitPriceEl.textContent = formatTHB(unitPrice);
    }

    const subtotalEl = content.querySelector('#customize-subtotal-price');
    if (subtotalEl) {
      subtotalEl.textContent = formatTHB(subtotal);
    }

    const submitBtn = content.querySelector('#customize-add-cart-btn');
    if (submitBtn) {
      if (currentItem && !currentItem.isAvailable) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<span>Item Sold Out</span>`;
      } else {
        submitBtn.disabled = false;
        submitBtn.innerHTML = `<span>🛒 Add to Cart &bull; ${formatTHB(subtotal)}</span>`;
      }
    }
  };

  /**
   * Manage multiple-choice max limits and option item styling
   */
  const syncGroupOptionStates = (groupId) => {
    if (!currentItem) return;
    const group = currentItem.customizationGroups.find((g) => g.id === groupId);
    if (!group) return;

    const groupEl = content.querySelector(`.customization-group[data-group-id="${groupId}"]`);
    if (!groupEl) return;

    if (group.selectionType === 'multiple' && group.maxSelection !== null) {
      // Count currently selected options in this group
      let count = 0;
      group.options.forEach((opt) => {
        if (selectedOptionIds.has(opt.id)) count++;
      });

      const atMax = count >= group.maxSelection;

      groupEl.querySelectorAll('.customization-option-item').forEach((itemEl) => {
        const optId = Number(itemEl.dataset.optionId);
        const option = group.options.find((o) => o.id === optId);
        const input = itemEl.querySelector('input');

        if (!option || !input) return;

        // If option is inherently sold out/unavailable, it must stay disabled
        if (!option.isAvailable) {
          input.disabled = true;
          itemEl.classList.add('is-disabled');
          return;
        }

        // If at max limit and this option is NOT selected, disable it
        const isSelected = selectedOptionIds.has(optId);
        if (atMax && !isSelected) {
          input.disabled = true;
          itemEl.classList.add('is-disabled');
        } else {
          input.disabled = false;
          itemEl.classList.remove('is-disabled');
        }
      });
    }

    // Sync is-selected class and input.checked on all items in this group
    groupEl.querySelectorAll('.customization-option-item').forEach((itemEl) => {
      const optId = Number(itemEl.dataset.optionId);
      const isSelected = selectedOptionIds.has(optId);
      itemEl.classList.toggle('is-selected', isSelected);

      const input = itemEl.querySelector('input');
      if (input && input.checked !== isSelected) {
        input.checked = isSelected;
      }
    });
  };

  /**
   * Handle radio or checkbox changes
   */
  const handleOptionChange = (group, option, checked, inputEl) => {
    if (!currentItem) return;

    if (group.selectionType === 'single') {
      // Remove any other selection from this group
      group.options.forEach((opt) => selectedOptionIds.delete(opt.id));
      if (checked) {
        selectedOptionIds.add(option.id);
      }
    } else {
      // Multiple selection
      if (checked) {
        // Enforce max limit check
        let count = 0;
        group.options.forEach((opt) => {
          if (selectedOptionIds.has(opt.id)) count++;
        });

        if (group.maxSelection !== null && count >= group.maxSelection) {
          if (inputEl) inputEl.checked = false;
          return; // Max reached
        }
        selectedOptionIds.add(option.id);
      } else {
        selectedOptionIds.delete(option.id);
      }
    }

    // Clear group error if constraint is now satisfied
    clearGroupError(group.id);

    // Sync option states (disabled for max, is-selected, input.checked)
    syncGroupOptionStates(group.id);

    // Update prices
    updatePriceDisplay();
  };

  /**
   * Set and clamp quantity between 1 and 20
   */
  const setQuantity = (newQty) => {
    let qty = parseInt(newQty, 10);
    if (isNaN(qty) || qty < MIN_QUANTITY) qty = MIN_QUANTITY;
    if (qty > MAX_QUANTITY) qty = MAX_QUANTITY;

    currentQuantity = qty;

    const input = content.querySelector('#customize-qty-input');
    const minusBtn = content.querySelector('#customize-qty-minus');
    const plusBtn = content.querySelector('#customize-qty-plus');

    if (input && Number(input.value) !== currentQuantity) {
      input.value = currentQuantity;
    }
    if (minusBtn) minusBtn.disabled = currentQuantity <= MIN_QUANTITY;
    if (plusBtn) plusBtn.disabled = currentQuantity >= MAX_QUANTITY;

    updatePriceDisplay();
  };

  /**
   * Clear error state for a single group
   */
  const clearGroupError = (groupId) => {
    const groupEl = content.querySelector(`.customization-group[data-group-id="${groupId}"]`);
    if (groupEl) {
      groupEl.classList.remove('has-error');
      const errEl = groupEl.querySelector('.customization-group-error');
      if (errEl) {
        errEl.textContent = '';
        errEl.style.display = 'none';
      }
    }

    // Hide general alert banner if all errors resolved
    const alertBanner = content.querySelector('#customize-alert-banner');
    const hasAnyError = content.querySelector('.customization-group.has-error');
    if (alertBanner && !hasAnyError) {
      alertBanner.hidden = true;
    }
  };

  /**
   * Validate customization choices before adding to cart
   */
  const validateCustomizations = () => {
    if (!currentItem) return { valid: false, errors: ['No food item selected.'] };

    if (!currentItem.isAvailable) {
      return { valid: false, errors: ['This food item is currently sold out.'] };
    }

    const errors = [];
    let firstInvalidGroupEl = null;

    currentItem.customizationGroups.forEach((group) => {
      let count = 0;
      let hasUnavailableSelected = false;

      group.options.forEach((opt) => {
        if (selectedOptionIds.has(opt.id)) {
          count++;
          if (!opt.isAvailable) {
            hasUnavailableSelected = true;
          }
        }
      });

      const groupEl = content.querySelector(`.customization-group[data-group-id="${group.id}"]`);
      const errorMsgEl = groupEl ? groupEl.querySelector('.customization-group-error') : null;

      let groupError = '';

      if (hasUnavailableSelected) {
        groupError = `"${group.name}" contains an unavailable option that cannot be ordered.`;
      } else if (group.isRequired && count === 0) {
        groupError = `Please select an option for "${group.name}".`;
      } else if (group.minSelection > 0 && count < group.minSelection) {
        groupError = `Please select at least ${group.minSelection} option(s) for "${group.name}".`;
      } else if (group.maxSelection !== null && count > group.maxSelection) {
        groupError = `You can select at most ${group.maxSelection} option(s) for "${group.name}".`;
      }

      if (groupError) {
        errors.push(groupError);
        if (groupEl) {
          groupEl.classList.add('has-error');
          if (!firstInvalidGroupEl) firstInvalidGroupEl = groupEl;
        }
        if (errorMsgEl) {
          errorMsgEl.textContent = `⚠️ ${groupError}`;
          errorMsgEl.style.display = 'flex';
        }
      } else {
        if (groupEl) groupEl.classList.remove('has-error');
        if (errorMsgEl) {
          errorMsgEl.textContent = '';
          errorMsgEl.style.display = 'none';
        }
      }
    });

    const alertBanner = content.querySelector('#customize-alert-banner');
    if (errors.length > 0) {
      if (alertBanner) {
        alertBanner.hidden = false;
        const msgEl = alertBanner.querySelector('.customize-alert-text');
        if (msgEl) {
          msgEl.textContent = errors[0];
        }
      }

      if (firstInvalidGroupEl) {
        firstInvalidGroupEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
      return { valid: false, errors };
    }

    if (alertBanner) {
      alertBanner.hidden = true;
    }

    return { valid: true, errors: [] };
  };

  /**
   * Render HTML for customization modal into #customization-content
   */
  const renderModalContent = (item) => {
    const hasImage = Boolean(item.imageUrl);

    let groupsHtml = '';
    if (item.customizationGroups.length === 0) {
      groupsHtml = `
        <div class="customization-group">
          <p class="customization-group-rule" style="margin: 0; text-align: center;">
            No customizable options available for this item.
          </p>
        </div>
      `;
    } else {
      groupsHtml = item.customizationGroups.map((group) => {
        const badgeClass = group.isRequired ? 'badge-required' : 'badge-optional';
        const badgeText = group.isRequired ? 'Required' : 'Optional';

        let ruleText = '';
        if (group.selectionType === 'single') {
          ruleText = 'Select 1 option';
        } else if (group.minSelection > 0 && group.maxSelection) {
          ruleText = `Choose ${group.minSelection} to ${group.maxSelection} options`;
        } else if (group.maxSelection) {
          ruleText = `Choose up to ${group.maxSelection} options`;
        } else {
          ruleText = 'Choose any options (optional)';
        }

        const optionsHtml = group.options.map((option) => {
          const inputType = group.selectionType === 'single' ? 'radio' : 'checkbox';
          const inputName = group.selectionType === 'single'
            ? `customization_group_${group.id}`
            : `customization_group_${group.id}[]`;
          const isSelected = selectedOptionIds.has(option.id);
          const isDisabled = !option.isAvailable;
          const priceFormatted = option.price > 0
            ? `+${formatTHB(option.price)}`
            : '+฿0.00';
          const priceClass = option.price > 0 ? 'has-charge' : '';

          return `
            <label class="customization-option-item ${isSelected ? 'is-selected' : ''} ${isDisabled ? 'is-disabled' : ''}" data-option-id="${option.id}">
              <div class="option-left">
                <input
                  type="${inputType}"
                  name="${inputName}"
                  value="${option.id}"
                  class="option-input"
                  data-group-id="${group.id}"
                  data-option-id="${option.id}"
                  ${isSelected ? 'checked' : ''}
                  ${isDisabled ? 'disabled' : ''}
                  aria-label="${option.name}"
                />
                <span class="option-name">${escapeHtml(option.name)}</span>
              </div>
              <div class="option-right">
                ${isDisabled ? '<span class="option-status-tag">Sold Out</span>' : ''}
                <span class="option-price-tag ${priceClass}">${priceFormatted}</span>
              </div>
            </label>
          `;
        }).join('');

        return `
          <div class="customization-group" data-group-id="${group.id}">
            <div class="customization-group-header">
              <h4 class="customization-group-title">
                ${escapeHtml(group.name)}
              </h4>
              <span class="customization-group-badge ${badgeClass}">${badgeText}</span>
            </div>
            <div class="customization-group-rule">${ruleText}</div>
            <div class="customization-group-error" role="alert" style="display: none;"></div>
            <div class="customization-options-list">
              ${optionsHtml}
            </div>
          </div>
        `;
      }).join('');
    }

    content.innerHTML = `
      <!-- Modal Header -->
      <div class="customize-modal-header">
        <div class="customize-modal-title-wrap">
          <span class="customize-modal-icon">🍲</span>
          <h3 class="customize-modal-title" id="customization-modal-title">Customize: ${escapeHtml(item.name)}</h3>
        </div>
        <button type="button" class="modal-close-btn" id="customize-modal-close-btn" aria-label="Close customization dialog">&times;</button>
      </div>

      <!-- Food Summary Card -->
      <div class="customize-food-summary">
        ${hasImage ? `<img src="${escapeHtml(item.imageUrl)}" alt="${escapeHtml(item.name)}" class="customize-food-thumb" onerror="this.style.display='none'" />` : ''}
        <div class="customize-food-details">
          <h4 class="customize-food-name">${escapeHtml(item.name)}</h4>
          <p class="customize-food-desc">${escapeHtml(item.description || 'Authentic Thai specialty.')}</p>
          <span class="customize-food-price-badge">Base Price: ${formatTHB(item.price)}</span>
        </div>
      </div>

      <!-- Scrollable Body -->
      <div class="customize-modal-body">
        <!-- Form-level Alert Banner -->
        <div class="customize-alert" id="customize-alert-banner" role="alert" ${item.isAvailable ? 'hidden' : ''}>
          <span class="customize-alert-icon">⚠️</span>
          <span class="customize-alert-text">${item.isAvailable ? 'Please complete all required options.' : 'This food item is currently sold out and cannot be ordered.'}</span>
        </div>

        <!-- Groups List -->
        ${groupsHtml}

        <!-- Quantity Controls -->
        <div class="customize-quantity-row">
          <div class="quantity-label-wrap">
            <span class="quantity-label">Quantity</span>
            <span class="quantity-hint">Order between ${MIN_QUANTITY} and ${MAX_QUANTITY} items</span>
          </div>
          <div class="quantity-stepper">
            <button type="button" class="quantity-btn" id="customize-qty-minus" aria-label="Decrease quantity" ${currentQuantity <= MIN_QUANTITY ? 'disabled' : ''}>&minus;</button>
            <input type="number" id="customize-qty-input" class="quantity-input" min="${MIN_QUANTITY}" max="${MAX_QUANTITY}" value="${currentQuantity}" aria-label="Quantity" />
            <button type="button" class="quantity-btn" id="customize-qty-plus" aria-label="Increase quantity" ${currentQuantity >= MAX_QUANTITY ? 'disabled' : ''}>&#43;</button>
          </div>
        </div>
      </div>

      <!-- Footer & Sticky Actions -->
      <div class="customize-modal-footer">
        <div class="customize-price-summary">
          <div class="price-summary-breakdown">
            <span class="unit-price-label">Unit Price</span>
            <span class="unit-price-value" id="customize-unit-price">${formatTHB(item.price)}</span>
          </div>
          <div class="subtotal-wrap">
            <div class="subtotal-label">Subtotal</div>
            <div class="subtotal-value" id="customize-subtotal-price">${formatTHB(item.price * currentQuantity)}</div>
          </div>
        </div>

        <div class="customize-actions-row">
          <button type="button" class="btn btn-outline btn-cancel" id="customize-cancel-btn">Cancel</button>
          <button type="button" class="btn btn-primary btn-add-cart" id="customize-add-cart-btn" ${!item.isAvailable ? 'disabled' : ''}>
            <span>🛒 Add to Cart &bull; ${formatTHB(item.price * currentQuantity)}</span>
          </button>
        </div>
      </div>
    `;

    bindModalEvents();
    item.customizationGroups.forEach((g) => syncGroupOptionStates(g.id));
    updatePriceDisplay();
  };

  /**
   * Attach interactive event listeners to modal elements
   */
  const bindModalEvents = () => {
    // Close button & Cancel button
    const closeBtn = content.querySelector('#customize-modal-close-btn');
    if (closeBtn) closeBtn.addEventListener('click', closeModal);

    const cancelBtn = content.querySelector('#customize-cancel-btn');
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

    // Option inputs
    content.querySelectorAll('.option-input').forEach((input) => {
      input.addEventListener('change', (e) => {
        if (!currentItem) return;
        const groupId = Number(e.target.dataset.groupId);
        const optionId = Number(e.target.dataset.optionId);
        const group = currentItem.customizationGroups.find((g) => g.id === groupId);
        if (!group) return;
        const option = group.options.find((o) => o.id === optionId);
        if (!option) return;

        handleOptionChange(group, option, e.target.checked, e.target);
      });
    });

    // Quantity controls
    const minusBtn = content.querySelector('#customize-qty-minus');
    if (minusBtn) {
      minusBtn.addEventListener('click', () => {
        setQuantity(currentQuantity - 1);
      });
    }

    const plusBtn = content.querySelector('#customize-qty-plus');
    if (plusBtn) {
      plusBtn.addEventListener('click', () => {
        setQuantity(currentQuantity + 1);
      });
    }

    const qtyInput = content.querySelector('#customize-qty-input');
    if (qtyInput) {
      qtyInput.addEventListener('input', (e) => {
        const val = parseInt(e.target.value, 10);
        if (!isNaN(val) && val >= MIN_QUANTITY && val <= MAX_QUANTITY) {
          currentQuantity = val;
          minusBtn.disabled = currentQuantity <= MIN_QUANTITY;
          plusBtn.disabled = currentQuantity >= MAX_QUANTITY;
          updatePriceDisplay();
        }
      });
      qtyInput.addEventListener('change', (e) => {
        setQuantity(e.target.value);
      });
      qtyInput.addEventListener('blur', (e) => {
        setQuantity(e.target.value);
      });
      qtyInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          setQuantity(e.target.value);
        }
      });
    }

    // Add to Cart button
    const addCartBtn = content.querySelector('#customize-add-cart-btn');
    if (addCartBtn) {
      addCartBtn.addEventListener('click', handleAddToCart);
    }
  };

  /**
   * Handle Add to Cart submission
   */
  const handleAddToCart = () => {
    const { valid } = validateCustomizations();
    if (!valid) return;

    const { basePrice, unitPrice, subtotal } = calculatePricing();
    const flatOptionIds = Array.from(selectedOptionIds).map(Number);

    const cartPayload = {
      food_item_id: Number(currentItem.id),
      name: currentItem.name,
      base_price: Number(basePrice),
      quantity: Number(currentQuantity),
      selected_customization_ids: flatOptionIds,
      unit_price: Number(unitPrice),
      subtotal: Number(subtotal)
    };

    // US-03 Integration Event Dispatch
    window.dispatchEvent(
      new CustomEvent('add-to-cart', {
        detail: cartPayload
      })
    );

    closeModal();
  };

  /**
   * Open the customization modal
   */
  const openModal = (foodItemDetail) => {
    const item = normalizeFoodItem(foodItemDetail);
    if (!item) {
      console.error('Easy Essen US-02: Invalid food item data provided to open-customize-modal.', foodItemDetail);
      return;
    }

    currentItem = item;
    currentQuantity = 1;
    selectedOptionIds = new Set();
    previousActiveElement = document.activeElement;

    // Render HTML inside #customization-content
    renderModalContent(currentItem);

    // Hide placeholder notice if present inside the modal container
    if (modalContainer) {
      const placeholderNotice = modalContainer.querySelector('.placeholder-notice');
      if (placeholderNotice) placeholderNotice.style.display = 'none';

      const placeholderHeader = modalContainer.querySelector('.placeholder-header');
      if (placeholderHeader) placeholderHeader.style.display = 'none';
    }

    content.style.display = 'flex';
    content.style.flexDirection = 'column';
    content.hidden = false;

    // Show modal overlay
    overlay.classList.add('is-active');
    overlay.classList.add('is-open');
    overlay.setAttribute('aria-hidden', 'false');
    overlay.style.display = 'flex';

    // Prevent body background scroll
    document.body.style.overflow = 'hidden';

    // Focus safe title or first option input for accessibility (avoid close button)
    setTimeout(() => {
      const focusTarget = content.querySelector('#customization-modal-title, .option-input');
      if (focusTarget && typeof focusTarget.focus === 'function') {
        if (!focusTarget.hasAttribute('tabindex') && focusTarget.tagName !== 'INPUT') {
          focusTarget.setAttribute('tabindex', '-1');
        }
        focusTarget.focus();
      }
    }, 50);
  };

  /**
   * Close the customization modal
   */
  const closeModal = () => {
    overlay.classList.remove('is-active');
    overlay.classList.remove('is-open');
    overlay.setAttribute('aria-hidden', 'true');
    overlay.style.display = 'none';

    // Restore body scroll
    document.body.style.overflow = '';

    // Clear state
    currentItem = null;
    currentQuantity = 1;
    selectedOptionIds.clear();

    // Restore previous focus safely
    if (previousActiveElement && typeof previousActiveElement.focus === 'function') {
      try {
        previousActiveElement.focus();
      } catch (_) {}
    }
  };

  /**
   * Global event listeners for modal dismissal (Escape key, Outside click)
   * Ensures mousedown must also occur on overlay backdrop to prevent accidental dismissals.
   */
  overlay.addEventListener('mousedown', (e) => {
    isBackdropMouseDown = (e.target === overlay);
  });

  overlay.addEventListener('click', (e) => {
    if (isBackdropMouseDown && e.target === overlay) {
      closeModal();
    }
    isBackdropMouseDown = false;
  });

  document.addEventListener('keydown', (e) => {
    if (!overlay.classList.contains('is-active') && overlay.style.display !== 'flex') {
      return;
    }

    // Escape key closes modal
    if (e.key === 'Escape') {
      e.preventDefault();
      closeModal();
      return;
    }

    // Focus trap inside modal
    if (e.key === 'Tab') {
      const focusables = modalContainer.querySelectorAll(
        'button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])'
      );
      if (focusables.length === 0) return;

      const firstEl = focusables[0];
      const lastEl = focusables[focusables.length - 1];

      if (e.shiftKey && document.activeElement === firstEl) {
        e.preventDefault();
        lastEl.focus();
      } else if (!e.shiftKey && document.activeElement === lastEl) {
        e.preventDefault();
        firstEl.focus();
      }
    }
  });

  /**
   * Helper to safely escape HTML strings
   */
  const escapeHtml = (str) => {
    if (typeof str !== 'string') return String(str || '');
    return str
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  };

  /**
   * Primary US-01 integration: listen for 'open-customize-modal'
   */
  const handleOpenEvent = (event) => {
    if (event && event.detail) {
      openModal(event.detail);
    }
  };

  window.addEventListener('open-customize-modal', handleOpenEvent);

  /**
   * Expose API under window.EasyEssen for programmatic control and testing
   */
  window.EasyEssen = window.EasyEssen || {};
  window.EasyEssen.customization = {
    open: openModal,
    close: closeModal,
    getState: () => ({
      item: currentItem,
      quantity: currentQuantity,
      selectedOptionIds: Array.from(selectedOptionIds),
      pricing: calculatePricing()
    }),
    validate: validateCustomizations,
    setQuantity,
    selectOption: (groupId, optionId, checked = true) => {
      if (!currentItem) return;
      const group = currentItem.customizationGroups.find(g => g.id === groupId);
      const option = group ? group.options.find(o => o.id === optionId) : null;
      if (group && option) {
        const inputEl = content.querySelector(`input[data-option-id="${optionId}"]`);
        if (inputEl) inputEl.checked = checked;
        handleOptionChange(group, option, checked, inputEl);
      }
    }
  };
})();
