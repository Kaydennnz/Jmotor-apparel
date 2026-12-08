<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Setting::query()->updateOrCreate(
            ['id' => 1],
            [
                'shop_name' => 'Jmotor Apparel',
                'contact_phone' => '09170000000',
                'address' => '123 Rider Ave, Quezon City, Metro Manila',
                'gcash_name' => 'Jmotor Apparel',
                'gcash_number' => '09170000000',
                'payment_cod_enabled' => true,
                'payment_gcash_enabled' => true,
                'payment_card_enabled' => true,
                'low_stock_threshold' => 5,
            ]
        );

        User::query()->updateOrCreate(
            ['phone' => '09000000001'],
            [
                'password_hash' => 'Admin@12345',
                'display_name' => 'Demo Admin',
                'role' => 'admin',
                'phone_verified' => true,
                'is_active' => true,
            ]
        );

        User::query()->updateOrCreate(
            ['phone' => '09000000002'],
            [
                'password_hash' => 'Staff@12345',
                'display_name' => 'Demo Staff',
                'role' => 'staff',
                'phone_verified' => true,
                'is_active' => true,
            ]
        );

        $categories = [
            1 => 'Gloves',
            2 => 'Long Sleeves',
            3 => 'T-Shirts',
            4 => 'Knee Guards',
            5 => 'Elbow Guards',
            6 => 'Stickers',
        ];
        foreach ($categories as $id => $name) {
            Category::query()->updateOrCreate(['id' => $id], ['name' => $name]);
        }

        $products = [
            [1, 1, 'Jmotor TrailGrip Riding Gloves', 'Breathable gloves with reinforced palms for daily rides and light trail use.'],
            [2, 1, 'Jmotor RoadShield Gloves', 'Abrasion-resistant road gloves with padded knuckles and a secure wrist closure.'],
            [3, 2, 'Jmotor Apex Moto Long Sleeve', 'Lightweight riding shirt with a comfortable, relaxed fit.'],
            [4, 2, 'Jmotor Enduro Line Long Sleeve', 'Durable long sleeve for trail days and everyday wear.'],
            [5, 3, 'Jmotor Garage Classic T-Shirt', 'Soft cotton crew-neck tee with a clean garage-inspired design.'],
            [6, 3, 'Jmotor Ride More T-Shirt', 'Everyday cotton tee for riders, available in two versatile colors.'],
            [7, 4, 'Jmotor TrailLock Knee Guards', 'Adjustable impact guards designed to stay in place on the trail.'],
            [8, 4, 'Jmotor RoadFlex Knee Guards', 'Lightweight knee protection with flexible, contoured shells.'],
            [9, 5, 'Jmotor TrailLock Elbow Guards', 'Adjustable elbow guards with a flexible shell for trail riding.'],
            [10, 5, 'Jmotor RoadFlex Elbow Guards', 'Low-profile elbow protection with comfortable, secure straps.'],
            [11, 6, 'Jmotor Racing Number Sticker Set', 'Water-resistant racing number decals for helmets and gear.'],
            [12, 6, 'Jmotor Moto Badge Sticker Pack', 'A set of durable Jmotor-inspired moto badge decals.'],
        ];
        foreach ($products as [$id, $catId, $name, $desc]) {
            Product::query()->updateOrCreate(
                ['id' => $id],
                ['category_id' => $catId, 'name' => $name, 'description' => $desc, 'is_active' => true]
            );
        }

        $variants = [
            [1, 'JM-GLV-TG-BLK-S', 'S', 'Black', 1290.00, 12],
            [1, 'JM-GLV-TG-BLK-M', 'M', 'Black', 1290.00, 18],
            [1, 'JM-GLV-TG-BLK-L', 'L', 'Black', 1290.00, 15],
            [1, 'JM-GLV-TG-BLK-XL', 'XL', 'Black', 1290.00, 8],
            [1, 'JM-GLV-TG-RED-S', 'S', 'Black/Red', 1290.00, 10],
            [1, 'JM-GLV-TG-RED-M', 'M', 'Black/Red', 1290.00, 20],
            [1, 'JM-GLV-TG-RED-L', 'L', 'Black/Red', 1290.00, 14],
            [1, 'JM-GLV-TG-RED-XL', 'XL', 'Black/Red', 1290.00, 6],
            [2, 'JM-GLV-RS-BLK-S', 'S', 'Black', 1590.00, 9],
            [2, 'JM-GLV-RS-BLK-M', 'M', 'Black', 1590.00, 16],
            [2, 'JM-GLV-RS-BLK-L', 'L', 'Black', 1590.00, 13],
            [2, 'JM-GLV-RS-BLK-XL', 'XL', 'Black', 1590.00, 7],
            [2, 'JM-GLV-RS-GRY-S', 'S', 'Black/Grey', 1590.00, 11],
            [2, 'JM-GLV-RS-GRY-M', 'M', 'Black/Grey', 1590.00, 19],
            [2, 'JM-GLV-RS-GRY-L', 'L', 'Black/Grey', 1590.00, 17],
            [2, 'JM-GLV-RS-GRY-XL', 'XL', 'Black/Grey', 1590.00, 5],
            [3, 'JM-LS-AP-BLK-S', 'S', 'Black', 890.00, 20],
            [3, 'JM-LS-AP-BLK-M', 'M', 'Black', 890.00, 24],
            [3, 'JM-LS-AP-BLK-L', 'L', 'Black', 890.00, 18],
            [3, 'JM-LS-AP-BLK-XL', 'XL', 'Black', 890.00, 10],
            [3, 'JM-LS-AP-WHT-S', 'S', 'White', 890.00, 16],
            [3, 'JM-LS-AP-WHT-M', 'M', 'White', 890.00, 22],
            [3, 'JM-LS-AP-WHT-L', 'L', 'White', 890.00, 13],
            [3, 'JM-LS-AP-WHT-XL', 'XL', 'White', 890.00, 7],
            [4, 'JM-LS-EL-NVY-S', 'S', 'Navy', 990.00, 12],
            [4, 'JM-LS-EL-NVY-M', 'M', 'Navy', 990.00, 21],
            [4, 'JM-LS-EL-NVY-L', 'L', 'Navy', 990.00, 17],
            [4, 'JM-LS-EL-NVY-XL', 'XL', 'Navy', 990.00, 9],
            [4, 'JM-LS-EL-GRN-S', 'S', 'Olive', 990.00, 15],
            [4, 'JM-LS-EL-GRN-M', 'M', 'Olive', 990.00, 23],
            [4, 'JM-LS-EL-GRN-L', 'L', 'Olive', 990.00, 14],
            [4, 'JM-LS-EL-GRN-XL', 'XL', 'Olive', 990.00, 6],
            [5, 'JM-TEE-GC-BLK-S', 'S', 'Black', 590.00, 25],
            [5, 'JM-TEE-GC-BLK-M', 'M', 'Black', 590.00, 28],
            [5, 'JM-TEE-GC-BLK-L', 'L', 'Black', 590.00, 20],
            [5, 'JM-TEE-GC-BLK-XL', 'XL', 'Black', 590.00, 11],
            [5, 'JM-TEE-GC-WHT-S', 'S', 'White', 590.00, 19],
            [5, 'JM-TEE-GC-WHT-M', 'M', 'White', 590.00, 26],
            [5, 'JM-TEE-GC-WHT-L', 'L', 'White', 590.00, 17],
            [5, 'JM-TEE-GC-WHT-XL', 'XL', 'White', 590.00, 8],
            [6, 'JM-TEE-RM-CHR-S', 'S', 'Charcoal', 650.00, 14],
            [6, 'JM-TEE-RM-CHR-M', 'M', 'Charcoal', 650.00, 22],
            [6, 'JM-TEE-RM-CHR-L', 'L', 'Charcoal', 650.00, 18],
            [6, 'JM-TEE-RM-CHR-XL', 'XL', 'Charcoal', 650.00, 9],
            [6, 'JM-TEE-RM-RED-S', 'S', 'Red', 650.00, 13],
            [6, 'JM-TEE-RM-RED-M', 'M', 'Red', 650.00, 24],
            [6, 'JM-TEE-RM-RED-L', 'L', 'Red', 650.00, 16],
            [6, 'JM-TEE-RM-RED-XL', 'XL', 'Red', 650.00, 7],
            [7, 'JM-KG-TL-BLK-S', 'S', 'Black', 1890.00, 10],
            [7, 'JM-KG-TL-BLK-M', 'M', 'Black', 1890.00, 18],
            [7, 'JM-KG-TL-BLK-L', 'L', 'Black', 1890.00, 12],
            [8, 'JM-KG-RF-BLK-S', 'S', 'Black', 1590.00, 15],
            [8, 'JM-KG-RF-BLK-M', 'M', 'Black', 1590.00, 22],
            [8, 'JM-KG-RF-BLK-L', 'L', 'Black', 1590.00, 11],
            [9, 'JM-EG-TL-BLK-S', 'S', 'Black', 1190.00, 9],
            [9, 'JM-EG-TL-BLK-M', 'M', 'Black', 1190.00, 16],
            [9, 'JM-EG-TL-BLK-L', 'L', 'Black', 1190.00, 13],
            [10, 'JM-EG-RF-BLK-S', 'S', 'Black', 990.00, 20],
            [10, 'JM-EG-RF-BLK-M', 'M', 'Black', 990.00, 24],
            [10, 'JM-EG-RF-BLK-L', 'L', 'Black', 990.00, 17],
            [11, 'JM-ST-RN-DEFAULT', 'One Size', 'Default', 250.00, 30],
            [12, 'JM-ST-MB-DEFAULT', 'One Size', 'Default', 320.00, 25],
        ];
        foreach ($variants as [$productId, $sku, $size, $color, $price, $stock]) {
            ProductVariant::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'product_id' => $productId,
                    'size' => $size,
                    'color' => $color,
                    'price' => $price,
                    'stock' => $stock,
                    'is_active' => true,
                ]
            );
        }
    }
}
