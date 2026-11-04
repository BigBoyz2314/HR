<?php
    require_once('config.php');
    init_hr_session();

    if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || strtolower(trim($_SESSION['name'] ?? '')) !== 'admin_panda') {
        die('Access denied: Only admin_panda is authorized to add manual attendance.');
    }

    date_default_timezone_set('Asia/Karachi');
    $current_time = date('Y-m-d H:i:s');
?>

<?php

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $eid = $_REQUEST["emp"];
        $date = $_REQUEST["date"];
        // $timeIn = $_REQUEST["timeIn"];
        // $timeOut = $_REQUEST["timeOut"];
    }

    $day = date('d', strtotime($date));
    $month = date('m', strtotime($date));
    $year = date('Y', strtotime($date));
    $date = date('Y-m-d', strtotime($date));

    $timeIn = date('Y-m-d h:i A', strtotime($date));
    $timeOut = date('Y-m-d h:i A', strtotime($date));
    
    $d = 1;
    $t = $day;
    $dt = date($year."-".$month."-".$d);
    $dt1 = strtotime($dt);
    $fs = array();

    while ($d <= $t) {
        $dt = date($year."-".$month."-".$d);
        $dt1 = strtotime($dt);
        $dt2 = date("D", $dt1);
        $dt3 = date("j", $dt1);
        if ($dt2 == 'Sun') {
            $fs[] = $dt3; 
        }
        
        $d++;
        
    }

    $stmt = "SELECT sNo FROM employees WHERE employeeID = '$eid'";
    $result = $conn->query($stmt);
    $row = $result->fetch_assoc();
    $sNo = $row['sNo'];
    
    $sql1 ="INSERT INTO `attendance1` VALUES ('', '$sNo', 'OUR COMPANY', '$date', '$day', '$month', '$year', '$timeIn', '$timeOut', '$current_time', '$current_time', 'system')";
    
    if(mysqli_query($conn, $sql1)){

        header('Location: ../add-attendance.php?emp='. $eid .'&action=added');
    
    } else{
        echo "ERROR: Hush! Sorry $sql. "
        . mysqli_error($conn);
    }

?>
