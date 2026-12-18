'use strict';

(function () {
  const button = document.getElementById('download-batch');
  const status = document.getElementById('batch-status');
  const source = document.getElementById('batch-data');
  if (!button || !source || !window.NWQRRenderSvg || !window.NWQRCode) return;

  const { batch, advancedDesign, files } = JSON.parse(source.textContent);
  const utf8 = new TextEncoder();
  const utf8Flag = 0x0800;
  const dosDate = 33; // 1980-01-01, the earliest representable ZIP date.
  button.disabled = false;

  function crc32(bytes) {
    let crc = -1;
    for (const byte of bytes) {
      crc ^= byte;
      for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0);
    }
    return (crc ^ -1) >>> 0;
  }

  function zip(entries) {
    const parts = [];
    const directory = [];
    let offset = 0, directorySize = 0;
    for (const entry of entries) {
      const name = utf8.encode(entry.name);
      const bytes = utf8.encode(entry.text);
      const checksum = crc32(bytes);
      const local = new DataView(new ArrayBuffer(30));
      local.setUint32(0, 0x04034b50, true);
      local.setUint16(4, 20, true);
      local.setUint16(6, utf8Flag, true);
      local.setUint16(12, dosDate, true);
      local.setUint32(14, checksum, true);
      local.setUint32(18, bytes.length, true);
      local.setUint32(22, bytes.length, true);
      local.setUint16(26, name.length, true);
      const central = new DataView(new ArrayBuffer(46));
      central.setUint32(0, 0x02014b50, true);
      central.setUint16(4, 20, true);
      central.setUint16(6, 20, true);
      central.setUint16(8, utf8Flag, true);
      central.setUint16(14, dosDate, true);
      central.setUint32(16, checksum, true);
      central.setUint32(20, bytes.length, true);
      central.setUint32(24, bytes.length, true);
      central.setUint16(28, name.length, true);
      central.setUint32(42, offset, true);
      parts.push(local.buffer, name, bytes);
      directory.push(central.buffer, name);
      offset += 30 + name.length + bytes.length;
      directorySize += 46 + name.length;
    }
    const end = new DataView(new ArrayBuffer(22));
    end.setUint32(0, 0x06054b50, true);
    end.setUint16(8, entries.length, true);
    end.setUint16(10, entries.length, true);
    end.setUint32(12, directorySize, true);
    end.setUint32(16, offset, true);
    return new Blob([...parts, ...directory, end.buffer], { type: 'application/zip' });
  }

  function csvCell(value) {
    const text = String(value ?? '');
    const safe = /^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/.test(text) ? "'" + text : text;
    return '"' + safe.replace(/"/g, '""') + '"';
  }

  button.addEventListener('click', () => {
    button.disabled = true;
    status.textContent = 'Preparando el archivo…';
    window.setTimeout(() => {
      try {
        const rows = [['Título', 'Enlace corto', 'Destino', 'Archivo QR']];
        const entries = [];
        for (const file of files) {
          const qrName = file.qr ? 'qr-' + file.qr.id + '.svg' : '';
          rows.push([file.title, file.url, file.destination, qrName]);
          if (file.qr) {
            const { id, content, design } = file.qr;
            entries.push({ name: qrName, text: window.NWQRRenderSvg(content, design, { id, advancedDesign, logo: design.logo_data }) });
          }
        }
        entries.unshift({ name: 'enlaces.csv', text: '\uFEFF' + rows.map(row => row.map(csvCell).join(',')).join('\r\n') + '\r\n' });
        const url = URL.createObjectURL(zip(entries));
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = 'lote-' + batch + '.zip';
        document.body.append(anchor);
        anchor.click();
        anchor.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1500);
        status.textContent = 'ZIP preparado.';
      } catch {
        status.textContent = 'No se pudo preparar el ZIP. Vuelve a intentarlo.';
      } finally {
        button.disabled = false;
      }
    }, 0);
  });
})();
