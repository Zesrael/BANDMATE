<?php
require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_user.php';
require_once 'connectdb.php';

$username = $_SESSION['username'];

// Helper: check if a column exists
function column_exists($conn, $table, $column) {
  $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  if (!$stmt) return false;
  $stmt->bind_param('ss', $table, $column);
  $stmt->execute();
  $stmt->store_result();
  $exists = $stmt->num_rows > 0;
  $stmt->close();
  return $exists;
}

$hasGenresCol = column_exists($conn, 'users', 'genres');
$hasInstrumentsCol = column_exists($conn, 'users', 'instruments');

if (!$hasGenresCol) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN genres VARCHAR(255) DEFAULT NULL");
  $hasGenresCol = column_exists($conn, 'users', 'genres');
}
if (!$hasInstrumentsCol) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN instruments VARCHAR(255) DEFAULT NULL");
  $hasInstrumentsCol = column_exists($conn, 'users', 'instruments');
}

$genreOptions = [
  'Rock','Pop','Jazz','Blues','R&B','Heavy Metal','Alternative Rock','Disco','Classical Music','Progressive Rock','Indie Rock','Other'
];
$instrumentOptions = [
  'Drums','Violin','Keyboard','Electric Guitar','Acoustic Guitar','Bass Guitar','Saxophone','Other'
];

// Fetch current values from user_preferences table (same as onboarding)
$currentGenres = [];
$currentInstruments = [];
$stmt = $conn->prepare("SELECT genres, instruments FROM user_preferences WHERE username = ?");
if ($stmt) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $result = $stmt->get_result();
  if ($row = $result->fetch_assoc()) {
    $currentGenres = !empty($row['genres']) ? array_filter(array_map('trim', explode(',', $row['genres']))) : [];
    $currentInstruments = !empty($row['instruments']) ? array_filter(array_map('trim', explode(',', $row['instruments']))) : [];
  }
  $stmt->close();
}

// Include any saved custom values so they render as chips
// Fallback to onboarding session values if DB returned empty
if (empty($currentGenres) && isset($_SESSION['preferences']['genres']) && is_array($_SESSION['preferences']['genres'])) {
  $currentGenres = array_filter(array_map('trim', $_SESSION['preferences']['genres']));
}
if (empty($currentInstruments) && isset($_SESSION['preferences']['instruments']) && is_array($_SESSION['preferences']['instruments'])) {
  $currentInstruments = array_filter(array_map('trim', $_SESSION['preferences']['instruments']));
}

$primaryInstrument = $currentInstruments[0] ?? '';

foreach ($currentGenres as $g) {
  if (!in_array($g, $genreOptions, true)) { $genreOptions[] = $g; }
}
foreach ($currentInstruments as $i) {
  if (!in_array($i, $instrumentOptions, true)) { $instrumentOptions[] = $i; }
}

