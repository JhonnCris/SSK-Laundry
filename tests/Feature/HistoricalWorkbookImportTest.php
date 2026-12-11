<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Services\HistoricalWorkbookReader;
use App\Services\HistoricalDailyLedgerParser;
use App\Services\NovemberWorkbookLayoutAdapter;
use App\Services\HistoricalWorkbookReconciler;
use App\Services\HistoricalFormulaAuditor;

it('defaults the historical workbook command to a dry run without changing operational records', function () {
    $before = [
        'transactions' => DB::table('laundry_transactions')->count(),
        'machine_uses' => DB::table('transaction_machines')->count(),
        'inventory_movements' => DB::table('inventory_adjustments')->count(),
        'attendance' => DB::table('staff_attendance')->count(),
        'notifications' => DB::table('notifications')->count(),
    ];

    $exitCode = Artisan::call('historical:import-workbook', [
        'workbook' => __DIR__.'/../Fixtures/missing-workbook.xlsx',
    ]);

    expect($exitCode)->not->toBe(0)
        ->and(Artisan::output())->toContain('Historical workbook migration is disabled for this release.')
        ->and(DB::table('laundry_transactions')->count())->toBe($before['transactions'])
        ->and(DB::table('transaction_machines')->count())->toBe($before['machine_uses'])
        ->and(DB::table('inventory_adjustments')->count())->toBe($before['inventory_movements'])
        ->and(DB::table('staff_attendance')->count())->toBe($before['attendance'])
        ->and(DB::table('notifications')->count())->toBe($before['notifications']);
});

it('rejects historical apply mode before accessing the workbook or application data', function () {
    $before = DB::table('laundry_transactions')->count();

    $exitCode = Artisan::call('historical:import-workbook', [
        'workbook' => __DIR__.'/../Fixtures/missing-workbook.xlsx',
        '--apply' => true,
    ]);

    expect($exitCode)->not->toBe(0)
        ->and(Artisan::output())->toContain('Historical workbook migration is disabled for this release.')
        ->and(DB::table('laundry_transactions')->count())->toBe($before);
});

it('reads required ledger sheet names from a synthetic xlsx archive', function () {
    $path = tempnam(sys_get_temp_dir(), 'historical-workbook-').'.xlsx';
    $archive = new \ZipArchive;
    $archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $archive->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook><sheets><sheet name="NOVEMBER-SELF SERVICE" sheetId="1"/><sheet name="NOVEMBER- DROP OFF" sheetId="2"/></sheets></workbook>');
    $archive->close();

    expect((new HistoricalWorkbookReader)->sheetNames($path))->toBe(['NOVEMBER-SELF SERVICE', 'NOVEMBER- DROP OFF']);
});

it('decodes shared strings formulas coordinates and merged cells from a synthetic worksheet', function () {
    $path = tempnam(sys_get_temp_dir(), 'historical-cells-').'.xlsx';
    $archive = new \ZipArchive;
    $archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $archive->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="NOVEMBER-SELF SERVICE" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $archive->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="worksheet"/></Relationships>');
    $archive->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Customer</t></si></sst>');
    $archive->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1"><v>70</v></c><c r="C1"><f>SUM(B1:B1)</f><v>70</v></c></row></sheetData><mergeCells><mergeCell ref="A1:A2"/></mergeCells></worksheet>');
    $archive->close();

    $sheet = (new HistoricalWorkbookReader)->worksheet($path, 'NOVEMBER-SELF SERVICE');

    expect($sheet['cells']['A1'])->toMatchArray(['value' => 'Customer', 'formula' => null])
        ->and($sheet['cells']['B1']['value'])->toBe(70.0)
        ->and($sheet['cells']['C1'])->toMatchArray(['value' => 70.0, 'formula' => 'SUM(B1:B1)'])
        ->and($sheet['merged_cells'])->toBe(['A1:A2']);
});

