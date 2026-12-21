'use strict';
(() => {
  const api = window.CourtApi;
  const { render, values, keys, label, esc, date } = window.RecordForms;
  // Look up elements in the current view, since routing replaces its HTML.
  const byId = id => document.getElementById(id);
  const view = byId('appView');
  // Allow only known template names when building a view URL from the hash.
  const pages = ['home','login','register','courts','court-detail','runs','run-detail','saved','create-run','profile','admin'];
  let user, data, page, param, revision = 0, flash = '';
  // Compare numeric account IDs to mark the current player's own rows.
  const mine = row => user && +row.user_id === +user.user_id;
  // Resolve an ID from the hash against the appropriate entity's primary key.
  const find = (type,id) => data[type].find(row => +row[keys[type]] === +id);
  // A favourite is a user–court relationship. Its own ID is required for deletion.
  const saved = id => data['saved-courts'].find(row => mine(row) && +row.court_id === +id);
  // Reuse an existing membership when moving between waitlisted and joined.
  const member = id => data['run-members'].find(row => mine(row) && +row.run_id === +id);
  // Scope the review list to the displayed court before computing an average.
  const reviews = id => data.reviews.filter(row => +row.court_id === +id);
  // Both open and full games can have a waitlist if the start is still ahead.
  const active = r => date(r.starts_at) > new Date() && ['open','full'].includes(r.status);
  // The upcoming-open filter only includes future games with space.
  const future = r => date(r.starts_at) > new Date() && r.status === 'open';
  // Escape messages before putting them in the empty-state HTML.
  const empty = text => `<p class="muted p-4">${esc(text)}</p>`;

  // Use textContent for messages and hide the alert when it has no text.
  function notice(message) {
    const node = byId('notice');
    node.hidden = !message;
    node.className = 'container-xl mt-3 alert alert-warning';
    node.textContent = message;
  }

  // Reflect the current role in the UI. Authorization is enforced independently in PHP.
  function navigation() {
    document.querySelectorAll('[href="#/admin"]').forEach(a => a.hidden = user?.role !== 'admin');
    document.querySelectorAll('[data-auth-link]').forEach(a => a.hidden = !!user);
    byId('account').hidden = byId('logout').hidden = !user;
    document.querySelectorAll('.nav-link').forEach(a => a.classList.toggle('active', a.hash === location.hash));
    window.bootstrap?.Collapse.getInstance(byId('mainNav'))?.hide();
  }

  // Calculate a mean from this court's reviews. Zero represents an unrated court.
  function rating(id) {
    const rows = reviews(id);
    return rows.length ? rows.reduce((n,r) => n + Number(r.rating),0) / rows.length : 0;
  }

  // Generate escaped directory cards and distinguish seed entries from live discovery.
  function courtCard(c, list = false) {
    const id = +c.court_id;
    const score = rating(id);
    return `<div class="${list ? 'col-12' : 'col-md-6 col-xl-4'}">
      <article class="surface-card p-4 h-100 d-flex flex-column">
        <div class="d-flex justify-content-between"><span class="pill pill-green">${+c.is_indoor ? 'Indoor' : 'Outdoor'} · ${esc(c.surface_type)}</span>
        <span>${score ? '★ ' + score.toFixed(1) : 'Unrated'}</span></div>
        <h3 class="h4 mt-3"><a class="link-quiet" href="#/court-detail/${id}">${esc(c.name)}</a></h3>
        <p class="muted">${esc([c.address,c.city].filter(Boolean).join(', '))}</p>
        ${c.source === 'sample' ? '<small class="mb-3">Sample court · unverified</small>' : ''}
        <div class="mt-auto d-flex gap-2"><a class="btn btn-court" href="#/court-detail/${id}">Details</a>
        <button class="btn btn-outline-ink" data-save="${id}">${saved(id) ? 'Unsave' : 'Save court'}</button></div>
      </article></div>`;
  }

  // Choose the directory or the current account's saved subset from the fetched data.
  function showCourts() {
    const target = byId('courtResults');
    if (page !== 'courts') {
      target.innerHTML = data.courts.filter(c => saved(c.court_id)).map(c => courtCard(c)).join('') || empty('No saved courts yet.');
      return;
    }
    const city = byId('courtCity');
    [...new Set(data.courts.map(c => c.city))].sort().forEach(value => city.add(new Option(value,value)));
    let list = false;
    // Apply all active filters locally and redraw the count and cards without a page reload.
    function refresh() {
      const q = byId('courtSearch').value.trim().toLowerCase();
      const surface = byId('courtSurface').value;
      const type = byId('courtType').value;
      const rows = data.courts.filter(c =>
        [c.name,c.address,c.city].join(' ').toLowerCase().includes(q) &&
        (city.value === 'all' || c.city === city.value) &&
        (surface === 'all' || c.surface_type === surface) &&
        (type === 'all' || type === (+c.is_indoor ? 'indoor' : 'outdoor')) &&
        (!byId('savedOnly').checked || saved(c.court_id)));
      const sort = byId('courtSort').value;
      if (sort === 'name') rows.sort((a,b) => a.name.localeCompare(b.name));
      if (sort === 'rating') rows.sort((a,b) => rating(b.court_id) - rating(a.court_id));
      byId('courtCount').textContent = rows.length + ' courts';
      target.innerHTML = rows.map(c => courtCard(c,list)).join('') || empty('No matching courts.');
    }
    target.refreshCourts = refresh;
    view.querySelector('.filter-panel').oninput = refresh;
    view.querySelectorAll('[data-layout]').forEach(btn => btn.onclick = () => {
      list = btn.dataset.layout === 'list';
      view.querySelectorAll('[data-layout]').forEach(b => {
        b.classList.toggle('active', b === btn);
        b.setAttribute('aria-pressed', String(b === btn));
      });
      refresh();
    });
    refresh();
  }

  // Show the public joined_count without downloading another player's membership.
  function gameCard(r) {
    const id = +r.run_id;
    const court = find('courts',r.court_id);
    const joined = Number(r.joined_count);
    const state = ['open','full'].includes(r.status) && !active(r) ? 'Past' : label(r.status);
    return `<div class="col-md-6 col-xl-4"><article class="surface-card p-4 h-100">
      <span class="pill pill-green">${esc(state)} · ${esc(r.skill_level)}</span>
      <h3 class="h4 mt-3"><a href="#/run-detail/${id}" class="link-quiet">${esc(r.title)}</a></h3>
      <p>${esc(date(r.starts_at).toLocaleString())}<br><a href="#/court-detail/${+r.court_id}">${esc(court?.name)}</a></p>
      <p class="muted">${joined + ' / ' + r.max_players + ' joined'}
      ${member(id) ? ' · You: ' + esc(member(id).membership_status) : ''}</p>
      <a class="btn btn-court" href="#/run-detail/${id}">View game</a></article></div>`;
  }

  // Use the same card renderer for the dashboard, game list and court detail.
  function games(rows) {
    byId('games').innerHTML = rows.map(gameCard).join('') || empty('No games to show yet.');
  }

  // Select the requested court or game. A missing ID must never display a different record.
  function detail() {
    if (page === 'court-detail') {
      const court = find('courts',param);
      if (!court) throw new Error('Court not found.');
      byId('details').innerHTML = `<div class="row">${courtCard(court)}<div class="col-md-6 p-4">
        <h2>Amenities</h2><p>${esc(court.amenities || 'No amenities listed.')}</p>
        <a href="#/create-run/${+param}">Organise a game here</a></div></div>`;
      const rows = reviews(param);
      byId('reviews').innerHTML = rows.map(r => `<article class="surface-card p-3 mb-2">
        <strong>${mine(r) ? 'You' : 'Player #' + Number(r.user_id)} · ${+r.rating}/5</strong>
        <p>${esc(r.comment)}</p>${mine(r) ? removeButton('reviews',r.review_id) : ''}</article>`).join('') || empty('No reviews yet.');
      byId('editor').innerHTML = user ? render('reviews',data,rows.find(mine),true) : '<a href="#/login">Log in to review</a>';
      games(data.runs.filter(r => +r.court_id === +param));
      return;
    }
    const run = find('runs',param);
    if (!run) throw new Error('Game not found.');
    const m = member(param);
    // Only the creator sees personal game editing controls.
    const owner = +run.creator_user_id === +user?.user_id;
    byId('details').innerHTML = `<div class="row">${gameCard(run)}<div class="col-md-6 p-4">
      <p>${esc(run.notes)}</p>
      ${active(run) && run.status === 'full' ? '<p>All places are taken.</p>' : ''}
      ${future(run) && m?.membership_status !== 'joined' ? '<button class="btn btn-court me-2" data-join="joined">Join game</button>' : ''}
      ${active(run) && m?.membership_status !== 'waitlisted' ? '<button class="btn btn-outline-ink" data-join="waitlisted">Waitlist</button>' : ''}
      ${m ? removeButton('run-members',m.run_member_id,m.membership_status === 'waitlisted' ? 'Leave waitlist' : 'Leave game') : ''}
      ${owner ? removeButton('runs',param,'Delete game') : ''}</div></div>`;
    if (owner) byId('editor').innerHTML = render('runs',data,run,true);
  }

  // Encode a resource path and numeric ID for the delegated delete handler.
  function removeButton(type,id,text = 'Delete') {
    return `<button class="btn btn-sm btn-outline-danger m-1" data-remove="${type}/${+id}">${text}</button>`;
  }

  // Build one tab and editor per entity, using real API rows for the table and related selectors.
  function admin() {
    const types = Object.keys(keys);
    const type = types.includes(param) ? param : 'users';
    byId('tabs').innerHTML = types.map(t => `<a class="btn ${type === t ? 'btn-court' : 'btn-outline-ink'}"
      href="#/admin/${t}">${label(t)}</a>`).join('');
    byId('editor').innerHTML = render(type,data);
    const rows = data[type];
    const cols = Object.keys(rows[0] || {});
    byId('records').innerHTML = rows.length ? `<table class="table align-middle">
      <caption>${rows.length} records</caption><thead><tr><th>Actions</th>${cols.map(k => '<th>' + esc(label(k)) + '</th>').join('')}</tr></thead>
      <tbody>${rows.map(r => `<tr><td><button class="btn btn-sm btn-outline-ink" data-edit="${+r[keys[type]]}">Edit</button>
        ${removeButton(type,r[keys[type]])}</td>${cols.map(k => '<td>' + esc(r[k]) + '</td>').join('')}</tr>`).join('')}</tbody></table>` : empty('No records yet.');
    // Delegate edits to the table wrapper so one listener handles every row.
    byId('records').onclick = event => {
      if (!event.target.dataset.edit) return;
      byId('editor').innerHTML = render(type,data,find(type,event.target.dataset.edit));
      byId('recordForm').elements[0].focus();
    };
  }

  // Load the selected entity plus the reference lists needed for dropdowns and cards.
  function collections() {
    if (page === 'admin') {
      const type = Object.hasOwn(keys,param) ? param : 'users';
      const references = {
        runs:['courts','users'], 'run-members':['runs','users'],
        'saved-courts':['courts','users'], reviews:['courts','users']
      };
      return [type,...(references[type] || [])];
    }
    const needs = {
      home:['courts','reviews','runs','run-members'],
      runs:['runs','courts','run-members'], 'run-detail':['runs','courts','run-members'],
      courts:['courts','reviews','saved-courts'], saved:['courts','reviews','saved-courts'],
      profile:['courts','reviews','saved-courts','runs','run-members'],
      'court-detail':['courts','reviews','saved-courts','runs','run-members'],
      'create-run':['courts']
    };
    return (needs[page] || []).filter(t => user || !['saved-courts','run-members'].includes(t));
  }

  // Treat a hash change as a new view request. The SPA shell stays in place.
  async function route() {
    // A later navigation invalidates this ticket, preventing stale responses from repainting the page.
    const ticket = ++revision;
    const [,name,arg] = location.hash.split('/');
    page = pages.includes(name) ? name : name ? 'not-found' : 'home';
    param = arg;
    view.setAttribute('aria-busy','true');
    view.innerHTML = empty('Loading…');
    notice(flash);
    flash = '';
    try {
      // Refresh the server-side role on navigation so promotions and demotions affect the UI.
      const current = api.token() ? await api.request('auth/me') : null;
      if (ticket !== revision) return;
      user = current;
      navigation();
      if (!user && ['profile','saved','create-run','admin'].includes(page)) {
        flash = 'Please log in to continue.';
        location.hash = '/login';
        return;
      }
      if (page === 'admin' && user.role !== 'admin') throw new Error('Only administrators can open this page.');
      const entities = collections();
      // Fetch the static view fragment and its independent API collections concurrently.
      const [html, ...rows] = await Promise.all([
        fetch('views/' + page + '.html', {cache:'no-store'}).then(r => {
          if (!r.ok) throw new Error('View unavailable.');
          return r.text();
        }), ...entities.map(t => api.all(t))
      ]);
      if (ticket !== revision) return;
      // Keep each response aligned with its resource name and default unused collections to empty.
      data = Object.fromEntries(Object.keys(keys).map(t => [t,rows[entities.indexOf(t)] || []]));
      // Sort upcoming open slots first, then list other games in reverse chronological order.
      data.runs.sort((a,b) => Number(future(b)) - Number(future(a)) ||
        (future(a) ? 1 : -1) * (date(a.starts_at) - date(b.starts_at)));
      view.innerHTML = html;
      document.title = (view.querySelector('h1')?.innerText || 'Home') + ' | COURTSIDE';
      if (page === 'home') {
        const next = data.runs.filter(future);
        byId('stats').innerHTML = [[data.courts.length,'Courts'],[next.length,'Upcoming games'],[data.reviews.length,'Reviews']]
          .map(([n,title]) => `<div class="hero-stat"><strong>${n}</strong><span>${title}</span></div>`).join('');
        games(next.slice(0,3));
      }
      if (page === 'runs') {
        games(data.runs);
        byId('upcoming').onchange = e => games(e.target.checked ? data.runs.filter(future) : data.runs);
      }
      if (page === 'profile') {
        byId('identity').innerHTML = `<h2>${esc(user.full_name)}</h2><p>${esc(user.email)} · ${esc(user.role)}</p>
          <a class="btn btn-court" href="#/create-run">Create a run</a>`;
        games(data.runs.filter(r => +r.creator_user_id === +user.user_id || ['joined','waitlisted'].includes(member(r.run_id)?.membership_status)));
      }
      if (['saved','profile','courts'].includes(page)) showCourts();
      if (page.endsWith('-detail')) detail();
      if (page === 'create-run') byId('editor').innerHTML = render('runs',data,{court_id:param},true);
      if (page === 'admin') admin();
      byId('main-content').focus({preventScroll:true});
      window.scrollTo(0,0);
    } catch (error) {
      if (ticket !== revision) return;
      view.innerHTML = empty(error.message) + '<div class="container mb-5"><a href="#/home">Back home</a> · <button class="btn btn-link" data-cancel>Retry</button></div>';
    } finally {
      if (ticket === revision) view.setAttribute('aria-busy','false');
    }
  }

  // One handler serves every injected form except the independently bound venue search.
  view.addEventListener('submit', async event => {
    const form = event.target;
    if (form.id === 'liveCourtForm') return;
    event.preventDefault();
    const button = event.submitter || form.querySelector('button');
    button.disabled = true;
    notice('');
    try {
      const body = values(form);
      if (form.id === 'registerForm') {
        // Registration creates an account. A separate login is required for a token.
        await api.request('auth/register','POST',body);
        flash = 'Account created. Log in to continue.';
        location.hash = '/login';
      } else if (form.id === 'loginForm') {
        await api.login(body);
        location.hash = '/profile';
      } else if (form.id === 'recordForm') {
        const { entity, id } = form.dataset;
        if (page === 'court-detail' && !id) body.court_id = Number(param);
        if (page !== 'admin' && !id) body[entity === 'runs' ? 'creator_user_id' : 'user_id'] = user.user_id;
        if (entity === 'runs') {
          const previous = id ? find('runs',id) : null;
          // Compare instants so an unrelated edit to a historical game does not resubmit its date.
          const unchanged = previous && date(previous.starts_at).getTime() === Date.parse(body.starts_at);
          const opening = !previous || !['open','full'].includes(previous.status);
          if (body.status === 'open' && (opening || !unchanged) && Date.parse(body.starts_at) <= Date.now()) {
            throw new Error('An open game must start in the future.');
          }
          if (unchanged) delete body.starts_at;
        }
        // The presence of a record ID selects PATCH for editing or POST for creation.
        const result = await api.request(entity + (id ? '/' + id : ''),id ? 'PATCH' : 'POST',body);
        if (!form.isConnected) return;
        flash = 'Changes saved.';
        if (page === 'create-run') location.hash = '/run-detail/' + result.run_id;
        else await route();
      }
    } catch (error) {
      const alert = form.querySelector('[role="alert"]');
      if (alert) alert.textContent = error.message;
      else { notice(error.message); window.scrollTo(0,0); }
    } finally { button.disabled = false; }
  });

  // Delegate actions by data attribute so replacing the view does not discard handlers.
  view.addEventListener('click', async event => {
    const button = event.target.closest('button');
    if (!button) return;
    const {save,remove,join,cancel} = button.dataset;
    if (cancel !== undefined) return route();
    if (!save && !remove && !join) return;
    if (!user) { location.hash = '/login'; return; }
    button.disabled = true;
    try {
      if (remove) {
        // Confirm potentially cascading deletes before making a request.
        if (!confirm('Remove this record? Related records may also be removed.')) return;
        await api.request(remove,'DELETE');
        if (page === 'run-detail' && remove.startsWith('runs/')) { location.hash = '/runs'; return; }
      }
      // Toggle the relationship and preserve the directory filter and live venue results.
      if (save) {
        const previous = saved(save);
        const ticket = revision;
        const result = previous
          ? await api.request('saved-courts/' + previous.saved_court_id,'DELETE')
          : await api.request('saved-courts','POST',{court_id:+save,user_id:user.user_id});
        if (ticket !== revision) return;
        if (previous) data['saved-courts'] = data['saved-courts'].filter(r => r !== previous);
        else data['saved-courts'].push(result);
        // Preserve the live venue results, directory filters, layout and scroll position.
        if (page === 'courts' && previous && byId('savedOnly').checked) byId('courtResults').refreshCourts();
        else if (page === 'saved' || page === 'profile') showCourts();
        else button.textContent = previous ? 'Save court' : 'Unsave';
        return;
      }
      // A pre-existing membership changes status via PATCH. Otherwise create a row via POST.
      if (join) {
        const m = member(param);
        if (m) await api.request('run-members/' + m.run_member_id,'PATCH',{membership_status:join});
        else await api.request('run-members','POST',{run_id:+param,user_id:user.user_id,membership_status:join});
      }
      if (button.isConnected) await route();
    } catch (error) { notice(error.message); window.scrollTo(0,0); }
    finally { button.disabled = false; }
  });

  // Clear the in-memory identity as well as the expired session token.
  window.addEventListener('sessionExpired', () => {
    user = null;
    navigation();
    flash = 'Session expired. Please log in again.';
  });
  // Remove tab credentials and user data before redirecting to login.
  byId('logout').onclick = () => {
    api.logout();
    user = data = null;
    navigation();
    if (location.hash === '#/login') route();
    else location.hash = '/login';
  };
  // Move keyboard focus to main content without changing the SPA route.
  document.querySelector('.skip-link').onclick = event => {
    event.preventDefault();
    byId('main-content').focus();
  };
  // Back, Forward and hash links all use the same route handler.
  window.addEventListener('hashchange',route);
  route();
})();
