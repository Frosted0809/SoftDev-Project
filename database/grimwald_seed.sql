USE grimwald_db;

-- 1. Users (1 admin, 2 staff - one disabled)
INSERT INTO users (id, full_name, username, password_hash, role, status, last_login) VALUES
(1, 'Alistair Vance', 'admin',    'PLACEHOLDER_RUN_GENERATE_HASHES', 'admin', 'active',   '2026-11-29 08:45:00'),
(2, 'Clara Beaumont', 'clara.b',  'PLACEHOLDER_RUN_GENERATE_HASHES', 'staff', 'active',   '2026-11-29 09:00:00'),
(3, 'Julian Mercer',  'julian.m', 'PLACEHOLDER_RUN_GENERATE_HASHES', 'staff', 'disabled', '2026-11-10 17:15:00');

-- 2. Patrons (6 renters)
INSERT INTO patrons (id, patron_no, full_name, affiliation, contact_no) VALUES
(1, 'PAT-1001', 'Eleanor Ashworth',   'Lyceum Stage Company',     '0917-410-1001'),
(2, 'PAT-1002', 'Sebastian Sterling', 'Alder House Productions',  '0917-410-1002'),
(3, 'PAT-1003', 'Margot Delacroix',   'Atelier Lumiere Stylists', '0918-520-1003'),
(4, 'PAT-1004', 'Gideon Hawthorne',   'Blackfriar Events Guild',  '0919-630-1004'),
(5, 'PAT-1005', 'Beatrix Caldwell',   'Sovereign Film Props',     '0917-740-1005'),
(6, 'PAT-1006', 'Dorian Blackwood',   'Nocturne Portrait Studio', '0918-850-1006');

-- 3. Catalog Items (10 European theatrical costumes & curios)
INSERT INTO items (id, code, name, category, serial_no, daily_rate, late_fee_per_day, total_qty, available_qty, item_condition, status) VALUES
(1,  'GA-001', 'Midnight Velvet Cloak',         'Cloaks & Attire', 'SER-CL-01', 350.00, 100.00,  8,  6, 'Mint', 'active'),
(2,  'GA-002', 'Brass Alchemist Lantern',       'Lighting',        'SER-LT-02', 220.00,  60.00, 10,  8, 'Good', 'active'),
(3,  'GA-003', 'Leatherbound Grimoire Prop',    'Tomes & Props',   'SER-TM-03', 180.00,  50.00, 12, 10, 'Aged', 'active'),
(4,  'GA-004', 'Victorian Steamer Trunk',       'Heavy Curios',    'SER-HC-04', 550.00, 150.00,  4,  3, 'Good', 'active'),
(5,  'GA-005', 'Apothecary Potion Vial Set',    'Tomes & Props',   'SER-TM-05', 300.00,  80.00,  6,  4, 'Mint', 'active'),
(6,  'GA-006', 'Engraved Silver-Tipped Cane',   'Cloaks & Attire', 'SER-CL-06', 250.00,  70.00,  7,  6, 'Good', 'active'),
(7,  'GA-007', 'Antique Brass Telescope',       'Heavy Curios',    'SER-HC-07', 400.00, 120.00,  5,  4, 'Good', 'active'),
(8,  'GA-008', 'Embroidered House Banner',      'Cloaks & Attire', 'SER-CL-08', 200.00,  50.00, 10,  8, 'Mint', 'active'),
(9,  'GA-009', 'Gothic Wrought-Iron Candelabra','Heavy Curios',    'SER-HC-09', 450.00, 120.00,  5,  4, 'Aged', 'active'),
(10, 'GA-010', 'Wax-Seal Calligraphy Kit',      'Tomes & Props',   'SER-TM-10', 150.00,  40.00,  9,  7, 'Mint', 'active');