$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $genres = isset($_POST['genres']) ? array_values(array_filter(array_map('trim', (array)$_POST['genres']))) : [];
  $instruments = isset($_POST['instruments']) ? array_values(array_filter(array_map('trim', (array)$_POST['instruments']))) : [];

  if (!empty($instruments)) {
    $primaryFromPost = isset($_POST['primary_instrument']) ? trim((string)$_POST['primary_instrument']) : '';
    $matchedPrimary = '';
    foreach ($instruments as $inst) {
      if (strcasecmp($inst, $primaryFromPost) === 0) {
        $matchedPrimary = $inst;
        break;
      }
    }
    if ($matchedPrimary === '') {
      $matchedPrimary = $instruments[0];
    }
    $instruments = array_merge([$matchedPrimary], array_values(array_filter($instruments, function($inst) use ($matchedPrimary) {
      return strcasecmp($inst, $matchedPrimary) !== 0;
    })));
    $primaryInstrument = $matchedPrimary;
  } else {
    $primaryInstrument = '';
  }

  // Save to user_preferences table (same as onboarding)
  $genresCsv = implode(', ', $genres);
  $instrumentsCsv = implode(', ', $instruments);
  
  // Insert or update user preferences
  $stmt = $conn->prepare("INSERT INTO user_preferences (username, genres, instruments) VALUES (?, ?, ?) 
                          ON DUPLICATE KEY UPDATE genres = VALUES(genres), instruments = VALUES(instruments)");
  if ($stmt) {
    $stmt->bind_param('sss', $username, $genresCsv, $instrumentsCsv);
    if ($stmt->execute()) {
      $success = 'Preferences updated successfully.';
      $currentGenres = $genres;
      $currentInstruments = $instruments;

      // Keep users table in sync so preferences appear in profile/feed
      if ($hasGenresCol || $hasInstrumentsCol) {
        $update = $conn->prepare("UPDATE users SET ".
          ($hasGenresCol ? "genres = ?" : "genres = genres").
          ", ".
          ($hasInstrumentsCol ? "instruments = ?" : "instruments = instruments").
          " WHERE username = ?");
        if ($update) {
          if ($hasGenresCol && $hasInstrumentsCol) {
            $update->bind_param('sss', $genresCsv, $instrumentsCsv, $username);
          } elseif ($hasGenresCol) {
            $update->bind_param('ss', $genresCsv, $username);
          } else { // instruments only
            $update->bind_param('ss', $instrumentsCsv, $username);
          }
          $update->execute();
          $update->close();
        }
      }

      $_SESSION['preferences']['genres'] = $currentGenres;
      $_SESSION['preferences']['instruments'] = $currentInstruments;
      $_SESSION['preferences']['primary_instrument'] = $primaryInstrument;
    } else {
      $error = 'Failed to update preferences.';
    }
    $stmt->close();
  } else {
    $error = 'Failed to prepare update statement.';
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Edit Preferences</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { --primary:#6c757d; --text:#2b2d42; --muted:#6c757d; --chip:#eef3f3; --chip-active:#5b636a; --bg:#f5f7fa; }
    *{ box-sizing:border-box; }
    body{ margin:0; font-family:'Poppins',sans-serif; background:var(--bg); color:var(--text); }
    .container{ max-width:720px; margin:30px auto; padding:0 16px; }
    .card{ background:#fff; border-radius:14px; padding:24px; box-shadow:0 10px 30px rgba(0,0,0,.06); }
    h1{ margin:0 0 6px; font-size:24px; }
    .muted{ color:var(--muted); font-size:13px; }
    .section{ margin-top:18px; }
    .label-row{ display:flex; align-items:baseline; gap:12px; color:var(--muted); font-size:13px; margin-bottom:8px; }
    .chips{ display:flex; flex-wrap:wrap; gap:10px; }
    .chip{ padding:8px 14px; border-radius:10px; background:var(--chip); color:#173136; cursor:pointer; user-select:none; border:1px solid #e9ecef; transition:.2s; }
    .chip.active{ background:var(--chip-active); color:#fff; border-color:transparent; }
    .footer{ margin-top:22px; display:flex; gap:10px; }
    .btn{ padding:10px 18px; border:none; border-radius:10px; background:var(--primary); color:#fff; font-weight:600; cursor:pointer; }
    .btn-dark{ background:#5b636a; color:#fff; }
    .btn-dark:hover{ filter:brightness(0.95); }
    .btn.secondary{ background:#eef3f3; color:#173136; }
    .msg{ margin:12px 0; }
    .msg.ok{ background:#e6fbf4; color:#0f5132; border:1px solid #badbcc; padding:10px 12px; border-radius:8px; }
    .msg.err{ background:#fdecec; color:#842029; border:1px solid #f5c2c7; padding:10px 12px; border-radius:8px; }
    a.back{ text-decoration:none; color:#173136; font-weight:600; }
    .add-input{ display:none; margin-top:8px; }
    .add-input .row{ display:flex; gap:8px; }
    .add-input input{ flex:1; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; }
    .add-input button{ padding:10px 14px; border:none; border-radius:10px; background:var(--primary); color:#fff; font-weight:600; cursor:pointer; }
    .selected-summary{ display:none; margin-top:12px; padding:12px; border-radius:12px; background:#f0f4f8; border:1px solid #dbe4ea; flex-direction:column; gap:10px; }
    .selected-summary .summary-title{ font-weight:600; font-size:14px; color:#173136; }
    .summary-list{ display:flex; flex-wrap:wrap; gap:8px; }
    .primary-choice{ padding:6px 12px; border-radius:999px; background:#eef1f3; border:1px solid #c9d0d5; color:#173136; cursor:pointer; font-weight:500; transition:.2s; }
    .primary-choice:hover{ filter:brightness(0.96); }
    .primary-choice--active{ background:#5b636a; color:#fff; border-color:#5b636a; box-shadow:0 6px 16px rgba(91,99,106,.18); }
    .summary-hint{ font-size:12px; color:#6c757d; }
  </style>
</head>
<body>
  <div class="container">
    <div class="card">
      <h1>Edit Preferences</h1>
      <div class="muted">Select up to 3 genres and 3 instruments.</div>
      <form method="POST" id="prefForm">
        <div class="section">
          <div class="label-row"><strong>Genre</strong><span class="muted" style="margin-left:auto;">Up to 3</span></div>
          <div class="chips" id="genres">
            <?php foreach ($genreOptions as $g): $active = in_array($g, $currentGenres); ?>
              <div class="chip<?php echo $active ? ' active' : '' ;?>" data-value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></div>
            <?php endforeach; ?>
          </div>
          <div class="add-input" id="genresAdd">
            <div class="row">
              <input type="text" id="genresAddInput" placeholder="Type a genre and press Enter" />
              <button type="button" id="genresAddBtn">Add</button>
            </div>
          </div>
        </div>
        <div class="section">
          <div class="label-row"><strong>Instruments</strong><span class="muted" style="margin-left:auto;">Up to 3</span></div>
          <div class="chips" id="instruments">
            <?php foreach ($instrumentOptions as $i): $active = in_array($i, $currentInstruments); ?>
              <div class="chip<?php echo $active ? ' active' : '' ;?>" data-value="<?= htmlspecialchars($i) ?>"><?= htmlspecialchars($i) ?></div>
            <?php endforeach; ?>
          </div>
          <div class="selected-summary" id="selectedInstrumentsSummary">
            <div class="summary-title">Selected instruments</div>
            <div class="summary-list" id="selectedInstrumentsList"></div>
            <div class="summary-hint">Choose one to display on your profile and feed.</div>
          </div>
          <div class="add-input" id="instrumentsAdd">
            <div class="row">
              <input type="text" id="instrumentsAddInput" placeholder="Type an instrument and press Enter" />
              <button type="button" id="instrumentsAddBtn">Add</button>
            </div>
          </div>
        </div>
        <input type="hidden" name="primary_instrument" id="primaryInstrumentInput" value="<?php echo htmlspecialchars($primaryInstrument); ?>">
        <div class="footer">
          <button class="btn btn-dark" type="submit">Save</button>
          <a class="btn secondary" href="profile.php">Back</a>
        </div>
      </form>
    </div>
  </div>
  <script>
    // SweetAlert2 helpers
    const swalConfirm = async ({
      title = 'Are you sure?',
      text = 'This action cannot be undone.',
      confirmText = 'Yes',
      cancelText = 'Cancel',
      icon = 'warning',
      confirmButtonColor = '#30DFAB',
    } = {}) => {
      return Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        reverseButtons: true,
        focusCancel: true,
        confirmButtonColor,
        cancelButtonColor: '#e0e0e0',
        color: '#173136',
      });
    };
    const toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
    const showToast = (icon, title) => toast.fire({ icon, title });
    const primaryInstrumentInput = document.getElementById('primaryInstrumentInput');

    function showAdd(containerId, show){
      const box = document.getElementById(containerId+'Add');
      if(!box) return;
      box.style.display = show ? 'block' : 'none';
      const input = document.getElementById(containerId+'AddInput');
      if (show && input) setTimeout(()=>input.focus(), 10);
    }

    function addCustomChip(containerId, value){
      value = (value||'').trim();
      if(!value) return;
      const exists = Array.from(document.querySelectorAll('#'+containerId+' .chip')).some(c => c.dataset.value.toLowerCase() === value.toLowerCase());
      if(exists){
        const chip = Array.from(document.querySelectorAll('#'+containerId+' .chip')).find(c => c.dataset.value.toLowerCase() === value.toLowerCase());
        if(chip && !chip.classList.contains('active')) chip.classList.add('active');
        return;
      }
      const container = document.getElementById(containerId);
      const chip = document.createElement('div');
      chip.className = 'chip active';
      chip.dataset.value = value;
      chip.textContent = value;
      container.appendChild(chip);
      if (containerId === 'instruments') { refreshInstrumentSummary(); }
    }

    function refreshInstrumentSummary(){
      const summary = document.getElementById('selectedInstrumentsSummary');
      const list = document.getElementById('selectedInstrumentsList');
      if (!summary || !list) return;
      const activeChips = Array.from(document.querySelectorAll('#instruments .chip.active'));
      if (!activeChips.length) {
        summary.style.display = 'none';
        if (primaryInstrumentInput) primaryInstrumentInput.value = '';
        list.innerHTML = '';
        return;
      }
      const values = activeChips.map(chip => chip.dataset.value).filter(Boolean);
      if (!values.length) {
        summary.style.display = 'none';
        if (primaryInstrumentInput) primaryInstrumentInput.value = '';
        list.innerHTML = '';
        return;
      }
      let currentPrimary = primaryInstrumentInput ? primaryInstrumentInput.value : '';
      if (!currentPrimary || !values.includes(currentPrimary)) {
        currentPrimary = values[0];
        if (primaryInstrumentInput) primaryInstrumentInput.value = currentPrimary;
      }
      summary.style.display = 'flex';
      list.innerHTML = '';
      values.forEach(value => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'primary-choice' + (value === currentPrimary ? ' primary-choice--active' : '');
        btn.textContent = value;
        btn.addEventListener('click', () => {
          if (primaryInstrumentInput) {
            primaryInstrumentInput.value = value;
          }
          refreshInstrumentSummary();
        });
        list.appendChild(btn);
      });
    }

    function setupChips(containerId, onChange) {
      const container = document.getElementById(containerId);
      container.addEventListener('click', (e) => {
        const el = e.target.closest('.chip');
        if (!el) return;
        if ((el.dataset.value||'').toLowerCase() === 'other') { showAdd(containerId, true); return; }
        el.classList.toggle('active');
        if (typeof onChange === 'function') onChange();
      });
    }
    setupChips('genres');
    setupChips('instruments', refreshInstrumentSummary);

    // On submit, build hidden inputs for selected chips
    document.getElementById('prefForm').addEventListener('submit', function(e){
      const form = this;
      ['genres','instruments'].forEach((id)=>{
        form.querySelectorAll('input[name="'+id+'[]"]').forEach(n=>n.remove());
        const values = Array.from(document.querySelectorAll('#'+id+' .chip.active')).map(c=>c.dataset.value);
        if (id === 'instruments') {
          const primaryVal = primaryInstrumentInput ? primaryInstrumentInput.value : '';
          if (primaryVal) {
            const idx = values.indexOf(primaryVal);
            if (idx > -1) {
              values.splice(idx,1);
              values.unshift(primaryVal);
            }
          } else if (values.length && primaryInstrumentInput) {
            primaryInstrumentInput.value = values[0];
          }
        }
        values.forEach(v=>{ const inp=document.createElement('input'); inp.type='hidden'; inp.name=id+'[]'; inp.value=v; form.appendChild(inp); });
      });
    });

    // Add Enter-to-add and button click for custom values
    ['genres','instruments'].forEach((id)=>{
      const input = document.getElementById(id+'AddInput');
      const btn = document.getElementById(id+'AddBtn');
      if (input) {
        input.addEventListener('keydown', (e)=>{
          if (e.key === 'Enter'){
            e.preventDefault();
            addCustomChip(id, input.value);
            input.value = '';
            showAdd(id, false);
          }
        });
      }
      if (btn) {
        btn.addEventListener('click', ()=>{
          addCustomChip(id, input.value);
          input.value = '';
          showAdd(id, false);
        });
      }
    });

    // Show save result as toast
    document.addEventListener('DOMContentLoaded', () => {
      const hadSuccess = <?php echo json_encode(!empty($success)); ?>;
      const hadError = <?php echo json_encode(!empty($error)); ?>;
      if (hadSuccess) showToast('success', 'Preferences updated.');
      if (hadError) showToast('error', 'Failed to update preferences.');
      refreshInstrumentSummary();
    });
  </script>
</body>
</html>
