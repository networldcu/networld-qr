/* NETWORLD QR Design Studio 2.2.1 — renderizado local, sin servicios externos. */
(function () {
  'use strict';

  const data = window.NWQRStudioData;
  if (!data || !window.NWQRCode || !window.NWQRRenderSvg) return;

  const output = document.getElementById('qr-output');
  const errorBox = document.getElementById('qr-error');
  const form = document.getElementById('qr-design-form') || document.getElementById('qr-create-form');
  const sizeSelect = document.getElementById('export-size');
  const id = String(data.publicId || 'codigo');
  const isAdvancedDesign = Boolean(data.advancedDesign);
  const presets = {
    classic:   { foreground: '#111827', background: '#ffffff', gradient_end: '#111827', eye_color: '#111827', gradient_enabled: false, module_style: 'square', eye_style: 'square', frame_style: 'none' },
    corporate: { foreground: '#12305a', background: '#ffffff', gradient_end: '#2563eb', eye_color: '#12305a', gradient_enabled: true, module_style: 'rounded', eye_style: 'rounded', frame_style: 'simple' },
    ocean:     { foreground: '#075985', background: '#f0f9ff', gradient_end: '#06b6d4', eye_color: '#075985', gradient_enabled: true, module_style: 'dots', eye_style: 'rounded', frame_style: 'rounded' },
    violet:    { foreground: '#5b21b6', background: '#faf5ff', gradient_end: '#a855f7', eye_color: '#5b21b6', gradient_enabled: true, module_style: 'rounded', eye_style: 'rounded', frame_style: 'rounded' },
    emerald:   { foreground: '#065f46', background: '#ecfdf5', gradient_end: '#10b981', eye_color: '#065f46', gradient_enabled: true, module_style: 'dots', eye_style: 'rounded', frame_style: 'simple' },
    sunset:    { foreground: '#9a3412', background: '#fff7ed', gradient_end: '#f97316', eye_color: '#9a3412', gradient_enabled: true, module_style: 'diamond', eye_style: 'rounded', frame_style: 'bold' },
    rose:      { foreground: '#9f1239', background: '#fff1f2', gradient_end: '#fb7185', eye_color: '#9f1239', gradient_enabled: true, module_style: 'rounded', eye_style: 'rounded', frame_style: 'rounded' },
    midnight:  { foreground: '#dbeafe', background: '#111827', gradient_end: '#60a5fa', eye_color: '#dbeafe', gradient_enabled: true, module_style: 'square', eye_style: 'square', frame_style: 'bold' }
  };

  const state = {
    content: String(data.content || ''),
    design: Object.assign({
      foreground: '#111827', background: '#ffffff', gradient_end: '#111827', eye_color: '#111827',
      gradient_enabled: false, gradient_angle: 45, module_style: 'square', eye_style: 'square',
      logo_shape: 'rounded', logo_scale: 18, logo_bg: '#ffffff', logo_padding: 4,
      frame_style: 'none', frame_text: ''
    }, data.design || {}),
    temporaryLogo: null,
    removeLogo: false
  };

  const field = (name) => form ? form.elements.namedItem(name) : null;
  const get = (name) => {
    const el = field(name);
    if (!el) return state.design[name];
    if (el.type === 'checkbox') return el.checked;
    return el.value;
  };
  const set = (name, value) => {
    const el = field(name);
    if (!el) return;
    if (el.type === 'checkbox') el.checked = Boolean(value);
    else el.value = value;
  };
  const escapeXml = (value) => String(value).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' }[ch]));
  const safeColor = (value, fallback) => /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value) : fallback;
  const clamp = (value, min, max) => Math.max(min, Math.min(max, Number(value) || 0));

  function currentDesign() {
    const activeLogo = state.removeLogo ? null : (state.temporaryLogo || state.design.logo_data || null);
    let moduleStyle = ['square', 'rounded', 'dots', 'diamond'].includes(get('module_style')) ? get('module_style') : 'square';
    // Los módulos de puntos reducen demasiado la superficie de lectura cuando se superpone un logo.
    if (activeLogo && moduleStyle === 'dots') {
      moduleStyle = 'rounded';
      if (form) set('module_style', 'rounded');
    }
    return {
      foreground: safeColor(get('foreground'), '#111827'),
      background: safeColor(get('background'), '#ffffff'),
      gradient_end: safeColor(get('gradient_end'), '#111827'),
      eye_color: safeColor(get('eye_color'), safeColor(get('foreground'), '#111827')),
      gradient_enabled: Boolean(get('gradient_enabled')),
      gradient_angle: clamp(get('gradient_angle'), 0, 360),
      module_style: moduleStyle,
      eye_style: ['square', 'rounded'].includes(get('eye_style')) ? get('eye_style') : 'square',
      logo_shape: ['square', 'rounded', 'circle'].includes(get('logo_shape')) ? get('logo_shape') : 'rounded',
      logo_scale: clamp(get('logo_scale'), 12, 18),
      logo_bg: safeColor(get('logo_bg'), '#ffffff'),
      logo_padding: clamp(get('logo_padding'), 0, 10),
      frame_style: ['none', 'simple', 'rounded', 'bold'].includes(get('frame_style')) ? get('frame_style') : 'none',
      frame_text: String(get('frame_text') || '').slice(0, 60)
    };
  }

  function buildSvg() {
    const design = currentDesign();
    const logo = state.removeLogo ? null : (state.temporaryLogo || state.design.logo_data || null);
    return window.NWQRRenderSvg(state.content, design, { id, advancedDesign: isAdvancedDesign, logo });
  }

  function showError(message) {
    if (!errorBox) return;
    errorBox.hidden = false;
    errorBox.textContent = message;
  }
  function clearError() {
    if (errorBox) errorBox.hidden = true;
  }
  function render() {
    try {
      const markup = buildSvg();
      output.innerHTML = markup;
      clearError();
      updateOutputs();
      return markup;
    } catch (err) {
      showError('No se pudo generar la vista previa. Reduce el contenido o quita temporalmente el logotipo para probar el QR. Detalle: ' + (err && err.message ? err.message : 'error desconocido'));
      return null;
    }
  }
  function updateOutputs() {
    const pairs = [['gradient_angle', 'gradient-angle-value', '°'], ['logo_scale', 'logo-scale-value', '%'], ['logo_padding', 'logo-padding-value', '']];
    pairs.forEach(([name, id, suffix]) => {
      const target = document.getElementById(id);
      if (target) target.textContent = String(clamp(get(name), 0, 360)) + suffix;
    });
  }
  function download(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1500);
  }
  function currentSvgBlob(markup) {
    return new Blob([markup], { type: 'image/svg+xml;charset=utf-8' });
  }
  function downloadSvg() {
    const markup = render();
    if (!markup) return;
    download(currentSvgBlob(markup), 'networld-qr-' + id + '.svg');
  }
  function downloadPng() {
    const markup = render();
    if (!markup) return;
    const resolution = sizeSelect ? clamp(sizeSelect.value, 512, 4000) : 2048;
    const svgUrl = URL.createObjectURL(currentSvgBlob(markup));
    const img = new Image();
    img.onload = () => {
      const canvas = document.createElement('canvas');
      canvas.width = resolution;
      canvas.height = Math.round(resolution * (img.naturalHeight / img.naturalWidth));
      const ctx = canvas.getContext('2d');
      if (!ctx) { URL.revokeObjectURL(svgUrl); showError('Este navegador no permite crear el PNG.'); return; }
      ctx.fillStyle = currentDesign().background;
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      URL.revokeObjectURL(svgUrl);
      canvas.toBlob((blob) => {
        if (blob) download(blob, 'networld-qr-' + id + '-' + resolution + 'px.png');
        else showError('No se pudo crear el archivo PNG.');
      }, 'image/png');
    };
    img.onerror = () => { URL.revokeObjectURL(svgUrl); showError('No se pudo convertir el diseño a PNG.'); };
    img.src = svgUrl;
  }
  function exportPdf() {
    const markup = render();
    if (!markup) return;
    const win = window.open('', '_blank');
    if (!win) { showError('El navegador bloqueó la ventana de impresión. Permite las ventanas emergentes para exportar PDF.'); return; }
    const html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>NETWORLD QR ' + escapeXml(id) + '</title><style>@page{size:auto;margin:15mm}html,body{margin:0;padding:0;font-family:Arial,sans-serif}body{min-height:100vh;display:grid;place-items:center}.sheet{width:min(100%,170mm);display:grid;place-items:center}.sheet svg{width:100%;height:auto;max-height:250mm;object-fit:contain}@media print{body{min-height:0}.sheet{width:100%}}</style></head><body><main class="sheet">' + markup + '</main></body></html>';
    win.document.open();
    win.document.write(html);
    win.document.close();
    window.setTimeout(() => { win.focus(); win.print(); }, 300);
  }

  window.NWQRStudioRender = function (content) { if (typeof content === 'string') state.content = content; return render(); };
  if (output) render();

  if (form) {
    form.addEventListener('input', () => render());
    form.addEventListener('change', (event) => {
      const target = event.target;
      if (target && target.name === 'template') applyTemplate(target.value);
      if (target && target.name === 'remove_logo') { state.removeLogo = target.checked; state.temporaryLogo = null; }
      render();
    });
    const logoInput = document.getElementById('design-logo-file') || document.querySelector('#qr-create-form input[name="logo"]');
    if (logoInput) logoInput.addEventListener('change', () => {
      const file = logoInput.files && logoInput.files[0];
      if (!file) { state.temporaryLogo = null; render(); return; }
      if (!/^image\/(png|jpeg|webp)$/.test(file.type) || file.size > 204800) {
        logoInput.value = '';
        showError('El logotipo debe ser PNG, JPG o WebP y no superar 200 KB.');
        return;
      }
      const reader = new FileReader();
      reader.onload = () => { state.temporaryLogo = String(reader.result || ''); state.removeLogo = false; const remove = document.getElementById('remove-logo'); if (remove) remove.checked = false; render(); };
      reader.onerror = () => showError('No se pudo leer el logotipo seleccionado.');
      reader.readAsDataURL(file);
    });
  }

  function applyTemplate(name) {
    const preset = presets[name];
    if (!preset || !form) return;
    Object.keys(preset).forEach((key) => set(key, preset[key]));
  }

  const templateSelect = document.getElementById('design-template') || document.querySelector('#qr-create-form select[name="template"]');
  if (templateSelect) {
    templateSelect.value = state.design.template || 'classic';
    templateSelect.addEventListener('change', () => { applyTemplate(templateSelect.value); render(); });
  }

  const png = document.getElementById('download-png');
  const svg = document.getElementById('download-svg');
  const pdf = document.getElementById('download-pdf');
  if (png) png.addEventListener('click', downloadPng);
  if (svg) svg.addEventListener('click', downloadSvg);
  if (pdf) pdf.addEventListener('click', exportPdf);
})();
