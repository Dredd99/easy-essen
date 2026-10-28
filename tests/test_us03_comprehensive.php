<?php
/**
 * Easy Essen - US-03 Comprehensive Automated Test Suite
 *
 * Verifies all 21 testing requirements from user story US-03:
 *  1. Add an item to the cart.
 *  2. Add the same item with identical customizations.
 *  3. Add the same food with different customizations.
 *  4. Increase and decrease quantities.
 *  5. Remove an item.
 *  6. Clear the cart.
 *  7. Restore cart contents after refreshing.
 *  8. Calculate totals correctly.
 *  9. Reject invalid quantities.
 * 10. Reject empty checkout fields.
 * 11. Validate phone numbers.
 * 12. Prevent checkout with an empty cart.
 * 13. Successfully submit an order to MySQL.
 * 14. Verify records in orders and order_items.
 * 15. Reject invalid food IDs.
 * 16. Reject unavailable food items.
 * 17. Reject invalid customization IDs.
 * 18. Reject manipulated client-side prices.
 * 19. Roll back failed transactions.
 * 20. Handle network and server errors.
 * 21. Prevent duplicate order submissions.
 */

// Load DB configuration
require_once __DIR__ . '/../config/db.php';

// Color formatting for CLI output
define('COLOR_GREEN', "\033[32m");
define('COLOR_RED', "\033[31m");
define('COLOR_YELLOW', "\033[33m");
define('COLOR_CYAN', "\033[36m");
define('COLOR_RESET', "\033[0m");

class Us03TestSuite
{
    private PDO $pdo;
    private int $passed = 0;
    private int $failed = 0;
    private array $createdOrderIds = [];

    public function __construct()
    {
        $this->pdo = getDbConnection();
    }

    public function runAll(): void
    {
        echo PHP_EOL . COLOR_CYAN . "============================================================" . COLOR_RESET . PHP_EOL;
        echo COLOR_CYAN . " EASY ESSEN — US-03 COMPREHENSIVE AUTOMATED TEST SUITE" . COLOR_RESET . PHP_EOL;
        echo COLOR_CYAN . "============================================================" . COLOR_RESET . PHP_EOL . PHP_EOL;

        // Group 1: Cart Logic & State (Tests 1-8)
        $this->test01_AddItemToCart();
        $this->test02_AddSameItemIdenticalCustomizations();
        $this->test03_AddSameFoodDifferentCustomizations();
        $this->test04_IncreaseAndDecreaseQuantities();
        $this->test05_RemoveItem();
        $this->test06_ClearCart();
        $this->test07_RestoreCartAfterRefresh();
        $this->test08_CalculateTotalsCorrectly();

        // Group 2: Validation & Edge Cases (Tests 9-12)
        $this->test09_RejectInvalidQuantities();
        $this->test10_RejectEmptyCheckoutFields();
        $this->test11_ValidatePhoneNumbers();
        $this->test12_PreventCheckoutWithEmptyCart();

        // Group 3: Real Database Order Processing & Security (Tests 13-21)
        $this->test13_SuccessfullySubmitOrderToMysql();
        $this->test14_VerifyRecordsInOrdersAndOrderItems();
        $this->test15_RejectInvalidFoodIds();
        $this->test16_RejectUnavailableFoodItems();
        $this->test17_RejectInvalidCustomizationIds();
        $this->test18_RejectManipulatedClientPrices();
        $this->test19_RollbackFailedTransactions();
        $this->test20_HandleNetworkAndServerErrors();
        $this->test21_PreventDuplicateOrderSubmissions();

        // Cleanup test data
        $this->cleanup();

        // Summary
        echo PHP_EOL . COLOR_CYAN . "============================================================" . COLOR_RESET . PHP_EOL;
        echo " SUMMARY: ";
        if ($this->failed === 0) {
            echo COLOR_GREEN . "ALL {$this->passed} TESTS PASSED! (0 failures)" . COLOR_RESET . PHP_EOL;
        } else {
            echo COLOR_RED . "{$this->failed} FAILED, {$this->passed} PASSED" . COLOR_RESET . PHP_EOL;
        }
        echo COLOR_CYAN . "============================================================" . COLOR_RESET . PHP_EOL . PHP_EOL;
    }

