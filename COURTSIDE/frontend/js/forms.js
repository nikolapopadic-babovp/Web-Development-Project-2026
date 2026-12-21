'use strict';
// Share the same form definitions between admin and personal editing screens.
window.RecordForms = (() => {
  // Each descriptor controls the field name, widget, choices and optional length or range.
  const schema = {
    users: ['full_name:text:100', 'email:email:150', 'password:password:72', 'role:player,admin'],
    courts: ['name:text:150', 'city:text:100', 'address?:text:255', 'latitude?:number:-90:90',
      'longitude?:number:-180:180', 'surface_type:asphalt,concrete,rubber,wood,other',
      'is_indoor:0,1', 'amenities?:textarea:3000', 'source:manual,sample,maplark', 'external_id?:text:100'],
    runs: ['title:text:150', 'court_id:courts', 'creator_user_id:users', 'starts_at:datetime-local',
      'max_players:number:2:40', 'skill_level:all,beginner,intermediate,competitive',
      'status:open,cancelled,completed', 'notes?:textarea:5000'],
    'run-members': ['run_id:runs', 'user_id:users', 'membership_status:joined,waitlisted,cancelled'],
    'saved-courts': ['user_id:users', 'court_id:courts'],
    reviews: ['user_id:users', 'court_id:courts', 'rating:number:1:5', 'comment?:textarea:5000']
  };
  // Map API resource names to primary keys for edit and delete requests.
  const keys = { users:'user_id', courts:'court_id', runs:'run_id', reviews:'review_id',
    'run-members':'run_member_id', 'saved-courts':'saved_court_id' };
  // Convert API field names into readable captions without changing payload keys.
  const label = name => name.replaceAll('_',' ').replaceAll('-',' ').replace(/^./, c => c.toUpperCase());
  // Encode untrusted text before interpolating it into HTML markup or quoted attributes.
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c =>
    ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' })[c]);
  // Treat a MySQL timestamp as UTC by appending Z before local display.
  const date = value => new Date(value.replace(' ', 'T') + 'Z');
  // Convert a UTC instant to the wall-clock format required by datetime-local.
  function local(value) {
    const d = date(value);
    return new Date(d.getTime() - d.getTimezoneOffset()*60000).toISOString().slice(0,19);
  }

  // Reuse one form for creation and updates. A primary key selects edit mode.
  function render(entity, data, row = {}, personal = false) {
    const id = row[keys[entity]];
    const fields = schema[entity].map(spec => {
      const [raw, kind, min, max] = spec.split(':');
      const name = raw.replace('?', '');
      // Omit ownership inputs for personal forms. The server independently checks identity.
      if (personal && ['creator_user_id','user_id','court_id'].includes(name) && !(entity === 'runs' && name === 'court_id')) return '';
      // The related records of a review or membership are immutable after creation.
      if (id && ['reviews','run-members'].includes(entity) && name.endsWith('_id')) return '';
      const optional = raw.includes('?') || (id && kind === 'password');
      const attr = 'id="field-' + name + '" name="' + name + '"' + (optional ? '' : ' required');
      let value = row[name] ?? '';
      // Full is computed from attendance. The editable scheduling value is open.
      if (name === 'status' && value === 'full') value = 'open';
      if (name === 'is_indoor') value = Number(value || 0);
      let control;
      if (kind.includes(',') || keys[kind]) {
        // Build relationship selectors from rows fetched through the API.
        const choices = keys[kind]
          ? data[kind].map(r => [r[keys[kind]], '#' + r[keys[kind]] + ' · ' + (kind === 'runs'
              ? r.title + ' · ' + date(r.starts_at).toLocaleString() + ' · ' + (date(r.starts_at) <= new Date() ? 'past' : r.status)
              : r.full_name || r.name)])
          : kind.split(',').map(v => [v, name === 'is_indoor' ? (+v ? 'Indoor' : 'Outdoor') : label(v)]);
        if (keys[kind]) choices.unshift(['','Select a record']);
        control = '<select class="form-select" ' + attr + '>' + choices.map(([key,text]) =>
          '<option value="' + esc(key) + '"' + (String(key) === String(value) ? ' selected' : '') + '>' + esc(text) + '</option>').join('') + '</select>';
      } else if (kind === 'textarea') {
        control = `<textarea class="form-control" ${attr} maxlength="${min}">${esc(value)}</textarea>`;
      } else {
        if (kind === 'datetime-local' && value) value = local(value);
        const bounds = kind === 'number' ? `min="${min}" max="${max}" step="${optional ? 'any' : 1}"`
          : kind === 'datetime-local' ? 'step="1"' : `maxlength="${min}"`;
        control = `<input class="form-control" ${attr} type="${kind}" ${bounds} value="${esc(value)}"
          ${kind === 'password' ? 'autocomplete="new-password"' : ''}>`;
      }
      const suffix = kind === 'datetime-local' ? ' (local time)'
        : name === 'status' ? ' (open games show Full at capacity)'
        : name === 'password' ? (optional ? ' (leave blank to keep, 8–72 bytes)' : ' (8–72 bytes)')
        : optional ? ' (optional)' : '';
      return `<div class="col-md-6"><label class="form-label" for="field-${name}">${label(name)}${suffix}</label>${control}</div>`;
    }).join('');
    return `<form class="surface-card p-4 mb-4" id="recordForm" data-entity="${entity}" data-id="${id || ''}">
      <h2 class="h4">${id ? 'Edit #' + id : 'New record'}</h2><div class="row g-3">${fields}</div>
      <button class="btn btn-court mt-3">Save changes</button>
      ${id && !personal ? '<button type="button" class="btn btn-link mt-3" data-cancel>Cancel</button>' : ''}
      <div class="text-danger mt-2" role="alert"></div></form>`;
  }

  // Convert FormData strings into the JSON types expected by the service validators.
  function values(form) {
    const body = Object.fromEntries(new FormData(form));
    if ('full_name' in body) {
      body.full_name = body.full_name.trim();
      const length = Array.from(body.full_name).length;
      if (length < 2 || length > 100) throw new Error('Enter a name of 2–100 characters.');
    }
    if (body.password && form.id !== 'loginForm') {
      // A UTF-8 character may occupy multiple bytes. Match the backend bcrypt limit.
      const bytes = new TextEncoder().encode(body.password).length;
      if (bytes < 8 || bytes > 72 || !body.password.trim() || body.password.includes('\0')) {
        throw new Error('Enter a password of 8–72 UTF-8 bytes. Accented letters may use several bytes.');
      }
    }
    // Allow both coordinates or neither. A string containing zero is valid.
    if (Boolean(body.latitude) !== Boolean(body.longitude)) {
      throw new Error('Provide both coordinates or leave both blank.');
    }
    if (body.starts_at) {
      // Interpret the input in the browser's local timezone, including seasonal offsets.
      const d = new Date(body.starts_at);
      if (!Number.isFinite(d.getTime()) || local(d.toISOString().slice(0,19).replace('T',' ')).slice(0,16) !== body.starts_at.slice(0,16)) {
        throw new Error('Choose a valid date and local time.');
      }
      // Serialize the same instant as UTC before sending the payload.
      body.starts_at = d.toISOString().slice(0,19) + 'Z';
    }
    for (const input of form.querySelectorAll('input[required]:not([type="password"])')) {
      if (!input.value.trim()) throw new Error('Fill in the required fields.');
    }
    // An empty password during an account edit means keep the existing hash.
    if (body.password === '') delete body.password;
    for (const key of Object.keys(body)) if (body[key] === '') body[key] = null;
    for (const key of ['latitude','longitude','court_id','user_id','creator_user_id','run_id','max_players','rating']) {
      if (body[key] != null) body[key] = Number(body[key]);
    }
    if ('is_indoor' in body) body.is_indoor = body.is_indoor === '1';
    return body;
  }
  return { render, values, keys, label, esc, date };
})();
