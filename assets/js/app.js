document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const toggle = document.getElementById('sidebarToggle');
  const backdrop = document.getElementById('sidebarBackdrop');
  const closeButton = document.getElementById('sidebarClose');
  const closeSidebar = () => {
    if (sidebar) sidebar.classList.remove('show');
    if (backdrop) backdrop.classList.remove('show');
    document.body.classList.remove('sidebar-open');
    if (toggle) {
      toggle.setAttribute('aria-expanded', 'false');
      toggle.setAttribute('aria-label', 'Buka menu');
    }
  };
  if (toggle && sidebar) {
    toggle.addEventListener('click', () => {
      const isOpen = sidebar.classList.toggle('show');
      if (backdrop) backdrop.classList.toggle('show', isOpen);
      document.body.classList.toggle('sidebar-open', isOpen);
      toggle.setAttribute('aria-expanded', String(isOpen));
      toggle.setAttribute('aria-label', isOpen ? 'Tutup menu' : 'Buka menu');
    });
  }
  if (closeButton) closeButton.addEventListener('click', closeSidebar);
  if (backdrop) backdrop.addEventListener('click', closeSidebar);
  if (sidebar) {
    sidebar.querySelectorAll('.sidebar-nav a').forEach(link => {
      link.addEventListener('click', closeSidebar);
    });
  }
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeSidebar();
  });

  document.querySelectorAll('[data-image-preview-input]').forEach(input => {
    const preview = document.getElementById(input.dataset.previewTarget || '');
    const image = preview?.querySelector('[data-image-preview-image]');
    const placeholder = preview?.querySelector('[data-image-preview-placeholder]');
    if (!preview || !image || !placeholder) return;

    let objectUrl = null;
    const showInitialImage = () => {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = null;
      const initialUrl = image.dataset.initialSrc || '';
      if (initialUrl) image.src = initialUrl;
      else image.removeAttribute('src');
      image.classList.toggle('d-none', !initialUrl);
      placeholder.classList.toggle('d-none', Boolean(initialUrl));
    };

    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) {
        showInitialImage();
        return;
      }

      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        showInitialImage();
        return;
      }

      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);
      image.src = objectUrl;
      image.classList.remove('d-none');
      placeholder.classList.add('d-none');
    });
  });

  const liveClock = document.querySelector('[data-live-clock]');
  if (liveClock) {
    const timeElement = liveClock.querySelector('[data-clock-time]');
    const dateElement = liveClock.querySelector('[data-clock-date]');
    const serverTimestamp = Number(liveClock.dataset.serverNow);
    if (timeElement && dateElement && Number.isFinite(serverTimestamp)) {
      const performanceAtRender = performance.now();
      const timeFormatter = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23'
      });
      const dateFormatter = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric'
      });
      const updateClock = () => {
        const now = new Date(serverTimestamp + performance.now() - performanceAtRender);
        const dateText = dateFormatter.format(now);
        const timeParts = timeFormatter.formatToParts(now);
        timeElement.textContent = ['hour', 'minute', 'second']
          .map(type => timeParts.find(part => part.type === type)?.value || '00')
          .join(':');
        timeElement.dateTime = now.toISOString();
        dateElement.textContent = dateText.charAt(0).toLocaleUpperCase('id-ID') + dateText.slice(1);
      };

      updateClock();
      window.setInterval(updateClock, 1000);
    }
  }
});
