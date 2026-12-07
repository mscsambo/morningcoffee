INSERT INTO menu_categories (slug,name_en,name_km,is_drink) VALUES
    ('coffee', 'Coffee', 'កាហ្វេ', 1),
    ('tea', 'Tea', 'តែ', 1),
    ('bakes', 'Bakery', 'នំ', 0),
    ('water', 'Water', 'ទឹក', 1);
--> statement-breakpoint
INSERT INTO serving_options (slug,name_en,name_km) VALUES
    ('iced', 'Iced', 'ត្រជាក់'),
    ('hot', 'Hot', 'ក្តៅ');
--> statement-breakpoint
INSERT INTO menu_items (id,name_en,name_km,category,temperature,price_cents,small_price_cents,large_price_cents,sample_image,active) VALUES
    (1, 'Palm Sugar Latte', 'ឡាតេស្ករត្នោត', 'coffee', 'iced', 225, 125, 375, 'coffee-0.webp', 1),
    (2, 'Iced Americano', 'អាមេរិកាណូទឹកកក', 'coffee', 'iced', 200, NULL, NULL, 'coffee-1.webp', 1),
    (3, 'Flat White', 'ហ្វ្លាតវ៉ាយ', 'coffee', 'hot', 275, NULL, NULL, 'coffee-2.webp', 1),
    (4, 'Butter Croissant', 'គ្រួសង់ប៊ឺ', 'bakes', NULL, 200, NULL, NULL, 'coffee-3.webp', 1),
    (5, 'Iced Matcha Latte', 'ម៉ាត់ឆាឡាតេទឹកកក', 'tea', 'iced', 350, NULL, NULL, 'coffee-4.webp', 1),
    (6, 'Chocolate Cookie', 'ខូគីសូកូឡា', 'bakes', NULL, 150, NULL, NULL, 'coffee-5.webp', 1);
