<?php
require('inc/header.php');
require('inc/links.php');
$tx = htmlspecialchars($_GET['tx'] ?? '');
$rid = htmlspecialchars($_GET['rid'] ?? '');
$queued = isset($_GET['queued']) && $_GET['queued'] == '1';
$status_token = isset($_GET['token']) ? htmlspecialchars($_GET['token']) : '';
$room_param = isset($_GET['room_id']) ? htmlspecialchars($_GET['room_id']) : '';
?>
<div class="container my-5">
  <div class="card p-4">
    <h2>Thank you for your booking</h2>
    <p id="statusMsg">
      <?php
        echo 'Your reservation is queued and will be approved by staff shortly.';
        if(isset($_GET['queue_position'])) {
          echo '<br><strong>Your queue position:</strong> ' . htmlspecialchars($_GET['queue_position']);
        }
        if(isset($_GET['reservation_status'])) {
          echo '<br><strong>Status:</strong> ' . htmlspecialchars($_GET['reservation_status']);
        }
      ?>
    </p>
    <?php if($tx): ?>
      <p><strong>Transaction ID:</strong> <?= $tx ?></p>
    <?php endif; ?>
    <?php if($rid): ?>
      <p><strong>Reservation ID:</strong> <?= $rid ?></p>
    <?php endif; ?>
    <a href="index.php" class="btn btn-primary">Back to home</a>
  </div>
</div>
<?php require('inc/footer.php'); ?>
<?php if($rid && $queued): ?>
<script>
// Poll reservation status until it's confirmed
const rid = <?= json_encode($rid) ?>;
const statusEl = document.getElementById('statusMsg');
let pollCount = 0;
function checkStatus(){
  let url = 'reservation_status.php?rid=' + encodeURIComponent(rid);
  if(<?= json_encode($status_token !== '') ?>){ url += '&token=' + encodeURIComponent(<?= json_encode($status_token) ?>); }
  fetch(url).then(r=>r.json()).then(json=>{
    pollCount++;
    if(json && json.success){
      const s = (json.status || '').toLowerCase();
      if(s === 'confirmed'){
        statusEl.innerText = 'Your reservation has been approved. Thank you!';
        // optionally redirect after a short delay
        setTimeout(()=>{ window.location.href = 'index.php'; }, 2500);
        return;
      } else if(s === 'cancelled'){
        statusEl.innerText = 'Your reservation was cancelled by staff.';
        return;
      } else {
        // still queued - also fetch queue position if room_id available
        if(<?= json_encode($room_param !== '') ?>){
          let posUrl = 'queue_position.php?room_id=' + encodeURIComponent(<?= json_encode($room_param) ?>);
          if(<?= json_encode($status_token !== '') ?>) posUrl += '&token=' + encodeURIComponent(<?= json_encode($status_token) ?>);
          fetch(posUrl).then(r=>r.json()).then(pj=>{
            const ahead = pj && pj.success ? (pj.ahead || 0) : '(unknown)';
            statusEl.innerText = 'Your reservation is queued. People ahead: ' + ahead + '. (Status: ' + json.status + ')';
          }).catch(()=>{ statusEl.innerText = 'Your reservation is queued and will be approved by staff shortly. (Status: ' + json.status + ')'; });
        } else {
          statusEl.innerText = 'Your reservation is queued and will be approved by staff shortly. (Status: ' + json.status + ')';
        }
      }
    }
    // stop polling after a while (e.g., 60 attempts -> 5 min)
    if(pollCount < 60) setTimeout(checkStatus, 5000);
  }).catch(err=>{
    if(pollCount < 60) setTimeout(checkStatus, 5000);
  });
}
checkStatus();
</script>
<?php endif; ?>