it('decodes 1900-system date-formatted numeric cells from worksheet styles', function () {
    $path = tempnam(sys_get_temp_dir(), 'historical-dates-').'.xlsx';
    $archive = new \ZipArchive;
    $archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $archive->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="NOVEMBER-SELF SERVICE" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $archive->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="worksheet"/></Relationships>');
    $archive->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>');
    $archive->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="C1" s="1"><v>46327</v></c></row></sheetData></worksheet>');
    $archive->close();

    $sheet = (new HistoricalWorkbookReader)->worksheet($path, 'NOVEMBER-SELF SERVICE');

    expect($sheet['cells']['C1']['value'])->toBe('2026-11-01');
});

it('parses synthetic daily blocks without confusing the recording staff and customer', function () {
    $parser = new HistoricalDailyLedgerParser;

    $result = $parser->parse([
        ['date' => '2026-11-01', 'staff' => 'Staff A', 'type' => 'self_service', 'rows' => [
            ['date' => '2026-11-02', 'customer' => 'Customer A', 'services' => [['name' => 'Wash', 'quantity' => 1, 'price' => 70]], 'products' => [['name' => 'Soap', 'quantity' => 2, 'price' => 5]], 'paid' => 80],
            ['customer' => '', 'services' => [], 'products' => [['name' => 'Soap', 'quantity' => 1, 'price' => 5]], 'paid' => 5],
        ]],
    ], ['staff a' => 7], ['soap' => 9]);

    expect($result['candidates'])->toHaveCount(2)
        ->and($result['candidates'][0])->toMatchArray(['transaction_date' => '2026-11-02', 'staff_id' => 7, 'customer_name' => 'Customer A', 'transaction_type' => 'self_service', 'total' => 80.0, 'payment_amount' => 80.0])
        ->and($result['candidates'][1])->toMatchArray(['staff_id' => 7, 'customer_name' => null, 'transaction_type' => 'product_only', 'total' => 5.0])
        ->and($result['rejected'])->toBe([]);
});

it('adapts the distinct November self-service and drop-off ledger layouts into daily blocks', function () {
    $adapter = new NovemberWorkbookLayoutAdapter;

    $selfServiceBlocks = $adapter->blocks([
        'cells' => [
            'BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '2026-11-01'],
            'C10' => ['value' => 'Staff A'], 'E10' => ['value' => 'Customer A'],
            'F10' => ['value' => 1], 'BG10' => ['value' => 70], 'BG11' => ['value' => 0],
        ],
    ], 'self_service');
    $dropOffBlocks = $adapter->blocks([
        'cells' => [
            'AC6' => ['value' => 'TOTAL'], 'C8' => ['value' => '2026-11-02'], 'C9' => ['value' => 'Staff B'],
            'E8' => ['value' => 'Customer B'], 'AC8' => ['value' => 90], 'AD8' => ['value' => 120],
            'AG8' => ['value' => 100], 'AI8' => ['value' => '2026-11-02'],
        ],
    ], 'drop_off');

    expect($selfServiceBlocks)->toMatchArray([[
        'date' => '2026-11-01', 'staff' => 'Staff A', 'type' => 'self_service', 'source_block' => 1, 'start_row' => 6, 'end_row' => 11, 'date_anchor_coordinate' => 'C7', 'source_date' => '2026-11-01', 'normalized_date' => '2026-11-01', 'date_correction_reason' => null,
        'rows' => [[
            'customer' => 'Customer A', 'services' => [['name' => 'Wash', 'quantity' => null, 'price' => null, 'charge' => 1.0, 'charge_coordinate' => 'F10', 'source_semantics' => 'client_confirmed_service_charge']],
            'products' => [], 'unclassified_source_items' => [], 'paid' => null, 'total' => 70.0, 'date' => '2026-11-01', 'source_date' => '2026-11-01', 'source_row' => 10, 'total_coordinate' => 'BG10', 'payment_coordinate' => null,
        ]],
    ]])
        ->and($dropOffBlocks)->toMatchArray([[
            'date' => '2026-11-02', 'staff' => 'Staff B', 'type' => 'drop_off', 'source_block' => 1, 'start_row' => 6, 'end_row' => 9, 'date_anchor_coordinate' => 'C8', 'source_date' => '2026-11-02', 'normalized_date' => '2026-11-02', 'date_correction_reason' => null,
            'rows' => [[
                'customer' => 'Customer B', 'services' => [], 'products' => [], 'unclassified_source_items' => [], 'paid' => 100.0,
                'total' => 120.0, 'date' => '2026-11-02', 'source_date' => '2026-11-02', 'source_row' => 8, 'total_coordinate' => 'AD8', 'payment_coordinate' => 'AG8',
                'business_cost' => 90.0, 'cost_coordinate' => 'AC8', 'selling_price_coordinate' => 'AD8',
                'source_business_amount' => 90, 'business_cost_formula' => null, 'business_cost_status' => 'client_confirmed_recorded_amount',
            ]],
        ]]);
});

