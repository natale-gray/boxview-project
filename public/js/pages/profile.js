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
        ? '<span><a class="btn" href="#/settings">Edit Profile</a> <button class="btn" id="logout">Log Out</button></span>'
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