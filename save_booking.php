<?php
// Save reservation -> always respond JSON. Convert PHP warnings/errors to JSON to avoid HTML responses.
ob_start();
header('Content-Type: application/json; charset=utf-8');
set_error_handler(function($severity, $message, $file, $line){
    if(ob_get_length()) ob_clean();
    http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Server error: '.$message]);
    exit;
});
set_exception_handler(function($e){
    if(ob_get_length()) ob_clean();
    http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Exception: '.$e->getMessage()]);
    exit;
});
register_shutdown_function(function(){
    $err = error_get_last();
    if($err){
        if(ob_get_length()) ob_clean();
        http_response_code(500);
        echo json_encode(['success'=>false,'error'=>'Fatal: '.$err['message']]);
        exit;
    }
});


require_once 'inc/db_config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if($_SERVER['REQUEST_METHOD'] !== 'POST'){
  if(ob_get_length()) ob_clean();
  echo json_encode(['success'=>false,'error'=>'POST required']);
  exit;
}

$data = $_POST;
// required fields
$required = ['room_id','checkin','checkout','name','adults'];
foreach($required as $r){ if(empty($data[$r])){ echo json_encode(['success'=>false,'error'=>"Missing $r"]); exit; } }

$room_id = (int)$data['room_id'];
$checkin = $data['checkin'];
$checkout = $data['checkout'];
$name = trim($data['name']);
$adults = max(0,intval($data['adults']));
$children = isset($data['children']) ? max(0,intval($data['children'])) : 0;
$pax = $adults + $children;

// (phone and nights removed - not stored with reservation)

// enforce guest limit
if($pax > 6){ echo json_encode(['success'=>false,'error'=>'Total guests cannot exceed 6']); exit; }

// Grab DB connection
$con = $GLOBALS['con'];

// Ensure reservations table (matches new schema)
// Ensure reservations table (matches new schema) including transaction_id
 $createSql = "CREATE TABLE IF NOT EXISTS `reservations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `transaction_id` VARCHAR(255) DEFAULT NULL,
  `user_id` INT NOT NULL,
  `room_id` INT NOT NULL,
  `guest_name` VARCHAR(100) DEFAULT NULL,
  `pax` INT NOT NULL,
    `status_token` VARCHAR(64) DEFAULT NULL,
  `checkin` DATE NOT NULL,
  `checkout` DATE NOT NULL,
  `status` ENUM('Pending','Queued','Confirmed','Cancelled','Checkin','Checkout') DEFAULT 'Pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
mysqli_query($con, $createSql);

// Determine user_id: use session user if available, otherwise create a guest user
// Determine user_id: use session user if available, otherwise create a guest user
$user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
if(!$user_id){
  // create a guest user record to satisfy FK constraints
  $guest_email = 'guest+' . time() . '@local';
  $guest_username = 'guest_' . time();
  $guest_pass = password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
  $stmt = mysqli_prepare($con, "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'customer')");
  if($stmt){
    mysqli_stmt_bind_param($stmt, 'sss', $guest_username, $guest_email, $guest_pass);
    mysqli_stmt_execute($stmt);
    $user_id = mysqli_insert_id($con);
    mysqli_stmt_close($stmt);
  } else {
    echo json_encode(['success'=>false,'error'=>'Failed to create guest user: '.mysqli_error($con)]); exit;
  }
}

// Optional transaction id from client (or provider)
$transaction_id = isset($data['transaction_id']) && trim($data['transaction_id']) !== '' ? trim($data['transaction_id']) : null;


// Insert reservation with or without transaction id
// We insert as 'Queued' so an operator using the Java application can approve it.

// 1. Count confirmed bookings for this room and date range
$countSql = "SELECT COUNT(*) AS booked_count FROM reservations WHERE room_id = ? AND status IN ('Pending','Confirmed','Checkin') AND ((checkin <= ? AND checkout > ?) OR (checkin < ? AND checkout >= ?) OR (checkin >= ? AND checkin < ?))";
$countStmt = mysqli_prepare($con, $countSql);
if(!$countStmt){ echo json_encode(['success'=>false,'error'=>'DB prepare failed: '.mysqli_error($con)]); exit; }
mysqli_stmt_bind_param($countStmt, 'issssss', $room_id, $checkout, $checkin, $checkout, $checkin, $checkin, $checkout);
mysqli_stmt_execute($countStmt);
$countRes = mysqli_stmt_get_result($countStmt);
$booked_count = 0;
if($countRes && ($row = mysqli_fetch_assoc($countRes))) {
    $booked_count = intval($row['booked_count']);
}
mysqli_stmt_close($countStmt);


// 2. All bookings are queued, always show queue position
$max_rooms = 10;
$status_token = bin2hex(random_bytes(16));
$reservation_status = 'Queued';

// 3. Insert reservation
if($transaction_id){
  $stmt = mysqli_prepare($con, "INSERT INTO reservations (transaction_id, user_id, room_id, guest_name, pax, status_token, checkin, checkout, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
  if(!$stmt){ echo json_encode(['success'=>false,'error'=>'DB prepare failed: '.mysqli_error($con)]); exit; }
  mysqli_stmt_bind_param($stmt, 'siisissss', $transaction_id, $user_id, $room_id, $name, $pax, $status_token, $checkin, $checkout, $reservation_status);
  $ok = mysqli_stmt_execute($stmt);
} else {
  $stmt = mysqli_prepare($con, "INSERT INTO reservations (user_id, room_id, guest_name, pax, status_token, checkin, checkout, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
  if(!$stmt){ echo json_encode(['success'=>false,'error'=>'DB prepare failed: '.mysqli_error($con)]); exit; }
  mysqli_stmt_bind_param($stmt, 'iisissss', $user_id, $room_id, $name, $pax, $status_token, $checkin, $checkout, $reservation_status);
  $ok = mysqli_stmt_execute($stmt);
}
if(!$ok){ $err = mysqli_error($con); echo json_encode(['success'=>false,'error'=>'DB insert failed: '.$err]); exit; }
$resId = mysqli_insert_id($con);

// 4. Calculate queue position for this room and date range
$queueSql = "SELECT id FROM reservations WHERE room_id = ? AND ((checkin <= ? AND checkout > ?) OR (checkin < ? AND checkout >= ?) OR (checkin >= ? AND checkin < ?)) ORDER BY created_at ASC, id ASC";
$queueStmt = mysqli_prepare($con, $queueSql);
if(!$queueStmt){ echo json_encode(['success'=>false,'error'=>'DB prepare failed: '.mysqli_error($con)]); exit; }
mysqli_stmt_bind_param($queueStmt, 'issssss', $room_id, $checkout, $checkin, $checkout, $checkin, $checkin, $checkout);
mysqli_stmt_execute($queueStmt);
$queueRes = mysqli_stmt_get_result($queueStmt);
$queue_position = 1;
if($queueRes){
    $pos = 1;
    while($row = mysqli_fetch_assoc($queueRes)){
        if($row['id'] == $resId){
            $queue_position = $pos;
            break;
        }
        $pos++;
    }
}
mysqli_stmt_close($queueStmt);

// 5. Respond with queue position and status
echo json_encode([
    'success'=>true,
    'reservation_id'=>$resId,
    'transaction_id'=>$transaction_id,
    'queued'=>($reservation_status === 'Queued'),
    'status_token'=>$status_token,
    'room_id'=>$room_id,
    'queue_position'=>$queue_position,
    'reservation_status'=>$reservation_status
]);
exit;

?>