<?php
/**
 * Real Report Export Endpoint: Excel (.xls) & Valid Binary PDF 1.4 (.pdf)
 */
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$period = $_GET['period'] ?? 'daily';
$reportType = $_GET['type'] ?? 'sales';
$format = $_GET['format'] ?? 'excel';

// Build report dataset from real DB queries
$title = 'E-Canteen Sales Report';
$headers = [];
$rows = [];

if ($reportType === 'food_sales') {
    $title = "Food-Wise Sales Report ($from to $to)";
    $headers = ['Dish Name', 'Category', 'Units Sold', 'Revenue (Rs.)', 'Avg Price'];
    $data = db_fetch_all(
        "SELECT f.name, c.name AS cat, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS rev
         FROM order_items oi
         JOIN orders o ON o.id = oi.order_id
         JOIN food_items f ON f.id = oi.food_item_id
         JOIN categories c ON c.id = f.category_id
         WHERE o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected')
           AND DATE(o.created_at) BETWEEN ? AND ?
         GROUP BY f.id, f.name, c.name ORDER BY rev DESC",
        [$from, $to]
    );
    foreach ($data as $d) {
        $rows[] = [$d['name'], $d['cat'], (string)$d['qty'], number_format((float)$d['rev'], 2), number_format((float)$d['rev'] / max(1, (int)$d['qty']), 2)];
    }
} elseif ($reportType === 'inventory') {
    $title = "Inventory Stock & Expiry Report (" . date('Y-m-d') . ")";
    $headers = ['Ingredient', 'Current Stock', 'Unit', 'Min Alert', 'Expiry Date', 'Status'];
    $data = db_fetch_all("SELECT name, current_stock, unit, min_stock_level, expiry_date FROM ingredients ORDER BY name");
    foreach ($data as $d) {
        $st = ((float)$d['current_stock'] <= (float)$d['min_stock_level']) ? 'LOW STOCK' : 'OK';
        $rows[] = [$d['name'], number_format((float)$d['current_stock'], 2), $d['unit'], number_format((float)$d['min_stock_level'], 2), $d['expiry_date'] ?: '-', $st];
    }
} elseif ($reportType === 'wastage') {
    $title = "Food Wastage Report ($from to $to)";
    $headers = ['Date', 'Food Item', 'Prepared', 'Sold', 'Unsold', 'Wastage %', 'Est. Loss (Rs.)'];
    $data = db_fetch_all(
        "SELECT w.*, f.name FROM inventory_transactions w JOIN food_items f ON f.id=w.food_item_id
         WHERE w.transaction_type = 'daily_wastage' AND w.record_date BETWEEN ? AND ? ORDER BY w.record_date DESC",
        [$from, $to]
    );
    foreach ($data as $d) {
        $rows[] = [$d['record_date'], $d['name'], (string)$d['prepared_qty'], (string)$d['sold_qty'], (string)$d['unsold_qty'], $d['wastage_pct'] . '%', number_format((float)$d['estimated_loss'], 2)];
    }
} elseif ($reportType === 'ai') {
    $title = "AI Demand Forecast Report (" . date('Y-m-d') . ")";
    $headers = ['Food Item', 'Tomorrow Qty', '7-Day Qty', '30-Day Qty', 'Rec. Prep', 'Pred. Wastage %', 'Tier'];
    $data = db_fetch_all(
        "SELECT df.pred_qty AS pred_tomorrow_qty, df.pred_7d_qty, df.pred_30d_qty, df.recommended_prep_qty, df.predicted_wastage_pct, df.demand_tier, f.name
         FROM ai_insights df JOIN food_items f ON f.id=df.food_item_id
         WHERE df.insight_type = 'demand_forecast'
           AND df.forecast_date = (SELECT MAX(forecast_date) FROM ai_insights WHERE insight_type = 'demand_forecast')
         ORDER BY df.pred_qty DESC"
    );
    foreach ($data as $d) {
        $rows[] = [$d['name'], (string)$d['pred_tomorrow_qty'], (string)$d['pred_7d_qty'], (string)$d['pred_30d_qty'], (string)$d['recommended_prep_qty'], $d['predicted_wastage_pct'] . '%', strtoupper($d['demand_tier'])];
    }
} else {
    $title = ucfirst($period) . " Sales Report ($from to $to)";
    $groupExpr = match ($period) {
        'weekly'  => "DATE_FORMAT(o.created_at, '%x-W%v')",
        'monthly' => "DATE_FORMAT(o.created_at, '%Y-%m')",
        default   => "DATE(o.created_at)",
    };
    $headers = ['Period', 'Orders', 'Sales (Rs.)', 'Avg Order Value', 'Discounts (Rs.)'];
    $data = db_fetch_all(
        "SELECT $groupExpr AS lbl, COUNT(*) AS orders_cnt, SUM(o.total_amount) AS sales,
                AVG(o.total_amount) AS aov, SUM(o.role_discount_amount + o.combo_discount_amount + o.coupon_discount_amount) AS disc
         FROM orders o
         WHERE o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected')
           AND DATE(o.created_at) BETWEEN ? AND ?
         GROUP BY lbl ORDER BY lbl DESC",
        [$from, $to]
    );
    foreach ($data as $d) {
        $rows[] = [$d['lbl'], (string)$d['orders_cnt'], number_format((float)$d['sales'], 2), number_format((float)$d['aov'], 2), number_format((float)$d['disc'], 2)];
    }
}

