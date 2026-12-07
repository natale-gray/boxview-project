import { api } from '../api.js';
import { $, esc, poster, stars, avatar, rowSection } from '../ui.js';

const profileReview = r => `
  <div class="card review-card">
    ${poster(r)}
    <div>
      <a href="#/movie/${r.movieID}"><b>${esc(r.title)}</b></a>
      <div class="meta">Released: ${r.yearReleased ?? '?'}<br>Genre: ${esc(r.genres.join('/'))}</div>
      <div>${stars(r.rating)}</div>
      <p class="comment clamped">${esc(r.comment || '')}</p>
      ${(r.comment || '').length > 80 ? '<button class="link expand">Expand</button>' : ''}
    </div>
  </div>`;

const searchResult = user => `
  <div class="card user-card">
    ${avatar(user)}
    <div class="grow">
      <a href="#/user/${user.personID}"><b>${esc(user.username)}</b></a>
      <p class="bio">${esc(user.bio || '')}</p>
    </div>
    <button class="btn search-follow" data-id="${user.personID}"
            data-following="${user.isFollowing}">
      ${user.isFollowing ? 'Following ✓' : 'Follow'}
    </button>
  </div>`;

export async function profile(id) {
  const u = await api('/users/' + id);
  const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;
  $('#view').innerHTML = `
    <div class="profile-head">
      ${avatar(u, 'lg')}
      <div class="grow">
        <h2>${esc(u.username)}</h2>
        <div>${esc((u.firstName + ' ' + (u.lastName || '')).trim())}</div>
        <div class="meta">${plural(u.reviewCount, 'review')} ·
            <a href="#/connections/${u.personID}/followers">${plural(u.followers, 'follower')}</a> ·
            <a href="#/connections/${u.personID}/following">${u.following} following</a></div>
        <p>${esc(u.bio || '')}</p>
      </div>
      ${u.isMe
        ? `<div>
            <a class="btn" href="#/settings">Edit Profile</a>
            <button class="btn" id="logout">Log Out</button>
            <form id="user-search-form" class="user-search-form" autocomplete="off">
              <label for="user-search-query">Find people</label>
              <input id="user-search-query" name="q" minlength="1" maxlength="50"
                      placeholder="Search name" required>
              <button class="btn" type="submit">Search</button>
            </form>
            <div id="user-search-results"></div>
          </div>`
        : `<button class="btn" id="follow">${u.isFollowing ? 'Following ✓' : 'Follow'}</button>`}
    </div>
    <div class="tabs">
      <button class="btn tab" data-tab="reviews">Reviews</button>
      <button class="btn tab" data-tab="lists">Lists</button>
    </div>
    <div id="tabbody"></div>`;

  if (!u.isMe) $('#follow').onclick = async () => {
    await api(`/users/${u.personID}/follow`, { method: u.isFollowing ? 'DELETE' : 'POST' });
    profile(id);
  };
  if (u.isMe) $('#logout').onclick = async () => {
    await api('/auth/logout', { method: 'POST' });
    location.hash = '#/home';
  };
  if (u.isMe) {
    const form = $('#user-search-form');
    const input = $('#user-search-query');
    const results = $('#user-search-results');
    let timer;
    let requestNumber = 0;

    const searchUsers = () => {
      clearTimeout(timer);
      const q = input.value.trim();
      const currentRequest = ++requestNumber;

      if (!q) {
        results.innerHTML = '';
        return;
      }

      timer = setTimeout(async () => {
        try {
          const users = await api(`/users/search?q=${encodeURIComponent(q)}`);
          if (currentRequest !== requestNumber) return;

          results.innerHTML = users.length
            ? `<div class="grid cards">${users.map(searchResult).join('')}</div>`
            : '<p class="meta">No users found.</p>';

          results.querySelectorAll('.search-follow').forEach(button => {
            button.onclick = async () => {
              const following = button.dataset.following === 'true';
              await api(`/users/${button.dataset.id}/follow`, {
                method: following ? 'DELETE' : 'POST'
              });
              button.dataset.following = String(!following);
              button.textContent = following ? 'Follow' : 'Following ✓';
            };
          });
        } catch (error) {
          if (currentRequest === requestNumber) {
            results.innerHTML = `<p class="error">${esc(error.message)}</p>`;
          }
        }
      }, 250);
    };

    input.addEventListener('input', searchUsers);
    form.addEventListener('submit', event => {
      event.preventDefault();
      searchUsers();
    });
  }

  const show = async tab => {
    document.querySelectorAll('.tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    if (tab === 'reviews') {
      const rs = await api(`/users/${u.personID}/reviews`);
      $('#tabbody').innerHTML = rs.length
        ? `<div class="grid cards">${rs.map(profileReview).join('')}</div>`
        : '<p class="meta">No reviews yet.</p>';
      document.querySelectorAll('.expand').forEach(b => b.onclick = () => {
        const p = b.previousElementSibling;
        p.classList.toggle('clamped');
        b.textContent = p.classList.contains('clamped') ? 'Expand' : 'Collapse';
      });
    } else {
      const d = await api(`/users/${u.personID}/lists`);
      $('#tabbody').innerHTML = d.lists
        .map(l => rowSection(l.listName, l.movies, 'No movies yet.', u.isMe ? '#/list/' + l.listID : '')).join('');
    }
  };
  document.querySelectorAll('.tab').forEach(b => b.onclick = () => show(b.dataset.tab));
  show('reviews');
}