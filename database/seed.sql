-- IsdaDiretso demo seed data. Run after database_schema.sql.
-- All accounts use the demo password: Password123!
-- Demo data only: no real customer information.
USE isdadiretso;

SET @pw = '$2y$10$Wu77hiLpLJdYgB/DE4xwLucExmb4Q5ZcTOSE6jQTQVXTnH..NsVwG';

INSERT INTO users (id, full_name, email, password_hash, phone, address, latitude, longitude, role, account_status, email_verified_at) VALUES
 (1, 'System Administrator', 'admin@isdadiretso.test',   @pw, '09170000001', 'IsdaDiretso Office, Mati City, Davao Oriental', 6.9551000, 126.2166000, 'admin',    'active', NOW()),
 (2, 'Ramon Dela Cruz',      'ramon@isdadiretso.test',   @pw, '09170000002', 'Fish Port, Barangay Dahican, Mati City',        6.9293000, 126.2717000, 'seller',   'active', NOW()),
 (3, 'Lorna Bacalso',        'lorna@isdadiretso.test',   @pw, '09170000003', 'Barangay Badas, Mati City',                     6.9632000, 126.1897000, 'seller',   'active', NOW()),
 (4, 'Jun Mercado',          'jun@isdadiretso.test',     @pw, '09170000004', 'Barangay Central, Mati City',                   6.9549000, 126.2153000, 'delivery', 'active', NOW()),
 (5, 'Ella Navarro',         'ella@isdadiretso.test',    @pw, '09170000005', 'Barangay Sainz, Mati City',                     6.9430000, 126.2290000, 'delivery', 'active', NOW()),
 (6, 'Ana Santos',           'ana@isdadiretso.test',     @pw, '09170000006', 'Purok 3, Barangay Matiao, Mati City',           6.9515000, 126.2400000, 'customer', 'active', NOW()),
 (7, 'Carlo Reyes',          'carlo@isdadiretso.test',   @pw, '09170000007', 'Barangay Dawan, Mati City',                     6.9710000, 126.2010000, 'customer', 'active', NOW()),
 (8, 'Pedro Villanueva',     'pedro@isdadiretso.test',   @pw, '09170000008', 'Barangay Tamisan, Mati City',                   6.9950000, 126.2500000, 'seller',   'pending', NULL);

INSERT INTO seller_profiles (user_id, business_name, bio, verification_status) VALUES
 (2, 'Mang Ramon''s Catch', 'Third-generation fisherman at Dahican. Daily morning catch of reef fish and tuna.', 'verified'),
 (3, 'Lorna''s Shellfish & Prawns', 'Small aquaculture farm for prawns, mussels and oysters along Pujada Bay.', 'verified'),
 (8, 'Tamisan Fisherfolk Association', 'Community fisherfolk group applying to sell on IsdaDiretso.', 'pending');

INSERT INTO delivery_personnel (user_id, vehicle_type, availability_status, service_area) VALUES
 (4, 'Motorcycle with cooler box', 'available', 'Mati City Proper'),
 (5, 'Tricycle', 'available', 'Mati City coastal barangays');

INSERT INTO categories (id, name, description) VALUES
 (1, 'Fish', 'Fresh whole fish from the morning catch.'),
 (2, 'Shrimp & Prawns', 'Live and fresh shrimp and prawns.'),
 (3, 'Crabs', 'Mud crabs and blue crabs.'),
 (4, 'Squid & Octopus', 'Cephalopods caught overnight.'),
 (5, 'Shellfish', 'Mussels, oysters, clams and scallops.'),
 (6, 'Dried Seafood', 'Sun-dried and smoked seafood products.');

