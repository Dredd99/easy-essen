-- ============================================================
-- Easy Essen - Database Schema
-- Food Ordering Web Application (Agile Software Development)
-- Currency: Thai Baht (THB ฿)
-- Compatibility: MySQL 5.7+ / MySQL 8.0+ / MariaDB / phpMyAdmin
-- ============================================================

-- Safely disable foreign key checks during schema import
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";

-- 1. Create Database if not exists
CREATE DATABASE IF NOT EXISTS `easy_essen`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `easy_essen`;

-- ------------------------------------------------------------
-- Drop existing tables in reverse dependency order
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `customization_options`;
DROP TABLE IF EXISTS `customization_groups`;
DROP TABLE IF EXISTS `food_items`;
DROP TABLE IF EXISTS `categories`;

-- ============================================================
-- TABLE 1: categories
-- Stores food categories for browsing (US-01)
-- ============================================================
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'Category name (e.g. Rice Dishes, Noodles, Beverages)',
    `description` TEXT DEFAULT NULL COMMENT 'Optional category description',
    `display_order` INT NOT NULL DEFAULT 0 COMMENT 'Display sorting order',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 2: food_items
-- Stores food menu items with Thai Baht base prices (US-01)
-- Supports backend validation:
--   - Food availability: validated via `is_available`
--   - Price validation: validated via `price` (base THB)
-- ============================================================
CREATE TABLE IF NOT EXISTS `food_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT NOT NULL COMMENT 'FK to categories table',
    `name` VARCHAR(150) NOT NULL COMMENT 'Food item name',
    `description` TEXT DEFAULT NULL COMMENT 'Food item details/ingredients',
    `price` DECIMAL(10, 2) NOT NULL COMMENT 'Base price in Thai Baht (THB)',
    `image_url` VARCHAR(255) DEFAULT NULL COMMENT 'Image filename or URL path',
    `is_available` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Available, 0 = Sold out / Unavailable',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_food_items_category` (`category_id`),
    INDEX `idx_food_items_available` (`is_available`),
    CONSTRAINT `fk_food_items_category`
        FOREIGN KEY (`category_id`)
        REFERENCES `categories` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 3: customization_groups
