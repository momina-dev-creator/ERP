<?php
/**
 * Dizoora ERP - Documentation
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$businessType = $_SESSION['business_type'] ?? 'product';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php platform_nav('docs'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Documentation</h1>
        <p class="page-subtitle">How the workspace runs, from the invoice to the books</p>
    </div>
    <div class="btn-row">
        <a href="index.php" class="btn btn-secondary">Platform Overview</a>
    </div>
</div>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading">Sales Flow</h3>
        <ol style="margin:10px 0 0;padding-left:18px;font-size:.85rem;line-height:1.8;color:#334155;">
            <li>Open <strong>Sales → New Sale Invoice</strong>. Pick the customer and the products. The stock must be enough.</li>
            <li>The invoice removes the stock, records revenue and opens a receivable. The cost of the goods goes to COGS.</li>
            <li>Open the invoice from the register to print it, download the PDF or record a receipt.</li>
            <li>A receipt posts to cash / bank and reduces the receivable. Paid invoices show a zero balance.</li>
        </ol>

        <h3 class="card-heading" style="margin-top:18px;">Purchase Flow</h3>
        <ol style="margin:10px 0 0;padding-left:18px;font-size:.85rem;line-height:1.8;color:#334155;">
            <li>Open <strong>Purchases → Create Purchase Order</strong>. Save it as Pending when the goods did not arrive yet.</li>
            <li>A pending order is a draft: no stock and no supplier bill.</li>
            <li>Press <strong>Receive</strong> when the goods arrive. The stock goes up and the supplier bill is posted.</li>
            <li>Pay the supplier from the order page. The payment posts to payables and cash / bank.</li>
            <li>A pending order can be cancelled. A cancelled order has no stock and no ledger effect.</li>
        </ol>

        <h3 class="card-heading" style="margin-top:18px;">Stock Flow</h3>
        <ol style="margin:10px 0 0;padding-left:18px;font-size:.85rem;line-height:1.8;color:#334155;">
            <li>Sales remove stock. Purchases add stock. Both write to the movement log.</li>
            <li><strong>Inventory → Adjust Stock</strong> adds, removes or sets the exact count. A reason is required.</li>
            <li>A stock gain debits Inventory and credits Operating Expenses. A loss does the opposite.</li>
            <li><strong>Inventory → Movement Log</strong> lists every change with its reason and value.</li>
        </ol>

        <h3 class="card-heading" style="margin-top:18px;">Accounting</h3>
        <p style="margin:10px 0 0;font-size:.85rem;line-height:1.7;color:#334155;">
            One shared finance module serves both workspaces. Every posting is double entry and must balance.
            Sales, purchases, receipts, supplier payments, expenses, service orders, sales returns, purchase returns,
            credit notes, depreciation and stock adjustments write a journal. A void reverses the stock and the
            journal, and the document stays in the audit trail. Reports: trial balance, profit &amp; loss, balance
            sheet, ageing, customer statements, tax, budgets and fixed assets. The sales, purchase and service
            report pages add a date range, drill-down links and CSV export. Invoices accept full, part or no payment
            at creation.
        </p>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Platform Tools</h3>
            <div class="sum-list">
                <div class="sum-row"><span>PDF invoices</span><a href="pdf.php">Open</a></div>
                <div class="sum-row"><span>CSV export</span><a href="export.php">Open</a></div>
                <div class="sum-row"><span>CSV import</span><a href="import.php">Open</a></div>
                <div class="sum-row"><span>Attachments</span><a href="attachments.php">Open</a></div>
                <div class="sum-row"><span>API tokens</span><a href="api.php">Open</a></div>
                <div class="sum-row"><span>Email &amp; payment</span><a href="integrations.php">Open</a></div>
                <div class="sum-row"><span>Migrations</span><a href="migrations.php">Open</a></div>
                <div class="sum-row"><span>Notifications</span><a href="notifications.php">Open</a></div>
            </div>
        </div>

        <div class="card">
            <h3 class="card-heading">API Quick Start</h3>
            <div class="muted" style="font-size:.78rem;line-height:1.7;margin-top:8px;">
                <div>1. Create a token on the API page.</div>
                <div>2. Call <code>platform/api_endpoint.php?resource=products</code>.</div>
                <div>3. Send the header <code>Authorization: Bearer TOKEN</code>.</div>
                <div style="margin-top:6px;">Resources: summary, products, stock, sales, purchases, customers. All calls are read only and limited to the token business.</div>
            </div>
        </div>

        <div class="card">
            <h3 class="card-heading">Checks</h3>
            <div class="muted" style="font-size:.78rem;line-height:1.7;margin-top:8px;">
                <div>Run the smoke test from the command line:</div>
                <div><code>php platform/smoke_test.php</code></div>
                <div style="margin-top:6px;">It checks both databases, the platform tables, a balanced journal and the page files.</div>
            </div>
        </div>

        <div class="card">
            <h3 class="card-heading">Limits</h3>
            <div class="muted" style="font-size:.78rem;line-height:1.7;margin-top:8px;">
                <div>· Automatic email needs an email provider and API key.</div>
                <div>· Online payment uses a link the business pastes. No gateway is connected.</div>
                <div>· Stock adjustments use the current unit cost.</div>
                <div>· No multi-currency and no user roles yet.</div>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
