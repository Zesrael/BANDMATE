<?php
session_start();
require_once 'connectdb.php';

// Require login
if (!isset($_SESSION['username'])) {
  header('Location: login.php');
  exit();
}

// Enforce verification flow guard
include_once 'require_verified.php';

$username = $_SESSION['username'];

// Helper to check if users table has columns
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

// Handle POST (save selections)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $genres = isset($_POST['genres']) ? array_map('trim', (array)$_POST['genres']) : [];
  $instruments = isset($_POST['instruments']) ? array_map('trim', (array)$_POST['instruments']) : [];

  // Save to session
  $_SESSION['preferences'] = [
    'genres' => $genres,
    'instruments' => $instruments,
  ];

  // Save to user_preferences table
  $genresCsv = implode(', ', $genres);
  $instrumentsCsv = implode(', ', $instruments);
  
  // Insert or update user preferences
  $stmt = $conn->prepare("INSERT INTO user_preferences (username, genres, instruments) VALUES (?, ?, ?) 
                          ON DUPLICATE KEY UPDATE genres = VALUES(genres), instruments = VALUES(instruments)");
  if ($stmt) {
    $stmt->bind_param('sss', $username, $genresCsv, $instrumentsCsv);
    $stmt->execute();
    $stmt->close();
  }
  
  // Also try saving to users table if columns exist (for backward compatibility)
  if ($hasGenresCol || $hasInstrumentsCol) {
    $parts = [];
    $types = '';
    $values = [];
    if ($hasGenresCol) { $parts[] = 'genres = ?'; $types .= 's'; $values[] = $genresCsv; }
    if ($hasInstrumentsCol) { $parts[] = 'instruments = ?'; $types .= 's'; $values[] = $instrumentsCsv; }
    if (!empty($parts)) {
      $sql = 'UPDATE users SET ' . implode(', ', $parts) . ' WHERE username = ?';
      $types .= 's';
      $values[] = $username;
      $stmt = $conn->prepare($sql);
      if ($stmt) {
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $stmt->close();
      }
    }
  }

  // Mark as onboarded this session
  $_SESSION['onboarded'] = true;

  header('Location: dashboard.php');
  exit();
}