-- Groups of customizations for food items (US-02)
-- Supports backend validation:
--   - Customization ownership: `food_item_id` enforces that groups belong strictly to their parent item
--   - Single-choice restrictions: `selection_type = 'single'` restricts user to choosing at most 1 option
--   - Required selection check: `is_required = 1` enforces mandatory selections
-- ============================================================
CREATE TABLE IF NOT EXISTS `customization_groups` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `food_item_id` INT NOT NULL COMMENT 'FK to food_items; enforces customization ownership',
    `name` VARCHAR(100) NOT NULL COMMENT 'Group title (e.g. Portion Size, Spice Level, Add-ons)',
    `selection_type` ENUM('single', 'multiple') NOT NULL DEFAULT 'single' COMMENT 'Enforces single-choice vs multiple-choice restrictions',
    `is_required` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Must select at least one, 0 = Optional',
    `min_selection` INT NOT NULL DEFAULT 0 COMMENT 'Minimum number of selections required',
    `max_selection` INT DEFAULT NULL COMMENT 'Maximum allowed selections (1 for single-choice)',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customization_groups_food` (`food_item_id`),
    CONSTRAINT `fk_customization_groups_food_item`
        FOREIGN KEY (`food_item_id`)
        REFERENCES `food_items` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 4: customization_options
-- Individual choices within a customization group (US-02)
-- Supports backend validation:
--   - Option availability: `is_available`
--   - Price validation: `price` is added in THB to base price
-- ============================================================
CREATE TABLE IF NOT EXISTS `customization_options` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `group_id` INT NOT NULL COMMENT 'FK to customization_groups',
    `name` VARCHAR(100) NOT NULL COMMENT 'Option name (e.g. Regular, Large, Fried Egg, Extra Spicy)',
    `price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 COMMENT 'Additional price in Thai Baht (THB)',
    `is_available` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Available, 0 = Out of stock',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customization_options_group` (`group_id`),
    CONSTRAINT `fk_customization_options_group`
        FOREIGN KEY (`group_id`)
        REFERENCES `customization_groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 5: orders
-- Stores placed orders and customer delivery info (US-03)
-- Supports backend validation:
--   - Total price integrity: validated against sum of order items in THB
--   - Order status workflow: tracks order lifecycle
-- ============================================================
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_name` VARCHAR(100) NOT NULL COMMENT 'Customer full name',
    `customer_phone` VARCHAR(25) NOT NULL COMMENT 'Contact phone number',
    `customer_address` TEXT NOT NULL COMMENT 'Delivery address',
    `order_notes` TEXT DEFAULT NULL COMMENT 'Special delivery or preparation notes',
    `total_price` DECIMAL(10, 2) NOT NULL COMMENT 'Total order price in Thai Baht (THB)',
    `status` ENUM('pending', 'confirmed', 'preparing', 'ready', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_orders_status` (`status`),
    INDEX `idx_orders_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 6: order_items
-- Individual line items within an order (US-03)
-- Supports backend validation:
--   - Quantity validation: `quantity` must be >= 1
--   - Price integrity: `subtotal` = (`unit_price` + `customizations_price`) * `quantity`
--   - Customization snapshot: captures selected choices at time of order
-- ============================================================
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL COMMENT 'FK to orders',
    `food_item_id` INT NOT NULL COMMENT 'FK to food_items',
    `quantity` INT NOT NULL DEFAULT 1 COMMENT 'Item quantity ordered',
    `unit_price` DECIMAL(10, 2) NOT NULL COMMENT 'Base item price in THB at purchase time',
    `customizations_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of additional customization prices in THB',
    `subtotal` DECIMAL(10, 2) NOT NULL COMMENT '(unit_price + customizations_price) * quantity in THB',
    `selected_customizations` TEXT DEFAULT NULL COMMENT 'JSON or formatted text summary of customizations chosen',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_order_items_order` (`order_id`),
    INDEX `idx_order_items_food` (`food_item_id`),
    CONSTRAINT `fk_order_items_order`
        FOREIGN KEY (`order_id`)
        REFERENCES `orders` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_order_items_food_item`
        FOREIGN KEY (`food_item_id`)
        REFERENCES `food_items` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SAMPLE DATA (All prices in Thai Baht - THB)
-- ============================================================

-- ------------------------------------------------------------
-- Sample Categories
-- ------------------------------------------------------------
INSERT INTO `categories` (`id`, `name`, `description`, `display_order`) VALUES
(1, 'Rice Dishes (อาหารจานเดียว)', 'Delicious authentic Thai rice bowls and stir-fried dishes', 1),
(2, 'Noodles & Soups (ก๋วยเตี๋ยวและต้ม)', 'Comforting Thai noodle dishes and flavorful spicy soups', 2),
(3, 'Appetizers & Sides (ของทานเล่น)', 'Crispy sides and tasty street food starters', 3),
(4, 'Desserts & Beverages (เครื่องดื่มและของหวาน)', 'Refreshing Thai iced drinks and traditional sweets', 4);

-- ------------------------------------------------------------
-- Sample Food Items (Prices in THB)
-- ------------------------------------------------------------
INSERT INTO `food_items` (`id`, `category_id`, `name`, `description`, `price`, `image_url`, `is_available`) VALUES
-- Category 1: Rice Dishes
(1, 1, 'Pad Kra Pao Gai (ผัดกะเพราไก่)', 'Classic spicy stir-fried minced chicken with holy basil, garlic, and fresh chilies served with fragrant Jasmine rice.', 65.00, 'assets/img/pad-kra-pao.jpg', 1),
(2, 1, 'Khao Pad Kung (ข้าวผัดกุ้ง)', 'Thai-style aromatic fried rice with fresh prawns, egg, white onion, spring onions, and lime.', 75.00, 'assets/img/khao-pad-kung.jpg', 1),
(3, 1, 'Green Curry Chicken (แกงเขียวหวานไก่)', 'Fragrant Thai green curry with tender chicken slices, Thai eggplants, sweet basil, and coconut milk.', 85.00, 'assets/img/green-curry.jpg', 0), -- Unavailable for testing availability validation

-- Category 2: Noodles & Soups
(4, 2, 'Pad Thai Kung Sod (ผัดไทยกุ้งสด)', 'Traditional stir-fried rice noodles with succulent fresh prawns, tofu, bean sprouts, crushed peanuts, and tamarind sauce.', 80.00, 'assets/img/pad-thai.jpg', 1),
(5, 2, 'Tom Yum Goong (ต้มยำกุ้งน้ำข้น)', 'World-famous creamy hot and sour soup with river prawns, lemongrass, galangal, kaffir lime leaves, and mushrooms.', 120.00, 'assets/img/tom-yum.jpg', 1),
(6, 2, 'Khao Soi Kai (ข้าวซอยไก่)', 'Northern Thai coconut curry noodle soup with tender chicken drumstick, crispy egg noodles, pickled mustard, and shallots.', 75.00, 'assets/img/khao-soi.jpg', 1),

-- Category 3: Appetizers & Sides
(7, 3, 'Som Tum Thai (ส้มตำไทย)', 'Fresh shredded green papaya salad with peanuts, dried shrimp, tomatoes, long beans, chili, and sweet-sour palm sugar dressing.', 60.00, 'assets/img/som-tum.jpg', 1),
(8, 3, 'Gai Tod Hat Yai (ไก่ทอดหาดใหญ่)', 'Crispy Southern Thai fried chicken wings marinated in garlic and coriander, topped with golden fried shallots.', 70.00, 'assets/img/gai-tod.jpg', 1),

-- Category 4: Desserts & Beverages
(9, 4, 'Mango Sticky Rice (ข้าวเหนียวมะม่วง)', 'Sweet ripe Thai mango slices served on warm coconut sticky rice topped with rich coconut cream and crispy mung beans.', 70.00, 'assets/img/mango-sticky-rice.jpg', 1),
(10, 4, 'Cha Yen - Thai Iced Tea (ชาเย็น)', 'Authentic brewed Thai black tea blended with condensed milk and evaporated milk over crushed ice.', 35.00, 'assets/img/cha-yen.jpg', 1),
(11, 4, 'Nom Yen - Pink Milk (นมเย็น)', 'Sweet and creamy iced Thai pink milk made with Sala syrup and fresh milk.', 35.00, 'assets/img/nom-yen.jpg', 1);

-- ------------------------------------------------------------
-- Sample Customization Groups
-- (Demonstrates ownership and single/multiple choice constraints)
-- ------------------------------------------------------------
INSERT INTO `customization_groups` (`id`, `food_item_id`, `name`, `selection_type`, `is_required`, `min_selection`, `max_selection`) VALUES
-- Groups for Food Item 1: Pad Kra Pao Gai
(1, 1, 'Portion Size', 'single', 1, 1, 1),              -- Single-choice, Required
(2, 1, 'Spice Level', 'single', 1, 1, 1),              -- Single-choice, Required
(3, 1, 'Add-on Toppings', 'multiple', 0, 0, 4),        -- Multiple-choice, Optional

-- Groups for Food Item 4: Pad Thai Kung Sod
(4, 4, 'Portion Size', 'single', 1, 1, 1),              -- Single-choice, Required
(5, 4, 'Spiciness Preference', 'single', 0, 0, 1),      -- Single-choice, Optional
(6, 4, 'Extra Condiments', 'multiple', 0, 0, 3),        -- Multiple-choice, Optional

-- Groups for Food Item 10: Cha Yen (Thai Iced Tea)
(7, 10, 'Sweetness Level', 'single', 1, 1, 1),          -- Single-choice, Required
(8, 10, 'Drink Toppings', 'multiple', 0, 0, 3);         -- Multiple-choice, Optional

-- ------------------------------------------------------------
-- Sample Customization Options (Prices in THB)
-- ------------------------------------------------------------
INSERT INTO `customization_options` (`id`, `group_id`, `name`, `price`, `is_available`) VALUES
-- Options for Group 1: Pad Kra Pao Portion Size (Single-choice)
(1, 1, 'Regular Size (ขนาดปกติ)', 0.00, 1),
(2, 1, 'Special / Large Size (พิเศษ +฿15)', 15.00, 1),
(3, 1, 'Jumbo Size (จัมโบ้ +฿25)', 25.00, 1),

-- Options for Group 2: Pad Kra Pao Spice Level (Single-choice)
(4, 2, 'Non-Spicy (ไม่เผ็ด)', 0.00, 1),
(5, 2, 'Mild (เผ็ดน้อย)', 0.00, 1),
(6, 2, 'Medium (เผ็ดปานกลาง)', 0.00, 1),
(7, 2, 'Thai Spicy (เผ็ดมาก)', 0.00, 1),

-- Options for Group 3: Pad Kra Pao Add-ons (Multiple-choice)
(8, 3, 'Fried Egg / Kai Dao (ไข่ดาว +฿10)', 10.00, 1),
(9, 3, 'Crispy Omelette / Kai Jeaw (ไข่เจียว +฿15)', 15.00, 1),
(10, 3, 'Extra Jasmine Rice (ข้าวสวยเพิ่ม +฿10)', 10.00, 1),
(11, 3, 'Crispy Chicken Skin (หนังไก่กรอบ +฿20)', 20.00, 1),

-- Options for Group 4: Pad Thai Portion Size (Single-choice)
(12, 4, 'Regular (ปกติ)', 0.00, 1),
(13, 4, 'Extra Prawns (เพิ่มกุ้งพิเศษ +฿30)', 30.00, 1),

-- Options for Group 5: Pad Thai Spiciness (Single-choice)
(14, 5, 'No Chili (ไม่ใส่พริก)', 0.00, 1),
(15, 5, 'Spicy (ใส่พริกป่น)', 0.00, 1),

-- Options for Group 6: Pad Thai Condiments (Multiple-choice)
(16, 6, 'Extra Peanuts (ถั่วลิสงเพิ่ม +฿5)', 5.00, 1),
(17, 6, 'Extra Fresh Lime (มะนาวเพิ่ม +฿5)', 5.00, 1),

-- Options for Group 7: Cha Yen Sweetness Level (Single-choice)
(18, 7, '0% No Sugar (ไม่หวาน)', 0.00, 1),
(19, 7, '25% Slightly Sweet (หวานน้อยมาก)', 0.00, 1),
(20, 7, '50% Less Sweet (หวานน้อย)', 0.00, 1),
(21, 7, '100% Standard Sweet (หวานปกติ)', 0.00, 1),

-- Options for Group 8: Cha Yen Drink Toppings (Multiple-choice)
(22, 8, 'Brown Sugar Boba (ไข่มุกบราวน์ชูการ์ +฿10)', 10.00, 1),
(23, 8, 'Grass Jelly (เฉาก๊วย +฿10)', 10.00, 1),
(24, 8, 'Egg Pudding (พุดดิ้งไข่ +฿15)', 15.00, 1);

-- ------------------------------------------------------------
-- Sample Orders (US-03)
-- ------------------------------------------------------------
INSERT INTO `orders` (`id`, `customer_name`, `customer_phone`, `customer_address`, `order_notes`, `total_price`, `status`, `created_at`) VALUES
-- Order 1: Somchai Prasert - 3 items, Total = ฿185.00 (90.00 + 45.00 + 50.00)
(1, 'Somchai Prasert', '081-234-5678', '45/2 Sukhumvit Soi 21, Asok, Bangkok 10110', 'Please ring the doorbell and leave at door.', 185.00, 'confirmed', '2026-10-28 11:30:00'),
-- Order 2: Anong Sukjai - 2 items, Total = ฿110.00 (75.00 + 35.00)
(2, 'Anong Sukjai', '089-876-5432', '128 Silom Road, Bang Rak, Bangkok 10500', 'No plastic cutlery please.', 110.00, 'pending', '2026-10-28 12:15:00');

-- ------------------------------------------------------------
-- Sample Order Items (US-03)
-- Subtotal formula: (unit_price + customizations_price) * quantity
-- ------------------------------------------------------------
INSERT INTO `order_items` (`id`, `order_id`, `food_item_id`, `quantity`, `unit_price`, `customizations_price`, `subtotal`, `selected_customizations`, `created_at`) VALUES
-- Order 1, Item 1: Pad Kra Pao Gai (Base ฿65.00 + Large ฿15.00 + Fried Egg ฿10.00) x 1 = ฿90.00
(1, 1, 1, 1, 65.00, 25.00, 90.00, '{"portion_size":"Special / Large Size (พิเศษ +฿15)","spice_level":"Thai Spicy (เผ็ดมาก)","add_ons":["Fried Egg / Kai Dao (ไข่ดาว +฿10)"]}', '2026-10-28 11:30:00'),

-- Order 1, Item 2: Cha Yen - Thai Iced Tea (Base ฿35.00 + Brown Sugar Boba ฿10.00) x 1 = ฿45.00
(2, 1, 10, 1, 35.00, 10.00, 45.00, '{"sweetness_level":"50% Less Sweet (หวานน้อย)","drink_toppings":["Brown Sugar Boba (ไข่มุกบราวน์ชูการ์ +฿10)"]}', '2026-10-28 11:30:00'),

-- Order 1, Item 3: Cha Yen - Thai Iced Tea (Base ฿35.00 + Egg Pudding ฿15.00) x 1 = ฿50.00
(3, 1, 10, 1, 35.00, 15.00, 50.00, '{"sweetness_level":"100% Standard Sweet (หวานปกติ)","drink_toppings":["Egg Pudding (พุดดิ้งไข่ +฿15)"]}', '2026-10-28 11:30:00'),

-- Order 2, Item 4: Khao Soi Kai (Base ฿75.00, no customizations) x 1 = ฿75.00
(4, 2, 6, 1, 75.00, 0.00, 75.00, NULL, '2026-10-28 12:15:00'),

-- Order 2, Item 5: Cha Yen - Thai Iced Tea (Base ฿35.00, 0% No Sugar +฿0.00) x 1 = ฿35.00
(5, 2, 10, 1, 35.00, 0.00, 35.00, '{"sweetness_level":"0% No Sugar (ไม่หวาน)"}', '2026-10-28 12:15:00');

-- ------------------------------------------------------------
-- Reset AUTO_INCREMENT values to allow clean subsequent inserts
-- ------------------------------------------------------------
ALTER TABLE `categories` AUTO_INCREMENT = 5;
ALTER TABLE `food_items` AUTO_INCREMENT = 12;
ALTER TABLE `customization_groups` AUTO_INCREMENT = 9;
ALTER TABLE `customization_options` AUTO_INCREMENT = 25;
ALTER TABLE `orders` AUTO_INCREMENT = 3;
ALTER TABLE `order_items` AUTO_INCREMENT = 6;

-- ------------------------------------------------------------
-- Re-enable foreign key checks at the end of the script
-- ------------------------------------------------------------
SET FOREIGN_KEY_CHECKS = 1;
