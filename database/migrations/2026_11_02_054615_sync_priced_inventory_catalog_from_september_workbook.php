<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // September workbook values are optional setup data, not a business-data migration.
        // See SeptemberWorkbookCatalogSeeder for deliberate, non-overwriting initialization.
    }

    public function down(): void
    {
        // Catalog data is never changed by this migration.
    }
};
