<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeptemberWorkbookCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $products = [
            ['name' => 'Ariel', 'aliases' => ['Ariel Sachet'], 'category' => 'Detergent', 'unit' => 'sachet', 'price' => 10],
            ['name' => 'Downy', 'aliases' => ['Downy Sachet'], 'category' => 'Detergent', 'unit' => 'sachet', 'price' => 14],
            ['name' => 'Zonrox', 'aliases' => [], 'category' => 'Detergent', 'unit' => 'piece', 'price' => 8],
            ['name' => 'Zonrox ColorSafe', 'aliases' => [], 'category' => 'Detergent', 'unit' => 'bottle', 'price' => 10],
            ['name' => 'Zonrox big bottle', 'aliases' => [], 'category' => 'Detergent', 'unit' => 'bottle', 'price' => 38],
            ['name' => 'Supot - transparent', 'aliases' => [], 'category' => 'Supply', 'unit' => 'piece', 'price' => 4],
            ['name' => 'Supot - blue', 'aliases' => [], 'category' => 'Supply', 'unit' => 'piece', 'price' => 14],
            ['name' => 'Water Big', 'aliases' => ['Water big'], 'category' => 'Snack/Drink', 'unit' => 'bottle', 'price' => 30],
            ['name' => 'Water', 'aliases' => [], 'category' => 'Snack/Drink', 'unit' => 'bottle', 'price' => 20],
        ];

        foreach ($products as $product) {
            $names = array_merge([$product['name']], $product['aliases']);
            if (DB::table('inventory_items')->whereIn('name', $names)->exists()) {
                continue;
            }

            DB::table('inventory_categories')->insertOrIgnore([
                'name' => $product['category'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $categoryId = DB::table('inventory_categories')->where('name', $product['category'])->value('id');

            DB::table('inventory_items')->insert([
                'inventory_category_id' => $categoryId,
                'name' => $product['name'],
                'unit' => $product['unit'],
                'unit_price' => $product['price'],
                'quantity_on_hand' => 0,
                'low_stock_threshold' => 5,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
