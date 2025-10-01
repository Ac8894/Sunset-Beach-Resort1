<?php
require('inc/links.php');
require('inc/header.php');
require('inc/db_config.php');



$room_id = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
// Simple in-memory rooms map kept small to match confirm_booking-like page
$rooms = [
  1 => ['name'=>'Alcala Regular','price'=>1499,'image'=>'images/rooms/1.jpg'],
  2 => ['name'=>'Justine Regular','price'=>1999,'image'=>'images/rooms/2.png'],
  3 => ['name'=>'Xu Regular','price'=>2999,'image'=>'images/rooms/3.png'],
  4 => ['name'=>'Lafuente Regular','price'=>3499,'image'=>'images/rooms/4.png'],
  5 => ['name'=>'Alcala Villa','price'=>4999,'image'=>'images/rooms/alcalavilla.png'],
  
];

if($room_id === 0 || !isset($rooms[$room_id])){
  echo '<div class="container my-5"><div class="alert alert-warning">Room not found. <a href="rooms.php">Back to rooms</a></div></div>';
  require('inc/footer.php');
  exit;
}
$room = $rooms[$room_id];
// Ensure session started for user info
if (session_status() === PHP_SESSION_NONE) session_start();

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Confirm Booking</title>
  <?php require('inc/links.php'); ?>
  <script src="js/booking_calendar.js"></script>
</head>
<body class="bg-light">
  <div class="container my-5">
    <div class="row">
     
  <div class="row mb-3">
    <div class="col-12">
      <h2 class="fw-bold">Confirm Booking</h2>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb bg-transparent p-0">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <li class="breadcrumb-item"><a href="rooms.php">Rooms</a></li>
          <li class="breadcrumb-item active" aria-current="page">Confirm Booking</li>
        </ol>
      </nav>
      
    </div>
  </div>
   <div class="col-md-7">
        <div class="card">
            <div class="container my-5"></div>
          <img src="<?= htmlspecialchars($room['image']) ?>" class="card-img-top" alt="<?= htmlspecialchars($room['name']) ?>">
          <div class="card-body">
            <h5 class="card-title"><?= htmlspecialchars($room['name']) ?></h5>
            <p class="card-text">₱<?= number_format($room['price'],2) ?> per night</p>
          </div>
        </div>
      </div>
      <div class="col-md-5">
        <div class="card p-3">
          <h5>Booking Details</h5>
          <form id="bookingForm">
            <input type="hidden" name="room_id" value="<?= $room_id ?>">
            <div class="mb-2">
              <label class="form-label">Name</label>
              <input class="form-control" name="name" value="<?= htmlspecialchars($_SESSION['user_name'] ?? '') ?>" required>
            </div>
            <div class="mb-2">
              <label class="form-label">Phone</label>
              <input class="form-control" name="phone" value="<?= htmlspecialchars($_SESSION['user_phone'] ?? '') ?>" required>
            </div>
            <div class="mb-2">
              <label class="form-label">Address</label>
              <textarea name="address" class="form-control" rows="2"></textarea>
            </div>
            <div class="row gx-2">
              <div class="col-6 mb-2">
                <label class="form-label">Check-in</label>
                <input type="date" name="checkin" id="checkin" class="form-control" required>
              </div>
              <div class="col-6 mb-2">
                <label class="form-label">Check-out</label>
                <input type="date" name="checkout" id="checkout" class="form-control" required>
              </div>
            </div>
            <div class="mb-2">
              <label class="form-label">Guests</label>
              <div class="row gx-2">
                <div class="col-6 mb-2">
                  <label class="form-label">Adults</label>
                  <select id="adults" name="adults" class="form-select shadow-none">
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="5">5</option>
                    <option value="6">6</option>
                  </select>
                </div>
                <div class="col-6 mb-2">
                  <label class="form-label">Children</label>
                  <select id="children" name="children" class="form-select shadow-none">
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="5">5</option>
                  </select>
                </div>
              </div>
            </div>
            <div class="mb-2">
              <strong>No. of days: <span id="nights">0</span></strong><br>
              <strong>Total: ₱<span id="total">0.00</span></strong>
            </div>

            <div class="d-grid gap-2">
              <button type="button" id="gcashBtn" class="btn btn-success">Pay with GCash</button>
              <button type="button" id="paymongoBtn" class="btn btn-info">Pay with PAYMAYA</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

<?php require('inc/footer.php'); ?>

<script>
// Simple client-side calculation and demo payment flow
const pricePerNight = <?= json_encode($room['price']) ?>;
function calc() {
  const inpt = document.getElementById('checkin').value;
  const out = document.getElementById('checkout').value;
  if(!inpt || !out) return;
  const d1 = new Date(inpt);
  const d2 = new Date(out);
  const diff = Math.ceil((d2 - d1) / (1000*60*60*24));
  const nights = diff > 0 ? diff : 0;
  document.getElementById('nights').innerText = nights;
  document.getElementById('total').innerText = (nights * pricePerNight).toFixed(2);
}
document.getElementById('checkin').addEventListener('change', calc);
document.getElementById('checkout').addEventListener('change', calc);

