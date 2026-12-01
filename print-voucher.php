<?php
require_once('includes/config.php');
init_hr_session();

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: login.php");
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$stmt = "SELECT l.*, e.sNo, e.fname, e.mname, e.lname, e.designation, e.employee_code, e.basic_salary, e.allowance 
         FROM employee_ledger l 
         LEFT JOIN employees e ON l.employeeID = e.employeeID 
         WHERE l.id = '$id'";
$result = $conn->query($stmt);

if (!$result || $result->num_rows == 0) {
    echo "Payment voucher not found.";
    exit;
}

$row = $result->fetch_assoc();
$typeLower = strtolower($row['type']);

// Block vouchers for adjustments, reductions, or non-disbursements
if (strpos($typeLower, 'adjustment') !== false || strpos($typeLower, 'reduction') !== false || ($row['type'] !== 'Salary Payment' && $row['type'] !== 'Advance Payment')) {
    echo "<div style='padding:40px; font-family:sans-serif; text-align:center;'><h2>No Voucher Available</h2><p style='color:#64748b;'>Payment vouchers are only generated for direct Salary and Advance disbursements, not accounting adjustments or reductions.</p><p><a href='employee-ledger.php?id=" . $row['employeeID'] . "' style='color:#4f46e5; font-weight:bold;'>Return to Employee Ledger</a></p></div>";
    exit;
}

$empName = trim($row['fname'] . ' ' . $row['mname'] . ' ' . $row['lname']);
$empCode = !empty($row['sNo']) ? $row['sNo'] : (!empty($row['employee_code']) ? $row['employee_code'] : sprintf('%04d', $row['employeeID']));
$designation = !empty($row['designation']) ? $row['designation'] : '-';
$voucherNo = 'VCH-' . sprintf('%05d', $row['id']);
$amountPaid = $row['debit'] > 0 ? floatval($row['debit']) : floatval($row['credit']);

// Fetch current month's salary (use voucher's month/year if set, else current calendar month/year)
$salMonth = intval($row['month']) > 0 ? intval($row['month']) : intval(date('m'));
$salYear = intval($row['year']) > 0 ? intval($row['year']) : intval(date('Y'));
$monthLabel = date('M Y', mktime(0, 0, 0, $salMonth, 1, $salYear));

$currentMonthSalary = floatval($row['basic_salary'] ?? 0) + floatval($row['allowance'] ?? 0);
$salRes = $conn->query("SELECT payable FROM salary1 WHERE employeeID = '" . intval($row['employeeID']) . "' AND month = '$salMonth' AND year = '$salYear' LIMIT 1");
if ($salRes && $salRes->num_rows > 0) {
    $salRow = $salRes->fetch_assoc();
    $currentMonthSalary = floatval($salRow['payable']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voucher #<?php echo $voucherNo; ?> - Panda HR</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <link rel="stylesheet" href="css/styles.css">
    <style>
        @page {
            size: 80mm auto;
            margin: 0mm !important;
        }
        @media print {
            html {
                font-size: 13px !important;
                background: #ffffff !important;
                color: #000000 !important;
                width: 80mm !important;
            }
            body {
                visibility: visible !important;
                width: 80mm !important;
                max-width: 80mm !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 15px !important;
                font-weight: 700 !important;
                display: block !important;
                min-height: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            .voucher-card {
                visibility: visible !important;
                width: 80mm !important;
                max-width: 80mm !important;
                margin: 0 !important;
                padding: 3mm 4mm !important;
                box-shadow: none !important;
                border: none !important;
                background: #ffffff !important;
                color: #000000 !important;
            }
            .voucher-card * {
                color: #000000 !important;
                border-color: #000000 !important;
                font-weight: 700 !important;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 font-mono text-black min-h-screen flex flex-col items-center justify-start p-4">

    <!-- Action Bar (Hidden when printing) -->
    <div class="no-print mb-4 flex items-center space-x-3">
        <button onclick="window.print()" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-sm shadow-lg transition flex items-center space-x-2">
            <i class="fa-solid fa-print"></i>
            <span>Print Thermal Voucher (80mm)</span>
        </button>
        <a href="employee-ledger.php?id=<?php echo $row['employeeID']; ?>" class="px-4 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold rounded-xl text-sm transition">
            Back to Ledger
        </a>
    </div>

    <!-- 80mm Thermal Receipt Voucher Card -->
    <div class="voucher-card w-[85mm] bg-white p-5 shadow-xl border border-black text-sm leading-normal space-y-4 font-mono text-black">
        <script>
            (function() {
                const fontMode = localStorage.getItem('hr_receipt_font') || 'mono';
                const card = document.querySelector('.voucher-card');
                if (card && fontMode === 'sans') {
                    card.classList.remove('font-mono');
                    card.classList.add('font-sans');
                }
            })();
        </script>
        
        <!-- Header -->
        <div class="text-center border-b-2 border-dashed border-black pb-3">
            <div class="flex items-center justify-center mb-1.5">
                <img src="images/panda%20logo.png" alt="Panda Logo" class="h-20 max-h-20 w-auto object-contain">
            </div>
            <p class="text-sm font-black text-black uppercase tracking-widest font-sans">Payment Voucher</p>
            <p class="text-xs text-black font-bold mt-0.5"><?php echo date('d-M-Y h:i A', strtotime($row['trans_date'])); ?></p>
        </div>

        <!-- Employee & Salary Details -->
        <div class="space-y-2 text-sm border-b-2 border-dashed border-black pb-3 font-bold text-black">
            <div class="flex justify-between gap-2">
                <span class="text-black shrink-0">Emp ID:</span>
                <span class="font-black text-black text-right">#<?php echo htmlspecialchars($empCode); ?></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-black shrink-0">Name:</span>
                <span class="font-black text-black text-right"><?php echo htmlspecialchars($empName); ?></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-black shrink-0">Designation:</span>
                <span class="font-black text-black text-right"><?php echo htmlspecialchars($designation); ?></span>
            </div>
            <div class="flex justify-between gap-2 pt-1.5 border-t border-dashed border-black">
                <span class="text-black shrink-0">Salary (<?php echo htmlspecialchars($monthLabel); ?>):</span>
                <span class="font-black text-black text-right">PKR <?php echo number_format(round($currentMonthSalary)); ?></span>
            </div>
            <div class="pt-1.5 flex justify-between items-center text-base font-black border-t-2 border-black text-black">
                <span>Amount Paid:</span>
                <span class="text-black">PKR <?php echo number_format(round($amountPaid)); ?></span>
            </div>
        </div>

        <!-- Signatures -->
        <div class="pt-10 grid grid-cols-2 gap-4 text-sm font-black text-center text-black">
            <div class="border-t-2 border-black pt-1">
                <span>Receiver Signature</span>
            </div>
            <div class="border-t-2 border-black pt-1">
                <span>Authorized Sign</span>
            </div>
        </div>

        <!-- Barcode Footer -->
        <div class="pt-2 border-t-2 border-dashed border-black flex flex-col items-center justify-center">
            <svg id="voucher-barcode" class="max-w-full"></svg>
        </div>
    </div>

    <script>
        (function() {
            if (typeof JsBarcode !== 'undefined') {
                JsBarcode("#voucher-barcode", <?php echo json_encode($voucherNo); ?>, {
                    format: "CODE128",
                    lineColor: "#000000",
                    width: 1.6,
                    height: 38,
                    margin: 4,
                    displayValue: true,
                    fontSize: 12,
                    fontOptions: "bold"
                });
            }
        })();
    </script>

</body>
</html>
