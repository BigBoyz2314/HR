<?php
/**
 * Computes a live datewise salary sheet for any arbitrary date range [$fromDate, $toDate] (YYYY-MM-DD).
 * Mirrors the attendance, Sunday/holiday sandwich rule, and 30-day pro-rata salary logic of gen-salary-helper.php.
 */
function computeDatewiseSalarySheet($conn, $fromDate, $toDate, $departmentFilter = '') {
    // Normalize and ensure fromDate <= toDate
    $fromTs = strtotime($fromDate);
    $toTs = strtotime($toDate);
    if (!$fromTs || !$toTs) {
        $fromDate = date('Y-m-01');
        $toDate = date('Y-m-d');
        $fromTs = strtotime($fromDate);
        $toTs = strtotime($toDate);
    }
    if ($fromTs > $toTs) {
        $tmp = $fromDate;
        $fromDate = $toDate;
        $toDate = $tmp;
        $tmpTs = $fromTs;
        $fromTs = $toTs;
        $toTs = $tmpTs;
    }

    // Build ordered list of calendar dates in range
    $allDates = [];
    $cur = new DateTime($fromDate);
    $end = new DateTime($toDate);
    while ($cur <= $end) {
        $allDates[] = $cur->format('Y-m-d');
        $cur->modify('+1 day');
    }
    $totalRangeDays = count($allDates);

    // Check if the selected range is an exact full calendar month (for 30-day cap alignment with monthly payroll)
    $isFullCalendarMonth = false;
    if (date('Y-m', $fromTs) === date('Y-m', $toTs)) {
        $m = intval(date('m', $fromTs));
        $y = intval(date('Y', $fromTs));
        $daysInM = cal_days_in_month(CAL_GREGORIAN, $m, $y);
        if (intval(date('d', $fromTs)) === 1 && intval(date('d', $toTs)) === $daysInM) {
            $isFullCalendarMonth = true;
        }
    }

    // Fetch gazette holidays within the date range
    $holidays = [];
    $hStmt = $conn->prepare("SELECT `date` FROM holidays WHERE `date` BETWEEN ? AND ?");
    if ($hStmt) {
        $hStmt->bind_param("ss", $fromDate, $toDate);
        $hStmt->execute();
        $hRes = $hStmt->get_result();
        while ($hRow = $hRes->fetch_assoc()) {
            $holidays[$hRow['date']] = true;
        }
        $hStmt->close();
    }

    // Fetch attendance dates per employee within the date range (excluding manual_absent)
    $attendanceData = [];
    $aStmt = $conn->prepare("SELECT `employeeID`, `date` FROM attendance1 WHERE `date` BETWEEN ? AND ? AND COALESCE(updated_by, '') != 'manual_absent'");
    if ($aStmt) {
        $aStmt->bind_param("ss", $fromDate, $toDate);
        $aStmt->execute();
        $aRes = $aStmt->get_result();
        while ($aRow = $aRes->fetch_assoc()) {
            $eid = intval($aRow['employeeID']);
            $attendanceData[$eid][$aRow['date']] = true;
        }
        $aStmt->close();
    }

    // Fetch overtime recorded during the selected date range
    $overtimeData = [];
    $otStmt = $conn->prepare("SELECT `employeeID`, SUM(`amount`) AS ot_amount FROM overtime WHERE DATE(`created_at`) BETWEEN ? AND ? GROUP BY `employeeID`");
    if ($otStmt) {
        $otStmt->bind_param("ss", $fromDate, $toDate);
        $otStmt->execute();
        $otRes = $otStmt->get_result();
        while ($otRow = $otRes->fetch_assoc()) {
            $overtimeData[intval($otRow['employeeID'])] = floatval($otRow['ot_amount']);
        }
        $otStmt->close();
    }

    // Fetch disbursements (Salary Payment / Advance Payment) made during the selected date range
    $paidData = [];
    $pStmt = $conn->prepare("SELECT `employeeID`, SUM(`debit`) AS paid_amount FROM employee_ledger WHERE `type` IN ('Salary Payment', 'Advance Payment') AND DATE(`trans_date`) BETWEEN ? AND ? GROUP BY `employeeID`");
    if ($pStmt) {
        $pStmt->bind_param("ss", $fromDate, $toDate);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        while ($pRow = $pRes->fetch_assoc()) {
            $paidData[intval($pRow['employeeID'])] = floatval($pRow['paid_amount']);
        }
        $pStmt->close();
    }

    // Precompute working/off flag for each date in range
    $isOffByIndex = [];
    for ($i = 0; $i < $totalRangeDays; $i++) {
        $dStr = $allDates[$i];
        $dow = date('D', strtotime($dStr));
        $isOffByIndex[$i] = ($dow === 'Sun' || isset($holidays[$dStr]));
    }

    // Fetch active employees (optionally filtered by department)
    $empSql = "SELECT `employeeID`, `sNo`, `employee_code`, `fname`, `mname`, `lname`, `designation`, `department`, `basic_salary`, `allowance` AS profile_allowance, `join_date`, `leave_date`
               FROM employees
               WHERE status = 'Active'";
    if (!empty($departmentFilter)) {
        $deptEsc = $conn->real_escape_string($departmentFilter);
        $empSql .= " AND department = '$deptEsc'";
    }
    $empSql .= " ORDER BY CAST(COALESCE(NULLIF(sNo, 0), NULLIF(employee_code, ''), employeeID) AS UNSIGNED) ASC, employeeID ASC";

    $empRes = $conn->query($empSql);

    $rows = [];
    $totals = [
        'gross' => 0.0,
        'earned' => 0.0,
        'ot' => 0.0,
        'payable' => 0.0,
        'paid' => 0.0,
        'remaining' => 0.0,
    ];
    $srNo = 0;

    if ($empRes && $empRes->num_rows > 0) {
        while ($emp = $empRes->fetch_assoc()) {
            $srNo++;
            $empId = intval($emp['employeeID']);
            $fullName = trim($emp['fname'] . ' ' . $emp['mname'] . ' ' . $emp['lname']);
            $displayCode = !empty($emp['sNo']) ? $emp['sNo'] : (!empty($emp['employee_code']) ? $emp['employee_code'] : sprintf('%04d', $empId));

            $basicSalary = floatval($emp['basic_salary'] ?? 0);
            $profileAllowance = floatval($emp['profile_allowance'] ?? 0);
            $grossSalary = $basicSalary + $profileAllowance;

            $joinDateStr = (!empty($emp['join_date']) && $emp['join_date'] !== '0000-00-00') ? $emp['join_date'] : '';
            $leaveDateStr = (!empty($emp['leave_date']) && $emp['leave_date'] !== '0000-00-00') ? $emp['leave_date'] : '';

            $empAttendance = $attendanceData[$empId] ?? [];
            $presentPunches = count($empAttendance);

            $eligibleDays = 0;
            $absentDays = 0;

            for ($i = 0; $i < $totalRangeDays; $i++) {
                $curDate = $allDates[$i];
                if ($joinDateStr !== '' && $curDate < $joinDateStr) continue;
                if ($leaveDateStr !== '' && $curDate > $leaveDateStr) continue;

                $eligibleDays++;

                if ($isOffByIndex[$i]) {
                    // Sandwich rule: find nearest non-off day before and after within range
                    $prevIdx = $i - 1;
                    while ($prevIdx >= 0 && $isOffByIndex[$prevIdx]) {
                        $prevIdx--;
                    }
                    $nextIdx = $i + 1;
                    while ($nextIdx < $totalRangeDays && $isOffByIndex[$nextIdx]) {
                        $nextIdx++;
                    }
                    $prevPresent = ($prevIdx >= 0) && isset($empAttendance[$allDates[$prevIdx]]);
                    $nextPresent = ($nextIdx < $totalRangeDays) && isset($empAttendance[$allDates[$nextIdx]]);
                    if (!$prevPresent && !$nextPresent) {
                        $absentDays++;
                    }
                } else {
                    if (!isset($empAttendance[$curDate])) {
                        $absentDays++;
                    }
                }
            }

            if ($isFullCalendarMonth && $eligibleDays === $totalRangeDays) {
                $payDays = max(0, 30 - $absentDays);
            } else {
                $payDays = max(0, $eligibleDays - $absentDays);
            }

            if ($presentPunches === 0 || $payDays <= 0) {
                $payDays = 0;
                $earnedBasic = 0.0;
                $earnedAllowance = 0.0;
            } else {
                $earnedBasic = ($payDays / 30.0) * $basicSalary;
                $earnedAllowance = ($payDays / 30.0) * $profileAllowance;
            }

            $otAmount = $overtimeData[$empId] ?? 0.0;
            $payable = max(0.0, $earnedBasic + $earnedAllowance + $otAmount);
            $paid = $paidData[$empId] ?? 0.0;
            $remaining = $payable - $paid;

            $totals['gross'] += $grossSalary;
            $totals['earned'] += $earnedBasic;
            $totals['ot'] += $otAmount;
            $totals['payable'] += $payable;
            $totals['paid'] += $paid;
            $totals['remaining'] += $remaining;

            $rows[] = [
                'sr' => $srNo,
                'employeeID' => $empId,
                'code' => $displayCode,
                'name' => $fullName,
                'designation' => $emp['designation'] ?? '',
                'department' => $emp['department'] ?? '',
                'gross' => $grossSalary,
                'basic' => $basicSalary,
                'present_punches' => $presentPunches,
                'pay_days' => $payDays,
                'earned' => $earnedBasic,
                'ot' => $otAmount,
                'payable' => $payable,
                'paid' => $paid,
                'remaining' => $remaining,
            ];
        }
    }

    return [
        'from_date' => $fromDate,
        'to_date' => $toDate,
        'total_days' => $totalRangeDays,
        'rows' => $rows,
        'totals' => $totals,
    ];
}
?>