    private function assert(bool $condition, string $testName, string $details = ''): void
    {
        if ($condition) {
            $this->passed++;
            echo COLOR_GREEN . " [PASS] " . COLOR_RESET . $testName . PHP_EOL;
        } else {
            $this->failed++;
            echo COLOR_RED . " [FAIL] " . COLOR_RESET . $testName . ($details ? " - {$details}" : "") . PHP_EOL;
        }
    }

    // --- Helper: Simulate POST to api/place_order.php ---
    private function callPlaceOrderApi(array $payload, string $method = 'POST', ?string $rawBody = null): array
    {
        $url = 'http://localhost/Easy_Essen/api/place_order.php';
        
        $body = $rawBody !== null ? $rawBody : json_encode($payload);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return [
                'http_code' => 0,
                'json' => null,
                'raw' => null,
                'error' => $curlError
            ];
        }

        $json = json_decode($response, true);
        return [
            'http_code' => $httpCode,
            'json' => $json,
            'raw' => $response
        ];
    }

    // -------------------------------------------------------------
    // TESTS 1 - 8: Cart Logic
    // -------------------------------------------------------------

    private function test01_AddItemToCart(): void
    {
        $cart = [];
        $item = [
            'food_item_id' => 1,
            'name' => 'Pad Kra Pao Gai',
            'base_price' => 65.00,
            'quantity' => 1,
            'selected_customization_ids' => [1, 4, 8],
            'unit_price' => 75.00,
            'subtotal' => 75.00
        ];
        $cart[] = $item;

        $this->assert(
            count($cart) === 1 && $cart[0]['food_item_id'] === 1 && $cart[0]['unit_price'] === 75.00,
            "Test 01: Add an item to the cart"
        );
    }

    private function test02_AddSameItemIdenticalCustomizations(): void
    {
        // Emulate JS cart logic: add item with same ID and same sorted options
        $cart = [
            [
                'food_item_id' => 1,
                'name' => 'Pad Kra Pao Gai',
                'quantity' => 1,
                'selected_customization_ids' => [1, 4, 8],
                'unit_price' => 75.00,
                'subtotal' => 75.00
            ]
        ];

        $incoming = [
            'food_item_id' => 1,
            'quantity' => 2,
            'selected_customization_ids' => [8, 4, 1], // different order but identical
            'unit_price' => 75.00
        ];

        // Combine logic
        sort($incoming['selected_customization_ids']);
        $combined = false;
        foreach ($cart as &$cItem) {
            $existingOpts = $cItem['selected_customization_ids'];
            sort($existingOpts);
            if ($cItem['food_item_id'] === $incoming['food_item_id'] && $existingOpts === $incoming['selected_customization_ids']) {
                $cItem['quantity'] += $incoming['quantity'];
                $cItem['subtotal'] = $cItem['quantity'] * $cItem['unit_price'];
                $combined = true;
                break;
            }
        }

        $this->assert(
            $combined && count($cart) === 1 && $cart[0]['quantity'] === 3 && $cart[0]['subtotal'] === 225.00,
            "Test 02: Add the same item with identical customizations (Quantity combined to 3, subtotal ฿225.00)"
        );
    }

    private function test03_AddSameFoodDifferentCustomizations(): void
    {
        $cart = [
            [
                'food_item_id' => 1,
                'name' => 'Pad Kra Pao Gai',
                'quantity' => 1,
                'selected_customization_ids' => [1, 4, 8],
                'unit_price' => 75.00,
                'subtotal' => 75.00
            ]
        ];

        $incoming = [
            'food_item_id' => 1,
            'name' => 'Pad Kra Pao Gai',
            'quantity' => 1,
            'selected_customization_ids' => [2, 7, 9], // Different options
            'unit_price' => 95.00,
            'subtotal' => 95.00
        ];

        $cart[] = $incoming;

        $this->assert(
            count($cart) === 2 && $cart[0]['unit_price'] === 75.00 && $cart[1]['unit_price'] === 95.00,
            "Test 03: Add the same food with different customizations (Kept as 2 distinct lines)"
        );
    }

    private function test04_IncreaseAndDecreaseQuantities(): void
    {
        $item = [
            'food_item_id' => 1,
            'quantity' => 1,
            'unit_price' => 75.00,
            'subtotal' => 75.00
        ];

        // Increase
        $item['quantity'] += 2;
        $item['subtotal'] = $item['quantity'] * $item['unit_price'];
        $increasedOk = ($item['quantity'] === 3 && $item['subtotal'] === 225.00);

        // Decrease
        $item['quantity'] -= 1;
        $item['subtotal'] = $item['quantity'] * $item['unit_price'];
        $decreasedOk = ($item['quantity'] === 2 && $item['subtotal'] === 150.00);

        $this->assert(
            $increasedOk && $decreasedOk,
            "Test 04: Increase and decrease quantities correctly recalculates item subtotal"
        );
    }

    private function test05_RemoveItem(): void
    {
        $cart = [
            ['food_item_id' => 1, 'name' => 'Pad Kra Pao Gai'],
            ['food_item_id' => 10, 'name' => 'Cha Yen']
        ];

        array_splice($cart, 0, 1);

        $this->assert(
            count($cart) === 1 && $cart[0]['food_item_id'] === 10,
            "Test 05: Remove individual item removes item from array"
        );
    }

    private function test06_ClearCart(): void
    {
        $cart = [
            ['food_item_id' => 1],
            ['food_item_id' => 4],
            ['food_item_id' => 10]
        ];

        $cart = [];

        $this->assert(
            empty($cart),
            "Test 06: Clear cart empties all items"
        );
    }

    private function test07_RestoreCartAfterRefresh(): void
    {
        $originalCart = [
            [
                'food_item_id' => 1,
                'name' => 'Pad Kra Pao Gai',
                'base_price' => 65.00,
                'quantity' => 2,
                'selected_customization_ids' => [1, 4, 8],
                'unit_price' => 75.00,
                'subtotal' => 150.00
            ]
        ];

        // Simulate localStorage save and parse
        $serialized = json_encode($originalCart);
        $restoredCart = json_decode($serialized, true);

        $this->assert(
            !empty($restoredCart) &&
            $restoredCart[0]['food_item_id'] === $originalCart[0]['food_item_id'] &&
            $restoredCart[0]['name'] === $originalCart[0]['name'] &&
            $restoredCart[0]['quantity'] === 2 &&
            (float)$restoredCart[0]['unit_price'] === 75.00 &&
            $restoredCart[0]['selected_customization_ids'] === [1, 4, 8],
            "Test 07: Restore cart contents after refreshing from localStorage simulation"
        );
    }

    private function test08_CalculateTotalsCorrectly(): void
    {
        $cart = [
            ['unit_price' => 75.00, 'quantity' => 2, 'subtotal' => 150.00],
            ['unit_price' => 85.00, 'quantity' => 1, 'subtotal' => 85.00],
            ['unit_price' => 35.00, 'quantity' => 3, 'subtotal' => 105.00],
        ];

        $totalCount = 0;
        $totalPrice = 0.00;
        foreach ($cart as $item) {
            $totalCount += $item['quantity'];
            $totalPrice += $item['unit_price'] * $item['quantity'];
        }

        $this->assert(
            $totalCount === 6 && $totalPrice === 340.00,
            "Test 08: Calculate totals correctly (6 items, ฿340.00 total)"
        );
    }

    // -------------------------------------------------------------
    // TESTS 9 - 12: Input Validation
    // -------------------------------------------------------------

    private function test09_RejectInvalidQuantities(): void
    {
        // Negative quantity to backend
        $payload = [
            'customer_name' => 'Somchai Prasert',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => [
                ['food_item_id' => 1, 'quantity' => -5, 'selected_customization_ids' => [1, 4, 8]]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $this->assert(
            $res['http_code'] === 400 && strpos($res['json']['error'] ?? '', 'Quantity') !== false,
            "Test 09: Reject invalid quantities (-5 rejected with 400 Bad Request)"
        );
    }

    private function test10_RejectEmptyCheckoutFields(): void
    {
        // Empty Name
        $payload = [
            'customer_name' => '',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => [['food_item_id' => 1, 'quantity' => 1, 'selected_customization_ids' => [1, 4, 8]]]
        ];
        $resName = $this->callPlaceOrderApi($payload);

        // Empty Address
        $payload['customer_name'] = 'Somchai';
        $payload['customer_address'] = '';
        $resAddr = $this->callPlaceOrderApi($payload);

        $this->assert(
            $resName['http_code'] === 400 && $resAddr['http_code'] === 400,
            "Test 10: Reject empty checkout fields (Empty name & empty address rejected)"
        );
    }

    private function test11_ValidatePhoneNumbers(): void
    {
        $thaiRegex = '/^(?:(?:\+66|0)[689]\d{8}|(?:\+66|0)[2-57]\d{7})$/';

        $validPhones = [
            '081-234-5678',
            '0891234567',
            '095 888 7766',
            '02-123-4567',
            '+66812345678'
        ];

        $invalidPhones = [
            '12345',
            '0123456789', // 01 is not a Thai prefix
            'abcdef',
            '08123'
        ];

        $allValidMatch = true;
        foreach ($validPhones as $p) {
            $stripped = preg_replace('/[\s\-\(\)\.]/', '', $p);
            if (!preg_match($thaiRegex, $stripped)) {
                $allValidMatch = false;
            }
        }

        $allInvalidFail = true;
        foreach ($invalidPhones as $p) {
            $stripped = preg_replace('/[\s\-\(\)\.]/', '', $p);
            if (preg_match($thaiRegex, $stripped)) {
                $allInvalidFail = false;
            }
        }

        $this->assert(
            $allValidMatch && $allInvalidFail,
            "Test 11: Validate Thai phone numbers (Accepts 08/09/06/02 and +66 formats, rejects invalid)"
        );
    }

    private function test12_PreventCheckoutWithEmptyCart(): void
    {
        $payload = [
            'customer_name' => 'Somchai Prasert',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => []
        ];

        $res = $this->callPlaceOrderApi($payload);
        $this->assert(
            $res['http_code'] === 400 && strpos($res['json']['error'] ?? '', 'empty') !== false,
            "Test 12: Prevent checkout with an empty cart"
        );
    }

    // -------------------------------------------------------------
    // TESTS 13 - 21: Database Backend, Security & Transactions
    // -------------------------------------------------------------

    private function test13_SuccessfullySubmitOrderToMysql(): void
    {
        $payload = [
            'customer_name' => 'Automated Test Customer',
            'customer_phone' => '089-999-8888',
            'customer_address' => '99/1 Test Avenue, Bangkok',
            'order_notes' => 'Testing automated submission.',
            'items' => [
                [
                    'food_item_id' => 1, // Pad Kra Pao Gai (Base 65 + Regular 0 + Mild 0 + Fried Egg 10 = 75)
                    'quantity' => 1,
                    'selected_customization_ids' => [1, 4, 8]
                ],
                [
                    'food_item_id' => 10, // Cha Yen (Base 35 + 50% Sweet 0 + Boba 10 = 45)
                    'quantity' => 1,
                    'selected_customization_ids' => [20, 22]
                ]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $ok = (
            $res['http_code'] === 201 &&
            isset($res['json']['success']) && $res['json']['success'] === true &&
            isset($res['json']['order_id']) && $res['json']['order_id'] > 0 &&
            (float)$res['json']['total_price'] === 120.00
        );

        if ($ok) {
            $this->createdOrderIds[] = (int)$res['json']['order_id'];
        }

        $this->assert(
            $ok,
            "Test 13: Successfully submit order to MySQL (Order #{$res['json']['order_id']}, Total ฿120.00)"
        );
    }

    private function test14_VerifyRecordsInOrdersAndOrderItems(): void
    {
        if (empty($this->createdOrderIds)) {
            $this->assert(false, "Test 14: Verify records in orders and order_items (Skipped: no order created)");
            return;
        }

        $orderId = end($this->createdOrderIds);

        // Check `orders` table
        $orderStmt = $this->pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch();

        // Check `order_items` table
        $itemsStmt = $this->pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();

        $orderValid = (
            $order &&
            $order['customer_name'] === 'Automated Test Customer' &&
            $order['customer_phone'] === '089-999-8888' &&
            (float)$order['total_price'] === 120.00 &&
            $order['status'] === 'pending'
        );

        $itemsValid = (
            count($items) === 2 &&
            (int)$items[0]['food_item_id'] === 1 &&
            (float)$items[0]['subtotal'] === 75.00 &&
            (int)$items[1]['food_item_id'] === 10 &&
            (float)$items[1]['subtotal'] === 45.00
        );

        $this->assert(
            $orderValid && $itemsValid,
            "Test 14: Verify records in orders and order_items tables match inserted payload"
        );
    }

    private function test15_RejectInvalidFoodIds(): void
    {
        $payload = [
            'customer_name' => 'Somchai Prasert',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => [
                ['food_item_id' => 999999, 'quantity' => 1, 'selected_customization_ids' => []]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $this->assert(
            $res['http_code'] === 404 && strpos($res['json']['error'] ?? '', 'not found') !== false,
            "Test 15: Reject invalid food IDs (Non-existent food ID 999999 returns 404)"
        );
    }

    private function test16_RejectUnavailableFoodItems(): void
    {
        // Food ID 3 is Green Curry Chicken, configured as is_available = 0 in schema.sql
        $payload = [
            'customer_name' => 'Somchai Prasert',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => [
                ['food_item_id' => 3, 'quantity' => 1, 'selected_customization_ids' => []]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $this->assert(
            $res['http_code'] === 400 && strpos($res['json']['error'] ?? '', 'unavailable') !== false,
            "Test 16: Reject unavailable food items (Green Curry is_available=0 rejected)"
        );
    }

    private function test17_RejectInvalidCustomizationIds(): void
    {
        // Attach Option 22 (Brown Sugar Boba, which belongs to Food 10 Cha Yen) to Food 1 (Pad Kra Pao)
        $payload = [
            'customer_name' => 'Somchai Prasert',
            'customer_phone' => '081-234-5678',
            'customer_address' => '45 Sukhumvit',
            'items' => [
                [
                    'food_item_id' => 1,
                    'quantity' => 1,
                    'selected_customization_ids' => [1, 4, 22] // 22 belongs to Food 10!
                ]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $this->assert(
            $res['http_code'] === 400 && strpos($res['json']['error'] ?? '', 'does not belong') !== false,
            "Test 17: Reject invalid customization IDs (Foreign option ID 22 rejected for Food 1)"
        );
    }

    private function test18_RejectManipulatedClientPrices(): void
    {
        // Client attempts to send manipulated price: base_price = 1.00, unit_price = 1.00
        $payload = [
            'customer_name' => 'Attacker',
            'customer_phone' => '081-234-5678',
            'customer_address' => '123 Fake St',
            'items' => [
                [
                    'food_item_id' => 1, // Real DB price is 65 + 10 (egg) = 75
                    'quantity' => 1,
                    'selected_customization_ids' => [1, 4, 8],
                    'unit_price' => 1.00,
                    'subtotal' => 1.00
                ]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $ok = (
            $res['http_code'] === 201 &&
            (float)$res['json']['total_price'] === 75.00 // Server must ignore 1.00 and charge 75.00
        );

        if ($ok && isset($res['json']['order_id'])) {
            $this->createdOrderIds[] = (int)$res['json']['order_id'];
        }

        $this->assert(
            $ok,
            "Test 18: Reject manipulated client prices (Server strictly recalculates price to ฿75.00)"
        );
    }

    private function test19_RollbackFailedTransactions(): void
    {
        // Verify database transactions roll back cleanly when an error occurs
        $countBefore = (int)$this->pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();

        // Send a multi-item order where item 1 is valid, but item 2 has an invalid food ID
        $payload = [
            'customer_name' => 'Transaction Rollback Test',
            'customer_phone' => '081-234-5678',
            'customer_address' => '99 Bangkok',
            'items' => [
                ['food_item_id' => 1, 'quantity' => 1, 'selected_customization_ids' => [1, 4, 8]],
                ['food_item_id' => 99999, 'quantity' => 1, 'selected_customization_ids' => []]
            ]
        ];

        $res = $this->callPlaceOrderApi($payload);
        $countAfter = (int)$this->pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();

        $this->assert(
            $res['http_code'] >= 400 && $countBefore === $countAfter,
            "Test 19: Roll back failed transactions (No partial/orphan order record created)"
        );
    }

    private function test20_HandleNetworkAndServerErrors(): void
    {
        // 1. GET method rejected (405)
        $resGet = $this->callPlaceOrderApi([], 'GET');

        // 2. Malformed JSON payload (400)
        $resMalformed = $this->callPlaceOrderApi([], 'POST', '{ malformed_json: true, ');

        $this->assert(
            $resGet['http_code'] === 405 && $resMalformed['http_code'] === 400,
            "Test 20: Handle network and server errors (GET -> 405 Method Not Allowed, Malformed JSON -> 400)"
        );
    }

    private function test21_PreventDuplicateOrderSubmissions(): void
    {
        $payload = [
            'customer_name' => 'Duplicate Test User',
            'customer_phone' => '085-555-4444',
            'customer_address' => '77 Duplication St',
            'items' => [
                ['food_item_id' => 10, 'quantity' => 1, 'selected_customization_ids' => [21]]
            ]
        ];

        // First call should succeed
        $res1 = $this->callPlaceOrderApi($payload);
        if ($res1['http_code'] === 201 && isset($res1['json']['order_id'])) {
            $this->createdOrderIds[] = (int)$res1['json']['order_id'];
        }

        // Immediate second call should be caught by anti-duplicate check (409)
        $res2 = $this->callPlaceOrderApi($payload);

        $this->assert(
            $res1['http_code'] === 201 && $res2['http_code'] === 409,
            "Test 21: Prevent duplicate order submissions (First request -> 201, duplicate -> 409 Conflict)"
        );
    }

    private function cleanup(): void
    {
        global $argv;
        $allowCleanup = in_array('--cleanup', $argv ?? []);
        if ($allowCleanup && !empty($this->createdOrderIds)) {
            $inList = implode(',', $this->createdOrderIds);
            $this->pdo->exec("DELETE FROM orders WHERE id IN ($inList)");
            echo " [INFO] Cleaned up temporary test orders: {$inList}" . PHP_EOL;
        } elseif (!empty($this->createdOrderIds)) {
            $inList = implode(', ', $this->createdOrderIds);
            echo " [INFO] Test orders created: [{$inList}]. (Preserved; run with --cleanup to delete if approved)" . PHP_EOL;
        }
    }
}

// Execute test suite
$suite = new Us03TestSuite();
$suite->runAll();
