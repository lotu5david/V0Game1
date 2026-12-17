(() => {
  const root = document.querySelector('[data-assembly-editor]');
  if (!root) return;

  const payloadEl = document.getElementById('assembly-catalog-json');
  if (!payloadEl) return;

  let catalog;
  try {
    catalog = JSON.parse(payloadEl.textContent || '{}');
  } catch (e) {
    return;
  }

  const hulls = Array.isArray(catalog.hulls) ? catalog.hulls : [];
  const parts = Array.isArray(catalog.parts) ? catalog.parts : [];
  const techs = catalog.techs || {};
  const kind = catalog.kind || 'ship';
  const factoryTech = catalog.factory_tech || {};
  const factoryPer = Number(catalog.factory_per_level || 0.02);
  const factoryCap = Number(catalog.factory_level_cap || 20);
  const slotTech = catalog.slot_tech || {};
  const slotCapLevels = Number(catalog.slot_cap_levels || 2);
  const slotCapBase = Number(catalog.slot_cap_base || 1);
  // Chinese research names per slot (from AssemblyCatalog::TECH_NAMES); fallback keeps players from seeing English keys.
  const slotTechNames = Object.assign(
    { hull: '舰体结构', weapon: '武器理论', armor: '装甲工艺', engine: '推进工学' },
    catalog.slot_tech_names || {},
  );

  // Inverse of slotCap: slot row `index` (0-based) opens once cap >= index + 1,
  // i.e. level >= 1 for the first row, otherwise (index + 1 - base) * levels.
  function slotRequiredLevel(index) {
    const target = index + 1;
    if (target <= slotCapBase) return 1;
    return Math.max(1, (target - slotCapBase) * slotCapLevels);
  }

  function slotLockHint(slot, index) {
    const techName = slotTechNames[slot] || '';
    if (!techName) return '（研究未达上限）';
    return `（需要研究${techName} ${slotRequiredLevel(index)}）`;
  }

  const hullByKey = Object.fromEntries(hulls.map((h) => [h.key, h]));
  const partByKey = Object.fromEntries(parts.map((p) => [p.key, p]));

  const form = root.querySelector('[data-assembly-form]');
  const nameInput = root.querySelector('[data-assembly-name]');
  const diceBtn = root.querySelector('[data-assembly-dice]');
  const hullRadios = () => Array.from(root.querySelectorAll('input[name="hull_key"]'));
  const factoryToggle = root.querySelector('[data-assembly-factory]');
  const warnEl = root.querySelector('[data-assembly-ap-warn]');
  const modelEl = root.querySelector('[data-preview-model]');
  const slotFields = {
    hull: root.querySelector('[data-slot-field="hull"]'),
    weapon: root.querySelector('[data-slot-field="weapon"]'),
    armor: root.querySelector('[data-slot-field="armor"]'),
    engine: root.querySelector('[data-slot-field="engine"]'),
  };
  const slotPickHosts = {
    hull: root.querySelector('[data-slot-picks="hull"]'),
    weapon: root.querySelector('[data-slot-picks="weapon"]'),
    armor: root.querySelector('[data-slot-picks="armor"]'),
    engine: root.querySelector('[data-slot-picks="engine"]'),
  };

  const slots = kind === 'turret' ? ['hull', 'weapon', 'armor'] : ['hull', 'weapon', 'armor', 'engine'];
  const selections = { hull: [], weapon: [], armor: [], engine: [] };

  function selectedHull() {
    const checked = hullRadios().find((r) => r.checked);
    const key = checked ? checked.value : (hulls[0] && hulls[0].key) || '';
    return hullByKey[key] || null;
  }

  function slotCap(slot, slotsMax) {
    if (slotsMax <= 0) return 0;
    const techKey = slotTech[slot] || '';
    const level = techKey ? Number(techs[techKey] || 0) : 0;
    if (level < 1) return 0;
    return Math.min(slotsMax, Math.floor(level / slotCapLevels) + slotCapBase);
  }

  function partsForSlot(slot) {
    return parts.filter((p) => p.slot === slot);
  }

  function syncHiddenFields() {
    slots.forEach((slot) => {
      const field = slotFields[slot];
      if (field) field.value = (selections[slot] || []).join(',');
    });
  }

  function renderSlotPicks() {
    const hull = selectedHull();
    if (!hull) return;
    slots.forEach((slot) => {
      const host = slotPickHosts[slot];
      if (!host) return;
      const max = Number((hull.slots && hull.slots[slot]) || 0);
      const cap = slotCap(slot, max);
      const usable = Math.max(0, Math.min(max, cap || max));
      // Keep research cap visible as soft limit; still show hull max rows so locked research is clear.
      const rows = max;
      const current = selections[slot] || [];
      while (current.length > rows) current.pop();
      while (current.length < rows) current.push('');
      selections[slot] = current;

      host.innerHTML = '';
      if (rows === 0) {
        host.hidden = true;
        return;
      }
      host.hidden = false;
      const list = partsForSlot(slot);
      for (let i = 0; i < rows; i += 1) {
        const row = document.createElement('div');
        row.className = 'assembly-slot-pick';
        const title = document.createElement('div');
        title.className = 'assembly-slot-pick__title';
        const lockedByTech = i >= cap;
        title.textContent = `槽 ${i + 1}/${rows}` + (lockedByTech ? slotLockHint(slot, i) : '');
        if (lockedByTech) row.classList.add('assembly-slot-pick--locked');
        row.appendChild(title);

        const options = document.createElement('div');
        options.className = 'assembly-options';

        // empty option
        options.appendChild(makePartOption(slot, i, '', '空', true, false, '不安装部件'));

        list.forEach((part) => {
          const unlocked = !!part.unlocked;
          const tip = [
            `<strong>${escapeHtml(part.name)}</strong>`,
            `AP ${part.ap}`,
            `结构 ${part.structure} / 护盾 ${part.shield} / 攻击 ${part.attack} / 速度 ${part.speed} / 货舱 ${part.cargo}`,
            `造价 ${part.cost.metal}/${part.cost.crystal}/${part.cost.deut}/${part.cost.silica}`,
            `时间 ${part.time_1x} 秒`,
            unlocked ? '' : `未解锁：${(part.missing || []).join('、') || '前置不足'}`,
          ].filter(Boolean).join('<br>');
          options.appendChild(
            makePartOption(slot, i, part.key, shortLabel(part.name), unlocked && !lockedByTech, !unlocked || lockedByTech, tip),
          );
        });

        row.appendChild(options);
        host.appendChild(row);

        // restore checked; a research-locked row cannot hold a part
        if (lockedByTech) selections[slot][i] = '';
        const val = selections[slot][i] || '';
        const radio = row.querySelector(`input[value="${cssEscape(val)}"]`);
        if (radio) radio.checked = true;
        else {
          const empty = row.querySelector('input[value=""]');
          if (empty) empty.checked = true;
          selections[slot][i] = '';
        }
      }
    });
    syncHiddenFields();
    updatePreview();
  }

  function makePartOption(slot, index, value, label, selectable, locked, tipHtml) {
    const lab = document.createElement('label');
    lab.className = 'assembly-option' + (locked ? ' assembly-option--locked' : '');
    const input = document.createElement('input');
    input.type = 'radio';
    input.name = `pick_${slot}_${index}`;
    input.value = value;
    input.disabled = locked && value !== '';
    input.addEventListener('change', () => {
      if (!input.checked) return;
      selections[slot][index] = value;
      syncHiddenFields();
      updateOptionSelectedState(lab.parentElement);
      updatePreview();
    });
    lab.appendChild(input);
    const span = document.createElement('span');
    span.className = 'assembly-option__label';
    span.textContent = label;
    lab.appendChild(span);
    if (locked && value !== '') {
      const lock = document.createElement('span');
      lock.className = 'assembly-option__lock';
      lock.setAttribute('aria-label', '未解锁');
      lock.textContent = '🔒';
      lab.appendChild(lock);
    }
    if (tipHtml) {
      const tip = document.createElement('span');
      tip.className = 'assembly-tooltip';
      tip.innerHTML = tipHtml;
      lab.appendChild(tip);
    }
    if (!selectable && value !== '') {
      // keep preview-only locked radios in DOM but not choosable
      input.disabled = true;
    }
    return lab;
  }

  function updateOptionSelectedState(container) {
    if (!container) return;
    container.querySelectorAll('.assembly-option').forEach((opt) => {
      const input = opt.querySelector('input');
      opt.classList.toggle('is-selected', !!(input && input.checked));
    });
  }

  function shortLabel(name) {
    const s = String(name || '');
    return s.length > 4 ? s.slice(0, 4) : s;
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function cssEscape(s) {
    if (window.CSS && CSS.escape) return CSS.escape(s);
    return String(s).replace(/"/g, '\\"');
  }

  function sumStats(hull, picks) {
    const stats = {
      structure: Number(hull.structure || 0),
      shield: Number(hull.shield || 0),
      attack: Number(hull.attack || 0),
      speed: Number(hull.speed || 0),
      cargo: Number(hull.cargo || 0),
    };
    let ap = 0;
    let time = Number(hull.time_1x || 0);
    const cost = {
      metal: Number(hull.cost.metal || 0),
      crystal: Number(hull.cost.crystal || 0),
      deut: Number(hull.cost.deut || 0),
      silica: Number(hull.cost.silica || 0),
    };
    Object.keys(picks).forEach((slot) => {
      (picks[slot] || []).forEach((key) => {
        if (!key) return;
        const part = partByKey[key];
        if (!part) return;
        stats.structure += Number(part.structure || 0);
        stats.shield += Number(part.shield || 0);
        stats.attack += Number(part.attack || 0);
        stats.speed += Number(part.speed || 0);
        stats.cargo += Number(part.cargo || 0);
        ap += Number(part.ap || 0);
        time += Number(part.time_1x || 0);
        cost.metal += Number(part.cost.metal || 0);
        cost.crystal += Number(part.cost.crystal || 0);
        cost.deut += Number(part.cost.deut || 0);
        cost.silica += Number(part.cost.silica || 0);
      });
    });
    if (kind === 'turret') stats.speed = 0;
    return { stats, ap, time, cost };
  }

  function applyFactory(stats) {
    const out = { ...stats };
    Object.keys(factoryTech).forEach((stat) => {
      if (stat === 'speed' && kind === 'turret') {
        out.speed = 0;
        return;
      }
      const techKey = factoryTech[stat];
      const level = Math.min(factoryCap, Math.max(0, Number(techs[techKey] || 0)));
      const mult = 1 + factoryPer * level;
      out[stat] = Math.round(Number(stats[stat] || 0) * mult);
    });
    if (kind === 'turret') out.speed = 0;
    return out;
  }

  function formatTime(sec) {
    const s = Math.max(0, Number(sec) || 0);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = s % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return h > 0 ? `${pad(h)}:${pad(m)}:${pad(r)}` : `${pad(m)}:${pad(r)}`;
  }

  function setStat(name, value) {
    const el = root.querySelector(`[data-preview-stat="${name}"]`);
    if (el) el.textContent = value;
  }

  function updatePreview() {
    const hull = selectedHull();
    if (!hull) return;
    const picks = {};
    slots.forEach((slot) => {
      picks[slot] = (selections[slot] || []).filter(Boolean);
    });
    const raw = sumStats(hull, picks);
    const useFactory = !!(factoryToggle && factoryToggle.checked);
    const stats = useFactory ? applyFactory(raw.stats) : raw.stats;

    if (modelEl) {
      modelEl.textContent = (nameInput && nameInput.value.trim()) || hull.name || '—';
    }

    setStat('structure', stats.structure);
    setStat('shield', stats.shield);
    setStat('attack', stats.attack);
    setStat('speed', kind === 'turret' ? '—' : stats.speed);
    setStat('cargo', kind === 'turret' ? '—' : stats.cargo);
    setStat('ap_used', raw.ap);
    setStat('ap_max', hull.ap);
    setStat('time', formatTime(raw.time));
    setStat('metal', raw.cost.metal);
    setStat('crystal', raw.cost.crystal);
    setStat('deut', raw.cost.deut);
    setStat('silica', raw.cost.silica);

    if (warnEl) {
      warnEl.classList.toggle('is-on', raw.ap > Number(hull.ap || 0));
    }

    // highlight selected hull chips
    root.querySelectorAll('[data-hull-option]').forEach((opt) => {
      const input = opt.querySelector('input');
      opt.classList.toggle('is-selected', !!(input && input.checked));
    });
  }

  // hull change
  hullRadios().forEach((radio) => {
    radio.addEventListener('change', () => {
      // reset part picks when hull changes to avoid over-slot leftovers
      selections.hull = [];
      selections.weapon = [];
      selections.armor = [];
      selections.engine = [];
      renderSlotPicks();
    });
  });

  if (factoryToggle) {
    factoryToggle.addEventListener('change', updatePreview);
  }

  if (nameInput) {
    nameInput.addEventListener('input', () => {
      if (modelEl) modelEl.textContent = nameInput.value.trim() || (selectedHull() || {}).name || '—';
    });
  }

  if (diceBtn && nameInput) {
    diceBtn.addEventListener('click', (ev) => {
      ev.preventDefault();
      const seed = root.getAttribute('data-next-name') || (kind === 'turret' ? '炮-00001' : '舰-00001');
      // bump trailing digits locally for repeated clicks
      const m = String(seed).match(/^(.*?)(\d+)$/);
      if (!m) {
        nameInput.value = seed;
      } else {
        const n = Number(m[2]) + (diceBtn._bump || 0);
        diceBtn._bump = (diceBtn._bump || 0) + 1;
        nameInput.value = m[1] + String(n).padStart(m[2].length, '0');
      }
      nameInput.dispatchEvent(new Event('input'));
    });
  }

  // initial defaults: first unlocked part per required slot if empty
  function seedDefaults() {
    const hull = selectedHull();
    if (!hull) return;
    slots.forEach((slot) => {
      const max = Number((hull.slots && hull.slots[slot]) || 0);
      const cap = slotCap(slot, max);
      const need = slot === 'hull' || (slot === 'engine' && kind === 'ship') || (slot === 'weapon' && kind === 'turret' && max > 0)
        ? Math.min(1, max, cap)
        : 0;
      const list = partsForSlot(slot).filter((p) => p.unlocked);
      const arr = [];
      for (let i = 0; i < max; i += 1) {
        arr.push(i < need && list[0] ? list[0].key : '');
      }
      selections[slot] = arr;
    });
  }

  seedDefaults();
  renderSlotPicks();
})();
