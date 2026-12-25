<?php
// Demo Seed Data for SpareParts POS & Khata System
// Executed automatically once when the database is freshly initialized.

$pdo->exec("INSERT INTO `settings` (`shop_name`, `shop_tagline`, `shop_phone`, `shop_address`, `currency_symbol`, `invoice_footer`) VALUES
('Al-Madina Auto & Bike Spare Parts', 'Wholesale & Retail Genuine Spare Parts Dealer', '0300-4567890', 'Shop #14, Auto Market, Montgomery Road, Lahore', 'Rs.', 'Thank you for your business! Exchange within 7 days with original bill & packing.')");

$categories = [
    'Engine & Clutch Parts',
    'Brakes & Suspension',
    'Filters & Engine Oils',
    'Electrical & Ignition',
    'Chains, Sprockets & Cables',
    'Body & Lights',
    'Bearings & Oil Seals'
];
$catStmt = $pdo->prepare("INSERT IGNORE INTO categories (name) VALUES (?)");
foreach ($categories as $c) {
    $catStmt->execute([$c]);
}

$catMap = [];
foreach ($pdo->query("SELECT id, name FROM categories") as $row) {
    $catMap[$row['name']] = $row['id'];
}

$products = [
    ['22201-GB4-680', 'ALT-CD70-CP', '8901001001', 'Honda CD70 Clutch Plate Set (4 Pcs)', 'Atlas Honda', 'Engine & Clutch Parts', 'Honda CD 70 (1990-2026), Unique 70, Super Power 70', 'Rack A-1, Bin 2', 'Set', 420, 620, 520, 550, 45, 10],
    ['15410-MCJ-000', 'DEN-OF-70', '8901001002', 'Engine Oil 20W-50 4T (0.7 Liter)', 'Havoline / Caltex', 'Filters & Engine Oils', 'All 70cc & 125cc Motorcycles', 'Rack B-3, Shelf 1', 'Bottle', 680, 880, 770, 800, 60, 15],
    ['45120-KYY-901', 'CRW-BS-125', '8901001003', 'CG125 Brake Shoe Set (Front/Rear)', 'Crown Lifan', 'Brakes & Suspension', 'Honda CG 125, CG 125 Deluxe', 'Rack A-4, Bin 1', 'Pair', 240, 380, 300, 320, 35, 8],
    ['31916-KRM-841', 'NGK-C7HSA', '8901001004', 'Spark Plug C7HSA (70cc / 100cc)', 'NGK Japan', 'Electrical & Ignition', 'Honda CD 70, Pridor, Suzuki GD 110', 'Rack C-1, Drawer 4', 'Pcs', 190, 300, 240, 260, 80, 20],
    ['40530-GN5-831', 'DIDS-420H', '8901001005', 'Chain Sprocket Kit Heavy Duty (CD70)', 'Osaka / DID', 'Chains, Sprockets & Cables', 'Honda CD 70, China 70cc Bikes', 'Rack D-2, Shelf 3', 'Kit', 1150, 1650, 1380, 1450, 18, 5],
    ['90915-YZZE1', 'VIC-C110', '8901001006', 'Toyota Corolla / Yaris Oil Filter', 'Denso Genuine', 'Filters & Engine Oils', 'Toyota Corolla 2008-2024, Yaris, Vitz', 'Rack E-1, Bin 5', 'Pcs', 650, 1050, 850, 900, 25, 6],
    ['04465-02220', 'MK-D2274', '8901001007', 'Front Disc Brake Pad Set (Corolla)', 'MK Kashiyama', 'Brakes & Suspension', 'Toyota Corolla Altis / Grande 2014-2024', 'Rack E-2, Shelf 2', 'Set', 3200, 4600, 3850, 4000, 8, 3],
    ['17220-5BA-A00', 'GUR-AF-CIV', '8901001008', 'Honda Civic X Air Filter Element', 'Guard Filters', 'Filters & Engine Oils', 'Honda Civic 1.8L / 1.5T (2016-2021)', 'Rack E-3, Shelf 1', 'Pcs', 950, 1500, 1200, 1300, 4, 5],
    ['33100-GB4-003', 'HL-CD70-LED', '8901001009', 'Headlight Assembly Complete (CD70)', 'Atlas Honda', 'Body & Lights', 'Honda CD 70, Euro II', 'Rack F-1, Shelf 2', 'Pcs', 780, 1150, 950, 1000, 12, 4],
    ['6203-2RS', 'SKF-6203', '8901001010', 'Wheel Bearing 6203-2RS Sealed', 'SKF', 'Bearings & Oil Seals', 'Front/Rear Wheel Universal 70cc/125cc', 'Rack C-2, Bin 8', 'Pcs', 180, 300, 230, 250, 50, 12]
];

$prodStmt = $pdo->prepare("INSERT INTO products (part_number, alt_part_number, barcode, name, brand, category_id, vehicle_compatibility, rack_location, unit, purchase_price, retail_price, wholesale_price, mechanic_price, stock_qty, min_stock_alert) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
foreach ($products as $p) {
    $prodStmt->execute([
        $p[0], $p[1], $p[2], $p[3], $p[4],
        $catMap[$p[5]] ?? null,
        $p[6], $p[7], $p[8], $p[9], $p[10], $p[11], $p[12], $p[13], $p[14]
    ]);
}

// Seed Customers (Retail, Wholesale, Mechanic)
$pdo->exec("INSERT INTO customers (name, shop_name, phone, address, customer_type, opening_balance, current_balance, notes) VALUES
('Ustad Tariq Mehmood', 'Tariq Honda & Bike Workshop', '0321-4455667', 'Bilal Ganj Workshop Street, Lahore', 'mechanic', 2500.00, 2500.00, 'Regular bike mechanic - Mechanic rate'),
('Haji Akram Autos', 'Akram Wholesale Spare Parts', '0301-7788990', 'Circular Road, Gujranwala', 'wholesale', 15000.00, 15000.00, 'Monthly wholesale party'),
('Bilal Ahmed', 'Walk-in / Regular', '0333-9988776', 'Model Town, Lahore', 'retail', 0.00, 0.00, 'Retail customer')");

// Seed Suppliers
$pdo->exec("INSERT INTO suppliers (name, company_name, phone, address, opening_balance, current_balance, notes) VALUES
('Sheikh Nadeem', 'Nadeem Auto Distributors', '0300-8877665', 'Badami Bagh Auto Market, Lahore', 20000.00, 20000.00, 'Main Honda & Crown parts distributor'),
('Malik Zubair', 'Zed Oils & Filters Agency', '0322-5544332', 'Hall Road / McLeod Road, Lahore', 8500.00, 8500.00, 'Lubricants & Denso/Guard filters')");

// Seed a Sample Sale Bill
$today = date('Y-m-d');
$pdo->exec("INSERT INTO sales (invoice_no, customer_id, sale_type, sale_date, subtotal, discount, extra_charges, grand_total, paid_amount, due_amount, payment_method, notes) VALUES
('INV-1001', 1, 'mechanic', '$today', 2150.00, 50.00, 0.00, 2100.00, 1000.00, 1100.00, 'Cash', 'Parts for customer bike overhaul')");

$pdo->exec("INSERT INTO sale_items (sale_id, product_id, product_name, part_number, qty, rate, cost_price, discount, total) VALUES
(1, 1, 'Honda CD70 Clutch Plate Set (4 Pcs)', '22201-GB4-680', 2, 550.00, 420.00, 0.00, 1100.00),
(1, 2, 'Engine Oil 20W-50 4T (0.7 Liter)', '15410-MCJ-000', 1, 800.00, 680.00, 0.00, 800.00),
(1, 10, 'Wheel Bearing 6203-2RS Sealed', '6203-2RS', 1, 250.00, 180.00, 0.00, 250.00)");

// Update stock & customer balance for seed sale
$pdo->exec("UPDATE products SET stock_qty = stock_qty - 2 WHERE id = 1");
$pdo->exec("UPDATE products SET stock_qty = stock_qty - 1 WHERE id = 2");
$pdo->exec("UPDATE products SET stock_qty = stock_qty - 1 WHERE id = 10");
$pdo->exec("UPDATE customers SET current_balance = opening_balance + 1100.00 WHERE id = 1");

// Seed a Sample Expense
$pdo->exec("INSERT INTO expenses (expense_date, category, title, amount, payment_method, notes) VALUES
('$today', 'Freight / Bilty', 'Cargo bilty from Badami Bagh', 450.00, 'Cash', '2 cartons received'),
('$today', 'Tea & Refreshment', 'Shop tea & customer hospitality', 220.00, 'Cash', '')");