// Enforce total guests <= 6
function enforceGuestLimit(){
  const adultsSel = document.getElementById('adults');
  const childrenSel = document.getElementById('children');
  if(!adultsSel || !childrenSel) return;
  const MAX = 6;

  function adjustOptions(){
    const adults = parseInt(adultsSel.value || '1',10);
    // maximum children allowed so total <= MAX
    const maxChildren = Math.max(0, MAX - adults);
    // remove existing options beyond maxChildren
    for(let i = childrenSel.options.length - 1; i>=0; i--){
      const val = parseInt(childrenSel.options[i].value,10);
      if(val > maxChildren){
        // if currently selected and invalid, reduce to maxChildren
        if(childrenSel.selectedIndex === i){
          childrenSel.value = String(maxChildren);
        }
        childrenSel.remove(i);
      }
    }
    // ensure options 0..maxChildren exist
    for(let i=0;i<=maxChildren;i++){
      let exists = false;
      for(let j=0;j<childrenSel.options.length;j++){
        if(parseInt(childrenSel.options[j].value,10) === i){ exists = true; break; }
      }
      if(!exists){
        const opt = document.createElement('option');
        opt.value = String(i);
        opt.text = String(i);
        childrenSel.appendChild(opt);
      }
    }
  }

  adultsSel.addEventListener('change', ()=>{ adjustOptions(); });
  childrenSel.addEventListener('change', ()=>{ /* no-op for now */ });
  // initialize
  adjustOptions();
}

enforceGuestLimit();

