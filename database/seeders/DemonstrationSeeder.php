<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemonstrationSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Demonstration data requires an isolated in-memory test database.');
        }
        $now = now();

        // No well-known passwords: use SEED_*_PASSWORD from the environment, or a random one shown once.
        $staffPassword = env('SEED_STAFF_PASSWORD') ?: Str::password(16);
        $adminPassword = env('SEED_ADMIN_PASSWORD') ?: Str::password(16);
        if (! env('SEED_STAFF_PASSWORD') || ! env('SEED_ADMIN_PASSWORD')) {
            $this->command?->warn('Generated seed passwords (shown once): staff='.$staffPassword.' admin='.$adminPassword);
        }

        // ── Login accounts (users.role drives Admin vs Staff UI) ──────────────
        // Staff → /dashboard (operations)
        User::factory()->create([
            'name' => 'SSK Staff',
            'email' => 'staff@ssklabadami.test',
            'password' => $staffPassword,
            'role' => 'staff',
            'email_verified_at' => $now,
        ]);

        // Admin → /admin (Dashboard + Sales & Summary)
        User::factory()->create([
            'name' => 'SSK Admin',
            'email' => 'admin@ssklabadami.test',
            'password' => $adminPassword,
            'role' => 'admin',
            'email_verified_at' => $now,
        ]);

        // ── Staff table (operations employee record) ─────────────────────────
        $staffId = DB::table('staff')->insertGetId([
            'name' => 'SSK Staff',
            'email' => 'staff@ssklabadami.test',
            'password' => Hash::make($staffPassword),
            'role' => 'staff',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ── Customers ────────────────────────────────────────────────────────
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Ana Cruz',
            'contact_number' => '09171234567',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('customers')->insert([
            'name' => 'John Reyes',
            'contact_number' => '09181234567',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ── Basket tags #001–#020 ─────────────────────────────────────────────
        foreach (range(1, 20) as $number) {
            DB::table('basket_tags')->insert([
                'code' => '#'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
                'status' => $number === 14 ? 'in_use' : 'available',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // ── Garment types ────────────────────────────────────────────────────
        DB::table('garment_types')->insert(
            collect(['Shirt', 'Shorts', 'Pants', 'Beddings'])
                ->map(fn (string $name) => [
                    'name' => $name,
                    'is_custom' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all()
        );

        // ── Services (flat base prices for drop-off packages) ─────────────────
        DB::table('services')->insertOrIgnore(
            collect([
                ['Wash Only', 70, 25],
                ['Dry Only', 60, 20],
                ['Wash with Dry', 120, 40],
            ])->map(fn (array $service) => [
                'name' => $service[0],
                'base_price' => $service[1],
                'rate_per_kg' => $service[2],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all()
        );

        // ── Machines ─────────────────────────────────────────────────────────
        DB::table('machines')->insert([
            [
                'name' => 'Washer 1',
                'type' => 'washer',
                'status' => 'in_use',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Washer 2',
                'type' => 'washer',
                'status' => 'available',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Dryer 1',
                'type' => 'dryer',
                'status' => 'available',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // ── Inventory categories & items ─────────────────────────────────────
        DB::table('inventory_categories')->insertOrIgnore(
            collect(['Detergent', 'Consumable', 'Snack/Drink', 'Supply'])
                ->map(fn (string $name) => [
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all()
        );

        $categories = DB::table('inventory_categories')->pluck('id', 'name');

        $products = [
            ['name' => 'Ariel', 'category' => 'Detergent', 'unit' => 'sachet', 'price' => 10, 'quantity' => 25],
            ['name' => 'Downy', 'category' => 'Detergent', 'unit' => 'sachet', 'price' => 14, 'quantity' => 4],
            ['name' => 'Zonrox', 'category' => 'Detergent', 'unit' => 'piece', 'price' => 8, 'quantity' => 0],
            ['name' => 'Zonrox big bottle', 'category' => 'Detergent', 'unit' => 'bottle', 'price' => 38, 'quantity' => 0],
            ['name' => 'Supot - transparent', 'category' => 'Supply', 'unit' => 'piece', 'price' => 4, 'quantity' => 0],
            ['name' => 'Supot - blue', 'category' => 'Supply', 'unit' => 'piece', 'price' => 14, 'quantity' => 0],
        ];

        foreach ($products as $product) {
            DB::table('inventory_items')->updateOrInsert(
                ['name' => $product['name']],
                [
                    'inventory_category_id' => $categories[$product['category']],
                    'unit' => $product['unit'],
                    'unit_price' => $product['price'],
                    'quantity_on_hand' => $product['quantity'],
                    'low_stock_threshold' => 5,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        // ── Sample machine time slot + laundry transaction ───────────────────
        $machineId = DB::table('machines')->where('name', 'Washer 1')->value('id');

        $slotId = DB::table('machine_time_slots')->insertGetId([
            'machine_id' => $machineId,
            'slot_date' => today(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'is_booked' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $transactionId = DB::table('laundry_transactions')->insertGetId([
            'customer_id' => $customerId,
            'basket_tag_id' => DB::table('basket_tags')->where('code', '#014')->value('id'),
            'machine_id' => $machineId,
            'machine_time_slot_id' => $slotId,
            'service_id' => DB::table('services')->where('name', 'Wash with Dry')->value('id'),
            'detergent_item_id' => DB::table('inventory_items')->where('name', 'Downy')->value('id'),
            'handled_by' => $staffId,
            'transaction_type' => 'drop_off',
            'status' => 'processing',
            'payment_status' => 'paid',
            'subtotal' => 120,
            'total_amount' => 130,
            'notes' => 'Separate light-colored garments.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('transaction_garments')->insert([
            'laundry_transaction_id' => $transactionId,
            'garment_type_id' => DB::table('garment_types')->where('name', 'Shirt')->value('id'),
            'quantity' => 14,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $arielId = DB::table('inventory_items')->where('name', 'Ariel')->value('id');

        DB::table('transaction_items')->insert([
            'laundry_transaction_id' => $transactionId,
            'inventory_item_id' => $arielId,
            'quantity' => 1,
            'unit_price' => 10,
            'line_total' => 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('transaction_status_logs')->insert([
            'laundry_transaction_id' => $transactionId,
            'status' => 'processing',
            'changed_by' => $staffId,
            'changed_at' => $now,
        ]);

        // ── Finance ──────────────────────────────────────────────────────────
        DB::table('finance_transactions')->insert([
            [
                'type' => 'income',
                'description' => 'Laundry order #014',
                'amount' => 150,
                'staff_id' => $staffId,
                'laundry_transaction_id' => $transactionId,
                'transaction_date' => today(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'description' => 'Laundry supplies',
                'amount' => 650,
                'staff_id' => $staffId,
                'laundry_transaction_id' => null,
                'transaction_date' => today(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // ── Attendance + notification ────────────────────────────────────────
        DB::table('staff_attendance')->insert([
            'staff_id' => $staffId,
            'clock_in' => now()->setTime(8, 0),
            'work_date' => today(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('notifications')->insert([
            'type' => 'low_stock',
            'message' => 'Downy is low on stock.',
            'notifiable_type' => 'App\\Models\\InventoryItem',
            'notifiable_id' => DB::table('inventory_items')->where('name', 'Downy')->value('id'),
            'is_read' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
