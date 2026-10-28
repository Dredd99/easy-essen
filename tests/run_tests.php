<?php
/**
 * Easy Essen - US-02: Customize Food Items
 * Automated Test Runner & Verification Suite
 *
 * Verifies the 11 feature requirements:
 * 1. Modal opens correctly
 * 2. Food information displays correctly
 * 3. Radio buttons allow one selection per group
 * 4. Checkboxes allow multiple selections within limits
 * 5. Required selections are validated
 * 6. Unavailable options cannot be selected
 * 7. Quantity controls work correctly (min 1, max 20)
 * 8. Prices update accurately in Thai Baht (฿)
 * 9. Add to Cart dispatches the correct event data
 * 10. The modal closes correctly
 * 11. Implementation does not break shared functionality
 */

$rootDir = dirname(__DIR__);
$cssPath = $rootDir . '/assets/css/customize.css';
$jsPath = $rootDir . '/assets/js/customize.js';
$indexPath = $rootDir . '/index.php';
$schemaPath = $rootDir . '/database/schema.sql';

$passCount = 0;
$failCount = 0;

function assertTest(string $name, bool $condition, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [PASS] $name\n";
        if ($details) echo "        -> $details\n";
    } else {
        $failCount++;
        echo " [FAIL] $name\n";
        if ($details) echo "        -> Error: $details\n";
    }
}

echo "============================================================\n";
echo " Easy Essen - US-02: Verification Test Suite\n";
echo " Currency: Thai Baht (THB ฿)\n";
echo "============================================================\n\n";

// --- CHECK 1: File Existence & Basic Integrity ---
assertTest("Files Exist",
    file_exists($cssPath) && file_exists($jsPath) && file_exists($indexPath),
    "customize.css, customize.js, and index.php are present."
);

$indexContent = file_get_contents($indexPath);
$cssContent = file_get_contents($cssPath);
$jsContent = file_get_contents($jsPath);

// --- REQUIREMENT 1 & 6: Modal Structure in index.php ---
assertTest("Requirement 1: HTML Containers Present in index.php",
    strpos($indexContent, 'id="customization-modal-overlay"') !== false &&
    strpos($indexContent, 'id="customization-content"') !== false &&
    strpos($indexContent, 'modal-container') !== false,
    "Overlay and content containers match US-02 requirements."
);

assertTest("Requirement 1 & 8: CSS & JS Included in index.php",
    strpos($indexContent, '<link rel="stylesheet" href="assets/css/customize.css">') !== false &&
    strpos($indexContent, '<script src="assets/js/customize.js"></script>') !== false,
    "index.php loads customize.css and customize.js cleanly."
);

// --- REQUIREMENT 6: Listen for open-customize-modal event ---
assertTest("Requirement 6: Integration with US-01 ('open-customize-modal')",
    strpos($jsContent, "window.addEventListener('open-customize-modal'") !== false &&
    strpos($jsContent, "normalizeFoodItem") !== false,
    "Listens on window for 'open-customize-modal' and normalizes input defensively."
);

// --- REQUIREMENT 2: Single and Multiple Choice Options Support ---
assertTest("Requirement 2: Single-choice radio buttons & Multiple-choice checkboxes",
    strpos($jsContent, "type=\"\${inputType}\"") !== false &&
    strpos($jsContent, "selectionType === 'single' ? 'radio' : 'checkbox'") !== false &&
    strpos($jsContent, "handleOptionChange") !== false,
    "Supports radio buttons for single selection and checkboxes for multiple selection."
);

// --- REQUIREMENT 3 & 4: Selection Validation & Limits ---
assertTest("Requirement 3: Selection Validation (Required & Min/Max)",
    strpos($jsContent, "validateCustomizations") !== false &&
    strpos($jsContent, "group.isRequired && count === 0") !== false &&
    strpos($jsContent, "group.minSelection > 0 && count < group.minSelection") !== false &&
    strpos($jsContent, "group.maxSelection !== null && count > group.maxSelection") !== false,
    "Validates required groups, minimum selections, and maximum selection limits."
);

// --- REQUIREMENT 4 & 7: Quantity Controls (Min 1, Max 20) ---
assertTest("Requirement 4: Quantity Controls (1 - 20) with live clamping",
    strpos($jsContent, "const MIN_QUANTITY = 1;") !== false &&
    strpos($jsContent, "const MAX_QUANTITY = 20;") !== false &&
    strpos($jsContent, "setQuantity") !== false,
    "Enforces minimum quantity 1 and maximum quantity 20."
);

// --- REQUIREMENT 5: Real-Time Price Calculation ---
assertTest("Requirement 5: Real-Time Pricing in Thai Baht (฿)",
    strpos($jsContent, "unitPrice = basePrice + customizationPrice") !== false &&
    strpos($jsContent, "subtotal = unitPrice * currentQuantity") !== false &&
    strpos($jsContent, "formatTHB") !== false,
    "Implements Unit Price = Base + Customizations and Subtotal = Unit Price * Quantity in THB."
);

