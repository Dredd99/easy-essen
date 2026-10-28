<?php
/**
 * Easy Essen - US-03: Place Order Backend API Endpoint
 * Food Ordering Web Application (Agile Software Development)
 *
 * Endpoint: POST /api/place_order.php
 *
 * Requirements Met:
 * - Accepts POST requests with JSON payload only
 * - Rejects unsupported HTTP methods (405)
 * - Validates customer delivery details (Name, Phone, Address, Notes)
 * - Strict Thai phone number validation
 * - Anti-duplicate order submission protection
 * - Validates food item existence and availability (is_available = 1)
 * - Validates customization options existence, availability, and parent food item ownership
 * - Enforces customization group constraints: required groups, single vs multiple, min/max selection
 * - Recalculates all prices strictly on the server from the database (never trusts client prices)
 * - Uses PDO prepared statements to prevent SQL injection
 * - Uses atomic database transaction (BEGIN, COMMIT, ROLLBACK)
 * - Safe error handling: no database credentials or raw SQL queries leaked
 * - Inserts into `orders` and `order_items` tables matching schema.sql
 * - Formats Thai Baht (THB ฿) response
 */

require_once __DIR__ . '/../config/db.php';

// Set response headers
header('Content-Type: application/json; charset=UTF-8');

// 1. Verify HTTP Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Method Not Allowed. Only POST requests are accepted.'
    ], 405);
}

// 2. Parse JSON Request Body
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Empty request body. Please provide order data in JSON format.'
    ], 400);
}

$data = json_decode($rawInput, true);
if (!is_array($data)) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Invalid JSON payload received.'
    ], 400);
}

// 3. Extract and Validate Customer Fields
$customerName = isset($data['customer_name']) ? trim((string)$data['customer_name']) : '';
$customerPhone = isset($data['customer_phone']) ? trim((string)$data['customer_phone']) : '';
$customerAddress = isset($data['customer_address']) ? trim((string)$data['customer_address']) : '';
$orderNotes = isset($data['order_notes']) ? trim((string)$data['order_notes']) : null;
if ($orderNotes === '') {
    $orderNotes = null;
}

// Customer Name validation
if ($customerName === '') {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Customer name is required.'
    ], 400);
}
if (mb_strlen($customerName) > 100) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Customer name cannot exceed 100 characters.'
    ], 400);
}

// Customer Phone validation (Thai phone format)
if ($customerPhone === '') {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Phone number is required.'
    ], 400);
}
if (mb_strlen($customerPhone) > 25) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Phone number is too long (maximum 25 characters).'
    ], 400);
}

// Thai phone number pattern:
// Standard Thai mobile numbers: 06, 08, 09 followed by 8 digits (10 digits total), or +66 6/8/9 ...
// Standard Thai landlines: 02, 03, 04, 05, 07 followed by 7 digits (9 digits total), or +66 2/3/4/5/7 ...
$strippedPhone = preg_replace('/[\s\-\(\)\.]/', '', $customerPhone);
$thaiPhoneRegex = '/^(?:(?:\+66|0)[689]\d{8}|(?:\+66|0)[2-57]\d{7})$/';

if (!preg_match($thaiPhoneRegex, $strippedPhone)) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Invalid Thai phone number. Please enter a valid 9 or 10-digit Thai number (e.g., 081-234-5678).'
    ], 400);
}

// Customer Address validation
if ($customerAddress === '') {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Delivery address is required.'
    ], 400);
}
if (mb_strlen($customerAddress) > 1000) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Delivery address cannot exceed 1000 characters.'
    ], 400);
}

// Order Notes length check
if ($orderNotes !== null && mb_strlen($orderNotes) > 1000) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Order notes cannot exceed 1000 characters.'
    ], 400);
}

// 4. Validate Items Array
if (!isset($data['items']) || !is_array($data['items']) || empty($data['items'])) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Your shopping cart is empty. Please add items before checking out.'
    ], 400);
}

// Connect to Database
try {
    $pdo = getDbConnection();
} catch (Exception $e) {
    error_log('Database connection error in place_order.php: ' . $e->getMessage());
    sendJsonResponse([
        'success' => false,
        'error'   => 'Database connection failed. Please ensure the MySQL service is running.'
    ], 500);
}

// 5. Server-side Protection Against Duplicate Submissions
// Check if an identical submission occurred within the last 10 seconds for the same customer phone and address
$dupStmt = $pdo->prepare(
    "SELECT id, total_price, created_at FROM `orders`
     WHERE `customer_phone` = :phone
       AND `customer_name` = :name
       AND `created_at` >= (NOW() - INTERVAL 10 SECOND)
     ORDER BY `id` DESC LIMIT 1"
);
$dupStmt->execute([
    ':phone' => $customerPhone,
    ':name'  => $customerName,
]);
if ($dupStmt->fetch()) {
    sendJsonResponse([
        'success' => false,
        'error'   => 'Duplicate order detected. An identical order was placed just a few seconds ago. Please wait before submitting again.'
    ], 409);
}

