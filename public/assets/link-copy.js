'use strict';

document.addEventListener('click', async event => {
  const button = event.target.closest('[data-copy-url]');
  if (!button) return;
  const status = document.getElementById('link-copy-status');
  try {
    await navigator.clipboard.writeText(button.dataset.copyUrl);
    status.textContent = button.dataset.copySuccess || 'URL corta copiada.';
  } catch {
    status.textContent = button.dataset.copyFallback || 'Mantén pulsada la URL corta o selecciónala para copiarla.';
  }
});