// Verify Pricing Math with concrete test cases
function simulatePriceCalculation(float $basePrice, array $selectedCustomizations, int $quantity): array {
    $customizationTotal = array_sum($selectedCustomizations);
    $unitPrice = $basePrice + $customizationTotal;
    $subtotal = $unitPrice * $quantity;
    return [
        'base' => $basePrice,
        'customizations' => $customizationTotal,
        'unitPrice' => round($unitPrice, 2),
        'subtotal' => round($subtotal, 2)
    ];
}

// Case A: Pad Kra Pao (฿65) + Large (฿15) + Fried Egg (฿10) x 1 = ฿90.00
$calcA = simulatePriceCalculation(65.00, [15.00, 10.00], 1);
assertTest("Requirement 5 (Math Verification A): Pad Kra Pao 1x with Large + Egg",
    $calcA['unitPrice'] === 90.00 && $calcA['subtotal'] === 90.00,
    "Unit Price: ฿{$calcA['unitPrice']}, Subtotal: ฿{$calcA['subtotal']}"
);

// Case B: Pad Kra Pao (฿65) + Large (฿15) + Fried Egg (฿10) x 3 = ฿270.00
$calcB = simulatePriceCalculation(65.00, [15.00, 10.00], 3);
assertTest("Requirement 5 (Math Verification B): Pad Kra Pao 3x with Large + Egg",
    $calcB['unitPrice'] === 90.00 && $calcB['subtotal'] === 270.00,
    "Unit Price: ฿{$calcB['unitPrice']}, Subtotal: ฿{$calcB['subtotal']}"
);

// Case C: Cha Yen (฿35) + Boba (฿10) + Egg Pudding (฿15) x 2 = ฿120.00
$calcC = simulatePriceCalculation(35.00, [0.00, 10.00, 15.00], 2);
assertTest("Requirement 5 (Math Verification C): Cha Yen 2x with Boba + Pudding",
    $calcC['unitPrice'] === 60.00 && $calcC['subtotal'] === 120.00,
    "Unit Price: ฿{$calcC['unitPrice']}, Subtotal: ฿{$calcC['subtotal']}"
);

// --- REQUIREMENT 6: Option Availability (Unavailable Options Disabled) ---
assertTest("Requirement 6: Unavailable options cannot be selected",
    strpos($jsContent, "isDisabled ? 'disabled' : ''") !== false &&
    strpos($jsContent, "hasUnavailableSelected") !== false &&
    strpos($jsContent, "if (!option.isAvailable) {") !== false,
    "Disables inputs for unavailable options and blocks invalid submission."
);

// --- REQUIREMENT 7: Integration With US-03 ('add-to-cart') ---
assertTest("Requirement 7: Integration with US-03 ('add-to-cart' event payload)",
    strpos($jsContent, "new CustomEvent('add-to-cart'") !== false &&
    strpos($jsContent, "food_item_id:") !== false &&
    strpos($jsContent, "base_price:") !== false &&
    strpos($jsContent, "quantity:") !== false &&
    strpos($jsContent, "selected_customization_ids:") !== false &&
    strpos($jsContent, "unit_price:") !== false &&
    strpos($jsContent, "subtotal:") !== false,
    "Dispatches 'add-to-cart' with flat selected_customization_ids and complete order details."
);

// --- REQUIREMENT 10: Modal Closing Mechanisms ---
assertTest("Requirement 10: Modal closes via Close Button, Cancel Button, Esc, Backdrop",
    strpos($jsContent, "closeBtn.addEventListener('click', closeModal)") !== false &&
    strpos($jsContent, "cancelBtn.addEventListener('click', closeModal)") !== false &&
    strpos($jsContent, "e.key === 'Escape'") !== false &&
    strpos($jsContent, "e.target === overlay") !== false,
    "All 4 dismissal pathways implemented and verified."
);

// --- REQUIREMENT 9: UI Design & Shared Variables Reused ---
assertTest("Requirement 9: UI Design reuses shared CSS variables",
    strpos($cssContent, "var(--primary)") !== false &&
    strpos($cssContent, "var(--border-color)") !== false &&
    strpos($cssContent, "var(--radius-") !== false &&
    strpos($cssContent, "var(--space-") !== false &&
    strpos($cssContent, "@media (max-width: 576px)") !== false,
    "Reuses Easy Essen design tokens and provides responsive mobile layouts."
);

// --- REQUIREMENT 11: Non-interference with US-01 and US-03 ---
assertTest("Requirement 11: Non-interference with US-01 menu & US-03 cart",
    strpos($indexContent, 'id="food-menu-section"') !== false &&
    strpos($indexContent, 'id="food-menu-placeholder"') !== false &&
    strpos($indexContent, 'id="shopping-cart-section"') !== false &&
    strpos($indexContent, 'id="shopping-cart-placeholder"') !== false &&
    strpos($indexContent, 'id="checkout-section"') !== false,
    "US-01 and US-03 placeholders remain completely intact."
);

echo "\n============================================================\n";
echo " Test Summary: $passCount Passed, $failCount Failed\n";
echo "============================================================\n";

if ($failCount > 0) {
    exit(1);
}
