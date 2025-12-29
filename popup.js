    const popup = document.getElementById('popup');
    const show = document.getElementById('show');
    const close = document.getElementById('close');

    show.onclick = function() {
      popup.style.display = 'flex';
    }

    close.onclick = function() {
      popup.style.display = 'none';
    }

    window.onclick = function(e) {
      if (e.target === popup) {
        popup.style.display = 'none';
      }
    }
