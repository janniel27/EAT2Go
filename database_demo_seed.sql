-- Optional local-only starter content. Never import this into production.
INSERT IGNORE INTO restaurant (restaurant_id, restaurant_name, address, description, status)
VALUES (1, 'EAT2Go Demo Kitchen', 'Lianga, Surigao del Sur', 'Sample restaurant for local development.', 'Open');
INSERT IGNORE INTO category (category_id, category_name, description) VALUES
(1,'Meals','Rice meals and filling favorites'),(2,'Snacks','Quick bites and shareable snacks'),(3,'Drinks','Cold and hot beverages'),(4,'Desserts','Sweet treats');
INSERT IGNORE INTO product (product_id, restaurant_id, category_id, name, description, price, image, status) VALUES
(1,1,1,'Cheesy Fries','Crispy fries with cheese sauce.',49.00,'uploads/product_media/product_1_cheesy-fries.png','Available'),
(2,1,1,'Cheesy Lava Burger','Burger with a rich cheese filling.',129.00,'uploads/product_media/product_1_cheesy-lava-burger.png','Available'),
(3,1,3,'Caramel Frappuccino','Chilled caramel coffee drink.',99.00,'uploads/product_media/product_1_caramel-frappuccino.png','Available'),
(4,1,2,'Shawarma Wrap','Savory wrap with fresh toppings.',89.00,'uploads/product_media/product_1_shawarma-wrap.png','Available');
