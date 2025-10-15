(function () {
  // Minimal JS to add interactivity: language toggle, tabs, details toggle, modal, seats compute & calendar links

  const LANG = { current: 'fr' };
  const translations = {
    en: {
      'Aperçu': 'Overview', 'Tournois': 'Tournaments', 'Programme': 'Schedule', 'Stands & invités': 'Guests & Vendors', 'Infos & contact': 'Info & Contact',
      'S\'inscrire': 'Register', 'Voir les tournois': 'See tournaments', 'Souper': 'Communal supper', 'Places': 'Seats', 'Actualiser': 'Refresh', 'Ajouter au calendrier': 'Add to calendar'
    },
    fr: {}
  };

  // Language toggle
  document.getElementById('langToggle').addEventListener('click', () => {
    LANG.current = LANG.current === 'fr' ? 'en' : 'fr';
    // For brevity: switch a few labels (expand as needed). If you need full translation, use data attributes for text nodes.
    const tabMap = { 'Aperçu': 'Overview', 'Tournois': 'Tournaments', 'Programme': 'Schedule', 'Stands & invités': 'Guests & Vendors', 'Infos & contact': 'Info & Contact' };
    document.querySelectorAll('.tab').forEach(btn => {
      const t = btn.textContent.trim();
      if (LANG.current === 'en') {
        if (tabMap[t]) btn.textContent = tabMap[t];
      } else {
        // revert to French: simple static mapping for this demo
        const inv = Object.fromEntries(Object.entries(tabMap).map(([k, v]) => [v, k]));
        const txt = btn.textContent.trim(); if (inv[txt]) btn.textContent = inv[txt];
      }
    });
    document.getElementById('openRegister').textContent = (LANG.current === 'fr' ? 'S\'inscrire' : 'Register');
  });

  // Tabs scroll
  document.querySelectorAll('.tab').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      const id = btn.dataset.tab;
      const el = document.getElementById(id);
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  // details toggle
  window.toggleDetails = function (btn) {
    const card = btn.closest('.t-card');
    const det = card.querySelector('.t-details');
    if (det) det.style.display = (det.style.display === 'block') ? 'none' : 'block';
  };

  // Register modal wiring
  const modal = document.getElementById('modal');
  const regForm = document.getElementById('modalForm').getElementsByTagName('div')[0].getElementsByTagName('form')[0];
  document.getElementById('openRegister').addEventListener('click', () => {
    // generic open: no signup id -> user picks ticket type for general event
    modal.classList.add('open'); modal.style.display = 'flex'; modal.setAttribute('aria-hidden', 'false');
  });

  document.querySelectorAll('.open-register').forEach(btn => {
    btn.addEventListener('click', (e) => {
      // const id = btn.dataset.signup;
      // document.getElementById('formSignupId').value = id;
      // // display capacity if available
      // const card = btn.closest('.t-card');
      // const cap = card ? parseInt(card.dataset.capacity || 0) : 0;
      // const reg = card ? parseInt(card.dataset.registered || 0) : 0;
      // const seatsLeft = cap>0 ? (cap - reg) : null;
      // const msg = seatsLeft===null ? 'Inscription ouverte' : (seatsLeft>0 ? 'Places restantes: '+seatsLeft : 'Complet — inscription impossible');
      // document.getElementById('modalMessage').textContent = msg;
      modal.classList.add('open'); modal.style.display = 'flex'; modal.setAttribute('aria-hidden', 'false');
    });
  });

  document.getElementById('modalCancel').addEventListener('click', closeModal);
  document.getElementById('modalClose').addEventListener('click', closeModal);

  modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
  function closeModal() { modal.classList.remove('open'); modal.style.display = 'none'; modal.setAttribute('aria-hidden', 'true'); regForm.reset(); }

  // Form submit: we leave handling to the WP plugin — here we demonstrate a fetch to admin-ajax or REST endpoint if available.
  /*regForm.addEventListener('submit', function(e){
    closeModal();
  });*/

  // Seats computation & refresh button
  function updateSeatsFromDatas() {
    document.querySelectorAll('.t-card').forEach(card => {
      const cap = parseInt(card.dataset.capacity || 0);
      const reg = parseInt(card.dataset.registered || 0);
      const leftNode = card.querySelector('.seats-left');
      if (leftNode) {
        if (cap > 0) { leftNode.textContent = reg + ' / ' + cap; }
        else { leftNode.textContent = '—'; }
      }
    });
  }
  updateSeatsFromDatas();

  // Refresh single seat via potential API; fallback no-op if endpoint absent
  document.querySelectorAll('[data-refresh]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id = btn.dataset.refresh;
      const card = document.querySelector('.t-card[data-id="' + id + '"]');
      if (!card) return;
      // attempt to fetch availability from a REST endpoint your plugin could provide
      try {
        const resp = await fetch('/wp-json/nocturnus/v1/availability?signup_id=' + encodeURIComponent(id));
        if (!resp.ok) throw new Error('no');
        const data = await resp.json(); // expected { registered: number }
        if (data && typeof data.registered === 'number') {
          card.dataset.registered = String(data.registered);
          updateSeatsFromDatas();
        }
      } catch (err) {
        // no endpoint — show a tiny notice (no network by default)
        const leftNode = card.querySelector('.seats-left');
        if (leftNode) { leftNode.textContent = (card.dataset.registered || '—') + (card.dataset.capacity ? ' / ' + card.dataset.capacity : ''); }
        alert('Actualisation indisponible (endpoint non trouvé)');
      }
    });
  });

  // Calendar link generation: Google & iCal
  function fmtDateForGoogle(d) {
    return encodeURIComponent(d.toISOString().replace(/-|:|\.\d+/g, ''));
  }

  function buildICal(obj) {
    // obj: {title, startISO, endISO, description, location}
    const start = obj.startISO.replace(/:/g, '');
    const end = obj.endISO.replace(/:/g, '');
    const ics = [
      'BEGIN:VCALENDAR', 'VERSION:2.0', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
      'DTSTART:' + start, 'DTEND:' + end, 'SUMMARY:' + obj.title, 'DESCRIPTION:' + obj.description, 'LOCATION:' + obj.location,
      'END:VEVENT', 'END:VCALENDAR'
    ].join('\r\n');
    return 'data:text/calendar;charset=utf8,' + encodeURIComponent(ics);
  }

  document.querySelectorAll('.cal-add').forEach(a => {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      const startISO = this.dataset.start; // e.g. 2025-11-15T10:00:00
      const title = this.dataset.title || document.title;
      // default duration: 2 hours
      const start = new Date(startISO);
      const end = new Date(start.getTime() + 1000 * 60 * 60 * 2);
      // Google Calendar link
      const gstart = start.toISOString().replace(/-|:|\.\d+/g, '');
      const gend = end.toISOString().replace(/-|:|\.\d+/g, '');
      const gurl = 'https://www.google.com/calendar/render?action=TEMPLATE&text=' + encodeURIComponent(title) + '&dates=' + gstart + '/' + gend + '&details=' + encodeURIComponent('Nocturnus Games') + '&location=' + encodeURIComponent('RLC Totem, Sion');
      // iCal
      const ics = buildICal({ title: title, startISO: start.toISOString().replace(/-|:|\.\d+/g, ''), endISO: end.toISOString().replace(/-|:|\.\d+/g, ''), description: 'Nocturnus Games', location: 'RLC Totem, Sion' });

      // small chooser: open Google in new tab; also offer download link for iCal
      const choice = confirm('Ouvrir Google Calendar ? (Annuler pour télécharger un fichier .ics)');
      if (choice) window.open(gurl, '_blank'); else window.location.href = ics;
    });
  });

  // Simple search/filter
  document.getElementById('filterGame').addEventListener('change', function () { filterAndSearch(); });
  document.getElementById('searchT').addEventListener('input', function () { filterAndSearch(); });
  document.getElementById('jumpTournaments').addEventListener('click', function () { document.getElementById('tournaments').scrollIntoView({ behavior: 'smooth' }); });

  function filterAndSearch() {
    const f = document.getElementById('filterGame').value;
    const q = document.getElementById('searchT').value.trim().toLowerCase();
    document.querySelectorAll('.t-card').forEach(card => {
      const id = (card.querySelector('.t-icon') || {}).textContent || '';
      const title = (card.querySelector('.t-name') || {}).textContent || '';
      const game = (card.querySelector('.t-game') || {}).textContent || '';
      let ok = true;
      if (f !== 'all' && id !== f) ok = false;
      if (q && !(title.toLowerCase().includes(q) || game.toLowerCase().includes(q) || (card.textContent || '').toLowerCase().includes(q))) ok = false;
      card.style.display = ok ? 'grid' : 'none';
    });
  }

  // Carousel functionality

  const carousel = document.querySelector('.carousel');
  if (!carousel) return;

  const images = carousel.querySelectorAll('.carousel-img');
  const dots = carousel.querySelectorAll('.dot');
  let currentIndex = 0;
  let interval;

  function showImage(index) {
    images.forEach(img => img.classList.remove('active'));
    dots.forEach(dot => dot.classList.remove('active'));

    images[index].classList.add('active');
    dots[index].classList.add('active');
    currentIndex = index;
  }

  function nextImage() {
    const next = (currentIndex + 1) % images.length;
    showImage(next);
  }

  // Event listeners for dots
  dots.forEach((dot, index) => {
    dot.addEventListener('click', () => {
      clearInterval(interval);
      showImage(index);
      startAutoplay();
    });
  });

  // Start autoplay
  function startAutoplay() {
    interval = setInterval(nextImage, 5000); // Change image every 5 seconds
  }

  // Pause on hover
  carousel.addEventListener('mouseenter', () => clearInterval(interval));
  carousel.addEventListener('mouseleave', startAutoplay);

  // Start the carousel
  startAutoplay();


})();