// 6. Validate and Recalculate Each Line Item
$totalOrderPrice = 0.00;
$validatedOrderItems = [];

// Prepare reusable statements for efficiency
$foodStmt = $pdo->prepare(
    "SELECT id, category_id, name, price, is_available FROM `food_items` WHERE id = ?"
);
$groupsStmt = $pdo->prepare(
    "SELECT id, food_item_id, name, selection_type, is_required, min_selection, max_selection
     FROM `customization_groups`
     WHERE food_item_id = ?"
);

foreach ($data['items'] as $index => $item) {
    $itemIndex = $index + 1;

    // Validate Food ID
    $foodId = filter_var($item['food_item_id'] ?? null, FILTER_VALIDATE_INT);
    if ($foodId === false || $foodId <= 0) {
        sendJsonResponse([
            'success' => false,
            'error'   => "Item #{$itemIndex}: Invalid food item ID."
        ], 400);
    }

    // Validate Quantity
    $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
    if ($quantity === false || $quantity < 1 || $quantity > 99) {
        sendJsonResponse([
            'success' => false,
            'error'   => "Item #{$itemIndex}: Quantity must be an integer between 1 and 99."
        ], 400);
    }

    // Validate Food Existence and Availability in MySQL
    $foodStmt->execute([$foodId]);
    $food = $foodStmt->fetch();
    if (!$food) {
        sendJsonResponse([
            'success' => false,
            'error'   => "Item #{$itemIndex}: Food item (ID: {$foodId}) was not found in the menu."
        ], 404);
    }
    if ((int)$food['is_available'] !== 1) {
        sendJsonResponse([
            'success' => false,
            'error'   => "Item '{$food['name']}' is currently sold out or unavailable. Please remove it from your cart."
        ], 400);
    }

    // Validate Customization IDs
    $rawOptionIds = isset($item['selected_customization_ids']) && is_array($item['selected_customization_ids'])
        ? $item['selected_customization_ids']
        : [];

    $selectedOptionIds = [];
    foreach ($rawOptionIds as $rawOid) {
        $oid = filter_var($rawOid, FILTER_VALIDATE_INT);
        if ($oid === false || $oid <= 0) {
            sendJsonResponse([
                'success' => false,
                'error'   => "Item #{$itemIndex}: Invalid customization option ID format."
            ], 400);
        }
        $selectedOptionIds[] = (int)$oid;
    }

    // Fetch all customization groups belonging strictly to this food item
    $groupsStmt->execute([$foodId]);
    $groups = $groupsStmt->fetchAll();
    $groupsById = [];
    foreach ($groups as $g) {
        $groupsById[(int)$g['id']] = $g;
    }

    // If options are selected, validate them against the database
    $fetchedOptions = [];
    $customizationsPrice = 0.00;
    $customizationSnapshot = [];

    if (!empty($selectedOptionIds)) {
        // Query customization options and their parent groups
        $placeholders = implode(',', array_fill(0, count($selectedOptionIds), '?'));
        $optStmt = $pdo->prepare(
            "SELECT o.id, o.group_id, o.name, o.price, o.is_available, g.food_item_id, g.name AS group_name
             FROM `customization_options` o
             INNER JOIN `customization_groups` g ON o.group_id = g.id
             WHERE o.id IN ($placeholders)"
        );
        $optStmt->execute($selectedOptionIds);
        $fetchedOptions = $optStmt->fetchAll();

        // Check if all requested options were found
        $fetchedOptionIds = array_map(function($o) { return (int)$o['id']; }, $fetchedOptions);
        $uniqueRequestedIds = array_unique($selectedOptionIds);

        if (count($fetchedOptionIds) !== count($uniqueRequestedIds)) {
            sendJsonResponse([
                'success' => false,
                'error'   => "One or more selected customization options for '{$food['name']}' do not exist."
            ], 400);
        }

        // Verify each option's availability and ownership
        foreach ($fetchedOptions as $opt) {
            // Check availability
            if ((int)$opt['is_available'] !== 1) {
                sendJsonResponse([
                    'success' => false,
                    'error'   => "Customization option '{$opt['name']}' for '{$food['name']}' is currently out of stock."
                ], 400);
            }

            // Check food item ownership
            if ((int)$opt['food_item_id'] !== $foodId) {
                sendJsonResponse([
                    'success' => false,
                    'error'   => "Customization option '{$opt['name']}' does not belong to '{$food['name']}'."
                ], 400);
            }
        }
    }

    // Enforce Group Rules (Required selections, Single choice, Min/Max limits)
    $optionsByGroup = [];
    foreach ($groupsById as $gId => $group) {
        $optionsByGroup[$gId] = [];
    }
    foreach ($fetchedOptions as $opt) {
        $optionsByGroup[(int)$opt['group_id']][] = $opt;
    }

    foreach ($groupsById as $gId => $group) {
        $selectedInGroup = $optionsByGroup[$gId];
        $countInGroup = count($selectedInGroup);

        // Required selection check
        if ((int)$group['is_required'] === 1 && $countInGroup === 0) {
            sendJsonResponse([
                'success' => false,
                'error'   => "Please select a required option for '{$group['name']}' in '{$food['name']}'."
            ], 400);
        }

        // Min selection check
        if ((int)$group['min_selection'] > 0 && $countInGroup < (int)$group['min_selection']) {
            sendJsonResponse([
                'success' => false,
                'error'   => "Please select at least {$group['min_selection']} option(s) for '{$group['name']}' in '{$food['name']}'."
            ], 400);
        }

        // Single-choice check
        if ($group['selection_type'] === 'single' && $countInGroup > 1) {
            sendJsonResponse([
                'success' => false,
                'error'   => "Only 1 option can be selected for '{$group['name']}' in '{$food['name']}'."
            ], 400);
        }

        // Max selection check
        if (!empty($group['max_selection']) && $countInGroup > (int)$group['max_selection']) {
            sendJsonResponse([
                'success' => false,
                'error'   => "At most {$group['max_selection']} option(s) allowed for '{$group['name']}' in '{$food['name']}'."
            ], 400);
        }
    }

    // Calculate server-side verified prices (Never trust client prices)
    $unitBasePrice = (float)$food['price'];
    $itemCustomizationPrice = 0.00;

    foreach ($fetchedOptions as $opt) {
        $itemCustomizationPrice += (float)$opt['price'];
        $groupTitle = $opt['group_name'];
        if (!isset($customizationSnapshot[$groupTitle])) {
            $customizationSnapshot[$groupTitle] = [];
        }
        $customizationSnapshot[$groupTitle][] = $opt['name'];
    }

    // Format customization snapshot for order_items table
    $formattedSnapshot = [];
    foreach ($customizationSnapshot as $grp => $names) {
        $formattedSnapshot[$grp] = (count($names) === 1) ? $names[0] : $names;
    }
    $snapshotJson = !empty($formattedSnapshot)
        ? json_encode($formattedSnapshot, JSON_UNESCAPED_UNICODE)
        : null;

    $itemCustomizationPrice = round($itemCustomizationPrice, 2);
    $itemSubtotal = round(($unitBasePrice + $itemCustomizationPrice) * $quantity, 2);
    $totalOrderPrice += $itemSubtotal;

    $validatedOrderItems[] = [
        'food_item_id'            => $foodId,
        'quantity'                => $quantity,
        'unit_price'              => $unitBasePrice,
        'customizations_price'    => $itemCustomizationPrice,
        'subtotal'                => $itemSubtotal,
        'selected_customizations' => $snapshotJson,
        'name'                    => $food['name'],
    ];
}

