<?php
/**
 * Dizoora ERP - Service report definitions
 */

function service_report_definitions(): array
{
    return [
        'invoice_register' => [
            'group' => 'Billing',
            'title' => 'Invoice Register',
            'desc' => 'Every service invoice with amount, paid amount and balance.',
            'filters' => ['from', 'to', 'customer', 'status'],
            'status_options' => ['Unpaid', 'Partially Paid', 'Paid'],
        ],
        'service_revenue' => [
            'group' => 'Billing',
            'title' => 'Service Revenue',
            'desc' => 'Orders, quantity and revenue for each service.',
            'filters' => ['from', 'to'],
        ],
        'customer_billing' => [
            'group' => 'Billing',
            'title' => 'Customer Billing',
            'desc' => 'Invoices, billed amount, receipts and balance for each customer.',
            'filters' => ['from', 'to', 'customer'],
        ],
        'receivables' => [
            'group' => 'Billing',
            'title' => 'Receivables Ageing',
            'desc' => 'Open service invoices by due date and age.',
            'filters' => ['as_of', 'customer', 'age'],
        ],
        'profit' => [
            'group' => 'Finance',
            'title' => 'Profit and Loss',
            'desc' => 'Revenue, credit notes, expenses and net profit.',
            'filters' => ['from', 'to'],
        ],
        'expenses' => [
            'group' => 'Finance',
            'title' => 'Expense Register',
            'desc' => 'Expenses by category with a full line list.',
            'filters' => ['from', 'to', 'category'],
        ],
        'service_orders' => [
            'group' => 'Operations',
            'title' => 'Service Orders',
            'desc' => 'Job orders with status, payment status and value.',
            'filters' => ['from', 'to', 'customer', 'status'],
            'status_options' => ['Pending', 'In Progress', 'Completed', 'Cancelled'],
        ],
    ];
}

function service_report_groups(): array
{
    $order = ['Billing', 'Finance', 'Operations'];
    $groups = [];
    foreach (service_report_definitions() as $key => $report) {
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
