<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Band - BandMate</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root { --primary-color:#30DFAB; --text:#111827; --muted:#6b7280; --border:#e5e7eb; --bg:#f9fafb; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Poppins, system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: var(--bg); color: var(--text); }
    .container { max-width: 600px; margin: 40px auto; padding: 24px; background: white; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
    .form-group { margin-bottom: 16px; }
    label { display: block; font-weight: 500; margin-bottom: 6px; color: var(--text); }
    input, textarea, select { width: 100%; padding: 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; }
    .btn { padding: 12px 24px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; text-align: center; }
    .btn-primary { background: var(--primary-color); color: white; }
    .btn-secondary { background: #6c757d; color: white; margin-left: 10px; }
    .current-image { width: 80px; height: 80px; border-radius: 8px; object-fit: cover; margin-bottom: 10px; }
    
    /* Tag Selection Styles */
    .tag-option {
      display: inline-block;
      padding: 8px 16px;
      background: #f3f4f6;
      border: 1px solid var(--border);
      border-radius: 20px;
      cursor: pointer;
      font-size: 14px;
      color: var(--text);
      transition: all 0.2s ease;
      user-select: none;
      margin: 4px;
    }
    .tag-option:hover {
      background: #e5e7eb;
      border-color: var(--primary-color);
    }
    .tag-option.selected {
      background: var(--primary-color);
      color: white;
      border-color: var(--primary-color);
    }
    /* Both genre and instruments use the same grey color when selected */
    .tag-option.selected {
      background: #6b7280;
      color: white;
      border-color: #6b7280;
    }
  </style>
</head>
<body>
  <div class="container">
    <h2><i class="fa-solid fa-edit"></i> Edit Band</h2>
    
    <form method="post" action="update_group.php" enctype="multipart/form-data">
      <input type="hidden" name="id" value="<?php echo $id; ?>">
      
      <div class="form-group">
        <label for="name">Band Name</label>
        <input type="text" name="name" id="name" value="<?php echo htmlspecialchars($band['name']); ?>" required>
      </div>
      
      <div class="form-group">
        <label for="description">Description</label>
        <textarea name="description" id="description" rows="4"><?php echo htmlspecialchars($band['description'] ?? ''); ?></textarea>
      </div>
      
      <!-- Genre Selection -->
      <div class="form-group">
        <label>Genre</label>
        <div class="tag-selection" data-field="genre" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <span class="tag-option" data-value="Rock">Rock</span>
          <span class="tag-option" data-value="Pop">Pop</span>
          <span class="tag-option" data-value="Jazz">Jazz</span>
          <span class="tag-option" data-value="Blues">Blues</span>
          <span class="tag-option" data-value="R&B">R&B</span>
          <span class="tag-option" data-value="Heavy Metal">Heavy Metal</span>
          <span class="tag-option" data-value="Alternative Rock">Alternative Rock</span>
          <span class="tag-option" data-value="Disco">Disco</span>
          <span class="tag-option" data-value="Classical Music">Classical Music</span>
          <span class="tag-option" data-value="Progressive Rock">Progressive Rock</span>
          <span class="tag-option" data-value="Indie Rock">Indie Rock</span>
          <span class="tag-option" data-value="Other">Other</span>
        </div>
        <input type="hidden" name="genre" id="genre-input" value="<?php echo htmlspecialchars($band['genre'] ?? ''); ?>">
        <input type="text" id="genre-other-input" placeholder="Please specify genre..." style="display:none; padding:10px; border:1px solid var(--border); border-radius:8px; margin-top:8px; width:100%;">
      </div>
      
      <!-- Instruments Selection -->
      <div class="form-group">
        <label>Instruments</label>
        <div class="tag-selection" data-field="instruments" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <span class="tag-option" data-value="Drums">Drums</span>
          <span class="tag-option" data-value="Violin">Violin</span>
          <span class="tag-option" data-value="Keyboard">Keyboard</span>
          <span class="tag-option" data-value="Electric Guitar">Electric Guitar</span>
          <span class="tag-option" data-value="Acoustic Guitar">Acoustic Guitar</span>
          <span class="tag-option" data-value="Bass Guitar">Bass Guitar</span>
          <span class="tag-option" data-value="Saxophone">Saxophone</span>
          <span class="tag-option" data-value="Other">Other</span>
        </div>
        <input type="hidden" name="instruments" id="instruments-input" value="<?php echo htmlspecialchars($band['instruments'] ?? ''); ?>">
        <input type="text" id="instruments-other-input" placeholder="Please specify instruments..." style="display:none; padding:10px; border:1px solid var(--border); border-radius:8px; margin-top:8px; width:100%;">
      </div>
      
      <div class="form-group">
        <label>Current Profile Picture</label>
        <?php if (!empty($band['profile_picture'])): ?>
          <img src="<?php echo htmlspecialchars($band['profile_picture']); ?>" alt="Current band picture" class="current-image">
        <?php endif; ?>
        <label for="profile_picture">Change Profile Picture (optional)</label>
        <input type="file" name="profile_picture" id="profile_picture" accept="image/*">
      </div>
      
      <div style="margin-top: 24px;">
        <button type="submit" class="btn btn-primary">
          <i class="fa-solid fa-save"></i> Update Band
        </button>
        <a href="groups.php" class="btn btn-secondary">
          <i class="fa-solid fa-times"></i> Cancel
        </a>
      </div>
    </form>
  </div>

  <script>
    // Initialize form with existing values
    document.addEventListener('DOMContentLoaded', function() {
      const genreInput = document.getElementById('genre-input');
      const instrumentsInput = document.getElementById('instruments-input');
      
      // Set initial genre selection (multiple genres)
      if (genreInput.value) {
        const genres = genreInput.value.split(', ');
        genres.forEach(genre => {
          const genreTag = document.querySelector(`.tag-selection[data-field="genre"] .tag-option[data-value="${genre}"]`);
          if (genreTag) {
            genreTag.classList.add('selected');
          } else {
            // It's a custom genre
            const otherTag = document.querySelector('.tag-selection[data-field="genre"] .tag-option[data-value="Other"]');
            const otherInput = document.getElementById('genre-other-input');
            if (otherTag && otherInput) {
              otherTag.classList.add('selected');
              otherInput.style.display = 'block';
              otherInput.value = genre;
            }
          }
        });
      }
      
      // Set initial instruments selection
      if (instrumentsInput.value) {
        const instruments = instrumentsInput.value.split(', ');
        instruments.forEach(instrument => {
          const tag = document.querySelector(`.tag-selection[data-field="instruments"] .tag-option[data-value="${instrument}"]`);
          if (tag) {
            tag.classList.add('selected');
          } else {
            // Custom instrument - add to other input
            const otherTag = document.querySelector('.tag-selection[data-field="instruments"] .tag-option[data-value="Other"]');
            const otherInput = document.getElementById('instruments-other-input');
            if (otherTag && otherInput) {
              otherTag.classList.add('selected');
              otherInput.style.display = 'block';
              otherInput.value = instrument;
            }
          }
        });
      }
      
      // Tag Selection Functionality (same as create form)
      const tagSelections = document.querySelectorAll('.tag-selection');
      
      tagSelections.forEach(selection => {
        const field = selection.getAttribute('data-field');
        const hiddenInput = document.getElementById(field + '-input');
        const otherInput = document.getElementById(field + '-other-input');
        const tags = selection.querySelectorAll('.tag-option');
        
        // Handle other input changes
        if (otherInput) {
          otherInput.addEventListener('input', function() {
            if (field === 'genre') {
              // For genre, combine other input with selected tags
              const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
              const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
              if (this.value.trim()) {
                tagValues.push(this.value.trim());
              }
              hiddenInput.value = tagValues.join(', ');
            } else if (field === 'instruments') {
              const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
              const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
              if (this.value.trim()) {
                tagValues.push(this.value.trim());
              }
              hiddenInput.value = tagValues.join(', ');
            }
          });
        }
        
        tags.forEach(tag => {
          tag.addEventListener('click', function() {
            const value = this.getAttribute('data-value');
            
            if (field === 'genre') {
              // Multiple selection for genre (same as instruments)
              this.classList.toggle('selected');
              
              // Show/hide other input based on Other selection
              const otherSelected = selection.querySelector('.tag-option[data-value="Other"].selected');
              if (otherSelected) {
                otherInput.style.display = 'block';
              } else {
                otherInput.style.display = 'none';
                otherInput.value = '';
              }
              
              // Update hidden input
              const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
              const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
              if (otherInput.value.trim()) {
                tagValues.push(otherInput.value.trim());
              }
              hiddenInput.value = tagValues.join(', ');
            } else if (field === 'instruments') {
              this.classList.toggle('selected');
              
              const otherSelected = selection.querySelector('.tag-option[data-value="Other"].selected');
              if (otherSelected) {
                otherInput.style.display = 'block';
              } else {
                otherInput.style.display = 'none';
                otherInput.value = '';
              }
              
              const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
              const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
              if (otherInput.value.trim()) {
                tagValues.push(otherInput.value.trim());
              }
              hiddenInput.value = tagValues.join(', ');
            }
          });
        });
      });
    });
  </script>
</body>
</html>
