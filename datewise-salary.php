<?php
require_once('includes/config.php');
init_hr_session();

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: login.php");
    exit;
}

date_default_timezone_set('Asia/Karachi');

require_once('includes/datewise-salary-helper.php');

// Default to 1st of current month through today
$fromDate = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : date('Y-m-01');
$toDate = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : date('Y-m-d');
$deptFilter = isset($_GET['dept']) ? trim($_GET['dept']) : '';

// Fetch distinct departments for optional filter
$departments = [];
$deptRes = $conn->query("SELECT DISTINCT department FROM employees WHERE status = 'Active' AND department IS NOT NULL AND department != '' ORDER BY department ASC");
if ($deptRes) {
    while ($dRow = $deptRes->fetch_assoc()) {
        $departments[] = $dRow['department'];
    }
}

$sheet = computeDatewiseSalarySheet($conn, $fromDate, $toDate, $deptFilter);
$fromDate = $sheet['from_date'];
$toDate = $sheet['to_date'];
$totalDays = $sheet['total_days'];
$rows = $sheet['rows'];
$totals = $sheet['totals'];

$fromDisplay = date('d-M-Y', strtotime($fromDate));
$toDisplay = date('d-M-Y', strtotime($toDate));
$periodLabel = $fromDisplay . ' to ' . $toDisplay;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Datewise Salary Sheet (<?php echo $periodLabel; ?>) - Footprint HR</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
    <!-- Alpine.js -->
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
</head>
<body class="bg-slate-100 text-slate-800 font-sans antialiased h-screen flex flex-col overflow-hidden"
      x-data="{ sidebarCollapsed: localStorage.getItem('hr_sidebar_collapsed') === 'true' }">

    <!-- Top Navigation -->
    <?php include 'includes/nav1.php' ?>

    <!-- Main Container -->
    <div class="flex flex-1 h-[calc(100vh-2.75rem)] overflow-hidden">
        <!-- Sidebar Navigation -->
        <?php include 'includes/side-nav.php' ?>

        <!-- Content Area -->
        <main class="flex-1 bg-slate-50 p-6 md:p-8 overflow-y-auto">

            <!-- Page Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-6 rounded-2xl shadow-sm border border-slate-200/80 mb-6">
                <div>
                    <div class="flex items-center space-x-2 text-indigo-600 text-xs font-bold uppercase tracking-wider mb-1">
                        <i class="fa-solid fa-calendar-days"></i>
                        <span>Custom Period Payroll &bull; <?php echo htmlspecialchars($periodLabel); ?> (<?php echo $totalDays; ?> Days)</span>
                    </div>
                    <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900 tracking-tight">Datewise Salary Sheet</h1>
                    <p class="text-sm text-slate-500 mt-1">Select any start and end date to calculate pro-rata attendance days, earned salary, overtime, and disbursements for that period.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="view-salary.php" class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition border border-slate-200 flex items-center space-x-1.5">
                        <i class="fa-solid fa-file-invoice-dollar text-teal-600"></i>
                        <span>Monthly Sheet</span>
                    </a>
                    <a href="print-datewise-salary.php?from=<?php echo urlencode($fromDate); ?>&to=<?php echo urlencode($toDate); ?>&dept=<?php echo urlencode($deptFilter); ?>" target="_blank" class="px-3.5 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-500 text-white font-bold text-xs shadow-lg shadow-teal-600/25 transition flex items-center space-x-1.5">
                        <i class="fa-solid fa-print"></i>
                        <span>Print Sheet</span>
                    </a>
                    <button onclick="exportTableToCSV('table', 'datewise_salary_<?php echo $fromDate . '_to_' . $toDate; ?>.csv')" class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition border border-slate-200 flex items-center space-x-1.5">
                        <i class="fa-solid fa-download text-slate-500"></i>
                        <span>Export CSV</span>
                    </button>
                </div>
            </div>

            <!-- Filter Controls -->
            <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200/80 mb-6 space-y-3">
                <form method="get" action="datewise-salary.php" class="flex flex-wrap items-end justify-between gap-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label for="from" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">From Date</label>
                            <input type="date" id="from" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" required
                                   class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 transition">
                        </div>

                        <div>
                            <label for="to" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">To Date</label>
                            <input type="date" id="to" name="to" value="<?php echo htmlspecialchars($toDate); ?>" required
                                   class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 transition">
                        </div>

                        <?php if (count($departments) > 0): ?>
                        <div>
                            <label for="dept" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Department</label>
                            <select id="dept" name="dept" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-slate-50 focus:bg-white transition">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $deptFilter === $d ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($d); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow transition flex items-center space-x-1.5">
                                <i class="fa-solid fa-filter text-[10px]"></i>
                                <span>Generate Sheet</span>
                            </button>
                        </div>
                    </div>

                    <!-- Quick Range Presets -->
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span class="text-slate-400 font-bold uppercase text-[10px] mr-1">Quick:</span>
                        <?php
                        $curY = date('Y');
                        $curM = date('m');
                        $lastMStart = date('Y-m-01', strtotime('first day of last month'));
                        $lastMEnd = date('Y-m-t', strtotime('last day of last month'));
                        $curMStart = date('Y-m-01');
                        $curM15 = date('Y-m-15');
                        $curM16 = date('Y-m-16');
                        $curMEnd = date('Y-m-t');
                        $deptQ = $deptFilter !== '' ? '&dept=' . urlencode($deptFilter) : '';
                        ?>
                        <a href="datewise-salary.php?from=<?php echo $curMStart; ?>&to=<?php echo $curM15 . $deptQ; ?>" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-600 font-semibold border border-slate-200 transition">1st – 15th</a>
                        <a href="datewise-salary.php?from=<?php echo $curM16; ?>&to=<?php echo $curMEnd . $deptQ; ?>" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-600 font-semibold border border-slate-200 transition">16th – End</a>
                        <a href="datewise-salary.php?from=<?php echo $curMStart; ?>&to=<?php echo $curMEnd . $deptQ; ?>" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-600 font-semibold border border-slate-200 transition">This Month</a>
                        <a href="datewise-salary.php?from=<?php echo $lastMStart; ?>&to=<?php echo $lastMEnd . $deptQ; ?>" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-600 font-semibold border border-slate-200 transition">Last Month</a>
                    </div>
                </form>
            </div>

            <!-- Data Table Wrapper -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden p-6 space-y-4">
                <div class="overflow-auto max-h-[calc(100vh-270px)] custom-scrollbar">
                    <table id="table" class="w-full text-left border-separate border-spacing-0 relative">
                        <thead class="sticky top-0 z-30 bg-slate-900 shadow-md">
                            <tr class="bg-slate-900 text-white text-xs font-bold uppercase tracking-wider">
                                <th class="py-3.5 px-2 col-sr text-center bg-slate-900 border-b border-r border-slate-700">Sr.</th>
                                <th class="py-3.5 px-2 col-id text-center bg-slate-900 border-b border-r border-slate-700">Code</th>
                                <th class="py-3.5 px-3 col-name text-left bg-slate-900 border-b border-r border-slate-700 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.3)]">Employee Name</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Gross Salary</th>
                                <th class="py-3.5 px-3 text-center sticky top-0 z-30 bg-slate-900">Attendance Days</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Salary for Period</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Overtime</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Salary Payable</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Paid (Period)</th>
                                <th class="py-3.5 px-3 text-right sticky top-0 z-30 bg-slate-900">Remaining</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm text-slate-800 font-semibold">
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $r): ?>
                                    <tr class="group hover:bg-slate-50/80 transition">
                                        <td class="py-3 px-2 col-sr text-center font-mono font-bold text-slate-500 bg-white group-hover:bg-slate-50 border-b border-r border-slate-200 whitespace-nowrap"><?php echo $r['sr']; ?></td>
                                        <td class="py-3 px-2 col-id text-center font-mono font-bold text-slate-900 bg-white group-hover:bg-slate-50 border-b border-r border-slate-200 whitespace-nowrap"><?php echo htmlspecialchars($r['code']); ?></td>
                                        <td class="py-3 px-3 col-name text-left font-bold text-slate-900 bg-white group-hover:bg-slate-50 border-b border-r border-slate-200 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.08)] whitespace-nowrap">
                                            <a href="employee-ledger.php?id=<?php echo $r['employeeID']; ?>" class="hover:text-indigo-600 hover:underline transition-colors" title="Click to view Employee Ledger"><?php echo htmlspecialchars($r['name']); ?></a>
                                        </td>
                                        <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 whitespace-nowrap"><?php echo number_format($r['gross']); ?></td>
                                        <td class="py-3 px-3 text-center font-bold text-slate-800 whitespace-nowrap" title="Punches recorded: <?php echo $r['present_punches']; ?> / Period: <?php echo $totalDays; ?> days">
                                            <?php echo $r['pay_days']; ?>
                                        </td>
                                        <td class="py-3 px-3 text-right font-mono text-slate-700 whitespace-nowrap"><?php echo number_format($r['earned']); ?></td>
                                        <td class="py-3 px-3 text-right font-mono text-amber-700 font-bold whitespace-nowrap"><?php echo $r['ot'] > 0 ? number_format($r['ot']) : '-'; ?></td>
                                        <td class="py-3 px-3 text-right font-mono font-extrabold text-slate-900 whitespace-nowrap"><?php echo number_format($r['payable']); ?></td>
                                        <td class="py-3 px-3 text-right font-mono text-emerald-700 font-bold whitespace-nowrap"><?php echo number_format($r['paid']); ?></td>
                                        <td class="py-3 px-3 text-right font-mono font-bold whitespace-nowrap <?php echo $r['remaining'] > 0 ? 'text-rose-600' : ($r['remaining'] < 0 ? 'text-indigo-600' : 'text-slate-400'); ?>">
                                            <?php echo number_format($r['remaining']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="py-8 text-center text-slate-400 font-medium">
                                        No active employees found for the selected criteria.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                        <?php if (count($rows) > 0): ?>
                            <tfoot class="sticky bottom-0 z-30 bg-slate-100 shadow-md">
                                <tr class="bg-slate-100 font-bold text-sm text-slate-900 border-t-2 border-slate-300">
                                    <td colspan="3" class="py-3 px-3 sticky left-0 z-20 bg-slate-100 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.1)]">Total (<?php echo count($rows); ?> Staff)</td>
                                    <td class="py-3 px-3 text-right font-mono"><?php echo number_format($totals['gross']); ?></td>
                                    <td class="py-3 px-3 text-center">-</td>
                                    <td class="py-3 px-3 text-right font-mono"><?php echo number_format($totals['earned']); ?></td>
                                    <td class="py-3 px-3 text-right font-mono text-amber-700"><?php echo number_format($totals['ot']); ?></td>
                                    <td class="py-3 px-3 text-right font-mono font-extrabold text-slate-900"><?php echo number_format($totals['payable']); ?></td>
                                    <td class="py-3 px-3 text-right font-mono text-emerald-700"><?php echo number_format($totals['paid']); ?></td>
                                    <td class="py-3 px-3 text-right font-mono text-rose-600"><?php echo number_format($totals['remaining']); ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

        </main>
    </div>

    <!-- Table to CSV Export Script -->
    <script>
        function exportTableToCSV(tableId, filename) {
            var csv = [];
            var rows = document.querySelectorAll("#" + tableId + " tr");

            for (var i = 0; i < rows.length; i++) {
                if (rows[i].style.display === "none") continue;

                var row = [], cols = rows[i].querySelectorAll("td, th");
                for (var j = 0; j < cols.length; j++) {
                    var headerText = (rows[0].querySelectorAll("th")[j] ? rows[0].querySelectorAll("th")[j].textContent : "").trim().toLowerCase();
                    if (headerText.includes("action") || headerText.includes("sign")) continue;

                    var text = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, " ").replace(/\s+/g, " ").trim();
                    if (rows[i].parentElement.tagName.toLowerCase() === 'tbody' || rows[i].parentElement.tagName.toLowerCase() === 'tfoot') {
                        text = text.replace(/^#/, '');
                        text = text.replace(/^PKR\s*/i, '');
                    }
                    text = '"' + text.replace(/"/g, '""') + '"';
                    row.push(text);
                }
                if (row.length > 0) csv.push(row.join(","));
            }

            var csvFile = new Blob(["\uFEFF" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            var downloadLink = document.createElement("a");
            downloadLink.download = filename;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>