-- 4. Sample Rentals (15 total)
INSERT INTO rentals (id, rental_no, patron_id, staff_id, rental_date, due_date, return_date, event_venue, rental_days, subtotal, late_fee, total, cash_tendered, change_amount, payment_status, status, remarks, late_risk) VALUES
(1,  'RN-2026-0001', 1, 2, '2026-11-02 09:30:00', '2026-11-05', '2026-11-05 14:00:00', 'Lyceum Grand Hall',     3, 3420.00,   0.00, 3420.00, 3500.00,  80.00, 'paid', 'Returned', 'Returned in mint condition', 18.50),
(2,  'RN-2026-0002', 2, 2, '2026-11-04 11:00:00', '2026-11-06', '2026-11-08 16:20:00', 'Alder Soundstage B',    2, 1100.00, 300.00, 1400.00, 1500.00, 100.00, 'paid', 'Returned', 'Returned 2 days late; fee settled', 62.40),
(3,  'RN-2026-0003', 3, 2, '2026-11-06 10:15:00', '2026-11-08', '2026-11-08 15:00:00', 'St. Jude Conservatory', 2, 1680.00,   0.00, 1680.00, 2000.00, 320.00, 'paid', 'Returned', 'Editorial shoot', 14.20),
(4,  'RN-2026-0004', 4, 2, '2026-11-08 13:00:00', '2026-11-11', '2026-11-14 10:00:00', 'Blackfriar Banquet',    3, 2700.00, 720.00, 3420.00, 3500.00,  80.00, 'paid', 'Returned', 'Returned 3 days late; fee settled', 71.80),
(5,  'RN-2026-0005', 5, 2, '2026-11-10 09:45:00', '2026-11-12', '2026-11-12 17:00:00', 'Sovereign Studio 4',    2, 1700.00,   0.00, 1700.00, 2000.00, 300.00, 'paid', 'Returned', 'Short film scene', 22.10),
(6,  'RN-2026-0006', 6, 2, '2026-11-12 14:20:00', '2026-11-15', '2026-11-15 11:30:00', 'Nocturne Loft',         3, 2400.00,   0.00, 2400.00, 2500.00, 100.00, 'paid', 'Returned', 'Portrait session', 29.00),
(7,  'RN-2026-0007', 2, 2, '2026-11-14 10:00:00', '2026-11-16', '2026-11-17 13:45:00', 'Alder Soundstage A',    2, 1140.00, 160.00, 1300.00, 1300.00,   0.00, 'paid', 'Returned', 'Returned 1 day late', 58.90),
(8,  'RN-2026-0008', 1, 2, '2026-11-17 09:00:00', '2026-11-20', '2026-11-20 16:00:00', 'Lyceum Grand Hall',     3, 2400.00,   0.00, 2400.00, 2500.00, 100.00, 'paid', 'Returned', 'Autumn gala', 16.40),
(9,  'RN-2026-0009', 3, 2, '2026-11-20 15:10:00', '2026-11-22', '2026-11-22 14:30:00', 'Old Town Cloisters',    2, 1300.00,   0.00, 1300.00, 1500.00, 200.00, 'paid', 'Returned', 'Lookbook shoot', 12.80),
(10, 'RN-2026-0010', 4, 2, '2026-11-23 10:30:00', '2026-11-26', NULL,                  'Blackfriar Courtyard',  3, 3000.00,   0.00, 3000.00, 3000.00,   0.00, 'paid', 'Borrowed', 'Overdue - follow up sent', 79.50),
(11, 'RN-2026-0011', 2, 2, '2026-11-24 11:45:00', '2026-11-27', NULL,                  'Alder Soundstage B',    3, 1200.00,   0.00, 1200.00, 1500.00, 300.00, 'paid', 'Borrowed', 'Overdue by 2 days', 74.20),
(12, 'RN-2026-0012', 5, 2, '2026-11-26 09:20:00', '2026-11-28', NULL,                  'Sovereign Studio 2',    2, 1200.00,   0.00, 1200.00, 1500.00, 300.00, 'paid', 'Borrowed', 'Overdue by 1 day', 41.30),
(13, 'RN-2026-0013', 6, 2, '2026-11-28 13:15:00', '2026-12-01', NULL,                  'Nocturne Gallery',      3, 3180.00,   0.00, 3180.00, 3200.00,  20.00, 'paid', 'Borrowed', 'Winter campaign shoot', 24.60),
(14, 'RN-2026-0014', 1, 2, '2026-11-29 09:05:00', '2026-12-02', NULL,                  'Lyceum Rehearsal Hall', 3, 2520.00,   0.00, 2520.00, 3000.00, 480.00, 'paid', 'Borrowed', 'Dress rehearsal', 19.10),
(15, 'RN-2026-0015', 3, 2, '2026-11-29 10:40:00', '2026-12-01', NULL,                  'Atelier Lumiere',       2, 1100.00,   0.00, 1100.00, 1200.00, 100.00, 'paid', 'Borrowed', 'Catalog photography', 15.00);

-- 5. Rental Line Items
INSERT INTO rental_items (rental_id, item_id, qty, daily_rate, line_total) VALUES
(1,  1, 2, 350.00, 2100.00),
(1,  2, 2, 220.00, 1320.00),
(2,  4, 1, 550.00, 1100.00),
(3,  3, 3, 180.00, 1080.00),
(3, 10, 2, 150.00,  600.00),
(4,  9, 2, 450.00, 2700.00),
(5,  5, 2, 300.00, 1200.00),
(5,  6, 1, 250.00,  500.00),
(6,  7, 1, 400.00, 1200.00),
(6,  8, 2, 200.00, 1200.00),
(7,  1, 1, 350.00,  700.00),
(7,  2, 1, 220.00,  440.00),
(8,  8, 4, 200.00, 2400.00),
(9,  6, 2, 250.00, 1000.00),
(9, 10, 1, 150.00,  300.00),
(10, 4, 1, 550.00, 1650.00),
(10, 9, 1, 450.00, 1350.00),
(11, 7, 1, 400.00, 1200.00),
(12, 5, 2, 300.00, 1200.00),
(13, 1, 2, 350.00, 2100.00),
(13, 3, 2, 180.00, 1080.00),
(14, 2, 2, 220.00, 1320.00),
(14, 8, 2, 200.00, 1200.00),
(15, 6, 1, 250.00,  500.00),
(15,10, 2, 150.00,  600.00);