<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Simple masters — one table (masters), one screen (masters.php).
 * Add a master = add one entry here. No new table, API or page needed.
 *
 *   'key' => [
 *       'label'  => shown in the tabs (plural),
 *       'singular' => used in "Add …" / "Edit …" (Category, not "Categorie"),
 *       'prefix' => auto code prefix (empty = no code column),
 *       'fields' => extra fields stored as JSON in masters.extra:
 *                   ['name' => .., 'label' => .., 'type' => text|number|select, 'options' => [...], 'required' => bool]
 *   ]
 * =====================================================================
 */
function master_types(): array
{
    return [
        'unit' => [
            'label' => 'Units',
            'singular' => 'Unit',
            'prefix' => '',
            'fields' => [
                ['name' => 'short_name', 'label' => 'Short name', 'type' => 'text', 'required' => true],
                ['name' => 'decimals', 'label' => 'Decimal places', 'type' => 'number'],
            ],
        ],
        'category' => [
            'label' => 'Categories',
            'singular' => 'Category',
            'prefix' => 'CAT',
            'fields' => [],
        ],
        'brand' => [
            'label' => 'Brands',
            'singular' => 'Brand',
            'prefix' => 'BRD',
            'fields' => [],
        ],
        'payment_mode' => [
            'label' => 'Payment modes',
            'singular' => 'Payment mode',
            'prefix' => '',
            'fields' => [
                ['name' => 'kind', 'label' => 'Kind', 'type' => 'select', 'options' => ['Cash', 'Bank', 'UPI', 'Card', 'Credit'], 'required' => true],
            ],
        ],
        'expense_type' => [
            'label' => 'Expense types',
            'singular' => 'Expense type',
            'prefix' => 'EXP',
            'fields' => [],
        ],
    ];
}

function master_type_or_fail(string $type): array
{
    $types = master_types();
    if (!isset($types[$type])) {
        json_error('Unknown master type.', 422);
    }
    return $types[$type];
}

/* Document number series shown in Settings → Numbering. Use with next_document_number($branchId, 'invoice'). */
function number_series_types(): array
{
    return [
        'invoice' => ['label' => 'Sales invoice', 'prefix' => 'INV'],
        'receipt' => ['label' => 'Receipt', 'prefix' => 'RCT'],
        'purchase' => ['label' => 'Purchase', 'prefix' => 'PUR'],
    ];
}
