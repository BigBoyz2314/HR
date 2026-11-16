<?php
require_once('config.php');
init_hr_session();

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION['role'] != '1') {
    header("Location: ../login.php");
    exit;
}

date_default_timezone_set('Asia/Karachi');

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_FILES["fileToUpload"])) {
    $target_dir = "uploads/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $fileName = $_FILES["fileToUpload"]["name"];
    $target_file = $target_dir . time() . '_' . basename($fileName);
    $fileType = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($fileType != "csv") {
        header("Location: ../upload-attendance.php?status=error&msg=" . urlencode("Only CSV files are allowed."));
        exit;
    }

    if (move_uploaded_file($_FILES["fileToUpload"]["tmp_name"], $target_file)) {
        $file = fopen($target_file, 'r');
        if (!$file) {
            header("Location: ../upload-attendance.php?status=error&msg=" . urlencode("Failed to open uploaded CSV file."));
            exit;
        }

        // Read header row
        $header = fgetcsv($file);
        if (!$header) {
            fclose($file);
            header("Location: ../upload-attendance.php?status=error&msg=" . urlencode("CSV file is empty or invalid."));
            exit;
        }

        // Remove BOM if present in header
        if (isset($header[0])) {
            $header[0] = preg_replace('/\x{EF}\x{BB}\x{BF}/', '', $header[0]);
        }

        // Normalize header columns to lowercase for flexible matching
        $headerLower = array_map(function($col) {
            return strtolower(trim($col));
        }, $header);

        // Identify column indices
        $empIdx = -1;
        $deptIdx = -1;
        $dateIdx = -1;
        $weekdayIdx = -1;
        $timeInIdx = -1;
        $timeOutIdx = -1;

        foreach ($headerLower as $idx => $colName) {
            if ($empIdx === -1 && (strpos($colName, 'employee') !== false || strpos($colName, 'emp') !== false || $colName === 'number' || $colName === 'id' || $colName === 'sno')) {
                $empIdx = $idx;
            }
            if ($deptIdx === -1 && (strpos($colName, 'depart') !== false || strpos($colName, 'unit') !== false || strpos($colName, 'dept') !== false)) {
                $deptIdx = $idx;
            }
            if ($dateIdx === -1 && (strpos($colName, 'date') !== false || $colName === 'dt')) {
                $dateIdx = $idx;
            }
            if ($weekdayIdx === -1 && (strpos($colName, 'weekday') !== false || $colName === 'day')) {
                $weekdayIdx = $idx;
            }
            if ($timeInIdx === -1 && (strpos($colName, 'first punch') !== false || strpos($colName, 'first punc') !== false || strpos($colName, 'time in') !== false || strpos($colName, 'check in') !== false || $colName === 'in')) {
                $timeInIdx = $idx;
            }
            if ($timeOutIdx === -1 && (strpos($colName, 'last punch') !== false || strpos($colName, 'last punc') !== false || strpos($colName, 'time out') !== false || strpos($colName, 'check out') !== false || $colName === 'out')) {
                $timeOutIdx = $idx;
            }
        }

        // Default fallbacks if header detection is partial
        if ($empIdx === -1) $empIdx = 0;
        if ($deptIdx === -1) $deptIdx = 2;
        if ($dateIdx === -1) $dateIdx = 3;
        if ($timeInIdx === -1) $timeInIdx = 5;
        if ($timeOutIdx === -1) $timeOutIdx = 6;

        // Read all rows first so we can reliably auto-detect DD/MM vs MM/DD across the whole file
        $rows = [];
        while (($row = fgetcsv($file)) !== FALSE) {
            if (count($row) < 2) continue; // Skip empty lines
            $rows[] = $row;
        }
        fclose($file);

        $dateFormatPref = isset($_POST['date_format']) ? strtolower(trim($_POST['date_format'])) : 'auto';
        $preferMdy = false;

        if ($dateFormatPref === 'mdy') {
            $preferMdy = true;
        } elseif ($dateFormatPref === 'dmy') {
            $preferMdy = false;
        } else {
            // Auto-detect DMY vs MDY using unambiguous dates (>12) and Weekday column if available
            $forceDmy = 0;
            $forceMdy = 0;
            $dmyWeekdayMatches = 0;
            $mdyWeekdayMatches = 0;

            foreach ($rows as $row) {
                $rawDate = isset($row[$dateIdx]) ? trim($row[$dateIdx]) : '';
                if ($rawDate === '') continue;
                $cleanDate = trim(preg_replace('/\s+.*$/', '', $rawDate));

                if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2}|\d{4})$/', $cleanDate, $m)) {
                    $p1 = intval($m[1]);
                    $p2 = intval($m[2]);
                    $y = intval($m[3]);
                    if (strlen($m[3]) === 2) {
                        $y = ($y >= 70) ? (1900 + $y) : (2000 + $y);
                    }

                    if ($p1 > 12 && $p2 >= 1 && $p2 <= 12) {
                        $forceDmy++;
                    } elseif ($p2 > 12 && $p1 >= 1 && $p1 <= 12) {
                        $forceMdy++;
                    } elseif ($weekdayIdx !== -1 && isset($row[$weekdayIdx])) {
                        $wk = strtolower(trim($row[$weekdayIdx]));
                        if ($wk !== '') {
                            if (checkdate($p2, $p1, $y)) {
                                $tsDmy = mktime(0, 0, 0, $p2, $p1, $y);
                                if ($tsDmy && (strtolower(date('l', $tsDmy)) === $wk || strtolower(date('D', $tsDmy)) === $wk)) {
                                    $dmyWeekdayMatches++;
                                }
                            }
                            if (checkdate($p1, $p2, $y)) {
                                $tsMdy = mktime(0, 0, 0, $p1, $p2, $y);
                                if ($tsMdy && (strtolower(date('l', $tsMdy)) === $wk || strtolower(date('D', $tsMdy)) === $wk)) {
                                    $mdyWeekdayMatches++;
                                }
                            }
                        }
                    }
                }
            }

            if ($forceMdy > 0 && $forceDmy === 0) {
                $preferMdy = true;
            } elseif ($forceDmy > 0 && $forceMdy === 0) {
                $preferMdy = false;
            } elseif ($mdyWeekdayMatches > $dmyWeekdayMatches) {
                $preferMdy = true;
            }
        }

        $insertedCount = 0;
        $updatedCount = 0;

        foreach ($rows as $row) {
            $rawEmp = isset($row[$empIdx]) ? trim($row[$empIdx]) : '';
            $rawDept = isset($row[$deptIdx]) ? trim($row[$deptIdx]) : 'General';
            $rawDate = isset($row[$dateIdx]) ? trim($row[$dateIdx]) : '';
            $rawTimeIn = isset($row[$timeInIdx]) ? trim($row[$timeInIdx]) : '';
            $rawTimeOut = isset($row[$timeOutIdx]) ? trim($row[$timeOutIdx]) : '';

            if (empty($rawEmp) || empty($rawDate)) {
                continue;
            }

            // Parse Date format (Support DD/MM/YYYY, MM/DD/YYYY, DD-MM-YY, MM-DD-YY, YYYY-MM-DD, etc.)
            $parsedDate = null;
            $cleanDate = trim(preg_replace('/\s+.*$/', '', $rawDate));

            // 1. YYYY-MM-DD or YYYY/MM/DD (4-digit year first) e.g. 2026-07-16
            if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $cleanDate, $m)) {
                $year = intval($m[1]);
                $month = intval($m[2]);
                $day = intval($m[3]);
                if (checkdate($month, $day, $year)) {
                    $parsedDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            }
            // 2. Numeric D/M/Y or M/D/Y (2 or 4-digit year)
            elseif (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2}|\d{4})$/', $cleanDate, $m)) {
                $p1 = intval($m[1]);
                $p2 = intval($m[2]);
                $year = intval($m[3]);
                if (strlen($m[3]) === 2) {
                    $year = ($year >= 70) ? (1900 + $year) : (2000 + $year);
                }

                if ($preferMdy) {
                    if (checkdate($p1, $p2, $year)) {
                        $parsedDate = sprintf('%04d-%02d-%02d', $year, $p1, $p2);
                    } elseif (checkdate($p2, $p1, $year)) {
                        $parsedDate = sprintf('%04d-%02d-%02d', $year, $p2, $p1);
                    }
                } else {
                    if (checkdate($p2, $p1, $year)) {
                        $parsedDate = sprintf('%04d-%02d-%02d', $year, $p2, $p1);
                    } elseif (checkdate($p1, $p2, $year)) {
                        $parsedDate = sprintf('%04d-%02d-%02d', $year, $p1, $p2);
                    }
                }
            }

            if (!$parsedDate) {
                $timestamp = strtotime($rawDate);
                if ($timestamp) {
                    $parsedDate = date('Y-m-d', $timestamp);
                }
            }

            if (!$parsedDate) continue;

            $day = intval(date('d', strtotime($parsedDate)));
            $month = intval(date('m', strtotime($parsedDate)));
            $year = intval(date('Y', strtotime($parsedDate)));

            // Resolve employeeID matching sNo / employee_code / employeeID
            $empEsc = $conn->real_escape_string($rawEmp);
            $realEmpID = (is_numeric($rawEmp) && intval($rawEmp) > 0) ? intval($rawEmp) : 0;
            $chkEmp = $conn->query("SELECT employeeID FROM employees WHERE employeeID = '$empEsc' OR sNo = '$empEsc' OR employee_code = '$empEsc' LIMIT 1");
            if ($chkEmp && $chkEmp->num_rows > 0) {
                $eRow = $chkEmp->fetch_assoc();
                $realEmpID = intval($eRow['employeeID']);
            }

            if ($realEmpID <= 0) continue; // Skip if no valid employee match

            // Parse Time In & Time Out into MySQL TIME string (HH:MM:SS)
            $timeInTs = !empty($rawTimeIn) ? strtotime($parsedDate . ' ' . $rawTimeIn) : false;
            $timeInStr = $timeInTs ? date('H:i:s', $timeInTs) : '09:00:00';

            $timeOutTs = !empty($rawTimeOut) ? strtotime($parsedDate . ' ' . $rawTimeOut) : false;
            $timeOutStr = $timeOutTs ? date('H:i:s', $timeOutTs) : '17:00:00';

            $deptEsc = $conn->real_escape_string($rawDept);
            $parsedDateEsc = $conn->real_escape_string($parsedDate);
            $updatedBy = 'csv_import';

            // Check if record exists for this employee on this date (using correct 'id' column)
            $checkQuery = "SELECT id FROM attendance1 WHERE employeeID = '$realEmpID' AND date = '$parsedDateEsc' LIMIT 1";
            $checkResult = $conn->query($checkQuery);

            if ($checkResult && $checkResult->num_rows > 0) {
                // Update record
                $cRow = $checkResult->fetch_assoc();
                $attID = $cRow['id'];
                $updateSql = "UPDATE attendance1 SET 
                                time_in = '$timeInStr', 
                                time_out = '$timeOutStr', 
                                unit = '$deptEsc', 
                                updated_at = NOW(), 
                                updated_by = '$updatedBy' 
                              WHERE id = '$attID'";
                if ($conn->query($updateSql)) {
                    $updatedCount++;
                }
            } else {
                // Insert record
                $insertSql = "INSERT INTO attendance1 (employeeID, unit, date, day, month, year, time_in, time_out, created_at, updated_at, updated_by)
                              VALUES ('$realEmpID', '$deptEsc', '$parsedDateEsc', '$day', '$month', '$year', '$timeInStr', '$timeOutStr', NOW(), NOW(), '$updatedBy')";
                if ($conn->query($insertSql)) {
                    $insertedCount++;
                }
            }
        }

        $msg = "Attendance Import Complete! Successfully processed $insertedCount new record(s) and updated $updatedCount existing record(s).";
        header("Location: ../upload-attendance.php?status=success&msg=" . urlencode($msg));
        exit;
    } else {
        header("Location: ../upload-attendance.php?status=error&msg=" . urlencode("Failed to move uploaded file."));
        exit;
    }
} else {
    header("Location: ../upload-attendance.php");
    exit;
}
?>
