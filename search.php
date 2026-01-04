<?php
session_start();

// Ensure user is logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// You might include connectdb.php here if search.php interacts with the database
// include 'connectdb.php';

// If you have search logic, it would go here
// For example, handling search queries, fetching results, etc.
// $search_query = isset($_GET['query']) ? $_GET['query'] : '';
// $category = isset($_GET['category']) ? $_GET['category'] : '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap">
  <title>BandMate - Search</title>
  <style>
    /* General Reset & Variables */
    :root {
        --primary-color: #30DFAB;
        --secondary-color: #2A9D8F;
        --dark-color: #264653;
        --light-color: #E9F5F2;
        --accent-color: #F4A261;
        --text-color: #333333;
        --text-light: #777777;
        --white: #FFFFFF;
        --gray-light: #F5F5F5;
        --gray-medium: #E0E0E0;
        --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        --shadow-hover: 0 6px 16px rgba(0, 0, 0, 0.12);
        --border-radius: 12px;
        --border-radius-sm: 8px;
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Poppins', sans-serif;
        background-color: var(--gray-light); /* Consistent background */
        color: var(--text-color);
        line-height: 1.6;
    }

    

    /* Main content container for search.php */
    .content {
        max-width: 1200px;
        margin: 20px auto; /* Centered with auto margins, added some top margin */
        padding: 20px;
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    /* Image Section - Adopted from your provided HTML/CSS */
    .image-section {
        display: flex;
        justify-content: center;
        gap: 30px;
        margin-top: 50px; /* From your example */
        margin-bottom: 30px; /* Added for spacing below */
    }

    .image-box {
        position: relative;
        width: 250px;
        height: 250px;
        border: 5px solid #D9D9D9; /* From your example */
        overflow: hidden;
        border-radius: 10px; /* Rounded corners for consistency */
        box-shadow: var(--shadow); /* Added for consistency */
    }

    .image-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.3s ease-in-out; /* Added hover effect */
    }

    .image-box:hover img {
        transform: scale(1.05); /* Slight zoom on hover */
    }

    .overlay {
        position: absolute;
        bottom: 10px; /* From your example */
        left: 50%;
        transform: translateX(-50%);
        color: #FFFFFF; /* From your example */
        font-weight: bold; /* From your example */
        font-size: 18px; /* From your example */
        background: rgba(0, 0, 0, 0.6); /* From your example */
        padding: 5px 15px; /* From your example */
        border-radius: 5px; /* Added for consistency */
        white-space: nowrap; /* Prevent text wrapping */
    }

    /* Search Bar Specific Styles (example, you might have your own) */
    .search-bar-container {
        display: flex;
        justify-content: center;
        margin-bottom: 30px;
    }

    .search-input {
        width: 100%;
        max-width: 500px;
        padding: 10px 20px;
        border: 1px solid var(--gray-medium);
        border-radius: 25px;
        font-family: 'Poppins', sans-serif;
        font-size: 16px;
        box-shadow: var(--shadow);
    }

    .search-input:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(48, 223, 171, 0.3); /* Focus glow */
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        

        .image-section {
            flex-direction: column;
            align-items: center;
        }

        .image-box {
            width: 90%;
            height: auto;
        }
    }

    @media (max-width: 480px) {
        

        .search-input {
            font-size: 14px;
            padding: 8px 15px;
        }
    }
  </style>
</head>
<body>
<?php include_once 'component/navs.php'; ?>

    <div class="content">
      <div class="image-section">
        <div class="image-box">
          <a href="search.php?category=musicians"><img src="images/Musicianss.jpg" alt="Discover Musicians"></a>
          <div class="overlay">DISCOVER MUSICIANS</div>
        </div>
          <div class="image-box">
            <a href="search.php?category=bands"><img src="images/Bands.jpg" alt="Discover Bands"></a>
            <div class="overlay">DISCOVER BANDS</div>
          </div>
        </div>

        <div class="search-bar-container">
            <input id="search-input" type="text" class="search-input" placeholder="Search bands...">
        </div>

        <div id="search-results">
            <p id="search-hint" style="text-align: center; color: var(--text-light);">
                Enter your search query above or select a category.
            </p>
        </div>

      </div>

  <script>
    const qs = new URLSearchParams(window.location.search);
    const category = qs.get('category') || '';
    const input = document.getElementById('search-input');
    const results = document.getElementById('search-results');
    const hint = document.getElementById('search-hint');

    function bandCard(b) {
      const f = (b.firstname || '').trim();
      const l = (b.lastname || '').trim();
      const ownerName = (f || l) ? `${f} ${l}`.trim() : `@${b.owner_username}`;
      const desc = (b.description || '').trim();
      return `
        <div style="display:flex; gap:12px; background:#fff; border-radius:12px; box-shadow: var(--shadow); padding:14px; align-items:center;">
          <img src="${b.profile_picture || 'images/default.jpg'}" style="width:48px; height:48px; border-radius:50%; object-fit:cover;" alt="">
          <div style="flex:1; min-width:0; overflow:hidden;">
            <div style="font-weight:600; color:#173136;">${escapeHtml(b.name)}</div>
            <div style="font-size:12px; color:#6b7b7e;">Leader: ${escapeHtml(ownerName)}</div>
            ${desc ? `<div style=\"margin-top:4px; font-size:13px; color:#173136; word-wrap:break-word; overflow-wrap:break-word; word-break:break-all; max-width:100%; overflow:hidden;\">${escapeHtml(desc.length > 100 ? desc.substring(0, 100) + '...' : desc)}</div>` : ''}
          </div>
          <a href=\"group_view.php?group_id=${b.id}\" class=\"btn\" style=\"background:#eef3f3;color:#173136;text-decoration:none; padding:8px 12px; border-radius:8px;\">View to join</a>
        </div>
      `;
    }

    function renderBands(list) {
      if (!Array.isArray(list) || list.length === 0) {
        results.innerHTML = '<div class="empty" style="text-align:center; color: var(--text-light);">No bands found.</div>';
        return;
      }
      results.innerHTML = `<div style="display:flex; flex-direction:column; gap:12px;">${list.map(bandCard).join('')}</div>`;
    }

    function escapeHtml(str){
      return String(str || '').replace(/[&<>"]/g, function(s){
        return ({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"})[s] || s;
      });
    }

    let t;
    function doSearch(q=''){
      fetch(`search_bands.php?q=${encodeURIComponent(q)}`)
        .then(r=>r.json())
        .then(j=>{
          if (hint) hint.style.display = 'none';
          if (j && j.success) renderBands(j.bands); else renderBands([]);
        })
        .catch(()=>renderBands([]));
    }

    input?.addEventListener('input', (e)=>{
      clearTimeout(t);
      const q = e.target.value.trim();
      t = setTimeout(()=> doSearch(q), 250);
    });

    // Initial load: always show newest bands (backend limits to 5 when query is empty)
    const qInit = qs.get('q') || '';
    if (input) input.value = qInit;
    doSearch(qInit);
  </script>

</body>
</html>