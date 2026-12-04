document.addEventListener('DOMContentLoaded', () => {
  const sidebarToggles = document.querySelectorAll('[data-sidebar-toggle]');
  const sidebarBackdrop = document.getElementById('sidebar-backdrop');
  const setSidebar = (open) => {
    document.body.classList.toggle('sidebar-open', open);
    sidebarToggles.forEach((btn) => btn.setAttribute('aria-expanded', open ? 'true' : 'false'));
    try { localStorage.setItem('rst_sidebar', open ? 'open' : 'closed'); } catch (e) {}
  };
  if (sidebarToggles.length) {
    let saved = null;
    try { saved = localStorage.getItem('rst_sidebar'); } catch (e) {}
    setSidebar(saved === 'open');
    sidebarToggles.forEach((btn) => btn.addEventListener('click', () => setSidebar(!document.body.classList.contains('sidebar-open'))));
  }
  if (sidebarBackdrop) sidebarBackdrop.addEventListener('click', () => setSidebar(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setSidebar(false); });

  const recurrence = document.getElementById('recurrence_type');
  const weekdays = document.getElementById('weekdays');
  if (recurrence && weekdays) {
    const toggle = () => {
      weekdays.style.display = recurrence.value === 'weekly' ? '' : 'none';
    };
    recurrence.addEventListener('change', toggle);
    toggle();
  }

  // Organizer account picker: search box + dropdown, picked accounts become
  // removable tags (each carrying a hidden organizer_ids[] input).
  const picker = document.getElementById('organizer-picker');
  if (picker) {
    const dataEl = document.getElementById('organizer-users-json');
    let users = [];
    try { users = JSON.parse(dataEl ? dataEl.textContent : '[]'); } catch (e) { users = []; }
    const byId = new Map(users.map((u) => [u.id, u]));
    const tagsEl = document.getElementById('organizer-tags');
    const input = document.getElementById('organizer-search');
    const dropdown = document.getElementById('organizer-dropdown');
    const selected = new Set(
      [...tagsEl.querySelectorAll('.tag')].map((t) => Number(t.dataset.userId)).filter((id) => byId.has(id))
    );
    let activeIndex = -1;

    const matches = () => {
      const q = input.value.trim().toLowerCase();
      return users.filter((u) => !selected.has(u.id)
        && (u.username.toLowerCase().includes(q) || u.role.toLowerCase().includes(q)));
    };

    const renderDropdown = () => {
      const list = matches();
      activeIndex = -1;
      dropdown.innerHTML = '';
      if (!list.length) {
        const empty = document.createElement('div');
        empty.className = 'tag-option tag-option-empty';
        empty.textContent = 'No matching account';
        dropdown.appendChild(empty);
      } else {
        list.forEach((u) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'tag-option';
          btn.dataset.userId = String(u.id);
          btn.textContent = u.username + ' (' + u.role + ')';
          btn.addEventListener('click', () => addTag(u));
          dropdown.appendChild(btn);
        });
      }
      dropdown.hidden = false;
    };

    const hideDropdown = () => { dropdown.hidden = true; activeIndex = -1; };

    const addTag = (u) => {
      if (selected.has(u.id)) return;
      selected.add(u.id);
      const tag = document.createElement('span');
      tag.className = 'tag';
      tag.dataset.userId = String(u.id);
      tag.textContent = u.username + ' (' + u.role + ')';
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'tag-remove';
      remove.setAttribute('aria-label', 'Remove ' + u.username);
      remove.textContent = '×';
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = 'organizer_ids[]';
      hidden.value = String(u.id);
      tag.appendChild(remove);
      tag.appendChild(hidden);
      tagsEl.appendChild(tag);
      input.value = '';
      renderDropdown();
      input.focus();
    };

    tagsEl.addEventListener('click', (e) => {
      const btn = e.target.closest('.tag-remove');
      if (!btn) return;
      const tag = btn.closest('.tag');
      selected.delete(Number(tag.dataset.userId));
      tag.remove();
      renderDropdown();
    });

    input.addEventListener('input', renderDropdown);
    input.addEventListener('focus', renderDropdown);
    input.addEventListener('keydown', (e) => {
      const options = [...dropdown.querySelectorAll('.tag-option:not(.tag-option-empty)')];
      if (e.key === 'Escape') { hideDropdown(); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!options.length) return;
        activeIndex = e.key === 'ArrowDown'
          ? (activeIndex + 1) % options.length
          : (activeIndex - 1 + options.length) % options.length;
        options.forEach((o, i) => o.classList.toggle('active', i === activeIndex));
        return;
      }
      if (e.key === 'Enter') {
        e.preventDefault();
        const pick = options[activeIndex] || options[0];
        if (pick) addTag(byId.get(Number(pick.dataset.userId)));
      }
    });
    document.addEventListener('click', (e) => {
      if (!picker.contains(e.target)) hideDropdown();
    });
  }

  // Room picker on the schedule form: a text field with a dropdown of the
  // existing rooms, filtered as you type. The picked room's id goes into
  // the hidden room_id field; typing anything else clears it, so the form
  // can never submit a room id that does not match the text.
  const roomPicker = document.getElementById('room-picker');
  if (roomPicker) {
    const dataEl = document.getElementById('rooms-json');
    let rooms = [];
    try { rooms = JSON.parse(dataEl ? dataEl.textContent : '[]'); } catch (e) { rooms = []; }
    const byId = new Map(rooms.map((r) => [r.id, r]));
    const byLabel = new Map(rooms.map((r) => [r.label.toLowerCase(), r]));
    const hidden = document.getElementById('room-id');
    const input = document.getElementById('room-search');
    const dropdown = document.getElementById('room-dropdown');
    let activeIndex = -1;

    const matches = () => {
      const q = input.value.trim().toLowerCase();
      return rooms.filter((r) => r.label.toLowerCase().includes(q));
    };

    const renderDropdown = () => {
      const list = matches();
      activeIndex = -1;
      dropdown.innerHTML = '';
      if (!list.length) {
        const empty = document.createElement('div');
        empty.className = 'tag-option tag-option-empty';
        empty.textContent = 'No matching room';
        dropdown.appendChild(empty);
      } else {
        list.forEach((r) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'tag-option';
          btn.dataset.roomId = String(r.id);
          btn.textContent = r.label;
          btn.addEventListener('click', () => pick(r));
          dropdown.appendChild(btn);
        });
      }
      dropdown.hidden = false;
    };

    const hideDropdown = () => { dropdown.hidden = true; activeIndex = -1; };

    const pick = (r) => {
      hidden.value = String(r.id);
      input.value = r.label;
      hideDropdown();
    };

    input.addEventListener('input', () => {
      // Text no longer matches a picked room: clear the id until a room
      // is picked again (an exact typed match re-links it).
      const exact = byLabel.get(input.value.trim().toLowerCase());
      hidden.value = exact ? String(exact.id) : '';
      renderDropdown();
    });
    input.addEventListener('focus', renderDropdown);
    input.addEventListener('keydown', (e) => {
      const options = [...dropdown.querySelectorAll('.tag-option:not(.tag-option-empty)')];
      if (e.key === 'Escape') { hideDropdown(); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!options.length) return;
        activeIndex = e.key === 'ArrowDown'
          ? (activeIndex + 1) % options.length
          : (activeIndex - 1 + options.length) % options.length;
        options.forEach((o, i) => o.classList.toggle('active', i === activeIndex));
        return;
      }
      if (e.key === 'Enter') {
        e.preventDefault();
        const picked = options[activeIndex] || options[0];
        if (picked) pick(byId.get(Number(picked.dataset.roomId)));
      }
    });
    document.addEventListener('click', (e) => {
      if (!roomPicker.contains(e.target)) hideDropdown();
    });
    const form = roomPicker.closest('form');
    if (form) {
      form.addEventListener('submit', (e) => {
        if (!hidden.value) {
          e.preventDefault();
          input.focus();
          renderDropdown();
        }
      });
    }
  }

  const modalEl = document.getElementById('confirmModal');
  const modalText = document.getElementById('confirmModalText');
  const modalYes = document.getElementById('confirmModalYes');
  let pendingYes = null;
  window.showConfirm = (message, onYes) => {
    if (!modalEl || !window.bootstrap) { if (onYes) onYes(); return; }
    modalText.textContent = message;
    pendingYes = onYes || null;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  };
  if (modalYes) {
    modalYes.addEventListener('click', () => {
      bootstrap.Modal.getOrCreateInstance(modalEl).hide();
      const fn = pendingYes;
      pendingYes = null;
      if (fn) fn();
    });
  }

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.confirmed === '1') return;
      e.preventDefault();
      window.showConfirm(form.dataset.confirm, () => {
        form.dataset.confirmed = '1';
        form.requestSubmit();
      });
    });
  });
});
