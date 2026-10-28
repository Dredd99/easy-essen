/**
 * Easy Essen - Shared JavaScript Foundation
 * Consistent directory: assets/js/
 *
 * Feature scripts will be integrated as members complete their user stories:
 *   - assets/js/menu.js (US-01: Member 1)
 *   - assets/js/customize.js (US-02: Member 2)
 *   - assets/js/cart.js (US-03: Member 3 / Integration)
 */

const EasyEssen = {
  currency: {
    code: 'THB',
    symbol: '฿',
    format(amount) {
      const num = Number(amount) || 0;
      return `${this.symbol}${num.toFixed(2)}`;
    }
  }
};

window.EasyEssen = EasyEssen;