it('separates drop-off cost from selling price and does not invent payment chronology or blank payments', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'AC6' => ['value' => 'TOTAL'], 'C8' => ['value' => '2026-11-02'],
        'AC8' => ['value' => 90], 'AD8' => ['value' => 120], 'AG8' => ['value' => 50],
        'AC9' => ['value' => 40], 'AD9' => ['value' => 60],
    ]], 'drop_off');
    $blocks[0]['worksheet'] = 'NOVEMBER- DROP OFF';
    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, [], []);

    expect($result['eligible'][0])->toMatchArray(['total' => 120.0, 'business_cost' => 90.0, 'drop_off_markup' => 30.0, 'cash_tendered' => 50.0, 'outstanding' => 70.0, 'payment_chronology' => 'unknown', 'verified_retrieval_payment' => null])
        ->and($result['eligible'][1])->toMatchArray(['total' => 60.0, 'business_cost' => 40.0, 'cash_tendered' => null, 'paid' => null, 'outstanding' => null])
        ->and($result['summary']['payments'])->toMatchArray(['collected' => null, 'outstanding' => null, 'retrieval_collections' => null]);
});

it('retains service charges and separates confirmed unit prices from uncertain formula quantities', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '2026-11-01'],
        'H5' => ['value' => 'Soap'], 'L5' => ['value' => 'Other'],
        'F10' => ['value' => 65], 'G10' => ['value' => 50],
        'H10' => ['value' => 56], 'I10' => ['value' => 14], 'J10' => ['value' => 4],
        'L10' => ['value' => 30], 'M10' => ['value' => 10], 'N10' => ['value' => 4, 'formula' => '+L10/M10'],
        'BG10' => ['value' => 201],
    ]], 'self_service');

    $row = $blocks[0]['rows'][0];
    expect($row['services'])->toMatchArray([
        ['name' => 'Wash', 'charge' => 65.0, 'quantity' => null, 'price' => null, 'charge_coordinate' => 'F10', 'source_semantics' => 'client_confirmed_service_charge'],
        ['name' => 'Dry', 'charge' => 50.0, 'quantity' => null, 'price' => null, 'charge_coordinate' => 'G10', 'source_semantics' => 'client_confirmed_service_charge'],
    ])
        ->and($row['products'][0])->toMatchArray(['name' => 'Soap', 'line_total' => 224.0, 'price' => 56.0, 'quantity' => 4.0, 'amount_coordinate' => 'H10', 'quantity_formula' => null, 'line_pricing_status' => 'direct_source_client_confirmed_semantics'])
        ->and($row['products'][1])->toMatchArray(['name' => 'Other', 'line_total' => null, 'source_amount' => 30, 'price' => 30.0, 'quantity' => null, 'line_pricing_status' => 'quantity_formula_requires_review']);
});

it('classifies bags as customer sales and quarantines them without a verified catalog mapping', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '2026-11-01'],
        'W5' => ['value' => 'Bag'], 'W10' => ['value' => 10], 'X10' => ['value' => 5],
        'Y10' => ['value' => 2, 'formula' => '+W10/X10'], 'BG10' => ['value' => 50],
    ]], 'self_service');
    $blocks[0]['worksheet'] = 'NOVEMBER-SELF SERVICE';
    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, [], []);

    expect($result['eligible'])->toHaveCount(0)
        ->and($result['quarantined'])->toHaveCount(1)
        ->and($result['quarantined'][0]['reason'])->toBe('unmapped_product')
        ->and($result['quarantined'][0]['product_source_lines'][0])->toMatchArray(['name' => 'Bag', 'amount_coordinate' => 'W10', 'line_total' => null, 'price' => 10.0, 'sale_classification' => 'client_confirmed_customer_sale']);
});