$genreOptions = [
  'Rock','Pop','Jazz','Blues','R&B','Heavy Metal','Alternative Rock','Disco','Classical Music','Progressive Rock','Indie Rock','Other'
];
$instrumentOptions = [
  'Drums','Violin','Keyboard','Electric Guitar','Acoustic Guitar','Bass Guitar','Saxophone','Other'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Welcome to BandMate</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root { --primary:#6c757d; --text:#2b2d42; --muted:#6c757d; --btn:#6c757d; --chip:#eef3f3; --chip-active:#5b636a; --bg:#f8f9fa; }
    *{ box-sizing:border-box; }
    body{ margin:0; font-family:'Poppins',sans-serif; background:var(--bg); color:var(--text); display:flex; min-height:100vh; }
    .container{ margin:auto; width:100%; max-width:560px; background:#fff; border-radius:14px; padding:28px; box-shadow:0 10px 30px rgba(0,0,0,.08); }
    h1{ margin:0; font-size:28px; }
    h1 span{ color:var(--primary); }
    .section{ margin-top:22px; }
    .label-row{ display:flex; align-items:baseline; gap:12px; color:var(--muted); font-size:13px; margin-bottom:8px; }
    .chips{ display:flex; flex-wrap:wrap; gap:10px; }
    .chip{ padding:8px 14px; border-radius:10px; background:var(--chip); color:#173136; cursor:pointer; user-select:none; border:1px solid #e9ecef; transition:.2s; }
    .chip.active{ background:var(--chip-active); color:#fff; border-color:transparent; }
    .hint{ color:var(--muted); font-size:12px; margin-left:auto; }
    .add-input{ display:none; margin-top:8px; }
    .add-input .row{ display:flex; gap:8px; }
    .add-input input{ flex:1; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; }
    .add-input button{ padding:10px 14px; border:none; border-radius:10px; background:var(--btn); color:#fff; font-weight:600; cursor:pointer; }
    .footer{ margin-top:26px; display:flex; justify-content:center; }
    .btn{ padding:12px 28px; border:none; border-radius:24px; background:var(--btn); color:#fff; font-weight:600; cursor:pointer; transition:.2s; }
    .btn-dark{ background:#5b636a; color:#fff; }
    .btn-dark:disabled{ opacity:.5; cursor:not-allowed; }
    .btn:disabled{ opacity:.5; cursor:not-allowed; }
  </style>
</head>
<body>
  <div class="container">
    <h1>Welcome<br/>to <span>BandMate</span></h1>
    <form method="POST" id="onboardForm">
      <div class="section">
        <div class="label-row"><strong>Genre</strong><span class="hint">Select all that apply</span></div>
        <div class="chips" id="genres">
          <?php foreach ($genreOptions as $g): ?>
            <div class="chip" data-value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></div>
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
        <div class="label-row"><strong>Instruments</strong><span class="hint">Select all that apply</span></div>
        <div class="chips" id="instruments">
          <?php foreach ($instrumentOptions as $i): ?>
            <div class="chip" data-value="<?= htmlspecialchars($i) ?>"><?= htmlspecialchars($i) ?></div>
          <?php endforeach; ?>
        </div>
        <div class="add-input" id="instrumentsAdd">
          <div class="row">
            <input type="text" id="instrumentsAddInput" placeholder="Type an instrument and press Enter" />
            <button type="button" id="instrumentsAddBtn">Add</button>
          </div>
        </div>
      </div>
      <input type="hidden" name="genres[]" id="genresInput" />
      <input type="hidden" name="instruments[]" id="instrumentsInput" />
      <div class="footer">
        <button class="btn btn-dark" id="proceedBtn" disabled>Proceed</button>
      </div>
    </form>
  </div>

  <script>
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
      // Prevent duplicates (case-insensitive)
      const exists = Array.from(document.querySelectorAll('#'+containerId+' .chip')).some(c => c.dataset.value.toLowerCase() === value.toLowerCase());
      if(exists) {
        // If exists but not active, toggle it on
        const chip = Array.from(document.querySelectorAll('#'+containerId+' .chip')).find(c => c.dataset.value.toLowerCase() === value.toLowerCase());
        if (chip && !chip.classList.contains('active')) chip.classList.add('active');
        updateHiddenInputs();
        return;
      }
      const container = document.getElementById(containerId);
      const chip = document.createElement('div');
      chip.className = 'chip active';
      chip.dataset.value = value;
      chip.textContent = value;
      container.appendChild(chip);
      updateHiddenInputs();
    }

    function setupChips(containerId, max = Infinity) {
      const container = document.getElementById(containerId);
      container.addEventListener('click', (e) => {
        const el = e.target.closest('.chip');
        if (!el) return;
        // If clicking 'Other', show the input box instead of toggling
        if ((el.dataset.value||'').toLowerCase() === 'other') { showAdd(containerId, true); return; }
        if (el.classList.contains('active')) {
          el.classList.remove('active');
        } else {
          el.classList.add('active');
        }
        updateHiddenInputs();
      });
    }

    function valuesFrom(containerId) {
      return Array.from(document.querySelectorAll('#' + containerId + ' .chip.active')).map(c => c.dataset.value);
    }

    function updateHiddenInputs() {
      const g = valuesFrom('genres');
      const i = valuesFrom('instruments');
      // Reset hidden inputs (use multiple inputs for arrays)
      document.querySelectorAll('input[name="genres[]"]').forEach(n => n.remove());
      document.querySelectorAll('input[name="instruments[]"]').forEach(n => n.remove());
      const form = document.getElementById('onboardForm');
      g.forEach(v => { const inp = document.createElement('input'); inp.type='hidden'; inp.name='genres[]'; inp.value=v; form.appendChild(inp); });
      i.forEach(v => { const inp = document.createElement('input'); inp.type='hidden'; inp.name='instruments[]'; inp.value=v; form.appendChild(inp); });
      document.getElementById('proceedBtn').disabled = (g.length === 0 && i.length === 0);
    }

    // Add handlers for Enter key and Add button to create custom chips
    ['genres','instruments'].forEach((id)=>{
      const input = document.getElementById(id+'AddInput');
      const btn = document.getElementById(id+'AddBtn');
      if (input) {
        input.addEventListener('keydown', (e)=>{
          if (e.key === 'Enter') {
            e.preventDefault();
            addCustomChip(id, input.value);
            input.value = '';
          }
        });
      }
      if (btn) {
        btn.addEventListener('click', ()=>{
          addCustomChip(id, input.value);
          input.value = '';
        });
      }
    });

    setupChips('genres');
    setupChips('instruments');
  </script>
</body>
</html>