INSERT INTO products (id, seller_id, category_id, name, description, price, unit, image_path, min_order_qty, max_order_qty, status) VALUES
 (1, 2, 1, 'Bangus (Milkfish)', 'Medium-size bangus, 3-4 pieces per kilo. Cleaned on request.', 220.00, 'kg', 'assets/img/products/fish.svg', 1, 10, 'active'),
 (2, 2, 1, 'Yellowfin Tuna', 'Fresh yellowfin tuna caught off Pujada Bay. Sold per kilo, sliced into steaks or whole.', 380.00, 'kg', 'assets/img/products/tuna.svg', 0.5, 8, 'active'),
 (3, 2, 1, 'Galunggong (Round Scad)', 'Everyday fish, perfect for frying. Around 12-15 pieces per kilo.', 180.00, 'kg', 'assets/img/products/fish.svg', 1, 15, 'active'),
 (4, 2, 1, 'Lapu-Lapu (Grouper)', 'Live-caught red grouper, ideal for steaming or sweet-and-sour.', 550.00, 'kg', 'assets/img/products/grouper.svg', 1, 5, 'active'),
 (5, 2, 4, 'Pusit (Squid)', 'Fresh squid, good for adobo, grilled or calamares.', 320.00, 'kg', 'assets/img/products/squid.svg', 0.5, 6, 'active'),
 (6, 3, 2, 'Suahe Shrimp', 'Medium suahe shrimp from our ponds, harvested the morning of delivery.', 450.00, 'kg', 'assets/img/products/shrimp.svg', 0.5, 5, 'active'),
 (7, 3, 3, 'Alimango (Mud Crab)', 'Live mud crabs, 2-3 pieces per kilo. Female crabs on request.', 650.00, 'kg', 'assets/img/products/crab.svg', 1, 4, 'active'),
 (8, 3, 5, 'Tahong (Green Mussels)', 'Cleaned green mussels, sold per pack of 1 kilo.', 120.00, 'pack', 'assets/img/products/shell.svg', 1, 10, 'active'),
 (9, 3, 5, 'Talaba (Oysters)', 'Fresh oysters in shell, about 20 pieces per pack.', 150.00, 'pack', 'assets/img/products/shell.svg', 1, 10, 'active'),
 (10, 2, 6, 'Danggit (Dried Rabbitfish)', 'Sun-dried boneless danggit, 250 g pack.', 160.00, 'pack', 'assets/img/products/dried.svg', 1, 20, 'active'),
 (11, 3, 2, 'Tiger Prawns', 'Large tiger prawns, 15-20 pieces per kilo. Pending admin review.', 720.00, 'kg', 'assets/img/products/shrimp.svg', 0.5, 3, 'pending_review');

