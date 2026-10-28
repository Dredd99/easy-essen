<?php
/**
 * Returns menu categories, food items, and their customization data.
 */

require_once __DIR__ . '/../config/db.php';

try {
    $pdo = getDbConnection();

    $categories = $pdo->query(
        'SELECT id, name, description, display_order, created_at
         FROM categories
         ORDER BY display_order, name'
    )->fetchAll();

    $foodItems = $pdo->query(
        'SELECT id, category_id, name, description, price, image_url,
                is_available, created_at, updated_at
         FROM food_items
         ORDER BY category_id, name'
    )->fetchAll();

    $groups = $pdo->query(
        'SELECT id, food_item_id, name, selection_type, is_required,
                min_selection, max_selection, created_at
         FROM customization_groups
         ORDER BY food_item_id, id'
    )->fetchAll();

    $options = $pdo->query(
        'SELECT id, group_id, name, price, is_available, created_at
         FROM customization_options
         ORDER BY group_id, id'
    )->fetchAll();

    $optionsByGroup = [];
    foreach ($options as $option) {
        $groupId = (int) $option['group_id'];
        $option['id'] = (int) $option['id'];
        $option['group_id'] = $groupId;
        $option['price'] = (string) $option['price'];
        $option['is_available'] = (bool) $option['is_available'];
        $optionsByGroup[$groupId][] = $option;
    }

    $groupsByFoodItem = [];
    foreach ($groups as $group) {
        $groupId = (int) $group['id'];
        $foodItemId = (int) $group['food_item_id'];
        $group['id'] = $groupId;
        $group['food_item_id'] = $foodItemId;
        $group['is_required'] = (bool) $group['is_required'];
        $group['min_selection'] = (int) $group['min_selection'];
        $group['max_selection'] = $group['max_selection'] === null
            ? null
            : (int) $group['max_selection'];
        $group['options'] = $optionsByGroup[$groupId] ?? [];
        $groupsByFoodItem[$foodItemId][] = $group;
    }

    foreach ($foodItems as &$foodItem) {
        $foodItemId = (int) $foodItem['id'];
        $foodItem['id'] = $foodItemId;
        $foodItem['category_id'] = (int) $foodItem['category_id'];
        $foodItem['price'] = (string) $foodItem['price'];
        $foodItem['is_available'] = (bool) $foodItem['is_available'];
        $foodItem['customization_groups'] = $groupsByFoodItem[$foodItemId] ?? [];
    }
    unset($foodItem);

    foreach ($categories as &$category) {
        $category['id'] = (int) $category['id'];
        $category['display_order'] = (int) $category['display_order'];
    }
    unset($category);

    sendJsonResponse([
        'success' => true,
        'categories' => $categories,
        'items' => $foodItems,
    ]);
} catch (PDOException $e) {
    error_log('Menu API Database Error: ' . $e->getMessage());
    sendJsonResponse([
        'success' => false,
        'error' => 'The menu could not be loaded. Please try again later.',
    ], 500);
}