if ($format === 'excel') {
    $fname = 'ecanteen_' . $reportType . '_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    echo "<html><head><meta charset='UTF-8'></head><body>";
    echo "<h3>" . e($title) . "</h3>";
    echo "<table border='1'><thead><tr>";
    foreach ($headers as $h) echo "<th style='background:#F57C00;color:#fff;'>" . e($h) . "</th>";
    echo "</tr></thead><tbody>";
    foreach ($rows as $r) {
        echo "<tr>";
        foreach ($r as $cell) echo "<td>" . e($cell) . "</td>";
        echo "</tr>";
    }
    echo "</tbody></table></body></html>";
    exit;
}

// Pure-PHP Binary PDF 1.4 Export (No external dependencies required)
function pdf_escape(string $s): string {
    $s = preg_replace('/[^\x20-\x7E]/', ' ', $s);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
}

$lines = [];
$lines[] = ['text' => $title, 'size' => 14, 'bold' => true];
$lines[] = ['text' => 'Generated: ' . date('d M Y, h:i A') . ' | E-Canteen Management System', 'size' => 9, 'bold' => false];
$lines[] = ['text' => str_repeat('-', 92), 'size' => 9, 'bold' => false];

$colWidths = array_fill(0, count($headers), max(12, intdiv(92, max(1, count($headers)))));
$fmtRow = function(array $cols) use ($colWidths): string {
    $out = '';
    foreach ($cols as $i => $c) {
        $w = $colWidths[$i] ?? 15;
        $txt = substr((string)$c, 0, $w - 1);
        $out .= str_pad($txt, $w);
    }
    return $out;
};

$lines[] = ['text' => $fmtRow($headers), 'size' => 9, 'bold' => true];
$lines[] = ['text' => str_repeat('-', 92), 'size' => 9, 'bold' => false];
foreach ($rows as $r) {
    $lines[] = ['text' => $fmtRow($r), 'size' => 9, 'bold' => false];
}
if (empty($rows)) {
    $lines[] = ['text' => 'No records found for selected filters.', 'size' => 10, 'bold' => false];
}

// Paginate at 44 lines per page
$pages = array_chunk($lines, 44);
$objs = [];
$pageObjIds = [];
$nextId = 4; // 1=Catalog, 2=Pages, 3=FontRegular, 4=FontBold -> start pages at 5
$nextId = 5;

foreach ($pages as $pLines) {
    $stream = "BT\n";
    $y = 780;
    foreach ($pLines as $ln) {
        $font = $ln['bold'] ? '/F2' : '/F1';
        $stream .= sprintf("%s %d Tf\n1 0 0 1 40 %d Tm\n(%s) Tj\n", $font, $ln['size'], $y, pdf_escape($ln['text']));
        $y -= 16;
    }
    $stream .= "ET\n";
    $contentId = $nextId++;
    $pageId = $nextId++;
    $objs[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
    $objs[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $contentId 0 R >>";
    $pageObjIds[] = $pageId;
}

$objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
$kidsStr = implode(' ', array_map(fn($id) => "$id 0 R", $pageObjIds));
$objs[2] = "<< /Type /Pages /Kids [$kidsStr] /Count " . count($pageObjIds) . " >>";
$objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>";
$objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>";
ksort($objs);

$pdf = "%PDF-1.4\n";
$offsets = [0];
foreach ($objs as $id => $body) {
    $offsets[$id] = strlen($pdf);
    $pdf .= "$id 0 obj\n$body\nendobj\n";
}
$xrefPos = strlen($pdf);
$pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
foreach ($objs as $id => $body) {
    $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
}
$pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";

$fname = 'ecanteen_' . $reportType . '_' . date('Ymd_His') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;