$totalOrderPrice = round($totalOrderPrice, 2);

// 7. Atomic Database Transaction: Insert Order & Line Items
try {
    $pdo->beginTransaction();

    // Insert order record
    $orderInsertStmt = $pdo->prepare(
        "INSERT INTO `orders` (`customer_name`, `customer_phone`, `customer_address`, `order_notes`, `total_price`, `status`, `created_at`)
         VALUES (:customer_name, :customer_phone, :customer_address, :order_notes, :total_price, 'pending', NOW())"
    );
    $orderInsertStmt->execute([
        ':customer_name'    => $customerName,
        ':customer_phone'   => $customerPhone,
        ':customer_address' => $customerAddress,
        ':order_notes'      => $orderNotes,
        ':total_price'      => $totalOrderPrice,
    ]);

    $orderId = (int)$pdo->lastInsertId();

    // Insert order items
    $itemInsertStmt = $pdo->prepare(
        "INSERT INTO `order_items` (`order_id`, `food_item_id`, `quantity`, `unit_price`, `customizations_price`, `subtotal`, `selected_customizations`, `created_at`)
         VALUES (:order_id, :food_item_id, :quantity, :unit_price, :customizations_price, :subtotal, :selected_customizations, NOW())"
    );

    foreach ($validatedOrderItems as $vItem) {
        $itemInsertStmt->execute([
            ':order_id'                 => $orderId,
            ':food_item_id'             => $vItem['food_item_id'],
            ':quantity'                 => $vItem['quantity'],
            ':unit_price'               => $vItem['unit_price'],
            ':customizations_price'     => $vItem['customizations_price'],
            ':subtotal'                 => $vItem['subtotal'],
            ':selected_customizations'  => $vItem['selected_customizations'],
        ]);
    }

    // Commit transaction only if all inserts succeeded
    $pdo->commit();

    // Return successful response
    sendJsonResponse([
        'success'         => true,
        'order_id'        => $orderId,
        'customer_name'   => $customerName,
        'total_price'     => $totalOrderPrice,
        'formatted_total' => formatPrice($totalOrderPrice),
        'currency'        => APP_CURRENCY_CODE,
        'message'         => "Order #{$orderId} placed successfully!"
    ], 201);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Log the actual error internally without leaking credentials or SQL syntax to users
    error_log('Order transaction failed: ' . $e->getMessage());

    sendJsonResponse([
        'success' => false,
        'error'   => 'An error occurred while processing your order. Please try again.'
    ], 500);
}
