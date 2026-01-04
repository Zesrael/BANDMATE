<?php
  session_start();
  include "connectdb.php";

  if(isset($_SESSION['user_details'])) {
    $outgoing_id = trim(mysqli_real_escape_string($conn, $_POST['outgoing_id']));
    $incoming_id = trim(mysqli_real_escape_string($conn, $_POST['incoming_id']));
    $message = trim(mysqli_real_escape_string($conn, $_POST['message']));

    if(!empty($message)) {
      $sql = mysqli_query($conn, "INSERT INTO messagess (incoming_msg_id, outgoing_msg_id, msg)
                        VALUES ('{$incoming_id}', '{$outgoing_id}', '{$message}')") or die();

      // Mirror insert into unified table used by message.php
      $stmt = $conn->prepare("INSERT INTO sendmessages (message, sender_username, receiver_username, created_at) VALUES (?, ?, ?, NOW())");
      if ($stmt) {
        $stmt->bind_param('sss', $message, $outgoing_id, $incoming_id);
        $stmt->execute();
        $stmt->close();
      }
                        
    }
  }else {
    header("Location:../login.php");
  }

?>