it('preserves recorded totals without adding separately sold products again in either worksheet', function () {
    $adapter = new NovemberWorkbookLayoutAdapter;
    $blocks = [];
    foreach (['self_service' => 'NOVEMBER-SELF SERVICE', 'drop_off' => 'NOVEMBER- DROP OFF'] as $type => $sheet) {
        $cells = $type === 'self_service'
            ? ['BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '2026-11-01'], 'W5' => ['value' => 'Bag'], 'W10' => ['value' => 5], 'Y10' => ['value' => 2], 'BG10' => ['value' => 110]]
            : ['AC6' => ['value' => 'TOTAL'], 'C8' => ['value' => '2026-11-02'], 'T5' => ['value' => 'Bag'], 'T8' => ['value' => 5], 'V8' => ['value' => 2], 'AC8' => ['value' => 80, 'formula' => '+F8+T8'], 'AD8' => ['value' => 110]];
        $block = $adapter->blocks(['cells' => $cells], $type)[0];
        $block['worksheet'] = $sheet;
        $blocks[] = $block;
    }

    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, [], ['bag' => 7]);

    expect($result['eligible'])->toHaveCount(2)
        ->and($result['eligible'][0]['total'])->toBe(110.0)
        ->and($result['eligible'][1]['total'])->toBe(110.0)
        ->and($result['eligible'][0]['products'][0])->toMatchArray(['price' => 5.0, 'quantity' => 2.0, 'line_total' => 10.0, 'sale_classification' => 'client_confirmed_customer_sale'])
        ->and($result['eligible'][1])->toMatchArray(['business_cost' => null, 'source_business_amount' => 80, 'business_cost_status' => 'formula_requires_review', 'drop_off_markup' => null]);
});

it('applies the explicit L175 price confirmation without trusting other calculated quantities', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'AC173' => ['value' => 'TOTAL'], 'C175' => ['value' => '2026-11-01'],
        'L172' => ['value' => 'Soap'], 'AC175' => ['value' => 100], 'AD175' => ['value' => 224],
        'L175' => ['value' => 56], 'M175' => ['value' => 14], 'N175' => ['value' => 4, 'formula' => '+L175/M175'],
    ]], 'drop_off');

    expect($blocks[0]['rows'][0]['products'][0])->toMatchArray(['price' => 56.0, 'quantity' => 4.0, 'line_total' => 224.0, 'line_pricing_status' => 'client_confirmed_cell']);
});

it('reconciles mapped November candidates while quarantining unmapped and out-of-period rows', function () {
    $result = (new HistoricalWorkbookReconciler)->reconcile([
        ['date' => '2026-11-01', 'staff' => 'Staff A', 'type' => 'self_service', 'rows' => [
            ['source_row' => 10, 'customer' => 'Customer A', 'services' => [['name' => 'Wash', 'quantity' => 1, 'price' => 70]], 'products' => [['name' => 'Soap', 'quantity' => 2, 'price' => 5]], 'total' => 80, 'paid' => 80],
        ]],
        ['date' => '2026-11-02', 'staff' => 'Staff A', 'type' => 'drop_off', 'rows' => [
            ['source_row' => 8, 'customer' => 'Customer B', 'services' => [['name' => 'Wash', 'quantity' => 1, 'price' => 70]], 'products' => [], 'total' => 100, 'paid' => 60],
        ]],
        ['date' => '2026-12-01', 'staff' => 'Staff A', 'type' => 'self_service', 'rows' => [
            ['source_row' => 10, 'customer' => 'Template', 'services' => [['name' => 'Wash', 'quantity' => 1, 'price' => 70]], 'products' => [], 'total' => 70, 'paid' => 70],
        ]],
        ['date' => '2026-11-03', 'staff' => 'Unknown', 'type' => 'self_service', 'rows' => [
            ['source_row' => 10, 'customer' => 'Customer C', 'services' => [['name' => 'Wash', 'quantity' => 1, 'price' => 70]], 'products' => [], 'total' => 70, 'paid' => 70],
        ]],
    ], ['staff a' => 7], ['soap' => 9]);

    expect($result['summary'])->toMatchArray([
        'valid_candidates' => 3, 'eligible_import_candidates' => 3, 'unresolved_staff_candidates' => 1, 'excluded_blocks' => 1, 'quarantined_rows' => 0,
        'sales' => ['self_service' => 150.0, 'drop_off' => 100.0, 'product_only' => 0.0, 'total' => 250.0],
        'payments' => ['collected' => 210.0, 'outstanding' => 40.0, 'retrieval_collections' => null],
        'drop_off_markup' => null,
    ])
        ->and($result['eligible'][2])->toMatchArray(['staff_resolved' => false, 'historical_staff_name' => 'Unknown'])
        ->and($result['eligible'][0]['source'])->toMatchArray(['block' => 0, 'row' => 10, 'normalized_date' => '2026-11-01'])
        ->and($result['eligible'][0]['products'][0])->toMatchArray(['source_name' => 'Soap', 'normalized_name' => 'soap', 'catalog_id' => 9]);
});