-- Upcoming availability (relative to the day the seed is run)
INSERT INTO product_availability (id, product_id, available_date, quantity_available, quantity_reserved, preorder_deadline) VALUES
 (1, 1, CURDATE() + INTERVAL 1 DAY, 40, 4, CONCAT(CURDATE(), ' 20:00:00')),
 (2, 1, CURDATE() + INTERVAL 3 DAY, 50, 0, CONCAT(CURDATE() + INTERVAL 2 DAY, ' 20:00:00')),
 (3, 2, CURDATE() + INTERVAL 2 DAY, 25, 0, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 20:00:00')),
 (4, 3, CURDATE() + INTERVAL 1 DAY, 60, 0, CONCAT(CURDATE(), ' 20:00:00')),
 (5, 4, CURDATE() + INTERVAL 2 DAY, 8, 0, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 18:00:00')),
 (6, 5, CURDATE() + INTERVAL 1 DAY, 20, 0, CONCAT(CURDATE(), ' 20:00:00')),
 (7, 6, CURDATE() + INTERVAL 2 DAY, 15, 2, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 20:00:00')),
 (8, 7, CURDATE() + INTERVAL 3 DAY, 10, 0, CONCAT(CURDATE() + INTERVAL 2 DAY, ' 18:00:00')),
 (9, 8, CURDATE() + INTERVAL 1 DAY, 30, 0, CONCAT(CURDATE(), ' 20:00:00')),
 (10, 9, CURDATE() + INTERVAL 2 DAY, 25, 0, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 20:00:00')),
 (11, 10, CURDATE() + INTERVAL 1 DAY, 100, 0, NULL),
 (12, 10, CURDATE() + INTERVAL 7 DAY, 100, 0, NULL),
 (13, 11, CURDATE() + INTERVAL 3 DAY, 10, 0, NULL),
 -- past availability rows used by historical orders
 (14, 3, CURDATE() - INTERVAL 5 DAY, 50, 6, NULL),
 (15, 8, CURDATE() - INTERVAL 3 DAY, 30, 3, NULL),
 (16, 2, CURDATE() - INTERVAL 2 DAY, 20, 2, NULL);

INSERT INTO carts (customer_id) VALUES (6), (7);

-- Historical orders so dashboards and reports have data
INSERT INTO orders (id, order_number, customer_id, subtotal, delivery_fee, total_amount, fulfillment_type, preferred_date, preferred_time_start, preferred_time_end, special_instructions, status, created_at) VALUES
 (1, 'ID-DEMO-0001', 6, 1080.00, 50.00, 1130.00, 'delivery', CURDATE() - INTERVAL 5 DAY, '08:00', '10:00', 'Please clean the fish.', 'completed', NOW() - INTERVAL 6 DAY),
 (2, 'ID-DEMO-0002', 7, 360.00, 0.00, 360.00, 'pickup', CURDATE() - INTERVAL 3 DAY, '14:00', '16:00', NULL, 'completed', NOW() - INTERVAL 4 DAY),
 (3, 'ID-DEMO-0003', 6, 760.00, 50.00, 810.00, 'delivery', CURDATE() - INTERVAL 2 DAY, '10:00', '12:00', NULL, 'cancelled', NOW() - INTERVAL 3 DAY),
 (4, 'ID-DEMO-0004', 6, 880.00, 50.00, 930.00, 'delivery', CURDATE() + INTERVAL 1 DAY, '08:00', '10:00', 'Gate is blue.', 'ready_for_pickup', NOW() - INTERVAL 1 DAY),
 (5, 'ID-DEMO-0005', 7, 900.00, 0.00, 900.00, 'pickup', CURDATE() + INTERVAL 2 DAY, '14:00', '16:00', NULL, 'pending', NOW() - INTERVAL 2 HOUR);

INSERT INTO order_items (order_id, product_id, availability_id, seller_id, product_name_snapshot, unit_price, quantity, subtotal) VALUES
 (1, 3, 14, 2, 'Galunggong (Round Scad)', 180.00, 6, 1080.00),
 (2, 8, 15, 3, 'Tahong (Green Mussels)', 120.00, 3, 360.00),
 (3, 2, 16, 2, 'Yellowfin Tuna', 380.00, 2, 760.00),
 (4, 1, 1, 2, 'Bangus (Milkfish)', 220.00, 4, 880.00),
 (5, 6, 7, 3, 'Suahe Shrimp', 450.00, 2, 900.00);

-- Order 3 was cancelled, so its reservation is released
UPDATE product_availability SET quantity_reserved = 0 WHERE id = 16;

INSERT INTO delivery_details (order_id, address, latitude, longitude, delivery_fee, assigned_personnel_id, status, scheduled_date, scheduled_time_start, scheduled_time_end, remarks, delivered_at) VALUES
 (1, 'Purok 3, Barangay Matiao, Mati City', 6.9515000, 126.2400000, 50.00, 1, 'delivered', CURDATE() - INTERVAL 5 DAY, '08:00', '10:00', 'Received by customer.', NOW() - INTERVAL 5 DAY),
 (3, 'Purok 3, Barangay Matiao, Mati City', 6.9515000, 126.2400000, 50.00, NULL, 'unassigned', CURDATE() - INTERVAL 2 DAY, '10:00', '12:00', NULL, NULL),
 (4, 'Purok 3, Barangay Matiao, Mati City', 6.9515000, 126.2400000, 50.00, 1, 'assigned', CURDATE() + INTERVAL 1 DAY, '08:00', '10:00', NULL, NULL);

INSERT INTO payments (order_id, method, gateway, reference_number, amount, status, paid_at) VALUES
 (1, 'cash_on_delivery', NULL, NULL, 1130.00, 'paid', NOW() - INTERVAL 5 DAY),
 (2, 'cash_pickup', NULL, NULL, 360.00, 'paid', NOW() - INTERVAL 3 DAY),
 (3, 'simulated_gateway', 'simulated', 'SIM-DEMO-0003', 810.00, 'refunded', NULL),
 (4, 'simulated_gateway', 'simulated', 'SIM-DEMO-0004', 930.00, 'paid', NOW() - INTERVAL 1 DAY),
 (5, 'cash_pickup', NULL, NULL, 900.00, 'pending', NULL);

INSERT INTO order_status_history (order_id, changed_by, old_status, new_status, note, created_at) VALUES
 (1, 6, NULL, 'pending', 'Order placed', NOW() - INTERVAL 6 DAY),
 (1, 2, 'pending', 'seller_confirmed', NULL, NOW() - INTERVAL 6 DAY + INTERVAL 1 HOUR),
 (1, 2, 'seller_confirmed', 'preparing', NULL, NOW() - INTERVAL 5 DAY),
 (1, 2, 'preparing', 'ready_for_pickup', NULL, NOW() - INTERVAL 5 DAY + INTERVAL 1 HOUR),
 (1, 4, 'ready_for_pickup', 'out_for_delivery', NULL, NOW() - INTERVAL 5 DAY + INTERVAL 2 HOUR),
 (1, 4, 'out_for_delivery', 'completed', 'Received by customer.', NOW() - INTERVAL 5 DAY + INTERVAL 3 HOUR),
 (2, 7, NULL, 'pending', 'Order placed', NOW() - INTERVAL 4 DAY),
 (2, 3, 'pending', 'seller_confirmed', NULL, NOW() - INTERVAL 4 DAY + INTERVAL 1 HOUR),
 (2, 3, 'seller_confirmed', 'ready_for_pickup', NULL, NOW() - INTERVAL 3 DAY),
 (2, 3, 'ready_for_pickup', 'completed', 'Picked up', NOW() - INTERVAL 3 DAY + INTERVAL 2 HOUR),
 (3, 6, NULL, 'pending', 'Order placed', NOW() - INTERVAL 3 DAY),
 (3, 6, 'pending', 'cancelled', 'Customer cancelled', NOW() - INTERVAL 3 DAY + INTERVAL 1 HOUR),
 (4, 6, NULL, 'pending', 'Order placed', NOW() - INTERVAL 1 DAY),
 (4, 2, 'pending', 'seller_confirmed', NULL, NOW() - INTERVAL 1 DAY + INTERVAL 1 HOUR),
 (4, 2, 'seller_confirmed', 'preparing', NULL, NOW() - INTERVAL 20 HOUR),
 (4, 2, 'preparing', 'ready_for_pickup', 'Packed in ice, ready for rider', NOW() - INTERVAL 2 HOUR),
 (5, 7, NULL, 'pending', 'Order placed', NOW() - INTERVAL 2 HOUR);

INSERT INTO notifications (user_id, order_id, notification_type, title, message, is_read, created_at) VALUES
 (6, 1, 'order_completed', 'Order ID-DEMO-0001 completed', 'Your order was delivered. Salamat!', TRUE, NOW() - INTERVAL 5 DAY),
 (6, 4, 'order_status', 'Order ID-DEMO-0004 is ready', 'Your bangus is packed and waiting for the rider.', FALSE, NOW() - INTERVAL 2 HOUR),
 (6, NULL, 'announcement', 'Weekend tuna supply', 'Mang Ramon''s Catch expects extra yellowfin tuna this weekend. Pre-order early!', FALSE, NOW() - INTERVAL 1 HOUR),
 (4, 4, 'delivery_assigned', 'New delivery assigned', 'Order ID-DEMO-0004 is assigned to you for tomorrow 8:00-10:00 AM.', FALSE, NOW() - INTERVAL 1 HOUR),
 (3, 5, 'new_order', 'New pre-order ID-DEMO-0005', 'Carlo Reyes pre-ordered 2 kg Suahe Shrimp for pickup.', FALSE, NOW() - INTERVAL 2 HOUR);

INSERT INTO reviews (customer_id, product_id, order_id, rating, comment, status) VALUES
 (6, 3, 1, 5, 'Very fresh and cleaned well.', 'visible'),
 (7, 8, 2, 4, 'Good mussels, ready on time.', 'visible');

INSERT INTO support_requests (reference_number, user_id, order_id, subject, message, status) VALUES
 ('SR-DEMO-0001', 6, 3, 'Refund for cancelled order', 'I cancelled ID-DEMO-0003, please confirm the refund.', 'resolved');

INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, metadata) VALUES
 (1, 'seed.loaded', 'system', NULL, JSON_OBJECT('note', 'Demo data loaded'));

UPDATE products SET fulfillment_options = 'pickup' WHERE id = 4;
UPDATE products SET fulfillment_options = 'delivery' WHERE id = 10;
