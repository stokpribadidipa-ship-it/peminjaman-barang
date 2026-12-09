document.addEventListener('DOMContentLoaded', () => {
  const backupForm = document.querySelector('[data-backup-form]');
  if (backupForm) {
    backupForm.addEventListener('submit', () => {
      const button = backupForm.querySelector('button[type="submit"]');
      if (!button) return;
      button.disabled = true;
      button.querySelector('.button-label')?.classList.add('d-none');
      button.querySelector('.button-loading')?.classList.remove('d-none');
    });
  }

  const restoreForm = document.querySelector('[data-restore-form]');
  const fileInput = document.querySelector('[data-backup-file]');
  const openModalButton = document.querySelector('[data-open-restore-modal]');
  const confirmButton = document.querySelector('[data-confirm-restore]');
  const selectedFile = document.querySelector('[data-selected-file]');
  const confirmFile = document.querySelector('[data-confirm-file]');
  const confirmSize = document.querySelector('[data-confirm-size]');
  const modalElement = document.getElementById('restoreConfirmModal');

  if (!restoreForm || !fileInput || !openModalButton || !confirmButton || !modalElement) return;

  const formatBytes = bytes => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    if (bytes < 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
  };

  fileInput.addEventListener('change', () => {
    const file = fileInput.files?.[0];
    if (!file) {
      selectedFile.classList.add('d-none');
      openModalButton.disabled = true;
      return;
    }
    selectedFile.textContent = `${file.name} - ${formatBytes(file.size)}`;
    selectedFile.classList.remove('d-none');
    openModalButton.disabled = !file.name.toLowerCase().endsWith('.sql') || file.size > 256 * 1024 * 1024;
  });

  openModalButton.addEventListener('click', () => {
    const file = fileInput.files?.[0];
    if (!file) return;
    confirmFile.textContent = file.name;
    confirmSize.textContent = formatBytes(file.size);
    bootstrap.Modal.getOrCreateInstance(modalElement).show();
  });

  confirmButton.addEventListener('click', () => {
    confirmButton.disabled = true;
    confirmButton.querySelector('.button-label')?.classList.add('d-none');
    confirmButton.querySelector('.button-loading')?.classList.remove('d-none');
    restoreForm.submit();
  });
});