it('matches only uniquely normalized product labels without changing staff attribution', function () {
    $blocks = [[
        'date' => '2026-11-01',
        'staff' => 'Staff A',
        'type' => 'self_service',
        'rows' => [
            ['services' => [], 'products' => [['name' => 'Ariel', 'quantity' => 1, 'price' => 5]], 'total' => 5, 'paid' => 5],
            ['services' => [], 'products' => [['name' => 'Downy-Fresh', 'quantity' => 1, 'price' => 5]], 'total' => 5, 'paid' => 5],
            ['services' => [], 'products' => [['name' => 'Shared Label', 'quantity' => 1, 'price' => 5]], 'total' => 5, 'paid' => 5],
            ['services' => [], 'products' => [['name' => 'Unknown', 'quantity' => 1, 'price' => 5]], 'total' => 5, 'paid' => 5],
        ],
    ]];

    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, ['staff a' => 7], [
        'ariel' => 1,
        'downyfresh' => 2,
    ]);

    expect($result['eligible'])->toHaveCount(2)
        ->and($result['eligible'][0])->toMatchArray(['staff_resolved' => true, 'historical_staff_name' => 'Staff A'])
        ->and($result['eligible'][1]['transaction_type'])->toBe('product_only')
        ->and(array_column($result['quarantined'], 'reason'))->toBe(['unmapped_product', 'unmapped_product']);
});

it('applies the confirmed recorder only to the five specified drop-off source rows', function () {
    $row = fn (int $number): array => ['source_row' => $number, 'services' => [], 'products' => [], 'total' => 20, 'paid' => 20];
    $blocks = [
        ['worksheet' => 'NOVEMBER- DROP OFF', 'date_anchor_coordinate' => 'C406', 'date' => '2026-11-13', 'staff' => null, 'type' => 'drop_off', 'rows' => array_map($row, range(405, 411))],
        ['worksheet' => 'NOVEMBER-SELF SERVICE', 'date_anchor_coordinate' => 'C406', 'date' => '2026-11-13', 'staff' => null, 'type' => 'self_service', 'rows' => [$row(406)]],
        ['worksheet' => 'NOVEMBER- DROP OFF', 'date_anchor_coordinate' => 'C406', 'date' => '2026-11-13', 'staff' => 'Source recorder', 'type' => 'drop_off', 'rows' => [$row(406)]],
    ];

    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, [], []);

    expect(array_column($result['eligible'], 'historical_staff_name'))->toBe([null, 'Jocelyn', 'Jocelyn', 'Jocelyn', 'Jocelyn', 'Jocelyn', null, null, 'Source recorder'])
        ->and($result['eligible'][1]['source']['staff_attribution_provenance'])->toBe('client_confirmed')
        ->and($result['eligible'][1]['staff_resolved'])->toBeFalse()
        ->and($result['eligible'][0]['source'])->not->toHaveKey('staff_attribution_provenance');

    $blocks[0]['rows'][1]['unclassified_source_items'] = [['name' => 'Bag']];
    $quarantined = (new HistoricalWorkbookReconciler)->reconcile([$blocks[0]], [], []);
    expect($quarantined['quarantined'][0])->toMatchArray(['row' => 406, 'historical_staff_name' => 'Jocelyn', 'staff_attribution_provenance' => 'client_confirmed']);
});

