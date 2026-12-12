<?php
/**
 * Dizoora ERP - Product report definitions
 *
 * One place for the report key, name, description and filters. The report
 * library and the report page both read this list.
 */

function product_report_definitions(): array
{
    return [
        'sales_summary' => [
            'group' => 'Sales',
            'title' => 'Sales Summary',
            'desc' => 'Daily sales, tax, receipts and balance for a date range.',
            'filters' => ['from', 'to'],
        ],
        'sales_product' => [
            'group' => 'Sales',
            'title' => 'Sales by Product',
            'desc' => 'Quantity sold, sales value, cost and profit for each product.',
            'filters' => ['from', 'to', 'category'],
        ],
        'sales_customer' => [
            'group' => 'Sales',
            'title' => 'Sales by Customer',
            'desc' => 'Invoices, sales, receipts, returns and balance for each customer.',
            'filters' => ['from', 'to', 'customer'],
        ],
        'receivables' => [
            'group' => 'Sales',
            'title' => 'Receivables Ageing',
            'desc' => 'Open customer invoices by age as of a date.',
            'filters' => ['as_of', 'customer', 'age'],
        ],
        'payments' => [
            'group' => 'Sales',
            'title' => 'Payments Register',
            'desc' => 'Money received from customers and paid to suppliers.',
            'filters' => ['from', 'to', 'direction'],
        ],
        'purchases_summary' => [
            'group' => 'Purchases',
            'title' => 'Purchase Register',
            'desc' => 'Purchase orders, supplier, status, paid amount and balance.',
            'filters' => ['from', 'to', 'supplier', 'status'],
        ],
        'purchase_product' => [
            'group' => 'Purchases',
            'title' => 'Purchases by Product',
            'desc' => 'Quantity bought and cost for each product.',
            'filters' => ['from', 'to', 'category'],
        ],
        'profit' => [
            'group' => 'Finance',
            'title' => 'Profit and Loss',
            'desc' => 'Revenue, returns, cost of goods, expenses and net profit.',
            'filters' => ['from', 'to'],
        ],
        'stock' => [
            'group' => 'Inventory',
            'title' => 'Stock Valuation',
            'desc' => 'Quantity on hand, cost value and selling value by product.',
            'filters' => ['category', 'stock_status'],
        ],
        'low_stock' => [
            'group' => 'Inventory',
            'title' => 'Low Stock and Reorder',
            'desc' => 'Products at or below their minimum level.',
            'filters' => [],
        ],
    ];
}

/** Report list grouped by section, in a fixed order. */
function product_report_groups(): array
{
    $order = ['Sales', 'Purchases', 'Finance', 'Inventory'];
    $groups = [];
    foreach (product_report_definitions() as $key => $report) {
        $report['key'] = $key;
        $groups[$report['group']][$key] = $report;
    }
    $sorted = [];
    foreach ($order as $name) {
        if (!empty($groups[$name])) {
            $sorted[$name] = $groups[$name];
        }
    }
    return $sorted;
}