async function doPayment(provider){
  const form = document.getElementById('bookingForm');
    // simple client-side validation before starting demo payment
    const name = form.querySelector('[name="name"]').value.trim();
    const phone = form.querySelector('[name="phone"]').value.trim();
    const checkin = form.querySelector('[name="checkin"]').value;
    const checkout = form.querySelector('[name="checkout"]').value;
    const nights = parseInt(document.getElementById('nights').innerText || '0', 10);

    if(!name){ alert('Please enter your name.'); return; }
    if(!phone){ alert('Please enter your phone number.'); return; }
    if(!checkin){ alert('Please select a check-in date.'); return; }
    if(!checkout){ alert('Please select a check-out date.'); return; }
    if(!nights || nights <= 0){ alert('Please select valid check-in and check-out dates (nights must be at least 1).'); return; }

    // Ask server to create a checkout session (either real provider or demo URL)
    const createEndpoint = provider === 'paymongo' ? 'paymongo_create.php' : 'gcash_create.php';
    const createData = new FormData();
    createData.append('room_id', form.querySelector('[name="room_id"]').value);
    createData.append('nights', nights);
    createData.append('price', pricePerNight);
    createData.append('name', name);
    createData.append('phone', phone);
    createData.append('checkin', checkin);
    createData.append('checkout', checkout);

    const createRes = await fetch(createEndpoint, {method:'POST', body: createData});
    const createJson = await createRes.json();
    let popupUrl = null;
    if(createJson && createJson.success && createJson.checkout_url){
      popupUrl = createJson.checkout_url;
    } else {
      // fallback to local mock if create endpoint didn't return a checkout_url
      const params = new URLSearchParams();
      params.set('provider', provider);
      params.set('room_id', form.querySelector('[name="room_id"]').value);
      params.set('nights', nights);
      params.set('price', pricePerNight);
      params.set('name', name);
      params.set('phone', phone);
      params.set('checkin', checkin);
      params.set('checkout', checkout);
      popupUrl = `provider_mock/${provider}_checkout.php?` + params.toString();
    }
    const w = 480, h = 720;
    const left = (screen.width/2) - (w/2);
    const top = (screen.height/2) - (h/2);
    const popup = window.open(popupUrl, 'checkout', `width=${w},height=${h},left=${left},top=${top}`);

    // If popup was blocked, fallback to inline demo payment
    if(!popup){
      alert('Popup was blocked. Falling back to inline demo payment.');
      const fallbackData = new FormData(form);
      fallbackData.append('provider', provider);
      fallbackData.append('price', pricePerNight);
      fallbackData.append('nights', nights);
      const res = await fetch('payment_demo.php', {method:'POST', body: fallbackData});
      const json = await res.json();
      if(json.success){
        fallbackData.append('transaction_id', json.transaction_id);
        const saveRes = await fetch('save_booking.php', {method:'POST', body: fallbackData});
        const saveJson = await saveRes.json();
        if(saveJson.success){ alert('Booking confirmed! Booking id: ' + saveJson.reservation_id); window.location.href='index.php'; }
        else { alert('Booking save failed: ' + (saveJson.error || 'Unknown')); }
      } else { alert('Payment failed (demo).'); }
      return;
    }

    // Listen for message from popup (mock provider) with transaction_id or full save result
    function onMessage(e){
      try{
        // Only accept messages from same origin for this demo
        if(e.origin !== window.location.origin) return;
      } catch(err){ /* ignore origin check failure in some browsers */ }

      const data = e.data || {};
      if(data.type === 'payment_result'){
        window.removeEventListener('message', onMessage);
        if(popup) try{ popup.close(); }catch(e){}
        if(data.success){
          // If the popup already saved the reservation, it will include reservation_id and status_token.
          // In that case, redirect immediately and avoid double-saving.
          if(data.reservation_id){
            const tx = data.transaction_id || '';
            const queuedParam = data.queued ? '&queued=1' : '';
            const tokenParam = data.status_token ? '&token=' + encodeURIComponent(data.status_token) : '';
            const roomParam = data.room_id ? '&room_id=' + encodeURIComponent(data.room_id) : '';
            window.location.href = 'thank_you.php?tx=' + encodeURIComponent(tx) + '&rid=' + encodeURIComponent(data.reservation_id) + queuedParam + tokenParam + roomParam;
            return;
          }

          // Otherwise the popup only returned a transaction_id; save booking here as before
          const saveForm = new FormData(form);
          if(data.transaction_id) saveForm.append('transaction_id', data.transaction_id);
          saveForm.append('provider', provider);
          saveForm.append('price', pricePerNight);
          saveForm.append('nights', nights);
          fetch('save_booking.php', {method:'POST', body: saveForm}).then(async r=>{
            const text = await r.text();
            let saveJson = null;
            try{ saveJson = JSON.parse(text); } catch(e){
              alert('Save failed: server returned invalid response.');
              console.error('Invalid JSON response from save_booking:', text);
              return;
            }
            if(saveJson.success){
              const tx = saveJson.transaction_id || saveJson.transaction_ref || '';
              const queuedParam = saveJson.queued ? '&queued=1' : '';
              const tokenParam = saveJson.status_token ? '&token=' + encodeURIComponent(saveJson.status_token) : '';
              const roomParam = saveJson.room_id ? '&room_id=' + encodeURIComponent(saveJson.room_id) : '';
              window.location.href = 'thank_you.php?tx=' + encodeURIComponent(tx) + '&rid=' + encodeURIComponent(saveJson.reservation_id || '') + queuedParam + tokenParam + roomParam;
            } else {
              alert('Booking save failed: ' + (saveJson.error || 'Unknown'));
            }
          }).catch(err=>{ alert('Save failed: '+err.message); });
        } else {
          alert('Payment cancelled or failed: ' + (data.error || 'Unknown'));
        }
      }
    }

    // Always attach the message listener, then if popup opened successfully we simply wait for it.
    window.addEventListener('message', onMessage);
    if(popup) return;

  if(!name){ alert('Please enter your name.'); return; }
  if(!phone){ alert('Please enter your phone number.'); return; }
  if(!checkin){ alert('Please select a check-in date.'); return; }
  if(!checkout){ alert('Please select a check-out date.'); return; }
  if(!nights || nights <= 0){ alert('Please select valid check-in and check-out dates (nights must be at least 1).'); return; }

  const data = new FormData(form);
  // compute total server-side later; here send computed values for demo
  data.append('provider', provider);
  data.append('price', pricePerNight);
  data.append('nights', document.getElementById('nights').innerText || '0');

  // call payment demo
  const res = await fetch('payment_demo.php', {method:'POST', body: data});
  const json = await res.json();
  if(json.success){
    // After payment success, save booking
    data.append('transaction_id', json.transaction_id);
    const saveRes = await fetch('save_booking.php', {method:'POST', body: data});
    const saveText = await saveRes.text();
    try{
      const saveJson = JSON.parse(saveText);
      if(saveJson.success){
        const tx = saveJson.transaction_id || '';
        const roomParam = saveJson.room_id ? '&room_id=' + encodeURIComponent(saveJson.room_id) : '';
        window.location.href = 'thank_you.php?tx=' + encodeURIComponent(tx) + '&rid=' + encodeURIComponent(saveJson.reservation_id || '') + roomParam;
      } else {
        alert('Booking save failed: ' + (saveJson.error || 'Unknown'));
      }
    } catch(e){
      alert('Save failed: server returned invalid response.');
      console.error('Invalid JSON response from save_booking:', saveText);
    }
  } else {
    alert('Payment failed (demo).');
  }
}

document.getElementById('gcashBtn').addEventListener('click', ()=>doPayment('gcash'));
document.getElementById('paymongoBtn').addEventListener('click', ()=>doPayment('paymongo'));
</script>
</body>
</html>