it('inherits an unambiguous month-first November section date and treats excess tender as change', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks([
        'cells' => [
            'BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '11/13/2026'],
            'C10' => ['value' => 'Staff A'], 'E10' => ['value' => 'Customer A'],
            'F10' => ['value' => 1], 'BG10' => ['value' => 70],
            'F11' => ['value' => 1], 'BG11' => ['value' => 70],
        ],
    ], 'self_service');
    $blocks[0]['rows'][0]['paid'] = 100.0;

    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, ['staff a' => 7], []);

    expect($blocks[0])->toMatchArray(['source_date' => '11/13/2026', 'normalized_date' => '2026-11-13'])
        ->and(array_column($blocks[0]['rows'], 'date'))->toBe(['2026-11-13', '2026-11-13'])
        ->and($result['eligible'])->toHaveCount(2)
        ->and($result['eligible'][0])->toMatchArray([
            'cash_tendered' => 100.0,
            'change' => 30.0,
            'actual_collected' => 70.0,
            'outstanding' => 0.0,
        ]);
});

it('audits supported cached sum formulas without exposing source values', function () {
    $result = (new HistoricalFormulaAuditor)->audit([
        'cells' => [
            'A1' => ['value' => 40.0, 'formula' => null], 'A2' => ['value' => 60.0, 'formula' => null],
            'A3' => ['value' => 100.0, 'formula' => 'SUM(A1:A2)'], 'A4' => ['value' => 90.0, 'formula' => 'SUM(A1:A2)'],
        ],
    ]);

    expect($result)->toMatchArray(['formula_cells' => 2, 'checked_sums' => 2, 'discrepancies' => 1]);
});

it('excludes only the confirmed December section and preserves its source date', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'AC996' => ['value' => 'TOTAL'], 'C996' => ['value' => '11/31/2026'],
        'AC998' => ['value' => 100], 'AG998' => ['value' => 100],
    ]], 'drop_off');

    expect($blocks[0])->toMatchArray(['source_date' => '11/31/2026', 'normalized_date' => '2026-12-01', 'date_correction_reason' => 'client_confirmed'])
        ->and((new HistoricalWorkbookReconciler)->reconcile($blocks, [], [])['summary'])->toMatchArray(['valid_candidates' => 0, 'excluded_blocks' => 1]);
});

it('preserves labeled section summaries without excluding individual sum formulas', function () {
    $blocks = (new NovemberWorkbookLayoutAdapter)->blocks(['cells' => [
        'BG6' => ['value' => 'TOTAL'], 'C7' => ['value' => '2026-11-01'],
        'C10' => ['value' => 'Staff A'], 'E10' => ['value' => 'Customer A'], 'BG10' => ['value' => 70, 'formula' => 'SUM(F10:G10)'],
        'E11' => ['value' => 'Customer B'], 'BG11' => ['value' => 30, 'formula' => 'SUM(BG10:BG10)'],
        'E12' => ['value' => 'TOTAL SELF SERVICE'], 'BG12' => ['value' => 100, 'formula' => 'SUM(BG10:BG11)'],
    ]], 'self_service');
    $blocks[0]['worksheet'] = 'NOVEMBER-SELF SERVICE';
    $result = (new HistoricalWorkbookReconciler)->reconcile($blocks, ['staff a' => 1], []);

    expect($result['eligible'])->toHaveCount(2)
        ->and($result['eligible'][0]['historical_staff_name'])->toBe('Staff A')
        ->and($result['financialSummaries'])->toHaveCount(1)
        ->and($result['financialSummaries'][0])->toMatchArray([
            'worksheet' => 'NOVEMBER-SELF SERVICE', 'source_row' => 12, 'total_coordinate' => 'BG12',
            'formula' => 'SUM(BG10:BG11)', 'referenced_range' => 'BG10:BG11', 'cached_amount' => 100.0,
            'label_coordinate' => 'E12', 'exclusion_reason' => 'financial_summary_not_transaction',
        ]);
});
