import { api, send } from './api.js';

export const $ = s => document.querySelector(s);

export const debounce = (fn, ms = 250) => {
  let t;
  return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
};

export const esc = s => String(s ?? '').replace(/[&<>"']/g,
  c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

export const art = movie => movie.posterURL
  ? `<img class="movie-cover" src="${esc(movie.posterURL)}" alt="${esc(movie.title)}">`
  : `<div class="ph">${esc(movie.title)}</div>`;

export const poster = movie =>
  `<a class="poster" href="#/movie/${movie.movieID}" title="${esc(movie.title)} (${movie.yearReleased ?? '?'})">${art(movie)}</a>`;

document.addEventListener('error', event => {
  const image = event.target;
  if (!(image instanceof HTMLImageElement) || !image.classList.contains('movie-cover')) return;

  const fallback = document.createElement('div');
  fallback.className = 'ph';
  fallback.textContent = image.alt || 'Movie poster unavailable';
  image.replaceWith(fallback);
}, true);

export const stars = r => `<span class="stars">${[1, 2, 3, 4, 5].map(i =>
  `<span class="star ${r >= i ? 'full' : r >= i - 0.5 ? 'half' : ''}">★</span>`).join('')}</span>`;

export const avatar = (u, cls = '') => u.profilePictureURL
  ? `<img class="avatar-img ${cls}" src="${esc(u.profilePictureURL)}" alt="">`
  : `<div class="avatar-img ph ${cls}">${esc((u.username || '?')[0].toUpperCase())}</div>`;

export const fmtDate = d =>
  new Date(d).toLocaleString([], { month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });

export const reviewCard = r => `
  <div class="card ${r.isMine ? 'mine' : ''}">
    <div>${stars(r.rating)} <a href="#/user/${r.personID}"><b>${esc(r.username)}</b></a>
      <span class="meta">${fmtDate(r.date)}</span></div>
    <p>${esc(r.comment || '')}</p>
  </div>`;

export const rowSection = (title, movies, emptyMsg, href) => `
  <h3>${href ? `<a class="h-link" href="${href}">${esc(title)} ›</a>` : esc(title)}</h3>
  ${movies.length ? `<div class="row">${movies.map(poster).join('')}</div>` : `<p class="meta">${emptyMsg}</p>`}`;

export function starInput(value, onChange) {
  const el = document.createElement('div');
  el.className = 'stars input';
  const paint = v => {
    el.innerHTML = '';
    for (let i = 1; i <= 5; i++) {
      const s = document.createElement('span');
      s.className = 'star ' + (v >= i ? 'full' : v >= i - 0.5 ? 'half' : '');
      s.textContent = '★';
      s.addEventListener('click', e => {
        const r = s.getBoundingClientRect();
        const val = (e.clientX - r.left) < r.width / 2 ? i - 0.5 : i;
        onChange(val);
        paint(val);
      });
      el.appendChild(s);
    }
  };
  paint(value);
  return el;
}

export function modal(title, bodyHTML, { okText = 'Add', onOk, setup } = {}) {
  const wrap = document.createElement('div');
  wrap.className = 'modal-bg';
  wrap.innerHTML = `
    <div class="modal">
      <div class="modal-head"><button class="link" data-x>Cancel</button><b>${esc(title)}</b>
        <button class="btn" data-ok>${esc(okText)}</button></div>
      <div class="modal-body">${bodyHTML}</div>
      <p class="error modal-err"></p>
    </div>`;
  document.body.appendChild(wrap);
  const close = () => wrap.remove();
  wrap.addEventListener('click', e => { if (e.target === wrap) close(); });
  wrap.querySelector('[data-x]').onclick = close;
  wrap.querySelector('[data-ok]').onclick = async () => {
    try { await onOk(wrap); close(); } catch (e) { wrap.querySelector('.modal-err').textContent = e.message; }
  };
  setup?.(wrap);
}

export async function openListPicker(movieID) {
  let lists;
  try {
    lists = await api(`/movies/${movieID}/lists`);
  } catch (error) {
    const message = error.message === 'Please sign in to continue'
      ? 'Please sign in again to manage your lists.'
      : error.message;
    modal('Could Not Load Lists', `<p class="error" role="alert">${esc(message)}</p>`, {
      okText: 'Close',
      onOk: async () => {},
    });
    return;
  }

  const options = lists.length
    ? lists.map(l => `
        <label class="list-option">
          <input type="checkbox" value="${l.listID}" ${l.hasMovie ? 'checked' : ''}>
          <span>${esc(l.listName)}</span>
        </label>`).join('')
    : '<p class="meta">You have no lists yet. Create one below.</p>';

  modal('Add to Lists', `
    <div class="list-options">${options}</div>
    <label class="new-list-label" for="newlist">Create a new list</label>
    <input id="newlist" placeholder="List name" maxlength="100">`, {
    okText: 'Save',
    onOk: async w => {
      const ids = [...w.querySelectorAll('input[type=checkbox]:checked')].map(c => Number(c.value));
      const name = w.querySelector('#newlist').value.trim();
      if (name) ids.push((await api('/lists', send('POST', { name }))).listID);
      await api(`/movies/${movieID}/lists`, send('PUT', { listIDs: ids }));
    },
  });
}