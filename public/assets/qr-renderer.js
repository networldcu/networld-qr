(function () {
  'use strict';

  const defaults = {
    foreground: '#111827', background: '#ffffff', gradient_end: '#111827', eye_color: '#111827',
    gradient_enabled: false, gradient_angle: 45, module_style: 'square', eye_style: 'square',
    logo_shape: 'rounded', logo_scale: 18, logo_bg: '#ffffff', logo_padding: 4,
    frame_style: 'none', frame_text: ''
  };
  const escapeXml = value => String(value).replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;'
  }[ch]));

  function isFinderCell(x, y, n) {
    return (x < 7 && y < 7) || (x >= n - 7 && y < 7) || (x < 7 && y >= n - 7);
  }

  function finderMarkup(x, y, style, color, bg) {
    // Los localizadores conservan una geometría cuadrada/rounded para mantener la lectura fiable.
    const radius = style === 'rounded' ? 1.0 : 0;
    return '<rect x="' + x + '" y="' + y + '" width="7" height="7" rx="' + radius + '" fill="' + color + '"/>' +
      '<rect x="' + (x + 1) + '" y="' + (y + 1) + '" width="5" height="5" rx="' + (style === 'rounded' ? .7 : 0) + '" fill="' + bg + '"/>' +
      '<rect x="' + (x + 2) + '" y="' + (y + 2) + '" width="3" height="3" rx="' + (style === 'rounded' ? .45 : 0) + '" fill="' + color + '"/>';
  }

  window.NWQRRenderSvg = function (content, design, options) {
    const d = Object.assign({}, defaults, design);
    for (const key of ['foreground','background','gradient_end','eye_color','logo_bg']) {
      d[key] = /^#[0-9a-f]{6}$/i.test(d[key]) ? d[key] : defaults[key];
    }
    for (const [key,min,max] of [['gradient_angle',0,360],['logo_scale',12,18],['logo_padding',0,10]]) {
      d[key] = Math.max(min, Math.min(max, Number(d[key]) || 0));
    }
    const logo = typeof options.logo === 'string' && /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(options.logo)
      ? options.logo : null;
    if (logo && d.module_style === 'dots') d.module_style = 'rounded';
    const brandMark = false;
    const level = (logo || brandMark) ? 'H' : 'M';
    const matrix = window.NWQRCode.generate(content, level);
    const id = String(options.id).replace(/[^a-zA-Z0-9_-]/g, '');
    const n = matrix.length;
    const quiet = 4;
    const text = String(d.frame_text || '').trim().slice(0, 60);
    const textHeight = text ? 5.5 : 0;
    const outer = d.frame_style === 'none' ? 2 : 4;
    const qrSize = n + quiet * 2;
    const width = qrSize + outer * 2;
    const height = qrSize + outer * 2 + textHeight;
    const qrX = outer;
    const qrY = outer;
    const fillId = 'nwqr-gradient-' + id;
    const angle = d.gradient_angle * Math.PI / 180;
    const x1 = (50 - Math.cos(angle) * 50).toFixed(2) + '%';
    const y1 = (50 - Math.sin(angle) * 50).toFixed(2) + '%';
    const x2 = (50 + Math.cos(angle) * 50).toFixed(2) + '%';
    const y2 = (50 + Math.sin(angle) * 50).toFixed(2) + '%';
    const moduleFill = d.gradient_enabled ? 'url(#' + fillId + ')' : d.foreground;
    let modules = '';

    for (let y = 0; y < n; y++) {
      for (let x = 0; x < n; x++) {
        if (!matrix[y][x] || isFinderCell(x, y, n)) continue;
        const px = qrX + quiet + x;
        const py = qrY + quiet + y;
        if (d.module_style === 'dots') {
          modules += '<circle cx="' + (px + .5) + '" cy="' + (py + .5) + '" r=".39"/>';
        } else if (d.module_style === 'rounded') {
          modules += '<rect x="' + (px + .04) + '" y="' + (py + .04) + '" width=".92" height=".92" rx=".25"/>';
        } else if (d.module_style === 'diamond') {
          modules += '<path d="M ' + (px + .5) + ' ' + py + ' L ' + (px + 1) + ' ' + (py + .5) + ' L ' + (px + .5) + ' ' + (py + 1) + ' L ' + px + ' ' + (py + .5) + ' Z"/>';
        } else {
          modules += '<rect x="' + px + '" y="' + py + '" width="1" height="1"/>';
        }
      }
    }

    const eyeColor = d.eye_color;
    const eyes = finderMarkup(qrX + quiet, qrY + quiet, d.eye_style, eyeColor, d.background) +
      finderMarkup(qrX + quiet + n - 7, qrY + quiet, d.eye_style, eyeColor, d.background) +
      finderMarkup(qrX + quiet, qrY + quiet + n - 7, d.eye_style, eyeColor, d.background);

    let logoMarkup = '';
    if (logo || brandMark) {
      const box = Math.max(5, Math.min(22, n * d.logo_scale / 100));
      const pad = d.logo_padding * .12;
      const x = qrX + quiet + (n - box) / 2;
      const y = qrY + quiet + (n - box) / 2;
      const shape = d.logo_shape;
      const radius = shape === 'circle' ? (box + pad * 2) / 2 : (shape === 'rounded' ? 1.2 : 0);
      const bx = x - pad;
      const by = y - pad;
      const bw = box + pad * 2;
      const bgShape = shape === 'circle'
        ? '<circle cx="' + (bx + bw / 2) + '" cy="' + (by + bw / 2) + '" r="' + (bw / 2) + '" fill="' + d.logo_bg + '" stroke="' + d.background + '" stroke-width=".35"/>'
        : '<rect x="' + bx + '" y="' + by + '" width="' + bw + '" height="' + bw + '" rx="' + radius + '" fill="' + d.logo_bg + '" stroke="' + d.background + '" stroke-width=".35"/>';
      const mark = logo
        ? '<image href="' + escapeXml(logo) + '" x="' + x + '" y="' + y + '" width="' + box + '" height="' + box + '" preserveAspectRatio="xMidYMid meet"/>'
        : '<g transform="translate(' + x + ' ' + y + ') scale(' + (box / 100) + ')" fill="#1769d2"><path d="M 24 76 V 24 H 39 L 61 55 V 24 H 76 V 76 H 61 L 39 45 V 76 Z"/></g>';
      logoMarkup = bgShape + mark;
    }

    let frame = '';
    if (d.frame_style !== 'none') {
      const border = d.frame_style === 'bold' ? .65 : .28;
      const radius = d.frame_style === 'rounded' ? 2.2 : (d.frame_style === 'bold' ? 1.5 : .4);
      frame = '<rect x=".25" y=".25" width="' + (width - .5) + '" height="' + (height - .5) + '" rx="' + radius + '" fill="none" stroke="' + d.foreground + '" stroke-width="' + border + '"/>';
    }
    const label = text ? '<text x="' + (width / 2) + '" y="' + (qrY + qrSize + outer + 3.7) + '" text-anchor="middle" font-family="Arial,sans-serif" font-size="2.6" font-weight="700" letter-spacing=".12" fill="' + d.foreground + '">' + escapeXml(text) + '</text>' : '';
    const gradient = d.gradient_enabled
      ? '<linearGradient id="' + fillId + '" x1="' + x1 + '" y1="' + y1 + '" x2="' + x2 + '" y2="' + y2 + '"><stop offset="0%" stop-color="' + d.foreground + '"/><stop offset="100%" stop-color="' + d.gradient_end + '"/></linearGradient>'
      : '';

    return '<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="' + height + '" viewBox="0 0 ' + width + ' ' + height + '" shape-rendering="geometricPrecision"><defs>' + gradient + '</defs><rect width="100%" height="100%" fill="' + d.background + '"/>' + frame + '<g fill="' + moduleFill + '">' + modules + '</g>' + eyes + logoMarkup + label + '</svg>';
  };
})();
