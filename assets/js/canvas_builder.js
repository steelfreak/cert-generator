(() => {
  'use strict';

  const form = document.getElementById('canvasForm');
  const stage = document.getElementById('certCanvasStage');
  const jsonInput = document.getElementById('templateConfigJson');

  if (!form || !stage || !jsonInput) {
    return;
  }

  const widthInput = document.getElementById('canvasWidth');
  const heightInput = document.getElementById('canvasHeight');
  const bgColorInput = document.getElementById('canvasBgColor');
  const fontFileSelect = document.getElementById('canvasFontFile');
  const activeFieldSelect = document.getElementById('activeFieldSelect');
  const fieldSizeInput = document.getElementById('fieldFontSize');
  const fieldAlignSelect = document.getElementById('fieldAlign');
  const fieldColorInput = document.getElementById('fieldColor');

  let config;
  try {
    config = JSON.parse(jsonInput.value);
  } catch (err) {
    config = {
      canvas: {
        width: 1600,
        height: 1131,
        bg_color: '#ffffff',
        font_file: 'assets/fonts/DejaVuSans-Bold.ttf',
      },
      fields: {},
    };
  }

  config.canvas = config.canvas || {};
  config.fields = config.fields || {};

  const draggables = Array.from(stage.querySelectorAll('.cert-draggable'));
  let selectedKey = activeFieldSelect && activeFieldSelect.value
    ? activeFieldSelect.value
    : (draggables[0]?.dataset.field || 'fullname');

  let dragState = null;

  function clamp(val, min, max) {
    return Math.min(max, Math.max(min, val));
  }

  function syncJsonInput() {
    jsonInput.value = JSON.stringify(config);
  }

  function getTransformForAlign(align) {
    if (align === 'center') return 'translate(-50%, 0)';
    if (align === 'right') return 'translate(-100%, 0)';
    return 'translate(0%, 0)';
  }

  function applyCanvasStyles() {
    const w = clamp(parseInt(widthInput?.value || config.canvas.width || 1600, 10) || 1600, 400, 5000);
    const h = clamp(parseInt(heightInput?.value || config.canvas.height || 1131, 10) || 1131, 300, 5000);
    const bg = bgColorInput?.value || config.canvas.bg_color || '#ffffff';
    const font = fontFileSelect?.value || config.canvas.font_file || 'assets/fonts/DejaVuSans-Bold.ttf';

    config.canvas.width = w;
    config.canvas.height = h;
    config.canvas.bg_color = bg;
    config.canvas.font_file = font;

    stage.style.aspectRatio = `${w} / ${h}`;
    stage.style.backgroundColor = bg;
    syncJsonInput();
  }

  function applyFieldStyles(key) {
    const style = config.fields[key];
    const el = stage.querySelector(`.cert-draggable[data-field="${key}"]`);
    if (!style || !el) return;

    const xPct = clamp(parseFloat(style.x_pct ?? 50), 0, 100);
    const yPct = clamp(parseFloat(style.y_pct ?? 50), 0, 100);
    const size = clamp(parseInt(style.size ?? 20, 10) || 20, 8, 200);
    const color = style.color || '#000000';
    const align = ['left', 'center', 'right'].includes(style.align) ? style.align : 'center';

    style.x_pct = Number(xPct.toFixed(2));
    style.y_pct = Number(yPct.toFixed(2));
    style.size = size;
    style.color = color;
    style.align = align;

    el.style.left = `${style.x_pct}%`;
    el.style.top = `${style.y_pct}%`;
    el.style.color = color;
    el.style.textAlign = align;
    el.style.transform = getTransformForAlign(align);
    el.style.fontSize = `${clamp(Math.round(size * 0.6), 12, 64)}px`;
  }

  function selectField(key) {
    if (!config.fields[key]) return;
    selectedKey = key;

    if (activeFieldSelect && activeFieldSelect.value !== key) {
      activeFieldSelect.value = key;
    }

    draggables.forEach((el) => {
      el.classList.toggle('is-selected', el.dataset.field === key);
    });

    const f = config.fields[key];
    if (fieldSizeInput) fieldSizeInput.value = String(f.size ?? 20);
    if (fieldAlignSelect) fieldAlignSelect.value = f.align ?? 'center';
    if (fieldColorInput) fieldColorInput.value = f.color ?? '#000000';
  }

  draggables.forEach((el) => {
    const key = el.dataset.field;
    if (!key) return;
    if (!config.fields[key]) {
      config.fields[key] = {
        x_pct: 50.0,
        y_pct: 50.0,
        size: 20,
        color: '#111827',
        align: 'center',
      };
    }
    applyFieldStyles(key);

    el.addEventListener('pointerdown', (e) => {
      if (e.button !== 0 && e.pointerType === 'mouse') return;
      e.preventDefault();
      selectField(key);

      const rect = stage.getBoundingClientRect();
      if (rect.width <= 0 || rect.height <= 0) return;

      el.setPointerCapture(e.pointerId);
      el.classList.add('is-dragging');

      dragState = {
        key,
        el,
        pointerId: e.pointerId,
        rect,
      };
    });

    el.addEventListener('pointermove', (e) => {
      if (!dragState || dragState.key !== key || dragState.pointerId !== e.pointerId) return;

      const rect = stage.getBoundingClientRect();
      const relX = e.clientX - rect.left;
      const relY = e.clientY - rect.top;

      const xPct = clamp((relX / rect.width) * 100, 0, 100);
      const yPct = clamp((relY / rect.height) * 100, 0, 100);

      config.fields[key].x_pct = Number(xPct.toFixed(2));
      config.fields[key].y_pct = Number(yPct.toFixed(2));
      applyFieldStyles(key);
      syncJsonInput();
    });

    const finishDrag = (e) => {
      if (!dragState || dragState.key !== key || dragState.pointerId !== e.pointerId) return;
      el.classList.remove('is-dragging');
      if (el.hasPointerCapture(e.pointerId)) {
        el.releasePointerCapture(e.pointerId);
      }
      dragState = null;
      syncJsonInput();
    };

    el.addEventListener('pointerup', finishDrag);
    el.addEventListener('pointercancel', finishDrag);
  });

  widthInput?.addEventListener('change', applyCanvasStyles);
  heightInput?.addEventListener('change', applyCanvasStyles);
  bgColorInput?.addEventListener('input', applyCanvasStyles);
  fontFileSelect?.addEventListener('change', applyCanvasStyles);

  activeFieldSelect?.addEventListener('change', () => {
    selectField(activeFieldSelect.value);
  });

  fieldSizeInput?.addEventListener('input', () => {
    if (!config.fields[selectedKey]) return;
    config.fields[selectedKey].size = clamp(parseInt(fieldSizeInput.value, 10) || 20, 8, 200);
    applyFieldStyles(selectedKey);
    syncJsonInput();
  });

  fieldAlignSelect?.addEventListener('change', () => {
    if (!config.fields[selectedKey]) return;
    config.fields[selectedKey].align = fieldAlignSelect.value;
    applyFieldStyles(selectedKey);
    syncJsonInput();
  });

  fieldColorInput?.addEventListener('input', () => {
    if (!config.fields[selectedKey]) return;
    config.fields[selectedKey].color = fieldColorInput.value;
    applyFieldStyles(selectedKey);
    syncJsonInput();
  });

  form.addEventListener('submit', () => {
    applyCanvasStyles();
    Object.keys(config.fields).forEach(applyFieldStyles);
    syncJsonInput();
  });

  applyCanvasStyles();
  selectField(selectedKey);
  syncJsonInput();
})();